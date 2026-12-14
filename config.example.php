<?php
// Copy to config.php OUTSIDE your web root. Provide exactly ONE on-chain input (or none for Lightning only).
return [
    // 1) An output descriptor, or the text of a wallet backup (BSMS, Coldcard/Sparrow multisig file,
    //    listdescriptors JSON). Receive branch only; change addresses are never shown.
    'descriptor' => 'wpkh([d34db33f/84h/0h/0h]xpub.../<0;1>/*)',

    // 2) Or a file with such text:   'wallet_file' => '/path/to/wallet-backup.txt',
    // 3) Or a bare extended public key:   'xpub' => 'zpub...',
    //    ypub/zpub decide the address type by themselves; a bare xpub/tpub is read as Native SegWit (wpkh).
    //    Set 'script_type' ('pkh', 'sh-wpkh' or 'tr') only if your wallet shows addresses starting with 1, 3 or bc1p.
    // 4) Or a list of pre-generated addresses (works without the GMP extension):
    //    'addresses' => [ 'bc1q...', 'bc1q...' ],  or  'addresses_file' => '/path/one-address-per-line.txt',
    // 5) Or ONE fixed address that never changes (no payment check, no GMP; an xpub is better for privacy):
    //    'address' => 'bc1q...',
    // 6) Or no on-chain input at all: with only 'lightning_address' and/or 'bolt12_offer' below, Lightning only.

    // 'network' => 'mainnet',   // mainnet (default), testnet4 or signet

    // REQUIRED to show anything: paste the first three addresses (or the one fixed address) after comparing them with your wallet.
    // Run `bin/bitcoin-donations setup` or open setup.php to see them.
    // No cron job is needed: a visit starts the payment check when it is due. Optional, for busy sites:
    // run `bin/bitcoin-donations refresh` from cron (every minute is fine).
    'confirmed_addresses' => [],

    // Payment description: sent with the on-chain payment request (wallets show it) and shown as one quiet line under the dialog title.
    // Without it, the request says "Donation" and the dialog shows no line.
    'label' => 'Your site name',
    'ttl' => 60,                        // seconds between payment checks
    // 'esplora_url' => 'https://mempool.space/api',   // or your own Esplora instance
    // 'storage_dir' => __DIR__ . '/storage',          // must be writable and OUTSIDE the web root
    // 'assets_url' => '/bitcoin-donations',           // where you copied the public/ folder
    // 'setup_page' => false,          // setup.php is served only while the addresses are waiting for confirmation; set true/false to override
    // 'check_on_request' => true,     // false: only `bin/bitcoin-donations refresh` (cron) checks payments; visits never trigger one

    // Optional Lightning. A Lightning address ("name@example.com") gets an LNURL QR code (works in most Lightning
    // wallets) and is shown as text. A reusable BOLT12 offer ("lno1...") gets its own QR code (newer wallets).
    // The widget has a Lightning tab (the default) and an On-chain tab. Showing them fetches and resolves nothing;
    // they appear as soon as they are valid. `bin/bitcoin-donations setup --check-lightning` asks the domain of your
    // Lightning address once whether it answers.
    // 'bolt12_offer' => 'lno1...',
    // 'lightning_address' => 'you@example.com',

    // The widget speaks the language of the page (lang attribute). Override single texts if you wish.
    // The key 'bitcoin' names the On-chain tab and 'lightning' the Lightning tab:
    // 'texts' => [ 'title' => 'Support us', 'donate' => 'Donate with bitcoin', 'close' => 'Close', 'copy' => 'Copy', 'copied' => 'Copied', 'open' => 'Open in wallet', 'nohandler' => '...', 'bitcoin' => '...', 'lightning' => '...', 'lnurlnote' => '...', 'bolt12note' => '...' ],
];
