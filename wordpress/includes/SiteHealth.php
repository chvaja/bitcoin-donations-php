<?php
declare( strict_types = 1 );

namespace BitcoinDonationsWp;

defined( 'ABSPATH' ) || exit;

/** A direct Site Health test fed by the core's installation report; it never contacts the payment-check service. */
final class SiteHealth
{
    public const TEST_ID = 'bitcoin_donations_payment_check';

    public function __construct( private readonly Runtime $runtime )
    {
    }

    public function register(): void
    {
        add_filter( 'site_status_tests', [ $this, 'addTest' ] );
    }

    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public function addTest( array $tests ): array
    {
        $tests['direct'][ self::TEST_ID ] = [
            'label' => __( 'Bitcoin donations payment check', 'self-custody-donations-for-bitcoin' ),
            'test' => [ $this, 'run' ],
        ];
        return $tests;
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $health = $this->runtime->health();
        [ $status, $label, $description ] = match ( true ) {
            $health['status'] === 'static' => [ 'good', __( 'Bitcoin donations are set up', 'self-custody-donations-for-bitcoin' ), __( 'A fixed address or Lightning only is used, so no payment check is needed.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'working' && ! $health['exhausted'] => [ 'good', __( 'Bitcoin donations are being checked', 'self-custody-donations-for-bitcoin' ), __( 'The payment-check service answers and the donation address advances after payments.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'working' => [ 'recommended', __( 'The bitcoin address list is used up', 'self-custody-donations-for-bitcoin' ), __( 'Every address of the list has received a payment. Add more addresses in the Bitcoin Donations settings.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'failing' && $health['kind'] === 'storage' => [ 'recommended', __( 'Bitcoin donations cannot store their state', 'self-custody-donations-for-bitcoin' ), __( 'The plugin could not save its state, so no payment check can run. Check the database and the Bitcoin Donations settings.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'failing' => [ 'recommended', __( 'Bitcoin donations cannot check payments', 'self-custody-donations-for-bitcoin' ), __( 'The payment-check service has not answered correctly. The last verified address stays on display. Check the Bitcoin Donations settings.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'error' => [ 'critical', __( 'The bitcoin donation settings cannot be used', 'self-custody-donations-for-bitcoin' ), __( 'Visitors see nothing. Open the Bitcoin Donations settings to see the problem.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'unconfirmed' => [ 'recommended', __( 'Bitcoin donation addresses are not confirmed yet', 'self-custody-donations-for-bitcoin' ), __( 'Visitors see nothing until you confirm the first addresses in the Bitcoin Donations settings.', 'self-custody-donations-for-bitcoin' ) ],
            $health['status'] === 'waiting' => [ 'recommended', __( 'Bitcoin donations are waiting for the first payment check', 'self-custody-donations-for-bitcoin' ), __( 'The addresses are confirmed. The widget appears after the first scheduled check; WP-cron runs when the site is visited, or from a real cron job.', 'self-custody-donations-for-bitcoin' ) ],
            default => [ 'recommended', __( 'Bitcoin donations are not set up yet', 'self-custody-donations-for-bitcoin' ), __( 'Nothing is shown to visitors until you finish the Bitcoin Donations settings.', 'self-custody-donations-for-bitcoin' ) ],
        };
        return [
            'label' => $label,
            'status' => $status,
            'badge' => [ 'label' => __( 'Bitcoin donations', 'self-custody-donations-for-bitcoin' ), 'color' => $status === 'good' ? 'green' : ( $status === 'critical' ? 'red' : 'orange' ) ],
            'description' => '<p>' . esc_html( $description ) . '</p>',
            'actions' => '',
            'test' => self::TEST_ID,
        ];
    }
}
