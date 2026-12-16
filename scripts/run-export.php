#!/usr/bin/env php
<?php
/**
 * CLI: Präsentations-Export (Prozess-Manager-Lauf `export`, bestellt von ExportJob::enqueue über den Task Manager).
 * Usage: php scripts/run-export.php <jobId>
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$jobId = $argv[1] ?? '';
if ($jobId === '' || !preg_match('/^[a-f0-9]{32}$/', $jobId)) {
    fwrite(STDERR, "Usage: run-export.php <jobId>\n");
    exit(1);
}

require dirname(__DIR__) . '/config.php';

try {
    ExportJob::run($jobId);
    exit(0);
} catch (Throwable $e) {
    HubApp::log('slideforge.export_fehlgeschlagen', ['auftrag' => $jobId, 'art' => get_class($e)], 'error');
    fwrite(STDERR, 'Export failed: ' . $e->getMessage() . "\n");
    exit(1);
}
