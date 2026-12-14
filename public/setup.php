<?php
declare( strict_types = 1 );

// Installation check, served while the first on-chain addresses are waiting for confirmation (or as set by
// 'setup_page'). Shows what to compare with your wallet. Once they are confirmed the page is off; diagnostics for
// the owner: `bin/bitcoin-donations setup`. It never contacts the domain of a Lightning address (that check is
// `bin/bitcoin-donations setup --check-lightning`).

define( 'BITCOIN_DONATIONS_ENTRY', true );
require __DIR__ . '/bootstrap.php';

$e = static fn ( $s ): string => htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

$config = bd_load_config( $bdConfigPath );
if ( $config === null || ! $config->setupPageEnabled() ) {
    http_response_code( 404 );
    exit;
}

header( 'Content-Type: text/html; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Cache-Control: no-store' );

try {
    $report = BitcoinDonations\Setup::inspect( $config, BitcoinDonations\default_http_client(), new BitcoinDonations\SystemClock(), $_SERVER['DOCUMENT_ROOT'] ?? null );
} catch ( Throwable $failure ) {
    http_response_code( 500 );
    exit;
}
$assets = $e( $config->assetsUrl );
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>Bitcoin donations: setup</title>
<link rel="stylesheet" href="<?= $assets ?>/bitcoin-donations.css">
</head>
<body class="bd-setup">
<h1>Bitcoin donations: setup</h1>
<?php if ( $report['config_error'] !== null ) : ?>
<p class="bd-problem">Configuration problem. Run <code>php bin/bitcoin-donations setup</code> on the server to see the details.</p>
<?php else : ?>
    <?php if ( ! $report['confirmed'] ) : ?>
        <?php foreach ( $report['warnings'] as $warning ) : ?>
<p class="bd-problem"><?= $e( $warning ) ?></p>
        <?php endforeach; ?>
<p>Nothing is shown to visitors until you confirm <?= $report['mode'] === 'fixed' ? 'the address' : 'the first addresses' ?>.</p>
<p>Using: <?= $e( $report['description'] ) ?> on <?= $e( $report['network'] ) ?>.</p>
        <?php if ( $report['script_type_note'] !== null ) : ?>
<p><?= $e( $report['script_type_note'] ) ?></p>
        <?php endif; ?>
<p><?= $report['mode'] === 'fixed' ? 'Compare this address with your wallet:' : 'Compare these with the first receive addresses in your wallet:' ?></p>
<ol>
        <?php foreach ( $report['addresses'] as $address ) : ?>
<li><code><?= $e( $address ) ?></code></li>
        <?php endforeach; ?>
</ol>
    <?php elseif ( $report['mode'] === 'lightning' ) : ?>
<p>Lightning only: there is no on-chain address and no payment check.</p>
    <?php endif; ?>
    <?php if ( $report['lightning_error'] !== null ) : ?>
<p class="bd-problem">Lightning configuration problem (it is ignored; the on-chain widget is not affected): <?= $e( $report['lightning_error'] ) ?></p>
    <?php endif; ?>
    <?php if ( ! $report['confirmed'] ) : ?>
<p>If everything matches, paste this into your configuration file:</p>
<pre><?= $e( $report['snippet'] ) ?></pre>
    <?php endif; ?>
    <?php if ( $report['esplora_test'] !== null ) : ?>
<p>Payment check service: <?= match ( true ) {
    $report['esplora_test']['ok'] => 'reachable',
    $report['esplora_test']['kind'] === 'busy' => 'being tested by another request, reload in a moment',
    $report['esplora_test']['kind'] === 'storage' => 'not tested (the storage directory is not writable)',
    default => 'not reachable',
} ?></p>
    <?php endif; ?>
    <?php if ( $report['pending'] === [] ) : ?>
<p>Nothing is waiting for confirmation. Without <code>'setup_page'</code> in the configuration this page now answers with 404; diagnostics: <code>bin/bitcoin-donations setup</code>.</p>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
