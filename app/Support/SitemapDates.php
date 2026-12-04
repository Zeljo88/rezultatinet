<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use RuntimeException;

/** Persistent observations on this single-host deployment. Requests only read the snapshot. */
final class SitemapDates
{
    public static function path(): string
    {
        return storage_path('app/sitemap-dates.json');
    }

    public static function read(): array
    {
        $path = self::path();
        return is_file($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
    }

    public static function save(array $state): void
    {
        File::replace(self::path(), json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 0644);
    }

    public static function date(array $state, string $url): ?string
    {
        $date = $state[$url]['date'] ?? '';
        return MatchTime::isValidDate($date) && $date <= now('UTC')->toDateString() ? $date : null;
    }

    public static function observe(?array $previous, string $hash): array
    {
        $now = now('UTC');
        // A first observation cannot establish a historical modification date.
        // After a long outage, avoid dating changes that may have happened days earlier.
        $date = $previous['date'] ?? null;
        if (($previous['hash'] ?? null) !== $hash) {
            $date = ($previous['seen'] ?? 0) >= $now->timestamp - 86400
                ? $now->toDateString() : null;
        }

        return ['hash' => $hash, 'seen' => $now->timestamp, 'date' => $date];
    }

    /** Ignore poll timestamps, Livewire hydration data, random IDs and presentation markup. */
    public static function fingerprint(string $html, string $url): string
    {
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $main = $xpath->query('//main')->item(0);
        $canonical = $xpath->query('//link[@rel="canonical"]/@href')->item(0)?->nodeValue;
        if (!$main || !$xpath->query('.//h1', $main)->length || $canonical !== $url) {
            throw new RuntimeException('Missing league content or unexpected canonical URL');
        }
        foreach ($xpath->query('.//*[@data-sitemap-ignore] | .//script | .//style | .//template', $main) as $node) {
            $node->parentNode->removeChild($node);
        }
        $parts = [$xpath->evaluate('string(//title)')];
        foreach ($xpath->query('.//text() | .//a/@href | .//time/@datetime', $main) as $node) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->nodeValue));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }
}
