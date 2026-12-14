<?php
/**
 * GitHub Portfolio extension for phpBB.
 *
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\service;

/**
 * Follows the palette chosen in SE Appearance (mundophpbb/seappearance) on prosilver Special Edition
 * and its child styles. The extension is optional: without it, or on other styles, nothing is output.
 *
 * The portfolio draws every colour from its --gp-* variables, so the palette is applied by
 * overriding them; only the filled buttons and badges need their own rules, because their
 * white text is fixed in the stylesheet.
 */
class appearance_bridge
{
    /** @var \mundophpbb\seappearance\service\settings|null */
    protected $se_settings;

    public function set_se_settings(\mundophpbb\seappearance\service\settings $settings): void
    {
        $this->se_settings = $settings;
    }

    public function stylesheet(array $style): string
    {
        if ($this->se_settings === null || !$this->se_settings->is_target_style($style))
        {
            return '';
        }

        $values = $this->se_settings->read();
        if (empty($values['enabled']))
        {
            return '';
        }

        $vars = [];
        if ($values['surface'] !== '')
        {
            $vars['--gp-surface'] = $values['surface'];
        }
        if ($values['row'] !== '')
        {
            // Same tones SE Appearance uses for panels and alternating rows.
            $vars['--gp-panel'] = $this->mix($values['row'], 70, 'white');
            $vars['--gp-tint'] = $this->mix($values['row'], 45, 'white');
            $vars['--gp-tint-alt'] = $this->mix($values['row'], 80, 'white');
            $vars['--gp-tint-strong'] = $values['row'];
            $vars['--gp-line-soft'] = $this->mix($values['row'], 90, 'black');
        }
        if ($values['text'] !== '')
        {
            $vars['--gp-ink'] = $values['text'];
            $vars['--gp-heading'] = $values['text'];
            $vars['--gp-muted'] = $this->mix($values['text'], 70, 'white');
        }
        if ($values['link'] !== '')
        {
            $vars['--gp-link'] = $values['link'];
        }
        if ($values['category'] !== '')
        {
            // Section titles, stats and accents follow the category bar, as in the forum and the portal.
            $vars['--gp-accent'] = $values['category'];
            $vars['--gp-brand'] = $values['category'];
        }

        $rules = [];
        if ($vars)
        {
            $declarations = [];
            foreach ($vars as $name => $value)
            {
                $declarations[] = $name . ': ' . $value . ';';
            }
            $rules[] = '#phpbb .githubportfolio-page, #phpbb .forumportal-section--githubportfolio { ' . implode(' ', $declarations) . ' }';
        }

        // Filled elements: category background with the category text colour, like the portal buttons.
        $filled = '#phpbb :is(.githubportfolio-page, .forumportal-section--githubportfolio) '
            . ':is(.githubportfolio-button--primary, .githubportfolio-button--primary:is(:hover, :focus, :active, :link, :visited), '
            . '.githubportfolio-filter-pill.is-active, .githubportfolio-badge--accent, .githubportfolio-initial)';
        if ($values['category'] !== '')
        {
            $rules[] = $filled . ' { border-color: ' . $values['category'] . '; background: ' . $values['category'] . '; }';
        }
        if ($values['category_text'] !== '')
        {
            $rules[] = $filled . ' { color: ' . $values['category_text'] . '; }';
        }

        return implode("\n", $rules);
    }

    protected function mix(string $color, int $percent, string $with): string
    {
        return 'color-mix(in srgb, ' . $color . ' ' . $percent . '%, ' . $with . ')';
    }
}
