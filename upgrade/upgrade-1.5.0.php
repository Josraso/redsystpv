<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * v1.5.0: configuracion con componentes nativos, logos configurables, Bizum separado,
 * textos multidioma, edicion y envio de enlaces, reseteo del modulo.
 */
function upgrade_module_1_5_0($module)
{
    return $module->upgradeTo150();
}
