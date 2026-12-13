# Security

## Reporting a vulnerability

Please use GitHub's private vulnerability reporting for this repository (Security tab, "Report a vulnerability"). Do not open a public issue for security problems.

## What this component protects

- **Keys.** It only ever handles public keys. Private keys (xprv, WIF and similar) are refused at configuration time and never stored or logged.
- **Your xpub / descriptor.** It never leaves your server: not in pages, the JSON endpoint, error messages, logs or the state file. Error messages describe the kind and position of a problem, never key material.
- **Wrong or unsafe wallet input.** Unsupported or ambiguous input is refused with a clear error and nothing is shown to visitors. Nothing is shown either until the owner has confirmed the first three addresses against their wallet.
- **Wallet gap limit.** The shown address never runs more than 14 positions ahead of the last address with a confirmed payment, so cheap cancelled payments cannot push the component beyond what a restored wallet scans.

## What it does not protect

- **Anyone who can write to your configuration file or the `storage/` directory can influence which address is shown**, including replacing the list of addresses. Protect your server accordingly. This is outside the threat model.
- **The payment service sees the donation addresses.** The Esplora operator (mempool.space by default) sees every address the component asks about and your server's IP address. Since the queries come from one server in sequence, the operator can link the addresses into one wallet and learn your full donation history. It does not see your xpub. Use your own Esplora instance for sensitive use (`esplora_url`).
- **Payment status is only as good as that service.** A dishonest or compromised service can make the component skip addresses (or, with the push limit, repeat one).
- **The state directory must not be public.** `storage/` holds the current position, which reveals how many donations you received. Keep it outside the web root; the setup output warns if it is inside.
- **Timing.** Key arithmetic is not constant time; only public keys are involved.
- **Page caches** of your own site delay address changes by their cache time.

## Releases

Releases are published as signed git tags. The signing key fingerprint is published here by the maintainer at release time:

`Fingerprint: (to be added by the maintainer before the first release)`
