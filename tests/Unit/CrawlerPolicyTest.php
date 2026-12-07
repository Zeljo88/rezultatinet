<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CrawlerPolicyTest extends TestCase
{
    public function test_public_search_access_and_targeted_crawler_exclusions(): void
    {
        $lines = file(dirname(__DIR__, 2).'/public/robots.txt', FILE_IGNORE_NEW_LINES);
        $agents = $rules = $sitemaps = [];
        $groupHasRules = false;
        foreach ($lines as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '') {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                if ($groupHasRules) {
                    $agents = [];
                    $groupHasRules = false;
                }
                $agents[] = strtolower($value);
            } elseif (in_array($field, ['allow', 'disallow'], true)) {
                $groupHasRules = true;
                foreach ($agents as $agent) {
                    $rules[$agent][] = [$field, $value];
                }
            } elseif ($field === 'sitemap') {
                $sitemaps[] = $value;
            }
        }

        self::assertContains('https://rezultati.net/sitemap.xml', $sitemaps);
        foreach (['*', 'googlebot', 'google-inspectiontool', 'bingbot'] as $agent) {
            $directives = $rules[$agent] ?? $rules['*'];
            self::assertContains(['allow', '/'], $directives);
            self::assertNotContains(['disallow', '/'], $directives);
        }
        foreach (['baiduspider', 'bytespider', 'petalbot'] as $agent) {
            self::assertSame([['disallow', '/']], $rules[$agent] ?? []);
        }
    }
}
