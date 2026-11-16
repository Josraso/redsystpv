<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * Configuracion del modulo (Modulos > Configurar) con componentes nativos de PrestaShop:
 * HelperForm, HelperList, switches, alertas y menu lateral list-group.
 * No crea entradas en el menu lateral del back office.
 */
class RedsysTpvAdmin
{
    /** @var RedsysTpv */
    private $m;
    /** @var Context */
    private $ctx;
    private $section;
    private $errors = [];
    private $confirmations = [];
    private $warnings = [];

    const T_ACC = 'redsystpv_accounts';
    const T_LINK = 'redsystpv_links';
    const T_TX = 'redsystpv_transactions';
    const T_RF = 'redsystpv_refunds';

    const LINK_PENDING = 0;
    const LINK_PAID = 1;
    const LINK_FAILED = 2;
    const LINK_CANCELLED = 3;

    public function __construct(RedsysTpv $module)
    {
        $this->m = $module;
        $this->ctx = Context::getContext();
        $s = (string) Tools::getValue('rs_section', 'accounts');
        $this->section = array_key_exists($s, $this->sections()) ? $s : 'accounts';
    }

    private function sections()
    {
        return [
            'accounts'     => ['Cuentas TPV', 'icon-credit-card'],
            'checkout'     => ['Pago en la tienda', 'icon-shopping-cart'],
            'links'        => ['Enlaces de pago', 'icon-link'],
            'orders'       => ['Pedidos y devoluciones', 'icon-undo'],
            'transactions' => ['Transacciones', 'icon-list-ul'],
            'maintenance'  => ['Mantenimiento', 'icon-wrench'],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* URLs                                                               */
    /* ------------------------------------------------------------------ */

    private function token()
    {
        return Tools::getAdminTokenLite('AdminModules');
    }

    /**
     * URL absoluta de la configuracion del modulo. En PS 1.7.7+/8/9 PrestaShop la convierte
     * a la ruta Symfony con su token; en versiones antiguas es la URL legacy con token.
     * HelperForm/HelperList anaden despues sus propios parametros (&token=..., &updateX...).
     */
    private function index($section = null, array $extra = [])
    {
        $params = array_merge(['configure' => $this->m->name, 'rs_section' => $section ?: $this->section], $extra);
        return $this->ctx->link->getAdminLink('AdminModules', true, [], $params);
    }

    private function url($section = null, array $extra = [])
    {
        return $this->index($section, $extra);
    }

    private function redirect($section, $conf, array $extra = [])
    {
        Tools::redirectAdmin($this->url($section, array_merge(['rs_conf' => $conf], $extra)));
    }

    /* ------------------------------------------------------------------ */
    /* Entrada                                                            */
    /* ------------------------------------------------------------------ */

    public function run()
    {
        $this->process();
        $this->loadConfirmation();

        $html = '';
        foreach ($this->errors as $e) { $html .= $this->m->displayError($e); }
        foreach ($this->warnings as $w) { $html .= $this->m->displayWarning($w); }
        foreach ($this->confirmations as $c) { $html .= $this->m->displayConfirmation($c); }

        $method = 'render' . ucfirst($this->section);
        return $html . '<div class="row">'
            . '<div class="col-lg-2 col-md-3">' . $this->renderMenu() . '</div>'
            . '<div class="col-lg-10 col-md-9">' . $this->$method() . '</div>'
            . '</div>';
    }

    private function renderMenu()
    {
        $acc = $this->m->getDefaultAccount();
        $html = '<div class="list-group">';
        foreach ($this->sections() as $key => $s) {
            $html .= '<a href="' . $this->e($this->url($key)) . '" class="list-group-item' . ($key === $this->section ? ' active' : '') . '">'
                . '<i class="' . $s[1] . '"></i> ' . $this->e($s[0]) . '</a>';
        }
        $html .= '</div>';
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-info-circle"></i> Estado</div>';
        if ($acc) {
            $html .= '<p><strong>' . $this->e($acc['name']) . '</strong><br>'
                . ($acc['environment'] ? '<span class="label label-success">PRODUCCIÓN</span>' : '<span class="label label-warning">PRUEBAS</span>')
                . '</p>';
        } else {
            $html .= '<p><span class="label label-danger">Sin cuenta activa</span></p>';
        }
        if (trim((string) Configuration::get('REDSYS_TPV_TEST_IPS')) !== '') {
            $html .= '<p><span class="label label-info">Visible solo para IPs de prueba</span></p>';
        }
        $html .= '<p class="text-muted small">v' . $this->e($this->m->version) . '</p></div>';
        return $html;
    }

    private function loadConfirmation()
    {
        $msgs = [
            'acc_saved' => 'Cuenta guardada.',
            'acc_deleted' => 'Cuenta eliminada.',
            'acc_default' => 'Cuenta predeterminada actualizada.',
            'acc_status' => 'Estado de la cuenta actualizado.',
            'checkout_saved' => 'Opciones de pago guardadas.',
            'logo_deleted' => 'Logo eliminado: se usará el logo por defecto.',
            'link_saved' => 'Enlace de pago guardado.',
            'link_saved_sent' => 'Enlace de pago guardado y enviado al cliente.',
            'link_deleted' => 'Enlace de pago eliminado.',
            'link_sent' => 'Enlace enviado al cliente por email.',
            'orders_saved' => 'Opciones guardadas.',
            'reset_done' => 'Reseteo realizado.',
            'uninstall_saved' => 'Opción de desinstalación guardada.',
            'logs_saved' => 'Opción de registros guardada.',
        ];
        $c = (string) Tools::getValue('rs_conf');
        if (isset($msgs[$c])) { $this->confirmations[] = $msgs[$c]; }
        if ($c === 'link_send_failed') { $this->errors[] = 'El enlace se ha guardado, pero no se ha podido enviar el email (revisa la configuración de correo de la tienda).'; }
    }

    /* ------------------------------------------------------------------ */
    /* Procesado de acciones                                              */
    /* ------------------------------------------------------------------ */

    private function process()
    {
        // Cuentas
        if (Tools::isSubmit('submitRsAccount')) { $this->saveAccount(); }
        elseif (Tools::isSubmit('delete' . self::T_ACC)) { $this->deleteAccount((int) Tools::getValue('id_account')); }
        elseif (Tools::isSubmit('status' . self::T_ACC)) { $this->toggleAccount((int) Tools::getValue('id_account')); }
        elseif (Tools::getValue('rs_default')) { $this->setDefaultAccount((int) Tools::getValue('rs_default')); }
        // Pago en la tienda
        elseif (Tools::isSubmit('submitRsCheckout')) { $this->saveCheckout(); }
        elseif (Tools::getValue('rs_deletelogo')) {
            $this->m->deleteLogo(Tools::getValue('rs_deletelogo') === 'bizum' ? 'bizum' : 'card');
            $this->redirect('checkout', 'logo_deleted');
        }
        // Enlaces
        elseif (Tools::isSubmit('submitRsLink')) { $this->saveLink(); }
        elseif (Tools::isSubmit('delete' . self::T_LINK)) {
            Db::getInstance()->delete(self::T_LINK, 'id_link = ' . (int) Tools::getValue('id_link'));
            $this->redirect('links', 'link_deleted');
        } elseif (Tools::getValue('rs_sendlink')) {
            $ok = $this->m->sendLinkEmail((int) Tools::getValue('rs_sendlink'));
            $this->redirect('links', $ok ? 'link_sent' : 'link_send_failed');
        }
        // Pedidos y devoluciones
        elseif (Tools::isSubmit('submitRsOrders')) { $this->saveOrders(); }
        // Mantenimiento
        elseif (Tools::isSubmit('submitRsReset')) { $this->doReset(); }
        elseif (Tools::isSubmit('submitRsUninstall')) {
            Configuration::updateValue('REDSYS_TPV_DROP_ON_UNINSTALL', (int) Tools::getValue('REDSYS_TPV_DROP_ON_UNINSTALL'));
            $this->redirect('maintenance', 'uninstall_saved');
        } elseif (Tools::isSubmit('submitRsLogs')) {
            Configuration::updateValue('REDSYS_TPV_LOG_ALL', (int) (bool) Tools::getValue('REDSYS_TPV_LOG_ALL'));
            $this->redirect('maintenance', 'logs_saved');
        } elseif (Tools::isSubmit('submitRsTestConn')) { $this->testConnection(); }
    }

    /* ================================================================== */
    /* CUENTAS                                                            */
    /* ================================================================== */

    private function renderAccounts()
    {
        if (Tools::isSubmit('add' . self::T_ACC) || Tools::isSubmit('update' . self::T_ACC) || ($this->errors && Tools::isSubmit('submitRsAccount'))) {
            return $this->renderAccountForm();
        }

        $notif = $this->ctx->link->getModuleLink($this->m->name, 'notification', [], true);
        $html = '<div class="alert alert-info"><p><strong>URL de notificación</strong> (el módulo la envía en cada pago; no hace falta configurarla en el portal de Redsys, pero puedes ponerla como respaldo):</p>'
            . '<p><code>' . $this->e($notif) . '</code></p></div>';

        $rows = $this->m->getAccounts();
        if (!$rows) {
            $html .= '<div class="alert alert-warning">Todavía no hay ninguna cuenta. Añade la cuenta que te ha dado tu banco (código FUC, terminal y clave SHA-256) para activar el pago.</div>';
        }
        $fields = [
            'id_account' => ['title' => 'ID', 'class' => 'fixed-width-xs', 'align' => 'center', 'search' => false, 'orderby' => false],
            'name' => ['title' => 'Nombre', 'search' => false, 'orderby' => false],
            'fuc' => ['title' => 'FUC', 'search' => false, 'orderby' => false],
            'terminal' => ['title' => 'Terminal', 'class' => 'fixed-width-sm', 'align' => 'center', 'search' => false, 'orderby' => false],
            'environment' => ['title' => 'Entorno', 'align' => 'center', 'callback' => 'cbEnvironment', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'is_default' => ['title' => 'Predeterminada', 'align' => 'center', 'callback' => 'cbDefault', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'active' => ['title' => 'Activa', 'align' => 'center', 'active' => 'status', 'type' => 'bool', 'search' => false, 'orderby' => false],
        ];
        $html .= $this->renderList($rows, $fields, self::T_ACC, 'id_account', 'Cuentas TPV', ['edit', 'delete'], [
            'new' => ['href' => $this->url('accounts', ['add' . self::T_ACC => 1]), 'desc' => 'Añadir cuenta'],
        ]);
        return $html;
    }

    private function renderAccountForm()
    {
        $id = (int) Tools::getValue('id_account');
        $acc = $id ? $this->m->getAccount($id) : null;
        $v = function ($k, $def = '') use ($acc) {
            if (Tools::isSubmit('submitRsAccount')) { return Tools::getValue($k, $def); }
            return $acc && isset($acc[$k]) ? $acc[$k] : $def;
        };
        $isFirst = !$this->m->getAccounts();

        $form = ['form' => [
            'legend' => ['title' => $acc ? 'Editar cuenta: ' . $acc['name'] : 'Nueva cuenta TPV', 'icon' => 'icon-credit-card'],
            'input' => [
                ['type' => 'hidden', 'name' => 'id_account'],
                ['type' => 'text', 'label' => 'Nombre interno', 'name' => 'name', 'required' => true, 'class' => 'fixed-width-xxl', 'desc' => 'Solo para identificarla en el panel (ej: "Caixabank tienda").'],
                ['type' => 'switch', 'label' => 'Entorno de producción', 'name' => 'environment', 'is_bool' => true, 'values' => $this->onOff('environment'),
                    'desc' => 'Desactivado = entorno de PRUEBAS (sis-t.redsys.es). Actívalo solo cuando el banco te dé los datos reales.'],
                ['type' => 'text', 'label' => 'Código de comercio (FUC)', 'name' => 'fuc', 'required' => true, 'class' => 'fixed-width-lg', 'maxlength' => 9],
                ['type' => 'text', 'label' => 'Terminal', 'name' => 'terminal', 'required' => true, 'class' => 'fixed-width-sm', 'maxlength' => 3],
                ['type' => 'text', 'label' => 'Clave secreta SHA-256', 'name' => 'kc', 'required' => true, 'class' => 'fixed-width-xxl',
                    'desc' => 'Clave de 32 caracteres del portal de Redsys (Administración > Comercio > Ver clave). En pruebas suele ser sq7HjrUOBfKmC576ILgskD5srU870gJ7.'],
                ['type' => 'select', 'label' => 'Moneda', 'name' => 'currency', 'options' => ['query' => [
                    ['id' => '978', 'name' => 'EUR - Euro'],
                    ['id' => '840', 'name' => 'USD - Dólar'],
                    ['id' => '826', 'name' => 'GBP - Libra'],
                    ['id' => '756', 'name' => 'CHF - Franco suizo'],
                ], 'id' => 'id', 'name' => 'name']],
                ['type' => 'text', 'label' => 'Nombre del comercio', 'name' => 'merchant_name', 'class' => 'fixed-width-xxl', 'maxlength' => 25,
                    'desc' => 'Opcional. Se muestra en la página del banco. Sin acentos ni símbolos (máx. 25).'],
                ['type' => 'switch', 'label' => 'Predeterminada', 'name' => 'is_default', 'is_bool' => true, 'values' => $this->onOff('is_default'),
                    'desc' => 'La cuenta que se usa en el checkout y en los enlaces sin cuenta asignada.'],
                ['type' => 'switch', 'label' => 'Activa', 'name' => 'active', 'is_bool' => true, 'values' => $this->onOff('active')],
            ],
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsAccount'],
            'buttons' => [['href' => $this->url('accounts'), 'title' => 'Volver', 'icon' => 'process-icon-back']],
        ]];
        $values = [
            'id_account' => $id,
            'name' => $v('name'),
            'environment' => (int) $v('environment', 0),
            'fuc' => $v('fuc'),
            'terminal' => $v('terminal', '1'),
            'kc' => $v('kc'),
            'paymethods' => $v('paymethods', 'card'),
            'currency' => $v('currency', '978'),
            'merchant_name' => $v('merchant_name'),
            'is_default' => (int) $v('is_default', $isFirst ? 1 : 0),
            'active' => (int) $v('active', 1),
        ];
        return $this->renderForm($form, $values, 'submitRsAccount', self::T_ACC, 'id_account');
    }

    private function saveAccount()
    {
        $id = (int) Tools::getValue('id_account');
        $name = trim((string) Tools::getValue('name'));
        $fuc = RedsysAPI::digits(Tools::getValue('fuc'));
        $terminal = RedsysAPI::digits(Tools::getValue('terminal'));
        $kc = trim((string) Tools::getValue('kc'));
        $currency = RedsysAPI::digits(Tools::getValue('currency'));

        if ($name === '') { $this->errors[] = 'Indica un nombre para la cuenta.'; }
        if ($fuc === '' || strlen($fuc) > 9) { $this->errors[] = 'El código de comercio (FUC) debe tener hasta 9 dígitos.'; }
        if ($terminal === '' || strlen($terminal) > 3) { $this->errors[] = 'El terminal debe ser un número de 1 a 3 dígitos.'; }
        $key = base64_decode($kc, true);
        if ($key === false || strlen($key) !== 24) {
            $this->errors[] = 'La clave secreta no es válida: debe ser la clave SHA-256 de 32 caracteres que aparece en el portal de Redsys.';
        }
        if ($this->errors) { return; }

        $data = [
            'name' => pSQL($name),
            'fuc' => pSQL($fuc),
            'terminal' => pSQL($terminal),
            'kc' => pSQL($kc),
            'environment' => (int) Tools::getValue('environment'),
            'currency' => pSQL($currency ?: '978'),
            'merchant_name' => pSQL(RedsysAPI::ascii(Tools::getValue('merchant_name'), 25)),
            'active' => (int) Tools::getValue('active'),
            'date_upd' => date('Y-m-d H:i:s'),
        ];
        if ($id) {
            Db::getInstance()->update(self::T_ACC, $data, 'id_account = ' . $id);
        } else {
            $data['transaction_type'] = '0';
            $data['paymethods'] = 'all';
            $data['date_add'] = date('Y-m-d H:i:s');
            $data['id_shop'] = (int) $this->ctx->shop->id;
            Db::getInstance()->insert(self::T_ACC, $data);
            $id = (int) Db::getInstance()->Insert_ID();
        }
        $hasDefault = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::T_ACC . '` WHERE is_default = 1 AND id_account <> ' . $id);
        if ((int) Tools::getValue('is_default') || !$hasDefault) {
            $this->setDefaultAccount($id, false);
        }
        $this->redirect('accounts', 'acc_saved');
    }

    private function deleteAccount($id)
    {
        Db::getInstance()->delete(self::T_ACC, 'id_account = ' . (int) $id);
        if (!Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::T_ACC . '` WHERE is_default = 1')) {
            $first = (int) Db::getInstance()->getValue('SELECT id_account FROM `' . _DB_PREFIX_ . self::T_ACC . '` ORDER BY id_account ASC');
            if ($first) { Db::getInstance()->update(self::T_ACC, ['is_default' => 1], 'id_account = ' . $first); }
        }
        $this->redirect('accounts', 'acc_deleted');
    }

    private function toggleAccount($id)
    {
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::T_ACC . '` SET active = 1 - active WHERE id_account = ' . (int) $id);
        $this->redirect('accounts', 'acc_status');
    }

    private function setDefaultAccount($id, $redirect = true)
    {
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::T_ACC . '` SET is_default = 0');
        Db::getInstance()->update(self::T_ACC, ['is_default' => 1], 'id_account = ' . (int) $id);
        if ($redirect) { $this->redirect('accounts', 'acc_default'); }
    }

    public function cbEnvironment($value, $row)
    {
        return (int) $value ? '<span class="label label-success">Producción</span>' : '<span class="label label-warning">Pruebas</span>';
    }

    public function cbPaymethods($value, $row)
    {
        $l = ['card' => 'Tarjeta', 'all' => 'Tarjeta y Bizum', 'bizum' => 'Bizum'];
        return $this->e(isset($l[$value]) ? $l[$value] : $value);
    }

    public function cbDefault($value, $row)
    {
        if ((int) $value) { return '<i class="icon-star" style="color:#f0ad4e"></i>'; }
        return '<a class="btn btn-default btn-xs" href="' . $this->e($this->url('accounts', ['rs_default' => (int) $row['id_account']])) . '">Usar esta</a>';
    }

    /* ================================================================== */
    /* PAGO EN LA TIENDA                                                  */
    /* ================================================================== */

    private function renderCheckout()
    {
        $logoInput = function ($type, $label) {
            $custom = $this->m->hasCustomLogo($type);
            $img = '<img src="' . $this->e($this->m->getLogoUrl($type)) . '" alt="" style="max-height:40px;background:#fff;padding:4px;border:1px solid #ddd">';
            return [
                'type' => 'file', 'label' => $label, 'name' => 'logo_' . $type,
                'image' => $img,
                'delete_url' => $custom ? $this->url('checkout', ['rs_deletelogo' => $type]) : null,
                'desc' => ($custom ? 'Logo personalizado. ' : 'Logo por defecto. ')
                    . 'Recomendado: PNG transparente, rectangular, de 160 × 40 px. Si subes una imagen más grande se ajusta sola a un máximo de 200 × 40 px.',
            ];
        };

        $form = ['form' => [
            'legend' => ['title' => 'Cómo se muestra el pago en el checkout', 'icon' => 'icon-shopping-cart'],
            'input' => [
                ['type' => 'switch', 'label' => 'Pago con tarjeta', 'name' => 'REDSYS_TPV_SHOW_CARD', 'is_bool' => true, 'values' => $this->onOff('show_card'),
                    'desc' => 'Muestra la opción de pagar con tarjeta en el checkout.'],
                ['type' => 'switch', 'label' => 'Pago con Bizum', 'name' => 'REDSYS_TPV_SHOW_BIZUM', 'is_bool' => true, 'values' => $this->onOff('show_bizum'),
                    'desc' => 'Muestra la opción de pagar con Bizum. Bizum tiene que estar dado de alta por el banco en tu terminal.'],
                ['type' => 'switch', 'label' => 'Unir tarjeta y Bizum en una sola opción', 'name' => 'REDSYS_TPV_SINGLE_OPTION', 'is_bool' => true, 'values' => $this->onOff('single'),
                    'desc' => 'Solo si están activadas las dos. Desactivado (recomendado): salen "Pago con tarjeta" y "Pago con Bizum" por separado. Activado: una sola opción y el cliente elige en la página del banco.'],
                ['type' => 'text', 'label' => 'Título: tarjeta', 'name' => 'REDSYS_TPV_TITLE_CARD', 'lang' => true, 'class' => 'fixed-width-xxl'],
                ['type' => 'text', 'label' => 'Título: Bizum', 'name' => 'REDSYS_TPV_TITLE_BIZUM', 'lang' => true, 'class' => 'fixed-width-xxl'],
                ['type' => 'text', 'label' => 'Título: opción única', 'name' => 'REDSYS_TPV_TITLE_ALL', 'lang' => true, 'class' => 'fixed-width-xxl',
                    'desc' => 'Se usa cuando la opción de Bizum separado está desactivada.'],
                ['type' => 'textarea', 'label' => 'Texto al seleccionar el pago', 'name' => 'REDSYS_TPV_DESCRIPTION', 'lang' => true, 'rows' => 3,
                    'desc' => 'Se muestra debajo de la opción al marcarla. Déjalo vacío para no mostrar nada.'],
                ['type' => 'switch', 'label' => 'Mostrar logo', 'name' => 'REDSYS_TPV_SHOW_LOGO', 'is_bool' => true, 'values' => $this->onOff('logo')],
                $logoInput('card', 'Logo tarjeta'),
                $logoInput('bizum', 'Logo Bizum'),
                ['type' => 'text', 'label' => 'Importe mínimo', 'name' => 'REDSYS_TPV_MIN_AMOUNT', 'class' => 'fixed-width-sm', 'suffix' => $this->currencySign(),
                    'desc' => 'No mostrar el pago por debajo de este importe. 0 = sin mínimo.'],
                ['type' => 'text', 'label' => 'Importe máximo', 'name' => 'REDSYS_TPV_MAX_AMOUNT', 'class' => 'fixed-width-sm', 'suffix' => $this->currencySign(),
                    'desc' => '0 = sin máximo.'],
                ['type' => 'text', 'label' => 'Mostrar solo a estas IPs', 'name' => 'REDSYS_TPV_TEST_IPS', 'class' => 'fixed-width-xxl',
                    'desc' => 'Para probar en la tienda real sin que lo vean los clientes. Separa varias con comas. Vacío = visible para todos. Tu IP actual: <strong>' . $this->e(Tools::getRemoteAddr()) . '</strong>'],
                ['type' => 'switch', 'label' => 'Pago dentro de la tienda (iframe)', 'name' => 'REDSYS_TPV_IFRAME', 'is_bool' => true, 'values' => $this->onOff('iframe'),
                    'desc' => 'Muestra la página del banco dentro de la tienda. Algunos bancos y la autenticación 3D Secure funcionan mejor sin iframe.'],
            ],
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsCheckout'],
        ]];

        $values = [];
        foreach (['REDSYS_TPV_SHOW_CARD', 'REDSYS_TPV_SHOW_BIZUM', 'REDSYS_TPV_SINGLE_OPTION', 'REDSYS_TPV_SHOW_LOGO', 'REDSYS_TPV_IFRAME', 'REDSYS_TPV_TEST_IPS'] as $k) {
            $values[$k] = Tools::getValue($k, Configuration::get($k));
        }
        foreach (['REDSYS_TPV_MIN_AMOUNT', 'REDSYS_TPV_MAX_AMOUNT'] as $k) {
            $values[$k] = Tools::getValue($k, (float) Configuration::get($k));
        }
        foreach (['REDSYS_TPV_TITLE_CARD', 'REDSYS_TPV_TITLE_BIZUM', 'REDSYS_TPV_TITLE_ALL', 'REDSYS_TPV_DESCRIPTION'] as $k) {
            foreach (Language::getLanguages(false) as $l) {
                $values[$k][(int) $l['id_lang']] = Tools::getValue($k . '_' . $l['id_lang'], Configuration::get($k, (int) $l['id_lang']));
            }
        }
        $values['logo_card'] = '';
        $values['logo_bizum'] = '';

        $methods = $this->m->checkoutMethods();
        $labels = ['card' => 'Pago con tarjeta', 'bizum' => 'Pago con Bizum', 'all' => 'Una sola opción (tarjeta o Bizum)'];
        $html = $methods
            ? '<div class="alert alert-info">En el checkout se mostrará: <strong>' . $this->e(implode(' + ', array_map(function ($x) use ($labels) { return $labels[$x]; }, $methods))) . '</strong>.</div>'
            : '<div class="alert alert-warning">Tarjeta y Bizum están desactivados: el pago con Redsys no aparecerá en el checkout.</div>';
        return $html . $this->renderForm($form, $values, 'submitRsCheckout');
    }

    private function saveCheckout()
    {
        $min = (float) str_replace(',', '.', (string) Tools::getValue('REDSYS_TPV_MIN_AMOUNT'));
        $max = (float) str_replace(',', '.', (string) Tools::getValue('REDSYS_TPV_MAX_AMOUNT'));
        if ($min < 0 || $max < 0 || ($max > 0 && $min > $max)) {
            $this->errors[] = 'Revisa los importes mínimo y máximo.';
        }
        $ips = trim((string) Tools::getValue('REDSYS_TPV_TEST_IPS'));
        foreach (array_filter(array_map('trim', preg_split('/[\s,;]+/', $ips))) as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) { $this->errors[] = 'IP no válida: ' . $ip; }
        }
        if ($this->errors) { return; }
        foreach (['card', 'bizum'] as $type) {
            if (!empty($_FILES['logo_' . $type]['tmp_name'])) {
                $err = $this->m->saveLogo($type, $_FILES['logo_' . $type]);
                if ($err) { $this->errors[] = ($type === 'card' ? 'Logo tarjeta: ' : 'Logo Bizum: ') . $err; }
            }
        }
        if ($this->errors) { return; }

        Configuration::updateValue('REDSYS_TPV_SHOW_CARD', (int) Tools::getValue('REDSYS_TPV_SHOW_CARD'));
        Configuration::updateValue('REDSYS_TPV_SHOW_BIZUM', (int) Tools::getValue('REDSYS_TPV_SHOW_BIZUM'));
        Configuration::updateValue('REDSYS_TPV_SINGLE_OPTION', (int) Tools::getValue('REDSYS_TPV_SINGLE_OPTION'));
        Configuration::updateValue('REDSYS_TPV_SHOW_LOGO', (int) Tools::getValue('REDSYS_TPV_SHOW_LOGO'));
        Configuration::updateValue('REDSYS_TPV_IFRAME', (int) Tools::getValue('REDSYS_TPV_IFRAME'));
        Configuration::updateValue('REDSYS_TPV_MIN_AMOUNT', $min);
        Configuration::updateValue('REDSYS_TPV_MAX_AMOUNT', $max);
        Configuration::updateValue('REDSYS_TPV_TEST_IPS', implode(', ', array_filter(array_map('trim', preg_split('/[\s,;]+/', $ips)))));
        foreach (['REDSYS_TPV_TITLE_CARD', 'REDSYS_TPV_TITLE_BIZUM', 'REDSYS_TPV_TITLE_ALL', 'REDSYS_TPV_DESCRIPTION'] as $k) {
            $vals = [];
            foreach (Language::getLanguages(false) as $l) {
                $vals[(int) $l['id_lang']] = strip_tags((string) Tools::getValue($k . '_' . $l['id_lang']));
            }
            Configuration::updateValue($k, $vals);
        }
        $this->redirect('checkout', 'checkout_saved');
    }

    /* ================================================================== */
    /* ENLACES DE PAGO                                                    */
    /* ================================================================== */

    private function renderLinks()
    {
        if (Tools::isSubmit('add' . self::T_LINK) || Tools::isSubmit('update' . self::T_LINK) || ($this->errors && Tools::isSubmit('submitRsLink'))) {
            return $this->renderLinkForm();
        }
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::T_LINK . '` ORDER BY id_link DESC LIMIT 1000');
        $fields = [
            'id_link' => ['title' => 'ID', 'class' => 'fixed-width-xs', 'align' => 'center', 'search' => false, 'orderby' => false],
            'concept' => ['title' => 'Concepto', 'search' => false, 'orderby' => false, 'maxlength' => 60],
            'amount' => ['title' => 'Importe', 'align' => 'text-right', 'callback' => 'cbLinkAmount', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'customer_email' => ['title' => 'Cliente', 'callback' => 'cbLinkCustomer', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'status' => ['title' => 'Estado', 'align' => 'center', 'callback' => 'cbLinkStatus', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'date_expire' => ['title' => 'Caduca', 'callback' => 'cbDate', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'id_order' => ['title' => 'Pedido', 'align' => 'center', 'callback' => 'cbOrder', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'date_add' => ['title' => 'Creado', 'callback' => 'cbDate', 'callback_object' => $this, 'search' => false, 'orderby' => false],
        ];
        return $this->renderList($rows, $fields, self::T_LINK, 'id_link', 'Enlaces de pago', ['edit', 'copy', 'open', 'send', 'delete'], [
            'new' => ['href' => $this->url('links', ['add' . self::T_LINK => 1]), 'desc' => 'Nuevo enlace de pago'],
        ], true);
    }

    private function renderLinkForm()
    {
        $id = (int) Tools::getValue('id_link');
        $link = $id ? $this->m->getLink($id) : null;
        $paid = $link && (int) $link['status'] === self::LINK_PAID;
        $v = function ($k, $def = '') use ($link) {
            if (Tools::isSubmit('submitRsLink')) { return Tools::getValue($k, $def); }
            return $link && isset($link[$k]) && $link[$k] !== null ? $link[$k] : $def;
        };

        $accOptions = [['id' => 0, 'name' => 'Cuenta predeterminada']];
        foreach ($this->m->getAccounts() as $a) {
            $accOptions[] = ['id' => (int) $a['id_account'], 'name' => $a['name'] . ($a['environment'] ? '' : ' (pruebas)')];
        }

        $inputs = [['type' => 'hidden', 'name' => 'id_link']];
        if ($link) {
            $url = $this->m->getLinkUrl($link);
            $inputs[] = ['type' => 'html', 'label' => 'URL del enlace', 'name' => 'rs_link_url',
                'html_content' => '<div class="input-group"><input type="text" class="form-control" readonly value="' . $this->e($url) . '" onclick="this.select()">'
                    . '<span class="input-group-btn"><button type="button" class="btn btn-default" onclick="navigator.clipboard.writeText(' . $this->e(json_encode($url)) . ');if(typeof showSuccessMessage===\'function\'){showSuccessMessage(\'URL copiada\');}"><i class="icon-copy"></i> Copiar</button>'
                    . '<a class="btn btn-default" target="_blank" rel="noopener" href="' . $this->e($url) . '"><i class="icon-external-link"></i> Abrir</a></span></div>'];
        }
        $inputs = array_merge($inputs, [
            ['type' => 'text', 'label' => 'Concepto', 'name' => 'concept', 'required' => true, 'maxlength' => 125,
                'desc' => 'Lo verá el cliente en la página de pago y en el banco.'],
            ['type' => 'text', 'label' => 'Importe', 'name' => 'amount', 'required' => true, 'class' => 'fixed-width-md', 'suffix' => $this->currencySign(), 'readonly' => $paid,
                'desc' => $paid ? 'El enlace ya está cobrado: el importe no se puede cambiar.' : ''],
            ['type' => 'select', 'label' => 'Cuenta TPV', 'name' => 'id_account', 'options' => ['query' => $accOptions, 'id' => 'id', 'name' => 'name'], 'disabled' => $paid],
            ['type' => 'date', 'label' => 'Caduca el', 'name' => 'date_expire', 'desc' => 'Opcional. Después de esa fecha el enlace deja de funcionar.'],
        ]);
        if ($link && !$paid) {
            $inputs[] = ['type' => 'select', 'label' => 'Estado', 'name' => 'status', 'options' => ['query' => [
                ['id' => self::LINK_PENDING, 'name' => 'Activo (pendiente de pago)'],
                ['id' => self::LINK_CANCELLED, 'name' => 'Anulado (no se puede pagar)'],
            ], 'id' => 'id', 'name' => 'name'], 'desc' => (int) $link['status'] === self::LINK_FAILED ? 'El último intento de pago falló. Al guardarlo como "Activo" el cliente puede volver a intentarlo.' : ''];
        } elseif ($paid) {
            $inputs[] = ['type' => 'html', 'label' => 'Estado', 'name' => 'rs_status_html', 'html_content' => '<p class="form-control-static">' . $this->cbLinkStatus(self::LINK_PAID, $link) . '</p>'];
        }
        $inputs = array_merge($inputs, [
            ['type' => 'text', 'label' => 'Nombre del cliente', 'name' => 'customer_name', 'class' => 'fixed-width-xxl'],
            ['type' => 'text', 'label' => 'Email del cliente', 'name' => 'customer_email', 'class' => 'fixed-width-xxl'],
            ['type' => 'switch', 'label' => 'Crear pedido al cobrar', 'name' => 'create_order', 'is_bool' => true, 'values' => $this->onOff('create_order'), 'disabled' => $paid,
                'desc' => 'Crea un pedido en PrestaShop a nombre del cliente (como invitado si no existe). Requiere email.'],
        ]);
        if (!$paid) {
            $inputs[] = ['type' => 'switch', 'label' => 'Enviar por email al guardar', 'name' => 'send_email', 'is_bool' => true, 'values' => $this->onOff('send_email'),
                'desc' => 'Envía al cliente un email con el enlace de pago.'];
        }

        $form = ['form' => [
            'legend' => ['title' => $link ? 'Editar enlace de pago #' . $id : 'Nuevo enlace de pago', 'icon' => 'icon-link'],
            'input' => $inputs,
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsLink'],
            'buttons' => [['href' => $this->url('links'), 'title' => 'Volver', 'icon' => 'process-icon-back']],
        ]];
        $expire = $v('date_expire');
        $values = [
            'id_link' => $id,
            'concept' => $v('concept'),
            'amount' => $link && !Tools::isSubmit('submitRsLink') ? number_format((float) $link['amount'], 2, '.', '') : $v('amount'),
            'id_account' => (int) $v('id_account', 0),
            'date_expire' => $expire ? substr($expire, 0, 10) : '',
            'status' => (int) ($link && (int) $link['status'] === self::LINK_FAILED && !Tools::isSubmit('submitRsLink') ? self::LINK_PENDING : $v('status', 0)),
            'customer_name' => $v('customer_name'),
            'customer_email' => $v('customer_email'),
            'create_order' => (int) $v('create_order', (int) Configuration::get('REDSYS_TPV_LINK_CREATE_ORDER')),
            'send_email' => (int) Tools::getValue('send_email', 0),
        ];
        return $this->renderForm($form, $values, 'submitRsLink', self::T_LINK, 'id_link');
    }

    private function saveLink()
    {
        $id = (int) Tools::getValue('id_link');
        $link = $id ? $this->m->getLink($id) : null;
        $paid = $link && (int) $link['status'] === self::LINK_PAID;

        $concept = trim(strip_tags((string) Tools::getValue('concept')));
        $amount = round((float) str_replace(',', '.', (string) Tools::getValue('amount')), 2);
        $email = trim((string) Tools::getValue('customer_email'));
        $name = trim(strip_tags((string) Tools::getValue('customer_name')));
        $expire = trim((string) Tools::getValue('date_expire'));
        $createOrder = (int) Tools::getValue('create_order');
        $send = !$paid && (int) Tools::getValue('send_email');

        if ($concept === '') { $this->errors[] = 'Indica el concepto.'; }
        if (!$paid && $amount <= 0) { $this->errors[] = 'El importe debe ser mayor que 0.'; }
        if ($email !== '' && !Validate::isEmail($email)) { $this->errors[] = 'El email del cliente no es válido.'; }
        if (($createOrder || $send) && $email === '') { $this->errors[] = 'Para crear el pedido o enviar el enlace hace falta el email del cliente.'; }
        if ($expire !== '' && !Validate::isDate($expire)) { $this->errors[] = 'La fecha de caducidad no es válida.'; }
        if ($this->errors) { return; }

        $data = [
            'concept' => pSQL($concept),
            'customer_name' => pSQL($name),
            'customer_email' => pSQL($email),
            'date_expire' => $expire !== '' ? pSQL(substr($expire, 0, 10) . ' 23:59:59') : null,
            'date_upd' => date('Y-m-d H:i:s'),
        ];
        if (!$paid) {
            $data['amount'] = $amount;
            $data['id_account'] = (int) Tools::getValue('id_account');
            $data['create_order'] = $createOrder;
        }
        if ($link && !$paid) {
            $data['status'] = (int) Tools::getValue('status') === self::LINK_CANCELLED ? self::LINK_CANCELLED : self::LINK_PENDING;
        }

        if ($link) {
            Db::getInstance()->update(self::T_LINK, $data, 'id_link = ' . $id, 0, true);
        } else {
            $idCur = (int) Currency::getIdByIsoCode('EUR') ?: (int) Configuration::get('PS_CURRENCY_DEFAULT');
            $data += [
                'token' => pSQL(bin2hex(random_bytes(16))),
                'id_currency' => $idCur,
                'id_shop' => (int) $this->ctx->shop->id,
                'status' => self::LINK_PENDING,
                'date_add' => date('Y-m-d H:i:s'),
            ];
            Db::getInstance()->insert(self::T_LINK, $data, true);
            $id = (int) Db::getInstance()->Insert_ID();
        }

        if ($send) {
            $ok = $this->m->sendLinkEmail($id);
            $this->redirect('links', $ok ? 'link_saved_sent' : 'link_send_failed', ['id_link' => $id, 'update' . self::T_LINK => 1]);
        }
        $this->redirect('links', 'link_saved', ['id_link' => $id, 'update' . self::T_LINK => 1]);
    }

    public function cbLinkAmount($value, $row)
    {
        return $this->e($this->m->formatPrice($value, (int) $row['id_currency']));
    }

    public function cbLinkCustomer($value, $row)
    {
        $out = $this->e((string) $row['customer_name']);
        if ($row['customer_email']) { $out .= ($out ? '<br>' : '') . '<small class="text-muted">' . $this->e($row['customer_email']) . '</small>'; }
        return $out ?: '—';
    }

    public function cbLinkStatus($value, $row)
    {
        $expired = !empty($row['date_expire']) && strtotime($row['date_expire']) < time() && (int) $value !== self::LINK_PAID;
        if ($expired) { return '<span class="label label-default">Caducado</span>'; }
        switch ((int) $value) {
            case self::LINK_PAID: return '<span class="label label-success">Cobrado</span>';
            case self::LINK_FAILED: return '<span class="label label-danger">Pago fallido</span>';
            case self::LINK_CANCELLED: return '<span class="label label-default">Anulado</span>';
            default: return '<span class="label label-warning">Pendiente</span>';
        }
    }

    public function cbDate($value, $row)
    {
        return $value && $value !== '0000-00-00 00:00:00' ? $this->e(date('d/m/Y', strtotime($value))) : '—';
    }

    public function cbOrder($value, $row)
    {
        if (!(int) $value) { return '—'; }
        return '<a href="' . $this->e($this->m->orderAdminLink((int) $value)) . '">#' . (int) $value . '</a>';
    }

    /* ================================================================== */
    /* PEDIDOS Y DEVOLUCIONES                                             */
    /* ================================================================== */

    private function renderOrders()
    {
        $form = ['form' => [
            'legend' => ['title' => 'Pedidos y devoluciones', 'icon' => 'icon-undo'],
            'input' => [
                ['type' => 'switch', 'label' => 'Crear el pedido solo si el pago se confirma', 'name' => 'REDSYS_TPV_ORDER_AFTER_PAYMENT', 'is_bool' => true, 'values' => $this->onOff('oap'),
                    'desc' => 'Recomendado. Si el pago falla o se cancela no se crea ningún pedido y el cliente conserva su carrito. Desactivado: el pedido se crea antes de ir al banco en estado "Pago con tarjeta (TPV) pendiente".'],
                ['type' => 'select', 'label' => 'Estado del pedido pagado', 'name' => 'REDSYS_TPV_OS_PAID', 'options' => ['query' => $this->paidStateOptions(), 'id' => 'id', 'name' => 'name'],
                    'desc' => 'Estado que recibe el pedido cuando Redsys confirma el cobro (checkout y enlaces de pago).'],
                ['type' => 'switch', 'label' => 'Devolver al marcar "Reembolsado"', 'name' => 'REDSYS_TPV_AUTO_REFUND', 'is_bool' => true, 'values' => $this->onOff('ar'),
                    'desc' => 'Al cambiar el pedido al estado "Reembolsado" se devuelve en Redsys lo que quede pendiente.'],
                ['type' => 'switch', 'label' => 'Devolver con los reembolsos de PrestaShop', 'name' => 'REDSYS_TPV_SLIP_REFUND', 'is_bool' => true, 'values' => $this->onOff('sr'),
                    'desc' => 'Al hacer un "Reembolso parcial" o "Reembolso estándar" desde el pedido se devuelve a la tarjeta el importe de la factura por abono. Las devoluciones manuales se hacen desde el panel "Redsys TPV" de la ficha del pedido.'],
                ['type' => 'switch', 'label' => 'Enlaces: crear pedido por defecto', 'name' => 'REDSYS_TPV_LINK_CREATE_ORDER', 'is_bool' => true, 'values' => $this->onOff('lc'),
                    'desc' => 'Valor inicial del campo "Crear pedido al cobrar" en los enlaces nuevos.'],
                ['type' => 'switch', 'label' => 'Avisos de seguridad por email', 'name' => 'REDSYS_TPV_FRAUD_ALERT', 'is_bool' => true, 'values' => $this->onOff('fa'),
                    'desc' => 'Envía un email a ' . $this->e((string) Configuration::get('PS_SHOP_EMAIL')) . ' si llega una notificación con firma o importe incorrectos.'],
            ],
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsOrders'],
        ]];
        $values = [];
        foreach (['REDSYS_TPV_ORDER_AFTER_PAYMENT', 'REDSYS_TPV_AUTO_REFUND', 'REDSYS_TPV_SLIP_REFUND', 'REDSYS_TPV_LINK_CREATE_ORDER', 'REDSYS_TPV_FRAUD_ALERT', 'REDSYS_TPV_OS_PAID'] as $k) {
            $values[$k] = (int) Configuration::get($k);
        }
        return $this->renderForm($form, $values, 'submitRsOrders');
    }

    private function paidStateOptions()
    {
        $psPaid = new OrderState((int) Configuration::get('PS_OS_PAYMENT'), (int) $this->ctx->language->id);
        $opts = [['id' => 0, 'name' => 'Pago aceptado de PrestaShop' . (Validate::isLoadedObject($psPaid) ? ' (ahora: "' . $psPaid->name . '")' : '')]];
        foreach (OrderState::getOrderStates((int) $this->ctx->language->id) as $st) {
            if ((int) $st['paid'] && !(int) $st['deleted']) {
                $opts[] = ['id' => (int) $st['id_order_state'], 'name' => $st['name']];
            }
        }
        return $opts;
    }

    private function saveOrders()
    {
        foreach (['REDSYS_TPV_ORDER_AFTER_PAYMENT', 'REDSYS_TPV_AUTO_REFUND', 'REDSYS_TPV_SLIP_REFUND', 'REDSYS_TPV_LINK_CREATE_ORDER', 'REDSYS_TPV_FRAUD_ALERT', 'REDSYS_TPV_OS_PAID'] as $k) {
            Configuration::updateValue($k, (int) Tools::getValue($k));
        }
        $this->redirect('orders', 'orders_saved');
    }

    /* ================================================================== */
    /* TRANSACCIONES                                                      */
    /* ================================================================== */

    private function renderTransactions()
    {
        $txs = Db::getInstance()->executeS(
            'SELECT t.*, o.reference, o.id_currency FROM `' . _DB_PREFIX_ . self::T_TX . '` t
             LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.id_order = t.id_order
             ORDER BY t.id_transaction DESC LIMIT 1000'
        );
        $fields = [
            'id_transaction' => ['title' => 'ID', 'class' => 'fixed-width-xs', 'align' => 'center', 'search' => false, 'orderby' => false],
            'date_add' => ['title' => 'Fecha', 'search' => false, 'orderby' => false],
            'id_order' => ['title' => 'Pedido', 'callback' => 'cbTxOrder', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'ds_order' => ['title' => 'Nº operación', 'callback' => 'cbTxRef', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'amount' => ['title' => 'Importe', 'align' => 'text-right', 'callback' => 'cbTxAmount', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'paymethod' => ['title' => 'Método', 'callback' => 'cbTxMethod', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'auth_code' => ['title' => 'Autorización', 'search' => false, 'orderby' => false],
            'ds_response' => ['title' => 'Resultado', 'align' => 'center', 'callback' => 'cbTxResponse', 'callback_object' => $this, 'search' => false, 'orderby' => false],
        ];
        $html = $this->renderList($txs, $fields, self::T_TX, 'id_transaction', 'Transacciones', [], [], true);

        $rfs = Db::getInstance()->executeS(
            'SELECT r.*, o.reference, o.id_currency FROM `' . _DB_PREFIX_ . self::T_RF . '` r
             LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.id_order = r.id_order
             ORDER BY r.id_refund DESC LIMIT 1000'
        );
        $rfFields = [
            'id_refund' => ['title' => 'ID', 'class' => 'fixed-width-xs', 'align' => 'center', 'search' => false, 'orderby' => false],
            'date_add' => ['title' => 'Fecha', 'search' => false, 'orderby' => false],
            'id_order' => ['title' => 'Pedido', 'callback' => 'cbTxOrder', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'amount' => ['title' => 'Importe', 'align' => 'text-right', 'callback' => 'cbTxAmount', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'success' => ['title' => 'Resultado', 'align' => 'center', 'callback' => 'cbRefundOk', 'callback_object' => $this, 'search' => false, 'orderby' => false],
            'auth_code' => ['title' => 'Autorización', 'search' => false, 'orderby' => false],
        ];
        $html .= $this->renderList($rfs, $rfFields, self::T_RF, 'id_refund', 'Devoluciones', [], [], true);
        return $html;
    }

    public function cbTxOrder($value, $row)
    {
        if (!(int) $value) { return '—'; }
        return '<a href="' . $this->e($this->m->orderAdminLink((int) $value)) . '">' . $this->e((string) $row['reference']) . ' <small class="text-muted">#' . (int) $value . '</small></a>';
    }

    public function cbTxRef($value, $row)
    {
        return $this->e($value ?: (string) $row['order_ref']);
    }

    public function cbTxAmount($value, $row)
    {
        return $this->e($this->m->formatPrice($value, (int) $row['id_currency']));
    }

    public function cbTxMethod($value, $row)
    {
        $l = ['C' => 'Tarjeta', 'z' => 'Bizum', 'Z' => 'Bizum', 'R' => 'Transferencia', 'xpay' => 'Google/Apple Pay'];
        $out = isset($l[$value]) ? $l[$value] : ($value ?: '—');
        if (!empty($row['card_number'])) { $out .= ' ****' . $row['card_number']; }
        return $this->e($out);
    }

    public function cbTxResponse($value, $row)
    {
        $ok = $value !== '' && $value !== null && (int) $value >= 0 && (int) $value <= 99;
        return '<span class="label ' . ($ok ? 'label-success' : 'label-danger') . '">' . ($ok ? 'OK' : 'Denegado') . ' ' . $this->e(str_pad((string) $value, 4, '0', STR_PAD_LEFT)) . '</span>';
    }

    public function cbRefundOk($value, $row)
    {
        return (int) $value ? '<span class="label label-success">OK</span>' : '<span class="label label-danger">Error</span>';
    }

    /* ================================================================== */
    /* MANTENIMIENTO                                                      */
    /* ================================================================== */

    private function renderMaintenance()
    {
        $html = $this->renderDiagnostics();

        $counts = [];
        foreach (['tx' => self::T_TX, 'links' => self::T_LINK, 'accounts' => self::T_ACC] as $k => $t) {
            $counts[$k] = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $t . '`');
        }
        $resetForm = ['form' => [
            'legend' => ['title' => 'Resetear el módulo', 'icon' => 'icon-eraser'],
            'description' => 'Borra los datos de pruebas. Los pedidos de PrestaShop no se tocan (si quieres eliminar pedidos de prueba hazlo desde Pedidos). Esta acción no se puede deshacer.',
            'input' => [
                ['type' => 'checkbox', 'label' => 'Qué borrar', 'name' => 'rs_reset', 'values' => ['query' => [
                    ['id' => 'tx', 'name' => 'Transacciones, devoluciones e intentos de pago (' . $counts['tx'] . ' transacciones)', 'val' => 1],
                    ['id' => 'links', 'name' => 'Enlaces de pago (' . $counts['links'] . ')', 'val' => 1],
                    ['id' => 'accounts', 'name' => 'Cuentas TPV (' . $counts['accounts'] . ')', 'val' => 1],
                    ['id' => 'config', 'name' => 'Opciones, textos y logos (vuelven a los valores de fábrica)', 'val' => 1],
                ], 'id' => 'id', 'name' => 'name']],
                ['type' => 'text', 'label' => 'Confirmación', 'name' => 'rs_reset_confirm', 'class' => 'fixed-width-md',
                    'desc' => 'Escribe <strong>BORRAR</strong> para confirmar.'],
            ],
            'submit' => ['title' => 'Resetear', 'name' => 'submitRsReset', 'icon' => 'process-icon-eraser', 'class' => 'btn btn-danger pull-right'],
        ]];
        $html .= $this->renderForm($resetForm, [
            'rs_reset_tx' => 0, 'rs_reset_links' => 0, 'rs_reset_accounts' => 0, 'rs_reset_config' => 0, 'rs_reset_confirm' => '',
        ], 'submitRsReset');

        $logsForm = ['form' => [
            'legend' => ['title' => 'Registros de PrestaShop', 'icon' => 'icon-list-alt'],
            'input' => [
                ['type' => 'switch', 'label' => 'Registrar toda la información', 'name' => 'REDSYS_TPV_LOG_ALL', 'is_bool' => true, 'values' => $this->onOff('logall'),
                    'desc' => 'Desactivado: en Parámetros avanzados > Registros solo se apuntan los fallos y avisos (pagos denegados, firmas no válidas, cobros duplicados, devoluciones fallidas…). Activado: también cada petición enviada a Redsys, cada pago confirmado y cada devolución hecha, útil para buscar un problema.'],
            ],
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsLogs'],
        ]];
        $html .= $this->renderForm($logsForm, ['REDSYS_TPV_LOG_ALL' => (int) Configuration::get('REDSYS_TPV_LOG_ALL')], 'submitRsLogs');

        $uninstallForm = ['form' => [
            'legend' => ['title' => 'Al desinstalar', 'icon' => 'icon-trash'],
            'input' => [
                ['type' => 'switch', 'label' => 'Borrar todos los datos al desinstalar', 'name' => 'REDSYS_TPV_DROP_ON_UNINSTALL', 'is_bool' => true, 'values' => $this->onOff('drop'),
                    'desc' => 'Desactivado (recomendado): al desinstalar se conservan cuentas, enlaces e historial por si vuelves a instalarlo. Activado: se borran tablas, opciones y logos.'],
            ],
            'submit' => ['title' => 'Guardar', 'name' => 'submitRsUninstall'],
        ]];
        $html .= $this->renderForm($uninstallForm, ['REDSYS_TPV_DROP_ON_UNINSTALL' => (int) Configuration::get('REDSYS_TPV_DROP_ON_UNINSTALL')], 'submitRsUninstall');
        return $html;
    }

    private function doReset()
    {
        $what = [];
        foreach (['tx', 'links', 'accounts', 'config'] as $k) {
            if (Tools::getValue('rs_reset_' . $k)) { $what[] = $k; }
        }
        if (!$what) { $this->errors[] = 'Marca qué quieres borrar.'; return; }
        if (strtoupper(trim((string) Tools::getValue('rs_reset_confirm'))) !== 'BORRAR') {
            $this->errors[] = 'Escribe BORRAR en el campo de confirmación.';
            return;
        }
        $this->m->resetData($what);
        $this->redirect('maintenance', 'reset_done');
    }

    private function renderDiagnostics()
    {
        $acc = $this->m->getDefaultAccount();
        $checks = [];
        $checks[] = ['Versión', version_compare(PHP_VERSION, '7.2', '>='), 'PHP demasiado antiguo.', 'PrestaShop ' . _PS_VERSION_ . ' · PHP ' . PHP_VERSION];
        $checks[] = ['Cifrado 3DES (OpenSSL)', in_array('des-ede3-cbc', array_map('strtolower', openssl_get_cipher_methods()), true), 'Necesario para firmar. Pide a tu hosting que active el cifrado 3DES en OpenSSL.'];
        $checks[] = ['Extensión cURL', function_exists('curl_init'), 'Necesaria para las devoluciones.'];
        $checks[] = ['Extensión GD (logos)', function_exists('imagecreatefromstring'), 'Necesaria para ajustar los logos subidos.'];
        $checks[] = ['HTTPS activo en la tienda', (bool) Configuration::get('PS_SSL_ENABLED'), 'Redsys necesita poder notificar a una URL https.'];
        $checks[] = ['Cuenta activa predeterminada', (bool) $acc, 'Añade una cuenta en "Cuentas TPV".'];
        if ($acc) {
            $key = base64_decode((string) $acc['kc'], true);
            $checks[] = ['Clave de la cuenta con formato correcto', $key !== false && strlen($key) === 24, 'Revisa la clave SHA-256 de la cuenta.'];
            $checks[] = ['Entorno', true, '', $acc['environment'] ? 'Producción (sis.redsys.es)' : 'Pruebas (sis-t.redsys.es)'];
        }
        $checks[] = ['Moneda EUR instalada', (bool) Currency::getIdByIsoCode('EUR'), ''];
        $checks[] = ['Estado "Pago con tarjeta (TPV) pendiente"', (bool) Validate::isLoadedObject(new OrderState((int) Configuration::get('REDSYS_TPV_OS_PENDING'))), 'Reinstala el módulo para crearlo.'];
        $paidSt = new OrderState($this->m->paidStateId(), (int) $this->ctx->language->id);
        $checks[] = ['Estado de pedido pagado', Validate::isLoadedObject($paidSt) && (int) $paidSt->paid && (int) $paidSt->logable,
            'El estado "' . (Validate::isLoadedObject($paidSt) ? $paidSt->name : '?') . '" no está marcado como pagado. Elige el correcto en Pedidos y devoluciones.',
            Validate::isLoadedObject($paidSt) ? $paidSt->name : ''];
        $linkPid = (int) Configuration::get('REDSYS_TPV_LINK_PRODUCT');
        $checks[] = ['Producto único para enlaces de pago', (bool) Validate::isLoadedObject(new Product($linkPid)), 'Se creará automáticamente con el primer cobro por enlace.', 'ID ' . $linkPid . ' · referencia ' . RedsysTpv::LINK_PRODUCT_REF . ' (todos los cobros usan este producto)'];
        foreach (['paymentOptions', 'displayAdminOrderSide', 'actionOrderSlipAdd'] as $h) {
            if (Hook::getIdByName($h)) {
                $checks[] = ['Hook ' . $h, $this->m->isRegisteredInHook($h), 'Reinicia el módulo (desactivar/activar) o reinstálalo.'];
            }
        }
        $checks[] = ['Carpeta de logos escribible', is_dir($this->m->logoDir()) ? is_writable($this->m->logoDir()) : is_writable(_PS_IMG_DIR_), 'Da permisos de escritura a /img/redsystpv/'];
        if (Configuration::get('PS_SHOP_ENABLE') == 0) {
            $checks[] = ['Tienda en mantenimiento', true, '', 'Las notificaciones de Redsys siguen llegando (el módulo lo permite).'];
        }
        $last = Db::getInstance()->getValue('SELECT MAX(date_add) FROM `' . _DB_PREFIX_ . self::T_TX . '`');
        $checks[] = ['Última notificación recibida', true, '', $last ? date('d/m/Y H:i', strtotime($last)) : 'Ninguna todavía'];

        $rows = '';
        $failed = 0;
        foreach ($checks as $c) {
            $info = isset($c[3]) ? $c[3] : '';
            $text = $c[1] ? $info : $c[2];
            if (!$c[1]) { ++$failed; }
            $rows .= '<tr><td>' . $this->e($c[0]) . '</td><td class="text-center fixed-width-xs">'
                . ($c[1] ? '<i class="icon-check" style="color:#72c279"></i>' : '<i class="icon-remove" style="color:#e08f95"></i>')
                . '</td><td' . ($c[1] ? ' class="text-muted"' : '') . '>' . $this->e($text) . '</td></tr>';
        }
        $summary = $failed
            ? '<div class="alert alert-warning">Hay ' . $failed . ' ' . ($failed === 1 ? 'punto' : 'puntos') . ' a revisar.</div>'
            : '<div class="alert alert-success">Todo correcto.</div>';
        return '<div class="panel"><div class="panel-heading"><i class="icon-stethoscope"></i> Diagnóstico</div>'
            . $summary . '<table class="table"><tbody>' . $rows . '</tbody></table>'
            . '<div class="panel-footer"><form method="post" action="' . $this->e($this->url('maintenance')) . '">'
            . '<button type="submit" name="submitRsTestConn" class="btn btn-default pull-right"><i class="process-icon-refresh"></i> Comprobar conexión con Redsys</button>'
            . '</form></div></div>';
    }

    private function testConnection()
    {
        $acc = $this->m->getDefaultAccount();
        $prod = $acc && $acc['environment'];
        $url = $prod ? 'https://sis.redsys.es/sis/rest/trataPeticionREST' : 'https://sis-t.redsys.es:25443/sis/rest/trataPeticionREST';
        if (!function_exists('curl_init')) { $this->errors[] = 'cURL no está disponible en el servidor.'; return; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code > 0) {
            $this->confirmations[] = 'Conexión correcta con Redsys ' . ($prod ? '(producción)' : '(pruebas)') . ': el servidor responde (HTTP ' . $code . ').';
        } else {
            $this->errors[] = 'No hay conexión con ' . $url . ': ' . $err . '. Revisa el firewall del servidor (puerto 443' . ($prod ? '' : ' y 25443') . ').';
        }
    }

    /* ================================================================== */
    /* Utilidades de helpers                                              */
    /* ================================================================== */

    private function renderForm(array $form, array $values, $submit, $table = null, $identifier = null)
    {
        $h = new HelperForm();
        $h->module = $this->m;
        $h->name_controller = $this->m->name;
        $h->token = $this->token();
        $h->currentIndex = $this->index();
        $h->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $h->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $h->languages = $this->ctx->controller->getLanguages();
        $h->submit_action = $submit;
        $h->show_toolbar = false;
        $h->table = $table ?: $this->m->name . '_' . $submit;
        if ($identifier) { $h->identifier = $identifier; }
        $h->fields_value = $values;
        return $h->generateForm([$form]);
    }

    private function renderList($rows, array $fields, $table, $identifier, $title, array $actions, array $toolbar = [], $paginate = false)
    {
        $rows = is_array($rows) ? $rows : [];
        $h = new HelperList();
        $h->shopLinkType = '';
        $h->module = $this->m;
        $h->identifier = $identifier;
        $h->table = $table;
        $h->list_id = $table;
        $h->title = $title;
        $h->actions = $actions;
        $h->show_toolbar = false;
        $h->no_link = true;
        $h->token = $this->token();
        $h->currentIndex = $this->index();
        $h->toolbar_btn = $toolbar;
        $h->simple_header = !$toolbar && !$paginate;
        $h->listTotal = count($rows);

        if ($paginate) {
            $per = (int) Tools::getValue($table . '_pagination');
            if (!in_array($per, $h->_pagination, true)) { $per = 50; }
            $page = max(1, (int) Tools::getValue('submitFilter' . $table));
            $pages = max(1, (int) ceil(count($rows) / $per));
            $page = min($page, $pages);
            $rows = array_slice($rows, ($page - 1) * $per, $per);
            $h->_default_pagination = $per;
        }
        return $h->generateList($rows, $fields);
    }

    private function onOff($id)
    {
        return [
            ['id' => $id . '_on', 'value' => 1, 'label' => 'Sí'],
            ['id' => $id . '_off', 'value' => 0, 'label' => 'No'],
        ];
    }

    private function currencySign()
    {
        $c = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        return Validate::isLoadedObject($c) ? $c->sign : '€';
    }

    private function e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}
