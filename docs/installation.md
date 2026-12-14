# Installation and configuration

The short version is in the [README](../README.md). This page has the details.

## Upload

Keep `src/`, `autoload.php`, `config.php` and `storage/` outside the web root (for example `/home/you/bitcoin-donations/`). Copy only the contents of `public/` (JSON endpoint, setup page, widget script and style, QR library) into the web root. Copy `public/config-path.php.example` to `config-path.php` there and fill in the two absolute paths, or set the environment variables `BITCOIN_DONATIONS_LIB` and `BITCOIN_DONATIONS_CONFIG`.

## Configure

`config.php` takes exactly one on-chain input:

- an output descriptor (single-sig or multisig) copied from your wallet,
- a wallet backup: BSMS file (including Nunchuk exports), Coldcard or Sparrow multisig file, or `listdescriptors` output,
- a bare extended public key (`xpub`/`ypub`/`zpub` and the testnet equivalents),
- a list of pre-generated addresses, one per line,
- or a single fixed address (`'address' => 'bc1q...'`, see [A single fixed address](#a-single-fixed-address)).

Or no on-chain input at all: with only `lightning_address` and/or `bolt12_offer` the widget shows Lightning only (see [Lightning](lightning.md#lightning-only)).

Not sure where your wallet shows these? See [Where to find your descriptor or xpub](wallets.md#where-to-find-your-descriptor-or-xpub).

## Confirm

`php bin/bitcoin-donations setup` prints the first three addresses (or the one fixed address) and the type and path it used. Compare them with your wallet and paste them into `confirmed_addresses`. Lightning entries need no confirmation (see [Lightning](lightning.md)). In address-list mode only these three are compared with your wallet; the rest of the list is checked for format only, so check it yourself before you rely on it.

The setup page (`setup.php`) is meant for installation. While the first three addresses are waiting for confirmation it shows what is to be compared with your wallet, the snippet and, until the addresses are confirmed, whether the payment service is reachable (no error detail; the test is cached for 300 seconds). Once they are confirmed it returns 404 by default; set `setup_page` to `true` to keep it answering (it then only says that nothing is waiting, with a pointer to the command line), or to `false` to turn it off always. Opening it deletes nothing. The page shows every configured value to anyone who can open it, so use the command line where that matters. For diagnostics later, run `php bin/bitcoin-donations setup`, which ignores the cached reachability test, runs one payment check and removes state files of earlier wallets.

## Show it

Put the widget in a page with one line:

```html
<script src="/bitcoin-donations/bitcoin-donations.js" async></script>
```

A compact "Donate with bitcoin" button appears where the script tag is; it opens a dialog (close with the cross, Esc or a click outside; on a phone it slides up from the bottom) with two tabs, Lightning (the default) and On-chain, each shown only when configured; under Lightning a small LNURL / BOLT12 switch appears when both are configured. Then come the QR code, one line with the matching value, a quiet copy icon, and "Open in wallet". The script loads its stylesheet and the QR library from its own folder and fetches the data from `api.php` in that folder, so keep the script in its folder: a bundler or a "combine scripts" plugin that moves it elsewhere breaks the loading of those files. The endpoint is never cached (`Cache-Control: no-store`), so it works behind a page cache or CDN as it is; the payment service is still asked at most once per interval, because the answer is cached on your server. If you set `label` in `config.php` (your site name, for example), it is sent with the on-chain payment request and shown as one quiet line under the dialog title, exactly as written; without it the request says "Donation" and the dialog shows no line. No attributes are needed. If anything fails, nothing is shown. A page that already contains its own `<div class="bd-widget">` when the script runs gets no extra button; elements that appear later in the page are still filled in when the document is complete.

If your site sends a Content-Security-Policy, the one-line embed needs `script-src` for the folder of the script (the QR library is added to the page by the script at run time, so a nonce-only `script-src` without `'strict-dynamic'` blocks it: allow the origin of the folder explicitly), `style-src` for its stylesheet, and `connect-src 'self'` (or the origin of the folder) for `api.php`. It writes no style attributes or `<style>` elements (the dialog size is set through CSSOM, which `style-src` does not restrict) and loads nothing from other domains. `api.php` neither sets nor needs cookies.

Colours, texts and languages: [Appearance and texts](appearance.md). Server-side rendering and your own endpoint: [For developers](developers.md).

## WordPress

A plugin built from this repository (`wordpress/`, see [wordpress-plugin.md](wordpress-plugin.md)) wraps the same core: a settings page, a block and the shortcode `[bitcoin_donate]`. It stores its state in the database. Rendering a page only reads that state; the payment check runs as a WP-cron event every 60 seconds (triggered by site traffic unless your site uses a real cron job). The settings page also has fields for the optional Lightning address and BOLT12 offer (see [Lightning](lightning.md)). They need no confirmation and are shown as soon as they are saved and valid; an invalid entry is reported on the settings page and ignored. The first three addresses are confirmed on the same page: the confirmation form lists them and asks for the last 6 characters of the last one shown (the third; base58 addresses are case-sensitive, bech32 are not), and a form that was shown for an older list is refused. A "Check Lightning address" button asks the domain of the saved Lightning address once whether it answers (see [Lightning](lightning.md#checks)).

## How the address moves

- Every visitor sees the same address until a payment shows up on it. An unconfirmed payment in the mempool is enough.
- Payments are checked against an Esplora service at most once per interval (`ttl`, default 60 seconds), never on every page view. No cron job is needed. `check_on_request` (default `true`) lets a visit start the check when the cached answer is older than `ttl`: on PHP-FPM and LiteSpeed after the response has been sent, so the visitor does not wait; on mod_php and CGI during the request, for at most about 2 seconds and only once per `ttl`. Optionally, for reliability or a busy site, run `php bin/bitcoin-donations refresh` from cron every minute (while the addresses are unconfirmed it checks nothing, prints a note and exits with status 0, so cron does not send mail). With `check_on_request => false` only `refresh` checks. If your site caches whole pages, the move is delayed by that cache time.
- If the payment service is down, the last verified address stays on display and the page keeps working.
- Before the first successful check (fresh install or lost state) nothing is shown, because it is not known that the first address is unused.
- Addresses of the same wallet that already received money are skipped.
- **Push limit.** The shown address never runs more than 14 positions ahead of the last address with a confirmed payment. Without this, cheap payments that are later cancelled could push the component past the gap limit of your wallet, and your wallet would not see real donations. The price: during such an attack several donors get the same address.
- Without JavaScript, donors see the address as text and a `bitcoin:` link (server-rendered widget only); in Lightning-only mode they see the Lightning address or offer and a `lightning:` link. The button, the dialog, the QR code and the copy buttons need JavaScript.

## A single fixed address

`'address' => 'bc1q...'` shows one address that never moves on. No payment check runs, no payment-check service is contacted, no storage is used and the GMP extension is not needed. It is confirmed like the first addresses (setup prints it, you compare it with your wallet and list it in `confirmed_addresses`).

When it makes sense:

- a transparent fundraiser, where everyone is meant to see the total raised on that one address;
- a small tip jar, where privacy is not a concern;
- together with Lightning, where most donations arrive over Lightning and the on-chain address is only a fallback.

The risk is not security but privacy. Every donation to the same address is publicly linked to it and to each other, anyone can see the balance, and when you spend the funds the donations are joined in one transaction. An xpub, which gives each donor a new address, avoids all of this; prefer it when you can.

## Address types and inputs

Supported: `pkh` (1...), `sh(wpkh)` (3...), `wpkh` (bc1q...), `tr(KEY)` key-path Taproot (bc1p...), `wsh(multi|sortedmulti)` and `sh(wsh(multi|sortedmulti))`. Descriptor checksums are verified when present. Only the receive branch is used; a descriptor that points at the change branch is rejected.

Rejected with a message, and nothing is shown: private keys of any kind, Taproot script trees, legacy multisig without SegWit, full miniscript, descriptors with a single fixed address (use the `address` option instead), hardened steps after the xpub.

A bare `xpub`/`tpub` does not say what kind of addresses your wallet makes, so it is read as Native SegWit (`wpkh`, addresses starting with `bc1q`), the default of Ledger Live, Trezor Suite and Sparrow; setup tells you so, and you confirm the first three addresses anyway. If your wallet shows addresses starting with `1`, `3` or `bc1p`, set `script_type` to `pkh`, `sh-wpkh` or `tr`. `ypub`/`zpub` decide the type themselves. Networks: mainnet, `testnet4` and `signet` (set `network`); input from another network is rejected.

Descriptor and xpub mode need PHP's GMP extension. Without it, use an address list, which works anywhere. Create one on any machine with GMP:

```
php bin/bitcoin-donations derive 500 --config=/path/to/config.php > addresses.txt
```

## Command line

`bin/bitcoin-donations setup` (alias `status`) prints the installation report, `derive N` lists the first N receive addresses, `refresh` runs one payment check. Pass `--config=/path/config.php` or set `BITCOIN_DONATIONS_CONFIG`.

## Requirements

PHP 8.1 or newer (64-bit), no Composer dependencies, `ext-curl` or `allow_url_fopen`, `ext-gmp` for descriptor mode. CI runs PHP 8.1 to 8.5 with and without GMP; versions that no longer get security fixes are tested, not promised.

## Privacy

State files are written with mode 0600. Your xpub or descriptor is never sent to any service by this component, and it does not appear in pages, JSON, error messages, logs or the state file. To check payments, the component asks an Esplora service (mempool.space by default) about the current donation address. That service sees every donation address and your server's IP address, and because the addresses of one wallet are asked about in turn, its operator can link them and learn your donation history. For sensitive use, run your own Esplora instance and set `esplora_url`. Details in [SECURITY.md](../SECURITY.md).

Do not generate the QR code with a third-party service or a library loaded from a CDN: that tells a stranger which address you show and lets them swap it. The QR code here is drawn in the visitor's browser by a library shipped with the component (`public/vendor/qrcode.js`).
