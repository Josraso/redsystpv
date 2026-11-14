<?php
if (!defined('_PS_VERSION_')) { exit; }

/** v1.5.3: interruptores directos "Pago con tarjeta" / "Pago con Bizum" en el checkout. */
function upgrade_module_1_5_3($module)
{
    return $module->upgradeTo153();
}
