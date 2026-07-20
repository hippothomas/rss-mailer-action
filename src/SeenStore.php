<?php

declare(strict_types=1);

namespace Newsletter;

/**
 * Garde la trace des items déjà envoyés, pour ne détecter que les nouveaux liens
 * d'une exécution à l'autre. Persisté dans un fichier JSON (id => date de première vue).
 */
final class SeenStore
{
    private const MAX_AGE_DAYS = 90;

    /** @var array<string, int> id => timestamp unix de première vue */
    private array $seen = [];

    public function __construct(private readonly string $path)
    {
        if (is_file($this->path)) {
            $this->seen = json_decode(file_get_contents($this->path), true) ?? [];
        }
    }

    public function isNew(FeedItem $item): bool
    {
        return !isset($this->seen[$item->id()]);
    }

    public function markSeen(FeedItem $item): void
    {
        $this->seen[$item->id()] ??= time();
    }

    public function save(): void
    {
        $this->prune();

        $directory = dirname($this->path);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($this->path, json_encode($this->seen, JSON_PRETTY_PRINT));
    }

    /** Oublie les entrées trop anciennes pour éviter que le fichier ne grossisse indéfiniment. */
    private function prune(): void
    {
        $threshold = time() - self::MAX_AGE_DAYS * 86400;

        $this->seen = array_filter($this->seen, fn (int $seenAt) => $seenAt >= $threshold);
    }
}
