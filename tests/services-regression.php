<?php
/**
 * Check every argument in config/services.yml against the constructor it feeds,
 * using phpBB's own service definitions for core services.
 *
 * PHPBB_ROOT=/path/to/phpBB php tests/services-regression.php
 */
if (PHP_SAPI !== 'cli')
{
    exit;
}
$root = rtrim(getenv('PHPBB_ROOT') ?: dirname(__DIR__, 4), '/') . '/';
$ext = dirname(__DIR__) . '/';
define('IN_PHPBB', true);
require $root . 'vendor/autoload.php';
spl_autoload_register(static function ($c) use ($root, $ext) {
    $f = str_starts_with($c, 'phpbb\\') ? $root . str_replace('\\', '/', $c) . '.php'
        : (str_starts_with($c, 'mundophpbb\\githubportfolio\\') ? $ext . str_replace('\\', '/', substr($c, 27)) . '.php' : '');
    if ($f && is_file($f)) { require_once $f; }
});
use Symfony\Component\Yaml\Yaml;
$classes = []; $params = ['core.table_prefix' => 'phpbb_'];
foreach (glob($root . 'config/default/container/*.yml') as $f) {
    $y = Yaml::parseFile($f) ?? [];
    foreach ($y['parameters'] ?? [] as $k => $v) { $params[$k] = $v; }
    foreach ($y['services'] ?? [] as $id => $def) {
        if (is_array($def) && isset($def['class'])) { $classes[$id] = $def['class']; }
        elseif (is_string($def) && str_starts_with($def, '@')) { $classes[$id] = '@' . substr($def, 1); }
        elseif (is_array($def) && isset($def['alias'])) { $classes[$id] = '@' . $def['alias']; }
    }
}
$resolve = function ($id) use (&$classes, &$resolve) { $c = $classes[$id] ?? null; return is_string($c) && $c[0] === '@' ? $resolve(substr($c, 1)) : $c; };
$y = Yaml::parseFile($ext . 'config/services.yml');
foreach ($y['services'] as $id => $def) { $classes[$id] = $def['class']; }
$errors = 0;
foreach ($y['services'] as $id => $def) {
    $class = $def['class']; $args = $def['arguments'] ?? [];
    $ctor = (new ReflectionClass($class))->getConstructor();
    $ps = $ctor ? $ctor->getParameters() : [];
    $required = count(array_filter($ps, fn($p) => !$p->isOptional()));
    if (count($args) < $required || count($args) > count($ps)) { echo "ERR $id: " . count($args) . " args, constructor takes $required.." . count($ps) . "\n"; $errors++; continue; }
    foreach ($args as $i => $arg) {
        $type = $ps[$i]->getType();
        if (!$type instanceof ReflectionNamedType) { continue; }
        $tn = $type->getName();
        if (is_string($arg) && str_starts_with($arg, '@')) {
            $sid = ltrim(substr($arg, 1), '?');
            $sc = $resolve($sid);
            if ($sc === null) { echo "ERR $id arg $i: unknown service @$sid\n"; $errors++; continue; }
            $sc = preg_replace_callback('/^%(.+)%$/', fn($m) => $params[$m[1]] ?? $m[0], $sc);
            if (!class_exists($sc) && !interface_exists($sc)) { echo "WARN $id arg $i: cannot load $sc for @$sid\n"; continue; }
            if ($type->isBuiltin() || !is_a($sc, $tn, true)) { echo "ERR $id arg $i (\${$ps[$i]->getName()}): @$sid is $sc, expected $tn\n"; $errors++; }
        } elseif ($type->isBuiltin()) {
            $v = preg_replace_callback('/%(.+?)%/', fn($m) => $params[$m[1]] ?? '', (string) $arg);
            if ($tn === 'string' && !is_string($v)) { echo "ERR $id arg $i: expected string\n"; $errors++; }
        }
    }
    echo "ok  $id\n";
}
echo 'Completed ' . count($y['services']) . " service definitions, $errors errors.\n";
exit($errors ? 1 : 0);
