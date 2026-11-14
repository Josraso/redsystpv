<?php
if (!defined('_PS_VERSION_')) { exit; }

class RedsysTpvReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    const MAX_WAIT = 10; // reintentos de 3 s esperando la notificacion del banco

    public function postProcess()
    {
        // Si Redsys devuelve los parametros firmados en la URL OK/KO, se procesan aqui tambien
        if (Tools::getValue('Ds_Signature') && Tools::getValue('Ds_MerchantParameters')) {
            $this->module->processResponse([
                'Ds_MerchantParameters' => Tools::getValue('Ds_MerchantParameters'),
                'Ds_Signature' => Tools::getValue('Ds_Signature'),
            ]);
        }

        $idCart = (int) Tools::getValue('id_cart');
        $key = (string) Tools::getValue('key');
        $rs = (string) Tools::getValue('rs');
        $wait = (int) Tools::getValue('wait');

        $cart = new Cart($idCart);
        if (!Validate::isLoadedObject($cart) || $cart->secure_key !== $key) {
            Tools::redirect($this->context->link->getPageLink('history', true));
        }

        $idOrder = (int) Order::getIdByCartId($idCart);
        if ($idOrder) {
            $order = new Order($idOrder);
            // Modo clasico con pago fallido: el pedido existe en estado error
            if ($rs === 'ko' && in_array((int) $order->current_state, [(int) Configuration::get('PS_OS_ERROR'), (int) Configuration::get('REDSYS_TPV_OS_PENDING')], true)) {
                $this->errors[] = $this->module->l('El pago no se ha completado. Tu pedido ha quedado marcado como no pagado.');
                $this->redirectWithNotifications($this->context->link->getPageLink('history', true));
                return;
            }
            Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
                'id_cart' => $idCart,
                'id_module' => (int) $this->module->id,
                'id_order' => $idOrder,
                'key' => $key,
            ]));
        }

        // No hay pedido (modo "pedido solo si se paga")
        $req = $this->module->getLastRequestForCart($idCart);
        $denied = $rs === 'ko' || ($req && (int) $req['status'] === 2);

        if ($denied) {
            // Se devuelve el carrito al cliente para que pueda reintentar
            if ((int) $this->context->customer->id === (int) $cart->id_customer) {
                $this->context->cookie->id_cart = (int) $idCart;
                $this->context->cart = $cart;
            }
            $this->errors[] = $this->module->l('El pago no se ha completado y no se ha creado ningun pedido. Tu carrito se conserva: puedes intentarlo de nuevo o elegir otro metodo de pago.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            return;
        }

        // Pago OK pero la notificacion del banco aun no ha llegado: esperar unos segundos
        $refresh = $wait < self::MAX_WAIT
            ? $this->context->link->getModuleLink($this->module->name, 'return', [
                'id_cart' => $idCart, 'key' => $key, 'rs' => $rs, 'wait' => $wait + 1,
            ], true)
            : '';
        $this->context->smarty->assign([
            'rs_refresh_url' => $refresh,
            'rs_refresh_js' => json_encode($refresh, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]);
        $this->setTemplate('module:redsystpv/views/templates/front/return_pending.tpl');
    }
}
