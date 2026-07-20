<?php

declare(strict_types=1);

namespace Newsletter;

final class FeedItem
{
    public function __construct(
        public readonly string $sourceName,
        public readonly string $title,
        public readonly string $link,
        public readonly ?\DateTimeImmutable $publishedAt,
    ) {
    }

    /** Identifiant stable utilisé pour savoir si l'item a déjà été envoyé. */
    public function id(): string
    {
        return sha1($this->link);
    }
}
