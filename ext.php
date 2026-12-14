<?php
/**
 *
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace mundophpbb\githubportfolio;

class ext extends \phpbb\extension\base
{
    public const PHP_MIN = '8.1.0';
    public const PHPBB_MIN = '3.3.15';
    public const PHPBB_MAX = '3.4.0-dev';

    /**
     * Refuse activation on unsupported servers instead of failing with a fatal
     * error. The code uses PHP 8.1 syntax and functions such as array_is_list().
     * phpBB 3.3 shows the returned messages in the extension manager.
     */
    public function is_enableable()
    {
        $phpbb_version = (string) $this->container->get('config')['version'];
        $php_ok = phpbb_version_compare(PHP_VERSION, self::PHP_MIN, '>=');
        $phpbb_ok = phpbb_version_compare($phpbb_version, self::PHPBB_MIN, '>=')
            && phpbb_version_compare($phpbb_version, self::PHPBB_MAX, '<');

        if ($php_ok && $phpbb_ok)
        {
            return true;
        }

        $language = $this->container->get('language');
        $language->add_lang('common', 'mundophpbb/githubportfolio');
        $messages = [];
        if (!$php_ok)
        {
            $messages[] = $language->lang('GITHUBPORTFOLIO_REQUIRES_PHP', self::PHP_MIN, PHP_VERSION);
        }
        if (!$phpbb_ok)
        {
            $messages[] = $language->lang('GITHUBPORTFOLIO_REQUIRES_PHPBB', self::PHPBB_MIN, $phpbb_version);
        }

        return $messages;
    }
}
