<?php

declare(strict_types=1);

$report = simplexml_load_file($argv[1]);
if ($report === false || !isset($report->project->metrics)) {
    throw new RuntimeException('A Clover coverage report is required.');
}

$targets = [
    '/src/SmartCaptchaClient.php' => 95,
    '/src/Http/Transport.php' => 95,
    '/src/DTO/ValidationResult.php' => 95,
    '/src/Laravel/Rules/SmartCaptchaRule.php' => 95,
];
$all = $report->project->metrics;
$totals = [['SDK', (int) $all['coveredstatements'], (int) $all['statements'], 85]];

foreach ($report->xpath('//project//file') ?: [] as $file) {
    $path = str_replace('\\', '/', (string) $file['name']);

    foreach ($targets as $suffix => $goal) {
        if (str_ends_with($path, $suffix)) {
            $metrics = $file->metrics;
            $totals[] = [$suffix, (int) $metrics['coveredstatements'], (int) $metrics['statements'], $goal];
            unset($targets[$suffix]);
        }
    }
}

$failed = $targets !== [];
foreach ($totals as [$name, $covered, $lines, $goal]) {
    $percent = $lines === 0 ? 0 : 100 * $covered / $lines;
    printf("%s %.2f%% (minimum %d%%)\n", $name, $percent, $goal);
    $failed = $failed || $percent < $goal;
}

if ($targets !== []) {
    fwrite(STDERR, 'Missing coverage for ' . implode(', ', array_keys($targets)) . PHP_EOL);
}

exit($failed ? 1 : 0);
