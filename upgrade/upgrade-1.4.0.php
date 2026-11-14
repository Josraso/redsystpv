<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * v1.4.0: compatibilidad PrestaShop 9.1, devoluciones desde la ficha del pedido,
 * columna ds_order en transacciones y hook actionOrderSlipAdd.
 */
function upgrade_module_1_4_0($module)
{
    return $module->upgradeTo140();
}
