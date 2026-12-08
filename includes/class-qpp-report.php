<?php
/**
 * Partial COD report.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Report
 */
class QPP_Report {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_qpp_export_csv', array( __CLASS__, 'export_csv' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Partial COD Report', 'qadri-partial-cod' ),
			__( 'Partial COD Report', 'qadri-partial-cod' ),
			'manage_woocommerce',
			'qpp-report',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Date range from the request.
	 *
	 * @return array [from, to] as Y-m-d.
	 */
	private static function range() {
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : gmdate( 'Y-m-01' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : gmdate( 'Y-m-d' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$from_ts = strtotime( $from );
		$to_ts   = strtotime( $to );
		if ( ! $from_ts ) {
			$from = gmdate( 'Y-m-01' );
			$from_ts = strtotime( $from );
		}
		if ( ! $to_ts ) {
			$to = gmdate( 'Y-m-d' );
			$to_ts = strtotime( $to );
		}
		if ( $from_ts > $to_ts ) {
			$tmp = $from;
			$from = $to;
			$to = $tmp;
		}
		return array( $from, $to );
	}

	/**
	 * Query partial orders.
	 *
	 * @param string $from  From date.
	 * @param string $to    To date.
	 * @param int    $limit Limit (-1 for all).
	 * @param int    $page  Page.
	 * @return WC_Order[]
	 */
	private static function query( $from, $to, $limit = 50, $page = 1 ) {
		$statuses = array();
		foreach ( array_keys( wc_get_order_statuses() ) as $status_key ) {
			$slug = str_replace( 'wc-', '', $status_key );
			if ( in_array( $slug, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
				continue;
			}
			$statuses[] = $slug;
		}
		if ( empty( $statuses ) ) {
			$statuses = array( 'pending', 'processing', 'on-hold', 'completed' );
		}

		$args = array(
			'limit'        => $limit,
			'page'         => $page,
			'orderby'      => 'date',
			'order'        => 'DESC',
			'status'       => $statuses,
			'date_created' => $from . '...' . $to . ' 23:59:59',
			'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_qpp_partial',
					'value' => 'yes',
				),
			),
		);
		$orders = wc_get_orders( $args );
		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Summary for a set of orders.
	 *
	 * @param WC_Order[] $orders Orders.
	 * @return array
	 */
	private static function summary( $orders ) {
		$sum = array(
			'count'           => 0,
			'full'            => 0.0,
			'advance'         => 0.0,
			'balance'         => 0.0,
			'advance_paid'    => 0.0,
			'balance_pending' => 0.0,
			'balance_paid'    => 0.0,
		);
		foreach ( $orders as $order ) {
			$sum['count']++;
			$full    = (float) $order->get_meta( '_qpp_full_total' );
			$advance = (float) $order->get_meta( '_qpp_advance' );
			$balance = (float) $order->get_meta( '_qpp_balance' );
			$sum['full']    += $full;
			$sum['advance'] += $advance;
			$sum['balance'] += $balance;
			if ( 'yes' === $order->get_meta( '_qpp_advance_paid' ) ) {
				$sum['advance_paid'] += $advance;
			}
			if ( 'yes' === $order->get_meta( '_qpp_balance_collected' ) ) {
				$sum['balance_paid'] += $balance;
			} else {
				$sum['balance_pending'] += $balance;
			}
		}
		return $sum;
	}

	/**
	 * Render report.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		list( $from, $to ) = self::range();
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$limit  = 50;
		$orders = self::query( $from, $to, $limit, $page );
		$all    = self::query( $from, $to, -1, 1 );
		$sum    = self::summary( $all );
		$total_pages = (int) ceil( count( $all ) / $limit );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Partial COD Report', 'qadri-partial-cod' ); ?></h1>
			<p><?php esc_html_e( 'Every order where a customer paid an advance and the rest is COD. The advance is money already received; the balance is what the delivery partner collects.', 'qadri-partial-cod' ); ?></p>

			<form method="get" style="margin:16px 0;">
				<input type="hidden" name="page" value="qpp-report" />
				<label><?php esc_html_e( 'From', 'qadri-partial-cod' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" /></label>
				&nbsp;
				<label><?php esc_html_e( 'To', 'qadri-partial-cod' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" /></label>
				&nbsp;
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'qadri-partial-cod' ); ?></button>
			</form>

			<div class="qpp-report-cards">
				<div class="qpp-report-card"><span><?php esc_html_e( 'Orders', 'qadri-partial-cod' ); ?></span><strong><?php echo esc_html( number_format_i18n( $sum['count'] ) ); ?></strong></div>
				<div class="qpp-report-card"><span><?php esc_html_e( 'Full order value', 'qadri-partial-cod' ); ?></span><strong><?php echo wp_kses_post( wc_price( $sum['full'] ) ); ?></strong></div>
				<div class="qpp-report-card"><span><?php esc_html_e( 'Advance collected', 'qadri-partial-cod' ); ?></span><strong><?php echo wp_kses_post( wc_price( $sum['advance_paid'] ) ); ?></strong></div>
				<div class="qpp-report-card"><span><?php esc_html_e( 'COD pending', 'qadri-partial-cod' ); ?></span><strong><?php echo wp_kses_post( wc_price( $sum['balance_pending'] ) ); ?></strong></div>
				<div class="qpp-report-card"><span><?php esc_html_e( 'COD collected', 'qadri-partial-cod' ); ?></span><strong><?php echo wp_kses_post( wc_price( $sum['balance_paid'] ) ); ?></strong></div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:16px 0;">
				<input type="hidden" name="action" value="qpp_export_csv" />
				<input type="hidden" name="from" value="<?php echo esc_attr( $from ); ?>" />
				<input type="hidden" name="to" value="<?php echo esc_attr( $to ); ?>" />
				<?php wp_nonce_field( 'qpp_export_csv' ); ?>
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Export CSV', 'qadri-partial-cod' ); ?></button>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Order', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Date', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Customer', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Status', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Full value', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Advance', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'COD balance', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Advance paid', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'COD collected', 'qadri-partial-cod' ); ?></th>
						<th><?php esc_html_e( 'Gateway', 'qadri-partial-cod' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orders ) ) : ?>
						<tr><td colspan="10"><?php esc_html_e( 'No partial COD orders in this range.', 'qadri-partial-cod' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $orders as $order ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
								<td><?php echo esc_html( wc_format_datetime( $order->get_date_created(), 'd M Y' ) ); ?></td>
								<td><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></td>
								<td><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( (float) $order->get_meta( '_qpp_full_total' ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( (float) $order->get_meta( '_qpp_advance' ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( (float) $order->get_meta( '_qpp_balance' ), array( 'currency' => $order->get_currency() ) ) ); ?></td>
								<td><?php echo 'yes' === $order->get_meta( '_qpp_advance_paid' ) ? '<span style="color:#1a7f37;font-weight:600;">' . esc_html__( 'Yes', 'qadri-partial-cod' ) . '</span>' : '<span style="color:#8a4b00;">' . esc_html__( 'No', 'qadri-partial-cod' ) . '</span>'; ?></td>
								<td><?php echo 'yes' === $order->get_meta( '_qpp_balance_collected' ) ? '<span style="color:#1a7f37;font-weight:600;">' . esc_html__( 'Yes', 'qadri-partial-cod' ) . '</span>' : '<span style="color:#8a4b00;">' . esc_html__( 'No', 'qadri-partial-cod' ) . '</span>'; ?></td>
								<td><?php echo esc_html( (string) $order->get_meta( '_qpp_gateway' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total'     => $total_pages,
								'current'   => $page,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<style>
			.qpp-report-cards{display:flex;gap:12px;flex-wrap:wrap;margin:18px 0}
			.qpp-report-card{flex:1 1 160px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px}
			.qpp-report-card span{display:block;color:#646970;font-size:12px;margin-bottom:4px}
			.qpp-report-card strong{font-size:18px}
		</style>
		<?php
	}

	/**
	 * Export CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'qadri-partial-cod' ) );
		}
		check_admin_referer( 'qpp_export_csv' );

		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : gmdate( 'Y-m-01' );
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : gmdate( 'Y-m-d' );
		$orders = self::query( $from, $to, -1, 1 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=partial-cod-' . $from . '-to-' . $to . '.csv' );

		$out = fopen( 'php://output', 'w' );
		fputcsv(
			$out,
			array(
				'Order',
				'Date',
				'Customer',
				'Phone',
				'Status',
				'Full value',
				'Advance',
				'COD balance',
				'Advance paid',
				'COD collected',
				'Gateway',
				'Transaction',
			)
		);

		foreach ( $orders as $order ) {
			fputcsv(
				$out,
				array(
					$order->get_order_number(),
					$order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i' ) : '',
					$order->get_formatted_billing_full_name(),
					$order->get_billing_phone(),
					wc_get_order_status_name( $order->get_status() ),
					$order->get_meta( '_qpp_full_total' ),
					$order->get_meta( '_qpp_advance' ),
					$order->get_meta( '_qpp_balance' ),
					$order->get_meta( '_qpp_advance_paid' ),
					$order->get_meta( '_qpp_balance_collected' ),
					$order->get_meta( '_qpp_gateway' ),
					$order->get_meta( '_qpp_advance_txn' ),
				)
			);
		}
		fclose( $out );
		exit;
	}
}
