<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
namespace mundophpbb\githubportfolio\service;

use phpbb\auth\auth;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\extension\manager;
use phpbb\user;

/** Optional, read-only adapter for the Download Center 1.3.x data/access contract. */
class downloadcenter_bridge
{
    protected config $config;
    protected manager $extensions;
    protected auth $auth;
    protected user $user;
    protected driver_interface $db;
    protected helper $helper;
    protected string $prefix;
    protected bool $schema_ok = true;
    protected array $items = [];

    public function __construct(config $config, manager $extensions, auth $auth, user $user, driver_interface $db, helper $helper, string $prefix)
    {
        $this->config = $config;
        $this->extensions = $extensions;
        $this->auth = $auth;
        $this->user = $user;
        $this->db = $db;
        $this->helper = $helper;
        $this->prefix = $prefix;
    }

    public function available(): bool
    {
        return $this->schema_ok && $this->extensions->is_enabled('mundophpbb/downloadcenter')
            && !empty($this->config['mundophpbb_downloadcenter_enabled']) && $this->can_view();
    }

    /** Match the view gate used by Download Center 1.3.x; download rights remain there. */
    protected function can_view(): bool
    {
        $admin = (int) ($this->user->data['user_type'] ?? 0) === USER_FOUNDER
            || $this->auth->acl_get('a_board') || $this->auth->acl_get('a_downloadcenter_manage');
        if (($this->config['mundophpbb_downloadcenter_permission_mode'] ?? '') === 'acl')
        {
            return $admin || $this->auth->acl_get('u_downloadcenter_view');
        }
        return match ((string) ($this->config['mundophpbb_downloadcenter_view_access'] ?? 'all'))
        {
            'admin' => $admin,
            'registered' => (int) ($this->user->data['user_id'] ?? ANONYMOUS) !== ANONYMOUS,
            default => true,
        };
    }

    /** Missing/older optional schemas must not break the portfolio or change DB error mode. */
    protected function query(string $sql, int $limit = 0): array
    {
        $previous = $this->db->return_on_error ?? false;
        $this->db->sql_return_on_error(true);
        try
        {
            $result = $limit > 0 ? $this->db->sql_query_limit($sql, $limit) : $this->db->sql_query($sql);
            if ($result === false)
            {
                $this->schema_ok = false;
                return [];
            }
            $rows = [];
            while ($row = $this->db->sql_fetchrow($result))
            {
                $rows[] = $row;
            }
            $this->db->sql_freeresult($result);
            return $rows;
        }
        catch (\Exception $exception)
        {
            $this->schema_ok = false;
            return [];
        }
        finally
        {
            $this->db->sql_return_on_error($previous);
        }
    }

    public function choices(): array
    {
        if (!$this->available())
        {
            return [];
        }
        return $this->query('SELECT i.item_id, i.item_name
            FROM ' . $this->prefix . 'downloadcenter_items i
            INNER JOIN ' . $this->prefix . 'downloadcenter_categories c ON c.category_id = i.category_id
            WHERE i.item_enabled = 1 AND i.item_approved = 1 AND c.category_enabled = 1
            ORDER BY i.item_name ASC, i.item_id ASC', 500);
    }

    /** Resolve eligible items in a batch; cache only within this visitor request. */
    public function resolve(array $ids): array
    {
        if (!$this->available())
        {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0 && $id <= 2147483647)));
        $missing = array_values(array_filter($ids, fn(int $id): bool => !array_key_exists($id, $this->items)));
        if ($missing)
        {
            $rows = $this->query('SELECT i.item_id, i.item_name, v.version_id, v.version_number
                FROM ' . $this->prefix . 'downloadcenter_items i
                INNER JOIN ' . $this->prefix . 'downloadcenter_categories c ON c.category_id = i.category_id
                LEFT JOIN ' . $this->prefix . 'downloadcenter_versions v ON v.version_id = i.item_current_version_id
                    AND v.item_id = i.item_id AND v.version_enabled = 1
                WHERE ' . $this->db->sql_in_set('i.item_id', $missing) . '
                    AND i.item_enabled = 1 AND i.item_approved = 1 AND c.category_enabled = 1');
            foreach ($missing as $id)
            {
                $this->items[$id] = null;
            }
            $fallback = [];
            foreach ($rows as $row)
            {
                $id = (int) $row['item_id'];
                $this->items[$id] = $row;
                if (empty($row['version_id']))
                {
                    $fallback[] = $id;
                }
            }
            if ($fallback && $this->schema_ok)
            {
                // The current pointer wins; otherwise use newest enabled creation time/id.
                $versions = $this->query('SELECT v.item_id, v.version_id, v.version_number
                    FROM ' . $this->prefix . 'downloadcenter_versions v
                    WHERE ' . $this->db->sql_in_set('v.item_id', $fallback) . ' AND v.version_enabled = 1
                        AND NOT EXISTS (SELECT 1 FROM ' . $this->prefix . 'downloadcenter_versions newer
                            WHERE newer.item_id = v.item_id AND newer.version_enabled = 1
                                AND (newer.version_created > v.version_created
                                    OR (newer.version_created = v.version_created AND newer.version_id > v.version_id)))');
                foreach ($versions as $version)
                {
                    $id = (int) $version['item_id'];
                    $this->items[$id]['version_id'] = (int) $version['version_id'];
                    $this->items[$id]['version_number'] = $version['version_number'];
                }
            }
        }
        if (!$this->schema_ok)
        {
            return [];
        }
        return array_filter(array_intersect_key($this->items, array_flip($ids)), static fn($row): bool => is_array($row));
    }

    /** Describe saved links on the current ACP page without trying to download a file. */
    public function diagnose(array $ids, array $resolved): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0 && $id <= 2147483647)));
        if (!$ids)
        {
            return [];
        }
        if (!$this->available())
        {
            return array_fill_keys($ids, 'integration');
        }

        $checks = [];
        $unresolved = [];
        foreach ($ids as $id)
        {
            if (isset($resolved[$id]))
            {
                $checks[$id] = empty($resolved[$id]['version_id']) ? 'no_version' : 'ok';
            }
            else
            {
                $checks[$id] = 'missing';
                $unresolved[] = $id;
            }
        }
        if (!$unresolved)
        {
            return $checks;
        }

        $rows = $this->query('SELECT i.item_id, i.item_enabled, i.item_approved, c.category_enabled
            FROM ' . $this->prefix . 'downloadcenter_items i
            LEFT JOIN ' . $this->prefix . 'downloadcenter_categories c ON c.category_id = i.category_id
            WHERE ' . $this->db->sql_in_set('i.item_id', $unresolved));
        if (!$this->schema_ok)
        {
            return array_fill_keys($ids, 'integration');
        }

        foreach ($rows as $row)
        {
            $checks[(int) $row['item_id']] = match (true)
            {
                empty($row['item_enabled']) => 'disabled',
                empty($row['item_approved']) => 'unapproved',
                empty($row['category_enabled']) => 'category',
                default => 'missing',
            };
        }
        return $checks;
    }

    public function validate_changes(array $rows, array $downloads): void
    {
        $new_ids = [];
        foreach ($rows as $row)
        {
            $id = project_details::download_id((string) ($downloads[$row['ID']] ?? ''));
            if ($id > 0 && $id !== (int) ($row['DOWNLOAD_ITEM_ID'] ?? 0))
            {
                $new_ids[] = $id;
            }
        }
        if ($new_ids && count($this->resolve($new_ids)) !== count(array_unique($new_ids)))
        {
            throw new \InvalidArgumentException('download');
        }
    }

    public function enrich(array $repos): array
    {
        $ids = array_column($repos, 'download_item_id');
        $items = $ids ? $this->resolve($ids) : [];
        foreach ($repos as &$repo)
        {
            $repo['download_url'] = '';
            $repo['download_version'] = '';
            $item = $items[(int) ($repo['download_item_id'] ?? 0)] ?? null;
            if (!$item || empty($item['version_id']))
            {
                continue;
            }
            try
            {
                // Item page only: the Download Center owns actual delivery and counting.
                $repo['download_url'] = $this->helper->route('mundophpbb_downloadcenter_item', ['item_id' => (int) $item['item_id']]);
                $repo['download_version'] = htmlspecialchars_decode((string) $item['version_number'], ENT_QUOTES);
            }
            catch (\Exception $exception)
            {
                $repo['download_url'] = '';
            }
        }
        unset($repo);
        return $repos;
    }
}
