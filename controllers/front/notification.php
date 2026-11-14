<?php
if (!defined('_PS_VERSION_')) { exit; }

class RedsysTpvNotificationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_header = false;
    public $display_footer = false;
    public $content_only = true;

    /**
     * Redsys debe poder notificar aunque la tienda este en mantenimiento (pruebas).
     */
    protected function displayMaintenancePage()
    {
    }

    public function postProcess()
    {
        $post = $_POST;
        $result = ['success' => false];

        $mp = isset($post['Ds_MerchantParameters']) ? $post['Ds_MerchantParameters'] : '';
        $json = $mp ? json_decode(RedsysAPI::base64UrlDecode($mp), true) : null;

        if (is_array($json) && isset($json['Ds_Order']) && RedsysTpv::linkIdFromDsOrder($json['Ds_Order'])) {
            $result = $this->module->processLinkResponse($post);
        } else {
            $result = $this->module->processResponse($post);
        }

        header('Content-Type: text/plain; charset=utf-8');
        echo $result['success'] ? 'OK' : 'ERROR';
        exit;
    }
}