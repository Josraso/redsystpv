<?php
if (!defined('_PS_VERSION_')) { exit; }

class RedsysTpvValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cart = $this->context->cart;
        $module = $this->module;
        if (!$module->active || !Validate::isLoadedObject($cart) || !$cart->id_customer
            || !$cart->id_address_delivery || !$cart->id_address_invoice) {
            Tools::redirect($this->context->link->getPageLink('order', true));
        }
        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect($this->context->link->getPageLink('order', true));
        }
        $acc = $module->getDefaultAccount();
        if (!$acc || !trim($acc['fuc']) || !trim($acc['kc'])) {
            $this->errors[] = $module->l('El TPV no esta configurado. Contacta con la tienda.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
            return;
        }

        // Opcion elegida en el checkout: card / bizum / all
        $allowed = $module->checkoutMethods($acc);
        if (!$allowed) {
            Tools::redirect($this->context->link->getPageLink('order', true));
        }
        $method = (string) Tools::getValue('method');
        if (!in_array($method, $allowed, true)) {
            $method = $allowed[0];
        }

        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        if ($total <= 0) {
            Tools::redirect($this->context->link->getPageLink('order', true));
        }
        $currency = new Currency((int) $cart->id_currency);
        $orderAfterPayment = (bool) Configuration::get('REDSYS_TPV_ORDER_AFTER_PAYMENT');

        $idOrder = 0;
        $existingOrderId = (int) Order::getIdByCartId((int) $cart->id);

        if ($orderAfterPayment) {
            // El pedido se creara solo cuando Redsys confirme el cobro
            if ($existingOrderId) {
                Tools::redirect($this->confirmationUrl($cart, $customer, $existingOrderId));
            }
            $description = 'Carrito ' . (int) $cart->id;
        } else {
            // Modo clasico: pedido pendiente antes del pago (se reutiliza si el cliente reintenta)
            if ($existingOrderId) {
                $existing = new Order($existingOrderId);
                if ($existing->module !== $module->name || (int) $existing->current_state !== (int) Configuration::get('REDSYS_TPV_OS_PENDING')) {
                    Tools::redirect($this->confirmationUrl($cart, $customer, $existingOrderId));
                }
                $idOrder = $existingOrderId;
                $total = (float) $existing->total_paid_tax_incl;
            } else {
                // Doble clic en «Pagar»: solo una peticion crea el pedido pendiente, la otra lo reutiliza
                $module->lockCart((int) $cart->id);
                try {
                    $idOrder = (int) Order::getIdByCartId((int) $cart->id);
                    if (!$idOrder) {
                        try {
                            $module->validateOrder(
                                (int) $cart->id,
                                (int) Configuration::get('REDSYS_TPV_OS_PENDING'),
                                $total,
                                $module->displayName,
                                $module->l('Esperando confirmacion de pago del TPV.'),
                                [], (int) $currency->id, false, $customer->secure_key
                            );
                            $idOrder = (int) $module->currentOrder;
                        } catch (Exception $e) {
                            $idOrder = (int) Order::getIdByCartId((int) $cart->id);
                            if (!$idOrder) {
                                throw $e;
                            }
                        }
                    }
                } finally {
                    $module->unlockCart((int) $cart->id);
                }
                $existing = new Order($idOrder);
                if ($existing->module !== $module->name || (int) $existing->current_state !== (int) Configuration::get('REDSYS_TPV_OS_PENDING')) {
                    Tools::redirect($this->confirmationUrl($cart, $customer, $idOrder));
                }
                $total = (float) $existing->total_paid_tax_incl;
            }
            $order = new Order($idOrder);
            $description = 'Pedido ' . $order->reference;
        }

        // Numero de operacion unico por intento (evita SIS0051 "pedido repetido" al reintentar)
        $dsOrder = $module->createRequest($cart, $acc, $total, $idOrder, $customer->secure_key);

        $returnParams = ['id_cart' => (int) $cart->id, 'key' => $customer->secure_key];
        $params = [
            'DS_MERCHANT_AMOUNT' => (string) (int) round($total * 100),
            'DS_MERCHANT_ORDER' => $dsOrder,
            'DS_MERCHANT_MERCHANTCODE' => RedsysAPI::digits($acc['fuc']),
            'DS_MERCHANT_TERMINAL' => RedsysAPI::digits($acc['terminal']) ?: '1',
            'DS_MERCHANT_CURRENCY' => RedsysAPI::digits($acc['currency']) ?: '978',
            'DS_MERCHANT_TRANSACTIONTYPE' => RedsysAPI::digits($acc['transaction_type']) ?: '0',
            'DS_MERCHANT_MERCHANTURL' => $this->context->link->getModuleLink($module->name, 'notification', [], true),
            'DS_MERCHANT_URLOK' => $this->context->link->getModuleLink($module->name, 'return', $returnParams + ['rs' => 'ok'], true),
            'DS_MERCHANT_URLKO' => $this->context->link->getModuleLink($module->name, 'return', $returnParams + ['rs' => 'ko'], true),
            'DS_MERCHANT_PRODUCTDESCRIPTION' => RedsysAPI::ascii($description, 125),
            'DS_MERCHANT_TITULAR' => RedsysAPI::ascii($customer->firstname . ' ' . $customer->lastname, 60),
            'DS_MERCHANT_CONSUMERLANGUAGE' => '001',
        ];
        $pm = RedsysTpv::payMethodCode($method);
        if ($pm !== null) {
            $params['DS_MERCHANT_PAYMETHODS'] = $pm;
        }
        if (trim((string) $acc['merchant_name'])) {
            $params['DS_MERCHANT_MERCHANTNAME'] = RedsysAPI::ascii($acc['merchant_name'], 25);
        }

        $mp = RedsysAPI::createMerchantParameters($params);
        $sig = RedsysAPI::createMerchantSignature($acc['kc'], $mp);

        // Log de la peticion (JSON legible) para diagnosticar errores SIS
        PrestaShopLogger::addLog('Redsys TPV peticion ' . $dsOrder . ': ' . json_encode($params), 1, null, 'Cart', (int) $cart->id);

        $url = $acc['environment'] ? 'https://sis.redsys.es/sis/realizarPago' : 'https://sis-t.redsys.es:25443/sis/realizarPago';

        $this->context->smarty->assign([
            'gateway_url' => $url,
            'signature_version' => 'HMAC_SHA256_V1',
            'merchant_parameters' => $mp,
            'signature' => $sig,
            'use_iframe' => (int) Configuration::get('REDSYS_TPV_IFRAME'),
        ]);
        $this->setTemplate('module:redsystpv/views/templates/front/redirect.tpl');
    }

    private function confirmationUrl(Cart $cart, Customer $customer, $idOrder)
    {
        return $this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $cart->id,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $idOrder,
            'key' => $customer->secure_key,
        ]);
    }
}
