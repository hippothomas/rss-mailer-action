<?php

declare(strict_types=1);

namespace Newsletter;

/** Récupère et parse un flux RSS 2.0 ou Atom en une liste de FeedItem. */
final class FeedReader
{
    /**
     * @param array{name: string, url: string} $feed
     * @return FeedItem[]
     */
    public function fetch(array $feed): array
    {
        $xml = $this->download($feed['url']);
        if ($xml === null) {
            return [];
        }

        $document = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NOCDATA);
        if ($document === false) {
            return [];
        }

        return match (true) {
            isset($document->channel) => $this->parseRss($document, $feed['name']),
            isset($document->entry) => $this->parseAtom($document, $feed['name']),
            default => [],
        };
    }

    private function download(string $url): ?string
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'newsletter-php/1.0',
            CURLOPT_ENCODING => '', // laisse curl décompresser gzip/br automatiquement
        ]);

        $content = curl_exec($handle);
        $httpCode = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        return ($content !== false && $httpCode === 200) ? $content : null;
    }

    /** @return FeedItem[] */
    private function parseRss(\SimpleXMLElement $document, string $sourceName): array
    {
        $items = [];
        foreach ($document->channel->item as $item) {
            $items[] = new FeedItem(
                sourceName: $sourceName,
                title: trim((string) $item->title),
                link: trim((string) $item->link),
                publishedAt: $this->parseDate((string) $item->pubDate),
            );
        }

        return $items;
    }

    /** @return FeedItem[] */
    private function parseAtom(\SimpleXMLElement $document, string $sourceName): array
    {
        $items = [];
        foreach ($document->entry as $entry) {
            $items[] = new FeedItem(
                sourceName: $sourceName,
                title: trim((string) $entry->title),
                link: $this->atomLink($entry),
                publishedAt: $this->parseDate((string) ($entry->published ?? $entry->updated)),
            );
        }

        return $items;
    }

    private function atomLink(\SimpleXMLElement $entry): string
    {
        foreach ($entry->link as $link) {
            $rel = (string) $link['rel'];
            if ($rel === '' || $rel === 'alternate') {
                return (string) $link['href'];
            }
        }

        return '';
    }

    private function parseDate(string $value): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? (new \DateTimeImmutable())->setTimestamp($timestamp) : null;
    }
}
