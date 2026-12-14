<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
namespace mundophpbb\githubportfolio\service;

use phpbb\config\config;

class project_details
{
    protected config $config;
    protected preferences $preferences;
    protected ?string $decoded_raw = null;
    protected ?array $decoded_accounts = null;

    public function __construct(config $config, preferences $preferences)
    {
        $this->config = $config;
        $this->preferences = $preferences;
    }

    protected function accounts(bool $strict = false): array
    {
        $raw = $this->preferences->get('project_details');
        if ($raw === $this->decoded_raw && $this->decoded_accounts !== null)
        {
            return $this->decoded_accounts;
        }
        $decoded = json_decode($raw === '' ? '{}' : $raw, true);
        $valid = is_array($decoded);
        if ($valid)
        {
            foreach ($decoded as $projects)
            {
                if (!is_array($projects))
                {
                    $valid = false;
                    break;
                }
                foreach ($projects as $fields)
                {
                    if (!is_array($fields))
                    {
                        $valid = false;
                        break 2;
                    }
                }
            }
        }
        if (!$valid)
        {
            if ($strict)
            {
                throw new \InvalidArgumentException('details');
            }
            return [];
        }
        $this->decoded_raw = $raw;
        $this->decoded_accounts = $decoded;
        return $decoded;
    }

    protected function account(): string
    {
        return strtolower(trim((string) ($this->config['mundophpbb_githubportfolio_username'] ?? '')));
    }

    public function fields(string $name): array
    {
        $all = $this->accounts();
        $fields = $all[$this->account()][strtolower($name)] ?? [];
        $download = $fields['download_item_id'] ?? 0;
        $download = (is_int($download) || (is_string($download) && ctype_digit($download)))
            && (int) $download > 0 && (int) $download <= 2147483647 ? (int) $download : 0;
        return [
            'title' => is_string($fields['title'] ?? null) ? $fields['title'] : '',
            'description' => is_string($fields['description'] ?? null) ? $fields['description'] : '',
            'category' => is_string($fields['category'] ?? null) ? $fields['category'] : '',
            'download_item_id' => $download,
            'image_url' => is_string($fields['image_url'] ?? null) && self::valid_media_url($fields['image_url'], true) ? $fields['image_url'] : '',
            'demo_url' => is_string($fields['demo_url'] ?? null) && self::valid_media_url($fields['demo_url'], false) ? $fields['demo_url'] : '',
        ];
    }

    public static function download_id(string $value): int
    {
        $value = trim($value);
        if ($value === '')
        {
            return 0;
        }
        if (!ctype_digit($value) || strlen($value) > 10 || (int) $value > 2147483647)
        {
            throw new \InvalidArgumentException('download');
        }
        return (int) $value;
    }

    public static function valid_media_url(string $url, bool $image): bool
    {
        if ($url === '')
        {
            return true;
        }
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url))
        {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts) && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['scheme'] ?? ''), $image ? ['https'] : ['http', 'https'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    public static function category_key(string $label): string
    {
        return $label === '' ? 'none' : 'cat-' . hash('sha256', $label);
    }

    public function categories(): array
    {
        $all = $this->accounts();
        $categories = [];
        $projects = $all[$this->account()] ?? [];
        foreach ((is_array($projects) ? $projects : []) as $fields)
        {
            if (is_array($fields) && is_string($fields['category'] ?? null) && $fields['category'] !== '')
            {
                $categories[$fields['category']] = $fields['category'];
            }
        }
        natcasesort($categories);
        return array_values($categories);
    }

    /** Overlay local presentation without changing repository identity or cached API data. */
    public function apply(array $repos): array
    {
        foreach ($repos as &$repo)
        {
            $fields = $this->fields((string) $repo['name']);
            $repo['display_title'] = $fields['title'] !== '' ? $fields['title'] : (string) $repo['name'];
            $repo['has_custom_title'] = $fields['title'] !== '';
            if ($fields['description'] !== '')
            {
                $repo['description'] = $fields['description'];
            }
            $repo['category'] = $fields['category'];
            $repo['category_key'] = self::category_key($fields['category']);
            $repo['image_url'] = $fields['image_url'];
            $repo['demo_url'] = $fields['demo_url'];
            $repo['download_item_id'] = $fields['download_item_id'];
        }
        unset($repo);
        return $repos;
    }

    protected function clean(string $value, int $limit, bool $single_line): string
    {
        // phpBB request values are escaped; retain plain text until the render boundary.
        $value = trim(htmlspecialchars_decode($value, ENT_QUOTES));
        if (!preg_match('//u', $value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value))
        {
            throw new \InvalidArgumentException('details');
        }
        if ($single_line)
        {
            $value = preg_replace('/\s+/u', ' ', $value);
        }
        if (preg_match_all('/./us', $value) > $limit)
        {
            throw new \InvalidArgumentException('details');
        }
        return $value;
    }

    /** Only listed snapshot rows may change; other pages, absent projects and accounts survive. */
    public function changes(array $rows, array $titles, array $descriptions, array $categories, ?array $images = null, ?array $demos = null, ?array $downloads = null): string
    {
        $all = $this->accounts(true);
        $account = $this->account();
        foreach ($rows as $row)
        {
            $id = $row['ID'];
            if (!array_key_exists($id, $titles) || !array_key_exists($id, $descriptions) || !array_key_exists($id, $categories))
            {
                throw new \InvalidArgumentException('incomplete');
            }
            if (($images !== null || $demos !== null)
                && (!array_key_exists($id, $images ?? []) || !array_key_exists($id, $demos ?? [])))
            {
                throw new \InvalidArgumentException('incomplete');
            }
            if ($downloads !== null && !array_key_exists($id, $downloads))
            {
                throw new \InvalidArgumentException('incomplete');
            }
            $existing = $this->fields($row['NAME']);
            $image = $images === null ? $existing['image_url'] : trim(htmlspecialchars_decode((string) $images[$id], ENT_QUOTES));
            $demo = $demos === null ? $existing['demo_url'] : trim(htmlspecialchars_decode((string) $demos[$id], ENT_QUOTES));
            if (!self::valid_media_url($image, true) || !self::valid_media_url($demo, false))
            {
                throw new \InvalidArgumentException('media');
            }
            $fields = [
                'download_item_id' => $downloads === null ? $existing['download_item_id'] : self::download_id((string) $downloads[$id]),
                'image_url' => $image,
                'demo_url' => $demo,
                'title' => $this->clean((string) $titles[$id], 160, true),
                'description' => $this->clean((string) $descriptions[$id], 1200, false),
                'category' => $this->clean((string) $categories[$id], 80, true),
            ];
            $name = strtolower($row['NAME']);
            if (!array_filter($fields, static fn($value): bool => $value !== '' && $value !== 0))
            {
                unset($all[$account][$name]);
            }
            else
            {
                $all[$account][$name] = $fields;
            }
        }
        $json = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > 60000)
        {
            throw new \InvalidArgumentException('details_length');
        }
        return $json;
    }
}
