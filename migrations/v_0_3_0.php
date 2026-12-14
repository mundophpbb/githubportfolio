<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\migrations;

class v_0_3_0 extends \phpbb\db\migration\migration
{
    public static function depends_on()
    {
        return ['\\mundophpbb\\githubportfolio\\migrations\\v_0_2_0'];
    }

    public function update_data()
    {
        return [
            ['config_text.add', ['mundophpbb_githubportfolio_project_details', '{}']],
        ];
    }

    public function revert_data()
    {
        return [
            ['config_text.remove', ['mundophpbb_githubportfolio_project_details']],
        ];
    }
}
