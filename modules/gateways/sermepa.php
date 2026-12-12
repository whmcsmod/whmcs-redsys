<?php

/**
 * Sermepa / Redsys payment gateway module.
 *
 * Front-end payment (RedsysAPI) and host-to-host refund (RedsysAPIWs) support.
 * PHP 8.x compatible.
 */

if (!class_exists('RedsysAPIWs')) {
    class RedsysAPIWs
    {
        /** @var array<string, mixed> */
        public array $vars_pay = [];

        // ------------------------------------------------------------------
        // Parameter access
        // ------------------------------------------------------------------

        public function setParameter(string $key, $value): void
        {
            $this->vars_pay[$key] = $value;
        }

        public function getParameter(string $key)
        {
            return $this->vars_pay[$key] ?? null;
        }

        // ------------------------------------------------------------------
        // Helper functions
        // ------------------------------------------------------------------

        /** 3DES (DES-EDE3-CBC) encryption. */
        public function encrypt_3DES(string $data, string $key): string
        {
            $iv = "\0\0\0\0\0\0\0\0";
            $data_padded = $data;

            if (strlen($data_padded) % 8) {
                $data_padded = str_pad($data_padded, strlen($data_padded) + 8 - (strlen($data_padded) % 8), "\0");
            }

            return openssl_encrypt($data_padded, 'DES-EDE3-CBC', $key, OPENSSL_RAW_DATA | OPENSSL_NO_PADDING, $iv);
        }

        public function base64_url_encode(string $input): string
        {
            return strtr(base64_encode($input), '+/', '-_');
        }

        public function base64_url_decode(string $input): string
        {
            return base64_decode(strtr($input, '-_', '+/'));
        }

        public function encodeBase64(string $data): string
        {
            return base64_encode($data);
        }

        public function decodeBase64(string $data): string
        {
            return base64_decode($data);
        }

        /** HMAC-SHA256 MAC. */
        public function mac256(string $ent, string $key): string
        {
            return hash_hmac('sha256', $ent, $key, true);
        }

        // ------------------------------------------------------------------
        // Payment request
        // ------------------------------------------------------------------

        /** Extract the merchant order number from a DATOSENTRADA XML string. */
        public function getOrder(string $datos): string
        {
            $open = '<DS_MERCHANT_ORDER>';
            $posIni = strrpos($datos, $open);
            $posFin = strrpos($datos, '</DS_MERCHANT_ORDER>');

            return substr($datos, $posIni + strlen($open), $posFin - ($posIni + strlen($open)));
        }

        public function createMerchantSignatureHostToHost(string $key, string $ent): string
        {
            $key = $this->decodeBase64($key);
            // Diversify the key with the order number.
            $key = $this->encrypt_3DES($this->getOrder($ent), $key);
            $res = $this->mac256($ent, $key);

            return $this->encodeBase64($res);
        }

        // ------------------------------------------------------------------
        // Payment response (host to host)
        // ------------------------------------------------------------------

        public function createMerchantSignatureResponseHostToHost(string $key, string $datos, string $numPedido): string
        {
            $key = $this->decodeBase64($key);
            // Diversify the key with the order number.
            $key = $this->encrypt_3DES($numPedido, $key);
            $res = $this->mac256($datos, $key);

            return $this->encodeBase64($res);
        }
    }
}

if (!class_exists('RedsysAPI')) {
    class RedsysAPI
    {
        /** @var array<string, mixed> */
        public array $vars_pay = [];

        // ------------------------------------------------------------------
        // Parameter access
        // ------------------------------------------------------------------

        public function setParameter(string $key, $value): void
        {
            $this->vars_pay[$key] = $value;
        }

        public function getParameter(string $key)
        {
            return $this->vars_pay[$key] ?? null;
        }

        // ------------------------------------------------------------------
        // Helper functions
        // ------------------------------------------------------------------

        /** 3DES (DES-EDE3-CBC) encryption. */
        public function encrypt_3DES(string $data, string $key): string
        {
            $iv = "\0\0\0\0\0\0\0\0";
            $data_padded = $data;

            if (strlen($data_padded) % 8) {
                $data_padded = str_pad($data_padded, strlen($data_padded) + 8 - (strlen($data_padded) % 8), "\0");
            }

            return openssl_encrypt($data_padded, 'DES-EDE3-CBC', $key, OPENSSL_RAW_DATA | OPENSSL_NO_PADDING, $iv);
        }

        public function base64_url_encode(string $input): string
        {
            return strtr(base64_encode($input), '+/', '-_');
        }

        public function base64_url_decode(string $input): string
        {
            return base64_decode(strtr($input, '-_', '+/'));
        }

        public function encodeBase64(string $data): string
        {
            return base64_encode($data);
        }

        public function decodeBase64(string $data): string
        {
            return base64_decode($data);
        }

        /** HMAC-SHA256 MAC. */
        public function mac256(string $ent, string $key): string
        {
            return hash_hmac('sha256', $ent, $key, true);
        }

        public function getOrder(): string
        {
            return $this->vars_pay['DS_MERCHANT_ORDER'] ?? ($this->vars_pay['Ds_Merchant_Order'] ?? '');
        }

        public function getOrderNotif(): string
        {
            return $this->vars_pay['Ds_Order'] ?? ($this->vars_pay['DS_ORDER'] ?? '');
        }

        // ------------------------------------------------------------------
        // Payment request (JSON / base64)
        // ------------------------------------------------------------------

        public function arrayToJson(): string
        {
            return json_encode($this->vars_pay);
        }

        public function createMerchantParameters(): string
        {
            return $this->encodeBase64($this->arrayToJson());
        }

        public function createMerchantSignature(string $key): string
        {
            $key = $this->decodeBase64($key);
            $ent = $this->createMerchantParameters();
            $key = $this->encrypt_3DES($this->getOrder(), $key);
            $res = $this->mac256($ent, $key);

            return $this->encodeBase64($res);
        }

        // ------------------------------------------------------------------
        // Payment notification
        // ------------------------------------------------------------------

        public function stringToArray(string $datosDecod): void
        {
            $decoded = json_decode($datosDecod, true);
            $this->vars_pay = is_array($decoded) ? $decoded : [];
        }

        public function decodeMerchantParameters(string $datos): string
        {
            return $this->base64_url_decode($datos);
        }

        public function createMerchantSignatureNotif(string $key, string $datos): string
        {
            $key = $this->decodeBase64($key);
            $decodec = $this->base64_url_decode($datos);
            $this->stringToArray($decodec);
            $key = $this->encrypt_3DES($this->getOrderNotif(), $key);
            $res = $this->mac256($datos, $key);

            return $this->base64_url_encode($res);
        }
    }
}

/**
 * Gateway configuration form.
 *
 * @param array<string, mixed> $params
 *
 * @return array<string, array<string, mixed>>
 */
function sermepa_config(array $params): array
{
    return [
        'FriendlyName' => ['Type' => 'System', 'Value' => 'Sermepa'],
        'coname'       => ['FriendlyName' => 'Nombre comercio', 'Type' => 'text', 'Size' => '50'],
        'cocod'        => ['FriendlyName' => 'Código comercio', 'Type' => 'text', 'Size' => '50'],
        'terminal'     => ['FriendlyName' => 'Terminal', 'Type' => 'text', 'Size' => '5'],
        'coin'         => ['FriendlyName' => 'Moneda', 'Type' => 'text', 'Size' => '10'],
        'sharedkey'    => ['FriendlyName' => 'Clave comercio', 'Type' => 'text', 'Size' => '30'],
        'buttontext'   => ['FriendlyName' => 'Texto botón', 'Type' => 'text', 'Size' => '30', 'Value' => 'Pagar ahora'],
        'buttonCss'    => ['FriendlyName' => 'CSS bot&oacute;n pago', 'Type' => 'textarea'],
        'comision'     => ['FriendlyName' => 'Activar comisi&oacute;n cliente', 'Type' => 'yesno'],
        'comision_value' => ['FriendlyName' => 'Porcentaje comisi&oacute;n', 'Type' => 'text', 'Size' => '30', 'Value' => '1.5'],
        'invoiceComision' => ['FriendlyName' => 'Mostrar comisi&oacute;n en factura', 'Type' => 'yesno'],
        'feeCss'       => ['FriendlyName' => 'CSS aviso comisi&oacute;n', 'Type' => 'textarea'],
        'secured'      => ['FriendlyName' => 'Usar SSL en notificaciones', 'Type' => 'yesno'],
        'url'          => ['FriendlyName' => 'Url', 'Type' => 'dropdown', 'Options' => 'redsys.es,sermepa.es'],
        'returnUrl'    => ['FriendlyName' => 'Url de retorno', 'Type' => 'text', 'Default' => $params['systemurl'] . '/cart.php?a=complete'],
        'testmode'     => ['FriendlyName' => 'Entorno de pruebas', 'Type' => 'yesno'],
        'iupay'        => ['FriendlyName' => 'Activar iupay', 'Type' => 'yesno'],
    ];
}

/**
 * Build the checkout form for a front-end payment.
 *
 * @param array<string, mixed> $params
 *
 * @return string HTML form (or an error message).
 */
function sermepa_link(array $params): string
{
    $sermepa = new RedsysAPI();

    // Callback URL, honoring the SSL setting for notifications.
    $systemUrl = trim($params['systemurl'], '/');
    if ($params['secured']) {
        $callbackUrl = str_replace('http:', 'https:', $systemUrl . '/modules/gateways/callback/sermepa.php');
    } else {
        $callbackUrl = str_replace('https:', 'http:', $systemUrl . '/modules/gateways/callback/sermepa.php');
    }

    // Optional client commission.
    $comision = (!empty($params['comision'])) ? str_replace(',', '.', $params['comision_value']) : false;

    $okUrl = $params['returnUrl'];
    $koUrl = $systemUrl . '/clientarea.php?action=invoices';

    // Amount (in cents), with commission when enabled.
    if (!$comision) {
        $amount = $params['amount'] * 100;
    } else {
        $amount = round(($params['amount'] + ($params['amount'] * ($comision / 100))), 2) * 100;
    }

    // TPV Virtual endpoint.
    $urlTpvv = ($params['testmode'] == 'on')
        ? 'https://sis-t.' . $params['url'] . ':25443/sis/realizarPago'
        : 'https://sis.' . $params['url'] . '/sis/realizarPago';

    // Zero-pad the invoice id to at least four digits.
    $invoiceId = str_pad((string) $params['invoiceid'], 4, '0', STR_PAD_LEFT);

    $order = $invoiceId . '-' . date('is');
    $merchantMethod = !empty($params['iupay']) ? 'O' : 'C';

    $sermepa->setParameter('DS_MERCHANT_AMOUNT', (int) $amount);
    $sermepa->setParameter('DS_MERCHANT_ORDER', (string) $order);
    $sermepa->setParameter('DS_MERCHANT_MERCHANTCODE', $params['cocod']);
    $sermepa->setParameter('DS_MERCHANT_CURRENCY', $params['coin']);
    $sermepa->setParameter('DS_MERCHANT_TRANSACTIONTYPE', '0');
    $sermepa->setParameter('DS_MERCHANT_TERMINAL', $params['terminal']);
    $sermepa->setParameter('DS_MERCHANT_MERCHANTURL', $callbackUrl);
    $sermepa->setParameter('DS_MERCHANT_URLOK', $okUrl);
    $sermepa->setParameter('DS_MERCHANT_URLKO', $koUrl);
    $sermepa->setParameter('Ds_Merchant_PayMethods', $merchantMethod);

    $version = 'HMAC_SHA256_V1';
    $css = $params['buttonCss'];
    $merchantParams = $sermepa->createMerchantParameters();
    $signature = $sermepa->createMerchantSignature($params['sharedkey']);

    $code = "<form name='frm' action='$urlTpvv' method='POST' target='_self'>\n"
        . "    <input type='hidden' name='Ds_SignatureVersion' value='$version'/>\n"
        . "    <input type='hidden' name='Ds_MerchantParameters' value='$merchantParams'/>\n"
        . "    <input type='hidden' name='Ds_Signature' value='$signature'/>\n"
        . "    <input type='submit' value='" . $params['buttontext'] . "' style='$css'/>\n"
        . "</form>";

    if ($params['invoiceComision']) {
        $code .= "<br/><div style='{$params['feeCss']}'>Una comisi&oacute;n del {$params['comision_value']}% ser&aacute; aplicada en la transacci&oacute;n</div>";
    }

    return $code;
}

/**
 * Perform a host-to-host refund via the Redsys SOAP service.
 *
 * @param array<string, mixed> $vars
 *
 * @return array<string, mixed>|null
 */
function sermepa_refund(array $vars)
{
    $url = 'https://sis.redsys.es/sis/services/SerClsWSEntrada?wsdl';
    $amount = $vars['amount'] * 100;

    $xml = "<DATOSENTRADA>\n"
        . "<DS_MERCHANT_AMOUNT>{$amount}</DS_MERCHANT_AMOUNT>\n"
        . "<DS_MERCHANT_ORDER>{$vars['transid']}</DS_MERCHANT_ORDER>\n"
        . "<DS_MERCHANT_MERCHANTCODE>{$vars['cocod']}</DS_MERCHANT_MERCHANTCODE>\n"
        . "<DS_MERCHANT_CURRENCY>{$vars['coin']}</DS_MERCHANT_CURRENCY>\n"
        . "<DS_MERCHANT_TRANSACTIONTYPE>3</DS_MERCHANT_TRANSACTIONTYPE>\n"
        . "<DS_MERCHANT_TERMINAL>{$vars['terminal']}</DS_MERCHANT_TERMINAL>\n"
        . "</DATOSENTRADA>";

    $client = new RedsysAPIWs();
    $signature = $client->createMerchantSignatureHostToHost($vars['sharedkey'], $xml);

    $xml = '<REQUEST>' . $xml
        . '<DS_SIGNATUREVERSION>HMAC_SHA256_V1</DS_SIGNATUREVERSION>'
        . '<DS_SIGNATURE>' . $signature . '</DS_SIGNATURE></REQUEST>';

    $soap = new SoapClient($url);
    $response = $soap->trataPeticion(['datoEntrada' => $xml]);

    if (!isset($response->trataPeticionReturn)) {
        return null;
    }

    $xmlRetorno = new SimpleXMLElement($response->trataPeticionReturn);

    if (isset($xmlRetorno->OPERACION->Ds_Response)) {
        return [
            'status'  => 'success',
            'rawdata' => $response->trataPeticionReturn,
            'transid' => time(),
        ];
    }

    return [
        'status'  => 'declined',
        'rawdata' => $response->trataPeticionReturn,
    ];
}
