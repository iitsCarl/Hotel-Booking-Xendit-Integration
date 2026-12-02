<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

/**
 * Reading of the import report (LegacyImporter::REPORT) for the screen: the
 * notes grouped by kind, those asking for something to be done on the new
 * site first, and the main figures of what was imported.
 */
final class ImportReport
{
    /** Notes asking the administrator to act on the new site. */
    public const ACTIONS = [
        'paypal_credentials_needed', 'check_details_needed', 'captcha_keys_v3_needed', 'site_settings_not_written', 'password_reset',
        'bookings_to_place', 'booking_room_missing', 'file_missing', 'facility_icon', 'capacity_limited', 'rates_without_room',
        'tax_included_and_added', 'plan_average', 'plan_occupancy', 'plan_days', 'plan_arrival_days', 'overlapping_periods',
        'service_tax', 'service_type_unknown', 'session_without_hour', 'page_model_replaced', 'widget_dropped'
    ];

    /** Main figures: kind => [step, counts added up]. */
    public const TOTALS = [
        'users' => ['users', ['users', 'users_merged']],
        'hotels' => ['catalogue', ['hotels']],
        'rooms' => ['catalogue', ['rooms']],
        'rates' => ['rates', ['rates']],
        'services' => ['extras', ['services']],
        'activities' => ['activities', ['activities']],
        'bookings' => ['bookings', ['bookings']],
        'pages' => ['content', ['pages', 'pages_updated']],
        'articles' => ['content', ['articles']],
        'comments' => ['content', ['comments']]
    ];

    /**
     * Notes grouped by code: those to act on first, then in the order of the steps.
     *
     * @return array<int,array{code:string,step:string,action:bool,count:int,items:array<int,array<string,mixed>>}>
     */
    public static function groups(array $report): array
    {
        $groups = [];
        $order = array_flip(LegacyImporter::STEPS);
        foreach ((array) ($report['steps'] ?? []) as $step => $entry) {
            foreach ((array) ($entry['notes'] ?? []) as $note) {
                if (!is_array($note) || !isset($note['code']) || !is_string($note['code'])) {
                    continue;
                }
                $code = $note['code'];
                if (!isset($groups[$code])) {
                    $groups[$code] = ['code' => $code, 'step' => (string) $step, 'action' => in_array($code, self::ACTIONS, true), 'count' => 0, 'items' => []];
                }
                // A note of a batch may stand for several items.
                $groups[$code]['count'] += isset($note['count']) && is_numeric($note['count']) ? max(0, (int) $note['count']) : 1;
                $groups[$code]['items'][] = array_diff_key($note, ['step' => true, 'code' => true]);
            }
        }
        $groups = array_values($groups);
        usort($groups, static function (array $a, array $b) use ($order): int {
            return [$a['action'] ? 0 : 1, $order[$a['step']] ?? 99, $a['code']] <=> [$b['action'] ? 0 : 1, $order[$b['step']] ?? 99, $b['code']];
        });

        return $groups;
    }

    /**
     * Main figures of what was imported, those at zero left out.
     *
     * @return array<string,int>
     */
    public static function totals(array $report): array
    {
        $totals = [];
        foreach (self::TOTALS as $kind => [$step, $counts]) {
            $total = 0;
            foreach ($counts as $count) {
                $total += (int) ($report['steps'][$step]['counts'][$count] ?? 0);
            }
            if ($total > 0) {
                $totals[$kind] = $total;
            }
        }

        return $totals;
    }

    /**
     * State of each step: done, paused (to go on) or waiting.
     *
     * @return array<string,string>
     */
    public static function states(array $report): array
    {
        $states = [];
        foreach (LegacyImporter::STEPS as $step) {
            $entry = $report['steps'][$step] ?? null;
            $states[$step] = !is_array($entry) ? 'waiting' : (!empty($entry['complete']) ? 'done' : 'paused');
        }

        return $states;
    }
}
