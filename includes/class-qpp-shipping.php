<?php
/**
 * Shipping / delivery-partner compatibility (any courier, any integration).
 *
 * The plugin never integrates with a specific courier. After the advance is
 * paid, the order is a normal WooCommerce COD order:
 *
 *   total          = remaining balance
 *   payment_method = cod
 *   meta           = _qpp_cod_amount, _qpp_partial, _qpp_full_total, ...
 *
 * Any shipping service that reads the order total + payment method (Shiprocket,
 * Delhivery, Bluedart, XpressBees, iThink, Shipway, Pickrr, NimbusPost, a custom
 * API, or a WooCommerce shipping plugin) therefore collects exactly the balance.
 * Aggregators that pull through the WooCommerce REST API also get the
 * `qpp_cod_amount` field and the `qpp_partial_cod` object.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Shipping
 */
class QPP_Shipping {

	/**
	 * Hook.
	 */
	public static function init() {
		add_filter( 'woocommerce_rest_prepare_shop_order_object', array( __CLASS__, 'add_rest_data' ), 20, 2 );
	}

	/**
	 * Whether the order is a partial COD order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_partial( $order ) {
		return $order instanceof WC_Order && 'yes' === $order->get_meta( '_qpp_partial' );
	}

	/**
	 * Amount the delivery partner should collect at the door.
	 *
	 * Returns 0 until the advance is confirmed (nothing is collectable yet), and
	 * 0 again once the balance has been collected or the order is closed. This is
	 * the single source of truth for every integration.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function cod_amount( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return 0.0;
		}

		$closed  = in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true );
		$amount  = 0.0;

		if ( self::is_partial( $order ) ) {
			$finalized = 'yes' === $order->get_meta( '_qpp_finalized' );
			$collected = 'yes' === $order->get_meta( '_qpp_balance_collected' );

			if ( $finalized && ! $collected && ! $closed ) {
				$amount = (float) $order->get_meta( '_qpp_cod_amount' );
				if ( $amount <= 0 ) {
					$amount = (float) $order->get_meta( '_qpp_balance' );
				}
			}
		} elseif ( 'cod' === $order->get_payment_method() && ! $closed ) {
			$amount = (float) $order->get_total();
		}

		/**
		 * Filter the amount a courier should collect.
		 *
		 * @param float    $amount Amount.
		 * @param WC_Order $order  Order.
		 */
		$amount = (float) apply_filters( 'qpp_cod_amount', $amount, $order );

		/** Back-compat with the first release. */
		return (float) apply_filters( 'qpp_shiprocket_cod_amount', $amount, $order );
	}

	/**
	 * Expose the COD amount and the partial-payment breakdown in the
	 * WooCommerce REST order response (wc/v3), so any external service can read
	 * it with the same API keys it already uses.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WC_Order         $order    Order.
	 * @return WP_REST_Response
	 */
	public static function add_rest_data( $response, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $response;
		}
		if ( ! self::is_partial( $order ) ) {
			return $response;
		}

		$cod_amount = self::cod_amount( $order );

		$response->data['qpp_cod_amount'] = $cod_amount;
		$response->data['qpp_partial_cod'] = array(
			'is_partial'        => true,
			'full_order_value'  => (float) $order->get_meta( '_qpp_full_total' ),
			'advance'           => (float) $order->get_meta( '_qpp_advance' ),
			'advance_paid'      => 'yes' === $order->get_meta( '_qpp_advance_paid' ),
			'balance'           => (float) $order->get_meta( '_qpp_balance' ),
			'cod_amount'        => $cod_amount,
			'collectable'       => $cod_amount,
			'balance_collected' => 'yes' === $order->get_meta( '_qpp_balance_collected' ),
			'finalized'         => 'yes' === $order->get_meta( '_qpp_finalized' ),
			'gateway'           => (string) $order->get_meta( '_qpp_gateway' ),
			'transaction_id'    => (string) $order->get_meta( '_qpp_advance_txn' ),
		);

		return $response;
	}
}

if ( ! function_exists( 'qpp_get_cod_amount' ) ) {
	/**
	 * Helper for theme/plugin snippets and custom integrations.
	 *
	 * @param WC_Order|int $order Order or order id.
	 * @return float
	 */
	function qpp_get_cod_amount( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}
		return QPP_Shipping::cod_amount( $order );
	}
}

/** Back-compat for code written against the 1.0.0 class name. */
if ( ! class_exists( 'QPP_Shiprocket', false ) ) {
	class_alias( 'QPP_Shipping', 'QPP_Shiprocket' );
}
