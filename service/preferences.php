<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
namespace mundophpbb\githubportfolio\service;

use phpbb\config\config;
use phpbb\config\db_text;

class preferences
{
    public const KEYS = ['manual_order', 'selected_repos', 'hidden_repos', 'featured_repos', 'repo_discussions', 'token', 'project_details'];
    protected config $config;
    protected db_text $config_text;
    protected ?array $values = null;

    public function __construct(config $config, db_text $config_text)
    {
        $this->config = $config;
        $this->config_text = $config_text;
    }

    public function get(string $key): string
    {
        if ($this->values === null)
        {
            $names = array_map(static fn(string $name): string => 'mundophpbb_githubportfolio_' . $name, self::KEYS);
            $this->values = $this->config_text->get_array($names);
        }
        $name = 'mundophpbb_githubportfolio_' . $key;
        return (string) ($this->values[$name] ?? $this->config[$name] ?? '');
    }

    /** TEXT storage avoids silently truncating long repository lists and mappings. */
    public function set(string $key, string $value): void
    {
        if (!in_array($key, self::KEYS, true) || strlen($value) > 60000)
        {
            throw new \InvalidArgumentException('length');
        }
        $name = 'mundophpbb_githubportfolio_' . $key;
        $this->config_text->set($name, $value);
        $this->values = null;
    }
}
