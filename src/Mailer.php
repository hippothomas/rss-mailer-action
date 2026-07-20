<?php

declare(strict_types=1);

namespace Newsletter;

use PHPMailer\PHPMailer\PHPMailer;

/** Envoie la liste des nouveaux liens par email via SMTP. */
final class Mailer
{
    /** @param FeedItem[] $items */
    public function send(array $items, string $subjectPrefix): void
    {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $this->env('SMTP_HOST');
        $mailer->Port = (int) ($this->env('SMTP_PORT', required: false) ?: 587);
        $mailer->SMTPAuth = true;
        $mailer->Username = $this->env('SMTP_USERNAME');
        $mailer->Password = $this->env('SMTP_PASSWORD');
        $mailer->SMTPSecure = $mailer->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->CharSet = 'UTF-8';

        $mailer->setFrom($this->env('MAIL_FROM_EMAIL'), $this->env('MAIL_FROM_NAME', required: false) ?: 'Newsletter');
        foreach ($this->recipients() as $recipient) {
            $mailer->addAddress($recipient);
        }

        $mailer->Subject = trim($subjectPrefix . ' ' . count($items) . ' nouveau(x) lien(s)');
        $mailer->isHTML(true);
        $mailer->Body = $this->buildBody($items);

        $mailer->send();
    }

    /** @param FeedItem[] $items */
    private function buildBody(array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            $date = $item->publishedAt?->format('d/m/Y H:i') ?? '';
            $rows .= sprintf(
                '<li><a href="%s">%s</a> — <em>%s</em>%s</li>' . "\n",
                htmlspecialchars($item->link),
                htmlspecialchars($item->title),
                htmlspecialchars($item->sourceName),
                $date !== '' ? " ({$date})" : '',
            );
        }

        return "<ul>\n{$rows}</ul>";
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
