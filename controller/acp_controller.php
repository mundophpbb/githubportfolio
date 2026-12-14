<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\controller;

use mundophpbb\githubportfolio\service\discussion_diagnostics;
use mundophpbb\githubportfolio\service\downloadcenter_bridge;
use mundophpbb\githubportfolio\service\github_api;
use mundophpbb\githubportfolio\service\preferences;
use mundophpbb\githubportfolio\service\presentation;
use mundophpbb\githubportfolio\service\project_details;
use mundophpbb\githubportfolio\service\repository_manager;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\extension\manager;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;

/** ACP settings page: settings form, visual repository editor, publication preview and link diagnostics. */
class acp_controller
{
    private const PUBLICATION_FILTERS = ['all', 'catalog', 'excluded', 'portal', 'portal_limit'];
    private const LINK_FILTERS = ['all', 'issues', 'discussion', 'download'];
    private const DIAGNOSTIC_BATCH_SIZE = 250;
    private const PROJECTS_PER_PAGE = 40;
    private const SEARCH_MAX_LENGTH = 120;

    protected string $u_action = '';

    public function __construct(
        protected config $config,
        protected request_interface $request,
        protected template $template,
        protected user $user,
        protected github_api $github_api,
        protected preferences $preferences,
        protected project_details $project_details,
        protected downloadcenter_bridge $downloadcenter_bridge,
        protected discussion_diagnostics $discussion_diagnostics,
        protected manager $extension_manager,
        protected helper $helper
    )
    {
    }

    /** Handle the settings page; $u_action is the ACP module URL (with &amp; separators). */
    public function handle(string $u_action): void
    {
        $this->u_action = $u_action;
        $config = $this->config;
        $request = $this->request;
        $template = $this->template;
        $user = $this->user;
        $github_api = $this->github_api;
        $preferences = $this->preferences;
        $project_details = $this->project_details;
        $downloadcenter_bridge = $this->downloadcenter_bridge;

        add_form_key('mundophpbb_githubportfolio');

        $manager = new repository_manager($config, $preferences, $project_details);

        $publication_filter = $request->variable('gp_publication', 'all', false, request_interface::GET);
        if (!in_array($publication_filter, self::PUBLICATION_FILTERS, true))
        {
            $publication_filter = 'all';
        }
        $link_filter = $request->variable('gp_links', 'all', false, request_interface::GET);
        if (!in_array($link_filter, self::LINK_FILTERS, true))
        {
            $link_filter = 'all';
        }
        $link_query = $link_filter !== 'all' ? '&amp;gp_links=' . $link_filter : '';

        $search = trim(htmlspecialchars_decode($request->variable('gp_q', '', true, request_interface::GET), ENT_QUOTES));
        $search = trim(utf8_substr(utf8_normalize_nfc($search), 0, self::SEARCH_MAX_LENGTH));
        $search_url = $this->u_action . $link_query . ($search !== '' ? '&amp;gp_q=' . rawurlencode($search) : '');
        $clear_search_url = $this->u_action . $link_query . ($publication_filter !== 'all' ? '&amp;gp_publication=' . $publication_filter : '');
        $filter_url = $search_url . ($publication_filter !== 'all' ? '&amp;gp_publication=' . $publication_filter : '');
        $requested_page = max(1, $request->variable('gp_page', 1, false, request_interface::GET));
        $return_url = $filter_url . ($requested_page > 1 ? '&amp;gp_page=' . $requested_page : '');

        $is_submit = $request->is_set_post('submit');
        $is_refresh_cache = $request->is_set_post('refresh_cache');

        if ($is_submit || $is_refresh_cache)
        {
            if (!check_form_key('mundophpbb_githubportfolio'))
            {
                trigger_error($user->lang('FORM_INVALID') . adm_back_link($return_url));
                return;
            }

            if ($is_refresh_cache)
            {
                $message = $github_api->refresh() ? 'ACP_GITHUBPORTFOLIO_CACHE_REFRESHED' : 'ACP_GP_REFRESH_FAILED';
                trigger_error($user->lang($message) . adm_back_link($return_url));
                return;
            }

            if ($request->variable('gp_complete', -1) < 0)
            {
                trigger_error($user->lang('ACP_GP_EDITOR_EXPIRED') . adm_back_link($return_url));
                return;
            }

            $username = trim($request->variable('mundophpbb_githubportfolio_username', '', true));
            if ($username !== '' && !preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,37}[a-zA-Z0-9])?$/D', $username))
            {
                trigger_error($user->lang('ACP_GP_USERNAME_INVALID') . adm_back_link($return_url));
                return;
            }
            $account_changed = strcasecmp($username, trim((string) ($config['mundophpbb_githubportfolio_username'] ?? ''))) !== 0;
            $token = trim($request->variable('mundophpbb_githubportfolio_token', '', true));
            if ($token !== '' && !preg_match('/^[a-zA-Z0-9_]+$/D', $token))
            {
                trigger_error($user->lang('ACP_GP_TOKEN_INVALID') . adm_back_link($return_url));
                return;
            }
            $editor_mode = $request->variable('gp_editor_mode', 'advanced');
            if (!in_array($editor_mode, ['visual', 'advanced'], true))
            {
                trigger_error($user->lang('ACP_GP_EDITOR_EXPIRED') . adm_back_link($return_url));
                return;
            }
            $changes = [];
            if ($editor_mode === 'visual' && !$account_changed)
            {
                $rows = $github_api->get_editor_snapshot($request->variable('gp_snapshot', ''));
                if ($rows === null || $request->variable('gp_complete', 0) !== count($rows))
                {
                    trigger_error($user->lang('ACP_GP_EDITOR_EXPIRED') . adm_back_link($return_url));
                    return;
                }
                if ($rows !== [])
                {
                    try
                    {
                        $changes = $manager->changes($rows,
                            $request->variable('gp_visible', ['' => 0]),
                            $request->variable('gp_featured', ['' => 0]),
                            $request->variable('gp_order', ['' => 0]),
                            $request->variable('gp_discussion', ['' => ''], true));
                        $changes['project_details'] = $project_details->changes($rows,
                            $request->variable('gp_title', ['' => ''], true),
                            $request->variable('gp_description', ['' => ''], true),
                            $request->variable('gp_category', ['' => ''], true),
                            $request->variable('gp_image', ['' => ''], true),
                            $request->variable('gp_demo', ['' => ''], true),
                            $request->variable('gp_dc', ['' => '']));
                        $downloadcenter_bridge->validate_changes($rows, $request->variable('gp_dc', ['' => '']));
                    }
                    catch (\InvalidArgumentException $exception)
                    {
                        $key = match ($exception->getMessage())
                        {
                            'discussion' => 'ACP_GP_DISCUSSION_INVALID',
                            'details' => 'ACP_GP_DETAILS_INVALID',
                            'details_length' => 'ACP_GP_TOO_LONG',
                            'media' => 'ACP_GP_MEDIA_INVALID',
                            'download' => 'ACP_GP_DOWNLOAD_INVALID',
                            default => 'ACP_GP_EDITOR_EXPIRED',
                        };
                        trigger_error($user->lang($key) . adm_back_link($return_url));
                        return;
                    }
                }
            }
            elseif ($editor_mode === 'advanced')
            {
                foreach (['manual_order', 'selected_repos', 'hidden_repos', 'featured_repos', 'repo_discussions'] as $key)
                {
                    $changes[$key] = trim(htmlspecialchars_decode($request->variable('mundophpbb_githubportfolio_' . $key, '', true), ENT_QUOTES));
                }
            }

            foreach ($changes as $value)
            {
                if (strlen($value) > 60000)
                {
                    trigger_error($user->lang('ACP_GP_TOO_LONG') . adm_back_link($return_url));
                    return;
                }
            }

            $sort_by = $request->variable('mundophpbb_githubportfolio_sort_by', 'updated', true);
            if (!in_array($sort_by, ['updated', 'stars', 'name'], true))
            {
                $sort_by = 'updated';
            }

            $config->set('mundophpbb_githubportfolio_enabled', $request->variable('mundophpbb_githubportfolio_enabled', 0));
            $config->set('mundophpbb_githubportfolio_username', $username);
            if ($request->variable('gp_remove_token', 0))
            {
                $preferences->set('token', '');
            }
            elseif ($token !== '')
            {
                $preferences->set('token', $token);
            }
            $config->set('mundophpbb_githubportfolio_limit', max(1, min(50, $request->variable('mundophpbb_githubportfolio_limit', 6))));
            $config->set('mundophpbb_githubportfolio_cache_ttl', max(60, min(86400, $request->variable('mundophpbb_githubportfolio_cache_ttl', 1800))));
            $config->set('mundophpbb_githubportfolio_hide_forks', $request->variable('mundophpbb_githubportfolio_hide_forks', 1));
            $config->set('mundophpbb_githubportfolio_hide_archived', $request->variable('mundophpbb_githubportfolio_hide_archived', 1));
            $config->set('mundophpbb_githubportfolio_sort_by', $sort_by);
            $config->set('mundophpbb_githubportfolio_show_portal_block', $request->variable('mundophpbb_githubportfolio_show_portal_block', 1));
            $config->set('mundophpbb_githubportfolio_portal_title', $request->variable('mundophpbb_githubportfolio_portal_title', '', true));
            $config->set('mundophpbb_githubportfolio_portal_limit', max(1, min(12, $request->variable('mundophpbb_githubportfolio_portal_limit', 4))));
            $config->set('mundophpbb_githubportfolio_portal_featured_limit', max(0, min(12, $request->variable('mundophpbb_githubportfolio_portal_featured_limit', $github_api->get_portal_featured_limit()))));
            $config->set('mundophpbb_githubportfolio_featured_title', $request->variable('mundophpbb_githubportfolio_featured_title', '', true));

            foreach ($changes as $key => $value)
            {
                $preferences->set($key, $value);
            }

            trigger_error($user->lang($account_changed ? 'ACP_GP_ACCOUNT_CHANGED' : 'CONFIG_UPDATED') . adm_back_link($return_url));
            return;
        }

        $current_sort = isset($config['mundophpbb_githubportfolio_sort_by']) ? (string) $config['mundophpbb_githubportfolio_sort_by'] : 'updated';
        if (!in_array($current_sort, ['updated', 'stars', 'name'], true))
        {
            $current_sort = 'updated';
        }

        $catalog = $github_api->get_catalog();
        $forumportal_enabled = !empty($config['forumportal_enabled'])
            && $this->extension_manager->is_enabled('mundophpbb/forumportal');
        $publication = $github_api->get_publication_preview($catalog, $forumportal_enabled);
        $rows = $manager->rows($catalog);
        $matches = $manager->search_rows($rows, $search);
        $download_choices = $downloadcenter_bridge->choices();
        $diagnostics = null;
        if ($link_filter !== 'all')
        {
            $diagnostics = $this->inspect_links($matches, $downloadcenter_bridge);
            $matches = array_values(array_filter($matches, static function (array $row) use ($diagnostics, $link_filter): bool
            {
                $discussion = $diagnostics['discussion'][$row['DISCUSSION']] ?? '';
                $download = $diagnostics['download'][$row['DOWNLOAD_ITEM_ID']] ?? '';

                return ($link_filter !== 'download' && self::has_link_issue('discussion', $discussion))
                    || ($link_filter !== 'discussion' && self::has_link_issue('download', $download));
            }));
        }

        foreach (self::LINK_FILTERS as $filter)
        {
            $template->assign_block_vars('gp_link_filters', [
                'KEY' => $filter,
                'LABEL' => $user->lang('ACP_GP_LINK_FILTER_' . strtoupper($filter)),
                'SELECTED' => $filter === $link_filter,
            ]);
        }

        $groups = $this->group_by_publication($matches, $publication['projects']);
        foreach (self::PUBLICATION_FILTERS as $filter)
        {
            $template->assign_block_vars('gp_publication_filters', [
                'KEY' => $filter,
                'LABEL' => $user->lang('ACP_GP_PUBLICATION_FILTER_' . strtoupper($filter)),
                'TOTAL' => count($groups[$filter]),
                'SELECTED' => $filter === $publication_filter,
                'URL' => $search_url . ($filter !== 'all' ? '&amp;gp_publication=' . $filter : ''),
            ]);
        }

        $filtered_rows = $groups[$publication_filter];
        $page_count = max(1, (int) ceil(count($filtered_rows) / self::PROJECTS_PER_PAGE));
        $page = min($page_count, $requested_page);
        $page_rows = array_slice($filtered_rows, ($page - 1) * self::PROJECTS_PER_PAGE, self::PROJECTS_PER_PAGE);
        foreach ($download_choices as $choice)
        {
            $template->assign_block_vars('gp_download_choices', [
                'ID' => (int) $choice['item_id'],
                'LABEL' => presentation::escape(htmlspecialchars_decode((string) $choice['item_name'], ENT_QUOTES)),
            ]);
        }
        $diagnostics ??= $this->inspect_links($page_rows, $downloadcenter_bridge);
        $linked_items = $diagnostics['items'];
        $download_checks = $diagnostics['download'];
        $discussion_checks = $diagnostics['discussion'];
        $template->assign_vars(['S_GP_DC_AVAILABLE' => $downloadcenter_bridge->available()]);
        foreach ($page_rows as $row)
        {
            $publication_row = $publication['projects'][strtolower($row['NAME'])];
            $row['PUBLICATION_CATALOG'] = $publication_row['page']
                ? $user->lang('ACP_GP_PUBLICATION_PAGE', $publication_row['page'])
                : $user->lang('ACP_GP_PUBLICATION_' . strtoupper($publication_row['public_reason']));
            $row['PUBLICATION_PORTAL'] = $user->lang('ACP_GP_PUBLICATION_' . strtoupper($publication_row['portal_status']));
            $row['PUBLICATION_LISTED'] = $publication_row['page'] > 0;
            $row['PUBLICATION_IN_PORTAL'] = $publication_row['portal_status'] === 'portal_visible';
            $linked = $linked_items[(int) $row['DOWNLOAD_ITEM_ID']] ?? null;
            $download_status = $download_checks[(int) $row['DOWNLOAD_ITEM_ID']] ?? '';
            $discussion_status = $discussion_checks[$row['DISCUSSION']] ?? '';
            $row['DOWNLOAD_DIAGNOSTIC'] = $download_status === '' ? '' : $user->lang('ACP_GP_LINK_DOWNLOAD_' . strtoupper($download_status));
            $row['DOWNLOAD_DIAGNOSTIC_WARNING'] = $download_status !== '' && $download_status !== 'ok';
            $row['DISCUSSION_DIAGNOSTIC'] = $discussion_status === '' ? '' : $user->lang('ACP_GP_LINK_DISCUSSION_' . strtoupper($discussion_status));
            $row['DISCUSSION_DIAGNOSTIC_WARNING'] = self::has_link_issue('discussion', $discussion_status);
            $row['DOWNLOAD_AVAILABLE'] = $downloadcenter_bridge->available() && $linked && !empty($linked['version_id']);
            $row['DOWNLOAD_VERSION'] = $row['DOWNLOAD_AVAILABLE'] ? presentation::escape(htmlspecialchars_decode((string) $linked['version_number'], ENT_QUOTES)) : '';
            $timestamp = !empty($row['UPDATED_AT']) ? strtotime($row['UPDATED_AT']) : false;
            $row['UPDATED_LABEL'] = $timestamp ? presentation::escape($user->format_date($timestamp)) : '-';
            $row['DOWNLOAD_ITEM_NAME'] = $linked ? presentation::escape(htmlspecialchars_decode((string) $linked['item_name'], ENT_QUOTES)) : '';
            $row['LANGUAGE_CLASS'] = presentation::language_class((string) $row['LANGUAGE']);
            foreach (['NAME', 'URL', 'LANGUAGE', 'DISCUSSION', 'CUSTOM_TITLE', 'CUSTOM_DESCRIPTION', 'CATEGORY', 'IMAGE_URL', 'DEMO_URL', 'ORIGINAL_DESCRIPTION'] as $key)
            {
                $row[$key] = presentation::escape($row[$key]);
            }
            $template->assign_block_vars('gp_repos', $row);
        }
        foreach ($project_details->categories() as $category)
        {
            $template->assign_block_vars('gp_categories', [
                'LABEL' => presentation::escape($category),
            ]);
        }
        // GET form submission replaces the URL query, so keep the ACP route and session fields.
        [$search_action, $search_params] = array_pad(explode('?', htmlspecialchars_decode($this->u_action, ENT_QUOTES), 2), 2, '');
        parse_str($search_params, $search_fields);
        foreach ($search_fields as $name => $value)
        {
            if (is_string($value))
            {
                $template->assign_block_vars('gp_search_fields', [
                    'NAME' => presentation::escape((string) $name),
                    'VALUE' => presentation::escape($value),
                ]);
            }
        }
        $sync_state = $github_api->get_sync_state();
        $status = $sync_state['status'];
        $status = in_array($status, ['never', 'ok', 'auth', 'rate', 'not_found', 'network', 'timeout', 'http', 'response', 'limit'], true) ? $status : 'network';
        $template->assign_vars([
            'S_GP_HAS_CATALOG' => !empty($rows),
            'S_GP_SEARCH_ACTIVE' => $search !== '',
            'S_GP_LINK_FILTER_ACTIVE' => $link_filter !== 'all',
            // Searching, filtering or paging the catalog reopens the catalog tab.
            'S_GP_CATALOG_FOCUS' => $search !== '' || $link_filter !== 'all' || $publication_filter !== 'all' || $requested_page > 1,
            'GP_SEARCH_VALUE' => presentation::escape($search),
            'GP_SEARCH_MAX_LENGTH' => self::SEARCH_MAX_LENGTH,
            'GP_PUBLICATION_FILTER' => $publication_filter,
            'U_GP_SEARCH' => presentation::escape($search_action),
            'U_GP_CLEAR_SEARCH' => $clear_search_url,
            'S_GP_HAS_FILTER_RESULTS' => !empty($page_rows),
            'GP_CATALOG_TOTAL' => count($filtered_rows),
            'GP_PUBLICATION_TOTALS' => $user->lang('ACP_GP_PUBLICATION_TOTALS', count($publication['public']), count($rows), $publication['portal_total']),
            'GP_PAGE' => $page,
            'GP_PAGES' => $page_count,
            'GP_PAGE_COUNT' => count($page_rows),
            'GP_SNAPSHOT' => !empty($rows) ? $github_api->create_editor_snapshot($page_rows) : '',
            'U_GP_PREV' => $page > 1 ? $filter_url . '&amp;gp_page=' . ($page - 1) : '',
            'U_GP_NEXT' => $page < $page_count ? $filter_url . '&amp;gp_page=' . ($page + 1) : '',
            'GP_SYNC_STATUS' => $user->lang('ACP_GP_SYNC_' . strtoupper($status)),
            'S_GP_SYNC_ERROR' => $status !== 'never' && $status !== 'ok',
            'S_GP_TOKEN_SAVED' => $preferences->get('token') !== '',
            'GP_LAST_ATTEMPT' => $sync_state['attempted_at'] ? $user->format_date($sync_state['attempted_at']) : '-',
            'GP_RETRY_AT' => $sync_state['retry_at'] > time() ? $user->format_date($sync_state['retry_at']) : '',
            'S_GP_SYNC_OVERDUE' => $github_api->is_sync_overdue(),
            'GP_SYNC_OVERDUE' => $user->lang(!empty($config['use_system_cron']) ? 'ACP_GP_SYNC_OVERDUE_SYSTEM_CRON' : 'ACP_GP_SYNC_OVERDUE',
                intdiv($github_api->overdue_after(), 3600)),
        ]);

        $all_repos = $publication['public'];
        $featured_repos = $github_api->get_featured_repositories($all_repos);
        $regular_repos = $github_api->get_regular_repositories($all_repos);
        $discussion_total = 0;
        $languages = [];

        foreach ($all_repos as $repo)
        {
            if (!empty($repo['discussion_url']))
            {
                $discussion_total++;
            }

            $language = trim((string) ($repo['language'] ?? ''));
            if ($language !== '')
            {
                $languages[strtolower($language)] = $language;
            }
        }

        $username = trim((string) ($config['mundophpbb_githubportfolio_username'] ?? ''));
        $last_sync_timestamp = $sync_state['synced_at'];
        $last_sync_count = count($sync_state['repositories'] ?? []);
        $show_portal_block = isset($config['mundophpbb_githubportfolio_show_portal_block'])
            ? (int) $config['mundophpbb_githubportfolio_show_portal_block']
            : 1;

        $public_css = dirname(__DIR__) . '/styles/all/theme/githubportfolio.css';
        $template->assign_vars([
            // The file time busts browser caches on every update without a hard-coded version.
            'GP_PUBLIC_CSS' => generate_board_url() . '/ext/mundophpbb/githubportfolio/styles/all/theme/githubportfolio.css?v='
                . (is_file($public_css) ? (int) filemtime($public_css) : 0),
            'U_ACTION'                                     => $filter_url . ($page > 1 ? '&amp;gp_page=' . $page : ''),
            'U_GITHUBPORTFOLIO_PAGE'                       => $this->helper->route('mundophpbb_githubportfolio_page'),
            'GITHUBPORTFOLIO_PROFILE_URL'                  => $username !== '' ? 'https://github.com/' . rawurlencode($username) : '',
            'MUNDOPHPBB_GITHUBPORTFOLIO_ENABLED'           => (int) ($config['mundophpbb_githubportfolio_enabled'] ?? 0),
            'MUNDOPHPBB_GITHUBPORTFOLIO_USERNAME'          => $config['mundophpbb_githubportfolio_username'] ?? '',
            'MUNDOPHPBB_GITHUBPORTFOLIO_LIMIT'             => (int) ($config['mundophpbb_githubportfolio_limit'] ?? 6),
            'MUNDOPHPBB_GITHUBPORTFOLIO_CACHE_TTL'         => (int) ($config['mundophpbb_githubportfolio_cache_ttl'] ?? 1800),
            'MUNDOPHPBB_GITHUBPORTFOLIO_HIDE_FORKS'        => (int) ($config['mundophpbb_githubportfolio_hide_forks'] ?? 1),
            'MUNDOPHPBB_GITHUBPORTFOLIO_HIDE_ARCHIVED'     => (int) ($config['mundophpbb_githubportfolio_hide_archived'] ?? 1),
            'MUNDOPHPBB_GITHUBPORTFOLIO_SORT_BY'           => $current_sort,
            'MUNDOPHPBB_GITHUBPORTFOLIO_MANUAL_ORDER'      => presentation::escape($preferences->get('manual_order')),
            'MUNDOPHPBB_GITHUBPORTFOLIO_SELECTED_REPOS'    => presentation::escape($preferences->get('selected_repos')),
            'MUNDOPHPBB_GITHUBPORTFOLIO_HIDDEN_REPOS'      => presentation::escape($preferences->get('hidden_repos')),
            'MUNDOPHPBB_GITHUBPORTFOLIO_SHOW_PORTAL_BLOCK' => $show_portal_block,
            'MUNDOPHPBB_GITHUBPORTFOLIO_PORTAL_TITLE'      => $config['mundophpbb_githubportfolio_portal_title'] ?? '',
            'MUNDOPHPBB_GITHUBPORTFOLIO_PORTAL_LIMIT'      => isset($config['mundophpbb_githubportfolio_portal_limit']) ? (int) $config['mundophpbb_githubportfolio_portal_limit'] : 4,
            'MUNDOPHPBB_GITHUBPORTFOLIO_PORTAL_FEATURED_LIMIT' => $github_api->get_portal_featured_limit(),
            'MUNDOPHPBB_GITHUBPORTFOLIO_FEATURED_REPOS'    => presentation::escape($preferences->get('featured_repos')),
            'MUNDOPHPBB_GITHUBPORTFOLIO_FEATURED_TITLE'    => $config['mundophpbb_githubportfolio_featured_title'] ?? '',
            'MUNDOPHPBB_GITHUBPORTFOLIO_REPO_DISCUSSIONS'  => presentation::escape($preferences->get('repo_discussions')),
            'ACP_GITHUBPORTFOLIO_VISIBLE_TOTAL'            => count($all_repos),
            'ACP_GITHUBPORTFOLIO_FEATURED_TOTAL'           => count($featured_repos),
            'ACP_GITHUBPORTFOLIO_REGULAR_TOTAL'            => count($regular_repos),
            'ACP_GITHUBPORTFOLIO_DISCUSSION_TOTAL'         => $discussion_total,
            'ACP_GITHUBPORTFOLIO_LANGUAGE_TOTAL'           => count($languages),
            'ACP_GITHUBPORTFOLIO_LAST_SYNC_COUNT'          => $last_sync_count,
            'ACP_GITHUBPORTFOLIO_LAST_SYNC'                => $last_sync_timestamp ? $user->format_date($last_sync_timestamp) : '',
            'S_ACP_GITHUBPORTFOLIO_HAS_LAST_SYNC'          => $last_sync_timestamp > 0,
            'S_ACP_GITHUBPORTFOLIO_ENABLED'                => !empty($config['mundophpbb_githubportfolio_enabled']),
            'S_ACP_GITHUBPORTFOLIO_HAS_USERNAME'           => $username !== '',
            'S_ACP_GITHUBPORTFOLIO_PORTAL_ENABLED'         => !empty($show_portal_block),
        ]);
    }

    private static function has_link_issue(string $type, string $status): bool
    {
        return $status !== '' && $status !== 'ok'
            && $status !== ($type === 'discussion' ? 'unverified' : 'integration');
    }

    private function inspect_links(array $rows, downloadcenter_bridge $downloadcenter_bridge): array
    {
        $items = $download = $discussion = [];
        $download_ids = array_unique(array_filter(array_column($rows, 'DOWNLOAD_ITEM_ID')));
        foreach (array_chunk($download_ids, self::DIAGNOSTIC_BATCH_SIZE) as $ids)
        {
            $resolved = $downloadcenter_bridge->resolve($ids);
            $items += $resolved;
            $download += $downloadcenter_bridge->diagnose($ids, $resolved);
        }

        $targets = array_unique(array_filter(array_column($rows, 'DISCUSSION'), static fn(string $target): bool => $target !== ''));
        if ($targets)
        {
            $service = $this->discussion_diagnostics;
            $board_url = generate_board_url();
            foreach (array_chunk($targets, self::DIAGNOSTIC_BATCH_SIZE) as $batch)
            {
                $discussion += $service->inspect($batch, $board_url);
            }
        }

        return ['items' => $items, 'download' => $download, 'discussion' => $discussion];
    }

    private function group_by_publication(array $rows, array $projects): array
    {
        $groups = array_fill_keys(self::PUBLICATION_FILTERS, []);
        $groups['all'] = $rows;
        foreach ($rows as $row)
        {
            $project = $projects[strtolower($row['NAME'])];
            $groups[$project['page'] > 0 ? 'catalog' : 'excluded'][] = $row;
            if ($project['portal_status'] === 'portal_visible')
            {
                $groups['portal'][] = $row;
            }
            elseif (in_array($project['portal_status'], ['portal_limit', 'featured_limit'], true))
            {
                $groups['portal_limit'][] = $row;
            }
        }

        return $groups;
    }
}
