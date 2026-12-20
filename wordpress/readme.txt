<!-- TEMPLATE: the {{...}} markers below are filled in by tools/build-wordpress-plugin.php when the plugin is built. -->
=== Self-Custody Donations for Bitcoin ===
Contributors: chvaja
Tags: bitcoin, donation, donate button, lightning, self-hosted
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: {{VERSION}}
License: MIT
License URI: https://opensource.org/licenses/MIT

Bitcoin donations straight to your own wallet. A fresh address for every donor, Lightning too. No BTCPay server, no node, no third party.

== Description ==

Paste your wallet (an output descriptor, a multisig backup file, or a plain xpub/ypub/zpub) or a list of addresses, confirm the first three addresses against your wallet, and put the widget in any page with a block or a shortcode.

* **Public keys only.** Extended private keys (xprv and similar) and WIF private keys are refused and never stored. Seed words and raw hex keys cannot be detected reliably, so never paste them. Your xpub or descriptor is never sent to any service by this plugin; it is stored in your site's database.
* **A new address after each payment.** Visitors see the same address until a payment arrives on it. Then the widget moves to the next address of your wallet.
* **No tracking.** The visitor's browser contacts no other website, the QR code is drawn in the browser by a bundled script, and the plugin sets no cookies.
* **Works with multisig.** Descriptors with `wsh(multi)`/`sortedmulti`, Taproot key-path, native SegWit, wrapped SegWit and legacy addresses are supported. Mainnet, testnet4 and signet.
* **Optional Lightning.** Add a Lightning address (LNURL code, also shown as text) and/or a BOLT12 offer (its own QR code); the dialog gets a Lightning tab and an On-chain tab. You can also leave the on-chain source empty for Lightning only, or use one fixed on-chain address. Both entries are checked for a valid format only; an invalid one is ignored. They need no confirmation of their own, so with Lightning only (empty on-chain source) they are shown to visitors as soon as you save them. A button on the settings page asks the domain of your Lightning address once whether it answers (only when you press it); a BOLT12 offer is never fetched. The on-chain widget works regardless.
* **On-chain addresses are confirmed before use.** With an on-chain source, nothing is shown to visitors (the Lightning options included) until you confirm that the first three addresses match your wallet.

The plugin is a thin wrapper around the standalone PHP component [bitcoin-donations-php](https://github.com/chvaja/bitcoin-donations-php). It contains no address or payment logic of its own. This release bundles version {{CORE_VERSION}} of that component.

**Requirements:** PHP 8.1 or newer (64-bit). Wallet mode needs the PHP extension GMP; without it use the address list mode, which works anywhere.

**Use it:** add the "Bitcoin Donation" block in the editor, or write `[bitcoin_donate]` in the classic editor, a text widget or a template. The text of the button that opens the donation dialog can be changed on the settings page ("Button text", for all placements) or for one placement: `[bitcoin_donate button="Buy us a coffee"]`, or the "Button text" field in the block's sidebar. A text set on the block or in the shortcode wins over the one from the settings page; without any, the widget uses its built-in text in the page language.

== Installation ==

1. Install the plugin from Plugins > Add New and activate it.
2. Open Settings > Bitcoin Donations, choose the network and the source of your addresses (wallet, address list or one fixed address), paste it and save.
3. Compare the three addresses shown with your wallet, type the last 6 characters of the last of the addresses shown (the third) and confirm. The first payment check runs shortly after in the background (WP-cron: it runs when your site is visited, or from a real cron job); until then the settings page says it is waiting for it. Then add the block or the shortcode `[bitcoin_donate]` to a page.
4. Optional: enter a Lightning address and/or a BOLT12 offer and save. They need no confirmation of their own: with Lightning only (no on-chain source) they are shown to visitors right away, otherwise together with the on-chain addresses once you have confirmed those. Press "Check Lightning address" if you want to see that the domain of your address answers.

== Frequently Asked Questions ==

= The settings page says GMP is missing. =

Descriptor and xpub input need the PHP extension GMP. Ask your host to enable it, or choose "Address list" and paste addresses exported from your wallet. That mode works without GMP.

= Why do I have to confirm three addresses? =

A wrong xpub (for example from another account) would silently send donations to a wallet you do not control. Comparing addresses with your wallet catches that. Until you confirm, visitors see nothing (not even Lightning options entered next to an on-chain source). If you later change the wallet, the list or the network so that other addresses result, the widget disappears again until you confirm.

= I use a page cache plugin. =

The widget is part of the page, so a cached page shows the address that was valid when it was saved. After a donation, the next address appears only when the cache is refreshed; until then another donor may send to the already used address. The donation still arrives, but privacy is reduced. Clear your cache after every change of the wallet and consider a short cache lifetime for pages with the widget. The core component also has a mode where the browser fetches the address; this plugin does not use it yet.

= What does "Check Lightning address" do? =

When you press it, the settings are saved first, then your server makes one request to the domain of your Lightning address (`https://domain/.well-known/lnurlp/name`) and tells you whether it answers with a valid payment request. Nothing is stored and nothing is sent anywhere else. It never runs by itself. A BOLT12 offer has no server to ask, so only its format is checked.

= Can I use my own payment-check service? =

Yes: choose "Your own Esplora instance" and enter its address. On a network of sites (multisite) only the network administrator can enter that address; site administrators choose between the default and what the network administrator set. This stops a site from pointing the server at your internal network.

= Where is my wallet stored? =

In the database of your site, in the plugin's own options. Nothing is written to the uploads folder. Administrators and anyone with access to the database or its backup can see the descriptor or xpub (public keys only). Deactivating the plugin deletes nothing; deleting the plugin removes its settings and state (on every site of a network). After reinstalling you must enter the wallet and confirm the addresses again.

= Is there a JSON interface? =

Not in WordPress. If you need one, use the standalone component.

= Why are error messages about my input in English? =

They are exact messages of the shared core component, also used outside WordPress and easy to look up in its documentation. The rest of the plugin, including the settings page, comes translated into 19 languages (Arabic, Chinese, Czech, Dutch, French, German, Indonesian, Italian, Japanese, Korean, Persian, Polish, Brazilian Portuguese, Russian, Slovak, Spanish, Turkish, Ukrainian, Vietnamese). These are machine translations; corrections are welcome on translate.wordpress.org.

== External services ==

The plugin contacts two kinds of external services, both only from the web server of your site, never from the visitor's browser.

= 1. Payment-check service (Esplora API) =

To know when to show the next address, the web server of your site asks a payment-check service ("Esplora" API) whether the address on display has received a payment. By default this is mempool.space; you can replace it with your own Esplora instance.

* **What is sent:** the donation address currently on display, in the request URL. The service also sees the IP address of your web server. It does not receive your site address, your xpub or your descriptor. Because the addresses of one wallet are asked about in turn, the operator of the service may be able to link them into one wallet. For sensitive use, run your own instance.
* **When:** once on the settings page when you view it with saved but not yet confirmed settings (a test request) or when you press "Test connection", and then about once per minute in the background (a WP-cron event; it runs when your site receives visits unless you use a real cron job). Showing a page never waits for it. Nothing is contacted before you have saved settings, and the visitor's browser never contacts the service.
* **Where:** `https://mempool.space/` (mainnet; the testnet4 and signet networks use the matching paths on the same host), or the address you enter.
* **Terms and privacy:** mempool.space [terms of service](https://mempool.space/terms-of-service) and [privacy policy](https://mempool.space/privacy-policy).

= 2. Lightning address check (optional) =

Only if you enter a Lightning address and press "Check Lightning address" on the settings page, the web server of your site makes one request to the provider of that address, to see whether it answers with a valid payment request (LNURL-pay, LUD-16).

* **What is sent:** one GET request to `https://domain/.well-known/lnurlp/name`, where `name@domain` is your Lightning address. The provider also sees the IP address of your web server. The request carries a generic user agent (not your site address), no cookies and no wallet data. Redirects are not followed and addresses on a private network are refused.
* **When:** only when you press the button (the settings are saved first). Never automatically, never on a page view, never by a visitor. A BOLT12 offer is never fetched; only its format is checked.
* **Where:** the domain of your own Lightning address, which is the provider you chose yourself (for example your wallet or Lightning service).
* **Terms and privacy:** those of that provider; the plugin cannot name them in advance because the host depends on your address.

== Privacy ==

The plugin does not track visitors, sets no cookies and stores nothing about them. It offers suggested text for your privacy policy under Settings > Privacy. Its only outgoing requests are the ones described under External services: the payment check, and the Lightning address check only when you press its button.

== Source code ==

All code, including JavaScript, is shipped unminified in this plugin. The source is public at https://github.com/chvaja/bitcoin-donations-php. The folder `wordpress/` holds the plugin; the folder `core/` of the installed plugin is a copy of the repository's `src/` and `public/`, built by `tools/build-wordpress-plugin.php`. The build renames the PHP namespace of the copy to `BitcoinDonationsWp\Core` so that it cannot clash with another copy of the component on the same site, and adds a direct-access guard to each file. The bundled QR code library (qrcode-generator, MIT) is in `core/public/vendor/`.

== Screenshots ==

1. The donation dialog, Lightning tab.
2. The On-chain tab.
3. Dark mode follows the visitor's settings.
4. The settings page.

== Changelog ==

{{CHANGELOG}}

Full changelog: https://github.com/chvaja/bitcoin-donations-php/blob/main/wordpress/CHANGELOG
