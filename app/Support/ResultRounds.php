<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class ResultRounds
{
    /** Input is the season's completed fixtures, newest first. Only IDs from
     * the selected page will be hydrated with teams, scores and match routes.
     */
    public static function pages(Collection $rows): array
    {
        $pages = [];
        $unknown = [];
        foreach ($rows as $row) {
            $round = trim((string) $row->round);
            if ($round === '') {
                $unknown[] = $row->id;
                continue;
            }
            $identity = self::identity($round);
            $key = $identity['key'];
            $pages[$key] ??= $identity + ['ids' => [], 'times' => []];
            $pages[$key]['ids'][] = $row->id;
            $pages[$key]['times'][] = strtotime($row->kick_off);
        }

        // A late catch-up or an early game from a much higher round should
        // not displace the round being played. Use the middle kickoff, then
        // keep the selector in numerical order within each competition stage.
        $stages = [];
        foreach ($pages as &$page) {
            $page['time'] = $page['times'][intdiv(count($page['times']), 2)];
            $stage = $page['stage'];
            $stages[$stage] = max($stages[$stage] ?? PHP_INT_MIN, $page['time']);
        }
        unset($page);
        usort($pages, static fn ($a, $b) => ($stages[$b['stage']] <=> $stages[$a['stage']])
            ?: strcmp($a['stage'], $b['stage']) ?: ($b['number'] <=> $a['number']));
        $default = 0;
        foreach ($pages as $i => $page) {
            if ($page['time'] > $pages[$default]['time']) {
                $default = $i;
            }
        }

        // Never invent a round for unclassified games. Retain bounded pages
        // and the old numbered links for seasons without round data.
        foreach (array_chunk($unknown, 30) as $i => $ids) {
            $pages[] = ['key' => 'ostalo-'.($i + 1), 'label' => 'Bez oznake kola'.(count($unknown) > 30 ? ' · '.($i + 1) : ''), 'ids' => $ids];
        }
        return [$pages, $default];
    }

    /** Both tabs use the same URL key for a round, including named cup stages. */
    public static function identity(string $round): array
    {
        $round = trim($round);
        $key = 'naziv-'.$round;
        $label = $round;
        $stage = $round;
        $number = 0;
        if (preg_match('/^(?:(.+?)\s*-\s*)?(\d+)(?:\.\s*kolo)?$/iu', $round, $m)) {
            $number = (int) $m[2];
            $stage = in_array($m[1], ['', 'Regular Season', 'FBiH', 'RS'], true) ? '' : $m[1];
            $key = $stage === '' ? (string) $number : 'faza-'.$stage.'-'.$number;
            $prefix = $stage === 'League Stage' ? 'Ligaška faza' : $stage;
            $label = ($prefix === '' ? '' : $prefix.' · ').$number.'. kolo';
        }
        return compact('key', 'label', 'stage', 'number');
    }
}
