# Wallets: where to find your descriptor or xpub

## Where to find your descriptor or xpub

Paste an **output descriptor** if your wallet offers one; it works for single-signature and multisig wallets. Otherwise paste the **xpub/ypub/zpub** of the account you receive on. Wallet files in other formats are refused, and the message says what to paste instead. Menu names change between versions, so each row links to the wallet's own documentation. Last checked against that documentation on 2026-12-13.

| Wallet | What to paste and where to look |
|---|---|
| Sparrow | The wallet's output descriptor (best for multisig) or its extended public key. See the [Sparrow documentation](https://sparrowwallet.com/docs/). Do not paste Sparrow's wallet file. |
| Electrum | The master public key: Wallet > Information ([docs](https://electrum.readthedocs.io/en/latest/coldstorage.html)). An xpub is read as Native SegWit unless you set `script_type`; a zpub or ypub decides itself. Do not paste the wallet file. |
| Bitcoin Core | `listdescriptors` ([RPC docs](https://bitcoincore.org/en/doc/)) lists one receive descriptor per address type. Paste only the one for your address type with `"internal": false`, not the whole JSON. Without the `true` argument the output contains public keys only; never paste output that contains private keys. |
| Trezor (Trezor Suite) | The account's public key (xpub) is in Trezor Suite's account details; follow the [Trezor support pages](https://trezor.io/support). Use the account you receive on. A Native SegWit account (the default) needs nothing more. |
| Ledger (Ledger Live) | Ledger Live shows the account's extended public key as "xpub" even for a Native SegWit account; paste it as it is. Steps: [Ledger support](https://support.ledger.com/). |
| Nunchuk | Export the wallet configuration as BSMS or descriptor and paste that. Nunchuk's BSMS export is read; the public samples are equivalent files built from public test keys, with addresses from Bitcoin Core. See [nunchuk.io](https://nunchuk.io/). |
| BlueWallet | Wallet details > Show Wallet XPUB ([docs](https://bluewallet.app/docs/wallet-details/)). |
| Coldcard | Single-signature: Advanced/Tools > Export Wallet > Descriptor. Multisig: Settings > Multisig Wallets > your wallet > Descriptors ([docs](https://coldcard.com/docs/descriptor_export/)). If an export has several lines, paste the receive descriptor only. The generic JSON file is refused: paste its `_pub` value (ypub or zpub), or a descriptor. |
| Specter Desktop | See the [Specter documentation](https://docs.specter.solutions/desktop/). Do not paste the wallet JSON file. |
| Keystone, Passport, Jade | Take the descriptor or xpub from the companion app you pair the device with (for example Sparrow), or see the device vendor's documentation. |

A descriptor for donations must end in `/*` (or `/<0;1>/*`), because the component moves to the next address; a descriptor of a single fixed address is refused (use the `address` option for that, see [A single fixed address](installation.md#a-single-fixed-address)). If your wallet gives you no descriptor or xpub, copy a list of receive addresses instead.

## Verified wallet formats

This table tells you which of the things you can paste into the component are known to work, and how that was checked. Every row is a test in [`tests/SampleFormatsTest.php`](../tests/SampleFormatsTest.php); the expected first address of each sample never comes from this code. Sources and licences of the samples: [`tests/fixtures/samples/manifest.json`](../tests/fixtures/samples/manifest.json) and [`NOTICE.md`](../tests/fixtures/samples/NOTICE.md).

| What you paste | Supported | Expected address comes from |
|---|---|---|
| A bare extended public key: `zpub`, `ypub`, `upub`, `vpub`, or `xpub` (read as Native SegWit unless you set `script_type`); from Electrum, Coldcard and most single-signature wallets | Yes, verified against an official sample | The BIP49, BIP84 and BIP86 test vectors, Electrum's tests, a Coldcard export |
| An output descriptor, with or without key origin, including `tr()`, `pkh()` and the `<0;1>` receive/change form | Yes, verified against an official sample | The BIP84 and BIP86 keys, a Coldcard export |
| A BSMS text file (Sparrow, BIP129; also `sh(wsh(multi))` multisig) | Yes, verified against an official sample | The BIP129 vectors and Sparrow's tests |
| A BSMS file from Nunchuk | Yes. Nunchuk's BSMS export is read; the public samples are equivalent files built from public test keys | Bitcoin Core |
| A Coldcard multisig text file (Zpub keys included) | Yes, verified against an official sample | Electrum's and Sparrow's tests |
| A JSON file from Coldcard, Keystone, Specter, Electrum or Caravan, a Sparrow wallet file, a Specter DIY `addwallet` line, or a descriptor with a label in front | No – the message tells you what to paste instead | – |

Notes:

- A BSMS file whose first address does not match, that lists a single fixed key, or that restricts the path to something else is refused. A Coldcard multisig file that lists fewer keys than its `Policy: M of N` line is refused.
- The public Nunchuk samples (`tests/fixtures/wallet-files/bsms-nunchuk-*`) are equivalent files built from public test keys, with addresses from Bitcoin Core.

Back to [Installation and configuration](installation.md).
