<?php
/**
 * Checkout UI and order creation.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Checkout
 */
class QPP_Checkout {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'woocommerce_review_order_before_payment', array( __CLASS__, 'render_box' ), 5 );
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'render_breakdown' ), 20 );
		add_filter( 'woocommerce_update_order_review_fragments', array( __CLASS__, 'add_box_fragment' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'add_order_meta' ), 10, 1 );
	}

	/**
	 * Assets.
	 */
	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-pay' ) ) {
			return;
		}
		wp_enqueue_style( 'qpp-checkout', QPP_URL . 'assets/css/checkout.css', array(), QPP_VERSION );
		wp_enqueue_script( 'qpp-checkout', QPP_URL . 'assets/js/checkout.js', array( 'jquery', 'wc-checkout' ), QPP_VERSION, true );
	}

	/**
	 * Should the box be shown?
	 *
	 * @return bool
	 */
	private static function should_render() {
		if ( ! QPP_Settings::is_enabled() ) {
			return false;
		}
		if ( is_wc_endpoint_url( 'order-pay' ) ) {
			return false;
		}
		return QPP_Cart::is_eligible();
	}

	/**
	 * Keep the choice box in sync during checkout AJAX refreshes.
	 *
	 * WooCommerce does not fire `woocommerce_review_order_before_payment` in
	 * AJAX requests, so the box has to be rendered as its own fragment.
	 *
	 * @param array $fragments Fragments keyed by selector.
	 * @return array
	 */
	public static function add_box_fragment( $fragments ) {
		if ( ! QPP_Settings::is_enabled() || is_wc_endpoint_url( 'order-pay' ) ) {
			return $fragments;
		}
		ob_start();
		self::render_box();
		$html = ob_get_clean();
		$fragments['#qpp-payment-choice'] = $html;
		return $fragments;
	}

	/**
	 * Replace placeholders in a label.
	 *
	 * @param string $label   Label.
	 * @param array  $amounts Amounts.
	 * @return string
	 */
	private static function label( $label, $amounts ) {
		return str_replace(
			array( '{advance}', '{balance}', '{full}', '{percent}' ),
			array(
				wp_strip_all_tags( wc_price( $amounts['advance'] ) ),
				wp_strip_all_tags( wc_price( $amounts['balance'] ) ),
				wp_strip_all_tags( wc_price( $amounts['full'] ) ),
				$amounts['percent'],
			),
			(string) $label
		);
	}

	/**
	 * Render the choice box above the payment methods.
	 */
	public static function render_box() {
		if ( ! self::should_render() ) {
			return;
		}

		$online = QPP_Cart::get_online_gateways();
		if ( empty( $online ) ) {
			if ( current_user_can( 'manage_woocommerce' ) ) {
				echo '<div class="qpp-box qpp-box-warning"><p>';
				echo esc_html__( 'Partial COD: no online payment gateway is enabled, so the partial option is hidden. Enable Razorpay/PhonePe/Cashfree or the sandbox gateway in WooCommerce → Partial COD.', 'qadri-partial-cod' );
				echo '</p></div>';
			}
			return;
		}

		$amounts    = QPP_Cart::get_breakdown();
		$mode       = QPP_Cart::get_mode();
		$allow_full = 'yes' === QPP_Settings::get( 'allow_full' );
		$partial_label = self::label( QPP_Settings::get( 'label_partial' ), $amounts );
		?>
		<div class="qpp-box" id="qpp-payment-choice">
			<h3 class="qpp-box-title"><?php echo esc_html( QPP_Settings::get( 'label_box_title' ) ); ?></h3>

			<?php if ( $allow_full ) : ?>
				<p class="qpp-option">
					<label>
						<input type="radio" name="qpp_pay_mode" value="full" <?php checked( 'full', $mode ); ?> />
						<span class="qpp-option-label"><?php echo esc_html( self::label( QPP_Settings::get( 'label_full' ), $amounts ) ); ?></span>
					</label>
				</p>
			<?php else : ?>
				<input type="hidden" name="qpp_pay_mode" value="partial" />
			<?php endif; ?>

			<p class="qpp-option qpp-option-partial">
				<label>
					<?php if ( $allow_full ) : ?>
						<input type="radio" name="qpp_pay_mode" value="partial" <?php checked( 'partial', $mode ); ?> />
					<?php endif; ?>
					<span class="qpp-option-label"><?php echo esc_html( $partial_label ); ?></span>
				</label>
			</p>

			<div class="qpp-summary" aria-live="polite">
				<span class="qpp-summary-item">
					<span class="qpp-summary-label"><?php echo esc_html( QPP_Settings::get( 'label_pay_now' ) ); ?></span>
					<strong><?php echo wp_kses_post( wc_price( $amounts['advance'] ) ); ?></strong>
				</span>
				<span class="qpp-summary-sep" aria-hidden="true">+</span>
				<span class="qpp-summary-item">
					<span class="qpp-summary-label"><?php echo esc_html( QPP_Settings::get( 'label_cod' ) ); ?></span>
					<strong><?php echo wp_kses_post( wc_price( $amounts['balance'] ) ); ?></strong>
				</span>
				<span class="qpp-summary-total">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: full order value */
							__( 'Full order value %s', 'qadri-partial-cod' ),
							wc_price( $amounts['full'] )
						)
					);
					?>
				</span>
			</div>

			<p class="qpp-note"><?php echo esc_html( QPP_Settings::get( 'label_partial_note' ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * Add pay-now / pay-on-delivery rows below the order review total.
	 */
	public static function render_breakdown() {
		if ( ! QPP_Cart::is_partial_selected() || ! QPP_Cart::is_eligible() ) {
			return;
		}
		$amounts = QPP_Cart::get_breakdown();
		if ( $amounts['advance'] <= 0 ) {
			return;
		}
		?>
		<tr class="qpp-breakdown-row qpp-row-pay-now">
			<th><?php echo esc_html( QPP_Settings::get( 'label_pay_now' ) ); ?></th>
			<td data-title="<?php echo esc_attr( QPP_Settings::get( 'label_pay_now' ) ); ?>"><?php echo wp_kses_post( wc_price( $amounts['advance'] ) ); ?></td>
		</tr>
		<tr class="qpp-breakdown-row qpp-row-cod">
			<th><?php echo esc_html( QPP_Settings::get( 'label_cod' ) ); ?></th>
			<td data-title="<?php echo esc_attr( QPP_Settings::get( 'label_cod' ) ); ?>"><?php echo wp_kses_post( wc_price( $amounts['balance'] ) ); ?></td>
		</tr>
		<tr class="qpp-breakdown-row qpp-row-full">
			<th><?php echo esc_html( QPP_Settings::get( 'label_full_total' ) ); ?></th>
			<td data-title="<?php echo esc_attr( QPP_Settings::get( 'label_full_total' ) ); ?>"><?php echo wp_kses_post( wc_price( $amounts['full'] ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Persist the partial payment data on the order.
	 *
	 * Runs after WooCommerce has copied the cart items (including the negative
	 * balance fee) into the order and calculated its totals.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function add_order_meta( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( ! QPP_Cart::is_partial_selected() ) {
			return;
		}
		if ( ! QPP_Cart::is_eligible() ) {
			return;
		}

		$full    = (float) WC()->session->get( QPP_Cart::SESSION_FULL );
		$advance = (float) WC()->session->get( QPP_Cart::SESSION_ADVANCE );
		$balance = (float) WC()->session->get( QPP_Cart::SESSION_BALANCE );

		if ( $full <= 0 || $advance <= 0 ) {
			$full    = QPP_Cart::get_full_total();
			$advance = QPP_Cart::calculate_advance( WC()->cart, $full );
			if ( null === $advance ) {
				return;
			}
			$balance = max( 0, $full - $advance );
		}

		$advance = round( $advance, wc_get_price_decimals() );
		$balance = round( $balance, wc_get_price_decimals() );
		$full    = round( $full, wc_get_price_decimals() );

		// The negative fee created from the cart is the deferred COD balance.
		$fee_item_id = 0;
		foreach ( $order->get_fees() as $fee_item ) {
			if ( QPP_Settings::get( 'label_fee' ) === $fee_item->get_name() ) {
				$fee_item_id = $fee_item->get_id();
				break;
			}
		}

		$order->update_meta_data( '_qpp_partial', 'yes' );
		$order->update_meta_data( '_qpp_full_total', $full );
		$order->update_meta_data( '_qpp_advance', $advance );
		$order->update_meta_data( '_qpp_balance', $balance );
		$order->update_meta_data( '_qpp_cod_amount', $balance );
		$order->update_meta_data( '_qpp_gateway', $order->get_payment_method() );
		$order->update_meta_data( '_qpp_advance_paid', 'no' );
		$order->update_meta_data( '_qpp_balance_collected', 'no' );
		$order->update_meta_data( '_qpp_finalized', 'no' );
		$order->update_meta_data( '_qpp_fee_item_id', $fee_item_id );

		$order->add_order_note(
			sprintf(
				/* translators: 1: advance, 2: balance */
				__( 'Partial COD order: advance %1$s to be paid online, balance %2$s to be collected on delivery.', 'qadri-partial-cod' ),
				wp_strip_all_tags( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ),
				wp_strip_all_tags( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) )
			)
		);

		$order->save();
	}
}
