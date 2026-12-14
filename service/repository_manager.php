<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
namespace mundophpbb\githubportfolio\service;

use phpbb\config\config;

class repository_manager
{
    protected config $config;
    protected preferences $preferences;
    protected project_details $project_details;

    public function __construct(config $config, preferences $preferences, project_details $project_details)
    {
        $this->config = $config;
        $this->preferences = $preferences;
        $this->project_details = $project_details;
    }

    protected function names(string $key): array
    {
        $names = preg_split('/[\r\n,;]+/', $this->preferences->get($key));
        $result = [];
        foreach ($names as $name)
        {
            $name = trim($name);
            if ($name !== '')
            {
                $result[strtolower($name)] = $name;
            }
        }
        return $result;
    }

    protected function discussions(): array
    {
        $map = [];
        foreach (preg_split('/\r\n|\r|\n/', $this->preferences->get('repo_discussions')) as $line)
        {
            if (preg_match('/^\s*([^#=|:]+?)\s*(?:=|\||:)\s*(.+)$/', $line, $match))
            {
                $map[strtolower(trim($match[1]))] = trim($match[1]) . ' = ' . trim($match[2]);
            }
        }
        return $map;
    }

    public static function valid_discussion(string $target): bool
    {
        if ($target === '' || (ctype_digit($target) && (int) $target > 0))
        {
            return true;
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $target))
        {
            return false;
        }
        $url = parse_url($target);
        if ($url === false || isset($url['user']) || isset($url['pass']))
        {
            return false;
        }
        if (isset($url['scheme']))
        {
            return in_array(strtolower($url['scheme']), ['http', 'https'], true)
                && !empty($url['host']) && filter_var($target, FILTER_VALIDATE_URL) !== false;
        }
        return !isset($url['host']) && !str_starts_with($target, '//')
            && preg_match('#^(?:[a-zA-Z0-9_.-]+/)*viewtopic\.php\?[^\s]+$#D', ltrim($target, '/')) === 1;
    }

    public function rows(array $catalog): array
    {
        $selected = $this->names('selected_repos');
        $hidden = $this->names('hidden_repos');
        $featured = $this->names('featured_repos');
        $manual = $this->names('manual_order');
        $manual_positions = array_flip(array_keys($manual));
        $featured_positions = array_flip(array_keys($featured));
        $map = $this->discussions();
        $rows = [];
        foreach ($catalog as $repo)
        {
            $name = (string) $repo['name'];
            $key = strtolower($name);
            $fields = $this->project_details->fields($name);
            $target = isset($map[$key]) ? trim(explode(' = ', $map[$key], 2)[1]) : '';
            $rows[] = [
                'ID' => hash('sha256', $key),
                'NAME' => $name,
                'ORIGINAL_DESCRIPTION' => (string) ($repo['description'] ?? ''),
                'STARS' => max(0, (int) ($repo['stargazers_count'] ?? 0)),
                'UPDATED_AT' => (string) ($repo['updated_at'] ?? ''),
                'CUSTOM_TITLE' => $fields['title'],
                'CUSTOM_DESCRIPTION' => $fields['description'],
                'CATEGORY' => $fields['category'],
                'DOWNLOAD_ITEM_ID' => $fields['download_item_id'],
                'IMAGE_URL' => $fields['image_url'],
                'DEMO_URL' => $fields['demo_url'],
                'URL' => (string) $repo['html_url'],
                'LANGUAGE' => (string) ($repo['language'] ?? ''),
                'VISIBLE' => !isset($hidden[$key]) && (empty($selected) || isset($selected[$key])),
                'FEATURED' => isset($featured[$key]),
                'ORDER' => isset($featured[$key]) ? (($featured_positions[$key] ?? 0) + 1)
                    : (isset($manual_positions[$key]) ? $manual_positions[$key] + 1 : 0),
                'DISCUSSION' => htmlspecialchars_decode($target, ENT_QUOTES),
                'FILTERED' => (!empty($repo['fork']) && !empty($this->config['mundophpbb_githubportfolio_hide_forks']))
                    || (!empty($repo['archived']) && !empty($this->config['mundophpbb_githubportfolio_hide_archived'])),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => strcasecmp($a['NAME'], $b['NAME']));
        return $rows;
    }

    public function search_rows(array $rows, string $query): array
    {
        if ($query === '')
        {
            return $rows;
        }

        $needle = presentation::fold($query);

        return array_values(array_filter($rows, static function (array $row) use ($needle): bool
        {
            foreach (['NAME', 'CUSTOM_TITLE', 'CATEGORY', 'CUSTOM_DESCRIPTION', 'ORIGINAL_DESCRIPTION', 'LANGUAGE'] as $field)
            {
                if (str_contains(presentation::fold($row[$field]), $needle))
                {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Merge only the displayed page; keep settings for absent repositories intact. */
    public function changes(array $rows, array $visible, array $featured_flags, array $order, array $targets): array
    {
        $selected = $this->names('selected_repos');
        $selected_mode = !empty($selected);
        $hidden = $this->names('hidden_repos');
        $featured = $this->names('featured_repos');
        $manual = $this->names('manual_order');
        $map = $this->discussions();
        $ranks = [];
        foreach ($manual as $key => $name)
        {
            $ranks[$key] = count($ranks) + 1;
        }
        $featured_ranks = [];
        foreach ($featured as $key => $name)
        {
            $featured_ranks[$key] = count($featured_ranks) + 1;
        }
        foreach ($rows as $row)
        {
            $name = $row['NAME'];
            $key = strtolower($name);
            $id = $row['ID'];
            if (!array_key_exists($id, $targets) || !array_key_exists($id, $order))
            {
                throw new \InvalidArgumentException('incomplete');
            }
            $target = trim(htmlspecialchars_decode((string) $targets[$id], ENT_QUOTES));
            if (strlen($target) > 2048 || !self::valid_discussion($target))
            {
                throw new \InvalidArgumentException('discussion');
            }
            $rank = max(0, min(100000, (int) $order[$id]));
            if (!empty($visible[$id]))
            {
                unset($hidden[$key]);
                if ($selected_mode)
                {
                    $selected[$key] = $name;
                }
            }
            elseif (!empty($row['VISIBLE']))
            {
                $hidden[$key] = $name;
                unset($selected[$key]);
            }
            $order_changed = $rank !== $row['ORDER'];
            if (!empty($featured_flags[$id]))
            {
                if (!isset($featured[$key]) || $order_changed)
                {
                    $featured[$key] = $name;
                    $featured_ranks[$key] = $rank ?: PHP_INT_MAX;
                }
            }
            else
            {
                unset($featured[$key], $featured_ranks[$key]);
            }
            if ($order_changed)
            {
                if ($rank > 0)
                {
                    $manual[$key] = $name;
                    $ranks[$key] = $rank;
                }
                else
                {
                    unset($manual[$key], $ranks[$key]);
                }
            }
            if ($target === '')
            {
                unset($map[$key]);
            }
            else
            {
                $map[$key] = $name . ' = ' . $target;
            }
        }
        // Keep an explicit empty whitelist closed when its final project is deselected.
        if ($selected_mode && empty($selected))
        {
            $selected['/none/'] = '/none/';
        }
        uksort($manual, static fn(string $a, string $b): int => ($ranks[$a] <=> $ranks[$b]) ?: strcasecmp($a, $b));
        uksort($featured, static fn(string $a, string $b): int => ($featured_ranks[$a] <=> $featured_ranks[$b]) ?: strcasecmp($a, $b));
        return [
            'selected_repos' => implode("\n", $selected),
            'hidden_repos' => implode("\n", $hidden),
            'featured_repos' => implode("\n", $featured),
            'manual_order' => implode("\n", $manual),
            'repo_discussions' => implode("\n", $map),
        ];
    }
}
