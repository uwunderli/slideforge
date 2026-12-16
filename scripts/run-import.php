#!/usr/bin/env php
<?php
/**
 * CLI: Datei-Import (Prozess-Manager-Lauf `import`, bestellt von ImportJob::enqueueFromUpload über den Task Manager).
 * Usage: php scripts/run-import.php <jobId>
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$jobId = $argv[1] ?? '';
if ($jobId === '' || !preg_match('/^[a-f0-9]{32}$/', $jobId)) {
    fwrite(STDERR, "Usage: run-import.php <jobId>\n");
    exit(1);
}

require dirname(__DIR__) . '/config.php';

try {
    ImportJob::run($jobId);
    exit(0);
} catch (Throwable $e) {
    HubApp::log('slideforge.import_fehlgeschlagen', ['auftrag' => $jobId, 'art' => get_class($e)], 'error');
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . "\n");
    exit(1);
}
