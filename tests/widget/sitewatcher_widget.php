<?php

declare(strict_types=1);

use OCA\LinkBoard\Widget\WidgetRegistry;
use OCA\LinkBoard\Widget\Widgets\SiteWatcherWidget;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// SPDX-License-Identifier: AGPL-3.0-or-later

function expectSameValue(mixed $expected, mixed $actual, string $description): void {
    if ($expected !== $actual) {
        throw new \RuntimeException($description . ' (expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true) . ')');
    }
}

$widget = new SiteWatcherWidget();

// --- Registration ---------------------------------------------------------

expectSameValue(true, (new WidgetRegistry())->get('sitewatcher') instanceof SiteWatcherWidget, 'Widget is not registered');

// --- Request URL ------------------------------------------------------------

$url = fn (string $base, array $config = []): string => $widget->buildRequests($base, $config)[0]['url'];
expectSameValue('https://monitoring.kurkov.dev/demo/data?days=1', $url('https://monitoring.kurkov.dev/demo'), 'Default window');
expectSameValue('https://monitoring.kurkov.dev/demo/data?days=1', $url('https://monitoring.kurkov.dev/demo/'), 'Trailing slash');
expectSameValue('https://monitoring.kurkov.dev/demo/data?days=7', $url('https://monitoring.kurkov.dev/demo?days=30', ['days' => '7']), 'Query string on the status page URL');
expectSameValue('https://monitoring.kurkov.dev/demo/data?days=30', $url('https://monitoring.kurkov.dev/demo/data', ['days' => '30']), 'URL already ends with /data');
expectSameValue('https://monitoring.kurkov.dev/demo/data?days=1', $url('https://monitoring.kurkov.dev/demo', ['days' => '2']), 'Unsupported window falls back to 1 day');

// --- Labels -----------------------------------------------------------------

expectSameValue('Availability (7d)', $widget->getFieldLabelsForConfig(['days' => '7'])['availability'], 'Label names the window');
expectSameValue($widget->getAllowedFields(), array_keys($widget->getFieldLabels()), 'Every field has a label');

// --- Mapping ----------------------------------------------------------------

$totals = fn (array $t): array => $widget->mapResponse([['days' => 1, 'totals' => $t, 'domains' => []]], []);

expectSameValue(
    ['availability' => '99.68%', 'failed' => '4', 'samples' => '1257'],
    $totals(['successful' => 1253, 'failed' => 4, 'unknown' => 0, 'sample_count' => 1257, 'success_percent' => 99.68178202068417]),
    'Live demo payload'
);
expectSameValue('99.99%', $totals(['failed' => 1, 'sample_count' => 100000, 'success_percent' => 99.999])['availability'], 'Never rounds up to 100%');
expectSameValue('100%', $totals(['failed' => 0, 'sample_count' => 10, 'success_percent' => 100])['availability'], 'Perfect window');
expectSameValue('50%', $totals(['failed' => 1, 'sample_count' => 2, 'success_percent' => 50.0])['availability'], 'Trailing zeros trimmed');
expectSameValue(
    ['availability' => 'Unknown', 'failed' => '—', 'samples' => '0'],
    $totals(['failed' => 0, 'sample_count' => 0, 'success_percent' => 0]),
    'Empty window is unknown, not 0% or 100%'
);
expectSameValue('Unknown', $totals(['failed' => 0, 'sample_count' => 5, 'success_percent' => null])['availability'], 'Null percent');
expectSameValue(
    ['availability' => 'Unknown', 'failed' => '—', 'samples' => '—'],
    $widget->mapResponse([['unexpected' => true]], []),
    'Missing totals'
);
expectSameValue('Unknown', $widget->mapResponse([null], [])['availability'], 'Non-array response');

echo "sitewatcher_widget: OK\n";
