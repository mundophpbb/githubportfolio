<?php
/**
 * Render the public page and the Forum Portal block through phpBB's real Twig
 * environment, lexer and template events. PHPBB_ROOT must point to a phpBB
 * source tree with Composer dependencies installed.
 *
 * PHPBB_ROOT=/path/to/phpBB php tests/render-regression.php
 */
if (PHP_SAPI !== 'cli')
{
    exit;
}
$root = rtrim(getenv('PHPBB_ROOT') ?: dirname(__DIR__, 4), '/') . '/';
$ext = dirname(__DIR__) . '/';
define('IN_PHPBB', true);
$phpbb_root_path = $root; $phpEx = 'php';
require $root . 'vendor/autoload.php';
require $root . 'includes/utf/utf_tools.php';
require $root . 'includes/functions.php';
require $root . 'includes/constants.php';
spl_autoload_register(static function ($class) use ($root, $ext) {
    if (str_starts_with($class, 'phpbb\\')) { $f = $root . str_replace('\\', '/', $class) . '.php'; }
    elseif (str_starts_with($class, 'mundophpbb\\githubportfolio\\')) { $f = $ext . str_replace('\\', '/', substr($class, strlen('mundophpbb\\githubportfolio\\'))) . '.php'; }
    else { return; }
    if (is_file($f)) { require $f; }
});

class PathHelper extends \phpbb\path_helper
{
    public function __construct(private string $root) {}
    public function get_phpbb_root_path() { return $this->root; }
    public function get_php_ext() { return 'php'; }
    public function get_adm_relative_path() { return null; }
    public function get_web_root_path() { return './'; }
    public function update_web_root_path($path) { return $path; }
}
class Lang
{
    public array $strings = [];
    public function lang(...$args) { $k = array_shift($args); $s = $this->strings[$k] ?? $k; return $args ? vsprintf($s, $args) : $s; }
    public function lang_raw($k) { return $this->strings[$k] ?? $k; }
    public function is_set($k) { return isset($this->strings[$k]); }
}
class RenderUser extends \phpbb\user
{
    public function __construct(private Lang $l) { $this->data = ['user_id' => 1, 'user_type' => 0]; }
    public function lang() { return $this->l->lang(...func_get_args()); }
    public function format_date($gmepoch, $format = false, $forcedate = false) { return gmdate('Y-m-d', (int) $gmepoch); }
}
class ExtManager
{
    public function is_enabled($n) { return false; }
    public function all_enabled($phpbb_relative = true) { return []; }
}

function harness(string $root, string $ext): array
{
    $lang = new Lang();
    $l = []; $lang_file = $ext . 'language/en/common.php';
    $lang_strings = (static function () use ($lang_file) { $lang = []; include $lang_file; return $lang; })();
    $lang->strings = $lang_strings + ['PAGE_NOT_FOUND' => 'Page not found', 'YES' => 'Yes', 'NO' => 'No', 'COLON' => ':'];
    $config = new \phpbb\config\config(['version' => '3.3.15', 'assets_version' => 1, 'load_tplcompile' => 1, 'tpl_allow_php' => 0]);
    $fs = new \phpbb\filesystem\filesystem();
    $ph = new PathHelper($root);
    $loader = new \phpbb\template\twig\loader($fs);
    $env = new \phpbb\template\twig\environment($config, $fs, $ph, false, null, $loader, null, ['cache' => false, 'debug' => true, 'auto_reload' => true, 'autoescape' => false]);
    $env->setLexer(new \phpbb\template\twig\lexer($env));
    $context = new \phpbb\template\context();
    $user = new RenderUser($lang);
    $template = new \phpbb\template\twig\twig($ph, $config, $context, $env, false, $user, [new \phpbb\template\twig\extension($context, $env, $lang)]);
    $template->set_custom_style([
        ['name' => 'harness', 'ext_path' => 'styles/all/template'],
    ], [__DIR__ . '/fixtures/style/', $ext . 'styles/all/template/']);
    $loader->addSafeDirectory($ext . 'styles/all/template/');
    $loader->addPath($ext . 'styles/all/template/', 'mundophpbb_githubportfolio');
    $loader->addPath($ext . 'styles/all/theme/', 'mundophpbb_githubportfolio');
    $loader->addSafeDirectory($ext . 'styles/all/theme/');
    return [$template, $context, $user, $config, $env, $lang];
}

class HarnessExtManager extends \phpbb\extension\manager
{
    public function __construct(private string $ext) {}
    public function all_enabled($phpbb_relative = true) { return ['mundophpbb/githubportfolio' => $this->ext]; }
    public function is_enabled($name) { return $name === 'mundophpbb/githubportfolio'; }
}
class TextStore extends \phpbb\config\db_text
{
    public array $data = [];
    public function __construct() {}
    public function get_array(array $keys) { return array_intersect_key($this->data, array_flip($keys)); }
    public function set($key, $value) { $this->data[$key] = $value; }
}
class MemCache implements \phpbb\cache\driver\driver_interface
{
    public array $d = [];
    public function load() {} public function unload() {} public function save() {} public function tidy() {}
    public function get($n) { return $this->d[$n] ?? false; }
    public function put($n, $v, $t = 0) { $this->d[$n] = $v; }
    public function purge() { $this->d = []; } public function destroy($n, $t = '') { unset($this->d[$n]); }
    public function _exists($n) { return isset($this->d[$n]); }
    public function sql_load($q) {} public function sql_save(\phpbb\db\driver\driver_interface $db, $q, $r, $t) {}
    public function sql_exists($q) {} public function sql_fetchrow($q) {} public function sql_fetchfield($q, $f) {}
    public function sql_rowseek($r, $q) {} public function sql_freeresult($q) {} public function clean_query_id($q) {}
}
class MemStore extends \mundophpbb\githubportfolio\service\catalog_store
{
    public array $rows = [];
    public function __construct() {}
    public function load(string $a): ?array { return $this->rows[$a] ?? null; }
    public function save(string $a, array $s, bool $e): void { $this->rows[$a] = $s; }
}
class NoLock extends \phpbb\lock\db { public function __construct() {} public function acquire() { return true; } public function release() {} }
class NoBridge extends \mundophpbb\githubportfolio\service\downloadcenter_bridge
{
    public function __construct() {}
    public function enrich(array $repos): array
    {
        foreach ($repos as &$r) { $r['download_url'] = $r['name'] === 'alpha' ? '/app.php/downloads/item/5' : ''; $r['download_version'] = $r['name'] === 'alpha' ? '2.0' : ''; }
        return $repos;
    }
}
class Helper extends \phpbb\controller\helper
{
    public function __construct($template) { $this->template = $template; }
    public function route($route, array $params = [], $is_amp = true, $session_id = false, $reference_type = 1)
    {
        $q = http_build_query($params, '', $is_amp ? '&amp;' : '&');
        return '/app.php/' . $route . ($q !== '' ? '?' . $q : '');
    }
    public function render($template_file, $page_title = '', $status_code = 200, $display_online_list = false, $item_id = 0, $item = 'forum', $send_headers = false)
    {
        global $phpbb_dispatcher;
        $phpbb_dispatcher->dispatch('core.page_header');
        $this->template->set_filenames(['body' => $template_file]);
        return new \Symfony\Component\HttpFoundation\Response($this->template->assign_display('body'));
    }
}
class Dispatcher extends \phpbb\event\dispatcher {}
class Pagination
{
    public function __construct(private $template) {}
}

function repo(string $name, array $extra = []): array
{
    return array_merge(['name' => $name, 'html_url' => 'https://github.com/example/' . $name, 'description' => 'Ferramenta de relatórios ' . $name,
        'language' => 'PHP', 'stargazers_count' => 3, 'updated_at' => '2026-11-16T10:00:00Z', 'fork' => false, 'archived' => false], $extra);
}

/** Build a scenario: returns [template, api, user, config, listener, controller]. */
function scenario(string $root, string $ext, array $config_values, array $repos, array $prefs_values, string $route): array
{
    global $phpbb_dispatcher;
    [$template, $context, $user, $config, $env, $lang] = harness($root, $ext);
    $env_ext = new HarnessExtManager($ext);
    $ref = new ReflectionProperty(\phpbb\template\twig\environment::class, 'extension_manager');
    $ref->setValue($env, $env_ext);
    foreach ($config_values + ['mundophpbb_githubportfolio_enabled' => 1, 'mundophpbb_githubportfolio_username' => 'example',
        'mundophpbb_githubportfolio_limit' => 6, 'server_name' => 'forum.example'] as $k => $v) { $config->set($k, $v, false); }
    $text = new TextStore();
    $prefs = new \mundophpbb\githubportfolio\service\preferences($config, $text);
    foreach ($prefs_values as $k => $v) { $prefs->set($k, $v); }
    $details = new \mundophpbb\githubportfolio\service\project_details($config, $prefs);
    $store = new MemStore();
    $store->rows['example'] = ['repositories' => $repos, 'status' => 'ok', 'attempted_at' => time(), 'synced_at' => time(), 'retry_at' => 0];
    $api = new \mundophpbb\githubportfolio\service\github_api($config, new MemCache(), $prefs, $details, $store, new NoLock());
    $helper = new Helper($template);
    $request = new \Symfony\Component\HttpFoundation\Request();
    $request->attributes->set('_route', $route);
    $listener = new \mundophpbb\githubportfolio\event\main_listener($template, $helper, $config, $user, $api, new NoBridge(), $request);
    $phpbb_dispatcher = new Dispatcher();
    $phpbb_dispatcher->addSubscriber($listener);
    return [$template, $api, $user, $config, $listener, $helper];
}

// Scenarios
$fails = 0; $n = 0;
function check($cond, $label) { global $fails, $n; $n++; echo ($cond ? 'PASS' : 'FAIL') . ": $label\n"; if (!$cond) { $fails++; } }

$repos = [repo('alpha', ['language' => 'C#', 'composer_version' => '1.9.0']), repo('beta', ['composer_version' => '1.2.3']), repo('gamma', ['stargazers_count' => 9]), repo('delta', ['description' => 'Gerador de relatórios'])];
$prefs = ['featured_repos' => 'alpha', 'repo_discussions' => "beta = 42",
    'project_details' => json_encode(['example' => ['gamma' => ['title' => 'Gamma & "Tools"', 'image_url' => 'https://img.example/g.png?a=1&b=2']]])];

function controller($template, $user, $helper, $api, $config, array $get)
{
    global $phpbb_dispatcher;
    $_GET = $get; $_REQUEST = $get;
    $request = new \phpbb\request\request(null, false);
    $pagination = new \phpbb\pagination($template, $user, $helper, $phpbb_dispatcher);
    return new \mundophpbb\githubportfolio\controller\main_controller($template, $user, $helper, $api, $config, new NoBridge(), $request, $pagination);
}

// 1. Public page, small catalog (client-side filters).
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, [], $repos, $prefs, 'mundophpbb_githubportfolio_page');
$html = controller($template, $user, $helper, $api, $config, [])->handle()->getContent();
check(substr_count($html, '<article class="githubportfolio-card') === 4, 'Public page renders four cards through the shared partial');
check(str_contains($html, 'githubportfolio-card--featured githubportfolio-card--page-portal') && substr_count($html, 'githubportfolio-badge--accent') === 1, 'One featured card with page classes and badge');
check(substr_count($html, 'data-language=') === 4 && str_contains($html, 'data-language="csharp"'), 'Page cards keep the filter data attributes');
check(str_contains($html, 'Gamma &amp; &quot;Tools&quot;') && !str_contains($html, 'Gamma & "Tools"'), 'Custom title is escaped once');
check(str_contains($html, 'src="https://img.example/g.png?a=1&amp;b=2" alt=""'), 'Card image is decorative (empty alt) with an escaped URL');
check(str_contains($html, 'href="https://forum.example/viewtopic.php?t=42"') || preg_match('#href="[^"]*viewtopic\.php\?t=42"#', $html) === 1, 'Discussion button links to the topic');
check(substr_count($html, 'viewtopic.php?t=42') === 1, 'Discussion link appears once per card (badge is no longer a second link)');
check(str_contains($html, 'Download') && str_contains($html, '/app.php/downloads/item/5'), 'Download Center button rendered');
check(substr_count($html, 'githubportfolio-badge--version') === 3 && preg_match('#badge--version" title="[^"G][^"]*">[^<:]+: 1\.2\.3<#', $html) === 1,
    'The composer.json version is a badge on each card that has one');
check(preg_match('#badge--version" title="[^"]+">[^<:]+: 1\.9\.0<#', $html) === 1 && preg_match('#badge--download-version" title="[^"G][^"]*">[^<:]+: 2\.0<#', $html) === 1,
    'A different Download Center version gets its own labelled badge');
check(preg_match('#HEAD_ASSETS\[[^\]]*githubportfolio\.css#', $html) === 1, 'Stylesheet included on the public page');
check(preg_match('#FOOT_SCRIPTS\[[^\]]*githubportfolio_media\.js[^\]]*githubportfolio\.js#s', $html) === 1, 'Media and filter scripts included on the public page');
check(!preg_match('/\{L_[A-Z_]+\}|>[^<]*\bGITHUBPORTFOLIO_[A-Z_]+/', $html), 'No unresolved language placeholders');

// 2. Public page, server search ignores accents.
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, [], $repos, $prefs, 'mundophpbb_githubportfolio_page');
$html = controller($template, $user, $helper, $api, $config, ['gp_q' => 'RELATORIOS', 'gp_sort' => 'name'])->handle()->getContent();
check(substr_count($html, '<article class="githubportfolio-card') === 4, 'Server search "RELATORIOS" matches "relatórios" in every card');
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, [], $repos, $prefs, 'mundophpbb_githubportfolio_page');
$html = controller($template, $user, $helper, $api, $config, ['gp_q' => 'gerador'])->handle()->getContent();
check(substr_count($html, '<article class="githubportfolio-card') === 1 && str_contains($html, '>delta<'), 'Server search narrows to the matching project');

// 3. Disabled extension: 404.
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, ['mundophpbb_githubportfolio_enabled' => 0], $repos, $prefs, 'mundophpbb_githubportfolio_page');
try { controller($template, $user, $helper, $api, $config, [])->handle(); check(false, 'Disabled page returns 404'); }
catch (\phpbb\exception\http_exception $e) { check($e->getStatusCode() === 404, 'Disabled page returns 404'); }

// 4. Ordinary forum page: no catalog work, no assets, nav link only.
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, [], $repos, $prefs, 'phpbb_index');
$spy = new class($config) extends \mundophpbb\githubportfolio\service\github_api {
    public int $calls = 0;
    public function __construct($c) { $this->config = $c; }
    public function get_all_repositories(): array { $this->calls++; return []; }
    public function is_portal_block_enabled(): bool { return true; }
};
$plain = new \mundophpbb\githubportfolio\event\main_listener($template, $helper, $config, $user, $spy, new NoBridge(), (function () { $r = new \Symfony\Component\HttpFoundation\Request(); $r->attributes->set('_route', 'phpbb_index'); return $r; })());
$plain->add_template_data();
$template->set_filenames(['body' => 'overall_header.html']);
$html = $template->assign_display('body');
check($spy->calls === 0, 'Ordinary pages do not build the catalog');
check(!str_contains($html, 'githubportfolio.css') && !str_contains($html, 'githubportfolio_media.js'), 'Ordinary pages load no GitHub Portfolio CSS or JS');
check(str_contains($html, '/app.php/mundophpbb_githubportfolio_page'), 'Navigation link still rendered on ordinary pages');

// 5. Forum Portal page via its event.
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, ['mundophpbb_githubportfolio_portal_limit' => 3], $repos, $prefs, 'mundophpbb_forumportal_controller');
$phpbb_dispatcher->dispatch('mundophpbb.forumportal.controller_before_render');
$html = $helper->render('portal_body.html')->getContent();
check(substr_count($html, '<article class="githubportfolio-card') === 3, 'Portal block renders the configured card limit');
check(str_contains($html, 'githubportfolio-card--featured githubportfolio-card--portal-featured') && !str_contains($html, 'data-language='), 'Portal cards use portal classes and no filter attributes');
check(preg_match('#HEAD_ASSETS\[[^\]]*githubportfolio\.css#', $html) === 1 && preg_match('#FOOT_SCRIPTS\[[^\]]*githubportfolio_media\.js#', $html) === 1, 'Portal page loads CSS and the media script');
check(str_contains($html, '<strong>example</strong>'), 'Portal header shows the GitHub account');

// 6. Forum Portal page without the event (older portal): route fallback.
[$template, $api, $user, $config, $listener, $helper] = scenario($root, $ext, [], $repos, $prefs, 'mundophpbb_forumportal_controller');
$html = $helper->render('portal_body.html')->getContent();
check(substr_count($html, '<article class="githubportfolio-card') === 4, 'Route fallback builds the block once when the portal event is missing');

echo "Completed $n render checks, $fails failed.\n";
exit($fails ? 1 : 0);
