<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\migrations;

/** Per-page ETags for conditional GitHub requests. */
class v_1_7_0_validators extends \phpbb\db\migration\migration
{
    public function effectively_installed()
    {
        return $this->db_tools->sql_column_exists($this->table_prefix . 'githubportfolio_catalog', 'page_validators');
    }

    public static function depends_on()
    {
        return ['\mundophpbb\githubportfolio\migrations\v_1_7_0'];
    }

    public function update_schema()
    {
        return [
            'add_columns' => [
                $this->table_prefix . 'githubportfolio_catalog' => [
                    'page_validators' => ['MTEXT_UNI', ''],
                ],
            ],
        ];
    }

    public function revert_schema()
    {
        return [
            'drop_columns' => [
                $this->table_prefix . 'githubportfolio_catalog' => ['page_validators'],
            ],
        ];
    }
}
