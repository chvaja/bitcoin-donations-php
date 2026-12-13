<?php
// Copy to config.php OUTSIDE your web root. Provide exactly ONE wallet input.
return [
    // 1) An output descriptor, or the text of a wallet backup (BSMS, Coldcard/Sparrow multisig file,
    //    listdescriptors JSON). Receive branch only; change addresses are never shown.
    'descriptor' => 'wpkh([d34db33f/84h/0h/0h]xpub.../<0;1>/*)',

    // 2) Or a file with such text:   'wallet_file' => '/path/to/wallet-backup.txt',
    // 3) Or a bare extended public key. ypub/zpub decide the address type by themselves;
    //    for xpub/tpub you MUST say which type:   'xpub' => 'zpub...',  'script_type' => 'wpkh',
    //    ('pkh', 'wpkh', 'sh-wpkh' or 'tr')
    // 4) Or a list of pre-generated addresses (works without the GMP extension):
    //    'addresses' => [ 'bc1q...', 'bc1q...' ],  or  'addresses_file' => '/path/one-address-per-line.txt',

    // 'network' => 'mainnet',   // mainnet (default), testnet4 or signet

    // REQUIRED to show anything: paste the first three addresses after comparing them with your wallet.
    // Run `bin/bitcoin-donations setup` or open setup.php to see them.
    'confirmed_addresses' => [],

    'label' => 'Donation',
    'ttl' => 60,                        // seconds between payment checks
    // 'esplora_url' => 'https://mempool.space/api',   // or your own Esplora instance
    // 'storage_dir' => __DIR__ . '/storage',          // must be writable and OUTSIDE the web root
    // 'assets_url' => '/bitcoin-donations',           // where you copied the public/ folder
    // 'setup_page' => true,
    // 'texts' => [ 'title' => 'Donate bitcoin', 'copy' => 'Copy', 'copied' => 'Copied' ],
];
