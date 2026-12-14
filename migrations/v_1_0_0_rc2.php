<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\migrations;

class v_1_0_0_rc2 extends \phpbb\db\migration\migration
{
    public static function depends_on()
    {
        return ['\mundophpbb\githubportfolio\migrations\v_0_3_0'];
    }

    public function update_schema()
    {
        return [
            'add_tables' => [
                $this->table_prefix . 'githubportfolio_catalog' => [
                    'COLUMNS' => [
                        'github_account' => ['VCHAR:39', ''],
                        'catalog_data' => ['MTEXT_UNI', ''],
                        'sync_status' => ['VCHAR:16', 'never'],
                        'attempted_at' => ['TIMESTAMP', 0],
                        'synced_at' => ['TIMESTAMP', 0],
                        'retry_at' => ['TIMESTAMP', 0],
                    ],
                    'PRIMARY_KEY' => 'github_account',
                ],
            ],
        ];
    }

    public function update_data()
    {
        return [
            ['config.add', ['mundophpbb_githubportfolio_sync_lock', '0', true]],
        ];
    }

    public function revert_schema()
    {
        return ['drop_tables' => [$this->table_prefix . 'githubportfolio_catalog']];
    }
}
