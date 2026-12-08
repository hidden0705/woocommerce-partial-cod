<?php
/**
 * Sandbox gateway for testing the advance → COD flow without real keys.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Sandbox_Gateway
 */
class QPP_Sandbox_Gateway {

	/**
	 * Hook.
	 */
	public static function init() {
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_pay' ) );
	}

	/**
	 * Register the gateway.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function register( $gateways ) {
		$gateways[] = 'QPP_Sandbox_Gateway_Class';
		return $gateways;
	}

	/**
	 * Handle the sandbox pay page.
	 */
	public static function maybe_pay() {
		if ( ! isset( $_GET['qpp_sandbox_pay'] ) ) {
			return;
		}

		$order_id = absint( $_GET['qpp_sandbox_pay'] );
		$order    = wc_get_order( $order_id );
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$token    = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) || '' === $token || ! hash_equals( (string) $order->get_meta( '_qpp_sandbox_token' ), $token ) ) {
			wp_die( esc_html__( 'Invalid sandbox payment link.', 'qadri-partial-cod' ), '', array( 'response' => 400 ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'The sandbox gateway is only available to administrators.', 'qadri-partial-cod' ), '', array( 'response' => 403 ) );
		}

		if ( isset( $_POST['qpp_sandbox_confirm'] ) ) {
			check_admin_referer( 'qpp_sandbox_pay_' . $order_id );
			if ( $order->is_paid() || 'yes' === $order->get_meta( '_qpp_sandbox_paid' ) ) {
				wp_safe_redirect( $order->get_checkout_order_received_url() );
				exit;
			}
			$order->update_meta_data( '_qpp_sandbox_paid', 'yes' );
			$order->save();
			$order->payment_complete( 'SANDBOX-' . time() );
			$order->add_order_note( __( 'Sandbox payment completed (test only).', 'qadri-partial-cod' ) );
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		$total = $order->get_total();
		status_header( 200 );
		nocache_headers();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php esc_html_e( 'Sandbox payment', 'qadri-partial-cod' ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'qpp-sandbox-body' ); ?>>
			<main class="qpp-sandbox-main">
				<div class="qpp-sandbox-card">
					<h1><?php esc_html_e( 'Sandbox payment', 'qadri-partial-cod' ); ?></h1>
					<p><?php esc_html_e( 'This is a test gateway. No real money is charged. It simulates a successful online payment so you can verify the advance → COD flow.', 'qadri-partial-cod' ); ?></p>
					<p class="qpp-sandbox-order">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: 1: order number, 2: amount */
								__( 'Order #%1$s — charge now: %2$s', 'qadri-partial-cod' ),
								$order->get_order_number(),
								wc_price( $total, array( 'currency' => $order->get_currency() ) )
							)
						);
						?>
					</p>
					<form method="post">
						<?php wp_nonce_field( 'qpp_sandbox_pay_' . $order_id ); ?>
						<button type="submit" name="qpp_sandbox_confirm" value="1"><?php esc_html_e( 'Pay now (test)', 'qadri-partial-cod' ); ?></button>
					</form>
					<p class="qpp-sandbox-cancel"><a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Cancel and return to cart', 'qadri-partial-cod' ); ?></a></p>
				</div>
			</main>
			<style>
				.qpp-sandbox-body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f5f5f5;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#222}
				.qpp-sandbox-main{padding:24px}
				.qpp-sandbox-card{max-width:480px;background:#fff;border:1px solid #ddd;border-radius:10px;padding:28px 30px;box-shadow:0 10px 30px rgba(0,0,0,.06)}
				.qpp-sandbox-card h1{margin:0 0 10px;font-size:22px}
				.qpp-sandbox-card p{line-height:1.55;color:#555}
				.qpp-sandbox-order{font-weight:600;color:#111}
				.qpp-sandbox-card button{margin-top:8px;padding:12px 22px;border:0;border-radius:6px;background:#111;color:#fff;font-size:16px;cursor:pointer}
				.qpp-sandbox-card button:hover{background:#333}
				.qpp-sandbox-cancel{margin-top:16px;font-size:13px}
				.qpp-sandbox-cancel a{color:#666}
			</style>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}
}

/**
 * Gateway class (declared after WooCommerce's gateway base class is available).
 */
if ( class_exists( 'WC_Payment_Gateway' ) && ! class_exists( 'QPP_Sandbox_Gateway_Class' ) ) {

	/**
	 * Sandbox gateway implementation.
	 */
	class QPP_Sandbox_Gateway_Class extends WC_Payment_Gateway {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id                 = 'qpp_sandbox';
			$this->method_title       = __( 'Partial COD sandbox', 'qadri-partial-cod' );
			$this->method_description = __( 'Test gateway for the partial advance → COD flow. Visible to administrators only.', 'qadri-partial-cod' );
			$this->has_fields         = false;
			$this->supports           = array( 'products' );

			$this->title       = __( 'Test payment (sandbox)', 'qadri-partial-cod' );
			$this->description = __( 'Administrator test gateway — no real money is charged.', 'qadri-partial-cod' );
			$this->enabled     = QPP_Settings::is_sandbox_enabled() ? 'yes' : 'no';
		}

		/**
		 * Availability.
		 *
		 * @return bool
		 */
		public function is_available() {
			if ( ! QPP_Settings::is_sandbox_enabled() ) {
				return false;
			}
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return false;
			}
			return parent::is_available();
		}

		/**
		 * Process the test payment.
		 *
		 * @param int $order_id Order id.
		 * @return array
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return array( 'result' => 'failure' );
			}
			$token = wp_generate_password( 32, false );
			$order->update_meta_data( '_qpp_sandbox_token', $token );
			$order->save();

			return array(
				'result'   => 'success',
				'redirect' => add_query_arg(
					array(
						'qpp_sandbox_pay' => $order_id,
						'key'             => $order->get_order_key(),
						'token'           => $token,
					),
					home_url( '/' )
				),
			);
		}
	}
}
