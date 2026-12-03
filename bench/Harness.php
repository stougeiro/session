<?php declare(strict_types=1);

namespace STDW\Session\Bench;

final class Harness
{
    public const SCHEMA_VERSION = 1;


    public function __construct(
        private string $package
    ) { }


    /**
     * @param array<string, array{
     *   iterations?: int,
     *   samples?: int,
     *   warmup?: int,
     *   optional?: bool,
     *   setup?: callable(): mixed,
     *   run: callable(mixed, int): mixed,
     *   teardown?: callable(mixed): void
     * }> $scenarios
     * @param array{filter?: string|null, iterations?: int|null, samples?: int|null, warmup?: int|null, include_optional?: bool} $options
     * @return array<string, mixed>
     */
    public function run(array $scenarios, array $options = []): array
    {
        $results = [];

        foreach ($scenarios as $name => $scenario) {
            if ( ! $this->matchesFilter($name, $options['filter'] ?? null)) {
                continue;
            }

            if (($scenario['optional'] ?? false) && ! ($options['include_optional'] ?? false)) {
                continue;
            }

            $iterations = $this->positiveInt($options['iterations'] ?? $scenario['iterations'] ?? 1000);
            $sampleCount = $this->positiveInt($options['samples'] ?? $scenario['samples'] ?? 5);
            $warmup = max(0, (int) ($options['warmup'] ?? $scenario['warmup'] ?? 10));
            $samples = [];
            $peakMemory = 0;
            $memoryDelta = 0;

            for ($sample = 0; $sample < $sampleCount; $sample++) {
                if (function_exists('memory_reset_peak_usage')) {
                    memory_reset_peak_usage();
                }

                $memoryBefore = memory_get_usage();
                $state = isset($scenario['setup']) ? ($scenario['setup'])() : null;

                try {
                    for ($i = 0; $i < $warmup; $i++) {
                        ($scenario['run'])($state, $i);
                    }

                    $start = hrtime(true);

                    for ($i = 0; $i < $iterations; $i++) {
                        ($scenario['run'])($state, $i);
                    }

                    $elapsed = (hrtime(true) - $start) / 1e6;
                    $samples[] = $elapsed / $iterations;
                    $peakMemory = max($peakMemory, memory_get_peak_usage(true));
                    $memoryDelta = max($memoryDelta, memory_get_usage() - $memoryBefore);
                } finally {
                    if (isset($scenario['teardown'])) {
                        ($scenario['teardown'])($state);
                    }
                }
            }

            sort($samples);

            $avg = array_sum($samples) / count($samples);
            $median = $this->median($samples);
            $p95 = $this->percentile($samples, 0.95);

            $results[$name] = [
                'iterations' => $iterations,
                'samples' => $sampleCount,
                'warmup' => $warmup,
                'avg_ms' => round($avg, 6),
                'median_ms' => round($median, 6),
                'p95_ms' => round($p95, 6),
                'min_ms' => round(min($samples), 6),
                'max_ms' => round(max($samples), 6),
                'ops_per_sec' => $avg > 0 ? round(1000 / $avg, 2) : 0.0,
                'peak_memory_bytes' => $peakMemory,
                'memory_delta_bytes' => $memoryDelta,
            ];
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'package' => $this->package,
            'php' => PHP_VERSION,
            'environment' => [
                'sapi' => PHP_SAPI,
                'xdebug' => extension_loaded('xdebug') && (string) ini_get('xdebug.mode') !== 'off',
                'pcov' => filter_var(ini_get('pcov.enabled'), FILTER_VALIDATE_BOOL),
                'os' => php_uname(),
            ],
            'options' => [
                'filter' => $options['filter'] ?? null,
                'iterations' => $options['iterations'] ?? null,
                'samples' => $options['samples'] ?? null,
                'warmup' => $options['warmup'] ?? null,
                'include_optional' => $options['include_optional'] ?? false,
            ],
            'results' => $results,
        ];
    }


    /**
     * @param array<string, mixed> $report
     */
    public function table(array $report): string
    {
        $results = $report['results'] ?? [];

        if ($results === []) {
            return "No scenarios matched.\n";
        }

        $lines = [];
        $lines[] = sprintf(
            '%-34s %10s %8s %11s %11s %11s %12s %10s %10s',
            'scenario',
            'iters',
            'samples',
            'avg ms',
            'median ms',
            'p95 ms',
            'ops/sec',
            'peak MB',
            'mem delta KB'
        );
        $lines[] = str_repeat('-', 130);

        foreach ($results as $name => $result) {
            $lines[] = sprintf(
                '%-34s %10d %8d %11.6f %11.6f %11.6f %12.2f %10.2f %10.2f',
                $name,
                $result['iterations'],
                $result['samples'],
                $result['avg_ms'],
                $result['median_ms'],
                $result['p95_ms'],
                $result['ops_per_sec'],
                $result['peak_memory_bytes'] / 1024 / 1024,
                $result['memory_delta_bytes'] / 1024,
            );
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }


    /**
     * @param array<string, mixed> $current
     * @param array<string, mixed> $baseline
     */
    public function comparison(array $current, array $baseline): string
    {
        $currentResults = $current['results'] ?? [];
        $baselineResults = $baseline['results'] ?? [];

        $lines = [];
        $lines[] = sprintf('%-34s %12s %12s %12s', 'scenario', 'current ms', 'baseline ms', 'delta');
        $lines[] = str_repeat('-', 76);

        foreach ($currentResults as $name => $result) {
            if ( ! isset($baselineResults[$name])) {
                continue;
            }

            $base = (float) $baselineResults[$name]['avg_ms'];
            $now = (float) $result['avg_ms'];
            $delta = $base > 0 ? (($now - $base) / $base) * 100 : 0.0;

            $lines[] = sprintf(
                '%-34s %12.6f %12.6f %11.2f%%',
                $name,
                $now,
                $base,
                $delta
            );
        }

        if (count($lines) === 2) {
            return "No comparable scenarios found.\n";
        }

        $lines[] = '';
        $lines[] = 'positive delta means slower; negative delta means faster';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }


    /**
     * @param array<int, float> $values
     */
    private function median(array $values): float
    {
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 0) {
            return ($values[$middle - 1] + $values[$middle]) / 2;
        }

        return $values[$middle];
    }


    /**
     * @param array<int, float> $values
     */
    private function percentile(array $values, float $percentile): float
    {
        $index = (int) ceil($percentile * count($values)) - 1;
        $index = max(0, min($index, count($values) - 1));

        return $values[$index];
    }


    private function positiveInt(mixed $value): int
    {
        return max(1, (int) $value);
    }


    private function matchesFilter(string $name, ?string $filter): bool
    {
        return $filter === null || $filter === '' || str_contains($name, $filter);
    }
}
