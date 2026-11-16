<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** v1.6.2: interruptor de registros (por defecto solo fallos y avisos). */
function upgrade_module_1_6_2($module)
{
    if (Configuration::get('REDSYS_TPV_LOG_ALL') === false) {
        Configuration::updateValue('REDSYS_TPV_LOG_ALL', 0);
    }

    return $module->getUpdater()->registerHooks();
}
