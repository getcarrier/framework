<?php

declare(strict_types=1);

namespace Carrier\Transport\Web;

use Amp\Http\HttpStatus;
use Amp\Http\Server\DefaultErrorHandler;
use Amp\Http\Server\Request;
use Amp\Http\Server\RequestHandler\ClosureRequestHandler;
use Amp\Http\Server\Response;
use Amp\Http\Server\Router;
use Amp\Http\Server\SocketHttpServer;
use Amp\Websocket\Parser\Rfc6455ParserFactory;
use Amp\Websocket\Server\Rfc6455Acceptor;
use Amp\Websocket\Server\Rfc6455ClientFactory;
use Amp\Websocket\Server\Websocket;
use Amp\Websocket\Server\WebsocketClientHandler;
use Amp\Websocket\WebsocketClient;
use Carrier\Config\BbsConfig;
use Carrier\Config\ServersConfig;
use Carrier\Files\Transfers;
use Carrier\Log\Logger;
use Carrier\Transport\Address;
use Carrier\Transport\Connection;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\Server;
use Carrier\Web\WebRoutes;
use Psr\Log\NullLogger;
use Tempest\Container\Container;
use Tempest\Reflection\MethodReflector;

/**
 * HTTP + websocket listener: the browser terminal at /, its socket at /ws, file transfer links
 * under /files/, #[Get] routes discovered in the application, and static files from resources/web.
 */
final class WebServer implements Server, WebsocketClientHandler
{
    /** Largest websocket message or frame a caller may send: keystrokes and pastes, nothing more. */
    private const int MESSAGE_LIMIT = 65_536;

    private const array MIME = [
        'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'txt' => 'text/plain; charset=utf-8',
        'ans' => 'text/plain; charset=cp437',
    ];

    private ?SocketHttpServer $http = null;

    /** @param \Closure(Connection): void $handler */
    public function __construct(
        private readonly string $address,
        private readonly \Closure $handler,
        private readonly Logger $logger,
        private readonly BbsConfig $config,
        private readonly ServersConfig $servers,
        private readonly WebRoutes $routes,
        private readonly Container $container,
        private readonly ConnectionLimiter $limiter,
    ) {
    }

    public function name(): string
    {
        return 'web';
    }

    public function address(): string
    {
        return $this->address;
    }

    public function start(): void
    {
        $this->http = SocketHttpServer::createForDirectAccess(new NullLogger(), enableCompression: true);
        $this->http->expose($this->address);

        $router = new Router($this->http, new NullLogger(), new DefaultErrorHandler());
        $router->addRoute('GET', '/ws', new Websocket(
            $this->http,
            new NullLogger(),
            new Rfc6455Acceptor(),
            $this,
            clientFactory: new Rfc6455ClientFactory(
                parserFactory: new Rfc6455ParserFactory(
                    messageSizeLimit: self::MESSAGE_LIMIT,
                    frameSizeLimit: self::MESSAGE_LIMIT,
                ),
            ),
        ));

        // Download and upload links handed out by Carrier\Files\FileTransfer.
        $transfers = $this->container->get(Transfers::class);
        $transfers->listenOn($this->address);
        $token = static fn (Request $request): string => (string) ($request->getAttribute(Router::class)['token'] ?? '');
        $router->addRoute('GET', '/files/d/{token}', new ClosureRequestHandler(static fn (Request $request) => $transfers->download($token($request))));
        $router->addRoute('GET', '/files/u/{token}', new ClosureRequestHandler(static fn (Request $request) => $transfers->uploadPage($token($request))));
        $router->addRoute('POST', '/files/u/{token}', new ClosureRequestHandler(static fn (Request $request) => $transfers->upload($request, $token($request))));

        foreach ($this->routes->all() as [$method, $path, $action]) {
            $router->addRoute($method, $path, new ClosureRequestHandler(fn (Request $request) => $this->respond($action, $request)));
        }

        $router->setFallback(new ClosureRequestHandler($this->serveStatic(...)));
        $this->http->start($router, new DefaultErrorHandler());
    }

    public function stop(): void
    {
        $this->http?->stop();
        $this->http = null;
        $this->container->get(Transfers::class)->listenOn(null);
    }

    public function handleClient(WebsocketClient $client, Request $request, Response $response): void
    {
        // Forwarded headers count only when the request comes from a proxy the board trusts;
        // from anyone else they are ignored, so a caller can't pick their own address or claim https.
        $peer = $client->getRemoteAddress()->toString();
        $trusted = $this->servers->trustedProxies;
        $fromProxy = Address::matchesAny($peer, $trusted);
        $address = $fromProxy ? Address::forwardedClient($peer, $request->getHeader('x-forwarded-for'), $trusted) : $peer;
        $secure = $request->getUri()->getScheme() === 'https'
            || ($fromProxy && strtolower((string) $request->getHeader('x-forwarded-proto')) === 'https');
        $connection = new WebSocketConnection($client, $address, $secure);

        if (! $this->limiter->acquire($address)) {
            $this->logger->warning('web {address}: too many connections from this address', ['address' => $address]);
            $connection->close();

            return;
        }

        try {
            $connection->open();
            ($this->handler)($connection);
        } catch (\Throwable $e) {
            $this->logger->error('web session failed: {error}', ['error' => $e, 'exception' => $e]);
        } finally {
            $connection->close();
            $this->limiter->release($address);
        }
    }

    private function respond(MethodReflector $action, Request $request): Response
    {
        try {
            $result = $this->container->invoke($action, request: $request);
        } catch (\Throwable $e) {
            $this->logger->error('web route failed: {error}', ['error' => $e, 'exception' => $e]);

            return new Response(HttpStatus::INTERNAL_SERVER_ERROR, ['content-type' => 'text/plain'], 'Server error');
        }

        return match (true) {
            $result instanceof Response => $result,
            is_array($result), $result instanceof \JsonSerializable => new Response(HttpStatus::OK, [
                'content-type' => 'application/json', 'cache-control' => 'no-store',
            ], json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            default => new Response(HttpStatus::OK, ['content-type' => 'text/html; charset=utf-8'], (string) $result),
        };
    }

    private function serveStatic(Request $request): Response
    {
        $root = realpath($this->config->resources('web'));
        $path = rawurldecode($request->getUri()->getPath());
        $path = $path === '/' ? '/index.html' : $path;
        $file = $root !== false ? realpath($root . $path) : false;

        if ($file === false || ! str_starts_with($file, $root . DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return new Response(HttpStatus::NOT_FOUND, ['content-type' => 'text/plain'], 'Not found');
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $body = (string) file_get_contents($file);

        if ($extension === 'html') {
            $body = strtr($body, [
                '{{ bbs.name }}' => htmlspecialchars($this->config->name),
                '{{ bbs.sysop }}' => htmlspecialchars($this->config->sysop),
                '{{ bbs.tagline }}' => htmlspecialchars($this->config->tagline),
                '{{ bbs.location }}' => htmlspecialchars($this->config->location),
                '{{ servers.telnet }}' => htmlspecialchars($this->publicAddress($this->servers->telnet)),
                '{{ servers.ssh }}' => htmlspecialchars($this->publicAddress($this->servers->ssh)),
            ]);
        }

        return new Response(HttpStatus::OK, [
            'content-type' => self::MIME[$extension] ?? 'application/octet-stream',
            'cache-control' => $extension === 'html' ? 'no-cache' : 'public, max-age=3600',
        ], $body);
    }

    private function publicAddress(?string $address): string
    {
        if ($address === null || $address === '') {
            return '';
        }

        return $this->config->hostname . ':' . substr(strrchr($address, ':') ?: ':', 1);
    }
}
