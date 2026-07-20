<?php

declare(strict_types=1);

namespace Newsletter;

use Symfony\Component\Yaml\Yaml;

/**
 * Lit config.yaml. Seuls les champs utiles à cette version (sans IA) sont exposés ;
 * les autres clés (gemini, youtube, podcasts, editorial_prompt...) sont ignorées.
 */
final class Config
{
    /** @param array<int, array{name: string, url: string}> $feeds */
    private function __construct(
        private readonly array $feeds,
        private readonly string $subjectPrefix,
        private readonly int $lookbackSeconds,
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("Fichier de config introuvable : {$path}");
        }

        $data = Yaml::parseFile($path) ?? [];

        $feeds = [];
        foreach ($data['sources']['rss'] ?? [] as $feed) {
            if (empty($feed['url'])) {
                continue;
            }
            $feeds[] = [
                'name' => $feed['name'] ?? $feed['url'],
                'url' => $feed['url'],
            ];
        }

        return new self(
            feeds: $feeds,
            subjectPrefix: $data['mail']['subject_prefix'] ?? '',
            lookbackSeconds: self::parseLookback($data['newsletter']['default_lookback'] ?? '48h'),
        );
    }

    /** Convertit une durée simple ("48h", "2d") en secondes. */
    private static function parseLookback(string $value): int
    {
        if (!preg_match('/^(\d+)([hd])$/', trim($value), $matches)) {
            return 48 * 3600;
        }

        $amount = (int) $matches[1];

        return $matches[2] === 'd' ? $amount * 86400 : $amount * 3600;
    }

    /** @return array<int, array{name: string, url: string}> */
    public function feeds(): array
    {
        return $this->feeds;
    }

    public function subjectPrefix(): string
    {
        return $this->subjectPrefix;
    }

    /** Fenêtre (en secondes) au-delà de laquelle un item est ignoré, même s'il est nouveau. */
    public function lookbackSeconds(): int
    {
        return $this->lookbackSeconds;
    }
}
