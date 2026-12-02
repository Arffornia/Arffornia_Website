<?php

namespace App\Wiki;

final class WikiPage
{
    /**
     * @param array<string, mixed> $meta
     * @param list<string> $itemIds
     */
    public function __construct(
        public readonly string $path,
        public readonly string $title,
        public readonly string $body,
        public readonly array $meta,
        public readonly ?string $parent,
        public readonly int $position,
        public readonly string $navTitle,
        public readonly ?string $icon,
        public readonly array $itemIds,
    ) {
    }
}
