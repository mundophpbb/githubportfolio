<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\cron\task;

use mundophpbb\githubportfolio\service\github_api;

class sync_catalog extends \phpbb\cron\task\base
{
    public function __construct(protected github_api $github_api)
    {
    }

    public function is_runnable(): bool
    {
        return $this->github_api->can_schedule();
    }

    public function should_run(): bool
    {
        return $this->github_api->should_sync();
    }

    public function run(): void
    {
        $this->github_api->sync();
    }
}
