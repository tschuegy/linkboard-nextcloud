<?php
declare(strict_types=1);
namespace OCA\LinkBoard\Widget\Widgets;

use OCA\LinkBoard\Widget\AbstractWidget;

/**
 * SiteWatcher (https://github.com/NikKurkov/sitewatcher) public status page.
 *
 * The service URL is the public status page (e.g. https://host/demo); the
 * widget reads its JSON companion at <status page>/data?days=N, which needs
 * no token. Availability is historical over the selected window and shows
 * "Unknown" when the window holds no samples.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
class SiteWatcherWidget extends AbstractWidget {

    private const DAY_OPTIONS = ['1', '7', '30'];

    public function getId(): string { return 'sitewatcher'; }
    public function getLabel(): string { return 'SiteWatcher'; }

    public function getConfigFields(): array {
        return [
            ['key' => 'days', 'label' => 'History window (days)', 'type' => 'select', 'required' => false, 'options' => self::DAY_OPTIONS],
        ];
    }

    public function getAllowedFields(): array { return ['availability', 'failed', 'samples']; }

    public function getFieldLabels(): array {
        return $this->labelsForDays('1');
    }

    public function getFieldLabelsForConfig(array $config): array {
        return $this->labelsForDays($this->days($config));
    }

    public function buildRequests(string $baseUrl, array $config): array {
        $base = preg_replace('/[?#].*$/', '', trim($baseUrl)) ?? '';
        $base = rtrim($base, '/');
        if (str_ends_with($base, '/data')) {
            $base = substr($base, 0, -5);
        }
        return [
            ['url' => $base . '/data?days=' . $this->days($config)],
        ];
    }

    public function mapResponse(array $responses, array $config): array {
        $totals = is_array($responses[0] ?? null) ? ($responses[0]['totals'] ?? null) : null;
        if (!is_array($totals)) {
            return ['availability' => 'Unknown', 'failed' => '—', 'samples' => '—'];
        }

        $samples = (int)($totals['sample_count'] ?? 0);
        $failed = (int)($totals['failed'] ?? 0);
        $percent = $totals['success_percent'] ?? null;

        $availability = ($samples > 0 && is_numeric($percent))
            ? $this->formatPercent((float)$percent)
            : 'Unknown';

        return [
            'availability' => $availability,
            'failed' => $samples > 0 ? (string)$failed : '—',
            'samples' => (string)$samples,
        ];
    }

    private function days(array $config): string {
        $days = (string)($config['days'] ?? '1');
        return in_array($days, self::DAY_OPTIONS, true) ? $days : '1';
    }

    /** @return array<string, string> */
    private function labelsForDays(string $days): array {
        return [
            'availability' => 'Availability (' . $days . 'd)',
            'failed' => 'Failed',
            'samples' => 'Samples',
        ];
    }

    /**
     * Two decimals, trimmed, but never round a non-perfect window up to 100%.
     */
    private function formatPercent(float $percent): string {
        $percent = max(0.0, min(100.0, $percent));
        $value = floor($percent * 100) / 100;
        $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        return $text . '%';
    }
}
