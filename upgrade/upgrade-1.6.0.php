<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** v1.6.0: actualizaciones desde el servidor de josra (aviso, panel y gestor de módulos). */
function upgrade_module_1_6_0($module)
{
    return $module->getUpdater()->registerHooks();
}
