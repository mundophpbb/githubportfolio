<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\service;

use phpbb\config\config;

/**
 * Publication rules for a synchronized catalog: selection, hidden, fork and
 * archive filters, featured flags, ordering, discussion links, presentation
 * overlay, portal selection and the ACP publication preview. No I/O.
 */
class catalog_builder
{
    public function __construct(
        protected config $config,
        protected preferences $preferences,
        protected project_details $project_details
    )
    {
    }

    public function get_page_size(): int
    {
        return max(1, min(50, (int) ($this->config['mundophpbb_githubportfolio_limit'] ?? 6)));
    }

    /** Visible public catalog in saved order; $excluded receives the first blocking rule per project. */
    public function build(array $catalog, ?array &$excluded = null): array
    {
        $selected_repos = $this->get_selected_repositories();
        $selected = array_fill_keys(array_map('strtolower', $selected_repos), true);
        $hidden = array_fill_keys(array_map('strtolower', $this->get_hidden_repositories()), true);
        $hide_forks = !empty($this->config['mundophpbb_githubportfolio_hide_forks']);
        $hide_archived = !empty($this->config['mundophpbb_githubportfolio_hide_archived']);
        $repos = [];

        foreach ($catalog as $repo)
        {
            $key = strtolower((string) $repo['name']);
            $reason = match (true)
            {
                isset($hidden[$key]) => 'hidden',
                $selected && !isset($selected[$key]) => 'unselected',
                $hide_forks && !empty($repo['fork']) => 'fork',
                $hide_archived && !empty($repo['archived']) => 'archived',
                default => '',
            };

            if ($reason === '')
            {
                $repos[] = $repo;
            }
            elseif ($excluded !== null)
            {
                $excluded[$key] = $reason;
            }
        }

        $featured_repos = $this->get_featured_repositories_list();
        $repos = $this->apply_selected_repositories($repos, $selected_repos);
        $repos = $this->mark_featured_repositories($repos, $featured_repos);
        // Overlay presentation first: the "name" order uses the displayed title, like the visitor sort.
        $repos = $this->project_details->apply($this->apply_discussion_mappings($repos));
        $repos = $this->sort_repositories($repos, $this->get_sort_by(), !empty($selected_repos), !empty($featured_repos), $this->get_manual_order_repositories());

        return array_values($repos);
    }

    public function is_portal_block_enabled(): bool
    {
        return !empty($this->config['mundophpbb_githubportfolio_show_portal_block'] ?? 1);
    }

    public function get_portal_repositories(array $public_repos): array
    {
        if (!$this->is_portal_block_enabled())
        {
            return [];
        }

        $limit = max(1, min(12, (int) ($this->config['mundophpbb_githubportfolio_portal_limit'] ?? 4)));
        $featured = array_slice(self::featured($public_repos), 0, min($this->get_portal_featured_limit(), $limit));
        $regular = array_slice(self::regular($public_repos), 0, $limit - count($featured));

        return array_merge($featured, $regular);
    }

    public function get_portal_featured_limit(): int
    {
        return max(0, min(12, (int) ($this->config['mundophpbb_githubportfolio_portal_featured_limit'] ?? 2)));
    }

    /** Preview the saved public order and the unfiltered portal block. */
    public function get_publication_preview(array $catalog, bool $publishing, bool $forumportal_enabled): array
    {
        $excluded = [];
        $public_repos = $publishing ? $this->build($catalog, $excluded) : [];
        $portal_repos = $forumportal_enabled ? $this->get_portal_repositories($public_repos) : [];
        $portal_names = array_fill_keys(array_map('strtolower', array_column($portal_repos, 'name')), true);
        $featured_keys = array_fill_keys(array_map('strtolower', array_column(self::featured($public_repos), 'name')), true);
        $block_enabled = $this->is_portal_block_enabled();
        $pages = [];
        $page_size = $this->get_page_size();
        foreach ($public_repos as $index => $repo)
        {
            $pages[strtolower($repo['name'])] = intdiv($index, $page_size) + 1;
        }

        $projects = [];
        foreach ($catalog as $repo)
        {
            $key = strtolower($repo['name']);
            $page = $pages[$key] ?? 0;
            $projects[$key] = [
                'page' => $page,
                'public_reason' => $page ? '' : ($excluded[$key] ?? 'disabled'),
                'portal_status' => match (true)
                {
                    !$page => 'outside_catalog',
                    !$block_enabled => 'portal_disabled',
                    !$forumportal_enabled => 'portal_unavailable',
                    isset($portal_names[$key]) => 'portal_visible',
                    isset($featured_keys[$key]) => 'featured_limit',
                    default => 'portal_limit',
                },
            ];
        }

        return ['public' => $public_repos, 'portal_total' => count($portal_repos), 'projects' => $projects];
    }

    /** @param array $repos Public catalog rows */
    public static function featured(array $repos): array
    {
        return array_values(array_filter($repos, static fn(array $repo): bool => !empty($repo['featured'])));
    }

    public static function regular(array $repos): array
    {
        return array_values(array_filter($repos, static fn(array $repo): bool => empty($repo['featured'])));
    }

    protected function get_sort_by(): string
    {
        $sort_by = isset($this->config['mundophpbb_githubportfolio_sort_by'])
            ? (string) $this->config['mundophpbb_githubportfolio_sort_by']
            : 'updated';

        if (!in_array($sort_by, ['updated', 'stars', 'name'], true))
        {
            $sort_by = 'updated';
        }

        return $sort_by;
    }

    protected function get_manual_order_repositories(): array
    {
        $raw = $this->preferences->get('manual_order');

        if ($raw === '')
        {
            return [];
        }

        return $this->parse_name_list($raw);
    }

    protected function get_selected_repositories(): array
    {
        $raw = $this->preferences->get('selected_repos');

        if ($raw === '')
        {
            return [];
        }

        return $this->parse_name_list($raw);
    }

    protected function get_featured_repositories_list(): array
    {
        $raw = $this->preferences->get('featured_repos');

        if ($raw === '')
        {
            return [];
        }

        return $this->parse_name_list($raw);
    }

    protected function get_hidden_repositories(): array
    {
        $raw = $this->preferences->get('hidden_repos');

        if ($raw === '')
        {
            return [];
        }

        return $this->parse_name_list($raw);
    }

    protected function parse_name_list(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw);
        $repos = [];

        foreach ($parts as $part)
        {
            $name = trim((string) $part);
            if ($name === '')
            {
                continue;
            }

            $repos[strtolower($name)] = $name;
        }

        return array_values($repos);
    }

    protected function apply_selected_repositories(array $repos, array $selected_repos): array
    {
        if (empty($selected_repos))
        {
            return $repos;
        }

        $indexed = [];
        foreach ($repos as $repo)
        {
            if (empty($repo['name']))
            {
                continue;
            }

            $indexed[strtolower((string) $repo['name'])] = $repo;
        }

        $selected = [];
        foreach ($selected_repos as $repo_name)
        {
            $key = strtolower((string) $repo_name);
            if (isset($indexed[$key]))
            {
                $selected[] = $indexed[$key];
            }
        }

        return $selected;
    }

    protected function mark_featured_repositories(array $repos, array $featured_repos): array
    {
        if (empty($featured_repos))
        {
            return $repos;
        }

        $featured_keys = array_flip(array_map('strtolower', $featured_repos));

        foreach ($repos as $index => $repo)
        {
            $name = strtolower((string) ($repo['name'] ?? ''));
            $repos[$index]['featured'] = isset($featured_keys[$name]);
        }

        return $repos;
    }

    protected function sort_repositories(array $repos, string $sort_by, bool $selected_order_locked = false, bool $featured_order_locked = false, array $manual_order = []): array
    {
        if ($selected_order_locked && empty($manual_order))
        {
            $manual_order = $this->get_selected_repositories();
        }

        $featured_positions = [];
        if ($featured_order_locked)
        {
            $featured_positions = array_flip(array_map('strtolower', $this->get_featured_repositories_list()));
        }

        $manual_positions = [];
        if (!empty($manual_order))
        {
            $manual_positions = array_flip(array_map('strtolower', $manual_order));
        }

        usort($repos, static function ($a, $b) use ($sort_by, $featured_positions, $manual_positions)
        {
            $a_featured = !empty($a['featured']);
            $b_featured = !empty($b['featured']);

            if ($a_featured !== $b_featured)
            {
                return $a_featured ? -1 : 1;
            }

            if ($a_featured && $b_featured && !empty($featured_positions))
            {
                $a_pos = $featured_positions[strtolower((string) ($a['name'] ?? ''))] ?? PHP_INT_MAX;
                $b_pos = $featured_positions[strtolower((string) ($b['name'] ?? ''))] ?? PHP_INT_MAX;
                if ($a_pos !== $b_pos)
                {
                    return $a_pos <=> $b_pos;
                }
            }

            if (!$a_featured && !$b_featured && !empty($manual_positions))
            {
                $a_key = strtolower((string) ($a['name'] ?? ''));
                $b_key = strtolower((string) ($b['name'] ?? ''));
                $a_manual = array_key_exists($a_key, $manual_positions);
                $b_manual = array_key_exists($b_key, $manual_positions);

                if ($a_manual !== $b_manual)
                {
                    return $a_manual ? -1 : 1;
                }

                if ($a_manual && $b_manual)
                {
                    $a_pos = $manual_positions[$a_key] ?? PHP_INT_MAX;
                    $b_pos = $manual_positions[$b_key] ?? PHP_INT_MAX;
                    if ($a_pos !== $b_pos)
                    {
                        return $a_pos <=> $b_pos;
                    }
                }
            }

            switch ($sort_by)
            {
                case 'name':
                    return strnatcasecmp(presentation::fold((string) ($a['display_title'] ?? $a['name'] ?? '')), presentation::fold((string) ($b['display_title'] ?? $b['name'] ?? '')))
                        ?: strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));

                case 'stars':
                    $star_comparison = ((int) ($b['stargazers_count'] ?? 0)) <=> ((int) ($a['stargazers_count'] ?? 0));
                    if ($star_comparison !== 0)
                    {
                        return $star_comparison;
                    }
                    return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));

                case 'updated':
                default:
                    return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
            }
        });

        return $repos;
    }

    protected function apply_discussion_mappings(array $repos): array
    {
        $discussion_map = $this->get_discussion_map();
        if (empty($discussion_map))
        {
            return $repos;
        }

        foreach ($repos as $index => $repo)
        {
            $repo_name = strtolower((string) ($repo['name'] ?? ''));
            if ($repo_name === '' || !isset($discussion_map[$repo_name]))
            {
                continue;
            }

            $repos[$index]['discussion_url'] = $discussion_map[$repo_name];
        }

        return $repos;
    }

    protected function get_discussion_map(): array
    {
        $raw = $this->preferences->get('repo_discussions');

        if ($raw === '')
        {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $map = [];

        foreach ($lines as $line)
        {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#'))
            {
                continue;
            }

            if (!preg_match('/^([^=|:]+?)\s*(?:=|\||:)\s*(.+)$/', $line, $matches))
            {
                continue;
            }

            $repo_name = strtolower(trim((string) $matches[1]));
            $target = $this->normalize_discussion_target((string) $matches[2]);
            if ($repo_name === '' || $target === '')
            {
                continue;
            }

            $map[$repo_name] = $target;
        }

        return $map;
    }

    protected function normalize_discussion_target(string $target): string
    {
        $target = trim($target);
        $target = htmlspecialchars_decode($target, ENT_QUOTES);
        if ($target === '' || !repository_manager::valid_discussion($target))
        {
            return '';
        }

        if (preg_match('#^https?://#i', $target))
        {
            return $target;
        }

        if (ctype_digit($target))
        {
            $target = 'viewtopic.php?t=' . (int) $target;
        }

        // Same base as the ACP link diagnostics; append_sid() keeps cookieless sessions working.
        $url = rtrim($this->get_board_url(), '/') . '/' . ltrim($target, '/');

        return function_exists('append_sid') ? append_sid($url, false, false) : $url;
    }

    /** generate_board_url() honours force_server_vars and the current request host. */
    protected function get_board_url(): string
    {
        return generate_board_url();
    }
}
