<?php
/** Standalone regression checks. PHPBB_ROOT must point to a phpBB source tree. */
if (PHP_SAPI !== 'cli')
{
    exit;
}
$phpbb_root = rtrim(getenv('PHPBB_ROOT') ?: dirname(__DIR__, 4), '/') . '/';
foreach (['phpbb/config/config.php', 'phpbb/lock/db.php', 'phpbb/config/db_text.php', 'phpbb/cache/driver/driver_interface.php', 'phpbb/request/request_interface.php', 'phpbb/request/type_cast_helper_interface.php', 'phpbb/request/type_cast_helper.php'] as $file)
{
    require_once $phpbb_root . $file;
}
define('IN_PHPBB', true);
require_once $phpbb_root . 'vendor/autoload.php';
require_once $phpbb_root . 'includes/utf/utf_tools.php';
// Load the remaining phpBB and extension classes on demand (typed stubs extend them).
spl_autoload_register(static function (string $class) use ($phpbb_root): void
{
    $extension_prefix = 'mundophpbb\\githubportfolio\\';
    $file = str_starts_with($class, 'phpbb\\') ? $phpbb_root . str_replace('\\', '/', $class) . '.php'
        : (str_starts_with($class, $extension_prefix) ? dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($extension_prefix))) . '.php' : '');
    if ($file !== '' && is_file($file))
    {
        require_once $file;
    }
});
$extension = dirname(__DIR__) . '/';
foreach (['presentation', 'preferences', 'project_details', 'repository_manager', 'catalog_store', 'github_client', 'catalog_builder', 'github_api'] as $class)
{
    require_once $extension . 'service/' . $class . '.php';
}
require_once $extension . 'acp/main_module.php';
class TextStore extends \phpbb\config\db_text
{
    public array $data = [];
    public function __construct() {}
    public function get_array(array $keys) { return array_intersect_key($this->data, array_flip($keys)); }
    public function set($key, $value) { $this->data[$key] = $value; }
    public function get($key) { return $this->data[$key] ?? null; }
    public function delete($key) { unset($this->data[$key]); }
}
class MemoryCache implements \phpbb\cache\driver\driver_interface
{
    public array $data = [];
    public function load() {}
    public function unload() {}
    public function save() {}
    public function tidy() {}
    public function get($name) { return $this->data[$name] ?? false; }
    public function put($name, $value, $ttl = 0) { $this->data[$name] = $value; }
    public function purge() { $this->data = []; }
    public function destroy($name, $table = '') { unset($this->data[$name]); }
    public function _exists($name) { return isset($this->data[$name]); }
    public function sql_load($query) {}
    public function sql_save(\phpbb\db\driver\driver_interface $db, $query, $query_result, $ttl) {}
    public function sql_exists($query_id) {}
    public function sql_fetchrow($query_id) {}
    public function sql_fetchfield($query_id, $field) {}
    public function sql_rowseek($rownum, $query_id) {}
    public function sql_freeresult($query_id) {}
    public function clean_query_id($query_id) {}
}
class CatalogMemory extends \mundophpbb\githubportfolio\service\catalog_store
{
    private array $rows = [];
    public function __construct() {}
    public function load(string $account): ?array { return $this->rows[$account] ?? null; }
    public function save(string $account, array $state, bool $exists): void { $this->rows[$account] = $state; }
}
class TestLock extends \phpbb\lock\db
{
    public bool $locked = false;
    public function __construct() {}
    public function acquire()
    {
        if ($this->locked) { return false; }
        return $this->locked = true;
    }
    public function release() { $this->locked = false; }
}
class FakeClient extends \mundophpbb\githubportfolio\service\github_client
{
    public array $responses = [];
    public array $requests = [];
    public array $sent = [];
    public function reset_http_flags(): void { $this->not_modified = false; $this->response_etag = ''; }
    /** Scripted composer.json files by URL: ['status' => 200, 'body' => json]; unlisted URLs do not answer. */
    public array $files = [];
    public array $file_requests = [];
    protected function fetch_files(array $urls, float $deadline): array
    {
        $out = [];
        foreach ($urls as $key => $url)
        {
            $this->file_requests[] = $url;
            if (isset($this->files[$url])) { $out[$key] = $this->files[$url]; }
        }
        return $out;
    }
    protected function http_get(string $url, array $headers): ?string
    {
        $this->requests[] = $url;
        $this->sent[] = $headers;
        $this->reset_http_flags();
        $reply = array_shift($this->responses);
        if (is_array($reply))
        {
            // Structured reply: ['status' => 304] or ['body' => json, 'etag' => '"x"', 'next' => bool].
            if (($reply['status'] ?? 200) === 304) { $this->not_modified = true; return ''; }
            $this->response_etag = $reply['etag'] ?? '';
            if (isset($reply['next'])) { $this->has_next_page = $reply['next']; }
            return $reply['body'];
        }
        if ($reply === 'rate') {
            $this->last_error = 'rate';
            $this->rate_retry_at = time() + 600;
            return null;
        }
        if ($reply === null) { $this->last_error = 'network'; }
        return $reply;
    }
}
/** The facade with a scripted HTTP client; $api->responses and $api->requests reach the client. */
class FakeApi extends \mundophpbb\githubportfolio\service\github_api
{
    public function __construct(...$args)
    {
        parent::__construct(...array_merge($args, [new FakeClient()]));
    }
    public function lock_for_test(): TestLock { return $this->lock; }
    public function __get($name) { return $this->client->$name; }
    public function __set($name, $value) { $this->client->$name = $value; }
}
function repo(string $name, array $extra = []): array
{
    return array_merge(['name' => $name, 'html_url' => 'https://github.com/example/' . $name,
        'description' => 'A project', 'language' => 'PHP', 'updated_at' => '2026-11-16T10:00:00Z'], $extra);
}
function setup(): array
{
    $config = new \phpbb\config\config(['mundophpbb_githubportfolio_username' => 'example',
        'mundophpbb_githubportfolio_enabled' => 1, 'mundophpbb_githubportfolio_hide_forks' => 1,
        'mundophpbb_githubportfolio_hide_archived' => 1, 'server_protocol' => 'https://',
        'server_name' => 'forum.example', 'server_port' => 443, 'script_path' => '/board']);
    $store = new TextStore(); $cache = new MemoryCache();
    $prefs = new \mundophpbb\githubportfolio\service\preferences($config, $store);
    $details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
    $api = new FakeApi($config, $cache, $prefs, $details, new CatalogMemory(), new TestLock());
    return [$config, $store, $cache, $prefs, $api];
}
$checks = 0;
function expect($condition, string $label): void
{
    global $checks;
    if (!$condition) { throw new \RuntimeException($label); }
    $checks++; echo "PASS: $label\n";
}
[$config, $store, $cache, $prefs, $api] = setup();
$hundred = [];
for ($n = 0; $n < 100; $n++) { $hundred[] = repo('project-' . $n); }
$api->responses = [json_encode($hundred), json_encode([repo('last')])];
expect($api->get_catalog() === [] && $api->requests === [], 'Rendering a cold catalog never sends a GitHub request');
expect($api->should_sync() && $api->sync(), 'The scheduler can populate the initial catalog');
expect(!$api->should_sync() && !$api->sync(), 'The scheduler respects the successful synchronization interval');
expect(count($api->get_catalog()) === 101, 'API pagination loads repositories beyond the first 100');
expect(count($api->requests) === 2 && str_contains($api->requests[1], 'page=2'), 'Pagination requests the second page');
expect($api->get_sync_state()['synced_at'] > 0, 'Success records the last valid synchronization time');
$last_success = $api->get_sync_state()['synced_at'];
$api->responses = [null];
expect($api->refresh() === false, 'Refresh failure returns failure');
expect(count($api->get_catalog()) === 101, 'Failed refresh retains the last valid catalog');
expect($api->get_sync_state()['synced_at'] === $last_success, 'Failure preserves successful sync metadata');
$cache->purge();
$api->responses = [null];
$before = count($api->requests);
expect(count($api->get_catalog()) === 101, 'Cache purge recovers the persistent catalog');
expect(!$api->should_sync() && !$api->sync() && count($api->requests) === $before, 'The scheduler backs off after a failure without making another request');
$api->lock_for_test()->acquire();
expect(!$api->refresh() && count($api->requests) === $before, 'Manual refresh does not overlap another synchronization');
$api->lock_for_test()->release();
$api->responses = [json_encode($hundred), null];
expect(!$api->refresh() && count($api->get_catalog()) === 101, 'A failed later page never replaces a complete catalog');
$api->responses = ['{}'];
expect(!$api->refresh(), 'An object response cannot be mistaken for an empty catalog');
$api->responses = ['[]'];
expect($api->refresh() && $api->get_catalog() === [], 'A successful empty list replaces the old catalog');
$config->set('mundophpbb_githubportfolio_username', 'another-user'); $api->responses = [null];
expect($api->get_catalog() === [], 'Fallback data never leaks across GitHub accounts');
$api->responses = ['rate'];
expect(!$api->refresh() && $api->get_sync_state()['retry_at'] > time(), 'The GitHub retry deadline is recorded');
$cache->purge();
$before = count($api->requests);
expect(!$api->refresh() && !$api->should_sync() && count($api->requests) === $before, 'Manual and scheduled retries both honor a persisted rate-limit deadline');
[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_enabled', 0);
$api->responses = [json_encode([repo('ordinary'), repo('forked', ['fork' => true]), repo('archived', ['archived' => true])])];
expect(!$api->should_sync() && $api->refresh(), 'Manual synchronization remains available while the public portfolio is disabled');
expect(count($api->get_catalog()) === 3 && $api->get_all_repositories() === [], 'ACP can manage repositories while public display is disabled');
$config->set('mundophpbb_githubportfolio_enabled', 1);
expect(count($api->get_all_repositories()) === 1, 'Display filters do not remove entries from the management catalog');
$prefs->set('selected_repos', "ordinary\nforked"); $prefs->set('featured_repos', 'forked');
$config->set('mundophpbb_githubportfolio_hide_forks', 0);
expect($api->get_all_repositories()[0]['name'] === 'forked', 'Featured ordering is respected with a selected repository list');
$prefs->set('repo_discussions', "ordinary = 123\nforked = javascript:alert(1)");
$mapped = array_column($api->get_all_repositories(), null, 'name');
expect($mapped['ordinary']['discussion_url'] === 'https://forum.example/board/viewtopic.php?t=123', 'Numeric topic mapping produces the board URL');
expect($mapped['forked']['discussion_url'] === '', 'Unsafe legacy discussion schemes are ignored');
$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs, new \mundophpbb\githubportfolio\service\project_details($config, $prefs));
$prefs->set('hidden_repos', 'absent-project'); $prefs->set('featured_repos', 'absent-project');
$prefs->set('repo_discussions', 'absent-project = 88');
$rows = $manager->rows($api->get_catalog()); $row = $rows[0]; $id = $row['ID'];
$changes = $manager->changes([$row], [$id => 1], [$id => 1], [$id => 2], [$id => '456']);
expect(str_contains($changes['hidden_repos'], 'absent-project') && str_contains($changes['repo_discussions'], 'absent-project = 88'), 'Page edits preserve absent and off-page settings');
expect(str_contains($changes['repo_discussions'], $row['NAME'] . ' = 456'), 'Visual topic link is stored');
try { $manager->changes([$row], [], [], [], []); expect(false, 'Incomplete form rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'incomplete', 'Incomplete form rejected'); }
try { $manager->changes([$row], [], [], [$id => 1], [$id => 'javascript:alert(1)']); expect(false, 'Unsafe URL rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'discussion', 'Unsafe URL rejected'); }
$prefs->set('selected_repos', $row['NAME']);
$row = $manager->rows(array_filter($api->get_catalog(), static fn(array $repo): bool => $repo['name'] === $row['NAME']))[0];
$changes = $manager->changes([$row], [], [], [$id => 0], [$id => '']);
foreach ($changes as $key => $value) { $prefs->set($key, $value); }
expect($api->get_all_repositories() === [], 'Deselecting the last whitelisted repository does not expose all projects');
$snapshot = $api->create_editor_snapshot([$row]);
expect($api->get_editor_snapshot($snapshot) === [$row], 'Editor snapshot round trip');
$prefs->set('manual_order', 'other');
expect($api->get_editor_snapshot($snapshot) === null, 'Stale editor snapshots are rejected');
$long = str_repeat('long-repository-name,', 60); $prefs->set('manual_order', $long);
expect($prefs->get('manual_order') === $long && strlen($long) > 255, 'Long settings use TEXT storage without truncation');
foreach (['javascript:alert(1)', '//evil.example/path', 'https://user:password@example.com/', "https://example.com/\nInjected"] as $url)
{
    expect(!\mundophpbb\githubportfolio\service\repository_manager::valid_discussion($url), 'Reject invalid discussion target: ' . json_encode($url));
}
// The ACP checks exercise saved-token preservation and the refresh-only action.
class RequestStub extends \phpbb\request\request
{
    public array $data = [];
    public function __construct() {}
    public function variable($var_name, $default, $multibyte = false, $super_global = \phpbb\request\request_interface::REQUEST)
    {
        if (!isset($this->data[$var_name])) { return $default; }
        $value = $this->data[$var_name];
        (new \phpbb\request\type_cast_helper())->recursive_set_var($value, $default, false);
        return $value;
    }
    public function is_set_post($name) { return isset($this->data[$name]); }
}
class TemplateStub extends \phpbb\template\twig\twig
{
    public array $vars = []; public array $blocks = [];
    public function __construct() {}
    public function assign_vars(array $vararray) { $this->vars = array_merge($this->vars, $vararray); return $this; }
    public function assign_block_vars($blockname, array $vararray) { $this->blocks[$blockname][] = $vararray; return $this; }
}
class UserStub extends \phpbb\user
{
    public function __construct() {}
    public function lang() { return func_get_args()[0]; }
    public function format_date($gmepoch, $format = false, $forcedate = false) { return (string) $gmepoch; }
}
class DownloadBridgeStub extends \mundophpbb\githubportfolio\service\downloadcenter_bridge
{
    public function __construct() {}
    public function available(): bool { return false; }
    public function choices(): array { return []; }
    public function resolve(array $ids): array { return []; }
    public function diagnose(array $ids, array $resolved): array { return []; }
    public function validate_changes(array $rows, array $downloads): void {}
}
class DiagnosticsStub extends \mundophpbb\githubportfolio\service\discussion_diagnostics
{
    public function __construct() {}
    public static array $result = [];
    public static array $seen = [];
    public function inspect(array $targets, string $board_url): array
    {
        self::$seen = array_merge(self::$seen, $targets);
        return array_intersect_key(self::$result, array_flip($targets));
    }
}
class ExtensionManagerStub extends \phpbb\extension\manager
{
    public function __construct() {}
    public function is_enabled($name) { return false; }
}
class HelperStub extends \phpbb\controller\helper
{
    public function __construct() {}
    public function route($route, array $params = [], $is_amp = true, $session_id = false, $reference_type = 1) { return '/app.php/githubportfolio'; }
}
/** Builds the ACP controller from the current test globals, like the DI container would. */
class ContainerStub
{
    public array $services;
    public function get($key)
    {
        global $config, $request, $template, $user;
        if ($key === 'mundophpbb.githubportfolio.controller.acp')
        {
            return new \mundophpbb\githubportfolio\controller\acp_controller($config, $request, $template, $user,
                $this->services['mundophpbb.githubportfolio.github_api'], $this->services['mundophpbb.githubportfolio.preferences'],
                $this->services['mundophpbb.githubportfolio.project_details'], $this->services['mundophpbb.githubportfolio.downloadcenter_bridge'],
                new DiagnosticsStub(), new ExtensionManagerStub(), $this->services['controller.helper']);
        }
        return $this->services[$key];
    }
}
// Like phpBB's generate_board_url(): scheme, host and script path, without a trailing slash.
function generate_board_url() { return 'https://forum.example/board'; }
function add_form_key($key) {}
function check_form_key($key) { return true; }
function adm_back_link($url) { return ''; }
function set_config($key, $value) { global $config; $config->set($key, $value); }
set_error_handler(static function ($number, $message) { if ($number === E_USER_NOTICE) { throw new \RuntimeException($message); } return false; });
[$config, $store, $cache, $prefs, $api] = setup();
$prefs->set('token', 'ghp_original');
$request = new RequestStub(); $template = new TemplateStub(); $user = new UserStub(); $phpbb_container = new ContainerStub();
$phpbb_container->services = ['mundophpbb.githubportfolio.github_api' => $api, 'mundophpbb.githubportfolio.preferences' => $prefs, 'mundophpbb.githubportfolio.project_details' => new \mundophpbb\githubportfolio\service\project_details($config, $prefs), 'mundophpbb.githubportfolio.downloadcenter_bridge' => new DownloadBridgeStub(), 'controller.helper' => new HelperStub()];
$module = new \mundophpbb\githubportfolio\acp\main_module(); $module->u_action = 'index.php?i=test';
$request->data = ['refresh_cache' => 'Refresh', 'mundophpbb_githubportfolio_username' => 'unsaved-user', 'mundophpbb_githubportfolio_token' => 'ghp_unsaved'];
$api->responses = [json_encode([repo('ordinary')])];
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($config['mundophpbb_githubportfolio_username'] === 'example' && $prefs->get('token') === 'ghp_original', 'Refresh does not save unsaved username or token');
$request->data = ['submit' => 'Save', 'mundophpbb_githubportfolio_username' => 'example', 'gp_editor_mode' => 'advanced', 'gp_complete' => 0];
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($prefs->get('token') === 'ghp_original', 'Blank token preserves the saved credential');
$request->data['gp_remove_token'] = 1;
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($prefs->get('token') === '', 'Explicit removal clears the saved credential');
$request->data = []; $module->main('', '');
expect(!array_key_exists('MUNDOPHPBB_GITHUBPORTFOLIO_TOKEN', $template->vars), 'Stored token is never assigned to the ACP template');
$sentinel = 'BEFORE'; $config->set('mundophpbb_githubportfolio_portal_title', $sentinel);
$request->data = ['submit' => 'Save', 'mundophpbb_githubportfolio_username' => 'example', 'mundophpbb_githubportfolio_portal_title' => 'AFTER', 'gp_editor_mode' => 'visual', 'gp_complete' => 1, 'gp_snapshot' => 'invalid'];
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($config['mundophpbb_githubportfolio_portal_title'] === $sentinel, 'Invalid editor submission does not partially save settings');
require_once $phpbb_root . 'phpbb/db/migration/tool/tool_interface.php';
require_once $phpbb_root . 'phpbb/db/migration/tool/config.php';
require_once $phpbb_root . 'phpbb/db/migration/tool/config_text.php';
require_once $phpbb_root . 'phpbb/db/migration/migration_interface.php';
require_once $phpbb_root . 'phpbb/db/migration/migration.php';
require_once $extension . 'migrations/v_0_2_0.php';
[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_token', 'ghp_legacy');
$config->set('mundophpbb_githubportfolio_selected_repos', "project-a\nproject-b");
$migration_class = new ReflectionClass(\mundophpbb\githubportfolio\migrations\v_0_2_0::class);
$migration = $migration_class->newInstanceWithoutConstructor();
$property = $migration_class->getProperty('config'); $property->setAccessible(true); $property->setValue($migration, $config);
$tools = ['config' => new \phpbb\db\migration\tool\config($config), 'config_text' => new \phpbb\db\migration\tool\config_text($store)];
foreach ($migration->update_data() as [$method, $args]) { [$tool, $operation] = explode('.', $method); $tools[$tool]->$operation(...$args); }
expect($prefs->get('token') === 'ghp_legacy' && $config['mundophpbb_githubportfolio_token'] === '', 'Migration moves the token out of cached configuration');
expect($prefs->get('selected_repos') === "project-a\nproject-b", 'Migration preserves existing repository selections');
$prefs->set('selected_repos', 'new-value');
foreach ($migration->update_data() as [$method, $args]) { [$tool, $operation] = explode('.', $method); $tools[$tool]->$operation(...$args); }
expect($prefs->get('selected_repos') === 'new-value', 'Migration reruns do not overwrite TEXT preferences');
// Local presentation survives API refreshes and remains scoped to its GitHub account.
[$config, $store, $cache, $prefs, $api] = setup();
$details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs, $details);
$api->responses = [json_encode([repo('project-a'), repo('project-b')])];
$api->refresh();
$catalog = $api->get_catalog();
$rows = $manager->rows($catalog); $row = $rows[0]; $id = $row['ID'];
$payload = $details->changes([$row], [$id => 'Friendly project'], [$id => 'Local description'], [$id => 'phpBB Extensions']);
$prefs->set('project_details', $payload);
$project = $api->get_all_repositories()[0];
expect($project['name'] === 'project-a' && $project['display_title'] === 'Friendly project', 'Custom titles do not change repository identity');
expect($project['description'] === 'Local description' && $project['category'] === 'phpBB Extensions', 'Custom descriptions and categories overlay GitHub data');
expect($api->get_catalog()[0]['description'] === 'A project', 'Presentation edits do not modify the cached API catalog');
expect($details->categories() === ['phpBB Extensions'], 'ACP category suggestions are derived from saved presentation');
$api->responses = [json_encode([repo('project-a', ['description' => 'New upstream text']), repo('project-b')])];
expect($api->refresh() && $api->get_all_repositories()[0]['description'] === 'Local description', 'Synchronization preserves local descriptions');
$row_b = $rows[1]; $bid = $row_b['ID'];
$prefs->set('project_details', $details->changes([$row_b], [$bid => 'Second title'], [$bid => ''], [$bid => 'Tools']));
expect($details->fields('project-a')['title'] === 'Friendly project', 'Editing another page preserves existing presentation');
expect(count($details->categories()) === 2, 'Multiple project categories are available for reuse');
$config->set('mundophpbb_githubportfolio_username', 'other-account');
expect($details->fields('project-a')['title'] === '', 'Custom presentation does not leak across GitHub accounts');
$prefs->set('project_details', $details->changes([$row], [$id => 'Other account title'], [$id => ''], [$id => 'Other']));
$config->set('mundophpbb_githubportfolio_username', 'example');
expect($details->fields('project-a')['title'] === 'Friendly project', 'Returning to an account restores its presentation');
$snapshot = $api->create_editor_snapshot([$row]);
$prefs->set('project_details', $details->changes([$row], [$id => 'New title'], [$id => ''], [$id => '']));
expect($api->get_editor_snapshot($snapshot) === null, 'Concurrent presentation edits invalidate stale editor forms');
$prefs->set('project_details', $details->changes([$row], [$id => ''], [$id => ''], [$id => '']));
$mapped = array_column($api->get_all_repositories(), null, 'name');
expect($mapped['project-a']['display_title'] === 'project-a' && $mapped['project-a']['description'] === 'New upstream text', 'Clearing custom fields restores current GitHub values');
expect($mapped['project-a']['category_key'] === 'none', 'Clearing category makes the project uncategorized');
expect($details->fields('project-b')['title'] === 'Second title', 'Clearing one project leaves other metadata intact');
try { $details->changes([$row], [], [$id => ''], [$id => '']); expect(false, 'Missing presentation input rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'incomplete', 'Missing presentation input rejected'); }
try { $details->changes([$row], [$id => str_repeat('x', 161)], [$id => ''], [$id => '']); expect(false, 'Overlong title rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'details', 'Overlong title rejected'); }
try { $details->changes([$row], [$id => ''], [$id => str_repeat('x', 1201)], [$id => '']); expect(false, 'Overlong description rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'details', 'Overlong description rejected'); }
try { $details->changes([$row], [$id => ''], [$id => ''], [$id => str_repeat('x', 81)]); expect(false, 'Overlong category rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'details', 'Overlong category rejected'); }
$prefs->set('project_details', $details->changes([$row], [$id => 'A &amp; B'], [$id => '&lt;script&gt;alert(1)&lt;/script&gt;'], [$id => 'Tools &amp; Utilities']));
$escaped_project = $api->get_all_repositories()[0];
require_once $phpbb_root . 'phpbb/session.php';
require_once $phpbb_root . 'phpbb/user.php';
class CardUser extends \phpbb\user
{
    public function __construct() {}
    public function format_date($gmepoch, $format = false, $forcedate = false) { return 'date:' . $gmepoch; }
}
require_once $extension . 'controller/main_controller.php';
$escaped_project['updated_at'] = '';
$rendered = \mundophpbb\githubportfolio\service\presentation::template_row($escaped_project, new CardUser());
expect($rendered['TITLE'] === 'A &amp; B' && !str_contains($rendered['DESCRIPTION'], '<script>'), 'Custom presentation is escaped at the public template boundary');
expect(preg_match('/^cat-[a-f0-9]{64}$/D', $rendered['CATEGORY_KEY']) === 1, 'Category filter keys cannot inject markup');
$prefs->set('project_details', '{malformed');
expect($details->fields('project-a')['title'] === '', 'Malformed stored presentation falls back to GitHub values');
try { $details->changes([$row], [$id => ''], [$id => ''], [$id => '']); expect(false, 'Corrupt metadata protected from overwriting'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'details', 'Corrupt metadata protected from overwriting'); }
// Exercise a complete visual POST through phpBB request casting and ACP persistence.
[$config, $store, $cache, $prefs, $api] = setup();
$details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs, $details);
$api->responses = [json_encode([repo('project-a')])];
$api->refresh();
$row = $manager->rows($api->get_catalog())[0]; $id = $row['ID'];
$request = new RequestStub(); $template = new TemplateStub(); $user = new UserStub(); $phpbb_container = new ContainerStub();
$phpbb_container->services = ['mundophpbb.githubportfolio.github_api' => $api, 'mundophpbb.githubportfolio.preferences' => $prefs,
    'mundophpbb.githubportfolio.project_details' => $details, 'mundophpbb.githubportfolio.downloadcenter_bridge' => new DownloadBridgeStub(), 'controller.helper' => new HelperStub()];
$module = new \mundophpbb\githubportfolio\acp\main_module(); $module->u_action = 'index.php?i=test';
$request->data = ['submit' => 'Save', 'gp_complete' => 1, 'gp_editor_mode' => 'visual', 'gp_snapshot' => $api->create_editor_snapshot([$row]),
    'mundophpbb_githubportfolio_username' => 'example', 'mundophpbb_githubportfolio_enabled' => 1,
    'gp_visible' => [$id => 1], 'gp_featured' => [$id => 1], 'gp_order' => [$id => 1], 'gp_discussion' => [$id => '123'],
    'gp_dc' => [$id => '0'], 'gp_image' => [$id => ''], 'gp_demo' => [$id => ''],
    'gp_title' => [$id => 'ACP title'], 'gp_description' => [$id => 'ACP description'], 'gp_category' => [$id => 'Extensions']];
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($details->fields('project-a')['title'] === 'ACP title' && $details->fields('project-a')['category'] === 'Extensions', 'Complete visual ACP submission saves custom presentation');
expect($api->get_all_repositories()[0]['featured'], 'Visual presentation and existing visibility controls save together');
$request->data['gp_snapshot'] = $api->create_editor_snapshot([$row]);
$request->data['gp_title'][$id] = str_repeat('x', 161);
$request->data['mundophpbb_githubportfolio_portal_title'] = 'Should not save';
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($details->fields('project-a')['title'] === 'ACP title' && ($config['mundophpbb_githubportfolio_portal_title'] ?? '') === '', 'Invalid presentation rejects all settings before writes');
require_once $extension . 'migrations/v_0_3_0.php';
$class = new ReflectionClass(\mundophpbb\githubportfolio\migrations\v_0_3_0::class);
$migration = $class->newInstanceWithoutConstructor();
$tool = new \phpbb\db\migration\tool\config_text($store);
foreach ($migration->update_data() as [$method, $args]) { [, $operation] = explode('.', $method); $tool->$operation(...$args); }
expect($details->fields('project-a')['title'] === 'ACP title', 'Version 0.3 migration does not overwrite existing presentation');

// Optional project media extends the existing account-scoped presentation setting.
[$config, $store, $cache, $prefs, $api] = setup();
$details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs, $details);
$api->responses = [json_encode([repo('project-a'), repo('project-b')])];
$api->refresh();
$rows = $manager->rows($api->get_catalog()); $row = $rows[0]; $id = $row['ID'];
expect($row['IMAGE_URL'] === '' && $row['DEMO_URL'] === '', 'Version 0.3 projects default to no image or demo');
$image_url = 'https://assets.example/project.png?width=900&fit=contain';
$demo_url = 'https://demo.example/project?mode=preview&theme=light';
$prefs->set('project_details', $details->changes([$row], [$id => ''], [$id => ''], [$id => ''],
    [$id => htmlspecialchars($image_url, ENT_QUOTES)], [$id => htmlspecialchars($demo_url, ENT_QUOTES)]));
$project = $api->get_all_repositories()[0];
expect($project['image_url'] === $image_url && $project['demo_url'] === $demo_url, 'Media-only project metadata is retained and applied');
expect($project['display_title'] === 'project-a', 'Optional media does not require a custom title');
$project['updated_at'] = '';
$rendered = \mundophpbb\githubportfolio\service\presentation::template_row($project, new CardUser());
expect(str_contains($rendered['IMAGE_URL'], '&amp;') && str_contains($rendered['DEMO_URL'], '&amp;'), 'Media URLs are escaped for HTML attributes');
$api->responses = [json_encode([repo('project-a', ['description' => 'Updated on GitHub']), repo('project-b')])];
expect($api->refresh() && $api->get_all_repositories()[0]['image_url'] === $image_url, 'API refresh preserves custom images');
$prefs->set('project_details', $details->changes([$row], [$id => 'Updated title'], [$id => ''], [$id => '']));
expect($details->fields('project-a')['demo_url'] === $demo_url, 'Text-only presentation updates preserve existing media');
$row_b = $rows[1]; $bid = $row_b['ID'];
$prefs->set('project_details', $details->changes([$row_b], [$bid => ''], [$bid => ''], [$bid => ''], [$bid => 'https://assets.example/b.webp'], [$bid => 'http://demo.example/b']));
expect($details->fields('project-a')['image_url'] === $image_url, 'Media edits retain projects on other editor pages');
expect($details->fields('project-b')['demo_url'] === 'http://demo.example/b', 'Demo links support HTTP as well as HTTPS');
$config->set('mundophpbb_githubportfolio_username', 'another-account');
expect($details->fields('project-a')['image_url'] === '', 'Media assignments stay within their GitHub account');
$config->set('mundophpbb_githubportfolio_username', 'example');
foreach (['javascript:alert(1)', 'data:image/png;base64,AAA', '//assets.example/a.png', 'http://assets.example/a.png',
    'https://user:secret@assets.example/a.png', 'https://assets.example/a b.png', 'https://assets.example/a\\b.png',
    'https:assets.example/a.png', 'https://assets.example/' . str_repeat('a', 2049)] as $bad_image)
{
    expect(!\mundophpbb\githubportfolio\service\project_details::valid_media_url($bad_image, true), 'Reject invalid image URL: ' . substr(json_encode($bad_image), 0, 85));
}
foreach (['javascript:alert(1)', 'ftp://demo.example/', '//demo.example/', 'https://user:secret@demo.example/'] as $bad_demo)
{
    expect(!\mundophpbb\githubportfolio\service\project_details::valid_media_url($bad_demo, false), 'Reject invalid demo URL: ' . json_encode($bad_demo));
}
try { $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [], [$id => '']); expect(false, 'Missing image form field rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'incomplete', 'Missing image form field rejected'); }
try { $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [$id => 'http://assets.example/a.png'], [$id => '']); expect(false, 'Insecure image input rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'media', 'Insecure image input rejected'); }
$prefs->set('project_details', $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => '']));
expect($details->fields('project-a')['image_url'] === '' && $details->fields('project-a')['demo_url'] === '', 'Blank media fields remove the image and demo');
expect($details->fields('project-b')['image_url'] === 'https://assets.example/b.webp', 'Removing media leaves other projects untouched');
// Invalid stored media is never projected into public URL attributes.
$prefs->set('project_details', json_encode(['example' => ['project-a' => ['title' => 'Safe title', 'image_url' => 'javascript:alert(1)', 'demo_url' => 'data:text/html,test']]]));
expect($api->get_all_repositories()[0]['image_url'] === '' && $api->get_all_repositories()[0]['demo_url'] === '', 'Unsafe stored media is omitted from public data');
$request = new RequestStub(); $template = new TemplateStub(); $user = new UserStub(); $phpbb_container = new ContainerStub();
$phpbb_container->services = ['mundophpbb.githubportfolio.github_api' => $api, 'mundophpbb.githubportfolio.preferences' => $prefs,
    'mundophpbb.githubportfolio.project_details' => $details, 'mundophpbb.githubportfolio.downloadcenter_bridge' => new DownloadBridgeStub(), 'controller.helper' => new HelperStub()];
$module = new \mundophpbb\githubportfolio\acp\main_module(); $module->u_action = 'index.php?i=test';
$request->data = ['submit' => 'Save', 'gp_complete' => 1, 'gp_editor_mode' => 'visual', 'gp_snapshot' => $api->create_editor_snapshot([$row]),
    'mundophpbb_githubportfolio_username' => 'example', 'mundophpbb_githubportfolio_enabled' => 1,
    'gp_visible' => [$id => 1], 'gp_featured' => [$id => 1], 'gp_order' => [$id => 1], 'gp_discussion' => [$id => ''],
    'gp_title' => [$id => ''], 'gp_description' => [$id => ''], 'gp_category' => [$id => ''],
    'gp_dc' => [$id => '0'], 'gp_image' => [$id => $image_url], 'gp_demo' => [$id => $demo_url]];
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($details->fields('project-a')['image_url'] === $image_url && $details->fields('project-a')['demo_url'] === $demo_url, 'ACP saves optional media through phpBB request casting');
$request->data['gp_snapshot'] = $api->create_editor_snapshot([$row]);
$request->data['gp_image'][$id] = 'javascript:alert(1)';
$request->data['mundophpbb_githubportfolio_portal_title'] = 'Do not save';
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($details->fields('project-a')['image_url'] === $image_url && ($config['mundophpbb_githubportfolio_portal_title'] ?? '') === '', 'Invalid media is rejected before any settings are written');
$request->data['gp_editor_mode'] = 'advanced';
unset($request->data['mundophpbb_githubportfolio_portal_title']);
try { $module->main('', ''); } catch (\RuntimeException $e) {}
expect($details->fields('project-a')['demo_url'] === $demo_url, 'Advanced lists mode leaves media unchanged');

// Download Center links share the existing account-scoped presentation metadata.
[$config, $store, $cache, $prefs, $api] = setup();
$details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs, $details);
$api->responses = [json_encode([repo('project-a')])];
$api->refresh();
$row = $manager->rows($api->get_catalog())[0]; $id = $row['ID'];
expect($row['DOWNLOAD_ITEM_ID'] === 0, 'Older projects default to no Download Center link');
$prefs->set('project_details', $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => '42']));
expect($details->fields('project-a')['download_item_id'] === 42, 'A download-only metadata entry is retained');
expect($api->get_all_repositories()[0]['download_item_id'] === 42, 'The item mapping is projected separately from API data');
$prefs->set('project_details', $details->changes([$row], [$id => 'New title'], [$id => ''], [$id => '']));
expect($details->fields('project-a')['download_item_id'] === 42, 'Text-only metadata updates preserve the item mapping');
$api->responses = [json_encode([repo('project-a', ['description' => 'Changed upstream'])])];
expect($api->refresh() && $api->get_all_repositories()[0]['download_item_id'] === 42, 'GitHub synchronization preserves Download Center links');
$config->set('mundophpbb_githubportfolio_username', 'another-account');
expect($details->fields('project-a')['download_item_id'] === 0, 'Download Center mappings are account-scoped');
$config->set('mundophpbb_githubportfolio_username', 'example');
foreach (['-1', '1.5', '1e2', '42 OR 1=1', '2147483648', 'not-an-id'] as $invalid_id) {
    try { \mundophpbb\githubportfolio\service\project_details::download_id($invalid_id); expect(false, 'Invalid numeric item mapping rejected'); }
    catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'download', 'Reject invalid item mapping: ' . $invalid_id); }
}
try { $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => ''], []); expect(false, 'Incomplete mapping rejected'); }
catch (\InvalidArgumentException $e) { expect($e->getMessage() === 'incomplete', 'Missing download mapping form field is rejected'); }
$prefs->set('project_details', $details->changes([$row], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => ''], [$id => '0']));
expect($details->fields('project-a')['download_item_id'] === 0 && $details->fields('project-a')['title'] === '', 'Clearing the final mapping removes empty presentation data');

// Preview the saved display rules without changing the catalog or its ordering.
[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_limit', 2);
$config->set('mundophpbb_githubportfolio_portal_limit', 3);
$config->set('mundophpbb_githubportfolio_sort_by', 'name');
$api->responses = [json_encode([
    repo('alpha'), repo('beta'), repo('gamma'), repo('regular-a'), repo('regular-b'),
    repo('secret', ['fork' => true]), repo('unselected'), repo('forked', ['fork' => true]),
    repo('old', ['archived' => true]),
])];
$api->refresh();
$prefs->set('selected_repos', 'alpha, beta, gamma, regular-a, regular-b, secret, forked, old');
$prefs->set('hidden_repos', 'SECRET');
$prefs->set('featured_repos', 'gamma, beta, alpha');
$catalog = $api->get_catalog();
$preview = $api->get_publication_preview($catalog, true);
$projects = $preview['projects'];
expect(array_column($preview['public'], 'name') === ['gamma', 'beta', 'alpha', 'regular-a', 'regular-b'],
    'Publication preview keeps featured and selected repository ordering');
expect($preview['public'] === $api->get_all_repositories(), 'Preview and public page use the same saved catalog');
expect($projects['gamma']['page'] === 1 && $projects['alpha']['page'] === 2 && $projects['regular-b']['page'] === 3,
    'Preview reports default catalog pages beyond the first page');
expect($projects['secret']['public_reason'] === 'hidden' && $projects['unselected']['public_reason'] === 'unselected',
    'Preview identifies the hidden and selected-list rules');
expect($projects['forked']['public_reason'] === 'fork' && $projects['old']['public_reason'] === 'archived',
    'Preview distinguishes the fork and archived filters');
expect($projects['gamma']['portal_status'] === 'portal_visible' && $projects['regular-a']['portal_status'] === 'portal_visible'
    && $projects['alpha']['portal_status'] === 'featured_limit' && $projects['regular-b']['portal_status'] === 'portal_limit'
    && $preview['portal_total'] === 3, 'Preview matches the portal featured slots and regular-card limit');
expect($api->get_publication_preview($catalog, false)['projects']['gamma']['portal_status'] === 'portal_unavailable',
    'Preview reports missing or disabled Forum Portal');
$config->set('mundophpbb_githubportfolio_show_portal_block', 0);
expect($api->get_publication_preview($catalog, true)['projects']['gamma']['portal_status'] === 'portal_disabled',
    'Preview reports a disabled portfolio block separately');
$config->set('mundophpbb_githubportfolio_enabled', 0);
expect($api->get_publication_preview($catalog, true)['projects']['gamma']['public_reason'] === 'disabled',
    'Preview remains available when public display is disabled');
expect($api->get_catalog() === $catalog && count($api->requests) === 1,
    'Preview uses the synchronized catalog without fetching from GitHub or altering it');


$manager = new \mundophpbb\githubportfolio\service\repository_manager($config, $prefs,
    new \mundophpbb\githubportfolio\service\project_details($config, $prefs));
$unselected = $manager->rows([repo('unselected')])[0];
$id = $unselected['ID'];
$changes = $manager->changes([$unselected], [], [], [$id => 0], [$id => '123']);
expect(!str_contains($changes['hidden_repos'], 'unselected') && str_contains($changes['repo_discussions'], 'unselected = 123'),
    'Editing another field keeps excluded projects outside the selected list without explicitly hiding them');

$search_rows = $manager->rows([
    repo('z-bookmark'),
    repo('searchable', ['description' => 'Repository description', 'language' => 'C++']),
]);
foreach ($search_rows as &$search_row)
{
    if ($search_row['NAME'] === 'searchable')
    {
        $search_row['CUSTOM_TITLE'] = 'Edição & Ferramentas';
        $search_row['CATEGORY'] = 'Extensões';
        $search_row['CUSTOM_DESCRIPTION'] = 'Local metadata';
    }
}
unset($search_row);
foreach (['EDIÇÃO & FERRAMENTAS', "EDIC\u{0327}A\u{0303}O", 'extensões', 'repository description', 'local metadata', 'C++'] as $term)
{
    expect(array_column($manager->search_rows($search_rows, $term), 'NAME') === ['searchable'], 'Search matches the saved text: ' . $term);
}
expect(array_column($manager->search_rows($search_rows, 'BOOKMARK'), 'NAME') === ['z-bookmark'],
    'Search matches a partial repository name regardless of case');
expect($manager->search_rows($search_rows, 'no-match') === [] && $manager->search_rows($search_rows, '') === $search_rows,
    'Search returns an empty result or the unfiltered rows as appropriate');

$prefs->set('featured_repos', 'alpha');
$prefs->set('manual_order', "delta\nalpha\ngamma");
$manager_rows = $manager->rows([repo('alpha'), repo('delta'), repo('gamma')]);
$visible = $featured_flags = $orders = $targets = [];
foreach ($manager_rows as $manager_row)
{
    $id = $manager_row['ID'];
    $visible[$id] = (int) $manager_row['VISIBLE'];
    $featured_flags[$id] = (int) ($manager_row['FEATURED'] || $manager_row['NAME'] === 'gamma');
    $orders[$id] = $manager_row['ORDER'];
    $targets[$id] = $manager_row['DISCUSSION'];
}
$changes = $manager->changes($manager_rows, $visible, $featured_flags, $orders, $targets);
expect($changes['manual_order'] === "delta\nalpha\ngamma" && $changes['featured_repos'] === "alpha\ngamma",
    'Changing a featured checkbox preserves the saved manual order for template rows');

// 1.7.0: accent-insensitive search, shared cards, display-title ordering and portal featured slots.
use mundophpbb\githubportfolio\service\presentation;
expect(presentation::fold('Relatório') === presentation::fold('RELATORIO'), 'Folding ignores accents and case');
expect(presentation::fold("Relato\u{0301}rio") === presentation::fold('relatório'), 'Folding treats NFD and NFC input alike');
expect(presentation::fold('Ünïcödé çaçá') === 'unicode caca', 'Folding removes combining marks from Portuguese and other Latin text');
expect(presentation::language_class('C++') === 'cpp' && presentation::language_class('C#') === 'csharp'
    && presentation::language_class('Jupyter Notebook') === 'jupyter-notebook' && presentation::language_class('') === 'generic',
    'Shared language classes keep distinct C-family identifiers');

$accent_rows = $manager->rows([repo('relatorios', ['description' => 'Gerador de relatórios'])]);
expect(array_column($manager->search_rows($accent_rows, 'relatorios'), 'NAME') === ['relatorios']
    && array_column($manager->search_rows($accent_rows, 'RELATÓRIOS'), 'NAME') === ['relatorios'],
    'ACP search ignores accents in both the query and the project text');

$card = presentation::template_row(repo('x<y', ['display_title' => 'Tom & "Jerry"', 'language' => 'C#', 'stargazers_count' => '7']), new CardUser());
expect($card['TITLE'] === 'Tom &amp; &quot;Jerry&quot;' && $card['NAME'] === 'x&lt;y' && $card['LANGUAGE_CLASS'] === 'csharp'
    && $card['STARS'] === 7 && str_starts_with($card['UPDATED_AT'], 'date:'), 'Shared card rows escape text at the render boundary');

[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_sort_by', 'name');
$api->responses = [json_encode([repo('zeta'), repo('beta'), repo('item10'), repo('item9'), repo('Ábaco')])];
$api->refresh();
$details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
$prefs->set('project_details', json_encode(['example' => ['zeta' => ['title' => 'Alpha tool']]]));
expect(array_column($api->get_all_repositories(), 'name') === ['Ábaco', 'zeta', 'beta', 'item9', 'item10'],
    'Default name order uses the displayed title, natural numbers and ignores accents');

[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_portal_limit', 4);
$api->responses = [json_encode([repo('f1'), repo('f2'), repo('f3'), repo('r1'), repo('r2'), repo('r3'), repo('r4')])];
$api->refresh();
$prefs->set('featured_repos', 'f1, f2, f3');
$public = $api->get_all_repositories();
expect(count(array_filter(array_column($api->get_portal_repositories($public), 'featured'))) === 2,
    'Portal keeps two featured slots when the setting is absent');
$config->set('mundophpbb_githubportfolio_portal_featured_limit', 1);
$portal = $api->get_portal_repositories($public);
expect(count($portal) === 4 && count(array_filter(array_column($portal, 'featured'))) === 1, 'Portal featured slots follow the setting');
$config->set('mundophpbb_githubportfolio_portal_featured_limit', 0);
$portal = $api->get_portal_repositories($public);
expect(count($portal) === 4 && !array_filter(array_column($portal, 'featured')), 'Zero featured slots show only regular projects');
$preview = $api->get_publication_preview($api->get_catalog(), true);
expect($preview['projects']['f1']['portal_status'] === 'featured_limit' && $preview['projects']['r1']['portal_status'] === 'portal_visible',
    'Publication preview explains featured projects excluded by the slot setting');
$config->set('mundophpbb_githubportfolio_portal_featured_limit', 99);
expect($api->get_portal_featured_limit() === 12, 'Featured slot setting is clamped');

// 1.7.0: github_client, catalog_builder and the ACP controller service.
$client = new FakeClient();
$client->responses = [null, json_encode([repo('fresh')])];
expect($client->fetch_repositories('example', '') === null && $client->last_error() === 'network', 'Client reports a failed fetch');
expect(array_column($client->fetch_repositories('example', '') ?? [], 'name') === ['fresh'] && $client->last_error() === '' && $client->retry_at() === 0,
    'Client clears the previous error on the next fetch');
$client->responses = ['rate'];
expect($client->fetch_repositories('example', '') === null && $client->last_error() === 'rate' && $client->retry_at() > time(), 'Client exposes the GitHub retry deadline');
expect($client->fetch_repositories('example', "bad token") === null && $client->last_error() === 'auth', 'Client rejects tokens with control characters or spaces');

[$config, $store, $cache, $prefs, $api] = setup();
$builder = new \mundophpbb\githubportfolio\service\catalog_builder($config, $prefs, new \mundophpbb\githubportfolio\service\project_details($config, $prefs));
$prefs->set('hidden_repos', 'secret');
$excluded = [];
$built = $builder->build([repo('shown'), repo('secret'), repo('copy', ['fork' => true]), repo('old', ['archived' => true])], $excluded);
expect(array_column($built, 'name') === ['shown'] && $excluded === ['secret' => 'hidden', 'copy' => 'fork', 'old' => 'archived'],
    'Catalog builder applies publication rules without the API facade');
expect($builder->get_publication_preview([repo('shown')], false, true)['public'] === [], 'Preview publishes nothing while the extension is disabled');

[$config, $store, $cache, $prefs, $api] = setup();
$api->responses = [json_encode([repo('broken-link'), repo('good-link'), repo('no-link')])];
$api->refresh();
$prefs->set('repo_discussions', "broken-link = 999\ngood-link = 5");
DiagnosticsStub::$result = ['999' => 'missing', '5' => 'ok']; DiagnosticsStub::$seen = [];
$request = new RequestStub(); $template = new TemplateStub(); $user = new UserStub(); $phpbb_container = new ContainerStub();
$phpbb_container->services = ['mundophpbb.githubportfolio.github_api' => $api, 'mundophpbb.githubportfolio.preferences' => $prefs,
    'mundophpbb.githubportfolio.project_details' => new \mundophpbb\githubportfolio\service\project_details($config, $prefs),
    'mundophpbb.githubportfolio.downloadcenter_bridge' => new DownloadBridgeStub(), 'controller.helper' => new HelperStub()];
$module = new \mundophpbb\githubportfolio\acp\main_module(); $module->u_action = 'index.php?i=test';
$request->data = ['gp_links' => 'discussion'];
$module->main('', '');
expect($module->tpl_name === 'acp_githubportfolio_body' && $module->page_title === 'ACP_GITHUBPORTFOLIO_TITLE', 'ACP module still sets its template and title');
expect(array_column($template->blocks['gp_repos'] ?? [], 'NAME') === ['broken-link'] && $template->blocks['gp_repos'][0]['DISCUSSION_DIAGNOSTIC_WARNING'] === true,
    'ACP link filter uses the injected discussion diagnostics');
expect(in_array('999', DiagnosticsStub::$seen, true) && in_array('5', DiagnosticsStub::$seen, true), 'Diagnostics receive every saved discussion target');

// Conditional requests: per-page ETags, rebuilt 304 pages and token-bound validators.
$conditional = static fn(array $headers): ?string => ($match = preg_grep('/^If-None-Match: /', $headers)) ? substr(reset($match), 15) : null;
$page_one = []; for ($i = 0; $i < 100; $i++) { $page_one[] = repo(sprintf('p%03d', $i)); }
$client = new FakeClient();
$client->responses = [['body' => json_encode($page_one), 'etag' => 'W/"one"', 'next' => true], ['body' => json_encode([repo('zz-last')]), 'etag' => '"two"', 'next' => false]];
$first = $client->fetch_repositories('example', 'ghp_token');
$validators = $client->validators();
expect(count($first) === 101 && array_column($validators['pages'], 'etag') === ['W/"one"', '"two"'] && $validators['pages'][1]['names'] === ['zz-last'],
    'Successful fetch records an ETag and the project names of every page');
expect($validators['token_key'] === hash('sha256', 'ghp_token') && !str_contains(json_encode($validators), 'ghp_token'), 'Validators store a token hash, never the token');
expect($conditional($client->sent[0]) === null, 'The first fetch sends no condition');

$client->sent = [];
$client->responses = [['status' => 304], ['status' => 304]];
$again = $client->fetch_repositories('example', 'ghp_token', ['validators' => $validators, 'repositories' => $first]);
expect($again === $first && $client->unchanged(), 'All pages Not Modified reproduce the previous catalog');
expect($conditional($client->sent[0]) === 'W/"one"' && $conditional($client->sent[1]) === '"two"', 'Each page sends its own If-None-Match');
expect($client->validators() === $validators, 'Unchanged pages keep their validators');

$client->sent = [];
$client->responses = [['status' => 304], ['body' => json_encode([repo('zz-last', ['stargazers_count' => 50]), repo('zz-new')]), 'etag' => '"three"', 'next' => false]];
$mixed = array_column($client->fetch_repositories('example', 'ghp_token', ['validators' => $validators, 'repositories' => $first]), null, 'name');
expect(count($mixed) === 102 && $mixed['zz-last']['stargazers_count'] === 50 && isset($mixed['p000']) && !$client->unchanged(),
    'A changed page is downloaded while an unchanged page is rebuilt');
expect($client->validators()['pages'][1]['etag'] === '"three"', 'The changed page stores its new ETag');

$client->sent = [];
$client->responses = [['body' => json_encode($page_one), 'next' => true], ['body' => json_encode([repo('zz-last')]), 'next' => false]];
$client->fetch_repositories('example', 'ghp_other', ['validators' => $validators, 'repositories' => $first]);
expect($conditional($client->sent[0]) === null && $conditional($client->sent[1]) === null, 'A different token discards the stored validators');

$client->sent = [];
$client->responses = [['status' => 304]];
expect($client->fetch_repositories('example', 'ghp_token', ['validators' => $validators, 'repositories' => [repo('p000')]]) === null
    && $client->last_error() === 'response' && $conditional($client->sent[0]) === null,
    'No condition is sent when the previous page cannot be rebuilt, and an unexpected 304 fails the sync');

$client->responses = [['body' => json_encode([repo('one')]), 'etag' => "\"x\"\r\nX-Injected: 1", 'next' => false]];
$client->fetch_repositories('example', '');
expect($client->validators()['pages'][0]['etag'] === '', 'Malformed ETags are not stored or sent back');
expect(\mundophpbb\githubportfolio\service\github_client::valid_etag('W/"a1-b2"') && !\mundophpbb\githubportfolio\service\github_client::valid_etag('"a"b"'),
    'ETag syntax check accepts weak tags and rejects embedded quotes');

[$config, $store, $cache, $prefs, $api] = setup();
$api->responses = [['body' => json_encode([repo('alpha'), repo('beta')]), 'etag' => '"cat"', 'next' => false]];
$api->refresh();
$synced = $api->get_sync_state()['synced_at'];
$cache->purge();
$api->responses = [['status' => 304]];
$before = count($api->requests);
expect($api->refresh() && count($api->requests) === $before + 1 && array_column($api->get_catalog(), 'name') === ['alpha', 'beta']
    && $api->get_sync_state()['status'] === 'ok' && $api->get_sync_state()['synced_at'] >= $synced,
    'A Not Modified synchronization keeps the saved catalog and counts as a successful sync');

// Overdue scheduled synchronization warning.
[$config, $store, $cache, $prefs, $api] = setup();
$config->set('mundophpbb_githubportfolio_cache_ttl', 1800);
expect(!$api->is_sync_overdue(time() + 86400), 'No overdue warning before the first attempt');
$api->responses = [json_encode([repo('alpha')])];
$api->refresh();
expect(!$api->is_sync_overdue(), 'No overdue warning right after a sync');
expect($api->overdue_after() === 5400 && !$api->is_sync_overdue(time() + 5400) && $api->is_sync_overdue(time() + 5401),
    'Overdue after three intervals');
$config->set('mundophpbb_githubportfolio_cache_ttl', 60);
expect($api->overdue_after() === 3600 && !$api->is_sync_overdue(time() + 3000), 'Short intervals still wait at least one hour');
$config->set('mundophpbb_githubportfolio_enabled', 0);
expect(!$api->is_sync_overdue(time() + 86400), 'No overdue warning while the extension is disabled');
$config->set('mundophpbb_githubportfolio_enabled', 1);
$catalog_store = (new ReflectionProperty(\mundophpbb\githubportfolio\service\github_api::class, 'catalog_store'))->getValue($api);
$state = $catalog_store->load('example');
$catalog_store->save('example', ['retry_at' => time() + 86400 * 2] + $state, true); $cache->purge();
expect(!$api->is_sync_overdue(time() + 86400), 'No overdue warning while GitHub asked to wait');
$catalog_store->save('example', ['attempted_at' => time() - 7200, 'retry_at' => 0] + $state, true); $cache->purge();
expect($api->is_sync_overdue(), 'A stopped schedule is reported');

$request = new RequestStub(); $template = new TemplateStub(); $user = new UserStub(); $phpbb_container = new ContainerStub();
$phpbb_container->services = ['mundophpbb.githubportfolio.github_api' => $api, 'mundophpbb.githubportfolio.preferences' => $prefs,
    'mundophpbb.githubportfolio.project_details' => new \mundophpbb\githubportfolio\service\project_details($config, $prefs),
    'mundophpbb.githubportfolio.downloadcenter_bridge' => new DownloadBridgeStub(), 'controller.helper' => new HelperStub()];
$module = new \mundophpbb\githubportfolio\acp\main_module(); $module->u_action = 'index.php?i=test';
$module->main('', '');
expect($template->vars['S_GP_SYNC_OVERDUE'] === true && $template->vars['GP_SYNC_OVERDUE'] === 'ACP_GP_SYNC_OVERDUE',
    'ACP shows the overdue warning for web-triggered cron');
$config->set('use_system_cron', 1); $template->vars = [];
$module->main('', '');
expect($template->vars['GP_SYNC_OVERDUE'] === 'ACP_GP_SYNC_OVERDUE_SYSTEM_CRON', 'ACP points to the server task when the system cron is used');
$api->responses = [json_encode([repo('alpha')])];
$api->refresh(); $template->vars = [];
$module->main('', '');
expect($template->vars['S_GP_SYNC_OVERDUE'] === false, 'The warning clears after a successful sync');

// 1.7.2: project versions from composer.json.
$raw = static fn(string $name): string => 'https://raw.githubusercontent.com/example/' . $name . '/HEAD/composer.json';
$composer = static fn(string $version): array => ['status' => 200, 'body' => json_encode(['name' => 'example/x', 'version' => $version])];
$gh = \mundophpbb\githubportfolio\service\github_client::class;
expect($gh::composer_version('{"version":" 1.7.2 "}') === '1.7.2' && $gh::composer_version('{"version":"v2.0.0-RC1"}') === 'v2.0.0-RC1',
    'composer.json versions are read and trimmed');
expect($gh::composer_version('{"name":"a/b"}') === '' && $gh::composer_version('not json') === '' && $gh::composer_version('{"version":123}') === ''
    && $gh::composer_version('{"version":"<b>1</b>"}') === '' && $gh::composer_version('{"version":"1.' . str_repeat('0', 60) . '"}') === '',
    'Missing, non-string, malformed or oversized versions are ignored');

[$config, $store, $cache, $prefs, $api] = setup();
$old_push = ['pushed_at' => '2026-10-01T10:00:00Z'];
$api->files = [$raw('alpha') => $composer('1.2.0'), $raw('beta') => ['status' => 404, 'body' => 'Not Found']];
$api->responses = [['body' => json_encode([repo('alpha', $old_push), repo('beta', $old_push), repo('gamma', $old_push)]), 'etag' => '"v1"', 'next' => false]];
expect($api->refresh(), 'A sync succeeds when a composer.json cannot be read');
$versions = array_column($api->get_catalog(), 'composer_version', 'name');
expect($versions === ['alpha' => '1.2.0', 'beta' => '', 'gamma' => ''], 'Each project receives the version of its composer.json');
expect($api->file_requests === [$raw('alpha'), $raw('beta'), $raw('gamma')], 'composer.json is requested from the default branch of every project');

$api->file_requests = []; $api->files = [$raw('gamma') => $composer('0.9.1')];
$api->responses = [['status' => 304]];
$api->refresh();
expect($api->file_requests === [$raw('gamma')], 'Only the unanswered project is retried; read and absent files are not requested again');
expect(array_column($api->get_catalog(), 'composer_version', 'name')['gamma'] === '0.9.1', 'A retried project receives its version');

$api->file_requests = []; $api->files = [];
$api->responses = [['body' => json_encode([repo('alpha', ['pushed_at' => '2026-11-01T10:00:00Z']), repo('beta', $old_push), repo('gamma', $old_push)]), 'etag' => '"v2"', 'next' => false]];
$api->refresh();
expect($api->file_requests === [$raw('alpha')], 'A new push requests that project again');
expect(array_column($api->get_catalog(), 'composer_version', 'name') === ['alpha' => '1.2.0', 'beta' => '', 'gamma' => '0.9.1'],
    'The known version stays on the card while the new one cannot be read');
$api->file_requests = []; $api->files = [$raw('alpha') => $composer('1.3.0')];
$api->responses = [['status' => 304]];
$api->refresh();
expect(array_column($api->get_catalog(), 'composer_version', 'name')['alpha'] === '1.3.0', 'The version is updated after the push');

$api->file_requests = []; $api->files = [$raw('alpha') => $composer('1.4.0')];
$api->responses = [['body' => json_encode([repo('alpha', ['pushed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 30)])]), 'etag' => '"v3"', 'next' => false]];
$api->refresh();
$api->files = [$raw('alpha') => $composer('1.4.1')];
$api->responses = [['status' => 304]];
$api->refresh();
expect(count($api->file_requests) === 2 && $api->get_catalog()[0]['composer_version'] === '1.4.1',
    'A project pushed moments ago is rechecked, because the raw host may still serve the previous file');

$card = \mundophpbb\githubportfolio\service\presentation::template_row(['name' => 'a', 'composer_version' => '1.4.1', 'download_version' => 'v1.4.1'], new CardUser());
expect($card['VERSION'] === '1.4.1' && $card['DOWNLOAD_VERSION_DIFFERS'] === false, 'Equal GitHub and download versions produce one badge');
$card = \mundophpbb\githubportfolio\service\presentation::template_row(['name' => 'a', 'composer_version' => '1.4.1', 'download_version' => '1.4.0'], new CardUser());
expect($card['DOWNLOAD_VERSION_DIFFERS'] === true, 'A different download version is flagged for its own badge');
$card = \mundophpbb\githubportfolio\service\presentation::template_row(['name' => 'a', 'download_version' => '2.0'], new CardUser());
expect($card['VERSION'] === '' && $card['DOWNLOAD_VERSION_DIFFERS'] === true, 'Without a composer version the download version is still shown');

echo "Completed $checks checks.\n";
