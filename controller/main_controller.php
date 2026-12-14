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

use mundophpbb\githubportfolio\service\presentation;

use phpbb\template\template;
use phpbb\user;
use phpbb\controller\helper;
use mundophpbb\githubportfolio\service\github_api;
use mundophpbb\githubportfolio\service\downloadcenter_bridge;
use phpbb\config\config;
use phpbb\pagination;
use phpbb\request\request_interface;
use Symfony\Component\HttpFoundation\Response;

class main_controller
{
    protected template $template;
    protected user $user;
    protected helper $helper;
    protected github_api $github_api;
    protected config $config;
    protected downloadcenter_bridge $downloadcenter_bridge;
    protected request_interface $request;
    protected pagination $pagination;

    public function __construct(template $template, user $user, helper $helper, github_api $github_api, config $config, downloadcenter_bridge $downloadcenter_bridge, request_interface $request, pagination $pagination)
    {
        $this->template = $template;
        $this->user = $user;
        $this->helper = $helper;
        $this->github_api = $github_api;
        $this->config = $config;
        $this->downloadcenter_bridge = $downloadcenter_bridge;
        $this->request = $request;
        $this->pagination = $pagination;
    }

    public function handle(): Response
    {
        if (empty($this->config['mundophpbb_githubportfolio_enabled']))
        {
            throw new \phpbb\exception\http_exception(404, 'PAGE_NOT_FOUND');
        }

        $all_repos = $this->github_api->get_all_repositories();
        $per_page = $this->github_api->get_page_size();
        $query = trim(htmlspecialchars_decode($this->request->variable('gp_q', '', true, request_interface::GET), ENT_QUOTES));
        $query = utf8_substr($query, 0, 120);
        $category_key = $this->request->variable('gp_category', 'all', false, request_interface::GET);
        $language_key = $this->request->variable('gp_language', 'all', false, request_interface::GET);
        $sort = $this->request->variable('gp_sort', 'default', false, request_interface::GET);
        $sort = in_array($sort, ['name', 'updated', 'stars'], true) ? $sort : 'default';
        $start = max(0, $this->request->variable('gp_start', 0, false, request_interface::GET));
        $server_filters = count($all_repos) > $per_page || $query !== '' || $category_key !== 'all'
            || $language_key !== 'all' || $sort !== 'default' || $start > 0;

        $filtered = $server_filters ? $this->filter_catalog($all_repos, $query, $category_key, $language_key, $sort) : $all_repos;
        $total_results = count($filtered);
        $start = min(intdiv($start, $per_page), intdiv(max(0, $total_results - 1), $per_page)) * $per_page;
        $visible_repos = $this->downloadcenter_bridge->enrich(array_slice($filtered, $start, $per_page));
        $featured_repos = $this->github_api->get_featured_repositories($visible_repos);
        $regular_repos = $this->github_api->get_regular_repositories($visible_repos);
        $username = (string) ($this->config['mundophpbb_githubportfolio_username'] ?? '');

        $route = 'mundophpbb_githubportfolio_page';
        $clear_url = $this->helper->route($route);
        [$form_action, $form_query] = array_pad(explode('?', $this->helper->route($route, [], false), 2), 2, '');
        parse_str($form_query, $form_params);
        if (isset($form_params['sid']))
        {
            $this->template->assign_var('GP_SEARCH_SID', presentation::escape((string) $form_params['sid']));
        }

        if ($total_results > $per_page)
        {
            $params = array_filter([
                'gp_q' => $query,
                'gp_category' => $category_key !== 'all' ? $category_key : '',
                'gp_language' => $language_key !== 'all' ? $language_key : '',
                'gp_sort' => $sort !== 'default' ? $sort : '',
            ], static fn(string $value): bool => $value !== '');
            $this->pagination->generate_template_pagination($this->helper->route($route, $params), 'pagination', 'gp_start', $total_results, $per_page, $start);
        }

        foreach ($featured_repos as $repo)
        {
            $this->template->assign_block_vars('featured_repos', presentation::template_row($repo, $this->user));
        }

        foreach ($regular_repos as $repo)
        {
            $this->template->assign_block_vars('repos', presentation::template_row($repo, $this->user));
        }

        $language_filters = $this->build_language_filters($all_repos);
        foreach ($language_filters as $filter)
        {
            $this->template->assign_block_vars('language_filters', $filter + ['SELECTED' => $filter['KEY'] === $language_key]);
        }

        $categories = [];
        foreach ($all_repos as $repo)
        {
            $key = $repo['category_key'] ?? 'none';
            if (!isset($categories[$key]))
            {
                $label = ($repo['category'] ?? '') !== '' ? $repo['category'] : $this->user->lang('GITHUBPORTFOLIO_UNCATEGORIZED');
                $categories[$key] = ['KEY' => $key, 'LABEL' => presentation::escape($label), 'COUNT' => 0];
            }
            $categories[$key]['COUNT']++;
        }
        uasort($categories, static fn(array $a, array $b): int => strcasecmp($a['LABEL'], $b['LABEL']));
        foreach ($categories as $category)
        {
            $this->template->assign_block_vars('category_filters', $category + ['SELECTED' => $category['KEY'] === $category_key]);
        }

        $summary_metrics = $this->build_summary_metrics($all_repos);

        $featured_title = trim((string) ($this->config['mundophpbb_githubportfolio_featured_title'] ?? ''));
        if ($featured_title === '')
        {
            $featured_title = $this->user->lang('GITHUBPORTFOLIO_FEATURED_TITLE_DEFAULT');
        }

        $last_sync_timestamp = $this->github_api->get_sync_state()['synced_at'];

        $this->template->assign_vars([
            'S_GITHUBPORTFOLIO_ASSETS'               => true,
            'S_HAS_REPOS'                            => !empty($visible_repos),
            'S_GP_SERVER_FILTERS'                   => $server_filters,
            'S_GP_FILTER_EMPTY'                     => !empty($all_repos) && $total_results === 0,
            'U_GP_SEARCH'                           => presentation::escape($form_action),
            'U_GP_CLEAR_FILTERS'                    => $clear_url,
            'GP_QUERY'                             => presentation::escape($query),
            'GP_SORT'                              => $sort,
            'GP_RESULTS_RANGE'                     => $total_results > 0
                ? $this->user->lang('GITHUBPORTFOLIO_RESULTS_RANGE', $start + 1, $start + count($visible_repos), $total_results)
                : '',
            'S_HAS_FEATURED_REPOS'                   => !empty($featured_repos),
            'S_HAS_REGULAR_REPOS'                    => !empty($regular_repos),
            'S_GITHUBPORTFOLIO_HAS_LANGUAGE_FILTERS' => !empty($language_filters),
            'GITHUBPORTFOLIO_USERNAME'               => presentation::escape(htmlspecialchars_decode($username, ENT_QUOTES)),
            'GITHUBPORTFOLIO_PROFILE_URL'            => $username !== '' ? 'https://github.com/' . rawurlencode($username) : '',
            'GITHUBPORTFOLIO_FEATURED_TITLE'         => $featured_title,
            'GITHUBPORTFOLIO_REPO_TOTAL'             => count($all_repos),
            'GITHUBPORTFOLIO_ALL_FEATURED_TOTAL'     => count($this->github_api->get_featured_repositories($all_repos)),
            'GITHUBPORTFOLIO_FEATURED_TOTAL'         => count($featured_repos),
            'GITHUBPORTFOLIO_REGULAR_TOTAL'          => count($regular_repos),
            'GITHUBPORTFOLIO_DISCUSSION_TOTAL'       => $summary_metrics['discussion_total'],
            'GITHUBPORTFOLIO_LANGUAGE_TOTAL'         => $summary_metrics['language_total'],
            'GITHUBPORTFOLIO_TOP_LANGUAGE'           => presentation::escape($summary_metrics['top_language']),
            'S_GITHUBPORTFOLIO_HAS_TOP_LANGUAGE'     => $summary_metrics['top_language'] !== '',
            'S_GITHUBPORTFOLIO_HAS_LAST_SYNC'        => $last_sync_timestamp > 0,
            'GITHUBPORTFOLIO_LAST_SYNC'              => $last_sync_timestamp > 0 ? $this->user->format_date($last_sync_timestamp) : '',
        ]);

        $page_title = $this->user->lang('GITHUBPORTFOLIO_PAGE_TITLE');

        return $this->helper->render('githubportfolio_page.html', $page_title);
    }

    protected function filter_catalog(array $repos, string $query, string $category, string $language, string $sort): array
    {
        $query = presentation::fold($query);
        $repos = array_values(array_filter($repos, function (array $repo) use ($query, $category, $language): bool
        {
            if (($category !== 'all' && ($repo['category_key'] ?? 'none') !== $category)
                || ($language !== 'all' && presentation::language_class((string) $repo['language']) !== $language))
            {
                return false;
            }

            $text = ($repo['display_title'] ?? $repo['name']) . ' ' . $repo['description'] . ' ' . $repo['name'];
            return $query === '' || str_contains(presentation::fold($text), $query);
        }));

        if ($sort !== 'default')
        {
            usort($repos, static function (array $a, array $b) use ($sort): int
            {
                $featured = (int) !empty($b['featured']) <=> (int) !empty($a['featured']);
                if ($featured !== 0)
                {
                    return $featured;
                }

                return match ($sort)
                {
                    'name' => strnatcasecmp(presentation::fold($a['display_title'] ?? $a['name']), presentation::fold($b['display_title'] ?? $b['name'])),
                    'updated' => strcmp($b['updated_at'], $a['updated_at']),
                    'stars' => (int) $b['stargazers_count'] <=> (int) $a['stargazers_count'],
                    default => 0,
                };
            });
        }

        return $repos;
    }


    protected function build_summary_metrics(array $repos): array
    {
        $discussion_total = 0;
        $language_counts = [];

        foreach ($repos as $repo)
        {
            if (!empty($repo['discussion_url']))
            {
                $discussion_total++;
            }

            $language = trim((string) ($repo['language'] ?? ''));
            if ($language === '')
            {
                continue;
            }

            if (!isset($language_counts[$language]))
            {
                $language_counts[$language] = 0;
            }

            $language_counts[$language]++;
        }

        $top_language = '';
        if (!empty($language_counts))
        {
            uksort($language_counts, 'strcasecmp');
            uasort($language_counts, static function (int $a, int $b): int
            {
                return $b <=> $a;
            });
            $top_language = (string) array_key_first($language_counts);
        }

        return [
            'discussion_total' => $discussion_total,
            'language_total'   => count($language_counts),
            'top_language'     => $top_language,
        ];
    }

    protected function build_language_filters(array $repos): array
    {
        $filters = [];

        foreach ($repos as $repo)
        {
            $language = trim((string) ($repo['language'] ?? ''));
            $key = presentation::language_class($language);
            $label = $language !== '' ? $language : $this->user->lang('GITHUBPORTFOLIO_FILTER_NO_LANGUAGE');

            if (!isset($filters[$key]))
            {
                $filters[$key] = [
                    'KEY'   => $key,
                    'LABEL' => presentation::escape($label),
                    'COUNT' => 0,
                ];
            }

            $filters[$key]['COUNT']++;
        }

        uasort($filters, static function (array $a, array $b): int
        {
            return strcasecmp((string) $a['LABEL'], (string) $b['LABEL']);
        });

        return array_values($filters);
    }

}
