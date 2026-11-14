<?php
if (!defined('_PS_VERSION_')) { exit; }

require_once _PS_MODULE_DIR_ . 'redsystpv/redsystpv.php';

/**
 * Controlador oculto (sin entrada en el menu lateral). Solo atiende el AJAX de
 * devoluciones del panel de la ficha del pedido. Cualquier otra visita se envia
 * a la configuracion del modulo (seccion Transacciones).
 */
class AdminRedsysRefundController extends ModuleAdminController
{
    public $bootstrap = true;

    public function ajaxProcessRefund()
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->access('edit')) {
            die(json_encode(['success' => false, 'message' => 'No tienes permisos para realizar devoluciones']));
        }
        $idOrder = (int) Tools::getValue('id_order');
        $amount = (float) str_replace(',', '.', (string) Tools::getValue('amount'));
        die(json_encode($this->module->refundOrder($idOrder, $amount, 'manual')));
    }

    public function initContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminModules', true, [], [
            'configure' => 'redsystpv',
            'rs_section' => 'transactions',
        ]));
    }
}
