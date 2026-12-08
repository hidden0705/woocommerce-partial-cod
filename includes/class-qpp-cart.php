<?php
/**
 * Cart calculations, session choice and fees.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Cart
 */
class QPP_Cart {

	/**
	 * Fee id used for the deferred COD balance.
	 */
	const FEE_ID = 'qpp-balance';

	/**
	 * Session keys.
	 */
	const SESSION_MODE     = 'qpp_pay_mode';
	const SESSION_FULL     = 'qpp_full_total';
	const SESSION_ADVANCE  = 'qpp_advance';
	const SESSION_BALANCE  = 'qpp_balance';

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_fee' ), 20 );
		add_filter( 'woocommerce_cart_hash', array( __CLASS__, 'cart_hash' ), PHP_INT_MAX );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'capture_choice' ), 5 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_checkout' ), 5 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 100 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'cart_notice' ) );
	}

	/**
	 * Current mode.
	 *
	 * @return string full|partial
	 */
	public static function get_mode() {
		if ( 'no' === QPP_Settings::get( 'allow_full' ) ) {
			return 'partial';
		}
		if ( ! WC()->session ) {
			return 'full';
		}
		$mode = WC()->session->get( self::SESSION_MODE );
		if ( in_array( $mode, array( 'full', 'partial' ), true ) ) {
			return $mode;
		}
		return 'full';
	}

	/**
	 * Is partial selected?
	 *
	 * @return bool
	 */
	public static function is_partial_selected() {
		return 'partial' === self::get_mode();
	}

	/**
	 * Set mode.
	 *
	 * @param string $mode full|partial.
	 */
	public static function set_mode( $mode ) {
		if ( ! WC()->session ) {
			return;
		}
		WC()->session->set( self::SESSION_MODE, 'partial' === $mode ? 'partial' : 'full' );
	}

	/**
	 * Read the checkout POST and persist the choice.
	 *
	 * @param string $post_data Serialized checkout data.
	 */
	public static function capture_choice( $post_data ) {
		if ( ! is_string( $post_data ) || '' === $post_data ) {
			return;
		}
		$data = array();
		parse_str( $post_data, $data );

		if ( isset( $data['qpp_pay_mode'] ) ) {
			$mode = 'partial' === $data['qpp_pay_mode'] ? 'partial' : 'full';
			self::set_mode( $mode );
		}

		// If the customer chose partial but the cart no longer qualifies, fall back to full.
		if ( self::is_partial_selected() && ! self::is_eligible() ) {
			self::set_mode( 'full' );
			self::clear_amounts();
		}

		// The AJAX handler may calculate totals before this hook runs; recalculate
		// so the negative balance fee is applied in the same response.
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
	}

	/**
	 * Cart hash so WooCommerce regenerates the order when the mode changes.
	 *
	 * @param string $hash Hash.
	 * @return string
	 */
	public static function cart_hash( $hash ) {
		if ( ! WC()->cart ) {
			return $hash;
		}
		$mode = self::get_mode();
		$hash .= '|qpp:' . $mode;
		if ( 'partial' === $mode ) {
			$hash .= ':' . wc_format_decimal( (float) WC()->session->get( self::SESSION_ADVANCE ), 2 );
		}
		return $hash;
	}

	/**
	 * Is the cart eligible for partial payment?
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return bool
	 */
	public static function is_eligible( $cart = null ) {
		if ( ! QPP_Settings::is_enabled() ) {
			return false;
		}
		if ( ! $cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart || $cart->is_empty() ) {
			return false;
		}

		$excluded_products = self::excluded_product_ids();
		$excluded_cats     = (array) QPP_Settings::get( 'excluded_categories', array() );

		foreach ( $cart->get_cart() as $item ) {
			$product_id   = ! empty( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$variation_id = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : 0;

			if ( $product_id && in_array( $product_id, $excluded_products, true ) ) {
				return false;
			}
			if ( $variation_id && in_array( $variation_id, $excluded_products, true ) ) {
				return false;
			}
			if ( $product_id && $excluded_cats && has_term( $excluded_cats, 'product_cat', $product_id ) ) {
				return false;
			}

			$rule = QPP_Product_Fields::get_rule( $product_id );
			if ( is_array( $rule ) && ! empty( $rule['disabled'] ) ) {
				return false;
			}
		}

		$full = self::get_full_total( $cart );
		if ( $full <= 0 ) {
			return false;
		}

		$min = (float) QPP_Settings::get( 'min_total', 0 );
		$max = (float) QPP_Settings::get( 'max_total', 0 );
		if ( $min > 0 && $full < $min ) {
			return false;
		}
		if ( $max > 0 && $full > $max ) {
			return false;
		}

		$advance = self::calculate_advance( $cart, $full );
		if ( null === $advance ) {
			return false;
		}

		return (bool) apply_filters( 'qpp_is_eligible', true, $cart );
	}

	/**
	 * Full cart total before our fee.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return float
	 */
	public static function get_full_total( $cart = null ) {
		if ( ! $cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart ) {
			return 0.0;
		}

		$total = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			$total += (float) $item['line_total'] + (float) $item['line_tax'];
		}
		$total += (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
		foreach ( $cart->get_fees() as $fee ) {
			if ( self::FEE_ID === $fee->id ) {
				continue;
			}
			$total += (float) $fee->amount + (float) $fee->tax;
		}

		return max( 0.0, (float) apply_filters( 'qpp_full_cart_total', $total, $cart ) );
	}

	/**
	 * Calculate the advance for a cart.
	 *
	 * @param WC_Cart $cart       Cart.
	 * @param float   $full_total Full total.
	 * @return float|null Null when partial is not possible.
	 */
	public static function calculate_advance( $cart, $full_total = null ) {
		if ( ! $cart ) {
			return null;
		}
		if ( null === $full_total ) {
			$full_total = self::get_full_total( $cart );
		}
		if ( $full_total <= 0 ) {
			return null;
		}

		$rule    = QPP_Settings::global_rule();
		$items   = $cart->get_cart();
		$custom  = array();
		$fixed_per_unit = false;

		foreach ( $items as $item ) {
			$product_id = ! empty( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$product_rule = $product_id ? QPP_Product_Fields::get_rule( $product_id ) : null;
			if ( is_array( $product_rule ) && ! empty( $product_rule['disabled'] ) ) {
				return null;
			}
			if ( is_array( $product_rule ) ) {
				$custom[] = $product_rule;
			}
		}

		// A custom product rule is used when the cart contains exactly one line.
		if ( 1 === count( $items ) && 1 === count( $custom ) ) {
			$rule           = $custom[0];
			$fixed_per_unit = true;
		}

		$base = $full_total;
		if ( 'subtotal' === $rule['base'] ) {
			$base = 0.0;
			foreach ( $items as $item ) {
				$base += (float) $item['line_total'] + (float) $item['line_tax'];
			}
		}

		if ( 'percent' === $rule['type'] ) {
			$advance = $base * ( (float) $rule['value'] / 100 );
		} else {
			$advance = (float) $rule['value'];
			if ( $fixed_per_unit && 1 === count( $items ) ) {
				$item    = reset( $items );
				$qty     = max( 1, (int) $item['quantity'] );
				$advance = $advance * $qty;
			}
			$advance = min( $advance, $base );
		}

		$advance = (float) apply_filters( 'qpp_advance_amount', $advance, $cart, $rule );
		$advance = round( $advance, wc_get_price_decimals() );

		if ( $advance <= 0 || $advance >= $full_total ) {
			return null;
		}

		return $advance;
	}

	/**
	 * Add the negative "COD balance" fee.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function apply_fee( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! self::is_partial_selected() ) {
			self::clear_amounts();
			return;
		}
		if ( ! self::is_eligible( $cart ) ) {
			self::set_mode( 'full' );
			self::clear_amounts();
			return;
		}

		// Without an online gateway there is nothing to charge the advance with.
		if ( empty( self::get_online_gateways() ) ) {
			self::set_mode( 'full' );
			self::clear_amounts();
			return;
		}

		$full    = self::get_full_total( $cart );
		$advance = self::calculate_advance( $cart, $full );
		if ( null === $advance ) {
			self::set_mode( 'full' );
			self::clear_amounts();
			return;
		}
		$balance = max( 0, $full - $advance );

		if ( WC()->session ) {
			WC()->session->set( self::SESSION_FULL, $full );
			WC()->session->set( self::SESSION_ADVANCE, $advance );
			WC()->session->set( self::SESSION_BALANCE, $balance );
		}

		$cart->fees_api()->add_fee(
			array(
				'id'       => self::FEE_ID,
				'name'     => QPP_Settings::get( 'label_fee' ),
				'amount'   => -1 * $balance,
				'taxable'  => false,
				'tax_class' => '',
			)
		);
	}

	/**
	 * Clear stored amounts.
	 */
	public static function clear_amounts() {
		if ( ! WC()->session ) {
			return;
		}
		WC()->session->set( self::SESSION_FULL, null );
		WC()->session->set( self::SESSION_ADVANCE, null );
		WC()->session->set( self::SESSION_BALANCE, null );
	}

	/**
	 * Breakdown for the current cart.
	 *
	 * @return array
	 */
	public static function get_breakdown() {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return array(
				'full'    => 0.0,
				'advance' => 0.0,
				'balance' => 0.0,
				'percent' => '',
			);
		}
		$full    = self::get_full_total( $cart );
		$advance = self::calculate_advance( $cart, $full );
		if ( null === $advance ) {
			$advance = 0.0;
		}
		$balance = max( 0, $full - $advance );

		$rule    = QPP_Settings::global_rule();
		$percent = '';
		if ( 'percent' === $rule['type'] ) {
			$percent = rtrim( rtrim( number_format_i18n( (float) $rule['value'], 2 ), '0' ), '.' );
		}

		return array(
			'full'    => $full,
			'advance' => $advance,
			'balance' => $balance,
			'percent' => $percent,
		);
	}

	/**
	 * Excluded product ids.
	 *
	 * @return array
	 */
	public static function excluded_product_ids() {
		$raw = (string) QPP_Settings::get( 'excluded_products', '' );
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$ids = preg_split( '/[\s,]+/', $raw );
		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Online gateways that can take the advance.
	 *
	 * @return array
	 */
	public static function get_online_gateways() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		$offline = QPP_Settings::offline_gateway_ids();
		$allowed = QPP_Settings::allowed_gateway_ids();
		$online  = array();

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( in_array( $id, $offline, true ) ) {
				continue;
			}
			if ( $allowed && ! in_array( $id, $allowed, true ) ) {
				continue;
			}
			if ( 'yes' !== $gateway->enabled ) {
				continue;
			}
			if ( 'qpp_sandbox' === $id ) {
				if ( ! QPP_Settings::is_sandbox_enabled() || ! current_user_can( 'manage_woocommerce' ) ) {
					continue;
				}
			}
			$online[ $id ] = $gateway;
		}

		return $online;
	}

	/**
	 * Hide offline gateways while partial is selected.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function filter_gateways( $gateways ) {
		if ( ! self::is_partial_selected() || ! QPP_Settings::is_enabled() ) {
			return $gateways;
		}
		if ( is_wc_endpoint_url( 'order-pay' ) ) {
			return $gateways;
		}
		if ( ! self::is_eligible() ) {
			return $gateways;
		}

		$offline = QPP_Settings::offline_gateway_ids();
		$allowed = QPP_Settings::allowed_gateway_ids();

		foreach ( $gateways as $id => $gateway ) {
			if ( in_array( $id, $offline, true ) ) {
				unset( $gateways[ $id ] );
				continue;
			}
			if ( $allowed && ! in_array( $id, $allowed, true ) ) {
				unset( $gateways[ $id ] );
			}
		}

		return $gateways;
	}

	/**
	 * Validate the checkout choice.
	 */
	public static function validate_checkout() {
		// The radio lives in the checkout form. If the posted choice does not match
		// the session (e.g. JavaScript was disabled or the AJAX refresh did not
		// finish), stop and ask for a refresh instead of charging the wrong amount.
		if ( isset( $_POST['qpp_pay_mode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce.
			$posted = 'partial' === sanitize_key( wp_unslash( $_POST['qpp_pay_mode'] ) ) ? 'partial' : 'full';
			if ( $posted !== self::get_mode() ) {
				self::set_mode( $posted );
				WC()->cart->calculate_totals();
				wc_add_notice(
					__( 'Your payment option was updated. Please check the new total and place the order again.', 'qadri-partial-cod' ),
					'error'
				);
				return;
			}
		}

		if ( ! self::is_partial_selected() ) {
			return;
		}
		if ( ! self::is_eligible() ) {
			wc_add_notice(
				__( 'Partial payment is not available for the items in your cart. Please choose full payment.', 'qadri-partial-cod' ),
				'error'
			);
			return;
		}
		if ( empty( self::get_online_gateways() ) ) {
			wc_add_notice(
				__( 'Partial payment needs an online payment gateway. Please choose full payment or contact us.', 'qadri-partial-cod' ),
				'error'
			);
		}
	}

	/**
	 * Cart page note.
	 */
	public static function cart_notice() {
		if ( ! QPP_Settings::is_enabled() || ! self::is_eligible() ) {
			return;
		}
		$breakdown = self::get_breakdown();
		if ( $breakdown['advance'] <= 0 ) {
			return;
		}
		?>
		<div class="woocommerce-info qpp-cart-notice">
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: advance amount, 2: balance amount */
					__( 'You can pay %1$s now and the remaining %2$s on delivery (COD) at checkout.', 'qadri-partial-cod' ),
					wc_price( $breakdown['advance'] ),
					wc_price( $breakdown['balance'] )
				)
			);
			?>
		</div>
		<?php
	}
}
