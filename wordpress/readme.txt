=== Self-Hosted Bitcoin Donations ===
Contributors: chvaja
Tags: bitcoin, donation, donate, xpub, multisig
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: {{VERSION}}
License: MIT
License URI: https://opensource.org/licenses/MIT

Accept bitcoin donations straight into your own wallet. Shows an address and a QR code, and moves to a fresh address after each payment.

== Description ==

Paste your wallet (an output descriptor, a multisig backup file, or a plain xpub/ypub/zpub) or a list of addresses, confirm the first three addresses against your wallet, and put the widget in any page with a block or a shortcode.

* **Your keys stay yours.** Only public keys are accepted; private keys are refused. Your xpub or descriptor never leaves your server and is never sent to any service.
* **A fresh address after each payment.** Visitors see the same address until a payment arrives on it. Then the widget moves to the next address of your wallet.
* **No tracking.** The visitor's browser contacts no other website, the QR code is drawn in the browser by a bundled script, and the plugin sets no cookies.
* **Works with multisig.** Descriptors with `wsh(multi)`/`sortedmulti`, Taproot key-path, native SegWit, wrapped SegWit and legacy addresses are supported. Mainnet, testnet4 and signet.
* **Safe by default.** Nothing is shown to visitors until you confirm that the first three addresses match your wallet.

The plugin is a thin wrapper around the standalone PHP component [bitcoin-donations-php](https://github.com/chvaja/bitcoin-donations-php). It contains no address or payment logic of its own. This release bundles version {{CORE_VERSION}} of that component.

**Requirements:** PHP 8.1 or newer (64-bit). Wallet mode needs the PHP extension GMP; without it use the address list mode, which works anywhere.

**Use it:** add the "Bitcoin Donation" block in the editor, or write `[bitcoin_donate]` in the classic editor, a text widget or a template.

== Installation ==

1. Install the plugin from Plugins > Add New and activate it.
2. Open Settings > Bitcoin Donations, choose wallet or address list mode, paste your wallet or addresses and save.
3. Compare the three addresses shown with your wallet, type the last 6 characters of the third one and confirm. Then add the block or the shortcode `[bitcoin_donate]` to a page.

== Frequently Asked Questions ==

= The settings page says GMP is missing. =

Descriptor and xpub input need the PHP extension GMP. Ask your host to enable it, or switch to "Address list" and paste addresses exported from your wallet. That mode works without GMP.

= Why do I have to confirm three addresses? =

A wrong xpub (for example from another account) would silently send donations to a wallet you do not control. Comparing addresses with your wallet catches that. Until you confirm, visitors see nothing. If you later change the wallet, the list or the network so that other addresses result, the widget disappears again until you confirm.

= I use a page cache plugin. =

The widget is part of the page, so a cached page shows the address that was valid when it was saved. After a donation, the next address appears only when the cache is refreshed; until then another donor may send to the already used address. The donation still arrives, but privacy is reduced. Clear your cache after every change of the wallet and consider a short cache lifetime for pages with the widget. The core component also has a mode where the browser fetches the address; this plugin does not use it yet.

= Can I use my own payment-check service? =

Yes: choose "Your own Esplora instance" and enter its address. On a network of sites (multisite) only the network administrator can enter that address; site administrators choose between the default and what the network administrator set. This stops a site from pointing the server at your internal network.

= Where is my wallet stored? =

In the database of your site, in the plugin's own options. Nothing is written to the uploads folder. Administrators and anyone with access to the database or its backup can see the descriptor or xpub (public keys only). Deactivating the plugin deletes nothing; deleting the plugin removes its settings and state (on every site of a network). After reinstalling you must enter the wallet and confirm the addresses again.

= Is there a JSON interface? =

Not in WordPress. If you need one, use the standalone component.

= Why are error messages about my input in English? =

They are exact messages of the shared core component, also used outside WordPress and easy to look up in its documentation. The rest of the plugin can be translated.

== External services ==

To know when to show the next address, the web server of your site asks a payment-check service ("Esplora" API) whether the address on display has received a payment. By default this is mempool.space; you can replace it with your own Esplora instance.

* **What is sent:** the donation address currently on display, in the request URL. The service also sees the IP address of your web server. It does not receive your site address, your xpub or your descriptor. Because the addresses of one wallet are asked about in turn, the operator of the service may be able to link them into one wallet. For sensitive use, run your own instance.
* **When:** once on the settings page when you view it with saved but not yet confirmed settings (a test request), and then at most once per minute while a page with the widget is being viewed. Nothing is contacted before you have saved settings, and the visitor's browser never contacts the service.
* **Where:** `https://mempool.space/` (mainnet; the testnet4 and signet networks use the matching paths on the same host), or the address you enter.
* **Terms and privacy:** mempool.space [terms of service](https://mempool.space/terms-of-service) and [privacy policy](https://mempool.space/privacy-policy).

== Privacy ==

The plugin does not track visitors, sets no cookies and stores nothing about them. It offers suggested text for your privacy policy under Settings > Privacy. Its only outgoing request is the one described under External services.

== Source code ==

All code, including JavaScript, is shipped unminified in this plugin. The source is public at https://github.com/chvaja/bitcoin-donations-php. The folder `wordpress/` holds the plugin; the folder `core/` of the installed plugin is a copy of the repository's `src/` and `public/`, built by `tools/build-wordpress-plugin.php`. The build renames the PHP namespace of the copy to `BitcoinDonationsWp\Core` so that it cannot clash with another copy of the component on the same site, and adds a direct-access guard to each file. The bundled QR code library (qrcode-generator, MIT) is in `core/public/vendor/`.

== Screenshots ==

1. The settings page with the three addresses to confirm.
2. The donation widget on a page.

== Changelog ==

{{CHANGELOG}}

Full changelog: https://github.com/chvaja/bitcoin-donations-php/blob/main/wordpress/CHANGELOG
