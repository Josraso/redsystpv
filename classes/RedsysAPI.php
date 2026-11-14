<?php
if (!defined('_PS_VERSION_')) { exit; }

/**
 * Utilidades de firma Redsys (HMAC_SHA256_V1), compatibles con la libreria oficial apiRedsys.
 *
 * Algoritmo oficial:
 *   1. La clave secreta (KC) del portal viene en Base64 -> se DECODIFICA (24 bytes).
 *   2. Se cifra el numero de pedido con 3DES-CBC, IV a ceros y relleno con ceros (NO PKCS#7).
 *   3. HMAC-SHA256 de Ds_MerchantParameters (Base64 estandar) con esa clave derivada.
 *   4. La firma de la peticion se envia en Base64 estandar.
 */
class RedsysAPI
{
    public static function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode($data)
    {
        $data = strtr((string) $data, '-_', '+/');
        $pad = strlen($data) % 4;
        if ($pad) { $data .= str_repeat('=', 4 - $pad); }
        return base64_decode($data);
    }

    /**
     * La clave del portal Redsys (ej: sq7HjrUOBfKmC576ILgskD5srU870gJ7) esta en Base64.
     */
    public static function decodeKey($kc)
    {
        return base64_decode(trim((string) $kc));
    }

    /**
     * 3DES-CBC con IV a ceros y relleno con ceros (igual que la libreria oficial).
     */
    public static function encrypt3DES($message, $key)
    {
        $message = (string) $message;
        $len = (int) ceil(strlen($message) / 8) * 8;
        $message .= str_repeat("\0", $len - strlen($message));
        $out = openssl_encrypt($message, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_NO_PADDING, str_repeat("\0", 8));
        if ($out === false) {
            if (class_exists('PrestaShopLogger')) {
                PrestaShopLogger::addLog('Redsys: openssl no soporta des-ede3-cbc en este servidor', 3);
            }
            return '';
        }
        return substr($out, 0, $len);
    }

    public static function mac256($data, $key)
    {
        return hash_hmac('sha256', $data, $key, true);
    }

    /**
     * Ds_MerchantParameters: JSON en Base64 ESTANDAR (con padding).
     */
    public static function createMerchantParameters(array $params)
    {
        return base64_encode(json_encode($params));
    }

    /**
     * Firma de la peticion (Base64 estandar).
     */
    public static function createMerchantSignature($kc, $merchantParameters)
    {
        $json = json_decode(base64_decode($merchantParameters), true);
        $order = isset($json['DS_MERCHANT_ORDER']) ? $json['DS_MERCHANT_ORDER'] : (isset($json['Ds_Merchant_Order']) ? $json['Ds_Merchant_Order'] : '');
        $key = self::encrypt3DES($order, self::decodeKey($kc));
        return base64_encode(self::mac256($merchantParameters, $key));
    }

    /**
     * Firma esperada en notificaciones / respuestas (Base64 URL-safe sin padding, para comparar normalizado).
     */
    public static function createMerchantSignatureNotif($kc, $merchantParameters)
    {
        $json = json_decode(self::base64UrlDecode($merchantParameters), true);
        $order = '';
        if (isset($json['Ds_Order'])) { $order = $json['Ds_Order']; }
        elseif (isset($json['DS_ORDER'])) { $order = $json['DS_ORDER']; }
        elseif (isset($json['DS_MERCHANT_ORDER'])) { $order = $json['DS_MERCHANT_ORDER']; }
        $key = self::encrypt3DES($order, self::decodeKey($kc));
        return self::base64UrlEncode(self::mac256($merchantParameters, $key));
    }

    /**
     * Normaliza una firma recibida (URL-safe o estandar, con o sin padding).
     */
    public static function normalizeSignature($sig)
    {
        return self::base64UrlEncode(self::base64UrlDecode($sig));
    }

    /**
     * Valor de DS_MERCHANT_PAYMETHODS segun la configuracion guardada.
     *  card  -> 'C' (solo tarjeta)
     *  bizum -> 'z' (solo Bizum)
     *  all   -> null (no se envia: el TPV muestra todos los metodos activos en el terminal)
     * Valores antiguos del modulo: T -> tarjeta, T,C / TC -> todos, C -> Bizum (asi lo etiquetaba la v1.2).
     */
    public static function payMethod($stored)
    {
        $s = trim((string) $stored);
        switch ($s) {
            case 'bizum':
            case 'C':
                return 'z';
            case 'all':
            case 'T,C':
            case 'TC':
                return null;
            default:
                return 'C';
        }
    }

    /**
     * Sanitiza a ASCII (sin acentos, enes, comillas...)
     */
    public static function ascii($s, $max = 0)
    {
        $s = (string) $s;
        // Quita acentos sin depender de iconv/locale del servidor (José Núñez -> Jose Nunez)
        if (class_exists('Normalizer')) {
            $n = Normalizer::normalize($s, Normalizer::FORM_D);
            if ($n !== false) { $s = preg_replace('/\p{Mn}+/u', '', $n); }
        }
        $s = strtr($s, [
            'ñ' => 'n', 'Ñ' => 'N', 'ç' => 'c', 'Ç' => 'C', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'À' => 'A',
            'È' => 'E', 'Ò' => 'O', 'ï' => 'i', 'Ï' => 'I', 'ß' => 'ss', 'ª' => 'a', 'º' => 'o',
        ]);
        $s = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ]/', '', $s)));
        return $max ? substr($s, 0, $max) : $s;
    }

    /**
     * Solo digitos
     */
    public static function digits($s)
    {
        return preg_replace('/\D/', '', (string) $s);
    }
}
