# Changelog

## 1.0.0 - 2026-12-14

- Inputs: an output descriptor, a wallet backup (BSMS including Nunchuk exports, Coldcard and Sparrow multisig files, `listdescriptors` output), a bare xpub/ypub/zpub (an xpub without `script_type` is read as Native SegWit), a list of addresses, or a single fixed address.
- Lightning: a Lightning address (LNURL) and/or a BOLT12 offer, or Lightning only with no on-chain input. Values are format-checked and shown as soon as they are valid; they are never fetched, except for one request to the domain of a Lightning address that the owner asks for (`setup --check-lightning`).
- The owner confirms the first three addresses (or the fixed address) against their wallet before anything is shown to visitors.
- The dialog shows the payment description (the `label`) as one quiet line under its title.
- One line of HTML embeds the widget: a compact button opens a dialog with Lightning and On-chain tabs (when both are configured) and an LNURL / BOLT12 switch. The QR code is drawn in the browser by a bundled library.
- 20 languages (right-to-left for Arabic and Persian), theming through `--bd-*` custom properties, light and dark mode.
- The payment check asks an Esplora service (mempool.space by default, or your own instance) at most once per interval and caches the answer on your server. No cron job is needed. `api.php` sends `Cache-Control: no-store`, so it works behind a page cache or CDN.
- Setup command and setup page, and a WordPress plugin with a settings page, a block and the shortcode `[bitcoin_donate]`.
- Checked against the official BIP test vectors, published wallet samples and addresses derived by Bitcoin Core.
