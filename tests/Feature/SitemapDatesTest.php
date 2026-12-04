<?php

namespace Tests\Feature;

use App\Support\SitemapDates;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SitemapDatesTest extends TestCase
{
    public function test_public_changes_advance_dates_but_replay_archives_and_failures_do_not(): void
    {
        $dir = sys_get_temp_dir().'/dates-'.bin2hex(random_bytes(8));
        mkdir($dir.'/app', 0700, true);
        $this->app->useStoragePath($dir);
        $base = url('/');
        config(['app.url' => $base]);
        $hub = $base.'/liga/hnl';
        $archive = $hub.'?sezona=2025';
        $map = $base.'/sitemap-leagues.xml';
        $content = '<a href="/one">1–0</a>';
        $fail = false;
        $includeArchive = true;
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($hub, $archive, $map, &$content, &$fail, &$includeArchive) {
            $url = $request->url();
            if ($url === $map) {
                $date = SitemapDates::date(SitemapDates::read(), $hub);
                $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$hub.'</loc>'
                    .($date ? '<lastmod>'.$date.'</lastmod>' : '').'</url>'
                    .($includeArchive ? '<url><loc>'.$archive.'</loc></url>' : '').'</urlset>';
                return Http::response($xml);
            }
            if (str_ends_with($url, '.xml')) {
                return Http::response('<urlset/>');
            }
            if ($url === $hub && $fail) {
                return Http::response('Unavailable', 503);
            }
            return Http::response('<link rel="canonical" href="'.$url.'"><main wire:id="'.uniqid().'"><h1>HNL</h1>'
                .'<span data-sitemap-ignore>'.now().'</span>'.($url === $archive ? 'Final' : $content).'</main>');
        });
        $run = fn () => $this->artisan('sitemap:observe')->assertSuccessful()->run();
        $date = fn ($url) => SitemapDates::date(SitemapDates::read(), $url);
        $this->travelTo(now('UTC')->setDate(2026, 12, 4)->startOfDay());
        $run();
        $this->assertNull($date($hub));
        $this->travel(4)->hours();
        $run();
        $this->assertNull($date($hub));
        $content = '<a href="/one">1–1</a>';
        $run();
        $this->assertSame('2026-12-04', $date($hub));
        $this->assertSame($date($hub), $date($map));
        $this->get('/sitemap.xml')->assertOk()->assertSee('<lastmod>2026-12-04</lastmod>', false);
        $this->travel(21)->hours();
        $run();
        $this->assertSame('2026-12-04', $date($hub));
        $content = '<a href="/two">1–1</a>';
        $run();
        $this->assertSame('2026-12-05', $date($hub));
        $this->assertNull($date($archive));
        $this->assertSame($date($hub), $date($map));
        $this->travel(23)->hours();
        $content = 'Postponed';
        $run();
        $this->assertSame('2026-12-06', $date($hub));
        $includeArchive = false;
        $fail = true;
        $this->artisan('sitemap:observe')->assertFailed()->run();
        $this->assertSame('2026-12-06', $date($hub));
        $this->assertArrayNotHasKey($archive, SitemapDates::read());
        $this->assertNull($date($base.'/sitemap-blog.xml'));
        unlink(SitemapDates::path());
        unlink(SitemapDates::path().'.lock');
        rmdir($dir.'/app');
        rmdir($dir);
    }
}
