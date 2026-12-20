# ManagerLangSwitch (Evolution CMS 1.4.x, 3.1.x, 3.5.x)

Adds a language dropdown to the manager menu bar. One click switches the manager language **of the current user** and reloads the manager; open tabs are restored by the manager as after any reload.

- The choice is saved as the user's own `manager_language` setting (the same field as in the user profile). Other users and the system language do not change.
- **System language (XX)** removes the user's own setting, so the user follows the system language again.
- Only languages actually installed in `core/lang/` are offered, with their native names (Italiano, Deutsch, Українська…).
- The switch link carries a per-session token of its own, checked before saving; after saving, the manager redirects to a clean `index.php`.

## Compatibility

| Version | Languages read from | Icons | Storage |
|---|---|---|---|
| 3.5.x | `core/lang/<code>/` (it, en…) | Tabler SVG | Eloquent `UserSetting` |
| 3.1.x | `core/lang/<code>/` | Font Awesome | Eloquent `UserSetting` |
| 1.4.x | `manager/includes/lang/<name>.inc.php` (italian, english…) | Font Awesome | DBAPI, `user_settings` table; the session copy of the user settings is cleared |

PHP 5.6+ syntax, so it also runs on older 1.4 hosting. On 1.4 two files with the same language (e.g. `francais` and `francais-utf8`) are shown with the file name next to them.

## Installation

1. Copy `assets/plugins/managerlangswitch/` to your site.
2. Create a plugin named **ManagerLangSwitch** with this code:
   ```php
   require MODX_BASE_PATH . 'assets/plugins/managerlangswitch/plugin.managerlangswitch.php';
   ```
3. Events: **OnBeforeManagerPageInit**, **OnManagerPageInit**, **OnManagerTopPrerender**, **OnManagerMenuPrerender**.
4. Paste into the Configuration tab:
   ```
   &position=Position;list;topbar,mainmenu;topbar &label=Labels;list;name,code,both;name &languages=Languages (codes comma separated, empty for all);text; &showDefault=Show System language item;list;yes,no;yes &menuIndex=Main menu order (mainmenu only);text;90
   ```
   (or install from `install/assets/plugins/ManagerLangSwitch.tpl` with Extras / the installer).

## Options

- **position**: `topbar` = the current code (e.g. IT) in the right-hand bar, before the user menu; `mainmenu` = an item at the end of the main menu (Elements, Modules, Users…).
- **label**: `name` (Italiano), `code` (IT), `both` (Italiano (IT)).
- **languages**: limit and order the list, e.g. `it,en,de` (on 1.4 use the file names: `italian,english,german`). Empty, or no valid code, = every installed language.
- **showDefault**: show the "System language" item.
- **menuIndex**: position among the main menu items (`mainmenu` only; core items use 10–60).

Unsaved changes in open tabs are lost on the reload, as with F5.
