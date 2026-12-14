# Alternatives and limits

## Alternatives

- **BTCPay Server** is the right choice if you need invoices, Lightning, accounting, refunds or many payments. It is a full payment processor with its own server and node or indexer. This component is one folder on ordinary PHP hosting and does only one thing: it shows the next unused address of your wallet, a fixed address, or your Lightning address and BOLT12 offer. If you already run BTCPay Server, use its Pay Button or donation app instead; this component is for people who cannot or do not want to run a server.
- **A static address** is the simplest option, but every donation reuses it, so anyone can see your balance and history.
- **Hosted services** need an account with a third party and may hold your xpub or a deposit address on their side. Check what the one you consider holds.

## What this does not do

- Connect to your own Electrum server or Bitcoin Core (only Esplora-compatible services).
- Tell you "a donation arrived" (no notifications).
- Create Lightning invoices or check Lightning payments (it only shows your Lightning address and BOLT12 offer), and Silent Payments.
- Compute addresses without GMP (use a pre-generated list).
