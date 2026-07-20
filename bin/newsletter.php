#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Newsletter\Config;
use Newsletter\FeedReader;
use Newsletter\Mailer;
use Newsletter\SeenStore;
use Symfony\Component\Dotenv\Dotenv;

// Charge .env (valeurs d'exemple) puis .env.local (vraies valeurs, non versionné).
// Les variables d'environnement réelles (secrets GitHub Actions) restent prioritaires.
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    (new Dotenv())->usePutenv()->loadEnv($envFile);
}

$options = getopt('', ['config::', 'state::']);
$configPath = $options['config'] ?? 'config.yaml';
$statePath = $options['state'] ?? 'state/seen.json';

$config = Config::fromFile($configPath);
$seenStore = new SeenStore($statePath);
$reader = new FeedReader();

$oldestAllowed = (new DateTimeImmutable())->modify('-' . $config->lookbackSeconds() . ' seconds');

$newItems = [];
foreach ($config->feeds() as $feed) {
    foreach ($reader->fetch($feed) as $item) {
        $isRecentEnough = $item->publishedAt === null || $item->publishedAt >= $oldestAllowed;

        if ($seenStore->isNew($item) && $isRecentEnough) {
            $newItems[] = $item;
        }
    }
}

if ($newItems === []) {
    echo "Aucun nouveau lien.\n";
    exit(0);
}

// On ne marque les items comme "vus" qu'une fois le mail envoyé avec succès,
// pour pouvoir réessayer au prochain run en cas d'échec SMTP.
(new Mailer())->send($newItems, $config->subjectPrefix(), count($config->feeds()));

foreach ($newItems as $item) {
    $seenStore->markSeen($item);
}
$seenStore->save();

printf("%d nouveau(x) lien(s) envoyé(s) par mail.\n", count($newItems));
