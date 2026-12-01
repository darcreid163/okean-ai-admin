<?php
/**
 * WordPress-native internationalization foundation for WP AI Admin.
 *
 * The plugin follows the active WordPress user/admin locale. Translation
 * catalogues are loaded through the standard WordPress gettext mechanism.
 * Machine-facing MCP tool names, schemas, identifiers and API values remain
 * locale-neutral and must never be translated.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class OAI_I18n {
    public const TEXT_DOMAIN = 'okean-ai-admin';

    /**
     * Locales with first-class translation support planned for the initial
     * language set. WordPress locale identifiers are used as canonical keys.
     */
    public static function active_locales(): array {
        return array(
            'ru_RU' => 'Русский',
            'en_US' => 'English',
            'kk'    => 'Қазақша',
        );
    }

    /**
     * Future-ready locale registry for additional CIS/regional language packs.
     * These entries are planned only; they do not claim that translations exist.
     */
    public static function future_locales(): array {
        return array(
            'be_BY' => 'Беларуская',
            'uz_UZ' => 'Oʻzbekcha',
            'ky'    => 'Кыргызча',
            'tg'    => 'Тоҷикӣ',
            'tk'    => 'Türkmençe',
            'az'    => 'Azərbaycanca',
            'hy'    => 'Հայերեն',
            'ro_MD' => 'Română (Moldova)',
        );
    }

    /**
     * Normalize common regional aliases without changing the site's locale.
     */
    public static function normalize_locale(string $locale): string {
        $locale = str_replace('-', '_', trim($locale));
        $aliases = array(
            'kk_KZ' => 'kk',
            'ky_KG' => 'ky',
            'tg_TJ' => 'tg',
            'tk_TM' => 'tk',
            'az_AZ' => 'az',
            'hy_AM' => 'hy',
        );

        return $aliases[$locale] ?? $locale;
    }

    /**
     * Resolve the locale WordPress selected for this request.
     *
     * determine_locale() respects the current administrator's profile locale
     * in wp-admin and the site locale where appropriate on front-end requests.
     * The filter is intentionally namespaced for future per-user overrides.
     */
    public static function current_locale(): string {
        $locale = function_exists('determine_locale')
            ? determine_locale()
            : (function_exists('get_locale') ? get_locale() : 'en_US');

        if (function_exists('apply_filters')) {
            $locale = apply_filters('oai_i18n_locale', $locale);
        }

        if (!is_string($locale) || !preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D', $locale)) {
            return 'en_US';
        }

        return self::normalize_locale($locale);
    }

    /**
     * Load the plugin's standard .mo catalogue from its languages directory.
     * WordPress remains responsible for locale selection and fallback.
     */
    public static function load_textdomain(): bool {
        if (!function_exists('load_plugin_textdomain') || !function_exists('plugin_basename')) {
            return false;
        }

        $plugin_file = defined('OAI_DIR')
            ? OAI_DIR . 'okean-ai-admin.php'
            : dirname(__DIR__) . '/okean-ai-admin.php';

        $relative_path = dirname(plugin_basename($plugin_file)) . '/languages';

        return (bool) load_plugin_textdomain(self::TEXT_DOMAIN, false, $relative_path);
    }
}
