<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\event;

use mundophpbb\githubportfolio\service\presentation;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use phpbb\template\template;
use phpbb\controller\helper;
use phpbb\config\config;
use phpbb\user;
use mundophpbb\githubportfolio\service\github_api;
use mundophpbb\githubportfolio\service\downloadcenter_bridge;
use mundophpbb\githubportfolio\service\appearance_bridge;

class main_listener implements EventSubscriberInterface
{
    /** Route registered by mundophpbb/forumportal for its page. */
    public const PORTAL_ROUTE = 'mundophpbb_forumportal_controller';

    protected bool $portal_block_built = false;

    public function __construct(
        protected template $template,
        protected helper $helper,
        protected config $config,
        protected user $user,
        protected github_api $github_api,
        protected downloadcenter_bridge $downloadcenter_bridge,
        protected ?Request $symfony_request = null
    )
    {
    }

    protected ?appearance_bridge $appearance_bridge = null;

    /** Optional: follows the SE Appearance palette when that extension is enabled. */
    public function set_appearance_bridge(appearance_bridge $appearance_bridge): void
    {
        $this->appearance_bridge = $appearance_bridge;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'core.user_setup' => 'load_language',
            'core.page_header' => 'add_template_data',
            'mundophpbb.forumportal.controller_before_render' => 'add_portal_block',
        ];
    }

    public function load_language($event): void
    {
        $lang_set_ext = $event['lang_set_ext'];
        $lang_set_ext[] = [
            'ext_name' => 'mundophpbb/githubportfolio',
            'lang_set' => 'common',
        ];
        $event['lang_set_ext'] = $lang_set_ext;
    }

    /** Runs on every page: keep it to the navigation link. */
    public function add_template_data($event = null): void
    {
        if (empty($this->config['mundophpbb_githubportfolio_enabled']))
        {
            return;
        }

        $this->template->assign_vars([
            'U_GITHUBPORTFOLIO_PAGE'    => $this->helper->route('mundophpbb_githubportfolio_page'),
            'S_GITHUBPORTFOLIO_ENABLED' => true,
            'GITHUBPORTFOLIO_APPEARANCE_CSS' => $this->appearance_bridge !== null
                ? $this->appearance_bridge->stylesheet((array) $this->user->style)
                : '',
        ]);

        // Fallback for Forum Portal versions without the controller_before_render event.
        if (!$this->portal_block_built && $this->is_portal_request())
        {
            $this->add_portal_block();
        }
    }

    protected function is_portal_request(): bool
    {
        return $this->symfony_request !== null
            && $this->symfony_request->attributes->get('_route') === self::PORTAL_ROUTE;
    }

    /** Build the block only while the Forum Portal page itself is being rendered. */
    public function add_portal_block($event = null): void
    {
        if ($this->portal_block_built || empty($this->config['mundophpbb_githubportfolio_enabled'])
            || !$this->github_api->is_portal_block_enabled())
        {
            return;
        }
        $this->portal_block_built = true;

        $all_repos = $this->github_api->get_all_repositories();
        $discussion_total = 0;

        foreach ($all_repos as $repo)
        {
            if (!empty($repo['discussion_url']))
            {
                $discussion_total++;
            }
        }

        $portal_repos = $this->downloadcenter_bridge->enrich($this->github_api->get_portal_repositories($all_repos));
        $featured_repos = $this->github_api->get_featured_repositories($portal_repos);
        $regular_repos = $this->github_api->get_regular_repositories($portal_repos);

        foreach ($featured_repos as $repo)
        {
            $this->template->assign_block_vars('githubportfolio_portal_featured_repos', presentation::template_row($repo, $this->user));
        }

        foreach ($regular_repos as $repo)
        {
            $this->template->assign_block_vars('githubportfolio_portal_repos', presentation::template_row($repo, $this->user));
        }

        $portal_title = trim((string) ($this->config['mundophpbb_githubportfolio_portal_title'] ?? ''));
        if ($portal_title === '')
        {
            $portal_title = $this->user->lang('GITHUBPORTFOLIO_PORTAL_TITLE_DEFAULT');
        }

        $featured_title = trim((string) ($this->config['mundophpbb_githubportfolio_featured_title'] ?? ''));
        if ($featured_title === '')
        {
            $featured_title = $this->user->lang('GITHUBPORTFOLIO_FEATURED_TITLE_DEFAULT');
        }

        $has_portal_repos = !empty($featured_repos) || !empty($regular_repos);
        $last_sync_timestamp = $this->github_api->get_sync_state()['synced_at'];

        $this->template->assign_vars([
            'U_GITHUBPORTFOLIO_PAGE'                  => $this->helper->route('mundophpbb_githubportfolio_page'),
            'S_GITHUBPORTFOLIO_ENABLED'               => true,
            'S_GITHUBPORTFOLIO_ASSETS'                => $has_portal_repos,
            'S_GITHUBPORTFOLIO_PORTAL_BLOCK'          => true,
            'S_GITHUBPORTFOLIO_HAS_PORTAL_REPOS'      => $has_portal_repos,
            'S_GITHUBPORTFOLIO_HAS_PORTAL_FEATURED'   => !empty($featured_repos),
            'S_GITHUBPORTFOLIO_HAS_PORTAL_REGULAR'    => !empty($regular_repos),
            'S_GITHUBPORTFOLIO_HAS_LAST_SYNC'         => $last_sync_timestamp > 0,
            'GITHUBPORTFOLIO_LAST_SYNC'               => $last_sync_timestamp > 0 ? $this->user->format_date($last_sync_timestamp) : '',
            'GITHUBPORTFOLIO_USERNAME'                => presentation::escape((string) ($this->config['mundophpbb_githubportfolio_username'] ?? '')),
            'GITHUBPORTFOLIO_PORTAL_TITLE'            => $portal_title,
            'GITHUBPORTFOLIO_FEATURED_TITLE'          => $featured_title,
            'GITHUBPORTFOLIO_PORTAL_REPO_TOTAL'       => count($all_repos),
            'GITHUBPORTFOLIO_PORTAL_DISCUSSION_TOTAL' => $discussion_total,
        ]);
    }
}
