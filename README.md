# Sermepa / Redsys Payment Gateway for WHMCS

This repository contains the **source code of the whmcsmod.com Redsys payment gateway** for
WHMCS. It is a WHMCS gateway module that integrates the Spanish **Redsys / Sermepa** (SIS –
Servicio Integrado de Pagos) card payment platform.

## Features

- Front-end card payments via the Redsys SIS (`realizarPago`) endpoint.
- Secure post-payment notification callback with HMAC-SHA256 signature verification.
- Host-to-host refunds through the Redsys SOAP service (`trataPeticion`).
- Optional client commission (percentage), configurable per-merchant.
- Test and production environments (`sis-t.*` / `sis.*`), configurable `redsys.es` /
  `sermepa.es` domains.
- Optional `iupay` (Redsys mobile / one-click) payment method.
- Written for modern PHP (8.3 compatible).

## Requirements

- WHMCS 8.x (or later)
- PHP 8.3+ with the `openssl`, `curl`, `SimpleXML` and `soap` extensions
- A Redsys merchant account (merchant code, terminal, currency and security key / `shared key`)

## Installation

1. Copy the `modules/gateways` folder from this repository into your WHMCS installation root,
   so that the files land here:

   ```
   /path/to/whmcs/modules/gateways/sermepa.php
   /path/to/whmcs/modules/gateways/callback/sermepa.php
   ```

2. Clear the WHMCS cache: **Setup → Utilities → Rebuild & Update System Cache**
   (or `Setup → Utilities → System Cache` → "Delete Cache").

3. Activate the gateway: **Setup → Payment Methods → Sermepa** and enable it.

### Configuration

On the **Sermepa** payment-method configuration screen (`Setup → Payment Methods → Sermepa`):

| Field | Description |
| --- | --- |
| Nombre comercio | Merchant display name. |
| Código comercio | Redsys merchant code (`DS_MERCHANT_MERCHANTCODE`). |
| Terminal | Redsys terminal number. |
| Moneda | Currency code (e.g. `978` for EUR). |
| Clave comercio | Redsys security key (used to sign requests). |
| Texto botón / CSS botón | Label and CSS for the payment button. |
| Activar comisión cliente / Porcentaje comisión | Optional % fee charged to the customer. |
| Mostrar comisión en factura | Show the fee on the invoice. |
| Usar SSL en notificaciones | Force `https` for the callback URL. |
| Url | `redsys.es` or `sermepa.es`. |
| Url de retorno | URL the customer is returned to after payment (default: `/cart.php?a=complete`). |
| Entorno de pruebas | Enable to use the Redsys test environment. |
| Activar iupay | Enable the `iupay` (one-click / mobile) payment method. |

> **Callback URL** — WHMCS posts payment notifications to
> `https://your-domain/modules/gateways/callback/sermepa.php`. This URL must be reachable by
> Redsys and match the `DS_MERCHANT_MERCHANTURL` value sent with each payment. Make sure your web
> server serves it over the same scheme (http/https) configured in "Usar SSL en notificaciones".

## Project layout

```
modules/
└── gateways/
    ├── sermepa.php                 # Gateway module (config, checkout form, refund)
    └── callback/
        └── sermepa.php             # Payment notification callback + signature check
```

## Notes

- The `RedsysAPI` (JSON / base64 + 3DES-diversified HMAC-SHA256 signatures) and
  `RedsysAPIWs` (host-to-host SOAP) classes are bundled in the module so no extra dependencies
  are required.
- Refunds are performed from WHMCS under **Invoices → Refund** using the host-to-host SOAP call.

## License

Copyright © whmcsmod.com. All rights reserved.
# whmcs-redsys
# whmcs-redsys
