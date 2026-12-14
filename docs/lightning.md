# Lightning (optional)

The widget can take donations over Lightning next to, or instead of, on-chain bitcoin. Lightning suits small amounts: the fee is close to nothing and the payment arrives at once. On-chain suits larger amounts and works with every wallet. The widget offers what you configure, with two tabs: **Lightning** (opens first) and **On-chain**.

Add one or both of these to `config.php`:

- `lightning_address` (`name@example.com`): a Lightning address. It gives the **LNURL** code.
- `bolt12_offer` (`lno1...`): a reusable BOLT12 offer from your Lightning wallet. It gives the **BOLT12** code.

## LNURL and BOLT12

They are two different ways to be paid over Lightning, and the widget shows each as its own QR code, because no single code works everywhere. (Putting both in one code, or an offer into the on-chain request, would make the code unreadable for some wallets, so we do not.)

| | LNURL (Lightning address) | BOLT12 offer |
|---|---|---|
| How it works | The donor's wallet fetches a payment request from a web server at your address's domain (`https://domain/.well-known/lnurlp/name`) | The donor's wallet sends the payment straight to your node through the Lightning network; no web server is involved |
| Support | Most Lightning wallets | Newer wallets, for example Phoenix |
| Privacy | The server of the address's domain sees the requests | More private: BOLT12 offers from wallets that use blinded paths (for example Phoenix) do not reveal your node; an offer without blinded paths contains your node ID. No web server sits in between. |
| Needs a running server | Yes, the one that serves your Lightning address (usually your wallet provider's, or your own) | No, as long as your node or wallet can be reached |

When both are configured, a small LNURL / BOLT12 switch appears under the Lightning tab (LNURL first, since more wallets read it). With only one, the switch is not shown.

**LNURL code.** The component turns `name@example.com` into the LNURL-pay address `https://example.com/.well-known/lnurlp/name` (LUD-16) and draws it as a bech32 `LIGHTNING:LNURL1...` code, which is the form most wallets scan. The line under the code shows the Lightning address as text, which also works for people who type it and for wallets that resolve addresses through BIP 353 (the same `name@example.com` text).

**BOLT12 code.** The code is the offer alone. The line under it shows the offer shortened; the copy button copies all of it. An offer may be up to 3000 characters long (real offers with blinded paths run from about 300 to over 1000), so that every accepted offer fits one QR code. The dialog sizes the code so that every module is at least 3 CSS pixels wide (on a screen narrower than the code it shrinks).

**BIP 353.** One Lightning address can serve both: wallets that understand BIP 353 look up a DNS record for `name@example.com` that points to your BOLT12 offer, while other wallets use LNURL through the same address. Setting up that DNS record is done at your Lightning address provider or domain, not in this component; it is never fetched or resolved here.

Under each code there is exactly one line, with only the value of the code that is shown and its copy icon (no label; the icon is named for screen readers). Copying, a click on the code and "Open in wallet" all follow the shown code (`lightning:LNURL1...`, `lightning:lno1...`, or the `bitcoin:` request on the On-chain tab).

## Lightning only

With no on-chain input in `config.php`, only a `lightning_address` and/or a `bolt12_offer`, the widget shows Lightning only, without an On-chain tab. There is no payment check, no payment-check service is contacted, no storage is used and GMP is not needed. Here an invalid entry is a configuration error, because nothing else could be shown.

```php
return [
    'lightning_address' => 'you@example.com',
];
```

## Checks

**Lightning values need no confirmation.** A Lightning address or BOLT12 offer is shown as soon as it is configured and valid. Check it yourself when you enter it: nothing compares it with your wallet or node. `setup` lists the values as configured (normalised: lower case, trimmed). The on-chain addresses are still confirmed (see [Installation](installation.md#confirm)); a list stored by an earlier version that still contains Lightning entries keeps working, the extra entries are ignored.

Both are format-checked: the offer is never fetched or resolved (a DNS lookup could be spoofed). Next to an on-chain input, an invalid Lightning entry does not hide the widget: it is ignored as if it were not configured, and the setup page and command report the problem.

**Checking a Lightning address on request.** `php bin/bitcoin-donations setup --check-lightning` makes one request from your server to `https://domain/.well-known/lnurlp/name` (LUD-16) and reports whether the domain answers with a valid payment request (`tag` is `payRequest`, a callback address, and a minimum and maximum amount). Redirects are not followed, the answer is not stored or logged, and the report names only the kind of problem. A BOLT12 offer has no server to ask, so only its format is reported. This runs only when you ask for it: the setup page, the widget and `api.php` never contact the domain of a Lightning address. The WordPress plugin has the same check behind a button on its settings page.

Back to [Installation and configuration](installation.md).
