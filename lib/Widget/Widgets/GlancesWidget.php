<?php
declare(strict_types=1);
namespace OCA\LinkBoard\Widget\Widgets;

use OCA\LinkBoard\Widget\AbstractWidget;

class GlancesWidget extends AbstractWidget {

    public function getId(): string { return 'glances'; }
    public function getLabel(): string { return 'Glances'; }

    public function getConfigFields(): array { return []; }

    public function getAllowedFields(): array { return ['cpu', 'mem', 'swap']; }

    public function getFieldLabels(): array {
        return ['cpu' => 'CPU', 'mem' => 'Memory', 'swap' => 'Swap'];
    }

    /**
     * Glances 5 serves its REST API only under /api/5, Glances 4 only under
     * /api/4 (issue #24). Probe v5 first; the probe is optional so that a v4
     * server falls back instead of failing the widget.
     */
    public function buildRequests(string $baseUrl, array $config): array {
        return [
            ['url' => rtrim($baseUrl, '/') . '/api/5/quicklook', '_optional' => true],
        ];
    }

    public function buildFollowUpRequests(array $responses, string $baseUrl, array $config): array {
        $base = rtrim($baseUrl, '/');
        if (self::probeFailed($responses)) {
            // Not a Glances 5: fetch everything from the v4 API. These requests
            // are not optional, so a real failure (auth, unreachable) is reported.
            return [
                ['url' => $base . '/api/4/quicklook'],
                ['url' => $base . '/api/4/mem'],
                ['url' => $base . '/api/4/memswap'],
            ];
        }
        return [
            ['url' => $base . '/api/5/mem'],
            ['url' => $base . '/api/5/memswap'],
        ];
    }

    public function mapResponse(array $responses, array $config): array {
        // v4 fallback: [failed probe, quicklook, mem, memswap]; v5: [quicklook, mem, memswap]
        $offset = self::probeFailed($responses) ? 1 : 0;
        $cpu = round((float)($responses[$offset]['cpu'] ?? 0), 1);
        $mem = round((float)($responses[$offset + 1]['percent'] ?? 0), 1);
        $swap = round((float)($responses[$offset + 2]['percent'] ?? 0), 1);
        return [
            'cpu' => $cpu . '%',
            'mem' => $mem . '%',
            'swap' => $swap . '%',
        ];
    }

    private static function probeFailed(array $responses): bool {
        return is_array($responses[0] ?? null) && array_key_exists('_probe_failure', $responses[0]);
    }
}
