<?php

/**
 * Sermepa / Redsys payment gateway callback.
 *
 * Handles the post-payment notification, verifies the signature and records
 * the invoice payment.
 */

include_once '../../../init.php';
include_once '../../../includes/functions.php';
include_once '../../../includes/gatewayfunctions.php';
include_once '../../../includes/invoicefunctions.php';

if (!class_exists('RedsysAPI')) {
    class RedsysAPI
    {
        /** @var array<string, mixed> */
        public array $vars_pay = [];

        public function setParameter(string $key, $value): void
        {
            $this->vars_pay[$key] = $value;
        }

        public function getParameter(string $key)
        {
            return $this->vars_pay[$key] ?? null;
        }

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

        public function arrayToJson(): string
        {
            return json_encode($this->vars_pay);
        }

        public function createMerchantParameters(): string
        {
            return $this->encodeBase64($this->arrayToJson());
        }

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

$gatewaymodule = 'sermepa';
$GATEWAY = getGatewayVariables($gatewaymodule);

if (empty($GATEWAY['type'])) {
    die('Module Not Activated');
}

$sermepa = new RedsysAPI();

$datos          = $_POST['Ds_MerchantParameters'] ?? '';
$signatureRecibida = $_POST['Ds_Signature'] ?? '';

$sermepa->decodeMerchantParameters($datos);
$firma = $sermepa->createMerchantSignatureNotif($GATEWAY['sharedkey'], $datos);

if ($firma !== $signatureRecibida) {
    logTransaction($GATEWAY['name'], $_POST, 'Firma incorrecta');
    echo 'Firma incorrecta';
    exit;
}

$status  = (int) $sermepa->getParameter('Ds_Response');
$order   = (string) $sermepa->getParameter('Ds_Order');
$order   = explode('-', $order);
$invoiceid = (int) ($order[0] ?? 0);

$transid = (string) $sermepa->getParameter('Ds_Order');
$amount  = $sermepa->getParameter('Ds_Amount') / 100;

$comision = (!empty($GATEWAY['comision'])) ? str_replace(',', '.', $GATEWAY['comision_value']) : 0;

$invoiceid = checkCbInvoiceID($invoiceid, $GATEWAY['name']);
checkCbTransID($transid);

// Response codes 0-99 are successful.
if ($status >= 0 && $status <= 99) {
    // Apply the client commission, if enabled.
    if ($comision) {
        $sql  = 'SELECT * FROM tblinvoices WHERE id=' . $invoiceid;
        $row  = mysql_fetch_object(full_query($sql));
        $fee  = ($comision / 100) * $row->total;

        $sql  = 'UPDATE tblinvoices SET total=' . ($row->total + $fee)
             . ',subtotal=' . ($row->total + $fee)
             . ' WHERE id=' . $invoiceid;
        full_query($sql);

        $sql  = 'INSERT INTO tblinvoiceitems (invoiceid, amount, description) VALUES ('
             . $invoiceid . ',' . $fee . ",'Pasarela de pago')";
        full_query($sql);
    } else {
        $fee = 0;
    }

    addInvoicePayment($invoiceid, $transid, '', $fee, $gatewaymodule);
    logTransaction($GATEWAY['name'], $_POST, 'Successful');
} else {
    // Unsuccessful.
    switch ($sermepa->getParameter('Ds_Response')) {
        case '101':
            // (falls through to 102, matching the original module behaviour)
            // no break
        case '102':
            $respuesta = 'Tarjeta en excepción transitoria o bajo sospecha de fraude';
            break;
        case '104':
            $respuesta = 'Operación no permitida para esa tarjeta o terminal';
            break;
        case '9104':
            $respuesta = 'Operación no permitida para esa tarjeta o terminal';
            break;
        case '116':
            $respuesta = 'Disponible insuficiente';
            break;
        case '118':
            $respuesta = 'Tarjeta no registrada';
            break;
        case '129':
            $respuesta = 'Código de seguridad (CVV2/CVC2) incorrecto';
            break;
        case '180':
            $respuesta = 'Tarjeta ajena al servicio';
            break;
        case '184':
            $respuesta = 'Error en la autenticación del titular';
            break;
        case '190':
            $respuesta = 'Denegación sin especificar Motivo';
            break;
        case '191':
            $respuesta = 'Fecha de caducidad errónea';
            break;
        case '202':
            $respuesta = 'Tarjeta en excepción transitoria o bajo sospecha de fraude con retirada de tarjeta';
            break;
        case '274':
            $respuesta = 'Tipo de operación desconocida o no permitida por esta entrada al SIS';
            break;
        case '912':
            $respuesta = 'Emisor no disponible';
            break;
        case '913':
            $respuesta = 'Pedido repetido';
            break;
        case '9912':
            $respuesta = 'Emisor no disponible';
            break;
        default:
            $respuesta = 'Transacción denegada';
    }

    $response = $_POST;
    $response['Descripcion'] = $respuesta;
    logTransaction($GATEWAY['name'], $response, 'Unsuccessful');
}
