<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * v1.5.1: producto unico para cobros por enlace (marcado con referencia) y titular en enlaces.
 */
function upgrade_module_1_5_1($module)
{
    return $module->fixLinkProduct();
}
