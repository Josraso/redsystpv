<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** v1.6.1: un solo pedido por carrito aunque lleguen dos peticiones a la vez (sin cambios en la base de datos). */
function upgrade_module_1_6_1($module)
{
    return $module->getUpdater()->registerHooks();
}
