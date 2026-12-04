<?php

namespace App\Console\Commands;

use App\Support\SitemapDates;
use App\Support\SitemapLeaguePolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class RefreshSitemapDates extends Command
{
    protected $signature = 'sitemap:observe';
    protected $description = 'Record material changes to published football pages and child sitemaps';

    public function handle(): int
    {
        $base = rtrim(config('app.url'), '/');
        $lock = fopen(SitemapDates::path().'.lock', 'c');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return self::FAILURE;
        }
        try {
            $old = SitemapDates::read();
            $state = $old;
            $failed = false;
            $active = [];
            $map = $this->xml($this->get($base.'/sitemap-leagues.xml'));
            foreach ($map->url as $entry) {
                $url = (string) $entry->loc;
                if (!str_starts_with($url, $base.'/liga/')) {
                    continue;
                }
                $path = substr($url, strlen($base));
                if (!preg_match('~^/liga/('.SitemapLeaguePolicy::routePattern().')(?:/raspored(?:\\?prikaz=rezultati)?|/strijelci|\\?sezona=\\d{4})?$~D', $path)) {
                    continue;
                }
                $active[$url] = true;
                try {
                    $hash = SitemapDates::fingerprint($this->get($url), $url);
                    $state[$url] = SitemapDates::observe($old[$url] ?? null, $hash);
                } catch (Throwable $e) {
                    $this->warn($path.' unchanged in snapshot. '.$e->getMessage());
                    $failed = true;
                }
            }
            if (!$active) {
                throw new RuntimeException('Empty league inventory');
            }
            foreach (array_keys($state) as $url) {
                if (str_starts_with($url, $base.'/liga/') && !isset($active[$url])) {
                    unset($state[$url]);
                }
            }
            // Publish page dates first so the index tracks the actual resulting XML.
            SitemapDates::save($state);
            foreach (['leagues', 'teams', 'blog', 'matches'] as $name) {
                $url = $base.'/sitemap-'.$name.'.xml';
                try {
                    $xml = $this->get($url);
                    $this->xml($xml);
                    $state[$url] = SitemapDates::observe($old[$url] ?? null, hash('sha256', $xml));
                } catch (Throwable $e) {
                    $this->warn($name.' sitemap unchanged in snapshot. '.$e->getMessage());
                    $failed = true;
                }
            }
            SitemapDates::save($state);
            $this->info(count($active).' football URLs checked, '.count(array_filter(array_column($state, 'date'))).' dated entries including child files.');

            return $failed ? self::FAILURE : self::SUCCESS;
        } finally {
            fclose($lock);
        }
    }

    private function get(string $url): string
    {
        $response = Http::withoutRedirecting()->connectTimeout(4)->timeout(12)
            ->withUserAgent('RezultatiNet-Sitemap/1.0')->get($url);
        if (!$response->ok()) {
            throw new RuntimeException('HTTP '.$response->status());
        }

        return $response->body();
    }

    private function xml(string $body): \SimpleXMLElement
    {
        $xml = simplexml_load_string($body, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'urlset') {
            throw new RuntimeException('Invalid sitemap XML');
        }

        return $xml;
    }
}
