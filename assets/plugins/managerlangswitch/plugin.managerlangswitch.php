<?php
/**
 * ManagerLangSwitch 1.1.5 for Evolution CMS 1.4.x, 3.1.x and 3.5.x
 *
 * Adds a dropdown to the manager menu bar that switches the manager language
 * of the current user in one click. The choice is stored as the user's own
 * "manager_language" setting (the same one the user profile edits), so other
 * users and the system language are left untouched.
 *
 * Events:
 *   OnBeforeManagerPageInit  saves the choice before the user settings are read
 *   OnManagerPageInit        same, fallback
 *   OnManagerTopPrerender    dropdown in the top bar (position = topbar) and the CSS
 *   OnManagerMenuPrerender   dropdown in the main menu (position = mainmenu)
 *
 * Written for PHP 5.6+ so that it runs on 1.4.x too.
 *
 * @author  Nicola Lambathakis
 * @license GPL
 */

if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    return;
}

if (function_exists('evo')) {
    $evo = evo();
} elseif (isset($modx) && is_object($modx)) {
    $evo = $modx;
} else {
    $evo = $GLOBALS['modx'];
}
$eventName = $evo->event->name;

/* ---------------------------------------------------------------------------
 * Configuration
 * ------------------------------------------------------------------------- */
$mlsPosition    = (isset($position) && $position === 'mainmenu') ? 'mainmenu' : 'topbar';
$mlsLabel       = (isset($label) && in_array($label, array('name', 'code', 'both'), true)) ? $label : 'both';
$mlsShowDefault = !isset($showDefault) || $showDefault !== 'no';
$mlsLangsParam  = isset($languages) ? (string)$languages : '';
$mlsMenuIndex   = (isset($menuIndex) && is_numeric($menuIndex)) ? (int)$menuIndex : 90;

$mlsUserId = isset($_SESSION['mgrInternalKey']) ? (int)$_SESSION['mgrInternalKey'] : 0;
if ($mlsUserId <= 0) {
    return;
}

/* ---------------------------------------------------------------------------
 * Installed languages
 *   3.x:  core/lang/<code>/global.php         (it, en, de...)
 *   1.4:  manager/includes/lang/<name>.inc.php (italian, english...)
 * ------------------------------------------------------------------------- */
$mlsInstalled = array();
$mlsCorePath = defined('EVO_CORE_PATH') ? EVO_CORE_PATH : (defined('MODX_BASE_PATH') ? MODX_BASE_PATH . 'core/' : '');
$mlsNewLangPath = rtrim($mlsCorePath, '/\\') . '/lang/';
$mlsOldLangPath = defined('MODX_MANAGER_PATH') ? rtrim(MODX_MANAGER_PATH, '/\\') . '/includes/lang/' : '';

if ($mlsCorePath !== '' && is_file($mlsNewLangPath . 'en/global.php')) {
    $mlsLegacy = false;
    foreach (scandir($mlsNewLangPath) ?: array() as $entry) {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $entry) && is_file($mlsNewLangPath . $entry . '/global.php')) {
            $mlsInstalled[] = $entry;
        }
    }
} elseif ($mlsOldLangPath !== '' && is_dir($mlsOldLangPath)) {
    $mlsLegacy = true;
    foreach (scandir($mlsOldLangPath) ?: array() as $entry) {
        if (preg_match('/^([A-Za-z0-9_-]+)\.inc\.php$/', $entry, $m)) {
            $mlsInstalled[] = $m[1];
        }
    }
} else {
    return;
}
sort($mlsInstalled, SORT_STRING);

// Optional whitelist, in the order given.
$mlsWanted = array_values(array_filter(array_map('trim', explode(',', $mlsLangsParam)), 'strlen'));
$mlsLangs = $mlsWanted ? array_values(array_intersect($mlsWanted, $mlsInstalled)) : array();
// No usable code in the list (empty, mistyped, or a broken configuration): offer every installed language.
if (!$mlsLangs) {
    $mlsLangs = $mlsInstalled;
}

/* ---------------------------------------------------------------------------
 * Storage of the user's own setting (Eloquent on 3.x, DBAPI on 1.4)
 * ------------------------------------------------------------------------- */
$mlsModel = '\\EvolutionCMS\\Models\\UserSetting';
$mlsUseModel = class_exists($mlsModel);

$mlsGetOwn = function () use ($evo, $mlsModel, $mlsUseModel, $mlsUserId) {
    if ($mlsUseModel) {
        $value = $mlsModel::query()->where('user', $mlsUserId)->where('setting_name', 'manager_language')->value('setting_value');
        return $value === null ? null : (string)$value;
    }
    $rs = $evo->db->select('setting_value', $evo->getFullTableName('user_settings'),
        "user='" . $mlsUserId . "' AND setting_name='manager_language'");
    $value = $evo->db->getValue($rs);
    return ($value === false || $value === null) ? null : (string)$value;
};

$mlsSetOwn = function ($value) use ($evo, $mlsModel, $mlsUseModel, $mlsUserId, $mlsGetOwn) {
    $exists = $mlsGetOwn() !== null;
    if ($mlsUseModel) {
        $query = $mlsModel::query()->where('user', $mlsUserId)->where('setting_name', 'manager_language');
        if ($value === null) {
            $query->delete();
        } elseif ($exists) {
            $query->update(array('setting_value' => $value));
        } else {
            $mlsModel::query()->insert(array('user' => $mlsUserId, 'setting_name' => 'manager_language', 'setting_value' => $value));
        }
        return;
    }
    $table = $evo->getFullTableName('user_settings');
    $where = "user='" . $mlsUserId . "' AND setting_name='manager_language'";
    if ($value === null) {
        $evo->db->delete($table, $where);
    } elseif ($exists) {
        $evo->db->update(array('setting_value' => $evo->db->escape($value)), $table, $where);
    } else {
        $evo->db->insert(array('user' => $mlsUserId, 'setting_name' => 'manager_language', 'setting_value' => $evo->db->escape($value)), $table);
    }
};

// Own token: the same on every version, and independent of the core CSRF handling.
if (empty($_SESSION['mls_token']) || !is_string($_SESSION['mls_token'])) {
    $_SESSION['mls_token'] = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid(mt_rand(), true));
}
$mlsToken = $_SESSION['mls_token'];

/* ---------------------------------------------------------------------------
 * Save the choice: ?mls_lang=<code>|_default&mls_token=<token>
 * ------------------------------------------------------------------------- */
if ($eventName === 'OnBeforeManagerPageInit' || $eventName === 'OnManagerPageInit') {
    if (!isset($_GET['mls_lang'])) {
        return;
    }

    $requested = is_string($_GET['mls_lang']) ? $_GET['mls_lang'] : '';
    $token = (isset($_GET['mls_token']) && is_string($_GET['mls_token'])) ? $_GET['mls_token'] : '';

    if ($token !== '' && hash_equals($mlsToken, $token)) {
        if ($requested === '_default') {
            $mlsSetOwn(null);
        } elseif (in_array($requested, $mlsLangs, true)) {
            $mlsSetOwn($requested);
        }
        // 1.4 keeps the user settings in the session: read them again.
        unset($_SESSION['mgrUsrConfigSet']);
    }

    // Reload the whole manager without the token in the address bar.
    // A relative URL keeps the scheme and host the browser is already on.
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('Location: index.php', true, 303);
    }
    exit;
}

if ($eventName !== 'OnManagerTopPrerender' && $eventName !== 'OnManagerMenuPrerender') {
    return;
}
if ($eventName === 'OnManagerMenuPrerender' && $mlsPosition !== 'mainmenu') {
    return;
}
if (count($mlsLangs) < 1) {
    return;
}

/* ---------------------------------------------------------------------------
 * Labels
 * ------------------------------------------------------------------------- */
$mlsNames = array(
    'ar' => 'العربية', 'az' => 'Azərbaycanca', 'be' => 'Беларуская', 'bg' => 'Български',
    'ca' => 'Català', 'cs' => 'Čeština', 'da' => 'Dansk', 'de' => 'Deutsch', 'el' => 'Ελληνικά',
    'en' => 'English', 'es' => 'Español', 'et' => 'Eesti', 'fa' => 'فارسی', 'fi' => 'Suomi',
    'fr' => 'Français', 'he' => 'עברית', 'hr' => 'Hrvatski', 'hu' => 'Magyar', 'hy' => 'Հայերեն',
    'id' => 'Bahasa Indonesia', 'it' => 'Italiano', 'ja' => '日本語', 'ka' => 'ქართული',
    'kk' => 'Қазақша', 'ko' => '한국어', 'ky' => 'Кыргызча', 'lt' => 'Lietuvių', 'lv' => 'Latviešu',
    'nb' => 'Norsk bokmål', 'nl' => 'Nederlands', 'nn' => 'Norsk nynorsk', 'no' => 'Norsk',
    'pl' => 'Polski', 'pt' => 'Português', 'pt-br' => 'Português (Brasil)', 'ro' => 'Română',
    'ru' => 'Русский', 'sk' => 'Slovenčina', 'sl' => 'Slovenščina', 'sr' => 'Српски',
    'sv' => 'Svenska', 'tg' => 'Тоҷикӣ', 'tk' => 'Türkmençe', 'tr' => 'Türkçe',
    'uk' => 'Українська', 'uz' => 'Oʻzbekcha', 'vi' => 'Tiếng Việt', 'zh' => '中文',
    'zh-cn' => '简体中文', 'en-gb' => 'English (UK)',
);

// 1.4 file names -> ISO code (also used for the short code shown in the bar).
$mlsLegacyIso = array(
    'belarusian' => 'be', 'bulgarian' => 'bg', 'chinese' => 'zh', 'czech' => 'cs', 'danish' => 'da',
    'english' => 'en', 'english-british' => 'en-gb', 'finnish' => 'fi', 'francais' => 'fr',
    'francais-utf8' => 'fr', 'german' => 'de', 'greek' => 'el', 'hebrew' => 'he', 'italian' => 'it',
    'japanese-utf8' => 'ja', 'nederlands' => 'nl', 'nederlands-utf8' => 'nl', 'norsk' => 'no',
    'persian' => 'fa', 'polish' => 'pl', 'polish-utf8' => 'pl', 'portuguese' => 'pt',
    'portuguese-br' => 'pt-br', 'portuguese-br-utf8' => 'pt-br', 'russian' => 'ru',
    'russian-utf8' => 'ru', 'simple_chinese-gb2312' => 'zh-cn', 'simple_chinese-gb2312-utf8' => 'zh-cn',
    'spanish' => 'es', 'spanish-utf8' => 'es', 'svenska' => 'sv', 'svenska-utf8' => 'sv',
    'ukrainian' => 'uk', 'turkish' => 'tr', 'hungarian' => 'hu', 'romanian' => 'ro',
);

$mlsIso = function ($code) use ($mlsLegacyIso) {
    $lower = strtolower($code);
    return isset($mlsLegacyIso[$lower]) ? $mlsLegacyIso[$lower] : $lower;
};

$mlsShort = function ($code) use ($mlsIso) {
    $iso = $mlsIso($code);
    return strtoupper(strlen($iso) > 5 ? substr($iso, 0, 2) : $iso);
};

// Display text per language, the same on every version:
//   name = Italiano, code = IT, both = Italiano (IT)
// The code is the short ISO code (1.4 "italian" -> IT). When two 1.4 files are the same
// language (francais, francais-utf8) the file name is added so the two can be told apart.
$mlsTexts = array();
$mlsCount = array();
foreach ($mlsLangs as $code) {
    $iso = $mlsIso($code);
    $mlsTexts[$code] = isset($mlsNames[$iso]) ? $mlsNames[$iso] : ucfirst($code);
    $mlsCount[$iso] = isset($mlsCount[$iso]) ? $mlsCount[$iso] + 1 : 1;
}
foreach ($mlsTexts as $code => $name) {
    $short = $mlsShort($code);
    $file = $mlsCount[$mlsIso($code)] > 1 ? $code : '';
    if ($mlsLabel === 'code') {
        $mlsTexts[$code] = $short . ($file !== '' ? ' (' . $file . ')' : '');
    } elseif ($mlsLabel === 'both') {
        $mlsTexts[$code] = $name . ' (' . $short . ($file !== '' ? ', ' . $file : '') . ')';
    } else {
        $mlsTexts[$code] = $name . ($file !== '' ? ' (' . $file . ')' : '');
    }
}

$mlsCurrent = isset($evo->config['manager_language']) ? (string)$evo->config['manager_language'] : '';
$mlsSystem  = (isset($evo->configGlobal) && is_array($evo->configGlobal) && isset($evo->configGlobal['manager_language']))
    ? (string)$evo->configGlobal['manager_language']
    : $mlsCurrent;
$mlsOwn = $mlsGetOwn();
$mlsHasOwn = $mlsOwn !== null && $mlsOwn !== '';

$mlsLex = array(
    'it' => array('title' => 'Lingua del manager', 'default' => 'Lingua di sistema'),
    'en' => array('title' => 'Manager language', 'default' => 'System language'),
    'de' => array('title' => 'Manager-Sprache', 'default' => 'Systemsprache'),
    'fr' => array('title' => 'Langue du manager', 'default' => 'Langue du système'),
    'es' => array('title' => 'Idioma del manager', 'default' => 'Idioma del sistema'),
    'uk' => array('title' => 'Мова менеджера', 'default' => 'Мова системи'),
    'ru' => array('title' => 'Язык менеджера', 'default' => 'Язык системы'),
);
$mlsCurIso = substr($mlsIso($mlsCurrent), 0, 2);
$mlsT = isset($mlsLex[$mlsCurIso]) ? $mlsLex[$mlsCurIso] : $mlsLex['en'];

$h = function ($s) use ($evo) {
    $charset = isset($evo->config['modx_charset']) ? $evo->config['modx_charset'] : 'UTF-8';
    return htmlspecialchars((string)$s, ENT_QUOTES, $charset ?: 'UTF-8');
};

// Tabler SVG on 3.5, Font Awesome on 1.4 / 3.1.
$mlsIcon = function ($tabler, $fa, $class = '') {
    if (function_exists('svg')) {
        try {
            return svg('tabler-' . $tabler, $class !== '' ? array('class' => $class) : array())->toHtml();
        } catch (\Exception $ex) {
        } catch (\Throwable $ex) {
        }
    }
    return '<i class="fa ' . $fa . ($class !== '' ? ' ' . $class : '') . '"></i>';
};

$mlsUrl = function ($value) use ($mlsToken) {
    return 'index.php?mls_lang=' . rawurlencode($value) . '&mls_token=' . rawurlencode($mlsToken);
};


$mlsItems = array();
if ($mlsShowDefault) {
    $mlsItems[] = array(
        'id'     => 'mls_default',
        'text'   => $mlsT['default'] . ' (' . $mlsShort($mlsSystem) . ')',
        'url'    => $mlsUrl('_default'),
        'active' => !$mlsHasOwn,
        'lang'   => '',
    );
}
foreach ($mlsLangs as $code) {
    $mlsItems[] = array(
        'id'     => 'mls_' . preg_replace('/[^a-z0-9_]/i', '_', $code),
        'text'   => $mlsTexts[$code],
        'url'    => $mlsUrl($code),
        'active' => $mlsHasOwn ? $code === $mlsCurrent : (!$mlsShowDefault && $code === $mlsCurrent),
        'lang'   => $mlsIso($code),
    );
}

$mlsEvt = $evo->event;
$mlsOut = function ($s) use ($mlsEvt) {
    if (method_exists($mlsEvt, 'addOutput')) {
        $mlsEvt->addOutput($s);
    } else {
        $mlsEvt->output($s);
    }
};

/* ---------------------------------------------------------------------------
 * Main menu (OnManagerMenuPrerender): returns the serialized menu
 * ------------------------------------------------------------------------- */
if ($eventName === 'OnManagerMenuPrerender') {
    $menuArr = isset($evo->event->params['menu']) ? $evo->event->params['menu'] : array();
    if (!is_array($menuArr)) {
        return;
    }

    $menuArr['langswitch'] = array(
        'langswitch',
        'main',
        '<span class="menu-item-text mls-code">' . $h($mlsShort($mlsCurrent)) . '</span>',
        'javascript:;',
        $h($mlsT['title']),
        ' return false;',
        '',
        '',
        0,
        $mlsMenuIndex,
        '',
    );

    $i = 0;
    foreach ($mlsItems as $item) {
        $i += 10;
        $menuArr[$item['id']] = array(
            $item['id'],
            'langswitch',
            $h($item['text']),
            $h($item['url']),
            $h($item['text']),
            '',
            '',
            '_top',
            0,
            $i,
            $item['active'] ? 'mls-active-item' : '',
        );
    }

    $mlsOut(serialize($menuArr));
    return;
}

/* ---------------------------------------------------------------------------
 * <head> (OnManagerTopPrerender): CSS, plus the top bar dropdown
 * ------------------------------------------------------------------------- */
// Same selectors for both positions: the item is li#langswitch in either menu.
$mlsCss = '<style>'
    . '#mainMenu #langswitch > ul > li.mls-active-item > a:first-child{font-weight:600;margin:.2rem .4rem;padding-left:.6rem;padding-right:.6rem;line-height:1.8rem;border:1px solid currentColor;border-radius:.25rem}'
    . '#mainMenu #langswitch > a .mls-code{font-size:.75rem;font-weight:600;letter-spacing:.03em;line-height:1}'
    . '</style>';

if ($mlsPosition === 'mainmenu') {
    $mlsOut($mlsCss);
    return;
}

$li = '<li id="langswitch" class="dropdown langswitch">'
    . '<a href="javascript:;" class="dropdown-toggle" onclick="return false;" title="' . $h($mlsT['title']) . '">'
    . '<span class="mls-code">' . $h($mlsShort($mlsCurrent)) . '</span>'
    . '</a><ul class="dropdown-menu">';
foreach ($mlsItems as $item) {
    $li .= '<li id="' . $h($item['id']) . '"' . ($item['active'] ? ' class="mls-active-item"' : '') . '>'
        . '<a href="' . $h($item['url']) . '" target="_top"'
        . ($item['lang'] !== '' ? ' lang="' . $h($item['lang']) . '"' : '') . '>'
        . $h($item['text'])
        . '</a></li>';
}
$li .= '</ul></li>';

$jsLi = json_encode($li, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$output = $mlsCss . <<<HTML
<script>
(function () {
    var done = false;
    function insert() {
        if (done) { return; }
        var bar = document.getElementById('settings');
        if (!bar) { return; }
        done = true;
        var tmp = document.createElement('ul');
        tmp.innerHTML = {$jsLi};
        var li = tmp.firstElementChild;
        var ref = document.getElementById('account') || document.getElementById('system') || null;
        bar.insertBefore(li, ref && ref.parentNode === bar ? ref : null);
    }
    // "interactive" comes before DOMContentLoaded, so the manager init binds the new item like the core ones.
    document.addEventListener('readystatechange', function () {
        if (document.readyState !== 'loading') { insert(); }
    });
    document.addEventListener('DOMContentLoaded', insert);
})();
</script>
HTML;

$mlsOut($output);
