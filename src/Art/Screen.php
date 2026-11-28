<?php

declare(strict_types=1);

namespace Carrier\Art;

/**
 * Art that has been drawn, with the views found in it.
 */
final readonly class Screen
{
    /** @param array<string, View> $views */
    public function __construct(
        public Canvas $canvas,
        public array $views,
        public ?ArtFile $file = null,
    ) {
    }

    public function view(string $id): ?View
    {
        return $this->views[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->views[$id]);
    }

    /** @return list<View> views of one type ('ET', 'VM' ...) in number order */
    public function ofType(string $type): array
    {
        $views = array_values(array_filter($this->views, static fn (View $v) => $v->type === $type));
        usort($views, static fn (View $a, View $b) => $a->number <=> $b->number);

        return $views;
    }

    public function height(): int
    {
        return $this->canvas->height();
    }
}
