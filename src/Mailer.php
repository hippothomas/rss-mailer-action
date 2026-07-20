<?php

declare(strict_types=1);

namespace Newsletter;

use PHPMailer\PHPMailer\PHPMailer;

/** Envoie la liste des nouveaux liens par email via SMTP. */
final class Mailer
{
    private const TEMPLATE_PATH = __DIR__ . '/../newsletter-template.html';

    private const ARTICLE_START = '<!-- ARTICLE:START -->';
    private const ARTICLE_END = '<!-- ARTICLE:END -->';

    /** @var array<int, string> Noms des mois en français, indexés de 1 à 12. */
    private const MONTHS = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
        5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
        9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

    /** @param FeedItem[] $items */
    public function send(array $items, string $subjectPrefix, int $feedCount = 0): void
    {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $this->env('SMTP_HOST');
        $mailer->Port = (int) ($this->env('SMTP_PORT', required: false) ?: 587);

        // Chiffrement : tls (STARTTLS), ssl (SMTPS/465) ou none. Par défaut, déduit du port.
        $encryption = strtolower($this->env('SMTP_ENCRYPTION', required: false))
            ?: ($mailer->Port === 465 ? 'ssl' : 'tls');
        $mailer->SMTPSecure = match ($encryption) {
            'none', 'off', 'false' => '',
            'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
            default => PHPMailer::ENCRYPTION_STARTTLS,
        };
        if ($mailer->SMTPSecure === '') {
            $mailer->SMTPAutoTLS = false; // n'essaie pas STARTTLS même si le serveur l'annonce (ex. Mailpit).
        }

        // Auth activée par défaut ; désactivable pour un serveur de test (ex. Mailpit).
        $mailer->SMTPAuth = filter_var($this->env('SMTP_AUTH', required: false) ?: 'true', FILTER_VALIDATE_BOOL);
        if ($mailer->SMTPAuth) {
            $mailer->Username = $this->env('SMTP_USERNAME');
            $mailer->Password = $this->env('SMTP_PASSWORD');
        }
        $mailer->CharSet = 'UTF-8';

        $mailer->setFrom($this->env('MAIL_FROM_EMAIL'), $this->env('MAIL_FROM_NAME', required: false) ?: 'Newsletter');
        foreach ($this->recipients() as $recipient) {
            $mailer->addAddress($recipient);
        }

        $mailer->Subject = trim($subjectPrefix . ' ' . count($items) . ' nouveau(x) lien(s)');
        $mailer->isHTML(true);
        $mailer->Body = $this->buildBody($items, $feedCount);

        $mailer->send();
    }

    /** @param FeedItem[] $items */
    private function buildBody(array $items, int $feedCount): string
    {
        $template = file_get_contents(self::TEMPLATE_PATH);
        if ($template === false) {
            throw new \RuntimeException('Template email introuvable : ' . self::TEMPLATE_PATH);
        }

        $articleTemplate = $this->extractArticleTemplate($template);

        $articles = '';
        foreach ($items as $item) {
            $articles .= strtr($articleTemplate, [
                '{{SOURCE}}' => htmlspecialchars($item->sourceName),
                '{{LINK}}' => htmlspecialchars($item->link),
                '{{TITLE}}' => htmlspecialchars($item->title),
                '{{DATE}}' => htmlspecialchars($this->formatItemDate($item->publishedAt)),
            ]);
        }

        $body = $this->replaceArticleBlock($template, $articles);

        return strtr($body, [
            '{{EDITION_DATE}}' => htmlspecialchars($this->formatFrenchDate(new \DateTimeImmutable())),
            '{{SELECTED_COUNT}}' => (string) count($items),
            '{{FEED_COUNT}}' => (string) $feedCount,
        ]);
    }

    /** Récupère le bloc d'un article situé entre les marqueurs ARTICLE:START / ARTICLE:END. */
    private function extractArticleTemplate(string $template): string
    {
        $start = strpos($template, self::ARTICLE_START);
        $end = strpos($template, self::ARTICLE_END);
        if ($start === false || $end === false || $end < $start) {
            throw new \RuntimeException('Marqueurs ARTICLE:START / ARTICLE:END absents du template.');
        }

        $start += strlen(self::ARTICLE_START);

        return substr($template, $start, $end - $start);
    }

    /** Remplace le bloc entre marqueurs (marqueurs compris) par les articles rendus. */
    private function replaceArticleBlock(string $template, string $articles): string
    {
        $start = strpos($template, self::ARTICLE_START);
        $end = strpos($template, self::ARTICLE_END) + strlen(self::ARTICLE_END);

        return substr($template, 0, $start) . $articles . substr($template, $end);
    }

    /** Ex. : "20 juillet 2026". */
    private function formatFrenchDate(\DateTimeImmutable $date): string
    {
        return sprintf(
            '%d %s %d',
            (int) $date->format('j'),
            self::MONTHS[(int) $date->format('n')],
            (int) $date->format('Y'),
        );
    }

    /** Ex. : "19 juillet 2026 · 07:23" (chaîne vide si la date est inconnue). */
    private function formatItemDate(?\DateTimeImmutable $date): string
    {
        if ($date === null) {
            return '';
        }

        return $this->formatFrenchDate($date) . ' · ' . $date->format('H:i');
    }

    /** @return string[] */
    private function recipients(): array
    {
        return array_filter(array_map('trim', explode(',', $this->env('NEWSLETTER_RECIPIENTS'))));
    }

    private function env(string $name, bool $required = true): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            if ($required) {
                throw new \RuntimeException("Variable d'environnement manquante : {$name}");
            }

            return '';
        }

        return $value;
    }
}
