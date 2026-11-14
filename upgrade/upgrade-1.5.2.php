<?php
if (!defined('_PS_VERSION_')) { exit; }

/** v1.5.2: estado configurable para pedidos pagados. */
function upgrade_module_1_5_2($module)
{
    return $module->installConfig();
}
