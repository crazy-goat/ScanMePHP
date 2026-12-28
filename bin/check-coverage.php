<?php

declare(strict_types=1);

// Usage: php bin/check-coverage.php <clover.xml> <minimum line coverage in percent>
// Exit codes: 0 = enough, 1 = below the minimum, 2 = no usable report.

[, $file, $minimum] = ($_SERVER['argv'] ?? []) + [0 => '', 1 => '', 2 => ''];

libxml_use_internal_errors(true);
$report = is_file($file) ? simplexml_load_file($file) : false;
$statements = $report === false ? 0 : (int) ($report->project->metrics['statements'] ?? 0);

if ($statements === 0 || !is_numeric($minimum)) {
    fwrite(STDERR, "Usage: check-coverage.php <clover.xml> <minimum percent>, with a readable Clover report\n");
    exit(2);
}

$percent = 100 * (int) $report->project->metrics['coveredstatements'] / $statements;
printf("Line coverage: %.2f%% (minimum %.2f%%)\n", $percent, $minimum);
exit($percent < (float) $minimum ? 1 : 0);
