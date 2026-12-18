<?php

/**
 * Pathly for PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pathly <https://pathlyhq.com>
 * @copyright Pathly
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit; // @codeCoverageIgnore
}

/**
 * V7: tag of the proof of ownership (displayHeader) and signal after the
 * install of a module (actionModuleInstallAfter). The cached widget is
 * dropped so that the new summary shows at once.
 *
 * @param Pathly $module
 *
 * @return bool
 */
function upgrade_module_1_1_0($module)
{
    Configuration::deleteByName('PATHLY_DASHBOARD_CACHE');

    return (bool) $module->registerHook(Pathly::HOOKS);
}
