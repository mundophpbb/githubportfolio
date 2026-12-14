<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio\service;

/** GitHub REST client for the public repository list: pagination, time budget and rate limits. */
class github_client
{
    protected string $last_error = '';
    protected int $request_timeout = 12;
    protected int $rate_retry_at = 0;
    protected ?bool $has_next_page = null;
    protected bool $not_modified = false;
    protected string $response_etag = '';
    protected array $validators = [];
    protected bool $unchanged = false;

    /** Error code of the last failed fetch: auth, rate, not_found, network, timeout, http, response or limit. */
    public function last_error(): string
    {
        return $this->last_error;
    }

    /** Earliest retry time reported by GitHub for the last fetch, or 0. */
    public function retry_at(): int
    {
        return $this->rate_retry_at;
    }

    /** Page validators from the last successful fetch, to pass back as $previous next time. */
    public function validators(): array
    {
        return $this->validators;
    }

    /** True when every page of the last successful fetch answered 304 Not Modified. */
    public function unchanged(): bool
    {
        return $this->unchanged;
    }

    /** Validators belong to one credential: GitHub issues different ETags per token. */
    public static function token_key(string $token): string
    {
        return $token === '' ? '' : hash('sha256', $token);
    }

    /**
     * Download every public repository of the account, or null on any failure.
     * Never publish a partially downloaded catalog as a successful synchronization.
     *
     * $previous is the last successful result: ['validators' => validators(), 'repositories' => list].
     * Pages are requested with If-None-Match; a 304 page is rebuilt from the previous list.
     * GitHub does not count an authenticated 304 against the primary rate limit.
     */
    public function fetch_repositories(string $username, string $token, array $previous = []): ?array
    {
        $headers = [
            'User-Agent: phpBB-GitHubPortfolio',
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        if ($token !== '')
        {
            if (preg_match('/[\x00-\x20\x7f]/', $token))
            {
                $this->last_error = 'auth';
                return null;
            }
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $this->last_error = '';
        $this->rate_retry_at = 0;
        $this->validators = [];
        $this->unchanged = false;

        $token_key = self::token_key($token);
        $old = $previous['validators'] ?? [];
        $old_pages = is_array($old) && ($old['token_key'] ?? null) === $token_key && is_array($old['pages'] ?? null) ? array_values($old['pages']) : [];
        $old_repos = [];
        foreach ((array) ($previous['repositories'] ?? []) as $repo)
        {
            if (is_array($repo) && isset($repo['name']))
            {
                $old_repos[strtolower((string) $repo['name'])] = $repo;
            }
        }

        $repos = [];
        $pages = [];
        $all_not_modified = true;
        $deadline = microtime(true) + 20;
        for ($page = 1; $page <= 20; $page++)
        {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 1)
            {
                $this->last_error = 'timeout';
                return null;
            }
            $this->request_timeout = min(12, $remaining);
            $url = 'https://api.github.com/users/' . rawurlencode($username)
                . '/repos?sort=full_name&direction=asc&per_page=100&page=' . $page;
            $known = $old_pages[$page - 1] ?? null;
            $cached = is_array($known) && self::valid_etag((string) ($known['etag'] ?? '')) ? $this->page_from($known, $old_repos) : null;
            $this->has_next_page = null;
            $response = $this->http_get($url, $cached !== null ? array_merge($headers, ['If-None-Match: ' . $known['etag']]) : $headers);
            if ($response === null)
            {
                return null;
            }

            if ($this->not_modified)
            {
                if ($cached === null)
                {
                    // 304 without a condition we sent: the response cannot be trusted.
                    $this->last_error = 'response';
                    return null;
                }
                foreach ($cached as $key => $repo)
                {
                    $repos[$key] = $repo;
                }
                $pages[] = $known;
                if ($page >= count($old_pages))
                {
                    return $this->finish($repos, $pages, $token_key, $all_not_modified);
                }
                continue;
            }

            $all_not_modified = false;
            $decoded = json_decode($response, true);
            if (!str_starts_with(ltrim($response), '[') || !is_array($decoded) || !array_is_list($decoded))
            {
                $this->last_error = 'response';
                return null;
            }
            $names = [];
            foreach ($decoded as $repo)
            {
                if (!is_array($repo) || empty($repo['name']) || empty($repo['html_url']) || !empty($repo['private'])
                    || !preg_match('#^https://github\.com/[^/]+/[^/?\s]+$#D', (string) $repo['html_url']))
                {
                    $this->last_error = 'response';
                    return null;
                }
                $key = strtolower((string) $repo['name']);
                $names[] = $key;
                $repos[$key] = [
                    'name' => (string) $repo['name'],
                    'html_url' => (string) $repo['html_url'],
                    'description' => trim((string) ($repo['description'] ?? '')),
                    'language' => (string) ($repo['language'] ?? ''),
                    'stargazers_count' => (int) ($repo['stargazers_count'] ?? 0),
                    'updated_at' => (string) ($repo['updated_at'] ?? ''),
                    'pushed_at' => (string) ($repo['pushed_at'] ?? ''),
                    'fork' => !empty($repo['fork']),
                    'archived' => !empty($repo['archived']),
                    'discussion_url' => '',
                    'featured' => false,
                ];
            }
            $pages[] = ['etag' => self::valid_etag($this->response_etag) ? $this->response_etag : '', 'names' => $names];
            if ($this->has_next_page === false || ($this->has_next_page === null && count($decoded) < 100))
            {
                return $this->finish($repos, $pages, $token_key, false);
            }
        }
        $this->last_error = 'limit';
        return null;
    }

    protected function finish(array $repos, array $pages, string $token_key, bool $unchanged): array
    {
        $this->validators = ['token_key' => $token_key, 'pages' => $pages];
        $this->unchanged = $unchanged;

        return array_values($repos);
    }

    /**
     * Add 'composer_version' (the "version" of composer.json on the default branch) to each project.
     *
     * A file is requested only when the project was pushed since its last check
     * ('composer_checked' holds that push time), so an unchanged catalog costs no request.
     * Files come from raw.githubusercontent.com: no API quota and no token is sent.
     * Whatever cannot be read within $budget seconds keeps its known version and is retried
     * on the next synchronization.
     */
    public function add_composer_versions(array $repos, array $previous = [], float $budget = 8.0): array
    {
        $old = [];
        foreach ($previous as $repo)
        {
            if (is_array($repo) && isset($repo['name']))
            {
                $old[strtolower((string) $repo['name'])] = $repo;
            }
        }

        $urls = [];
        foreach ($repos as $index => &$repo)
        {
            $pushed = (string) ($repo['pushed_at'] ?? '');
            $known = $old[strtolower((string) $repo['name'])] ?? [];
            if (!isset($repo['composer_checked']) && isset($known['composer_checked']) && $known['composer_checked'] === $pushed)
            {
                $repo['composer_checked'] = $pushed;
            }
            $repo['composer_version'] = (string) ($repo['composer_version'] ?? $known['composer_version'] ?? '');
            if (($repo['composer_checked'] ?? null) !== $pushed
                && preg_match('#^https://github\.com/([^/]+/[^/?\s]+)$#D', (string) $repo['html_url'], $match))
            {
                $urls[$index] = 'https://raw.githubusercontent.com/' . $match[1] . '/HEAD/composer.json';
            }
        }
        unset($repo);

        foreach ($urls ? $this->fetch_files($urls, microtime(true) + $budget) : [] as $index => $file)
        {
            $status = (int) ($file['status'] ?? 0);
            if ($status !== 200 && $status !== 404)
            {
                continue;
            }
            $repos[$index]['composer_version'] = $status === 200 ? self::composer_version((string) ($file['body'] ?? '')) : '';
            // The raw host caches files for five minutes: recheck a project pushed moments ago.
            $pushed = (string) ($repos[$index]['pushed_at'] ?? '');
            $pushed_time = $pushed !== '' ? strtotime($pushed) : false;
            if ($pushed_time === false || time() - $pushed_time > 600)
            {
                $repos[$index]['composer_checked'] = $pushed;
            }
        }

        return $repos;
    }

    /** The "version" member of a composer.json document, or '' when absent or not a version number. */
    public static function composer_version(string $json): string
    {
        $data = strlen($json) <= 262144 ? json_decode($json, true) : null;
        $version = is_array($data) && is_string($data['version'] ?? null) ? trim($data['version']) : '';

        return preg_match('/^v?\d[0-9A-Za-z.+_-]{0,39}$/D', $version) ? $version : '';
    }

    /**
     * Download small public files, eight at a time, until $deadline.
     * Returns [key => ['status' => int, 'body' => string]] for the answered requests only.
     */
    protected function fetch_files(array $urls, float $deadline): array
    {
        $files = [];
        $headers = ['User-Agent: phpBB-GitHubPortfolio'];
        if (!function_exists('curl_multi_init'))
        {
            foreach ($urls as $key => $url)
            {
                $remaining = (int) floor($deadline - microtime(true));
                if ($remaining < 1)
                {
                    break;
                }
                $context = stream_context_create([
                    'http' => ['method' => 'GET', 'header' => implode("\r\n", $headers), 'timeout' => min(6, $remaining),
                        'ignore_errors' => true, 'follow_location' => 0],
                    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
                ]);
                $body = @file_get_contents($url, false, $context, 0, 262145);
                $lines = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
                $status = 0;
                foreach ($lines as $line)
                {
                    if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match))
                    {
                        $status = (int) $match[1];
                    }
                }
                if ($status > 0)
                {
                    $files[$key] = ['status' => $status, 'body' => is_string($body) ? $body : ''];
                }
                unset($http_response_header);
            }

            return $files;
        }

        $multi = curl_multi_init();
        foreach (array_chunk($urls, 8, true) as $chunk)
        {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 1)
            {
                break;
            }
            $handles = [];
            foreach ($chunk as $key => $url)
            {
                $ch = curl_init($url);
                if ($ch === false)
                {
                    continue;
                }
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_ENCODING => '',
                    CURLOPT_TIMEOUT => min(6, $remaining),
                    CURLOPT_CONNECTTIMEOUT => min(5, $remaining),
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_MAXFILESIZE => 262144,
                ]);
                curl_multi_add_handle($multi, $ch);
                $handles[$key] = $ch;
            }
            do
            {
                $state = curl_multi_exec($multi, $running);
                if ($running && curl_multi_select($multi, 1.0) === -1)
                {
                    usleep(20000);
                }
            }
            while ($running && $state === CURLM_OK);
            foreach ($handles as $key => $ch)
            {
                $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($status > 0 && curl_errno($ch) === 0)
                {
                    $files[$key] = ['status' => $status, 'body' => (string) curl_multi_getcontent($ch)];
                }
                curl_multi_remove_handle($multi, $ch);
            }
        }
        curl_multi_close($multi);

        return $files;
    }

    /** Rebuild a page from the previous catalog, or null when any of its projects is missing. */
    protected function page_from(array $known, array $old_repos): ?array
    {
        $page = [];
        foreach ((array) ($known['names'] ?? []) as $key)
        {
            if (!is_string($key) || !isset($old_repos[$key]))
            {
                return null;
            }
            $page[$key] = $old_repos[$key];
        }

        return $page;
    }

    /** Strong or weak entity tag, printable ASCII only, so it can be sent back as a header. */
    public static function valid_etag(string $etag): bool
    {
        return strlen($etag) <= 200 && preg_match('#^(?:W/)?"[\x21\x23-\x7e]*"$#D', $etag) === 1;
    }

    protected function http_get(string $url, array $headers): ?string
    {
        $this->not_modified = false;
        $this->response_etag = '';
        $status = 0;
        $response_headers = [];
        if (function_exists('curl_init'))
        {
            $ch = curl_init($url);
            if ($ch === false)
            {
                $this->last_error = 'network';
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_TIMEOUT => $this->request_timeout,
                CURLOPT_CONNECTTIMEOUT => min(8, $this->request_timeout),
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$response_headers): int
                {
                    $response_headers[] = $header;
                    return strlen($header);
                },
            ]);
            $result = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $timed_out = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT;
            unset($ch);
            if ($status === 0 || $timed_out)
            {
                $this->last_error = $timed_out ? 'timeout' : 'network';
                return null;
            }
        }
        else
        {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => implode("\r\n", $headers),
                    'timeout' => $this->request_timeout,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                ],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            if (function_exists('http_clear_last_response_headers'))
            {
                http_clear_last_response_headers();
            }
            $result = @file_get_contents($url, false, $context, 0, 8388608);
            $response_headers = function_exists('http_get_last_response_headers') ?
                (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        }

        $parsed = [];
        foreach ($response_headers as $header)
        {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match))
            {
                $status = (int) $match[1];
                $parsed = [];
                continue;
            }

            if (str_contains($header, ':'))
            {
                [$name, $value] = explode(':', $header, 2);
                $name = strtolower(trim($name));
                $parsed[$name] = isset($parsed[$name]) ? $parsed[$name] . ', ' . trim($value) : trim($value);
            }
        }

        if ($status === 200 && is_string($result))
        {
            $this->has_next_page = preg_match('/;\s*rel="next"/i', $parsed['link'] ?? '') === 1;
            $this->response_etag = trim($parsed['etag'] ?? '');
            return $result;
        }

        if ($status === 304)
        {
            $this->not_modified = true;
            return '';
        }

        $rate_exhausted = ($parsed['x-ratelimit-remaining'] ?? '') === '0';
        $rate_message = is_string($result) && stripos($result, 'rate limit') !== false;
        if ($status === 429 || ($status === 403 && ($rate_exhausted || isset($parsed['retry-after']) || $rate_message)))
        {
            $this->rate_retry_at = time() + max(120, (int) ($parsed['retry-after'] ?? 0));
            if ($rate_exhausted)
            {
                $this->rate_retry_at = max($this->rate_retry_at, (int) ($parsed['x-ratelimit-reset'] ?? 0));
            }
        }

        $this->last_error = match ($status)
        {
            401 => 'auth',
            403, 429 => 'rate',
            404 => 'not_found',
            0 => 'network',
            default => 'http',
        };
        return null;
    }
}
