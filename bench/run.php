<?php declare(strict_types=1);

use STDW\Session\Bench\Harness;

$autoload = __DIR__ . '/../vendor/autoload.php';

if ( ! is_file($autoload)) {
    fwrite(STDERR, "Run composer install before using the benchmark.\n");
    exit(1);
}

require $autoload;
require __DIR__ . '/Harness.php';

$options = [
    'filter' => null,
    'iterations' => null,
    'samples' => null,
    'warmup' => null,
    'json' => false,
    'include_optional' => false,
    'save' => null,
    'baseline' => null,
];

$args = array_slice($argv, 1);

for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];

    if ($arg === '--json') {
        $options['json'] = true;
        continue;
    }

    if ($arg === '--include-optional') {
        $options['include_optional'] = true;
        continue;
    }

    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, implode(PHP_EOL, [
            'Usage: composer bench -- [options]',
            '',
            'Options:',
            '  --filter=text',
            '  --iterations=N',
            '  --samples=N',
            '  --warmup=N',
            '  --save=file.json',
            '  --baseline=file.json',
            '  --include-optional',
            '  --json',
        ]) . PHP_EOL);
        exit(0);
    }

    $matched = false;

    foreach (['filter', 'iterations', 'samples', 'warmup', 'save', 'baseline'] as $name) {
        $prefix = '--' . $name . '=';

        if (str_starts_with($arg, $prefix)) {
            $value = substr($arg, strlen($prefix));

            if ($value === '') {
                fwrite(STDERR, "Option --{$name} requires a value.\n");
                exit(2);
            }

            $options[$name] = in_array($name, ['iterations', 'samples', 'warmup'], true)
                ? (int) $value
                : $value;
            $matched = true;

            break;
        }
    }

    if ( ! $matched) {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

$composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true);
$package = is_array($composer) && isset($composer['name']) ? (string) $composer['name'] : 'stougeiro/session';
$scenarios = require __DIR__ . '/scenarios.php';

$harness = new Harness($package);
$report = $harness->run($scenarios, $options);

$report['commit'] = trim((string) shell_exec('git rev-parse --short HEAD 2>/dev/null'));
$report['generated_at'] = gmdate('c');

if ($options['save'] !== null) {
    $encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if ($encoded === false || file_put_contents($options['save'], $encoded . PHP_EOL) === false) {
        fwrite(STDERR, "Unable to save benchmark report to {$options['save']}.\n");
        exit(1);
    }
}

if ($options['json']) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    if ($options['save'] !== null) {
        fwrite(STDERR, "Saved report to {$options['save']}.\n");
    }

    exit(0);
}

echo "Package: {$package}\n";
echo 'PHP: ' . PHP_VERSION . ' (' . PHP_SAPI . ')' . "\n";
echo 'Commit: ' . ($report['commit'] !== '' ? $report['commit'] : 'unknown') . "\n";
echo 'Generated: ' . $report['generated_at'] . "\n";
echo 'Environment: xdebug=' . ($report['environment']['xdebug'] ? 'on' : 'off')
    . ' pcov=' . ($report['environment']['pcov'] ? 'on' : 'off')
    . ' os=' . $report['environment']['os'] . "\n\n";

echo $harness->table($report);

if ($options['baseline'] !== null) {
    $baselineJson = file_get_contents($options['baseline']);

    if ($baselineJson === false) {
        fwrite(STDERR, "Unable to read baseline file {$options['baseline']}.\n");
        exit(1);
    }

    $baseline = json_decode($baselineJson, true);

    if ( ! is_array($baseline)) {
        fwrite(STDERR, "Baseline file {$options['baseline']} is not valid JSON.\n");
        exit(1);
    }

    echo "\nComparison against {$options['baseline']}:\n\n";
    echo $harness->comparison($report, $baseline);
}

if ($options['save'] !== null) {
    echo "Saved report to {$options['save']}.\n";
}
