# Demo input

`demo/addresses.txt` holds the signet (test network) receive addresses, one per line, that the `pages` workflow renders with the real widget renderer into a static GitHub Pages site. The rendered page carries the warning "Signet demo, do not send real bitcoin". It also shows a placeholder Lightning address and BOLT12 offer that cannot be paid.

## Where the current list comes from

The list is a public test list, not a wallet of the maintainer. It is derived from the public key of BIP32 test vector 1 (master key, `m`), re-encoded for test networks:

- Mainnet extended public key: `xpub661MyMwAqRbcFtXgS5sYJABqqG9YLmC4Q1Rdap9gSE8NqtwybGhePY2gZ29ESFjqJoCu1Rupje8YtGqsefD265TMg7usUDFdp6W1EGMcet8`
- Same key, testnet encoding: `tpubD6NzVbkrYhZ4XgiXtGrdW5XDAPFCL9h7we1vwNCpn8tGbBcgfVYjXyhWo4E1xkh56hjod1RhGjxbaTLV3X4FyWuejifB9jusQ46QzG87VKp`
- Descriptor (native segwit, receive branch): `wpkh(tpubD6NzVbkrYhZ4XgiXtGrdW5XDAPFCL9h7we1vwNCpn8tGbBcgfVYjXyhWo4E1xkh56hjod1RhGjxbaTLV3X4FyWuejifB9jusQ46QzG87VKp/0/*)`, network `signet`, indexes 0 to 19.

To re-derive, put that descriptor and `'network' => 'signet'` in a configuration file and run `php bin/bitcoin-donations derive 20 --config=<file>`.

This is a permanent public test list on signet: anyone can derive these addresses from the published test vector, so never send real bitcoin to them.
