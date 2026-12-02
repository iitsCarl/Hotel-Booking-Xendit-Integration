<?php
/*
 * Imports a legacy Panda Multi Resorts site (versions 4 to 8) into this new
 * site (docs/IMPORT_LEGACY.md). The old site is only read. This site must be
 * new: its demo catalogue is replaced by that of the old site.
 *
 * Usage, from the site root:
 *   php extensions/multiresorts/tools/import-legacy.php /path/to/old/site            what the old site holds
 *   php extensions/multiresorts/tools/import-legacy.php /path/to/old/site --run      import every step
 *   php extensions/multiresorts/tools/import-legacy.php /path/to/old/site --step=rates
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = str_replace('\\', '/', dirname(__DIR__, 3));
require $root . '/config/config.php';
if (!defined('PMS_ADMIN_FOLDER')) {
    define('PMS_ADMIN_FOLDER', 'admin');
}
define('SYSBASE', $root . '/');
require $root . '/common/core/Autoloader.php';
DevCarl\Autoloader::addNamespace('Extensions\\Multiresorts\\', dirname(__DIR__) . '/src/');

use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportWriter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacyImporter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacySource;

$path = $argv[1] ?? '';
$options = array_slice($argv, 2);
if ($path === '' || $path[0] === '-') {
    fwrite(STDERR, "Usage: php extensions/multiresorts/tools/import-legacy.php /path/to/old/site [--run | --step=name]\n");
    exit(1);
}
try {
    $source = LegacySource::open($path);
} catch (RuntimeException $exception) {
    fwrite(STDERR, 'The old site cannot be read: ' . $exception->getMessage() . "\n");
    exit(1);
}
$db = new PDO('mysql:host=' . PMS_DB_HOST . ';port=' . PMS_DB_PORT . ';dbname=' . PMS_DB_NAME . ';charset=utf8mb4', PMS_DB_USER, PMS_DB_PASS);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$writer = new ImportWriter($db, $root);
$importer = new LegacyImporter($source, $writer);

$steps = [];
foreach ($options as $option) {
    if ($option === '--run') {
        $steps = LegacyImporter::STEPS;
    } elseif (strpos($option, '--step=') === 0) {
        $steps[] = substr($option, 7);
    }
}
if ($steps === []) {
    echo 'Old site: ', $source->setting('SITE_TITLE', '?'), PHP_EOL;
    foreach ($importer->inventory() as $table => $count) {
        echo sprintf("  %-22s %6d\n", $table, $count);
    }
    echo "Run with --run to import.\n";
    exit(0);
}
foreach ($steps as $step) {
    $started = microtime(true);
    try {
        $counts = $importer->run($step);
    } catch (RuntimeException $exception) {
        fwrite(STDERR, $step . ': ' . $exception->getMessage() . "\n");
        exit(1);
    }
    $parts = [];
    foreach ($counts as $kind => $count) {
        $parts[] = $kind . ' ' . $count;
    }
    echo sprintf("%-11s %s (%.1f s)\n", $step, implode(', ', $parts), microtime(true) - $started);
}
$notes = [];
foreach ($writer->notes() as $note) {
    $notes[$note['step'] . ' / ' . $note['code']] = ($notes[$note['step'] . ' / ' . $note['code']] ?? 0) + 1;
}
if ($notes !== []) {
    echo "To review:\n";
    foreach ($notes as $code => $count) {
        echo sprintf("  %-40s %d\n", $code, $count);
    }
}
