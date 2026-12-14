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

class v_0_2_0 extends \phpbb\db\migration\migration
{
    public static function depends_on()
    {
        return ['\\mundophpbb\\githubportfolio\\migrations\\v_0_1_6'];
    }

    public function update_data()
    {
        return [
            ['config_text.add', ['mundophpbb_githubportfolio_manual_order', (string) ($this->config['mundophpbb_githubportfolio_manual_order'] ?? '')]],
            ['config_text.add', ['mundophpbb_githubportfolio_selected_repos', (string) ($this->config['mundophpbb_githubportfolio_selected_repos'] ?? '')]],
            ['config_text.add', ['mundophpbb_githubportfolio_hidden_repos', (string) ($this->config['mundophpbb_githubportfolio_hidden_repos'] ?? '')]],
            ['config_text.add', ['mundophpbb_githubportfolio_featured_repos', (string) ($this->config['mundophpbb_githubportfolio_featured_repos'] ?? '')]],
            ['config_text.add', ['mundophpbb_githubportfolio_repo_discussions', (string) ($this->config['mundophpbb_githubportfolio_repo_discussions'] ?? '')]],
            ['config_text.add', ['mundophpbb_githubportfolio_token', (string) ($this->config['mundophpbb_githubportfolio_token'] ?? '')]],
            ['config.update', ['mundophpbb_githubportfolio_token', '']],
            ['config.add', ['mundophpbb_githubportfolio_sync_status', 'never', true]],
            ['config.add', ['mundophpbb_githubportfolio_last_attempt', 0, true]],
            ['config.add', ['mundophpbb_githubportfolio_last_sync_time', 0, true]],
            ['config.add', ['mundophpbb_githubportfolio_last_sync_count', 0, true]],
        ];
    }

    public function revert_data()
    {
        return [
            ['config_text.remove', ['mundophpbb_githubportfolio_manual_order']],
            ['config_text.remove', ['mundophpbb_githubportfolio_selected_repos']],
            ['config_text.remove', ['mundophpbb_githubportfolio_hidden_repos']],
            ['config_text.remove', ['mundophpbb_githubportfolio_featured_repos']],
            ['config_text.remove', ['mundophpbb_githubportfolio_repo_discussions']],
            ['config_text.remove', ['mundophpbb_githubportfolio_token']],
            ['config.remove', ['mundophpbb_githubportfolio_sync_status']],
            ['config.remove', ['mundophpbb_githubportfolio_last_attempt']],
            ['config.remove', ['mundophpbb_githubportfolio_last_sync_time']],
            ['config.remove', ['mundophpbb_githubportfolio_last_sync_count']],
        ];
    }
}
