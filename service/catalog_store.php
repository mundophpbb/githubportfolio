<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\service;

use phpbb\db\driver\driver_interface;

class catalog_store
{
    public function __construct(protected driver_interface $db, protected string $table)
    {
    }

    public function load(string $account): ?array
    {
        $sql = 'SELECT catalog_data, page_validators, sync_status, attempted_at, synced_at, retry_at
            FROM ' . $this->table . "
            WHERE github_account = '" . $this->db->sql_escape($account) . "'";
        $result = $this->db->sql_query($sql);
        $row = $this->db->sql_fetchrow($result);
        $this->db->sql_freeresult($result);

        if (!$row)
        {
            return null;
        }

        $catalog = json_decode($row['catalog_data'], true);
        $validators = json_decode((string) ($row['page_validators'] ?? ''), true);

        return [
            'repositories' => is_array($catalog) && array_is_list($catalog) ? $catalog : null,
            'status' => $row['sync_status'],
            'attempted_at' => (int) $row['attempted_at'],
            'synced_at' => (int) $row['synced_at'],
            'retry_at' => (int) $row['retry_at'],
            'validators' => is_array($validators) ? $validators : [],
        ];
    }

    public function save(string $account, array $state, bool $exists): void
    {
        $data = [
            'sync_status' => $state['status'],
            'attempted_at' => $state['attempted_at'],
            'synced_at' => $state['synced_at'],
            'retry_at' => $state['retry_at'],
        ];
        if ($state['status'] === 'ok' || !$exists)
        {
            $data['catalog_data'] = $state['repositories'] === null ? '' :
                json_encode($state['repositories'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            // ETags and page membership for conditional requests; they always describe catalog_data.
            $data['page_validators'] = empty($state['validators']) ? '' :
                json_encode($state['validators'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }

        if ($exists)
        {
            $this->db->sql_query('UPDATE ' . $this->table . '
                SET ' . $this->db->sql_build_array('UPDATE', $data) . "
                WHERE github_account = '" . $this->db->sql_escape($account) . "'");
            return;
        }

        $data['github_account'] = $account;
        $this->db->sql_query('INSERT INTO ' . $this->table . ' ' . $this->db->sql_build_array('INSERT', $data));
    }
}
