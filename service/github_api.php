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
use phpbb\cache\driver\driver_interface;
use phpbb\lock\db as sync_lock;

/**
 * Facade used by the controller, listener, cron task and ACP: synchronization
 * state and scheduling, the persistent catalog and editor snapshots. HTTP lives
 * in github_client, publication rules in catalog_builder.
 */
class github_api
{
    private const EMPTY_STATE = [
        'repositories' => null,
        'status' => 'never',
        'attempted_at' => 0,
        'synced_at' => 0,
        'retry_at' => 0,
        'validators' => [],
    ];

    protected github_client $client;
    protected catalog_builder $builder;

    public function __construct(
        protected config $config,
        protected driver_interface $cache,
        protected preferences $preferences,
        protected project_details $project_details,
        protected catalog_store $catalog_store,
        protected sync_lock $lock,
        ?github_client $client = null,
        ?catalog_builder $builder = null
    )
    {
        $this->client = $client ?? new github_client();
        $this->builder = $builder ?? new catalog_builder($config, $preferences, $project_details);
    }

    public function get_repositories(?int $limit_override = null): array
    {
        $repos = $this->get_all_repositories();

        if ($limit_override !== null)
        {
            $limit_override = max(1, min(50, $limit_override));
            return array_slice($repos, 0, $limit_override);
        }

        return array_slice($repos, 0, $this->get_page_size());
    }

    public function get_page_size(): int
    {
        return $this->builder->get_page_size();
    }

    public function get_all_repositories(): array
    {
        return $this->can_schedule() ? $this->builder->build($this->get_catalog()) : [];
    }

    public function is_portal_block_enabled(): bool
    {
        return $this->builder->is_portal_block_enabled();
    }

    public function get_portal_repositories(array $public_repos): array
    {
        return $this->builder->get_portal_repositories($public_repos);
    }

    public function get_portal_featured_limit(): int
    {
        return $this->builder->get_portal_featured_limit();
    }

    /** Preview the saved public order and the unfiltered portal block. */
    public function get_publication_preview(array $catalog, bool $forumportal_enabled): array
    {
        return $this->builder->get_publication_preview($catalog, $this->can_schedule(), $forumportal_enabled);
    }

    public function get_featured_repositories(?array $repos = null): array
    {
        return catalog_builder::featured($repos ?? $this->get_all_repositories());
    }

    public function get_regular_repositories(?array $repos = null): array
    {
        return catalog_builder::regular($repos ?? $this->get_all_repositories());
    }

    private function account(): string
    {
        $username = trim((string) ($this->config['mundophpbb_githubportfolio_username'] ?? ''));
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,37}[a-z0-9])?$/iD', $username) ? strtolower($username) : '';
    }

    public function can_schedule(): bool
    {
        return !empty($this->config['mundophpbb_githubportfolio_enabled']) && $this->account() !== '';
    }

    public function get_sync_state(): array
    {
        $account = $this->account();
        if ($account === '')
        {
            return self::EMPTY_STATE;
        }

        $key = '_gp_snapshot_' . hash('sha256', $account);
        $state = $this->cache->get($key);
        if (!is_array($state))
        {
            $state = $this->catalog_store->load($account) ?? self::EMPTY_STATE;
            $this->cache->put($key, $state, 60);
        }

        return $state;
    }

    /** Read only. Keep RC1 caches usable until the first persistent snapshot. */
    public function get_catalog(): array
    {
        $state = $this->get_sync_state();
        if ($state['repositories'] !== null)
        {
            return $state['repositories'];
        }

        $account = $this->account();
        if ($account === '')
        {
            return [];
        }

        $key = '_gp_catalog_v2_' . hash('sha256', $account);
        $legacy = $this->cache->get($key);
        if (!is_array($legacy))
        {
            $legacy = $this->cache->get($key . '_last_good');
        }

        return is_array($legacy) ? $legacy : [];
    }

    private function is_due(array $state): bool
    {
        $interval = ($state['status'] === 'ok') ?
            max(60, min(86400, (int) ($this->config['mundophpbb_githubportfolio_cache_ttl'] ?? 1800))) : 120;

        return time() >= max($state['attempted_at'] + $interval, $state['retry_at']);
    }

    /**
     * True when scheduled synchronization appears to have stopped: the last attempt is
     * older than three intervals (at least one hour) and GitHub asked for no wait.
     * Never true before the first attempt, so a new install or account shows "never".
     */
    public function is_sync_overdue(?int $now = null): bool
    {
        if (!$this->can_schedule())
        {
            return false;
        }
        $state = $this->get_sync_state();
        $now ??= time();
        if ($state['attempted_at'] <= 0 || $state['retry_at'] > $now)
        {
            return false;
        }

        return $now - $state['attempted_at'] > $this->overdue_after();
    }

    /** Seconds without an attempt before is_sync_overdue() reports a stopped schedule. */
    public function overdue_after(): int
    {
        $interval = max(60, min(86400, (int) ($this->config['mundophpbb_githubportfolio_cache_ttl'] ?? 1800)));

        return max(3600, 3 * $interval);
    }

    public function should_sync(): bool
    {
        return $this->can_schedule() && $this->is_due($this->get_sync_state());
    }

    public function refresh(): bool
    {
        return $this->sync(true);
    }

    public function sync(bool $manual = false): bool
    {
        $account = $this->account();
        if ($account === '' || (!$manual && !$this->can_schedule()) || !$this->lock->acquire())
        {
            return false;
        }

        try
        {
            // Recheck the schedule after acquiring the lock shared by cron and ACP.
            $previous = $this->catalog_store->load($account);
            $state = $previous ?? self::EMPTY_STATE;
            if ($state['retry_at'] > time() || (!$manual && !$this->is_due($state)))
            {
                return false;
            }

            $repos = $this->client->fetch_repositories($account, $this->preferences->get('token'), [
                'validators' => $state['validators'] ?? [],
                'repositories' => $state['repositories'] ?? [],
            ]);
            $state['attempted_at'] = time();
            $state['retry_at'] = $this->client->retry_at();
            $state['status'] = $repos === null ? ($this->client->last_error() ?: 'network') : 'ok';
            if ($repos !== null)
            {
                $repos = $this->client->add_composer_versions($repos, $state['repositories'] ?? []);
                $state['repositories'] = $repos;
                $state['validators'] = $this->client->validators();
                $state['synced_at'] = $state['attempted_at'];
            }
            $this->catalog_store->save($account, $state, $previous !== null);
            $this->cache->put('_gp_snapshot_' . hash('sha256', $account), $state, 60);

            return $repos !== null;
        }
        finally
        {
            $this->lock->release();
        }
    }

    public function create_editor_snapshot(array $repos): string
    {
        $id = bin2hex(random_bytes(16));
        $this->cache->put('_gp_editor_' . $id, [
            'repos' => $repos,
            'revision' => $this->editor_revision(),
        ], 3600);
        return $id;
    }

    public function get_editor_snapshot(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id))
        {
            return null;
        }
        $snapshot = $this->cache->get('_gp_editor_' . $id);
        return is_array($snapshot) && hash_equals($this->editor_revision(), (string) ($snapshot['revision'] ?? ''))
            ? $snapshot['repos'] : null;
    }

    protected function editor_revision(): string
    {
        $values = [];
        foreach (['username', 'selected_repos', 'hidden_repos', 'featured_repos', 'manual_order', 'repo_discussions', 'project_details'] as $name)
        {
            $values[] = $name === 'username' ? (string) ($this->config['mundophpbb_githubportfolio_username'] ?? '') : $this->preferences->get($name);
        }
        return hash('sha256', json_encode($values));
    }
}
