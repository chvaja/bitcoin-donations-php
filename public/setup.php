<?php
declare( strict_types = 1 );

// Installation check. Before confirmation: the first addresses to compare with your wallet.
// After confirmation: only whether payment checking works. Disable with 'setup_page' => false.

define( 'BITCOIN_DONATIONS_ENTRY', true );
require __DIR__ . '/bootstrap.php';

$e = static fn ( $s ): string => htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

$config = bd_load_config( $bdConfigPath );
if ( $config === null || ! $config->setupPage ) {
    http_response_code( 404 );
    exit;
}

header( 'Content-Type: text/html; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Cache-Control: no-store' );

try {
    $report = BitcoinDonations\Setup::inspect( $config, BitcoinDonations\default_http_client(), new BitcoinDonations\SystemClock(), $_SERVER['DOCUMENT_ROOT'] ?? null );
} catch ( Throwable $e ) {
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
<p class="bd-problem">Configuration problem: <?= $e( $report['config_error'] ) ?></p>
<?php else : ?>
    <?php foreach ( $report['warnings'] as $warning ) : ?>
<p class="bd-problem"><?= $e( $warning ) ?></p>
    <?php endforeach; ?>
    <?php if ( ! $report['confirmed'] ) : ?>
<p>Nothing is shown to visitors until you confirm the first addresses.</p>
<p>Using: <?= $e( $report['description'] ) ?> on <?= $e( $report['network'] ) ?>.</p>
<p>Compare these with the first receive addresses in your wallet:</p>
<ol>
        <?php foreach ( $report['addresses'] as $address ) : ?>
<li><code><?= $e( $address ) ?></code></li>
        <?php endforeach; ?>
</ol>
<p>If they match, paste this into your configuration file:</p>
<pre><?= $e( $report['snippet'] ) ?></pre>
<p>Payment check service: <?= $report['esplora_test']['ok'] ? 'reachable' : 'not reachable (' . $e( $report['esplora_test']['kind'] ) . ')' ?></p>
    <?php else : ?>
        <?php $health = $report['health']; ?>
        <?php if ( $health['working'] ) : ?>
<p>Payment check: working.</p>
        <?php elseif ( $health['kind'] === null ) : ?>
<p>Payment check: waiting for the first successful check.</p>
        <?php else : ?>
<p class="bd-problem">Payment check: not working<?= $health['since'] ? ' since ' . $e( gmdate( 'Y-m-d H:i', $health['since'] ) ) . ' UTC' : '' ?> (<?= $e( $health['kind'] ) ?>). The shown address stops advancing until this is fixed.</p>
        <?php endif; ?>
        <?php if ( $health['exhausted'] ) : ?>
<p class="bd-problem">The address list is used up. The last address stays on display; add more addresses.</p>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
