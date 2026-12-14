<?php
/**
 * Persistent catalog checks with phpBB's real SQLite driver and database tools:
 * the catalog table and validator column migrations, catalog_store save/load,
 * the upgrade from a table without validators, and the column revert.
 *
 * PHPBB_ROOT=/path/to/phpBB php tests/storage-regression.php   (requires PHP SQLite3)
 */
if (PHP_SAPI !== 'cli')
{
    exit;
}
$board = rtrim(getenv('PHPBB_ROOT') ?: dirname(__DIR__, 4), '/') . '/';
$root = dirname(__DIR__) . '/';
define('IN_PHPBB', true);
require $board . 'vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($board, $root): void
{
    $prefix = 'mundophpbb\\githubportfolio\\';
    $file = str_starts_with($class, 'phpbb\\') ? $board . str_replace('\\', '/', $class) . '.php'
        : (str_starts_with($class, $prefix) ? $root . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php' : '');
    if ($file !== '' && is_file($file))
    {
        require_once $file;
    }
});
require_once $board . 'includes/constants.php';

$checks = 0;
function expect($condition, string $label): void
{
    global $checks;
    if (!$condition) { throw new \RuntimeException($label); }
    $checks++; echo "PASS: $label\n";
}

$db = new \phpbb\db\driver\sqlite3();
if ($db->sql_connect(':memory:', '', '', '') !== true) { throw new \RuntimeException('SQLite connection failed'); }
$tools = new \phpbb\db\tools\tools($db);
$config = new \phpbb\config\config([]);
$migration = static fn(string $class) => new $class($config, $db, $tools, $board, 'php', 'phpbb_');
$table = 'phpbb_githubportfolio_catalog';

// A board upgraded through RC2..1.6.0 has the table without the validator column.
$tools->perform_schema_changes($migration(\mundophpbb\githubportfolio\migrations\v_1_0_0_rc2::class)->update_schema());
expect($tools->sql_table_exists($table) && !$tools->sql_column_exists($table, 'page_validators'), 'RC2 migration creates the catalog table');
$db->sql_query('INSERT INTO ' . $table . ' ' . $db->sql_build_array('INSERT', [
    'github_account' => 'example', 'catalog_data' => json_encode([['name' => 'legacy']]), 'sync_status' => 'ok',
    'attempted_at' => 10, 'synced_at' => 10, 'retry_at' => 0]));

$validators_migration = $migration(\mundophpbb\githubportfolio\migrations\v_1_7_0_validators::class);
expect(!$validators_migration->effectively_installed(), 'Validator migration is pending on an older table');
$tools->perform_schema_changes($validators_migration->update_schema());
expect($validators_migration->effectively_installed(), 'Validator migration adds page_validators');

$store = new \mundophpbb\githubportfolio\service\catalog_store($db, $table);
$legacy = $store->load('example');
expect($legacy['repositories'] === [['name' => 'legacy']] && $legacy['validators'] === [], 'Existing catalogs load with empty validators after the upgrade');

$repos = [['name' => 'Relatório-ção', 'html_url' => 'https://github.com/example/r', 'description' => "Linha 1\nLinha 2 ✓"]];
$validators = ['token_key' => hash('sha256', 't'), 'pages' => [['etag' => 'W/"abc"', 'names' => ['relatório-ção']]]];
$store->save('example', ['repositories' => $repos, 'status' => 'ok', 'attempted_at' => 20, 'synced_at' => 20, 'retry_at' => 0, 'validators' => $validators], true);
$loaded = $store->load('example');
expect($loaded['repositories'] === $repos && $loaded['validators'] === $validators && $loaded['synced_at'] === 20,
    'Catalog and validators round-trip through SQL, including Unicode');

$store->save('example', ['repositories' => null, 'status' => 'rate', 'attempted_at' => 30, 'synced_at' => 20, 'retry_at' => 99, 'validators' => []], true);
$failed = $store->load('example');
expect($failed['status'] === 'rate' && $failed['retry_at'] === 99 && $failed['repositories'] === $repos && $failed['validators'] === $validators,
    'A failed attempt keeps the last good catalog and its validators');

$store->save('other', ['repositories' => null, 'status' => 'network', 'attempted_at' => 5, 'synced_at' => 0, 'retry_at' => 0, 'validators' => []], false);
$other = $store->load('other');
expect($other['repositories'] === null && $other['validators'] === [] && $store->load('example')['repositories'] === $repos,
    'A first failed attempt for another account is stored separately');

$tools->perform_schema_changes($validators_migration->revert_schema());
expect(!$tools->sql_column_exists($table, 'page_validators') && $tools->sql_table_exists($table), 'Reverting drops only the validator column');

echo "Completed $checks storage checks.\n";
