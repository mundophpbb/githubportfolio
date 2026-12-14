<?php
/** Read-only integration checks using phpBB's real SQLite driver and core interfaces. */
if (PHP_SAPI !== 'cli') { exit; }
$board = rtrim(getenv('PHPBB_ROOT') ?: dirname(__DIR__, 4), '/') . '/';
require $board . 'vendor/autoload.php';
spl_autoload_register(static function ($class) use ($board) {
    if (str_starts_with($class, 'phpbb\\')) {
        $path = $board . str_replace('\\', '/', $class) . '.php';
        if (is_file($path)) { require_once $path; }
    }
});
define('IN_PHPBB', true);
$table_prefix = 't_';
require $board . 'includes/constants.php';
$root = dirname(__DIR__) . '/';
require $root . 'service/preferences.php';
require $root . 'service/project_details.php';
require $root . 'service/downloadcenter_bridge.php';
require $root . 'service/repository_manager.php';
require $root . 'service/discussion_diagnostics.php';
class DCAuth extends \phpbb\auth\auth
{
    public array $rights = [];
    public function acl_get($opt, $f = 0) { return !empty($this->rights[$opt]); }
}
class DCExtensions extends \phpbb\extension\manager
{
    public bool $enabled = true;
    public function __construct() {}
    public function is_enabled($name) { return $this->enabled && $name === 'mundophpbb/downloadcenter'; }
}
class DCUser extends \phpbb\user { public function __construct() {} }
class DCHelper extends \phpbb\controller\helper
{
    public bool $missing = false;
    public function __construct() {}
    public function route($route, array $params = [], $is_amp = true, $session_id = false, $reference_type = \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_PATH)
    {
        if ($this->missing) { throw new \RuntimeException('Missing optional route'); }
        if ($route !== 'mundophpbb_downloadcenter_item') { throw new \RuntimeException('Unexpected route'); }
        return '/app.php/downloadcenter/item/' . $params['item_id'];
    }
}
class DCDatabase extends \phpbb\db\driver\sqlite3
{
    public array $statements = [];
    public function sql_query($query = '', $cache_ttl = 0)
    {
        $this->statements[] = $query;
        return parent::sql_query($query, $cache_ttl);
    }
}
class DCBridge extends \mundophpbb\githubportfolio\service\downloadcenter_bridge
{
    public function view_allowed(): bool { return $this->can_view(); }
}
$config = new \phpbb\config\config(['mundophpbb_downloadcenter_enabled' => 1]);
$extensions = new DCExtensions(); $auth = new DCAuth(); $user = new DCUser();
$user->data = ['user_id' => 2, 'user_type' => USER_NORMAL, 'user_posts' => 0];
$helper = new DCHelper(); $db = new DCDatabase();
if ($db->sql_connect(':memory:', '', '', '') !== true) { throw new \RuntimeException('SQLite connection failed'); }
$db->sql_query('CREATE TABLE t_downloadcenter_categories (category_id INTEGER PRIMARY KEY, category_enabled INTEGER)');
$db->sql_query('CREATE TABLE t_downloadcenter_items (item_id INTEGER PRIMARY KEY, item_name TEXT, category_id INTEGER, item_enabled INTEGER, item_approved INTEGER, item_current_version_id INTEGER)');
$db->sql_query('CREATE TABLE t_downloadcenter_versions (version_id INTEGER PRIMARY KEY, item_id INTEGER, version_number TEXT, version_enabled INTEGER, version_created INTEGER)');
$db->sql_query('INSERT INTO t_downloadcenter_categories VALUES (1, 1), (2, 0)');
$db->sql_query("INSERT INTO t_downloadcenter_items VALUES
    (1,'First item',1,1,1,11), (2,'Fallback item',1,1,1,99),
    (3,'Disabled item',1,0,1,31), (4,'Pending item',1,1,0,41),
    (5,'Disabled category',2,1,1,51), (6,'No release',1,1,1,0),
    (7,'Foreign pointer',1,1,1,11), (8,'Disabled pointer',1,1,1,81)");
$db->sql_query("INSERT INTO t_downloadcenter_versions VALUES
    (11,1,'1.0.0',1,100), (12,1,'2.0.0',1,300),
    (21,2,'hidden',0,500), (22,2,'1.2.0',1,100), (23,2,'1.3.0',1,200), (24,2,'1.4.0',1,200),
    (31,3,'1.0',1,100), (41,4,'1.0',1,100), (51,5,'1.0',1,100),
    (61,6,'disabled',0,100), (71,7,'7.0',1,100), (81,8,'disabled',0,200), (82,8,'8.0',1,100)");
$db->statements = [];
function bridge(): DCBridge
{
    global $config, $extensions, $auth, $user, $db, $helper;
    return new DCBridge($config, $extensions, $auth, $user, $db, $helper, 't_');
}
$checks = 0;
function check($condition, string $label): void
{
    global $checks;
    if (!$condition) { throw new \RuntimeException($label); }
    $checks++; echo "PASS: $label\n";
}
$bridge = bridge(); $items = $bridge->resolve([1, 2, 3, 4, 5, 6, 7, 8, 999]);
check(array_keys($items) === [1, 2, 6, 7, 8], 'Only approved enabled items in enabled categories resolve');
check($items[1]['version_number'] === '1.0.0', 'Explicit current version wins over a newer release');
check($items[2]['version_number'] === '1.4.0', 'Missing current pointer falls back by creation time then ID');
check($items[7]['version_number'] === '7.0', 'A foreign item version pointer is ignored');
check($items[8]['version_number'] === '8.0', 'A disabled version pointer falls back to an enabled release');
check(empty($items[6]['version_id']), 'Items without an enabled release have no downloadable version');
check(count($db->statements) === 2, 'Multiple linked items resolve in two batch queries');
$repos = [['name' => 'first', 'download_item_id' => 1], ['name' => 'second', 'download_item_id' => 2], ['name' => 'empty', 'download_item_id' => 6]];
$enriched = $bridge->enrich($repos);
check($enriched[0]['download_url'] === '/app.php/downloadcenter/item/1', 'The card links to the item page instead of a file endpoint');
check($enriched[0]['download_version'] === '1.0.0', 'The selected version is available to the card');
check($enriched[2]['download_url'] === '' && $enriched[2]['download_version'] === '', 'No button or version is shown without an enabled release');
check(count($db->statements) === 2, 'Repeated page and portal rendering reuses per-request results');
$choices = $bridge->choices();
check(count($choices) === 5, 'ACP choices exclude pending, disabled and disabled-category items');
check(count(array_filter($db->statements, static fn($sql) => !str_starts_with(ltrim($sql), 'SELECT'))) === 0, 'Rendering and item lookup perform no writes or counter updates');
$ids = [1, 3, 4, 5, 6, 999];
$before = count($db->statements);
check($bridge->diagnose($ids, $items) === [
    1 => 'ok', 3 => 'disabled', 4 => 'unapproved', 5 => 'category', 6 => 'no_version', 999 => 'missing',
], 'Download diagnoses identify unavailable items, categories and enabled versions');
check(count($db->statements) === $before + 1, 'Unresolved download diagnostics use a single batch query');
$extensions->enabled = false;
$before = count($db->statements);
check($bridge->diagnose($ids, []) === array_fill_keys($ids, 'integration') && count($db->statements) === $before,
    'Disabled integration diagnoses avoid optional database queries');
$extensions->enabled = true;

$db->sql_query('CREATE TABLE t_topics (topic_id INTEGER PRIMARY KEY, forum_id INTEGER, topic_visibility INTEGER, topic_moved_id INTEGER)');
$db->sql_query('CREATE TABLE t_posts (post_id INTEGER PRIMARY KEY, topic_id INTEGER, post_visibility INTEGER)');
$db->sql_query('INSERT INTO t_topics VALUES (1, 2, 1, 0), (2, 2, 0, 0), (3, 2, 1, 1)');
$db->sql_query('INSERT INTO t_posts VALUES (10, 1, 1), (11, 1, 0)');
$discussion = new \mundophpbb\githubportfolio\service\discussion_diagnostics($db, $auth);
$auth->rights['f_read'] = true;
$before = count($db->statements);
$diagnostics = $discussion->inspect([
    '1', '2', '3', '999', 'viewtopic.php?p=10#p10', 'viewtopic.php?t=1&p=11',
    'https://forum.example/board/viewtopic.php?t=1', 'https://external.example/viewtopic.php?t=1',
    'viewtopic.php?t[]=1', 'viewtopic.php?t=2147483648', '',
], 'https://forum.example/board');
check($diagnostics === [
    1 => 'ok', 2 => 'restricted', 3 => 'moved', 999 => 'missing', 'viewtopic.php?p=10#p10' => 'ok',
    'viewtopic.php?t=1&p=11' => 'post_fallback', 'https://forum.example/board/viewtopic.php?t=1' => 'ok',
    'https://external.example/viewtopic.php?t=1' => 'unverified', 'viewtopic.php?t[]=1' => 'invalid',
    'viewtopic.php?t=2147483648' => 'invalid',
], 'Discussion diagnoses distinguish topic and post statuses, local URLs and unsupported links');
check(count($db->statements) === $before + 2
    && count(array_filter(array_slice($db->statements, $before), static fn($sql) => str_starts_with(ltrim($sql), 'SELECT'))) === 2,
    'Topic and post searches are batched and read-only');
$auth->rights = [];
check($discussion->inspect(['1'], 'https://forum.example/board') === [1 => 'restricted'],
    'Discussion diagnostics respect the current administrator forum read access');
$extensions->enabled = false; $before = count($db->statements);
check(!$bridge->available() && $bridge->choices() === [] && $bridge->resolve([1]) === [], 'Absent or disabled extension hides all integration data');
check(count($db->statements) === $before, 'No optional table queries run while the extension is disabled');
$extensions->enabled = true; $config->set('mundophpbb_downloadcenter_enabled', 0);
check($bridge->enrich($repos)[0]['download_url'] === '', 'The Download Center feature switch also hides card links');
$config->set('mundophpbb_downloadcenter_enabled', 1);
$config->set('mundophpbb_downloadcenter_permission_mode', 'acl');
$before = count($db->statements);
check(!$bridge->available() && $bridge->enrich($repos)[0]['download_version'] === '', 'Denied view permission hides version metadata');
check(count($db->statements) === $before, 'Denied viewers do not query optional tables');
$auth->rights['u_downloadcenter_view'] = true;
check($bridge->enrich($repos)[0]['download_url'] !== '', 'View-only users may open the item page; download rights stay in Download Center');
$config->set('mundophpbb_downloadcenter_permission_mode', 'legacy');
$config->set('mundophpbb_downloadcenter_view_access', 'registered'); $user->data['user_id'] = ANONYMOUS;
check(!$bridge->available(), 'Registered-only view access hides links from guests');
$user->data['user_id'] = 2; $config->set('mundophpbb_downloadcenter_view_access', 'admin'); $auth->rights = [];
check(!$bridge->available(), 'Admin-only view access hides links from ordinary members');
$auth->rights['a_downloadcenter_manage'] = true;
check($bridge->available(), 'Download Center managers satisfy admin view access');
$config->set('mundophpbb_downloadcenter_view_access', 'all'); $auth->rights = [];
$row = ['ID' => 'repo', 'DOWNLOAD_ITEM_ID' => 0];
$bridge->validate_changes([$row], ['repo' => '1']);
check(true, 'New valid item links are accepted');
try { $bridge->validate_changes([$row], ['repo' => '4']); check(false, 'Pending link rejected'); }
catch (\InvalidArgumentException $e) { check($e->getMessage() === 'download', 'New pending or invalid item links are rejected'); }
$extensions->enabled = false;
$bridge->validate_changes([['ID' => 'repo', 'DOWNLOAD_ITEM_ID' => 1]], ['repo' => '1']);
$bridge->validate_changes([['ID' => 'repo', 'DOWNLOAD_ITEM_ID' => 1]], ['repo' => '0']);
check(true, 'Saved links can be preserved or removed while Download Center is disabled');
try { $bridge->validate_changes([$row], ['repo' => '2']); check(false, 'Disabled link rejected'); }
catch (\InvalidArgumentException $e) { check($e->getMessage() === 'download', 'New links cannot be created while Download Center is disabled'); }
$extensions->enabled = true;
$helper->missing = true;
check(bridge()->enrich($repos)[0]['download_url'] === '', 'Missing optional routes do not break portfolio rendering');
$helper->missing = false;
// Verify the supported Download Center source access gate when it is available locally.
$dc_reference = rtrim(getenv('DC_REFERENCE') ?: $board . 'ext/mundophpbb/downloadcenter', '/');
if (is_file($dc_reference . '/concern/access_rules.php')) {
    require $dc_reference . '/concern/access_rules.php';
    require $dc_reference . '/controller/section/access.php';
    class DCReferenceGate {
        use \mundophpbb\downloadcenter\concern\access_rules;
        use \mundophpbb\downloadcenter\controller\section\access;
        protected $config; protected $auth; protected $user;
        public function __construct($config, $auth, $user) { $this->config = $config; $this->auth = $auth; $this->user = $user; }
        public function view_allowed() { return $this->can_view(); }
    }
    $reference = new DCReferenceGate($config, $auth, $user);
    $matches = true;
    foreach (['legacy', 'acl'] as $mode) {
        foreach (['all', 'registered', 'admin'] as $access) {
            foreach ([ANONYMOUS, 2] as $user_id) {
                foreach ([USER_NORMAL, USER_FOUNDER] as $user_type) {
                    foreach ([[], ['u_downloadcenter_view' => true], ['a_board' => true], ['a_downloadcenter_manage' => true]] as $rights) {
                        $config->set('mundophpbb_downloadcenter_permission_mode', $mode); $config->set('mundophpbb_downloadcenter_view_access', $access);
                        $user->data['user_id'] = $user_id; $user->data['user_type'] = $user_type; $auth->rights = $rights;
                        $matches = $matches && bridge()->view_allowed() === (bool) $reference->view_allowed();
                    }
                }
            }
        }
    }
    check($matches, 'View permission behavior matches the supplied Download Center source in 96 combinations');
}
$config->set('mundophpbb_downloadcenter_permission_mode', 'legacy'); $config->set('mundophpbb_downloadcenter_view_access', 'all');
$db->sql_query('DROP TABLE t_downloadcenter_versions');
$db->sql_return_on_error(false); $broken = bridge();
check($broken->resolve([1]) === [] && !$broken->available(), 'An incompatible schema fails closed without breaking the portfolio');
check($db->return_on_error === false, 'The DB error mode is restored after an optional query failure');
$db->sql_return_on_error(true); $broken = bridge();
$broken->resolve([1]);
check($db->return_on_error === true, 'A pre-existing DB return-on-error mode is preserved');
echo "Completed $checks Download Center integration checks.\n";
