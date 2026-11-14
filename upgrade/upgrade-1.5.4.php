<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * v1.5.4: numero de operacion de Redsys que no se repite (SIS0051 «Numero de pedido repetido»
 * con dos tiendas en el mismo terminal o tras reinstalar). Sube ademas el contador de solicitudes.
 */
function upgrade_module_1_5_4($module)
{
    $module->raiseRequestCounter();

    return true;
}
