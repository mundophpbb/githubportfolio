<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
namespace mundophpbb\githubportfolio\service;

use phpbb\user;

class presentation
{
    /** Use phpBB's UTF-8 helper and escape both quote types at the render boundary. */
    public static function escape(string $value): string
    {
        return str_replace("'", '&#039;', utf8_htmlspecialchars($value));
    }

    /**
     * Comparable search text: NFD, combining marks removed, lower case, NFC.
     * "Relatório" and "relatorio" (typed in NFC or NFD) produce the same key.
     */
    public static function fold(string $value): string
    {
        $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
        if ($decomposed === false)
        {
            return utf8_strtolower($value);
        }
        $stripped = preg_replace('/\p{Mn}+/u', '', $decomposed);
        $folded = utf8_strtolower(is_string($stripped) ? $stripped : $decomposed);
        $composed = \Normalizer::normalize($folded, \Normalizer::FORM_C);

        return is_string($composed) ? $composed : $folded;
    }

    public static function language_class(string $language): string
    {
        $language = strtolower(trim($language));
        if ($language === '')
        {
            return 'generic';
        }

        if ($language === 'c++')
        {
            return 'cpp';
        }
        if ($language === 'c#')
        {
            return 'csharp';
        }

        $language = trim((string) preg_replace('/[^a-z0-9]+/', '-', $language), '-');

        return $language !== '' ? $language : 'generic';
    }

    /** One card definition for the public page and the portal block. */
    public static function template_row(array $repo, user $user): array
    {
        $updated_at = !empty($repo['updated_at']) ? strtotime($repo['updated_at']) : false;
        $title = (string) ($repo['display_title'] ?? $repo['name'] ?? '');
        $version = (string) ($repo['composer_version'] ?? '');
        $download_version = (string) ($repo['download_version'] ?? '');

        return [
            'TITLE'             => self::escape($title),
            'DOWNLOAD_URL'      => self::escape((string) ($repo['download_url'] ?? '')),
            'VERSION'           => self::escape($version),
            'DOWNLOAD_VERSION'  => self::escape($download_version),
            // "v1.2.0" and "1.2.0" are the same release: one badge is enough.
            'DOWNLOAD_VERSION_DIFFERS' => $download_version !== '' && ltrim(strtolower(trim($download_version)), 'v') !== ltrim(strtolower($version), 'v'),
            'IMAGE_URL'         => self::escape((string) ($repo['image_url'] ?? '')),
            'DEMO_URL'          => self::escape((string) ($repo['demo_url'] ?? '')),
            'HAS_CUSTOM_TITLE'  => !empty($repo['has_custom_title']),
            'CATEGORY'          => self::escape((string) ($repo['category'] ?? '')),
            'CATEGORY_KEY'      => $repo['category_key'] ?? 'none',
            'UPDATED_TIMESTAMP' => $updated_at ?: 0,
            'NAME'              => self::escape((string) ($repo['name'] ?? '')),
            'URL'               => self::escape((string) ($repo['html_url'] ?? '')),
            'DESCRIPTION'       => self::escape((string) ($repo['description'] ?? '')),
            'LANGUAGE'          => self::escape((string) ($repo['language'] ?? '')),
            'LANGUAGE_CLASS'    => self::language_class((string) ($repo['language'] ?? '')),
            'STARS'             => (int) ($repo['stargazers_count'] ?? 0),
            'UPDATED_AT'        => $updated_at ? $user->format_date($updated_at) : '',
            'IS_FORK'           => !empty($repo['fork']),
            'IS_ARCHIVED'       => !empty($repo['archived']),
            'DISCUSSION_URL'    => self::escape((string) ($repo['discussion_url'] ?? '')),
            'HAS_DISCUSSION'    => !empty($repo['discussion_url']),
            'IS_FEATURED'       => !empty($repo['featured']),
        ];
    }
}
