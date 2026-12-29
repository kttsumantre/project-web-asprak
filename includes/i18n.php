<?php
declare(strict_types=1);

/**
 * Sistem i18n ringan (Bahasa Indonesia & English) berbasis session + cookie.
 */
function current_lang(): string
{
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], ['id', 'en'], true)) {
        return (string)$_SESSION['lang'];
    }
    if (!empty($_COOKIE['simlab_lang']) && in_array($_COOKIE['simlab_lang'], ['id', 'en'], true)) {
        $_SESSION['lang'] = (string)$_COOKIE['simlab_lang'];
        return (string)$_SESSION['lang'];
    }
    return 'id';
}

function set_lang(string $lang): void
{
    $clean = in_array($lang, ['id', 'en'], true) ? $lang : 'id';
    $_SESSION['lang'] = $clean;
    if (!headers_sent()) {
        setcookie('simlab_lang', $clean, [
            'expires' => time() + (30 * 86400),
            'path' => '/',
            'samesite' => 'Lax',
        ]);
    }
}

function load_translations(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $path = __DIR__ . '/../lang/' . $lang . '.php';
    if (is_file($path)) {
        $data = require $path;
        $cache[$lang] = is_array($data) ? $data : [];
    } else {
        $cache[$lang] = [];
    }
    return $cache[$lang];
}

function t(string $key, array $replace = []): string
{
    $lang = current_lang();
    $dict = load_translations($lang);
    $text = $dict[$key] ?? null;

    if ($text === null && $lang !== 'id') {
        $fallback = load_translations('id');
        $text = $fallback[$key] ?? $key;
    } elseif ($text === null) {
        $text = $key;
    }

    if ($replace) {
        foreach ($replace as $k => $v) {
            $text = str_replace('{' . $k . '}', (string)$v, $text);
        }
    }
    return $text;
}

function l(string $idText, string $enText): string
{
    return current_lang() === 'en' ? $enText : $idText;
}

function render_lang_switcher(): string
{
    $lang = current_lang();
    $idUrl = app_url('lang_switch.php?lang=id');
    $enUrl = app_url('lang_switch.php?lang=en');
    return '<div class="lang-switcher" role="group" aria-label="Language">'
        . '<a href="' . e($idUrl) . '" class="lang-btn ' . ($lang === 'id' ? 'active' : '') . '">ID</a>'
        . '<a href="' . e($enUrl) . '" class="lang-btn ' . ($lang === 'en' ? 'active' : '') . '">EN</a>'
        . '</div>';
}
