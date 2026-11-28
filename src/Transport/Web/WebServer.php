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
use Amp\Websocket\Server\Rfc6455Acceptor;
use Amp\Websocket\Server\Websocket;
use Amp\Websocket\Server\WebsocketClientHandler;
use Amp\Websocket\WebsocketClient;
use Carrier\Config\BbsConfig;
use Carrier\Config\ServersConfig;
use Carrier\Log\Logger;
use Carrier\Transport\Connection;
use Carrier\Transport\Server;
use Carrier\Web\WebRoutes;
use Psr\Log\NullLogger;
use Tempest\Container\Container;
use Tempest\Reflection\MethodReflector;

/**
 * HTTP + websocket listener: the browser terminal at /, its socket at /ws, #[Get] routes
 * discovered in the application, and static files from resources/web.
 */
final class WebServer implements Server, WebsocketClientHandler
{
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
        $router->addRoute('GET', '/ws', new Websocket($this->http, new NullLogger(), new Rfc6455Acceptor(), $this));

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
    }

    public function handleClient(WebsocketClient $client, Request $request, Response $response): void
    {
        $forwarded = $request->getHeader('x-forwarded-for');
        $address = $forwarded !== null ? trim(explode(',', $forwarded)[0]) : $client->getRemoteAddress()->toString();
        $connection = new WebSocketConnection($client, $address, $request->getUri()->getScheme() === 'https' || $request->getHeader('x-forwarded-proto') === 'https');

        try {
            $connection->open();
            ($this->handler)($connection);
        } catch (\Throwable $e) {
            $this->logger->error('web session failed: {error}', ['error' => $e, 'exception' => $e]);
        } finally {
            $connection->close();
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
