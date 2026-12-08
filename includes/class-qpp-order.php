<?php
/**
 * Order finalization: turn the paid-advance order into a COD-balance order.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Order
 */
class QPP_Order {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'finalize_after_payment' ), 5, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'finalize_on_status' ), 1, 2 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'finalize_on_status' ), 1, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_finalize_on_status' ), 5, 4 );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'add_order_totals_rows' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_customer_breakdown' ), 20, 1 );
	}

	/**
	 * Payment complete callback.
	 *
	 * @param int $order_id Order id.
	 */
	public static function finalize_after_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::finalize( $order, 'payment_complete' );
		}
	}

	/**
	 * Status hook callback (fires before delivery-partner integrations that
	 * listen on the same status at the default priority).
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 */
	public static function finalize_on_status( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			self::finalize( $order, 'status_processing' );
		}
	}

	/**
	 * Status change callback.
	 *
	 * @param int      $order_id Order id.
	 * @param string   $old      Old status.
	 * @param string   $new      New status.
	 * @param WC_Order $order    Order.
	 */
	public static function maybe_finalize_on_status( $order_id, $old, $new, $order ) {
		if ( in_array( $new, array( 'processing', 'completed' ), true ) ) {
			self::finalize( $order, 'status_' . $new );
		}
	}

	/**
	 * Finalize a partial order: order total becomes the COD balance.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $source Source.
	 * @return bool
	 */
	public static function finalize( $order, $source = 'manual' ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		if ( 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			return false;
		}
		if ( 'yes' === $order->get_meta( '_qpp_finalized' ) ) {
			return false;
		}
		if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ) {
			return false;
		}

		$full    = (float) $order->get_meta( '_qpp_full_total' );
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );

		if ( $full <= 0 || $advance <= 0 || $balance <= 0 ) {
			$order->add_order_note( __( 'Partial COD: cannot finalize because the stored advance/balance amounts are missing.', 'qadri-partial-cod' ) );
			$order->save();
			return false;
		}

		// A real payment must be recorded unless the admin explicitly finalizes.
		$has_payment = (bool) $order->get_date_paid() || (bool) $order->get_transaction_id();
		if ( ! $has_payment && 'manual' !== $source ) {
			return false;
		}

		$fee_item = self::find_fee_item( $order );
		if ( $fee_item ) {
			$percent_label = '';
			if ( $full > 0 ) {
				$percent_label = rtrim( rtrim( number_format_i18n( ( $advance / $full ) * 100, 2 ), '0' ), '.' );
			}
			$fee_name = str_replace( '{percent}', $percent_label, QPP_Settings::get( 'label_fee_paid' ) );
			$fee_item->set_name( $fee_name );
			$fee_item->set_total( -1 * $advance );
			$fee_item->save();
		}

		$order->calculate_totals( false );
		$order->set_total( $balance );
		$order->set_payment_method( 'cod' );
		$order->set_payment_method_title( self::cod_payment_title() );

		$order->update_meta_data( '_qpp_advance_paid', 'yes' );
		$order->update_meta_data( '_qpp_advance_paid_at', current_time( 'mysql' ) );
		$order->update_meta_data( '_qpp_advance_txn', (string) $order->get_transaction_id() );
		$order->update_meta_data( '_qpp_gateway', (string) $order->get_meta( '_qpp_gateway' ) );
		$order->update_meta_data( '_qpp_cod_amount', $balance );
		$order->update_meta_data( '_qpp_finalized', 'yes' );

		$gateway = (string) $order->get_meta( '_qpp_gateway' );
		$txn     = (string) $order->get_transaction_id();

		$order->add_order_note(
			sprintf(
				/* translators: 1: advance, 2: gateway, 3: transaction id, 4: balance */
				__( 'Advance received: %1$s via %2$s%3$s. COD balance %4$s is now the order total and will be collected by the delivery partner (payment method: cod).', 'qadri-partial-cod' ),
				wp_strip_all_tags( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ),
				$gateway ? $gateway : __( 'online gateway', 'qadri-partial-cod' ),
				$txn ? ' (' . $txn . ')' : '',
				wp_strip_all_tags( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) )
			)
		);

		$order->save();

		do_action( 'qpp_partial_finalized', $order, $advance, $balance );

		return true;
	}

	/**
	 * Find the fee item that holds the deferred balance.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order_Item_Fee|false
	 */
	public static function find_fee_item( $order ) {
		$id = (int) $order->get_meta( '_qpp_fee_item_id' );
		if ( $id ) {
			$item = $order->get_item( $id );
			if ( $item instanceof WC_Order_Item_Fee ) {
				return $item;
			}
		}

		$labels = array( QPP_Settings::get( 'label_fee' ), QPP_Settings::get( 'label_fee_paid' ) );
		foreach ( $order->get_fees() as $fee ) {
			if ( in_array( $fee->get_name(), $labels, true ) ) {
				return $fee;
			}
		}

		// Last resort: any negative fee that matches the balance.
		$balance = (float) $order->get_meta( '_qpp_balance' );
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() < 0 && abs( abs( (float) $fee->get_total() ) - $balance ) < 0.01 ) {
				return $fee;
			}
		}

		return false;
	}

	/**
	 * Payment method title stored on the finalized order.
	 *
	 * Keep this a plain, standard "Cash on delivery" title: courier plugins and
	 * dashboards match on `payment_method = cod` and the title, so appending an
	 * amount here breaks those matches. The amount lives in the order total,
	 * `_qpp_cod_amount` meta and the order notes instead.
	 *
	 * @return string
	 */
	public static function cod_payment_title() {
		$title = trim( (string) QPP_Settings::get( 'cod_method_title' ) );

		$cod_settings = get_option( 'woocommerce_cod_settings', array() );
		if ( is_array( $cod_settings ) && ! empty( $cod_settings['title'] ) ) {
			$title = trim( wp_strip_all_tags( (string) $cod_settings['title'] ) );
		}

		if ( '' === $title ) {
			$title = __( 'Cash on delivery', 'qadri-partial-cod' );
		}

		/**
		 * Filter the COD payment method title stored on finalized orders.
		 *
		 * @param string $title Title.
		 */
		return (string) apply_filters( 'qpp_cod_payment_title', $title );
	}

	/**
	 * Add a clear advance/COD row to the customer order totals.
	 *
	 * @param array    $totals Totals rows.
	 * @param WC_Order $order  Order.
	 * @return array
	 */
	public static function add_order_totals_rows( $totals, $order ) {
		if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			return $totals;
		}
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );
		$final   = 'yes' === $order->get_meta( '_qpp_finalized' );

		if ( isset( $totals['order_total'] ) ) {
			$totals['order_total']['label'] = $final
				? QPP_Settings::get( 'label_cod' )
				: QPP_Settings::get( 'label_pay_now' );
		}

		$row = array(
			'label' => $final ? __( 'Advance paid online:', 'qadri-partial-cod' ) : QPP_Settings::get( 'label_full_total' ) . ':',
			'value' => wc_price( $final ? $advance : ( $advance + $balance ), array( 'currency' => $order->get_currency() ) ),
		);

		$new = array();
		foreach ( $totals as $key => $value ) {
			$new[ $key ] = $value;
			if ( 'order_total' === $key ) {
				$new['qpp_advance'] = $row;
			}
		}
		return $new;
	}

	/**
	 * Customer-facing breakdown.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function render_customer_breakdown( $order ) {
		if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			return;
		}
		$full    = (float) $order->get_meta( '_qpp_full_total' );
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );
		$final   = 'yes' === $order->get_meta( '_qpp_finalized' );
		$gateway = (string) $order->get_meta( '_qpp_gateway' );
		$txn     = (string) $order->get_meta( '_qpp_advance_txn' );
		$paid    = 'yes' === $order->get_meta( '_qpp_balance_collected' );
		?>
		<section class="qpp-customer-box">
			<h2><?php esc_html_e( 'Payment breakdown', 'qadri-partial-cod' ); ?></h2>
			<table class="woocommerce-table shop_table qpp-customer-table">
				<tbody>
					<tr>
						<th><?php esc_html_e( 'Full order value', 'qadri-partial-cod' ); ?></th>
						<td><?php echo wp_kses_post( wc_price( $full, array( 'currency' => $order->get_currency() ) ) ); ?></td>
					</tr>
					<tr>
						<th><?php echo esc_html( $final ? __( 'Advance paid online', 'qadri-partial-cod' ) : __( 'Advance to pay online', 'qadri-partial-cod' ) ); ?></th>
						<td>
							<?php echo wp_kses_post( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ); ?>
							<?php if ( $final ) : ?>
								<span class="qpp-badge qpp-badge-paid"><?php esc_html_e( 'Paid', 'qadri-partial-cod' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Balance on delivery (COD)', 'qadri-partial-cod' ); ?></th>
						<td>
							<?php echo wp_kses_post( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) ); ?>
							<?php if ( $paid ) : ?>
								<span class="qpp-badge qpp-badge-paid"><?php esc_html_e( 'Collected', 'qadri-partial-cod' ); ?></span>
							<?php else : ?>
								<span class="qpp-badge"><?php esc_html_e( 'Pay to delivery partner', 'qadri-partial-cod' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $gateway ) : ?>
						<tr>
							<th><?php esc_html_e( 'Advance gateway', 'qadri-partial-cod' ); ?></th>
							<td><?php echo esc_html( $gateway ); ?><?php echo $txn ? ' – ' . esc_html( $txn ) : ''; ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
			<p class="qpp-customer-note">
				<?php
				echo esc_html(
					$final
						? __( 'Your advance has been received. Please pay the balance to the delivery partner when your order arrives.', 'qadri-partial-cod' )
						: __( 'Your order will be confirmed after the advance payment is received.', 'qadri-partial-cod' )
				);
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * Thank-you page breakdown.
	 *
	 * @param int $order_id Order id.
	 */
	public static function render_thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::render_customer_breakdown( $order );
		}
	}

	/**
	 * Cancel partial orders whose advance was never paid.
	 */
	public static function cleanup_unpaid_partial_orders() {
		$hours = (int) QPP_Settings::get( 'auto_cancel_hours', 0 );
		if ( $hours <= 0 ) {
			return;
		}
		$cutoff = time() - ( $hours * HOUR_IN_SECONDS );

		$orders = wc_get_orders(
			array(
				'limit'        => 20,
				'status'       => array( 'pending', 'on-hold' ),
				'date_created' => '<' . $cutoff,
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_qpp_partial',
						'value' => 'yes',
					),
					array(
						'key'     => '_qpp_advance_paid',
						'value'   => 'yes',
						'compare' => '!=',
					),
				),
			)
		);

		foreach ( $orders as $order ) {
			$order->update_status(
				'cancelled',
				sprintf(
					/* translators: %d: hours */
					__( 'Cancelled automatically: the advance was not paid within %d hours.', 'qadri-partial-cod' ),
					$hours
				)
			);
		}
	}
}
