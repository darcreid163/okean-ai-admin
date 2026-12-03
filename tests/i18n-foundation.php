<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
$loadedDomain = null;
$loadedPath = null;

function plugin_basename(string $file): string {
    return 'okean-ai-admin/okean-ai-admin.php';
}
function load_plugin_textdomain(string $domain, bool $deprecated = false, string $plugin_rel_path = ''): bool {
    global $loadedDomain, $loadedPath;
    $loadedDomain = $domain;
    $loadedPath = $plugin_rel_path;
    return true;
}
function determine_locale(): string { return 'kk_KZ'; }
function apply_filters(string $hook, $value) { return $value; }

require_once dirname(__DIR__) . '/includes/class-oai-i18n.php';

$checks = array(
    'text domain is stable' => OAI_I18n::TEXT_DOMAIN === 'okean-ai-admin',
    'Russian locale is registered' => isset(OAI_I18n::active_locales()['ru_RU']),
    'English locale is registered' => isset(OAI_I18n::active_locales()['en_US']),
    'Kazakh locale is registered' => isset(OAI_I18n::active_locales()['kk']),
    'Kazakh regional alias normalizes to WordPress locale' => OAI_I18n::normalize_locale('kk_KZ') === 'kk',
    'current request locale follows WordPress locale' => OAI_I18n::current_locale() === 'kk',
    'future CIS locales are reserved' => count(array_intersect(
        array('be_BY', 'uz_UZ', 'ky', 'tg', 'tk', 'az', 'hy', 'ro_MD'),
        array_keys(OAI_I18n::future_locales())
    )) === 8,
    'future locale list is not advertised as active' => !isset(OAI_I18n::active_locales()['uz_UZ']),
    'textdomain loads from plugin languages directory' => OAI_I18n::load_textdomain() === true
        && $loadedDomain === 'okean-ai-admin'
        && $loadedPath === 'okean-ai-admin/languages',
);

$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
