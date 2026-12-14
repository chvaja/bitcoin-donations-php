# Security

## Status

Version 1.0. The code has not been audited; use it at your own risk. It does its own elliptic-curve arithmetic (no library). That arithmetic is checked against the official BIP test vectors and against addresses derived by Bitcoin Core, and the owner confirms the first three addresses (or the one fixed address) against their own wallet before anything is shown to visitors.

## Reporting a vulnerability

Please use GitHub's private vulnerability reporting for this repository (Security tab, "Report a vulnerability"). Do not open a public issue for security problems. Only the latest release is supported. I aim to acknowledge reports within 7 days and will credit reporters who wish it.

## What this component protects

- **Keys.** It only handles public keys. Private keys (xprv, WIF and similar) are refused at configuration time and never stored or logged.
- **Your xpub or descriptor** is never sent to any service by this component, and it does not appear in pages, the JSON endpoint, error messages, logs or the state file. Error messages describe the kind and position of a problem, never key material. (The WordPress plugin keeps it in the site's database.)
- **Wrong or unsafe wallet input.** Unsupported or ambiguous input is refused with an error, and nothing is shown to visitors. Nothing is shown either until the first three addresses (or the fixed address) are confirmed.
- **Wallet gap limit.** The shown address never runs more than 14 positions ahead of the last address with a confirmed payment, so cheap cancelled payments cannot push the component beyond what a restored wallet scans.

## What it does not protect

- **Lightning values are only format-checked.** The Lightning address and BOLT12 offer are shown as soon as their format is valid and are never verified against your wallet or node, so check them yourself when you enter them. Only when you ask for it (the command `setup --check-lightning` or the "Check Lightning address" button of the WordPress plugin) does your server make one request to the domain of your Lightning address to see whether it answers with a valid payment request; a BOLT12 offer is never fetched. A donor's wallet contacts the server of your Lightning address's domain, which sees those requests.
- **Unconfirmed payments.** The address advances as soon as a payment appears in the mempool. Such a payment can still be replaced (RBF) or dropped. The push limit above bounds the effect, but donors may see the same address again in that case.
- **Anyone who can write to your configuration file or `storage/`** can influence which address is shown, including replacing an address list. Protect your server accordingly.
- **The payment service sees the donation addresses.** The Esplora operator (mempool.space by default) sees every address the component asks about and your server's IP address. Because the queries come from one server in sequence, it can link the addresses into one wallet and learn your donation history. It does not see your xpub. Use your own Esplora instance for sensitive use (`esplora_url`).
- **Payment status is only as good as that service.** A dishonest or compromised service can make the component skip addresses or, because of the push limit, repeat one.
- **The state directory must not be public.** `storage/` holds the current position, which reveals how many donations you received. Keep it outside the web root; the setup page (served while the addresses are waiting for confirmation) warns if it is inside the web root.
- **State files** are written with mode 0600, whatever the umask.
- **Timing.** Key arithmetic is not constant time; only public keys are involved.
- **Page caches** on your own site delay address changes by their cache time.

## Releases

Release tags are signed starting with the first release. The public key is in `.github/release-signing-key.asc`; verify a tag with `git tag -v <tag>` and compare the key fingerprint with this one:

`7C27 CF3B C022 83F7 F2EF  B5A5 34A4 3F77 6558 369A`
