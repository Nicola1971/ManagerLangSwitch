//<?php
/**
 * ManagerLangSwitch
 *
 * Dropdown in the manager menu to switch the manager language of the current user in one click (Evolution CMS 1.4.x, 3.1.x, 3.5.x)
 *
 * @category    plugin
 * @version     1.1.5
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @author      Nicola Lambathakis
 * @internal    @events OnBeforeManagerPageInit,OnManagerPageInit,OnManagerTopPrerender,OnManagerMenuPrerender
 * @internal    @modx_category Manager and Admin
 * @internal    @properties &position=Position;list;topbar,mainmenu;topbar &label=Labels;list;both,name,code;both &languages=Languages (codes comma separated, empty for all);text; &showDefault=Show System language item;list;yes,no;yes &menuIndex=Main menu order (mainmenu only);text;90
 * @internal    @installset base
 * @internal    @disabled 0
 */

require MODX_BASE_PATH . 'assets/plugins/managerlangswitch/plugin.managerlangswitch.php';
