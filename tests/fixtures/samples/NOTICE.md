# Sample attribution

The files in this folder are test samples. Each sample names its source and licence in `manifest.json`.

| Folder / source | Origin | Licence |
|---|---|---|
| `sparrow/` | Test resources of [Sparrow Wallet](https://github.com/sparrowwallet/sparrow), commit 97b304488e5200ab5d8b42b4a37eee457adeb63a (`src/test/resources/com/sparrowwallet/sparrow/io/`). Copied unchanged. `cc-multisig-export-missingkey.txt` was taken from the `master` branch of the same repository (file path as above), also unchanged. | Apache-2.0, full text in `LICENSE-Apache-2.0.txt` |
| `bip129/` | Test vectors of [BIP129](https://github.com/bitcoin/bips/blob/c1adae92e056679a24d0849d46a9909e5f3cbf93/bip-0129.mediawiki) (round-2 records, copied from the specification text) | BSD-2-Clause |
| BIP49, BIP84, BIP86 vectors (inline in `manifest.json`) | The [BIPs](https://github.com/bitcoin/bips) | PD, CC0-1.0, BSD-2-Clause |
| Electrum vectors (inline in `manifest.json`) | [Electrum](https://github.com/spesmilo/electrum) `tests/test_wallet_vertical.py` at commit d3e83df8f4eaf89db621b7bcfdf227f338855340 (keys and addresses only) | MIT |

Samples of projects with a licence that does not fit this project (for example the GPL-3.0 Nunchuk libraries) are not copied.
Equivalent samples are built from public test keys instead and marked as such.
The Sparrow files carry the expected addresses of Sparrow's and Coldcard's own tests only where the manifest lists addresses; all other Sparrow files are expected to be refused.

## Electrum licence (MIT)

The Electrum vectors above come from the file LICENCE of the Electrum repository at the same commit:

    The MIT License (MIT)

    Copyright (c) 2011-2024 The Electrum developers
    Copyright (c) 2011-2024 Thomas Voegtlin

    Permission is hereby granted, free of charge, to any person obtaining
    a copy of this software and associated documentation files (the
    "Software"), to deal in the Software without restriction, including
    without limitation the rights to use, copy, modify, merge, publish,
    distribute, sublicense, and/or sell copies of the Software, and to
    permit persons to whom the Software is furnished to do so, subject to
    the following conditions:

    The above copyright notice and this permission notice shall be
    included in all copies or substantial portions of the Software.

    THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND,
    EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
    MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND
    NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE
    LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION
    OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION
    WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
