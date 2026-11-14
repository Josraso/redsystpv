<?php
if (!defined('_PS_VERSION_')) { exit; }

class RedsysTpvLinkModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $token = Tools::getValue('token');
        $justReturned = Tools::isSubmit('Ds_Signature');

        if ($justReturned) {
            $this->module->processLinkResponse($_POST);
        }

        $link = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_links` WHERE token = "' . pSQL($token) . '"'
        );
        if (!$link) { Tools::redirect($this->context->link->getPageLink('index', true)); }

        if ($link['date_expire'] && strtotime($link['date_expire']) < time() && (int) $link['status'] !== 1) {
            $this->showResult('expired', $link);
            return;
        }
        if ((int) $link['status'] === 1) {
            $this->showResult('paid', $link);
            return;
        }
        if ((int) $link['status'] === 3) {
            $this->showResult('cancelled', $link);
            return;
        }
        if ($justReturned) {
            // Vuelve del banco: si fallo se ofrece reintentar; si no, la notificacion aun no ha llegado
            $this->showResult((int) $link['status'] === 2 ? 'failed' : 'pending', $link);
            return;
        }

        $acc = $link['id_account'] ? $this->module->getAccount($link['id_account']) : $this->module->getDefaultAccount();
        if (!$acc || !(int) $acc['active']) {
            $this->showResult('error', $link);
            return;
        }

        $params = [
            'DS_MERCHANT_AMOUNT' => (string) (int) round((float) $link['amount'] * 100),
            'DS_MERCHANT_ORDER' => RedsysTpv::linkDsOrder($link['id_link']),
            'DS_MERCHANT_MERCHANTCODE' => RedsysAPI::digits($acc['fuc']),
            'DS_MERCHANT_TERMINAL' => RedsysAPI::digits($acc['terminal']) ?: '1',
            'DS_MERCHANT_CURRENCY' => RedsysAPI::digits($acc['currency']) ?: '978',
            'DS_MERCHANT_TRANSACTIONTYPE' => RedsysAPI::digits($acc['transaction_type']) ?: '0',
            'DS_MERCHANT_MERCHANTURL' => $this->context->link->getModuleLink($this->module->name, 'notification', [], true),
            'DS_MERCHANT_URLOK' => $this->context->link->getModuleLink($this->module->name, 'link', ['token' => $token], true),
            'DS_MERCHANT_URLKO' => $this->context->link->getModuleLink($this->module->name, 'link', ['token' => $token], true),
            'DS_MERCHANT_PRODUCTDESCRIPTION' => RedsysAPI::ascii($link['concept'], 125),
            // Nombre del cliente -> campo "Titular" de la pagina de pago de Redsys
            'DS_MERCHANT_TITULAR' => RedsysAPI::ascii((string) $link['customer_name'], 60),
            'DS_MERCHANT_CONSUMERLANGUAGE' => '001',
        ];
        if ($params['DS_MERCHANT_TITULAR'] === '') { unset($params['DS_MERCHANT_TITULAR']); }
        // En enlaces: los metodos activados en "Pago en la tienda" (si estan los dos, el cliente elige en el banco)
        $methods = $this->module->checkoutMethods();
        $pm = count($methods) === 1 ? RedsysTpv::payMethodCode($methods[0]) : null;
        if ($pm !== null) {
            $params['DS_MERCHANT_PAYMETHODS'] = $pm;
        }
        if (trim((string) $acc['merchant_name'])) {
            $params['DS_MERCHANT_MERCHANTNAME'] = RedsysAPI::ascii($acc['merchant_name'], 25);
        }

        $mp = RedsysAPI::createMerchantParameters($params);
        $sig = RedsysAPI::createMerchantSignature($acc['kc'], $mp);
        PrestaShopLogger::addLog('Redsys enlace peticion: ' . json_encode($params), 1, null, 'RedsysTpv', (int) $link['id_link']);
        $url = $acc['environment'] ? 'https://sis.redsys.es/sis/realizarPago' : 'https://sis-t.redsys.es:25443/sis/realizarPago';

        $this->context->smarty->assign([
            'rs_link' => $link,
            'rs_amount_fmt' => $this->module->formatPrice($link['amount'], (int) $link['id_currency']),
            'rs_shop_name' => Configuration::get('PS_SHOP_NAME'),
            'rs_retry' => (int) $link['status'] === 2,
            'gateway_url' => $url,
            'signature_version' => 'HMAC_SHA256_V1',
            'merchant_parameters' => $mp,
            'signature' => $sig,
        ]);
        $this->setTemplate('module:redsystpv/views/templates/front/link.tpl');
    }

    private function showResult($state, array $link)
    {
        $this->context->smarty->assign([
            'rs_state' => $state,
            'rs_link' => $link,
            'rs_amount_fmt' => $this->module->formatPrice($link['amount'], (int) $link['id_currency']),
            'rs_retry_url' => $this->module->getLinkUrl($link),
        ]);
        $this->setTemplate('module:redsystpv/views/templates/front/link_result.tpl');
    }
}
