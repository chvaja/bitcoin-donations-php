# bitcoin-donations-php

[![tests](https://github.com/chvaja/bitcoin-donations-php/actions/workflows/tests.yml/badge.svg)](https://github.com/chvaja/bitcoin-donations-php/actions/workflows/tests.yml)
[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![php](https://img.shields.io/badge/php-%E2%89%A5%208.1-777bb4.svg)](composer.json)
[![dependencies: 0](https://img.shields.io/badge/dependencies-0-brightgreen.svg)](composer.json)

A self-hosted PHP component that shows a bitcoin donation address and QR code on your site, and moves on to the next address of your own wallet once the current one has received a payment.

<!-- TODO before release: add a screenshot or animated GIF of the widget (docs/widget.gif). -->

- **Live demo:** <https://chvaja.github.io/bitcoin-donations-php/> (static signet demo; do not send real bitcoin)
- **In production:** _link to the NaBitcoin installation added at release_

## Install in three steps

1. **Upload.** Copy the project somewhere **outside** your web root (for example `/home/you/bitcoin-donations/`). Copy only the contents of its `public/` folder into your web root, for example as `/bitcoin-donations/`.

   | goes into the web root | stays outside the web root |
   |---|---|
   | `public/*` (JSON endpoint, setup page, widget script and style, QR library) | `src/`, `autoload.php`, `config.php`, `storage/` |

   Copy `public/config-path.php.example` to `config-path.php` there and fill in the two absolute paths (or set the environment variables `BITCOIN_DONATIONS_LIB` and `BITCOIN_DONATIONS_CONFIG`).
2. **Paste your wallet.** Copy `config.example.php` to `config.php` (outside the web root) and give it exactly one input:
   - an output descriptor (single-sig or multisig) copied from your wallet,
   - a wallet backup: BSMS file, Coldcard or Sparrow multisig file, or `listdescriptors` output,
   - a bare extended public key (`xpub`/`ypub`/`zpub`, and the testnet equivalents),
   - or a list of pre-generated addresses, one per line.
3. **Confirm three addresses.** Run `php bin/bitcoin-donations setup` (or open `setup.php`). It prints the first three addresses. Compare them with your wallet and paste them into `confirmed_addresses`. **Until you do this, visitors see nothing at all.** Prefer the command line for this step where you can; the setup page shows the addresses to anyone who can open it until you have confirmed.

Then put the widget in a page:

```php
<?php
require '/home/you/bitcoin-donations/autoload.php';
echo BitcoinDonations\widget( '/home/you/bitcoin-donations/config.php' );
```

or read the data in your own code (`BitcoinDonations\donation( $config )` returns a result with `address`, `uri` and `qr`), or fetch the same data as JSON from `api.php`.

### WordPress

A WordPress plugin built from this repository (`wordpress/`, see `docs/wordpress-plugin.md`) wraps the same core: a settings page, a block and the shortcode `[bitcoin_donate]`. It stores its state in the database instead of files and bundles a copy of this library.

### How the address moves

- Every visitor sees the same address until a payment shows up on it. An unconfirmed payment in the mempool is enough.
- The new address appears on the first visit after the check interval (`ttl`, default 60 seconds). The payment service is asked at most once per interval, never on every page view. If your site caches whole pages, the move is delayed by that cache time.
- If the payment service is down, the last verified address stays on display and the page keeps working. The setup page reports when checking stopped working.
- Before the very first successful check (fresh install or lost state) nothing is shown, because it is not yet known that the first address is unused.
- If you use the same wallet elsewhere, addresses that already received money are skipped.
- **Push limit.** The shown address never runs more than 14 positions ahead of the last address with a *confirmed* payment. Without this, someone could send cheap payments that are later cancelled and push the component beyond the gap limit of your wallet, so that your wallet would not see real donations. The price: during such an attack several donors get the same address. Because of the limit, the shown address is always well inside the standard gap limit of 20 when you restore the wallet from its seed.
- Without JavaScript, donors see the address as text and a `bitcoin:` link. The QR code and the copy button need JavaScript.

### Address types and inputs

Supported: `pkh` (1…), `sh(wpkh)` (3…), `wpkh` (bc1q…), `tr(KEY)` key-path Taproot (bc1p…), `wsh(multi|sortedmulti)` and `sh(wsh(multi|sortedmulti))`. Descriptor checksums are verified when present. Only the receive branch is used; a descriptor that points at the change branch is rejected. Not supported (rejected with a clear message, and nothing is shown): private keys of any kind, Taproot script trees, legacy multisig without SegWit, full miniscript, descriptors with a single fixed address, hardened steps after the xpub.

A bare `xpub`/`tpub` does not say what kind of addresses your wallet makes, so you must set `script_type`. `ypub`/`zpub` decide it themselves. The setup output always states the type and path it used, so you know what you are comparing.

Networks: mainnet, `testnet4` and `signet` (set `network`). Input from a different network is rejected.

Descriptor and xpub mode need PHP's **GMP** extension. Without it use a list of addresses, which works anywhere. Create a list with your wallet's export, or on any machine with GMP:

```
php bin/bitcoin-donations derive 500 --config=/path/to/config.php > addresses.txt
```

### Sites behind a page cache or CDN

A cached page would keep showing a stale address. Serve the widget from a small endpoint that is never cached and let the script fetch it:

```html
<link rel="stylesheet" href="/assets/bitcoin-donations.css">
<div class="bd-widget" data-bd-endpoint="/donation.json" data-bd-title="Donate bitcoin" data-bd-copy="Copy" data-bd-copied="Copied">Optional fallback text</div>
<script src="/assets/vendor/qrcode.js" defer></script>
<script src="/assets/bitcoin-donations.js" defer></script>
```

The endpoint must send `Cache-Control: no-store` and return `BitcoinDonations\donation( $config )->toArray()` as JSON. The script fetches it without caching and renders the same widget as the server does; the texts come from the `data-bd-*` attributes above. If the status is not `ok`, the request fails or the JSON is invalid, the element is left untouched (its fallback content stays, an empty element stays empty). A site that inserts the element later can call `BitcoinDonations.mount( element )`.

The bundled `public/api.php` returns this JSON but sends `Cache-Control: max-age=<ttl>` (`max-age=0` when not ok), not `no-store`. Use it only if your CDN honours that header or does not cache that path; otherwise write your own endpoint.

## Privacy: what the payment service sees

Your xpub or descriptor never leaves your server. It is not in pages, JSON, error messages, logs or the state file. To check payments the component asks an Esplora service (mempool.space by default) about the *current donation address*. That service therefore sees every donation address and your server's IP address. Because the questions come from one server in sequence, the operator can link the addresses into one wallet and learn your whole donation history. For sensitive use, run your own Esplora instance and set `esplora_url`. Details in [SECURITY.md](SECURITY.md).

> **Never generate the QR code with a third-party service or a library loaded from a CDN.** That tells a stranger which address you show, and it lets them swap it. The QR code here is drawn in the visitor's browser by a library shipped with the component (`public/vendor/qrcode.js`). Keep it that way.

## Why not BTCPay / Blockonomics / a static address?

- **BTCPay Server** is a full payment processor: it needs its own server, a node or indexer, and upkeep. This is one folder on ordinary PHP hosting.
- **Blockonomics and other hosted services** hold your xpub and see all your payments; this keeps the key on your server.
- **A static address** is simple, but every donation reuses it, so everybody can see your whole balance and history.

## What this does not do

- Connect to your own Electrum server or Bitcoin Core (only Esplora-compatible services).
- Tell you "a donation arrived" (no notifications).
- Lightning, Silent Payments.
- Compute addresses without GMP (use a pre-generated list).

## Command line

`bin/bitcoin-donations setup` (alias `status`) prints the installation report, `derive N` lists the first N receive addresses, `refresh` runs one payment check (handy for a cron job on hosts where you prefer not to check during page views). Pass `--config=/path/config.php` or set `BITCOIN_DONATIONS_CONFIG`.

## Styling

The widget markup uses these stable classes: `bd-widget`, `bd-title`, `bd-qr`, `bd-address`, `bd-link`, `bd-copy` (the setup page also uses `bd-setup` and `bd-problem`). Text strings (`title`, `copy`, `copied`) and the donation label are configurable, so the widget can speak your language.

## Requirements and testing

PHP 8.1 or newer (64-bit), no Composer dependencies, `ext-curl` or `allow_url_fopen`, `ext-gmp` for descriptor mode. Tested on PHP 8.1 to 8.5 with and without GMP in CI; older versions that no longer get security fixes are tested, not promised.

Address correctness is checked against the official test vectors of the Bitcoin standards (BIP32, BIP173, BIP350, BIP380, BIP49/84/86) and against expected addresses made by Bitcoin Core (`deriveaddresses`, generated once with Bitcoin Core 31.1); the `core-fixtures` workflow can regenerate them. Run the tests with `php tests/run.php`.

## License

MIT. Developed with the help of [Claude](https://claude.ai) by Anthropic.
