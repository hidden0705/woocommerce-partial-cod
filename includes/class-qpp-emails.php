<?php
/**
 * Email breakdown.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Emails
 */
class QPP_Emails {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'render' ), 20, 4 );
	}

	/**
	 * Render a compact breakdown in transactional emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin email.
	 * @param bool     $plain_text    Plain text.
	 * @param WC_Email $email         Email object.
	 */
	public static function render( $order, $sent_to_admin, $plain_text, $email ) {
		if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			return;
		}

		$allowed = array(
			'new_order',
			'customer_processing_order',
			'customer_completed_order',
			'customer_on_hold_order',
			'customer_invoice',
		);
		$email_id = is_object( $email ) && isset( $email->id ) ? $email->id : '';
		if ( $email_id && ! in_array( $email_id, $allowed, true ) ) {
			return;
		}

		$full    = (float) $order->get_meta( '_qpp_full_total' );
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );
		$final   = 'yes' === $order->get_meta( '_qpp_finalized' );
		$gateway = (string) $order->get_meta( '_qpp_gateway' );
		$txn     = (string) $order->get_meta( '_qpp_advance_txn' );

		if ( $plain_text ) {
			echo "\n" . esc_html__( 'PAYMENT BREAKDOWN', 'qadri-partial-cod' ) . "\n";
			echo esc_html__( 'Full order value:', 'qadri-partial-cod' ) . ' ' . esc_html( wp_strip_all_tags( wc_price( $full, array( 'currency' => $order->get_currency() ) ) ) ) . "\n";
			echo esc_html( $final ? __( 'Advance paid online:', 'qadri-partial-cod' ) : __( 'Advance to pay online:', 'qadri-partial-cod' ) ) . ' ' . esc_html( wp_strip_all_tags( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ) ) . "\n";
			echo esc_html__( 'Balance on delivery (COD):', 'qadri-partial-cod' ) . ' ' . esc_html( wp_strip_all_tags( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) ) ) . "\n\n";
			return;
		}

		?>
		<div style="margin-bottom:24px;padding:16px 20px;border:1px solid #e5e5e5;border-radius:6px;background:#fafafa;">
			<h3 style="margin:0 0 10px;font-size:16px;color:#222;"><?php esc_html_e( 'Payment breakdown', 'qadri-partial-cod' ); ?></h3>
			<table cellspacing="0" cellpadding="4" style="width:100%;border-collapse:collapse;font-size:14px;color:#333;">
				<tr>
					<td style="padding:3px 0;"><?php esc_html_e( 'Full order value', 'qadri-partial-cod' ); ?></td>
					<td style="padding:3px 0;text-align:right;"><?php echo wp_kses_post( wc_price( $full, array( 'currency' => $order->get_currency() ) ) ); ?></td>
				</tr>
				<tr>
					<td style="padding:3px 0;"><?php echo esc_html( $final ? __( 'Advance paid online', 'qadri-partial-cod' ) : __( 'Advance to pay online', 'qadri-partial-cod' ) ); ?></td>
					<td style="padding:3px 0;text-align:right;">
						<?php echo wp_kses_post( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ); ?>
						<?php if ( $final ) : ?>
							<span style="display:inline-block;margin-left:6px;padding:1px 7px;border-radius:10px;background:#e7f7ed;color:#1a7f37;font-size:12px;"><?php esc_html_e( 'Paid', 'qadri-partial-cod' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td style="padding:3px 0;font-weight:600;"><?php esc_html_e( 'Balance on delivery (COD)', 'qadri-partial-cod' ); ?></td>
					<td style="padding:3px 0;text-align:right;font-weight:600;"><?php echo wp_kses_post( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) ); ?></td>
				</tr>
				<?php if ( $final && $gateway ) : ?>
					<tr>
						<td style="padding:3px 0;color:#777;font-size:12px;" colspan="2">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: gateway, 2: transaction id */
									__( 'Advance received via %1$s%2$s.', 'qadri-partial-cod' ),
									$gateway,
									$txn ? ' (' . $txn . ')' : ''
								)
							);
							?>
						</td>
					</tr>
				<?php endif; ?>
			</table>
		</div>
		<?php
	}
}
