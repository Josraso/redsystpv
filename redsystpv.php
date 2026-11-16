<?php
/**
 * Modulo TPV Redsys para PrestaShop 1.7 / 8.x / 9.x (PHP 7.1-8.4)
 */
if (!defined('_PS_VERSION_')) { exit; }

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

require_once dirname(__FILE__) . '/classes/RedsystpvUpdater.php';
require_once __DIR__ . '/classes/RedsysAPI.php';

class RedsysTpv extends PaymentModule
{
    public function __construct()
    {
        $this->name = 'redsystpv';
        $this->tab = 'payments_gateways';
        $this->version = '1.6.2';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        $this->currencies = true;
        parent::__construct();
        $this->displayName = $this->l('TPV Virtual Redsys - Tarjeta / Bizum');
        $this->description = $this->l('Multi-cuenta, enlaces de pago, devoluciones, Bizum, iframe y alertas antifraude.');
        $this->confirmUninstall = $this->l('¿Desinstalar el TPV Redsys? Los datos se conservan salvo que hayas activado "Borrar datos al desinstalar" en Mantenimiento.');
    }

    public function install()
    {
        $ok = parent::install()
            && $this->registerHook('paymentOptions')
            && $this->registerHook('paymentReturn')
            && $this->registerHook('actionOrderStatusPostUpdate')
            && $this->registerHook('actionOrderSlipAdd')
            && $this->installTables()
            && $this->installTab()
            && $this->createPendingOrderState()
            && $this->createLinkProduct()
            && $this->installConfig()
            && $this->getUpdater()->registerHooks();
        if (!is_dir($this->logoDir())) { @mkdir($this->logoDir(), 0755, true); }
        if (Hook::getIdByName('displayAdminOrderSide')) { $ok = $ok && $this->registerHook('displayAdminOrderSide'); }
        if (Hook::getIdByName('displayAdminOrder')) { $ok = $ok && $this->registerHook('displayAdminOrder'); }
        return $ok;
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        Configuration::deleteByName('REDSYSTPV_UPD_TS');
        Configuration::deleteByName('REDSYSTPV_UPD_INFO');
        Configuration::deleteByName('REDSYSTPV_UPD_SU');
        Configuration::deleteByName('REDSYSTPV_UPD_LT');
        if (Configuration::get('REDSYS_TPV_DROP_ON_UNINSTALL')) {
            $this->dropAll();
        }
        $this->uninstallTab();
        return parent::uninstall();
    }

    private function tableExists($t)
    {
        return (bool) Db::getInstance()->executeS('SHOW TABLES LIKE "' . _DB_PREFIX_ . $t . '"');
    }

    private function columnExists($t, $c)
    {
        return (bool) Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $t . '` LIKE "' . $c . '"');
    }

    private function addColumn($t, $c, $def)
    {
        return Db::getInstance()->execute('ALTER TABLE `' . _DB_PREFIX_ . $t . '` ADD COLUMN `' . $c . '` ' . $def);
    }

    private function installTables()
    {
        $sql = [
            "CREATE TABLE IF NOT EXISTS `@DB@redsystpv_accounts` (
                `id_account` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(64) NOT NULL, `fuc` VARCHAR(16) NOT NULL,
                `terminal` VARCHAR(8) NOT NULL DEFAULT '1', `kc` VARCHAR(255) NOT NULL,
                `environment` TINYINT(1) NOT NULL DEFAULT 0, `paymethods` VARCHAR(8) NOT NULL DEFAULT 'T',
                `currency` VARCHAR(4) NOT NULL DEFAULT '978', `transaction_type` VARCHAR(2) NOT NULL DEFAULT '0',
                `merchant_name` VARCHAR(60) DEFAULT NULL, `id_shop` INT UNSIGNED NOT NULL DEFAULT 0,
                `is_default` TINYINT(1) NOT NULL DEFAULT 0, `active` TINYINT(1) NOT NULL DEFAULT 1,
                `date_add` DATETIME NOT NULL, `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_account`)) ENGINE=InnoDB DEFAULT CHARSET=utf8",
            "CREATE TABLE IF NOT EXISTS `@DB@redsystpv_transactions` (
                `id_transaction` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order` INT UNSIGNED NOT NULL, `id_account` INT UNSIGNED NOT NULL,
                `ds_order` VARCHAR(12) DEFAULT NULL,
                `order_ref` VARCHAR(32) DEFAULT NULL, `amount` DECIMAL(20,6) NOT NULL,
                `auth_code` VARCHAR(16) DEFAULT NULL, `card_number` VARCHAR(8) DEFAULT NULL,
                `card_brand` VARCHAR(32) DEFAULT NULL, `card_type` VARCHAR(8) DEFAULT NULL,
                `paymethod` VARCHAR(8) DEFAULT NULL, `ds_response` VARCHAR(8) DEFAULT NULL,
                `date_add` DATETIME NOT NULL, PRIMARY KEY (`id_transaction`),
                KEY `id_order` (`id_order`)) ENGINE=InnoDB DEFAULT CHARSET=utf8",
            "CREATE TABLE IF NOT EXISTS `@DB@redsystpv_refunds` (
                `id_refund` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order` INT UNSIGNED NOT NULL, `amount` DECIMAL(20,6) NOT NULL,
                `success` TINYINT(1) NOT NULL DEFAULT 0, `response` TEXT,
                `auth_code` VARCHAR(16) DEFAULT NULL, `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_refund`), KEY `id_order` (`id_order`)) ENGINE=InnoDB DEFAULT CHARSET=utf8",
            "CREATE TABLE IF NOT EXISTS `@DB@redsystpv_links` (
                `id_link` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `token` VARCHAR(32) NOT NULL, `amount` DECIMAL(20,6) NOT NULL,
                `concept` VARCHAR(255) NOT NULL, `id_currency` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_cart` INT UNSIGNED DEFAULT NULL, `id_order` INT UNSIGNED DEFAULT NULL,
                `id_shop` INT UNSIGNED NOT NULL DEFAULT 1, `status` TINYINT(1) NOT NULL DEFAULT 0,
                `create_order` TINYINT(1) NOT NULL DEFAULT 0,
                `customer_name` VARCHAR(128) DEFAULT NULL, `customer_email` VARCHAR(128) DEFAULT NULL,
                `id_account` INT UNSIGNED NOT NULL DEFAULT 0,
                `date_expire` DATETIME, `date_add` DATETIME NOT NULL, `date_upd` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_link`), UNIQUE KEY `token` (`token`)) ENGINE=InnoDB DEFAULT CHARSET=utf8",
            "CREATE TABLE IF NOT EXISTS `@DB@redsystpv_requests` (
                `id_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `ds_order` VARCHAR(12) NOT NULL DEFAULT '',
                `id_cart` INT UNSIGNED NOT NULL, `id_order` INT UNSIGNED NOT NULL DEFAULT 0,
                `id_account` INT UNSIGNED NOT NULL DEFAULT 0, `id_currency` INT UNSIGNED NOT NULL DEFAULT 0,
                `amount` DECIMAL(20,6) NOT NULL, `secure_key` VARCHAR(32) DEFAULT NULL,
                `status` TINYINT(1) NOT NULL DEFAULT 0, `ds_response` VARCHAR(8) DEFAULT NULL,
                `date_add` DATETIME NOT NULL, `date_upd` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_request`), KEY `ds_order` (`ds_order`), KEY `id_cart` (`id_cart`), KEY `id_order` (`id_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
        ];
        foreach ($sql as $q) {
            if (!Db::getInstance()->execute(str_replace('@DB@', _DB_PREFIX_, $q))) { return false; }
        }

        // Contador de solicitudes alto (seguro extra contra numeros repetidos en Redsys)
        $this->raiseRequestCounter();

        // ---- Migracion automatica de instalaciones anteriores ----
        if ($this->tableExists('redsystpv_accounts')) {
            if (!$this->columnExists('redsystpv_accounts', 'date_upd')) {
                $this->addColumn('redsystpv_accounts', 'date_upd', 'DATETIME NULL');
                Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'redsystpv_accounts` SET `date_upd` = `date_add`');
            }
            // Migra los codigos de metodo de pago antiguos (T / T,C / C) a card / all / bizum
            $this->migratePayMethods();
        }
        if ($this->tableExists('redsystpv_transactions') && !$this->columnExists('redsystpv_transactions', 'ds_order')) {
            $this->addColumn('redsystpv_transactions', 'ds_order', 'VARCHAR(12) DEFAULT NULL AFTER `id_account`');
        }
        if ($this->tableExists('redsystpv_links')) {
            foreach ([
                'id_account'     => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'create_order'   => "TINYINT(1) NOT NULL DEFAULT 0",
                'customer_name'  => 'VARCHAR(128) DEFAULT NULL',
                'customer_email' => 'VARCHAR(128) DEFAULT NULL',
                'date_upd'       => 'DATETIME DEFAULT NULL',
            ] as $col => $def) {
                if (!$this->columnExists('redsystpv_links', $col)) {
                    $this->addColumn('redsystpv_links', $col, $def);
                }
            }
        }
        return true;
    }

    public function migratePayMethods()
    {
        $t = _DB_PREFIX_ . 'redsystpv_accounts';
        Db::getInstance()->execute("UPDATE `$t` SET `paymethods` = 'all' WHERE `paymethods` IN ('T,C','TC')");
        Db::getInstance()->execute("UPDATE `$t` SET `paymethods` = 'bizum' WHERE `paymethods` = 'C'");
        Db::getInstance()->execute("UPDATE `$t` SET `paymethods` = 'card' WHERE `paymethods` NOT IN ('all','bizum','card')");
        return true;
    }

    public function upgradeTo130()
    {
        $ok = $this->installTables();
        if (Configuration::get('REDSYS_TPV_ORDER_AFTER_PAYMENT') === false) {
            Configuration::updateValue('REDSYS_TPV_ORDER_AFTER_PAYMENT', 1);
        }
        return $ok;
    }

    public function upgradeTo140()
    {
        $ok = $this->installTables() && $this->fixLinkProduct();
        foreach (['actionOrderSlipAdd', 'actionOrderStatusPostUpdate', 'displayAdminOrderSide', 'displayAdminOrder'] as $h) {
            if (Hook::getIdByName($h) && !$this->isRegisteredInHook($h)) { $this->registerHook($h); }
        }
        if (Configuration::get('REDSYS_TPV_SLIP_REFUND') === false) {
            Configuration::updateValue('REDSYS_TPV_SLIP_REFUND', 0);
        }
        return $ok;
    }

    private function installTab()
    {
        if (Tab::getIdFromClassName('AdminRedsysRefund')) { return true; }
        $tab = new Tab();
        $tab->class_name = 'AdminRedsysRefund';
        $tab->module = $this->name;
        $tab->id_parent = -1; // oculta: no aparece en el menu lateral
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $l) {
            $tab->name[$l['id_lang']] = 'Redsys Devoluciones';
        }
        return $tab->add();
    }

    private function uninstallTab()
    {
        $id = (int) Tab::getIdFromClassName('AdminRedsysRefund');
        if ($id) { $tab = new Tab($id); $tab->delete(); }
    }

    private function createPendingOrderState()
    {
        if (Configuration::get('REDSYS_TPV_OS_PENDING')) { return true; }
        $os = new OrderState();
        $os->module_name = $this->name;
        $os->color = '#3498db';
        $os->logable = true;
        foreach (Language::getLanguages(false) as $l) {
            $os->name[$l['id_lang']] = 'Pago con tarjeta (TPV) pendiente';
        }
        if (!$os->add()) { return false; }
        return Configuration::updateValue('REDSYS_TPV_OS_PENDING', (int) $os->id);
    }

    const LINK_PRODUCT_REF = 'REDSYS-TPV-ENLACE';

    /**
     * Producto UNICO para todos los cobros por enlace. Se reutiliza siempre:
     * 1) el guardado en configuracion, si existe; 2) si se perdio la configuracion
     * (reinstalacion), se busca por su referencia; 3) solo si no existe, se crea una vez.
     * El importe de cada cobro se aplica con un precio especifico para ese carrito.
     */
    public function getLinkProductId()
    {
        $pid = (int) Configuration::get('REDSYS_TPV_LINK_PRODUCT');
        if ($pid && Db::getInstance()->getValue('SELECT id_product FROM `' . _DB_PREFIX_ . 'product` WHERE id_product = ' . $pid)) {
            return $pid;
        }
        $pid = (int) Db::getInstance()->getValue(
            'SELECT id_product FROM `' . _DB_PREFIX_ . "product` WHERE reference = '" . pSQL(self::LINK_PRODUCT_REF) . "' ORDER BY id_product ASC"
        );
        if (!$pid) {
            // Producto creado por versiones anteriores (sin referencia): se reconoce por su nombre
            $pid = (int) Db::getInstance()->getValue(
                'SELECT p.id_product FROM `' . _DB_PREFIX_ . 'product` p
                 INNER JOIN `' . _DB_PREFIX_ . "product_lang` pl ON pl.id_product = p.id_product
                 WHERE pl.name = 'Cobro TPV por enlace' AND p.active = 0 ORDER BY p.id_product ASC"
            );
        }
        if ($pid) {
            Configuration::updateValue('REDSYS_TPV_LINK_PRODUCT', $pid);
            Db::getInstance()->update('product', ['reference' => pSQL(self::LINK_PRODUCT_REF)], 'id_product = ' . $pid);
            return $pid;
        }
        $p = new Product();
        foreach (Language::getLanguages(false) as $l) {
            $p->name[$l['id_lang']] = 'Cobro TPV por enlace';
            $p->link_rewrite[$l['id_lang']] = 'cobro-tpv-enlace';
        }
        $p->reference = self::LINK_PRODUCT_REF;
        $p->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
        $p->price = 0;
        $p->id_tax_rules_group = 0;
        $p->active = 0;
        $p->is_virtual = 1;
        $p->visibility = 'none';
        $p->minimal_quantity = 1;
        if (!$p->add()) { return 0; }
        // Producto virtual: se permite pedir sin stock (no genera movimientos de stock)
        StockAvailable::setProductOutOfStock((int) $p->id, 1);
        Configuration::updateValue('REDSYS_TPV_LINK_PRODUCT', (int) $p->id);
        return (int) $p->id;
    }

    public function createLinkProduct()
    {
        return (bool) $this->getLinkProductId();
    }

    /**
     * Estado que reciben los pedidos pagados (checkout y enlaces).
     * Por defecto el "Pago aceptado" de PrestaShop; se puede elegir otro en Pedidos y devoluciones.
     */
    public function paidStateId()
    {
        $id = (int) Configuration::get('REDSYS_TPV_OS_PAID');
        if ($id && Validate::isLoadedObject(new OrderState($id))) { return $id; }
        return (int) Configuration::get('PS_OS_PAYMENT');
    }

    /* ================= CUENTAS ================= */

    public function getAccounts($onlyActive = false)
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_accounts`';
        if ($onlyActive) { $sql .= ' WHERE active = 1'; }
        $sql .= ' ORDER BY is_default DESC, name ASC';
        return Db::getInstance()->executeS($sql);
    }

    public function getAccount($id)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_accounts` WHERE id_account = ' . (int) $id
        );
    }

    public function getDefaultAccount()
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_accounts` WHERE is_default = 1 AND active = 1'
        );
        if (!$row) {
            $row = Db::getInstance()->getRow(
                'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_accounts` WHERE active = 1 ORDER BY id_account ASC'
            );
        }
        return $row ?: false;
    }

    /* ================= SOLICITUDES DE PAGO ================= */

    /**
     * Registra un intento de pago y devuelve el Ds_Order (12 digitos, unico por intento).
     *
     * Formato (desde 1.5.4): año (2) + segundos transcurridos del año (8) + 2 digitos del intento.
     * No depende solo del contador de la tabla, que vuelve a empezar al reinstalar el modulo o al
     * vaciar la tabla, y que es el mismo en todas las tiendas: con dos tiendas en el mismo terminal
     * (sevimotor y mtr) los numeros "9" + id_request se repetian y Redsys contestaba SIS0051
     * «Numero de pedido repetido». No coincide con los antiguos ("9000…") ni con los de enlaces ("8…").
     */
    public function createRequest(Cart $cart, array $acc, $amount, $idOrder, $secureKey)
    {
        $now = date('Y-m-d H:i:s');
        Db::getInstance()->insert('redsystpv_requests', [
            'ds_order'    => '',
            'id_cart'     => (int) $cart->id,
            'id_order'    => (int) $idOrder,
            'id_account'  => (int) $acc['id_account'],
            'id_currency' => (int) $cart->id_currency,
            'amount'      => (float) $amount,
            'secure_key'  => pSQL((string) $secureKey),
            'status'      => 0,
            'date_add'    => $now,
            'date_upd'    => $now,
        ]);
        $id = (int) Db::getInstance()->Insert_ID();
        $dsOrder = $this->newDsOrder($id);
        Db::getInstance()->update('redsystpv_requests', ['ds_order' => pSQL($dsOrder)], 'id_request = ' . $id);
        return $dsOrder;
    }

    /**
     * Apunte informativo en Parametros avanzados > Registros: solo si en Configurar > Mantenimiento
     * esta activado «Registrar toda la informacion». Los fallos y avisos (nivel 2 o mas) se apuntan siempre.
     */
    public function log($message, $severity = 1, $objectType = null, $objectId = null)
    {
        if ((int) $severity < 2 && !Configuration::get('REDSYS_TPV_LOG_ALL')) {
            return;
        }
        PrestaShopLogger::addLog($message, (int) $severity, null, $objectType, $objectId);
    }

    /**
     * Aviso de cobro duplicado: el carrito ya tenia pedido de otro cobro autorizado.
     */
    private function duplicateChargeAlert(array $req, array $data, $idOrder)
    {
        $auth = isset($data['Ds_AuthCode']) ? trim((string) $data['Ds_AuthCode']) : '';
        $msg = 'COBRO DUPLICADO: el carrito ' . (int) $req['id_cart'] . ' ya tenia el pedido ' . (int) $idOrder
            . ' de otro pago, y Redsys ha cobrado otra vez ' . number_format(((int) $data['Ds_Amount']) / 100, 2, ',', '.') . ' EUR'
            . ' (Ds_Order ' . $req['ds_order'] . ($auth ? ', autorizacion ' . $auth : '') . '). No se ha creado otro pedido: revisa y devuelve este cobro desde el panel de Redsys.';
        $this->adminAlert($msg);
    }

    /**
     * Bloqueo por carrito (GET_LOCK de MySQL/MariaDB) para que dos peticiones a la vez no creen dos
     * pedidos del mismo carrito. Funciona en todas las versiones de PrestaShop; en 9.2.1 PrestaShop
     * ademas bloquea por su cuenta (con otro nombre, no se pisan). Espera como mucho $wait segundos.
     */
    public function lockCart($idCart, $wait = 15)
    {
        try {
            return (int) Db::getInstance()->getValue('SELECT GET_LOCK("' . pSQL($this->cartLockName($idCart)) . '", ' . (int) $wait . ')') === 1;
        } catch (Exception $e) {
            return false;
        }
    }

    public function unlockCart($idCart)
    {
        try {
            Db::getInstance()->getValue('SELECT RELEASE_LOCK("' . pSQL($this->cartLockName($idCart)) . '")');
        } catch (Exception $e) {
            // nada
        }
    }

    private function cartLockName($idCart)
    {
        return 'redsystpv_' . substr(md5(_DB_NAME_ . _DB_PREFIX_), 0, 12) . '_' . (int) $idCart;
    }

    /**
     * Numero de operacion nuevo: año + segundos del año + 2 digitos del intento, sin repetir
     * ninguno ya usado en esta tienda (solicitudes y cobros guardados).
     */
    public function newDsOrder($idRequest)
    {
        $now = time();
        $year = (int) date('Y', $now);
        $secs = $now - mktime(0, 0, 0, 1, 1, $year);
        $db = Db::getInstance();
        $dsOrder = '';
        for ($i = 0; $i < 300; $i++) {
            $dsOrder = sprintf('%02d%08d%02d', $year % 100, $secs + (int) floor($i / 100), ((int) $idRequest + $i) % 100);
            $used = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'redsystpv_requests` WHERE ds_order = "' . pSQL($dsOrder) . '"')
                + (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'redsystpv_transactions` WHERE ds_order = "' . pSQL($dsOrder) . '"');
            if (!$used) {
                break;
            }
        }

        return $dsOrder;
    }

    /**
     * Sube el contador de solicitudes a un numero alto si va por debajo (nunca lo baja).
     * Desde 1.5.4 el numero de operacion ya no depende del contador; esto es un seguro extra.
     */
    public function raiseRequestCounter($min = 500000)
    {
        $db = Db::getInstance();
        $current = (int) $db->getValue('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "' . pSQL(_DB_PREFIX_ . 'redsystpv_requests') . '"');
        if ($current && $current >= (int) $min) {
            return true;
        }

        return (bool) $db->execute('ALTER TABLE `' . _DB_PREFIX_ . 'redsystpv_requests` AUTO_INCREMENT = ' . (int) $min);
    }

    public function getRequestByDsOrder($dsOrder)
    {
        $dsOrder = preg_replace('/[^0-9A-Za-z]/', '', (string) $dsOrder);
        if ($dsOrder === '') { return false; }
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_requests` WHERE ds_order = "' . pSQL($dsOrder) . '"'
        );
    }

    public function getLastRequestForCart($idCart)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_requests` WHERE id_cart = ' . (int) $idCart . ' ORDER BY id_request DESC'
        );
    }

    /**
     * Ds_Order de enlaces de pago: "8" + id_link (7 digitos) + 4 digitos de intento.
     * Compatible con el formato antiguo "L00000000012".
     */
    public static function linkDsOrder($idLink)
    {
        return '8' . str_pad((string) (int) $idLink, 7, '0', STR_PAD_LEFT) . str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    public static function linkIdFromDsOrder($dsOrder)
    {
        $dsOrder = (string) $dsOrder;
        if (strpos($dsOrder, 'L') === 0) { return (int) substr($dsOrder, 1); }
        if (preg_match('/^8(\d{7})\d{4}$/', $dsOrder, $m)) { return (int) $m[1]; }
        return 0;
    }

    private function isAuthorized($resp)
    {
        return $resp >= 0 && $resp <= 99;
    }

    /* ================= RESPUESTA: pedidos normales ================= */

    public function processResponse(array $post)
    {
        $result = ['success' => false, 'message' => '', 'id_order' => 0, 'final' => false];
        $mp  = isset($post['Ds_MerchantParameters']) ? $post['Ds_MerchantParameters'] : '';
        $sig = isset($post['Ds_Signature']) ? $post['Ds_Signature'] : '';
        if (!$mp || !$sig) { $result['message'] = 'Peticion incompleta'; return $result; }

        $data = json_decode(RedsysAPI::base64UrlDecode($mp), true);
        if (!is_array($data) || !isset($data['Ds_Order'])) { $result['message'] = 'Parametros invalidos'; return $result; }

        $req = $this->getRequestByDsOrder($data['Ds_Order']);
        if ($req) {
            return $this->processRequestResponse($req, $mp, $sig, $data);
        }

        // ---- Compatibilidad: pagos iniciados con la v1.2 (Ds_Order = id_order) ----
        $order = new Order((int) $data['Ds_Order']);
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            $result['message'] = 'Pedido no encontrado'; return $result;
        }
        $result['id_order'] = (int) $order->id;

        $acc = $this->getDefaultAccount();
        if (!$acc) { $result['message'] = 'Sin cuenta configurada'; return $result; }

        if (!hash_equals(RedsysAPI::createMerchantSignatureNotif($acc['kc'], $mp), RedsysAPI::normalizeSignature($sig))) {
            $this->fraudAlert('Firma invalida en pedido ' . $order->id);
            PrestaShopLogger::addLog('Redsys: firma invalida, pedido ' . $order->id, 3);
            $result['message'] = 'Firma invalida'; return $result;
        }

        if ((int) $data['Ds_Amount'] !== (int) round($order->total_paid_tax_incl * 100)) {
            $this->fraudAlert('Importe no coincide en pedido ' . $order->id);
            $order->setCurrentState((int) Configuration::get('PS_OS_ERROR'));
            $result['message'] = 'Importe no coincide'; return $result;
        }

        $resp = (int) $data['Ds_Response'];
        $this->saveTransaction($order->id, $acc['id_account'], $order->reference, $data, $resp);
        $result['final'] = true;
        if ($this->isAuthorized($resp)) {
            $this->markExistingOrderPaid($order, $data);
            $result['success'] = true; $result['message'] = 'Pago aceptado';
        } else {
            $order->setCurrentState((int) Configuration::get('PS_OS_ERROR'));
            $result['message'] = 'Pago denegado (' . $resp . ')';
        }
        return $result;
    }

    private function processRequestResponse(array $req, $mp, $sig, array $data)
    {
        $result = ['success' => false, 'message' => '', 'id_order' => (int) $req['id_order'], 'final' => false];
        $idReq = (int) $req['id_request'];
        $tbl = _DB_PREFIX_ . 'redsystpv_requests';

        $acc = $req['id_account'] ? $this->getAccount($req['id_account']) : false;
        if (!$acc) { $acc = $this->getDefaultAccount(); }
        if (!$acc) { $result['message'] = 'Sin cuenta configurada'; return $result; }

        if (!hash_equals(RedsysAPI::createMerchantSignatureNotif($acc['kc'], $mp), RedsysAPI::normalizeSignature($sig))) {
            $this->fraudAlert('Firma invalida en solicitud ' . $req['ds_order'] . ' (carrito ' . (int) $req['id_cart'] . ')');
            PrestaShopLogger::addLog('Redsys: firma invalida, solicitud ' . $req['ds_order'], 3, null, 'Cart', (int) $req['id_cart']);
            $result['message'] = 'Firma invalida'; return $result;
        }

        // Ya procesada (llega la notificacion y el retorno del navegador): idempotente
        if ((int) $req['status'] === 1) {
            $result['success'] = true; $result['final'] = true; $result['message'] = 'Pago ya registrado';
            return $result;
        }
        if ((int) $req['status'] === 2) {
            $result['final'] = true; $result['message'] = 'Pago denegado';
            return $result;
        }

        $resp = (int) $data['Ds_Response'];
        $amountOk = (int) $data['Ds_Amount'] === (int) round((float) $req['amount'] * 100);

        if (!$amountOk || !$this->isAuthorized($resp)) {
            Db::getInstance()->execute('UPDATE `' . $tbl . '` SET status = 2, ds_response = "' . pSQL((string) $resp) . '", date_upd = NOW() WHERE id_request = ' . $idReq . ' AND status = 0');
            if (!Db::getInstance()->Affected_Rows()) { $result['final'] = true; return $result; }
            $this->saveTransaction((int) $req['id_order'], $acc['id_account'], $req['ds_order'], $data, $resp);
            if (!$amountOk) {
                $this->fraudAlert('Importe no coincide en solicitud ' . $req['ds_order'] . ' (carrito ' . (int) $req['id_cart'] . ')');
            }
            if ((int) $req['id_order']) {
                // Modo "crear pedido antes del pago": el pedido ya existe -> estado error
                $order = new Order((int) $req['id_order']);
                if (Validate::isLoadedObject($order)) { $order->setCurrentState((int) Configuration::get('PS_OS_ERROR')); }
            }
            // Modo "pedido solo si se paga": no se crea nada, el carrito sigue disponible para reintentar
            PrestaShopLogger::addLog('Redsys: pago no autorizado (' . $resp . ') solicitud ' . $req['ds_order'], 2, null, 'Cart', (int) $req['id_cart']);
            $result['final'] = true;
            $result['message'] = $amountOk ? 'Pago denegado (' . $resp . ')' : 'Importe no coincide';
            return $result;
        }

        // Pago autorizado: bloqueo atomico para no crear dos pedidos
        Db::getInstance()->execute('UPDATE `' . $tbl . '` SET status = 1, ds_response = "' . pSQL((string) $resp) . '", date_upd = NOW() WHERE id_request = ' . $idReq . ' AND status = 0');
        if (!Db::getInstance()->Affected_Rows()) {
            $result['success'] = true; $result['final'] = true; return $result;
        }

        $idOrder = (int) $req['id_order'];
        if ($idOrder) {
            $order = new Order($idOrder);
            if (Validate::isLoadedObject($order)) { $this->markExistingOrderPaid($order, $data); }
        } else {
            $idOrder = $this->createPaidOrderFromCart($req, $data);
            if ($idOrder) {
                Db::getInstance()->update('redsystpv_requests', ['id_order' => $idOrder], 'id_request = ' . $idReq);
            }
        }

        $this->saveTransaction($idOrder, $acc['id_account'], $req['ds_order'], $data, $resp);
        $this->log('Redsys: pago confirmado, solicitud ' . $req['ds_order'] . ' pedido ' . $idOrder, 1, null, 'Cart', (int) $req['id_cart']);
        $result['success'] = true; $result['final'] = true; $result['id_order'] = $idOrder; $result['message'] = 'Pago aceptado';
        return $result;
    }

    private function markExistingOrderPaid(Order $order, array $data)
    {
        $paid = $this->paidStateId();
        if ((int) $order->current_state !== $paid) {
            $order->setCurrentState($paid);
        }
        if (!$order->getOrderPaymentCollection()->count()) {
            $pay = new OrderPayment();
            $pay->order_reference = $order->reference;
            $pay->id_currency = (int) $order->id_currency;
            $pay->amount = $order->total_paid_tax_incl;
            $pay->payment_method = $this->displayName;
            $pay->conversion_rate = 1;
            $pay->transaction_id = isset($data['Ds_AuthCode']) ? $data['Ds_AuthCode'] : '';
            if (!empty($data['Ds_Card_Number'])) { $pay->card_number = '****' . substr($data['Ds_Card_Number'], -4); }
            $pay->add();
        }
    }

    /**
     * Crea el pedido (ya pagado) a partir del carrito, solo cuando Redsys confirma el cobro.
     */
    private function createPaidOrderFromCart(array $req, array $data)
    {
        $idCart = (int) $req['id_cart'];
        // Dos cobros autorizados del mismo carrito a la vez (dos pestañas, reintento): solo uno crea el pedido.
        // (La notificacion y la vuelta del cliente de un mismo cobro ya se separan antes, en processRequestResponse.)
        $this->lockCart($idCart);
        try {
            return $this->createPaidOrderFromCartLocked($req, $data);
        } finally {
            $this->unlockCart($idCart);
        }
    }

    private function createPaidOrderFromCartLocked(array $req, array $data)
    {
        $idCart = (int) $req['id_cart'];
        // Otro cobro de este mismo carrito ya creo el pedido: este es un cobro de mas
        $existing = (int) Order::getIdByCartId($idCart);
        if ($existing) {
            $this->duplicateChargeAlert($req, $data, $existing);
            return $existing;
        }

        $cart = new Cart($idCart);
        if (!Validate::isLoadedObject($cart)) {
            $this->adminAlert('Pago cobrado pero el carrito ' . $idCart . ' no existe (Ds_Order ' . $req['ds_order'] . '). Revisa el cobro en Redsys.');
            return 0;
        }
        $customer = new Customer((int) $cart->id_customer);
        $amountPaid = ((int) $data['Ds_Amount']) / 100;
        $auth = isset($data['Ds_AuthCode']) ? trim((string) $data['Ds_AuthCode']) : '';

        try {
            // Contexto necesario cuando la llamada viene del servidor de Redsys (sin sesion)
            $this->context->cart = $cart;
            $this->context->customer = $customer;
            $this->context->currency = new Currency((int) $cart->id_currency);
            $this->context->language = new Language((int) $cart->id_lang);
            if (!empty($cart->id_shop)) { $this->context->shop = new Shop((int) $cart->id_shop); }

            $this->validateOrder(
                $idCart,
                $this->paidStateId(),
                $amountPaid,
                $this->displayName,
                'Pago confirmado por Redsys. Ds_Order: ' . $req['ds_order'] . ($auth ? ' - Autorizacion: ' . $auth : ''),
                ['transaction_id' => $auth],
                (int) $cart->id_currency,
                false,
                $customer->secure_key
            );
            $idOrder = (int) $this->currentOrder;

            if ($idOrder && !empty($data['Ds_Card_Number'])) {
                $order = new Order($idOrder);
                foreach ($order->getOrderPaymentCollection() as $pay) {
                    $pay->card_number = '****' . substr($data['Ds_Card_Number'], -4);
                    $pay->update();
                }
            }
            return $idOrder;
        } catch (Exception $e) {
            // Otro cobro del mismo carrito lo ha creado mientras tanto: este es un cobro de mas
            $existing = (int) Order::getIdByCartId($idCart);
            if ($existing) {
                $this->duplicateChargeAlert($req, $data, $existing);
                return $existing;
            }
            PrestaShopLogger::addLog('Redsys: cobro OK pero error creando pedido del carrito ' . $idCart . ' - ' . $e->getMessage(), 3, null, 'Cart', $idCart);
            $this->adminAlert('Pago COBRADO pero no se pudo crear el pedido del carrito ' . $idCart . ' (Ds_Order ' . $req['ds_order'] . ', autorizacion ' . $auth . '): ' . $e->getMessage());
            return 0;
        }
    }

    /* ================= RESPUESTA: enlaces de pago ================= */

    public function processLinkResponse(array $post)
    {
        $result = ['success' => false, 'message' => '', 'id_order' => 0];
        $mp  = isset($post['Ds_MerchantParameters']) ? $post['Ds_MerchantParameters'] : '';
        $sig = isset($post['Ds_Signature']) ? $post['Ds_Signature'] : '';
        if (!$mp || !$sig) { $result['message'] = 'Peticion incompleta'; return $result; }

        $data = json_decode(RedsysAPI::base64UrlDecode($mp), true);
        $idLink = is_array($data) && isset($data['Ds_Order']) ? self::linkIdFromDsOrder($data['Ds_Order']) : 0;
        if (!$idLink) {
            $result['message'] = 'Parametros invalidos'; return $result;
        }
        $link = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_links` WHERE id_link = ' . $idLink);
        if (!$link) { $result['message'] = 'Enlace no encontrado'; return $result; }

        $acc = $link['id_account'] ? $this->getAccount($link['id_account']) : $this->getDefaultAccount();
        if (!$acc) { $result['message'] = 'Cuenta no encontrada'; return $result; }

        if (!hash_equals(RedsysAPI::createMerchantSignatureNotif($acc['kc'], $mp), RedsysAPI::normalizeSignature($sig))) {
            $this->fraudAlert('Firma invalida en enlace #' . $idLink);
            $result['message'] = 'Firma invalida'; return $result;
        }

        $resp = (int) $data['Ds_Response'];
        if ((int) $data['Ds_Amount'] !== (int) round((float) $link['amount'] * 100)) {
            $this->fraudAlert('Importe no coincide en enlace #' . $idLink);
            $resp = 9999;
        }
        $this->saveTransaction((int) $link['id_order'], $acc['id_account'], 'ENLACE-' . $idLink, $data, $resp);

        if ($resp < 0 || $resp > 99) {
            // Un enlace ya cobrado nunca vuelve a "fallido"
            Db::getInstance()->update('redsystpv_links', ['status' => 2, 'date_upd' => date('Y-m-d H:i:s')], 'id_link = ' . $idLink . ' AND status <> 1');
            $result['message'] = 'Pago denegado'; return $result;
        }

        if ((int) $link['status'] === 1) {
            $result['success'] = true; $result['id_order'] = (int) $link['id_order'];
            return $result;
        }

        Db::getInstance()->update('redsystpv_links', ['status' => 1, 'date_upd' => date('Y-m-d H:i:s')], 'id_link = ' . $idLink . ' AND status <> 1');
        if (!Db::getInstance()->Affected_Rows()) {
            $result['success'] = true; return $result;
        }
        if ((int) $link['status'] === 3) {
            $this->adminAlert('Se ha cobrado el enlace #' . $idLink . ' que estaba ANULADO (' . $link['concept'] . '). Revisa si hay que devolverlo.');
        }
        $result['success'] = true;

        if ((int) $link['create_order'] === 1 && $link['customer_email']) {
            $orderId = $this->createOrderForLink($link, $data);
            if ($orderId) {
                Db::getInstance()->update('redsystpv_links', ['id_order' => $orderId], 'id_link = ' . $idLink);
                // Vincula el cobro al pedido (para verlo en la ficha y poder devolverlo desde ahi)
                Db::getInstance()->update('redsystpv_transactions', ['id_order' => $orderId],
                    "ds_order = '" . pSQL((string) $data['Ds_Order']) . "' AND id_order = 0");
                $result['id_order'] = $orderId;
            }
        }
        return $result;
    }

    private function createOrderForLink($link, $data)
    {
        $sp = null;
        try {
            $email = trim((string) $link['customer_email']);
            $finder = new Customer();
            $customer = $finder->getByEmail($email, null, false);
            if (!$customer || !Validate::isLoadedObject($customer)) {
                $customer = new Customer();
                $parts = preg_split('/\s+/', trim((string) $link['customer_name']), 2);
                $customer->firstname = !empty($parts[0]) ? $parts[0] : 'Cliente';
                $customer->lastname  = !empty($parts[1]) ? $parts[1] : 'Web';
                $customer->email = $email;
                $customer->is_guest = 1;
                $customer->passwd = password_hash(Tools::passwdGen(16), PASSWORD_BCRYPT);
                $customer->id_shop = (int) $this->context->shop->id;
                $customer->id_lang = (int) $this->context->language->id;
                $customer->id_default_group = (int) Configuration::get('PS_GUEST_GROUP');
                $customer->groupBox = [(int) Configuration::get('PS_GUEST_GROUP')];
                if (!$customer->add()) { return 0; }
            }

            $addrId = (int) Address::getFirstCustomerAddressId((int) $customer->id);
            if (!$addrId) {
                $a = new Address();
                $a->id_customer = (int) $customer->id;
                $a->alias = 'Pago TPV';
                $a->firstname = $customer->firstname;
                $a->lastname = $customer->lastname;
                $a->address1 = 'Pago electronico (enlace TPV)';
                $a->city = 'Online';
                $a->postcode = '00000';
                $a->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
                // Paises como Espana exigen NIF en la direccion: valor generico para el cobro por enlace
                if (Country::isNeedDniByCountryId($a->id_country)) { $a->dni = '00000000T'; }
                $a->add();
                $addrId = (int) $a->id;
            }

            $idCurrency = (int) $link['id_currency'];
            if (!$idCurrency) { $idCurrency = (int) Currency::getIdByIsoCode('EUR'); }
            if (!$idCurrency) { $idCurrency = (int) Configuration::get('PS_CURRENCY_DEFAULT'); }

            $this->fixLinkProduct();
            $pid = $this->getLinkProductId();
            if (!$pid) { throw new Exception('No se ha podido obtener el producto de cobro por enlace'); }

            $cart = new Cart();
            $cart->id_shop = (int) $this->context->shop->id;
            $cart->id_shop_group = (int) $this->context->shop->id_shop_group;
            $cart->id_customer = (int) $customer->id;
            $cart->id_currency = $idCurrency;
            $cart->id_lang = (int) $this->context->language->id;
            $cart->id_address_delivery = $addrId;
            $cart->id_address_invoice = $addrId;
            $cart->secure_key = $customer->secure_key;
            $cart->add();

            // Precio solo para este carrito (no se toca el precio del producto)
            $sp = new SpecificPrice();
            $sp->id_product = $pid;
            $sp->id_product_attribute = 0;
            $sp->id_shop = (int) $this->context->shop->id;
            $sp->id_shop_group = 0;
            $sp->id_currency = 0;
            $sp->id_country = 0;
            $sp->id_group = 0;
            $sp->id_customer = 0;
            $sp->id_cart = (int) $cart->id;
            $sp->price = (float) $link['amount'];
            $sp->from_quantity = 1;
            $sp->reduction = 0;
            $sp->reduction_tax = 1;
            $sp->reduction_type = 'amount';
            $sp->from = '0000-00-00 00:00:00';
            $sp->to = '0000-00-00 00:00:00';
            $sp->add();

            $cart->updateQty(1, $pid, 0, false, 'up', $addrId, null, false, true);

            $this->context->cart = $cart;
            $this->context->customer = $customer;
            $this->context->currency = new Currency($idCurrency);

            $this->validateOrder(
                (int) $cart->id,
                $this->paidStateId(),
                ((int) $data['Ds_Amount']) / 100,
                $this->displayName . ' (enlace)',
                'Cobro por enlace: ' . $link['concept'],
                ['transaction_id' => isset($data['Ds_AuthCode']) ? (string) $data['Ds_AuthCode'] : ''],
                $idCurrency, false, $customer->secure_key
            );
            $orderId = (int) $this->currentOrder;
            $sp->delete();
            return $orderId;
        } catch (Exception $e) {
            if ($sp && $sp->id) { $sp->delete(); }
            $this->adminAlert('Enlace #' . (int) $link['id_link'] . ' COBRADO pero no se pudo crear el pedido: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Producto "Cobro TPV por enlace": virtual (sin transportista), inactivo y oculto.
     */
    public function fixLinkProduct()
    {
        $pid = $this->getLinkProductId();
        if (!$pid) { return false; }
        Db::getInstance()->update('product', ['is_virtual' => 1, 'visibility' => 'none', 'price' => 0, 'reference' => pSQL(self::LINK_PRODUCT_REF)], 'id_product = ' . $pid);
        Db::getInstance()->update('product_shop', ['visibility' => 'none', 'price' => 0], 'id_product = ' . $pid);
        StockAvailable::setProductOutOfStock($pid, 1);
        return true;
    }

    private function saveTransaction($idOrder, $idAccount, $ref, $data, $resp)
    {
        Db::getInstance()->insert('redsystpv_transactions', [
            'id_order'     => (int) $idOrder,
            'id_account'   => (int) $idAccount,
            'ds_order'     => pSQL(isset($data['Ds_Order']) ? (string) $data['Ds_Order'] : ''),
            'order_ref'    => pSQL((string) $ref),
            'amount'       => ((int) $data['Ds_Amount']) / 100,
            'auth_code'    => pSQL(isset($data['Ds_AuthCode']) ? trim((string) $data['Ds_AuthCode']) : ''),
            'card_number'  => pSQL(isset($data['Ds_Card_Number']) ? substr((string) $data['Ds_Card_Number'], -4) : ''),
            'card_brand'   => pSQL(isset($data['Ds_Card_Brand']) ? (string) $data['Ds_Card_Brand'] : ''),
            'card_type'    => pSQL(isset($data['Ds_Card_Type']) ? (string) $data['Ds_Card_Type'] : ''),
            'paymethod'    => pSQL(isset($data['Ds_ProcessedPayMethod']) ? (string) $data['Ds_ProcessedPayMethod'] : ''),
            'ds_response'  => pSQL((string) $resp),
            'date_add'     => date('Y-m-d H:i:s'),
        ]);
    }

    public function fraudAlert($detail)
    {
        if (!Configuration::get('REDSYS_TPV_FRAUD_ALERT')) { return; }
        $this->sendShopMail('[Redsys] ALERTA de seguridad', $detail);
    }

    /**
     * Aviso al email de la tienda (cobros sin pedido, devoluciones fallidas...).
     */
    public function adminAlert($detail)
    {
        PrestaShopLogger::addLog('Redsys: ' . $detail, 3);
        $this->sendShopMail('[Redsys] Revisar operacion', $detail);
    }

    private function sendShopMail($subject, $detail)
    {
        $to = Configuration::get('PS_SHOP_EMAIL');
        if (!$to) { return; }
        $vars = ['{detail}' => $detail, '{shop_name}' => Configuration::get('PS_SHOP_NAME'), '{date}' => date('d/m/Y H:i:s')];
        foreach (['es', 'en'] as $iso) {
            $idLang = (int) Language::getIdByIso($iso);
            if ($idLang && Mail::Send($idLang, 'fraud', $subject, $vars, $to, null, null, null, null, null, _PS_MODULE_DIR_ . $this->name . '/mails/')) {
                break;
            }
        }
    }

    /**
     * Formato de precio compatible con PS 1.7.6+ / 8 / 9 (Tools::displayPrice ya no existe en PS 9).
     */
    public function formatPrice($amount, $idCurrency = 0)
    {
        $currency = $idCurrency ? new Currency((int) $idCurrency) : null;
        if (!$currency || !Validate::isLoadedObject($currency)) {
            $currency = Currency::getDefaultCurrency();
        }
        try {
            if (method_exists($this->context, 'getCurrentLocale') && $this->context->getCurrentLocale()) {
                return $this->context->getCurrentLocale()->formatPrice((float) $amount, $currency->iso_code);
            }
        } catch (Exception $e) {
        }
        return number_format((float) $amount, 2, ',', '.') . ' ' . $currency->iso_code;
    }

    /* ================= DEVOLUCIONES (REST, transaccion tipo 3) ================= */

    /**
     * Datos del cobro Redsys de un pedido: Ds_Order original, cuenta, importe cobrado, devuelto y disponible.
     */
    public function getRefundInfo($idOrder)
    {
        $idOrder = (int) $idOrder;
        $tx = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_transactions`
             WHERE id_order = ' . $idOrder . " AND ds_response <> '' AND CAST(ds_response AS SIGNED) BETWEEN 0 AND 99
             ORDER BY id_transaction DESC"
        );
        if (!$tx) { return false; }

        $dsOrder = !empty($tx['ds_order']) ? $tx['ds_order'] : '';
        if (!$dsOrder) {
            $req = Db::getInstance()->getRow(
                'SELECT ds_order FROM `' . _DB_PREFIX_ . 'redsystpv_requests` WHERE id_order = ' . $idOrder . ' AND status = 1 ORDER BY id_request DESC'
            );
            if ($req) {
                $dsOrder = $req['ds_order'];
            } elseif (strpos((string) $tx['order_ref'], 'ENLACE-') === 0) {
                $dsOrder = 'L' . str_pad((string) (int) substr($tx['order_ref'], 7), 11, '0', STR_PAD_LEFT);
            } else {
                $dsOrder = str_pad((string) $idOrder, 12, '0', STR_PAD_LEFT);
            }
        }

        $refunded = (float) Db::getInstance()->getValue(
            'SELECT IFNULL(SUM(amount), 0) FROM `' . _DB_PREFIX_ . 'redsystpv_refunds` WHERE id_order = ' . $idOrder . ' AND success = 1'
        );
        $paid = (float) $tx['amount'];
        return [
            'ds_order'   => $dsOrder,
            'id_account' => (int) $tx['id_account'],
            'paid'       => $paid,
            'refunded'   => $refunded,
            'refundable' => max(0, round($paid - $refunded, 2)),
            'auth_code'  => $tx['auth_code'],
            'card'       => $tx['card_number'],
            'paymethod'  => $tx['paymethod'],
        ];
    }

    /**
     * En devoluciones Redsys responde 0900 si es correcta (0000-0099 tambien se acepta).
     */
    private function isRefundOk($resp)
    {
        if ($resp === null || $resp === '') { return false; }
        $r = (int) $resp;
        return ($r >= 0 && $r <= 99) || $r === 900;
    }

    public function refundOrder($idOrder, $amount, $origin = 'manual')
    {
        $order = new Order((int) $idOrder);
        if (!Validate::isLoadedObject($order)) { return ['success' => false, 'message' => 'Pedido no encontrado']; }

        $info = $this->getRefundInfo($order->id);
        if (!$info) { return ['success' => false, 'message' => 'Este pedido no tiene un cobro Redsys confirmado']; }

        $acc = $info['id_account'] ? $this->getAccount($info['id_account']) : false;
        if (!$acc) { $acc = $this->getDefaultAccount(); }
        if (!$acc) { return ['success' => false, 'message' => 'Sin cuenta Redsys configurada']; }

        $amount = round((float) $amount, 2);
        $amountCents = (int) round($amount * 100);
        $maxCents = (int) round($info['refundable'] * 100);
        if ($amountCents <= 0 || $amountCents > $maxCents) {
            return ['success' => false, 'message' => 'Importe no valido. Maximo a devolver: ' . $this->formatPrice($info['refundable'], $order->id_currency)];
        }

        $params = [
            'DS_MERCHANT_AMOUNT' => (string) $amountCents,
            'DS_MERCHANT_ORDER' => $info['ds_order'],
            'DS_MERCHANT_MERCHANTCODE' => RedsysAPI::digits($acc['fuc']),
            'DS_MERCHANT_TERMINAL' => RedsysAPI::digits($acc['terminal']) ?: '1',
            'DS_MERCHANT_CURRENCY' => RedsysAPI::digits($acc['currency']) ?: '978',
            'DS_MERCHANT_TRANSACTIONTYPE' => '3',
        ];
        $mp = RedsysAPI::createMerchantParameters($params);
        $sig = RedsysAPI::createMerchantSignature($acc['kc'], $mp);
        $body = json_encode(['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $mp, 'Ds_Signature' => $sig]);

        $url = $acc['environment'] ? 'https://sis.redsys.es/sis/rest/trataPeticionREST' : 'https://sis-t.redsys.es:25443/sis/rest/trataPeticionREST';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        $success = false;
        $authCode = '';
        $errorMsg = $err ? 'Sin conexion con Redsys: ' . $err : 'Respuesta vacia de Redsys';
        if ($raw) {
            $res = json_decode($raw, true);
            if (isset($res['errorCode'])) {
                $errorMsg = 'Redsys ha rechazado la devolucion (' . $res['errorCode'] . ')';
            } elseif (isset($res['Ds_MerchantParameters'], $res['Ds_Signature'])) {
                $d = json_decode(RedsysAPI::base64UrlDecode($res['Ds_MerchantParameters']), true);
                $exp = RedsysAPI::createMerchantSignatureNotif($acc['kc'], $res['Ds_MerchantParameters']);
                if (!hash_equals($exp, RedsysAPI::normalizeSignature($res['Ds_Signature']))) {
                    $errorMsg = 'Firma de respuesta no valida';
                } elseif ($this->isRefundOk(is_array($d) && isset($d['Ds_Response']) ? $d['Ds_Response'] : null)) {
                    $success = true;
                    $authCode = isset($d['Ds_AuthCode']) ? trim((string) $d['Ds_AuthCode']) : '';
                } else {
                    $errorMsg = 'Devolucion denegada (codigo ' . (is_array($d) && isset($d['Ds_Response']) ? $d['Ds_Response'] : '?') . ')';
                }
            } else {
                $errorMsg = 'Respuesta no reconocida: ' . substr($raw, 0, 150);
            }
        }

        Db::getInstance()->insert('redsystpv_refunds', [
            'id_order' => (int) $order->id,
            'amount' => $amount,
            'success' => $success ? 1 : 0,
            'response' => pSQL((string) ($raw ?: $err)),
            'auth_code' => pSQL($authCode),
            'date_add' => date('Y-m-d H:i:s'),
        ]);

        if (!$success) {
            PrestaShopLogger::addLog('Redsys devolucion fallida pedido ' . $order->id . ': ' . $errorMsg, 3, null, 'Order', (int) $order->id);
            return ['success' => false, 'message' => $errorMsg];
        }

        $this->log('Redsys devolucion ' . $amount . ' pedido ' . $order->id . ' (' . $origin . ') auth ' . $authCode, 1, null, 'Order', (int) $order->id);

        // Devolucion total -> estado "Reembolsado" (si no lo esta ya)
        $refundState = (int) Configuration::get('PS_OS_REFUND');
        if ($amountCents >= $maxCents && (int) $order->current_state !== $refundState && $origin !== 'status') {
            $order->setCurrentState($refundState, isset($this->context->employee) ? (int) $this->context->employee->id : 0);
        }
        return [
            'success' => true,
            'message' => 'Devolucion de ' . $this->formatPrice($amount, $order->id_currency) . ' realizada' . ($authCode ? ' (autorizacion ' . $authCode . ')' : ''),
        ];
    }

    /* ================= HOOKS ================= */

    public function hookPaymentOptions($params)
    {
        if (!$this->active || !$this->isVisibleForVisitor()) { return; }
        $acc = $this->getDefaultAccount();
        if (!$acc) { return; }

        $cart = isset($params['cart']) ? $params['cart'] : $this->context->cart;
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $min = (float) Configuration::get('REDSYS_TPV_MIN_AMOUNT');
        $max = (float) Configuration::get('REDSYS_TPV_MAX_AMOUNT');
        if (($min > 0 && $total < $min) || ($max > 0 && $total > $max)) { return; }

        $idLang = (int) $this->context->language->id;
        $titles = [
            'card'  => Configuration::get('REDSYS_TPV_TITLE_CARD', $idLang) ?: 'Pago con tarjeta',
            'bizum' => Configuration::get('REDSYS_TPV_TITLE_BIZUM', $idLang) ?: 'Pago con Bizum',
            'all'   => Configuration::get('REDSYS_TPV_TITLE_ALL', $idLang) ?: 'Tarjeta o Bizum',
        ];
        $this->context->smarty->assign([
            'rs_description' => nl2br(htmlspecialchars(trim((string) Configuration::get('REDSYS_TPV_DESCRIPTION', $idLang)), ENT_QUOTES, 'UTF-8')),
        ]);
        $info = $this->context->smarty->fetch('module:redsystpv/views/templates/hook/payment_info.tpl');
        $showLogo = (bool) Configuration::get('REDSYS_TPV_SHOW_LOGO');

        $options = [];
        foreach ($this->checkoutMethods($acc) as $method) {
            $option = new PaymentOption();
            if (method_exists($option, 'setModuleName')) { $option->setModuleName($this->name); }
            $option->setCallToActionText($titles[$method])
                ->setAction($this->context->link->getModuleLink($this->name, 'validation', ['method' => $method], true));
            if (trim(strip_tags($info)) !== '') { $option->setAdditionalInformation($info); }
            if ($showLogo) { $option->setLogo($this->getLogoUrl($method === 'bizum' ? 'bizum' : 'card')); }
            $options[] = $option;
        }
        return $options;
    }

    public function hookPaymentReturn($params)
    {
        if (!$this->active) { return; }
        $order = isset($params['order']) ? $params['order'] : null;
        if (!Validate::isLoadedObject($order)) { return; }
        $this->context->smarty->assign([
            'order_state' => $order->current_state,
            'order_reference' => $order->reference,
            'os_pending' => (int) Configuration::get('REDSYS_TPV_OS_PENDING'),
        ]);
        return $this->fetch('module:redsystpv/views/templates/hook/payment_return.tpl');
    }

    /**
     * Panel en la ficha del pedido (PS 1.7.7+ / 8 / 9 reciben id_order; PS < 1.7.7 recibe id_order u order).
     */
    public function hookDisplayAdminOrderSide($params)
    {
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if (!$idOrder && isset($params['order']) && is_object($params['order'])) { $idOrder = (int) $params['order']->id; }
        if (!$idOrder) { return ''; }

        $txs = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_transactions` WHERE id_order = ' . $idOrder . ' ORDER BY id_transaction DESC'
        );
        if (!$txs) { return ''; }
        $order = new Order($idOrder);
        $refunds = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_refunds` WHERE id_order = ' . $idOrder . ' ORDER BY id_refund DESC'
        );
        $info = $this->getRefundInfo($idOrder);

        foreach ($txs as &$t) {
            $t['amount_fmt'] = $this->formatPrice($t['amount'], $order->id_currency);
            $t['ok'] = $t['ds_response'] !== '' && (int) $t['ds_response'] >= 0 && (int) $t['ds_response'] <= 99;
        }
        unset($t);
        foreach ($refunds as &$r) {
            $r['amount_fmt'] = $this->formatPrice($r['amount'], $order->id_currency);
        }
        unset($r);

        $this->context->smarty->assign([
            'rs_id_order' => $idOrder,
            'rs_txs' => $txs,
            'rs_refunds' => $refunds,
            'rs_info' => $info,
            'rs_paid_fmt' => $info ? $this->formatPrice($info['paid'], $order->id_currency) : '',
            'rs_refunded_fmt' => $info ? $this->formatPrice($info['refunded'], $order->id_currency) : '',
            'rs_refundable_fmt' => $info ? $this->formatPrice($info['refundable'], $order->id_currency) : '',
            'rs_refundable' => $info ? number_format($info['refundable'], 2, '.', '') : '0.00',
            'rs_ajax_url' => $this->context->link->getAdminLink('AdminRedsysRefund', true, [], ['ajax' => 1, 'action' => 'refund']),
            'rs_legacy' => version_compare(_PS_VERSION_, '1.7.7.0', '<'),
            'rs_currency_sign' => (new Currency((int) $order->id_currency))->sign,
        ]);
        return $this->display(__FILE__, 'views/templates/hook/admin_order_side.tpl');
    }

    public function hookDisplayAdminOrder($params)
    {
        // Solo para PS < 1.7.7 (en 1.7.7+ se usa displayAdminOrderSide)
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) { return ''; }
        return $this->hookDisplayAdminOrderSide($params);
    }

    /**
     * Al pasar el pedido a "Reembolsado" se devuelve en Redsys lo que quede pendiente (opcion).
     * Nota: este hook recibe id_order y newOrderStatus (no recibe el objeto order).
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        if (!Configuration::get('REDSYS_TPV_AUTO_REFUND')) { return; }
        $state = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if (!$idOrder || !Validate::isLoadedObject($state)) { return; }
        if ((int) $state->id !== (int) Configuration::get('PS_OS_REFUND')) { return; }
        $info = $this->getRefundInfo($idOrder);
        if ($info && $info['refundable'] > 0) {
            $res = $this->refundOrder($idOrder, $info['refundable'], 'status');
            if (!$res['success']) {
                $this->adminAlert('Devolucion automatica fallida en pedido ' . $idOrder . ': ' . $res['message']);
            }
        }
    }

    /**
     * Al crear una factura por abono (reembolso parcial / estandar / devolucion de productos)
     * se devuelve el mismo importe en Redsys (opcion).
     */
    public function hookActionOrderSlipAdd($params)
    {
        if (!Configuration::get('REDSYS_TPV_SLIP_REFUND')) { return; }
        $order = isset($params['order']) ? $params['order'] : null;
        if (!Validate::isLoadedObject($order)) { return; }
        $info = $this->getRefundInfo($order->id);
        if (!$info || $info['refundable'] <= 0) { return; }

        $slip = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'order_slip` WHERE id_order = ' . (int) $order->id . ' ORDER BY id_order_slip DESC'
        );
        if (!$slip) { return; }
        $amount = round((float) $slip['total_products_tax_incl'] + (float) $slip['total_shipping_tax_incl'], 2);
        if ($amount <= 0) { return; }
        $amount = min($amount, $info['refundable']);

        $res = $this->refundOrder($order->id, $amount, 'slip');
        if (!$res['success']) {
            $this->adminAlert('La factura por abono #' . (int) $slip['id_order_slip'] . ' del pedido ' . $order->id . ' NO se ha devuelto en Redsys: ' . $res['message']);
        }
    }

    /* ================= CONFIGURACION ================= */

    /**
     * Valores por defecto de la configuracion (los textos son multidioma).
     */
    public static function configDefaults()
    {
        return [
            'REDSYS_TPV_IFRAME' => 0,
            'REDSYS_TPV_FRAUD_ALERT' => 1,
            'REDSYS_TPV_AUTO_REFUND' => 0,
            'REDSYS_TPV_LINK_CREATE_ORDER' => 1,
            'REDSYS_TPV_ORDER_AFTER_PAYMENT' => 1,
            'REDSYS_TPV_SLIP_REFUND' => 0,
            'REDSYS_TPV_SHOW_CARD' => 1,
            'REDSYS_TPV_SHOW_BIZUM' => 1,
            'REDSYS_TPV_SINGLE_OPTION' => 0,
            'REDSYS_TPV_SHOW_LOGO' => 1,
            'REDSYS_TPV_LOGO_CARD' => '',
            'REDSYS_TPV_LOGO_BIZUM' => '',
            'REDSYS_TPV_MIN_AMOUNT' => 0,
            'REDSYS_TPV_MAX_AMOUNT' => 0,
            'REDSYS_TPV_TEST_IPS' => '',
            'REDSYS_TPV_DROP_ON_UNINSTALL' => 0,
            'REDSYS_TPV_LOG_ALL' => 0,
            'REDSYS_TPV_OS_PAID' => 0,
        ];
    }

    public static function langDefaults()
    {
        return [
            'REDSYS_TPV_TITLE_CARD'  => ['es' => 'Pago con tarjeta', 'en' => 'Pay by card'],
            'REDSYS_TPV_TITLE_BIZUM' => ['es' => 'Pago con Bizum', 'en' => 'Pay with Bizum'],
            'REDSYS_TPV_TITLE_ALL'   => ['es' => 'Tarjeta o Bizum', 'en' => 'Card or Bizum'],
            'REDSYS_TPV_DESCRIPTION' => [
                'es' => 'Pago seguro a traves de la pasarela de tu banco. Seras redirigido para completar el pago.',
                'en' => 'Secure payment through the bank gateway. You will be redirected to complete the payment.',
            ],
        ];
    }

    /**
     * Crea los valores que falten. Con $force = true restablece todos a los de fabrica.
     */
    public function installConfig($force = false)
    {
        foreach (self::configDefaults() as $k => $v) {
            if ($force || Configuration::get($k) === false) {
                Configuration::updateValue($k, $v);
            }
        }
        foreach (self::langDefaults() as $k => $texts) {
            $vals = [];
            foreach (Language::getLanguages(false) as $l) {
                $current = Configuration::get($k, (int) $l['id_lang']);
                if (!$force && $current !== false && $current !== '') { $vals[(int) $l['id_lang']] = $current; continue; }
                $vals[(int) $l['id_lang']] = isset($texts[$l['iso_code']]) ? $texts[$l['iso_code']] : $texts['es'];
            }
            Configuration::updateValue($k, $vals);
        }
        return true;
    }

    public function upgradeTo150()
    {
        $ok = $this->installTables() && $this->installConfig();
        if (!is_dir($this->logoDir())) { @mkdir($this->logoDir(), 0755, true); }
        return $ok;
    }

    /* ================= RESETEO ================= */

    /**
     * Borra datos del modulo. $what: tx (transacciones/devoluciones/intentos), links, accounts, config.
     * Se usa DELETE (no TRUNCATE) para conservar los contadores: asi no se repiten numeros
     * de pedido ya usados en Redsys (evita SIS0051 tras resetear).
     * Los pedidos de PrestaShop NO se tocan.
     */
    public function resetData(array $what)
    {
        $db = Db::getInstance();
        $done = [];
        if (in_array('tx', $what, true)) {
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'redsystpv_transactions`');
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'redsystpv_refunds`');
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'redsystpv_requests`');
            $done[] = 'tx';
        }
        if (in_array('links', $what, true)) {
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'redsystpv_links`');
            $done[] = 'links';
        }
        if (in_array('accounts', $what, true)) {
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'redsystpv_accounts`');
            $done[] = 'accounts';
        }
        if (in_array('config', $what, true)) {
            $this->deleteLogo('card');
            $this->deleteLogo('bizum');
            $this->installConfig(true);
            $done[] = 'config';
        }
        PrestaShopLogger::addLog('Redsys: reseteo del modulo (' . implode(', ', $done) . ')', 2);
        return $done;
    }

    private function dropAll()
    {
        foreach (['accounts', 'transactions', 'refunds', 'links', 'requests'] as $t) {
            Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'redsystpv_' . $t . '`');
        }
        $this->deleteLogo('card');
        $this->deleteLogo('bizum');
        foreach (array_merge(array_keys(self::configDefaults()), array_keys(self::langDefaults())) as $k) {
            Configuration::deleteByName($k);
        }
    }

    /* ================= LOGOS DEL METODO DE PAGO ================= */

    public function logoDir()
    {
        return _PS_IMG_DIR_ . 'redsystpv/';
    }

    /**
     * URL del logo: el subido por el comercio o el SVG por defecto del modulo.
     */
    public function getLogoUrl($type)
    {
        $type = $type === 'bizum' ? 'bizum' : 'card';
        $file = (string) Configuration::get('REDSYS_TPV_LOGO_' . strtoupper($type));
        if ($file && is_file($this->logoDir() . $file)) {
            return $this->context->link->getMediaLink(_PS_IMG_ . 'redsystpv/' . $file);
        }
        return $this->context->link->getMediaLink($this->getPathUri() . 'views/img/' . $type . '.svg');
    }

    public function hasCustomLogo($type)
    {
        $file = (string) Configuration::get('REDSYS_TPV_LOGO_' . strtoupper($type === 'bizum' ? 'bizum' : 'card'));
        return $file && is_file($this->logoDir() . $file);
    }

    /**
     * Guarda una imagen subida ajustandola a max 200x40 px (sin deformar, conservando transparencia).
     * Devuelve '' si todo va bien o el mensaje de error.
     */
    public function saveLogo($type, array $file)
    {
        $type = $type === 'bizum' ? 'bizum' : 'card';
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) { return ''; }
        if ($file['size'] > 2 * 1024 * 1024) { return 'La imagen supera 2 MB.'; }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return 'Formato no valido. Usa PNG, JPG, GIF o WEBP.';
        }
        $src = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$src) { return 'No se ha podido leer la imagen.'; }

        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, 200 / $w, 40 / $h);
        $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        if (!is_dir($this->logoDir()) && !@mkdir($this->logoDir(), 0755, true)) {
            return 'No se puede escribir en ' . $this->logoDir();
        }
        $name = $type . '_' . time() . '.png';
        if (!imagepng($dst, $this->logoDir() . $name, 9)) { return 'No se ha podido guardar la imagen.'; }
        imagedestroy($src); imagedestroy($dst);

        $this->deleteLogo($type);
        Configuration::updateValue('REDSYS_TPV_LOGO_' . strtoupper($type), $name);
        return '';
    }

    public function deleteLogo($type)
    {
        $key = 'REDSYS_TPV_LOGO_' . strtoupper($type === 'bizum' ? 'bizum' : 'card');
        $file = (string) Configuration::get($key);
        if ($file && is_file($this->logoDir() . $file)) { @unlink($this->logoDir() . $file); }
        Configuration::updateValue($key, '');
    }

    /* ================= METODOS DE PAGO ================= */

    /**
     * Opciones que se muestran en el checkout segun la cuenta: card / bizum / all.
     */
    public function checkoutMethods(array $acc = null)
    {
        // Se decide solo con los interruptores de "Pago en la tienda"
        $card = (bool) Configuration::get('REDSYS_TPV_SHOW_CARD');
        $bizum = (bool) Configuration::get('REDSYS_TPV_SHOW_BIZUM');
        if ($card && $bizum) {
            return Configuration::get('REDSYS_TPV_SINGLE_OPTION') ? ['all'] : ['card', 'bizum'];
        }
        if ($bizum) { return ['bizum']; }
        if ($card) { return ['card']; }
        return [];
    }

    /**
     * v1.5.3: pasa de "metodos de la cuenta + Bizum separado" a interruptores directos.
     */
    public function upgradeTo153()
    {
        $acc = $this->getDefaultAccount();
        $pm = $acc && in_array($acc['paymethods'], ['card', 'all', 'bizum'], true) ? $acc['paymethods'] : 'card';
        Configuration::updateValue('REDSYS_TPV_SHOW_CARD', $pm === 'bizum' ? 0 : 1);
        Configuration::updateValue('REDSYS_TPV_SHOW_BIZUM', $pm === 'card' ? 0 : 1);
        $split = Configuration::get('REDSYS_TPV_SPLIT_BIZUM');
        Configuration::updateValue('REDSYS_TPV_SINGLE_OPTION', ($pm === 'all' && $split !== false && !(int) $split) ? 1 : 0);
        Configuration::deleteByName('REDSYS_TPV_SPLIT_BIZUM');
        return $this->installConfig();
    }

    /**
     * Valor de DS_MERCHANT_PAYMETHODS para cada opcion (null = no se envia, salen todos los del terminal).
     */
    public static function payMethodCode($method)
    {
        if ($method === 'card') { return 'C'; }
        if ($method === 'bizum') { return 'z'; }
        return null;
    }

    private function isVisibleForVisitor()
    {
        $ips = trim((string) Configuration::get('REDSYS_TPV_TEST_IPS'));
        if ($ips === '') { return true; }
        $list = array_filter(array_map('trim', preg_split('/[\s,;]+/', $ips)));
        return in_array(Tools::getRemoteAddr(), $list, true);
    }

    /* ================= ENLACES DE PAGO ================= */

    public function getLink($idLink)
    {
        return Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'redsystpv_links` WHERE id_link = ' . (int) $idLink);
    }

    public function getLinkUrl(array $link)
    {
        return $this->context->link->getModuleLink($this->name, 'link', ['token' => $link['token']], true, null, (int) $link['id_shop'] ?: null);
    }

    /**
     * Envia el enlace de pago al email del cliente.
     */
    public function sendLinkEmail($idLink)
    {
        $link = $this->getLink($idLink);
        if (!$link || !Validate::isEmail($link['customer_email'])) { return false; }
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $vars = [
            '{customer_name}' => $link['customer_name'] ?: '',
            '{concept}' => $link['concept'],
            '{amount}' => $this->formatPrice($link['amount'], (int) $link['id_currency']),
            '{url}' => $this->getLinkUrl($link),
            '{expire}' => $link['date_expire'] ? date('d/m/Y', strtotime($link['date_expire'])) : '-',
            '{shop_name}' => Configuration::get('PS_SHOP_NAME'),
        ];
        $iso = Language::getIsoById($idLang);
        $dir = _PS_MODULE_DIR_ . $this->name . '/mails/';
        if (!is_file($dir . $iso . '/payment_link.html')) {
            $idLang = (int) Language::getIdByIso('es') ?: $idLang;
        }
        return (bool) Mail::Send(
            $idLang, 'payment_link', 'Enlace de pago: ' . $link['concept'], $vars,
            $link['customer_email'], $link['customer_name'] ?: null, null, null, null, null, $dir
        );
    }

    /* ================= BACK OFFICE ================= */

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        require_once __DIR__ . '/classes/RedsysTpvAdmin.php';
        $admin = new RedsysTpvAdmin($this);
        $forms = $admin->run();
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $forms
            : $output . $forms . $panel;
    }

    public function getUpdater()
    {
        return new RedsystpvUpdater($this);
    }

    /** Aviso al servidor de actualizaciones cada 6 horas (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    public function orderAdminLink($idOrder)
    {
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            return $this->context->link->getAdminLink('AdminOrders', true, ['route' => 'admin_orders_view', 'orderId' => (int) $idOrder]);
        }
        return $this->context->link->getAdminLink('AdminOrders') . '&id_order=' . (int) $idOrder . '&vieworder';
    }

    /**
     * Acciones extra del listado de enlaces (HelperList busca displayXxxLink en el modulo).
     */
    public function displayCopyLink($token, $id, $name = null)
    {
        $link = $this->getLink($id);
        if (!$link) { return ''; }
        $url = $this->getLinkUrl($link);
        return '<a href="#" title="Copiar URL" onclick="navigator.clipboard.writeText(' . htmlspecialchars(json_encode($url), ENT_QUOTES, 'UTF-8')
            . ').then(function(){ if (typeof showSuccessMessage === \'function\') { showSuccessMessage(\'URL copiada\'); } else { alert(\'URL copiada\'); } }); return false;">'
            . '<i class="icon-copy"></i> Copiar URL</a>';
    }

    public function displaySendLink($token, $id, $name = null)
    {
        $link = $this->getLink($id);
        if (!$link || !$link['customer_email'] || (int) $link['status'] === 1) { return ''; }
        $href = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name, 'rs_section' => 'links', 'rs_sendlink' => (int) $id]);
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" title="Enviar por email"><i class="icon-envelope"></i> Enviar al cliente</a>';
    }

    public function displayOpenLink($token, $id, $name = null)
    {
        $link = $this->getLink($id);
        if (!$link) { return ''; }
        return '<a href="' . htmlspecialchars($this->getLinkUrl($link), ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" title="Abrir"><i class="icon-external-link"></i> Abrir página de pago</a>';
    }
}
