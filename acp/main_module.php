<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\acp;

/** ACP module entry point; the page itself is the mundophpbb.githubportfolio.controller.acp service. */
class main_module
{
    public $u_action;
    public $tpl_name;
    public $page_title;

    public function main($id, $mode)
    {
        global $phpbb_container, $user;

        $this->tpl_name = 'acp_githubportfolio_body';
        $this->page_title = $user->lang('ACP_GITHUBPORTFOLIO_TITLE');

        /** @var \mundophpbb\githubportfolio\controller\acp_controller $controller */
        $controller = $phpbb_container->get('mundophpbb.githubportfolio.controller.acp');
        $controller->handle($this->u_action);
    }
}
