<?php

declare(strict_types=1);

use OCA\LinkBoard\Widget\Widgets\GlancesWidget;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// SPDX-License-Identifier: AGPL-3.0-or-later

function expectSameValue(mixed $expected, mixed $actual, string $description): void {
    if ($expected !== $actual) {
        throw new \RuntimeException($description . ' (expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true) . ')');
    }
}

$widget = new GlancesWidget();
$base = 'http://server1.home.arpa:61208/';

// --- Probe ---------------------------------------------------------------

// Glances 5 serves only /api/5, Glances 4 only /api/4 (issue #24). The first
// request probes v5 and must not fail the widget when the server is a v4.
$requests = $widget->buildRequests($base, []);
expectSameValue(1, count($requests), 'Expected a single v5 probe request');
expectSameValue('http://server1.home.arpa:61208/api/5/quicklook', $requests[0]['url'], 'Probe targets the wrong URL');
expectSameValue(true, $requests[0]['_optional'] ?? false, 'Probe must be optional');

// --- Glances 5 ------------------------------------------------------------

$v5Probe = ['cpu' => 12.34, 'mem' => 50.0];
$followUps = $widget->buildFollowUpRequests([$v5Probe], $base, []);
expectSameValue(
    ['http://server1.home.arpa:61208/api/5/mem', 'http://server1.home.arpa:61208/api/5/memswap'],
    array_column($followUps, 'url'),
    'v5 follow-ups target the wrong URLs'
);
foreach ($followUps as $spec) {
    expectSameValue(false, !empty($spec['_optional']), 'v5 follow-ups must surface errors');
}
expectSameValue(
    ['cpu' => '12.3%', 'mem' => '41.2%', 'swap' => '3%'],
    $widget->mapResponse([$v5Probe, ['percent' => 41.2], ['percent' => 3.0]], []),
    'v5 responses mapped incorrectly'
);

// A v5 plugin that has not published yet answers `200 null`: still v5.
$followUps = $widget->buildFollowUpRequests([null], $base, []);
expectSameValue('http://server1.home.arpa:61208/api/5/mem', $followUps[0]['url'], 'A null v5 payload fell back to v4');

// --- Glances 4 ------------------------------------------------------------

$failedProbe = ['_probe_failure' => 'HTTP 404'];
$followUps = $widget->buildFollowUpRequests([$failedProbe], $base, []);
expectSameValue(
    [
        'http://server1.home.arpa:61208/api/4/quicklook',
        'http://server1.home.arpa:61208/api/4/mem',
        'http://server1.home.arpa:61208/api/4/memswap',
    ],
    array_column($followUps, 'url'),
    'v4 fallback targets the wrong URLs'
);
foreach ($followUps as $spec) {
    expectSameValue(false, !empty($spec['_optional']), 'v4 fallback must surface errors');
}
expectSameValue(
    ['cpu' => '7.5%', 'mem' => '60%', 'swap' => '0%'],
    $widget->mapResponse([$failedProbe, ['cpu' => 7.5], ['percent' => 60], ['percent' => 0]], []),
    'v4 responses mapped incorrectly'
);

echo "glances widget tests passed\n";
