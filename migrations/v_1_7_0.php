<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\migrations;

class v_1_7_0 extends \phpbb\db\migration\migration
{
    public function effectively_installed()
    {
        return isset($this->config['mundophpbb_githubportfolio_portal_featured_limit']);
    }

    public static function depends_on()
    {
        return ['\mundophpbb\githubportfolio\migrations\v_1_0_0_rc2'];
    }

    public function update_data()
    {
        // 2 keeps the number of featured portal cards used by earlier releases.
        return [
            ['config.add', ['mundophpbb_githubportfolio_portal_featured_limit', 2]],
        ];
    }

    public function revert_data()
    {
        return [
            ['config.remove', ['mundophpbb_githubportfolio_portal_featured_limit']],
        ];
    }
}
