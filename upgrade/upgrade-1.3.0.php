<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * v1.3.0: tabla de solicitudes de pago, opcion "crear pedido solo si se paga"
 * y migracion de los codigos de metodos de pago.
 */
function upgrade_module_1_3_0($module)
{
    return $module->upgradeTo130();
}
