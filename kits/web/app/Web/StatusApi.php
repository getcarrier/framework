<?php

declare(strict_types=1);

namespace App\Web;

use App\Models\Caller;
use App\Models\Message;
use App\Models\Oneliner;
use Carrier\Art\ArtRepository;
use Carrier\Art\CanvasRenderer;
use Carrier\Art\Mci;
use Carrier\Art\ViewExtractor;
use Carrier\Auth\User;
use Carrier\Config\BbsConfig;
use Carrier\Session\NodeManager;
use Carrier\Session\Session;
use Carrier\Theme\ThemeManager;
use Carrier\Web\Get;
use Tempest\Database\Direction;

/** JSON for the sidebar of the web terminal page. */
final readonly class StatusApi
{
    public function __construct(
        private NodeManager $nodes,
        private BbsConfig $config,
    ) {
    }

    #[Get('/api/status')]
    public function status(): array
    {
        return [
            'name' => $this->config->name,
            'sysop' => $this->config->sysop,
            'tagline' => $this->config->tagline,
            'nodes' => $this->nodes->maxNodes(),
            'uptime' => $this->nodes->uptime(),
            'online' => array_map(static fn (Session $s) => [
                'node' => $s->node,
                'handle' => $s->handle(),
                'activity' => $s->activity,
                'via' => $s->connection->protocol(),
            ], $this->nodes->online()),
            'stats' => [
                'users' => User::count()->execute(),
                'calls' => Caller::count()->execute(),
                'messages' => Message::count()->execute(),
            ],
        ];
    }

    #[Get('/api/oneliners')]
    public function oneliners(): array
    {
        return array_map(static fn (Oneliner $o) => [
            'handle' => $o->handle,
            'text' => $o->text,
            'at' => $o->createdAt->format(DATE_ATOM),
        ], Oneliner::select()->orderBy('id', Direction::DESC)->limit(10)->all());
    }

    #[Get('/api/last-callers')]
    public function lastCallers(): array
    {
        return array_map(static function (Caller $call): array {
            $user = User::get($call->userId);

            return ['handle' => $user?->handle, 'location' => $user?->location, 'via' => $call->protocol, 'at' => $call->loggedInAt->format(DATE_ATOM)];
        }, Caller::select()->orderBy('loggedInAt', Direction::DESC)->limit(10)->all());
    }

    /** The board's welcome art as HTML. */
    #[Get('/api/art/matrix')]
    public function matrix(ArtRepository $repository, ThemeManager $themes): string
    {
        $path = $repository->find('matrix', $themes->get($this->config->theme));

        if ($path === null) {
            return '';
        }

        $canvas = ArtRepository::load($path)->canvas();
        Mci::fillCanvas($canvas, fn (string $code): ?string => match ($code) {
            'BN' => $this->config->name,
            'SN' => $this->config->sysop,
            'BT' => $this->config->tagline,
            'ND', 'AN', 'MN', 'UP' => '',
            default => null,
        });
        ViewExtractor::extract($canvas);
        $canvas->trim();

        return CanvasRenderer::html($canvas);
    }
}
