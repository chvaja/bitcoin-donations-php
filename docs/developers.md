# For developers

## Server-rendered widget and your own endpoint

```php
<?php
require '/home/you/bitcoin-donations/autoload.php';
echo BitcoinDonations\widget( '/home/you/bitcoin-donations/config.php' );
```

This prints a `<div class="bd-widget" data-bd-*>` element plus style and script tags for `assets_url`; the script turns it into the button and dialog. A page cache keeps the address it saw, so behind a cache prefer the one-line embed. To use your own endpoint, put `data-bd-endpoint="/your.json"` on the element; it must send `Cache-Control: no-store` and return `BitcoinDonations\donation( $config )->toArray()` as JSON. A site that inserts the element later can call `BitcoinDonations.mount( element )`. If the status is not `ok` or the request fails, the element is left untouched.

The bundled `public/api.php` sends `Cache-Control: no-store`, so it works behind a CDN as it is. The payment service is still asked at most once per interval: the answer is cached on your server and refreshed by visits or by optional cron (see "How the address moves" in [Installation and configuration](installation.md#how-the-address-moves)).

## Reading the data

Use this when you want to show the donation address yourself instead of the bundled widget: in your own template, a mobile app, a static site generator, a chat bot and so on. There are two ways to get the data: call `BitcoinDonations\donation( $config )` in PHP on your server, or fetch the same JSON from `api.php`.

```php
<?php
require '/home/you/bitcoin-donations/autoload.php';

$result = BitcoinDonations\donation( '/home/you/bitcoin-donations/config.php' );
if ( $result->isOk() ) {
    echo $result->address, "\n"; // bc1q...
    echo $result->uri, "\n";     // bitcoin:bc1q...?label=...
}
```

`$result->toArray()` (and `api.php`) give JSON like this:

```json
{
  "v": 1,
  "status": "ok",
  "address": "bc1qexampleexampleexampleexampleexamplexyz",
  "uri": "bitcoin:bc1qexampleexampleexampleexampleexamplexyz?label=Donation",
  "qr": "bitcoin:bc1qexampleexampleexampleexampleexamplexyz?label=Donation",
  "lightning": "name@example.com",
  "lnurl": "lnurl1dp68gurn8ghj7...",
  "offer": "lno1pg257enxv4ez..."
}
```

The example omits `unified_uri` and `unified_qr` for brevity (see the field table below). `fixed` is absent here because the address rotates.

What the `status` means:

- `ok`: show it.
- `pending`: the component is still waiting for its first payment check. Show nothing.
- `unconfirmed`: the owner has not confirmed the addresses yet. Show nothing.
- `error`: a configuration or service problem. Show nothing.

Never show an address unless the status is `ok`. `api.php` answers with HTTP 200 for `ok` and 503 for every other status.

The fields of an `ok` result:

| field | meaning |
|---|---|
| `address`, `uri`, `qr` | on-chain address, its BIP21 URI (with label), the QR payload for it; absent in Lightning-only mode |
| `lightning` | the Lightning address, only when configured and valid |
| `lnurl` | the bech32 LNURL (lower case) derived from `lightning` (LUD-16 URL, LUD-01 encoding); present with `lightning` |
| `offer` | the BOLT12 offer (lower case), only when configured and valid |
| `description` | the payment description (`label`) as the owner set it, only when set; the dialog shows it under its title |
| `fixed` | `true` in the single fixed address mode (the address never changes), otherwise absent |
| `unified_uri`, `unified_qr` | `bitcoin:ADDRESS?lno=OFFER` and its QR payload (no label; scheme, address and offer upper case, the `lno` key lower case), only when an address and an offer exist. For your own integrations; the bundled widget does not use them |
| `texts` | the texts set in `config.php`, only when there are any |

Other statuses carry only `v` and `status`, never an address.

## How correctness is checked

Addresses are checked against the official test vectors of BIP32, BIP173, BIP350, BIP380 and BIP49/84/86, and against 51 expected cases derived by Bitcoin Core (`deriveaddresses`, generated once with Bitcoin Core 31.1 and committed as fixtures, including the whole generator table; the `core-fixtures` workflow can regenerate them). Wallet formats are tested against public samples from the wallet projects (see [Verified wallet formats](wallets.md#verified-wallet-formats)). Run the tests with `php tests/run.php`.

This project was developed with the help of [Claude](https://claude.ai) by Anthropic; the checks above are what the code stands on.
