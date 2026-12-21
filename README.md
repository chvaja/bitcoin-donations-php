# bitcoin-donations-php

[![tests](https://github.com/chvaja/bitcoin-donations-php/actions/workflows/tests.yml/badge.svg)](https://github.com/chvaja/bitcoin-donations-php/actions/workflows/tests.yml)
[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![php](https://img.shields.io/badge/php-%E2%89%A5%208.1-777bb4.svg)](composer.json)
[![dependencies: 0](https://img.shields.io/badge/dependencies-0-brightgreen.svg)](composer.json)

A self-hosted PHP component for accepting bitcoin donations on your own site, on-chain and over Lightning. On-chain, everyone sees the same address only until a payment arrives on it, then the next address of your own wallet is shown. This avoids "address reuse": a single reused on-chain address would let anyone see every donation, its total and who sent it, and would link that money to your other coins and to you when you spend it. Over Lightning, each payment uses a fresh one-time invoice, so individual donations do not appear on the public blockchain. Payment servers like [BTCPay Server](docs/alternatives.md) solve this too and do much more, but they need their own server, database and usually a node; this is a single folder and one line of HTML for a donation button.

Live demo (static, signet, do not send real bitcoin): <https://chvaja.github.io/bitcoin-donations-php/>

WordPress: install [Self-Custody Donations for Bitcoin](https://wordpress.org/plugins/self-custody-donations-for-bitcoin/) from the plugin directory.

![The donation button](docs/images/widget-button.png)

| Lightning | On-chain |
| --- | --- |
| ![The donation dialog, Lightning tab](docs/images/dialog-lightning.png) | ![The donation dialog, On-chain tab](docs/images/dialog-onchain.png) |

**Status: version 1.0, not audited. Use at your own risk.** The component does its own elliptic-curve arithmetic (no library); it is checked against the official BIP test vectors and against addresses derived by Bitcoin Core. You confirm the first three addresses against your wallet before anything is shown to visitors. See [SECURITY.md](SECURITY.md) for what it does and does not protect.

## Quick start

1. Put the project outside your web root and copy the contents of `public/` into it ([details](docs/installation.md#upload)).
2. `cp config.example.php config.php` and paste your descriptor, xpub, wallet backup, address list or a single fixed address. Not sure where your wallet shows it? See the [wallet guide](docs/wallets.md).
3. Optional, for Lightning: add your Lightning address (`lightning_address`) and/or a BOLT12 offer (`bolt12_offer`) to `config.php`; see [Lightning](docs/lightning.md).
4. Run `php bin/bitcoin-donations setup`, compare the three addresses (or the one fixed address) with your wallet and paste them into `confirmed_addresses`.
5. Add the widget to a page with one line:

```html
<script src="/bitcoin-donations/bitcoin-donations.js" async></script>
```

That is all: no cron job and no further settings. Visitors see nothing until step 4 is done.

Why both? Lightning suits small amounts with almost no fees and arrives at once; on-chain suits larger amounts and needs no Lightning setup on the donor's side. The widget offers whatever you configured, Lightning first. There are three modes: rotating addresses (default), a single fixed address (an xpub is recommended for privacy; [when a fixed address makes sense](docs/installation.md#a-single-fixed-address)) and Lightning-only.

## Privacy

Your xpub or descriptor is never sent to any service by this component. To check payments, the component asks an Esplora service (mempool.space by default) about the current donation address; that service sees the address and your server's IP. Run your own Esplora instance for sensitive use. The QR code is drawn in the visitor's browser, with no third-party service.

Lightning address (LNURL): the donor's wallet asks the server behind your Lightning address for each invoice, so that server sees every request and the donor's IP address. A BOLT12 offer needs no such server. This component never contacts either. More in [docs/installation.md](docs/installation.md#privacy) and [SECURITY.md](SECURITY.md).

## WordPress

The plugin [Self-Custody Donations for Bitcoin](https://wordpress.org/plugins/self-custody-donations-for-bitcoin/) is in the wordpress.org plugin directory (in WordPress: Plugins > Add New, search for its name). It wraps the same core with a settings page, a block and the shortcode `[bitcoin_donate]`; build details in [docs/wordpress-plugin.md](docs/wordpress-plugin.md).

## Documentation

- [Installation and configuration](docs/installation.md): upload, setup page, confirmation, how the address moves, the single fixed address, address types, command line, requirements
- [Wallets](docs/wallets.md): where to find your descriptor or xpub, verified formats
- [Lightning](docs/lightning.md): Lightning address (LNURL) and BOLT12 offer, Lightning-only setups
- [Appearance and texts](docs/appearance.md): CSS variables, classes, 20 languages
- [For developers](docs/developers.md): server-rendered widget, own endpoint, JSON, how correctness is checked
- [Alternatives and limits](docs/alternatives.md)

## Credits and license

MIT, see [LICENSE](LICENSE). The QR code is drawn by [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) by Kazuhiko Arase (MIT); thank you. Its licence text is in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
