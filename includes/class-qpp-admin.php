<?php
/**
 * Admin settings, order metabox, columns and actions.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Admin
 */
class QPP_Admin {

	/**
	 * Hook.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_qpp_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ) );
		add_action( 'admin_post_qpp_mark_balance', array( __CLASS__, 'mark_balance' ) );
		add_action( 'admin_post_qpp_manual_finalize', array( __CLASS__, 'manual_finalize' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( QPP_FILE ), array( __CLASS__, 'plugin_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );

		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'order_columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'order_column_content' ), 20, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'order_columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'order_column_content' ), 20, 2 );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Partial COD', 'qadri-partial-cod' ),
			__( 'Partial COD', 'qadri-partial-cod' ),
			'manage_woocommerce',
			'qpp-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function plugin_links( $links ) {
		$url = admin_url( 'admin.php?page=qpp-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'qadri-partial-cod' ) . '</a>' );
		return $links;
	}

	/**
	 * Save settings.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'qadri-partial-cod' ) );
		}
		check_admin_referer( 'qpp_save_settings' );

		$post = wp_unslash( $_POST );

		$values = array(
			'enabled'             => isset( $post['enabled'] ) ? 'yes' : 'no',
			'type'                => isset( $post['type'] ) && 'fixed' === $post['type'] ? 'fixed' : 'percent',
			'value'               => isset( $post['value'] ) ? wc_format_decimal( $post['value'] ) : '50',
			'base'                => isset( $post['base'] ) && 'subtotal' === $post['base'] ? 'subtotal' : 'total',
			'min_total'           => isset( $post['min_total'] ) ? wc_format_decimal( $post['min_total'] ) : '',
			'max_total'           => isset( $post['max_total'] ) ? wc_format_decimal( $post['max_total'] ) : '',
			'allow_full'          => isset( $post['allow_full'] ) ? 'yes' : 'no',
			'excluded_categories' => isset( $post['excluded_categories'] ) ? array_map( 'absint', (array) $post['excluded_categories'] ) : array(),
			'excluded_products'   => isset( $post['excluded_products'] ) ? sanitize_text_field( $post['excluded_products'] ) : '',
			'online_gateways'     => isset( $post['online_gateways'] ) ? array_map( 'sanitize_key', (array) $post['online_gateways'] ) : array(),
			'offline_gateways'    => isset( $post['offline_gateways'] ) ? array_map( 'sanitize_key', (array) $post['offline_gateways'] ) : array(),
			'label_box_title'     => isset( $post['label_box_title'] ) ? sanitize_text_field( $post['label_box_title'] ) : '',
			'label_full'          => isset( $post['label_full'] ) ? sanitize_text_field( $post['label_full'] ) : '',
			'label_partial'       => isset( $post['label_partial'] ) ? sanitize_text_field( $post['label_partial'] ) : '',
			'label_partial_note'  => isset( $post['label_partial_note'] ) ? sanitize_textarea_field( $post['label_partial_note'] ) : '',
			'label_fee'           => isset( $post['label_fee'] ) ? sanitize_text_field( $post['label_fee'] ) : '',
			'label_fee_paid'      => isset( $post['label_fee_paid'] ) ? sanitize_text_field( $post['label_fee_paid'] ) : '',
			'label_pay_now'       => isset( $post['label_pay_now'] ) ? sanitize_text_field( $post['label_pay_now'] ) : '',
			'label_cod'           => isset( $post['label_cod'] ) ? sanitize_text_field( $post['label_cod'] ) : '',
			'label_full_total'    => isset( $post['label_full_total'] ) ? sanitize_text_field( $post['label_full_total'] ) : '',
			'cod_method_title'    => isset( $post['cod_method_title'] ) ? sanitize_text_field( $post['cod_method_title'] ) : '',
			'sandbox_enabled'     => isset( $post['sandbox_enabled'] ) ? 'yes' : 'no',
			'auto_cancel_hours'   => isset( $post['auto_cancel_hours'] ) ? absint( $post['auto_cancel_hours'] ) : 0,
			'delete_data'         => isset( $post['delete_data'] ) ? 'yes' : 'no',
		);

		if ( '' === $values['value'] || (float) $values['value'] <= 0 ) {
			$values['value'] = '50';
		}

		QPP_Settings::update( $values );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'qpp-settings',
					'qpp_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Check whether the checkout page uses the block checkout.
	 *
	 * @return bool
	 */
	public static function checkout_uses_blocks() {
		$page_id = wc_get_page_id( 'checkout' );
		if ( $page_id <= 0 ) {
			return false;
		}
		$content = (string) get_post_field( 'post_content', $page_id );
		return has_block( 'woocommerce/checkout', $content );
	}

	/**
	 * Admin notices.
	 */
	public static function admin_notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_settings = $screen && 'woocommerce_page_qpp-settings' === $screen->id;

		if ( QPP_Settings::is_enabled() && self::checkout_uses_blocks() && ( $on_settings || ( $screen && 'plugins' === $screen->id ) ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Partial COD:', 'qadri-partial-cod' ) . '</strong> ';
			echo esc_html__( 'your checkout page uses the WooCommerce Checkout block. This plugin renders its option on the classic [woocommerce_checkout] shortcode. Switch the checkout page to the classic shortcode, or the partial option will not appear.', 'qadri-partial-cod' );
			echo '</p></div>';
		}

		if ( $on_settings && QPP_Settings::is_enabled() && empty( QPP_Cart::get_online_gateways() ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Partial COD:', 'qadri-partial-cod' ) . '</strong> ';
			echo esc_html__( 'no online payment gateway is enabled. Install/configure Razorpay, PhonePe, Cashfree, PayU or Stripe, or enable the sandbox gateway below for testing.', 'qadri-partial-cod' );
			echo '</p></div>';
		}
	}

	/**
	 * Render settings page.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = QPP_Settings::all();
		$gateways = array();
		if ( WC()->payment_gateways() ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
		}
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}
		$online_detected = QPP_Cart::get_online_gateways();
		?>
		<div class="wrap qpp-settings-wrap">
			<h1><?php esc_html_e( 'Partial COD – Advance Payment', 'qadri-partial-cod' ); ?></h1>

			<?php if ( isset( $_GET['qpp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'qadri-partial-cod' ); ?></p></div>
			<?php endif; ?>

			<div class="qpp-cards">
				<div class="qpp-card">
					<h2><?php esc_html_e( 'How it works', 'qadri-partial-cod' ); ?></h2>
					<ol>
						<li><?php esc_html_e( 'The customer chooses “pay part now, rest on delivery” at checkout.', 'qadri-partial-cod' ); ?></li>
						<li><?php esc_html_e( 'The advance is charged through your online gateway (Razorpay, PhonePe, Cashfree, PayU, Stripe…).', 'qadri-partial-cod' ); ?></li>
						<li><?php esc_html_e( 'After the advance is received, the order total is changed to the COD balance and the payment method becomes Cash on Delivery.', 'qadri-partial-cod' ); ?></li>
						<li><?php esc_html_e( 'The order becomes a standard COD order for the balance. Any courier API or shipping plugin — Shiprocket, Delhivery, Bluedart, XpressBees, iThink, Shipway, Pickrr, NimbusPost, or your own integration — reads the order total and collects only the remaining amount.', 'qadri-partial-cod' ); ?></li>
					</ol>
					<p class="description"><?php esc_html_e( 'The full order value, advance and balance are stored in order meta and shown in the order screen, emails and the customer’s order page. WooCommerce REST exposes qpp_cod_amount and qpp_partial_cod for API-based services; qpp_cod_amount and qpp_partial_finalized hooks are available for custom integrations.', 'qadri-partial-cod' ); ?></p>
				</div>

				<div class="qpp-card">
					<h2><?php esc_html_e( 'Status', 'qadri-partial-cod' ); ?></h2>
					<ul class="qpp-status-list">
						<li>
							<span><?php esc_html_e( 'Plugin', 'qadri-partial-cod' ); ?></span>
							<strong><?php echo QPP_Settings::is_enabled() ? esc_html__( 'Enabled', 'qadri-partial-cod' ) : esc_html__( 'Disabled', 'qadri-partial-cod' ); ?></strong>
						</li>
						<li>
							<span><?php esc_html_e( 'Checkout type', 'qadri-partial-cod' ); ?></span>
							<strong><?php echo self::checkout_uses_blocks() ? esc_html__( 'Block checkout (not supported)', 'qadri-partial-cod' ) : esc_html__( 'Classic shortcode', 'qadri-partial-cod' ); ?></strong>
						</li>
						<li>
							<span><?php esc_html_e( 'Online gateways', 'qadri-partial-cod' ); ?></span>
							<strong><?php echo $online_detected ? esc_html( implode( ', ', array_keys( $online_detected ) ) ) : esc_html__( 'None', 'qadri-partial-cod' ); ?></strong>
						</li>
						<li>
							<span><?php esc_html_e( 'COD balance meta', 'qadri-partial-cod' ); ?></span>
							<strong><code>_qpp_cod_amount</code></strong>
						</li>
					</ul>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="qpp_save_settings" />
				<?php wp_nonce_field( 'qpp_save_settings' ); ?>

				<h2 class="title"><?php esc_html_e( 'General', 'qadri-partial-cod' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable partial COD', 'qadri-partial-cod' ); ?></th>
						<td>
							<label><input type="checkbox" name="enabled" value="1" <?php checked( 'yes', $s['enabled'] ); ?> /> <?php esc_html_e( 'Show the partial payment option at checkout', 'qadri-partial-cod' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Advance rule', 'qadri-partial-cod' ); ?></th>
						<td>
							<select name="type">
								<option value="percent" <?php selected( 'percent', $s['type'] ); ?>><?php esc_html_e( 'Percentage of the order', 'qadri-partial-cod' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $s['type'] ); ?>><?php esc_html_e( 'Fixed amount (₹)', 'qadri-partial-cod' ); ?></option>
							</select>
							<input type="number" min="0.01" step="0.01" name="value" value="<?php echo esc_attr( $s['value'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Example: 50 = 50%, or 500 = ₹500. The balance is calculated automatically.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Calculate advance on', 'qadri-partial-cod' ); ?></th>
						<td>
							<select name="base">
								<option value="total" <?php selected( 'total', $s['base'] ); ?>><?php esc_html_e( 'Order total (includes shipping and fees)', 'qadri-partial-cod' ); ?></option>
								<option value="subtotal" <?php selected( 'subtotal', $s['base'] ); ?>><?php esc_html_e( 'Product subtotal (excludes shipping)', 'qadri-partial-cod' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Order value limits', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="number" min="0" step="0.01" name="min_total" value="<?php echo esc_attr( $s['min_total'] ); ?>" class="small-text" placeholder="<?php esc_attr_e( 'Min ₹', 'qadri-partial-cod' ); ?>" />
							&nbsp;–&nbsp;
							<input type="number" min="0" step="0.01" name="max_total" value="<?php echo esc_attr( $s['max_total'] ); ?>" class="small-text" placeholder="<?php esc_attr_e( 'Max ₹', 'qadri-partial-cod' ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank for no limit. Partial payment is hidden outside this range.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Customer choice', 'qadri-partial-cod' ); ?></th>
						<td>
							<label><input type="checkbox" name="allow_full" value="1" <?php checked( 'yes', $s['allow_full'] ); ?> /> <?php esc_html_e( 'Let the customer pay the full amount instead', 'qadri-partial-cod' ); ?></label>
							<p class="description"><?php esc_html_e( 'Uncheck to force the partial option for every eligible order.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclude categories', 'qadri-partial-cod' ); ?></th>
						<td>
							<select name="excluded_categories[]" multiple size="6" style="min-width:280px;">
								<?php foreach ( $categories as $cat ) : ?>
									<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php echo in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['excluded_categories'] ), true ) ? 'selected' : ''; ?>>
										<?php echo esc_html( $cat->name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'If any of these categories is in the cart, partial payment is hidden.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Exclude products', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="text" name="excluded_products" value="<?php echo esc_attr( $s['excluded_products'] ); ?>" class="regular-text" placeholder="123, 456" />
							<p class="description"><?php esc_html_e( 'Comma-separated product IDs. For a single product, you can also use the Partial COD tab on the product edit screen.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto-cancel unpaid orders', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="number" min="0" step="1" name="auto_cancel_hours" value="<?php echo esc_attr( $s['auto_cancel_hours'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Hours after which a partial order with no advance payment is cancelled. 0 = never.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Payment gateways', 'qadri-partial-cod' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Online gateways allowed for the advance', 'qadri-partial-cod' ); ?></th>
						<td>
							<fieldset>
								<?php if ( empty( $gateways ) ) : ?>
									<p><?php esc_html_e( 'No gateways registered.', 'qadri-partial-cod' ); ?></p>
								<?php else : ?>
									<?php foreach ( $gateways as $id => $gateway ) : ?>
										<?php if ( in_array( $id, QPP_Settings::offline_gateway_ids(), true ) ) : ?>
											<?php continue; ?>
										<?php endif; ?>
										<label style="display:block;margin-bottom:4px;">
											<input type="checkbox" name="online_gateways[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, (array) $s['online_gateways'], true ) ); ?> />
											<?php echo esc_html( $gateway->get_method_title() ); ?> <code><?php echo esc_html( $id ); ?></code>
											<?php if ( 'qpp_sandbox' === $id ) : ?>
												— <?php esc_html_e( 'test gateway, visible to administrators only', 'qadri-partial-cod' ); ?>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
									<p class="description"><?php esc_html_e( 'Leave every box unchecked to allow all online gateways. Offline gateways are always hidden while partial is selected.', 'qadri-partial-cod' ); ?></p>
								<?php endif; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Offline gateways (hidden for partial)', 'qadri-partial-cod' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $gateways as $id => $gateway ) : ?>
									<label style="display:block;margin-bottom:4px;">
										<input type="checkbox" name="offline_gateways[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, (array) $s['offline_gateways'], true ) ); ?> />
										<?php echo esc_html( $gateway->get_method_title() ); ?> <code><?php echo esc_html( $id ); ?></code>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Cash on delivery, direct bank transfer and cheque are pre-selected. Add any other offline gateway here.', 'qadri-partial-cod' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Checkout labels', 'qadri-partial-cod' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Box title', 'qadri-partial-cod' ); ?></th>
						<td><input type="text" name="label_box_title" value="<?php echo esc_attr( $s['label_box_title'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Full payment label', 'qadri-partial-cod' ); ?></th>
						<td><input type="text" name="label_full" value="<?php echo esc_attr( $s['label_full'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Partial payment label', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="text" name="label_partial" value="<?php echo esc_attr( $s['label_partial'] ); ?>" class="large-text" />
							<p class="description"><?php esc_html_e( 'Placeholders: {advance}, {balance}, {full}, {percent}.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Note under the option', 'qadri-partial-cod' ); ?></th>
						<td><textarea name="label_partial_note" rows="3" class="large-text"><?php echo esc_textarea( $s['label_partial_note'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cart fee label (deferred balance)', 'qadri-partial-cod' ); ?></th>
						<td><input type="text" name="label_fee" value="<?php echo esc_attr( $s['label_fee'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Paid advance label', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="text" name="label_fee_paid" value="<?php echo esc_attr( $s['label_fee_paid'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Placeholder: {percent}.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pay now / COD / full value labels', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="text" name="label_pay_now" value="<?php echo esc_attr( $s['label_pay_now'] ); ?>" class="regular-text" /><br /><br />
							<input type="text" name="label_cod" value="<?php echo esc_attr( $s['label_cod'] ); ?>" class="regular-text" /><br /><br />
							<input type="text" name="label_full_total" value="<?php echo esc_attr( $s['label_full_total'] ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'COD payment method title', 'qadri-partial-cod' ); ?></th>
						<td>
							<input type="text" name="cod_method_title" value="<?php echo esc_attr( $s['cod_method_title'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Stored as the order payment method title after finalize. Keep it a standard “Cash on delivery” so courier dashboards and shipping plugins recognise the method; the collectable amount is the order total and _qpp_cod_amount meta, not part of the title.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Testing & data', 'qadri-partial-cod' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sandbox gateway', 'qadri-partial-cod' ); ?></th>
						<td>
							<label><input type="checkbox" name="sandbox_enabled" value="1" <?php checked( 'yes', $s['sandbox_enabled'] ); ?> /> <?php esc_html_e( 'Enable the test gateway (administrators only)', 'qadri-partial-cod' ); ?></label>
							<p class="description"><?php esc_html_e( 'Simulates a successful online payment so you can test the full advance → COD flow without real gateway keys. Never visible to customers.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delete settings on uninstall', 'qadri-partial-cod' ); ?></th>
						<td>
							<label><input type="checkbox" name="delete_data" value="1" <?php checked( 'yes', $s['delete_data'] ); ?> /> <?php esc_html_e( 'Remove plugin settings when the plugin is deleted', 'qadri-partial-cod' ); ?></label>
							<p class="description"><?php esc_html_e( 'Order data is never deleted — it is accounting history.', 'qadri-partial-cod' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save changes', 'qadri-partial-cod' ) ); ?>
			</form>
		</div>
		<style>
			.qpp-cards{display:flex;gap:16px;flex-wrap:wrap;margin:16px 0 24px}
			.qpp-card{flex:1 1 340px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:4px 18px 12px;box-shadow:0 1px 1px rgba(0,0,0,.04)}
			.qpp-card h2{margin-top:14px;font-size:15px}
			.qpp-card ol{margin-left:18px}
			.qpp-status-list{list-style:none;margin:0;padding:0}
			.qpp-status-list li{display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-bottom:1px solid #f0f0f1}
			.qpp-status-list li:last-child{border-bottom:0}
			.qpp-status-list span{color:#646970}
		</style>
		<?php
	}

	/**
	 * Add order metabox.
	 */
	public static function add_metabox() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop_order' ) : 'shop_order';
		if ( ! $screen ) {
			$screen = 'shop_order';
		}
		add_meta_box(
			'qpp_order_box',
			__( 'Partial COD', 'qadri-partial-cod' ),
			array( __CLASS__, 'render_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * Render order metabox.
	 *
	 * @param WP_Post|WC_Order $post Post or order.
	 */
	public static function render_metabox( $post ) {
		$order = $post instanceof WC_Order ? $post : wc_get_order( $post->ID );
		if ( ! $order || 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			echo '<p>' . esc_html__( 'This is not a partial COD order.', 'qadri-partial-cod' ) . '</p>';
			return;
		}

		$full    = (float) $order->get_meta( '_qpp_full_total' );
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );
		$final   = 'yes' === $order->get_meta( '_qpp_finalized' );
		$paid    = 'yes' === $order->get_meta( '_qpp_advance_paid' );
		$collect = 'yes' === $order->get_meta( '_qpp_balance_collected' );
		$gateway = (string) $order->get_meta( '_qpp_gateway' );
		$txn     = (string) $order->get_meta( '_qpp_advance_txn' );
		$currency = $order->get_currency();
		?>
		<table class="qpp-order-table widefat striped" style="border:0;">
			<tbody>
				<tr><td><?php esc_html_e( 'Full order value', 'qadri-partial-cod' ); ?></td><td><strong><?php echo wp_kses_post( wc_price( $full, array( 'currency' => $currency ) ) ); ?></strong></td></tr>
				<tr>
					<td><?php esc_html_e( 'Advance', 'qadri-partial-cod' ); ?></td>
					<td>
						<?php echo wp_kses_post( wc_price( $advance, array( 'currency' => $currency ) ) ); ?>
						<?php if ( $paid ) : ?>
							<span class="qpp-badge qpp-badge-paid"><?php esc_html_e( 'Paid', 'qadri-partial-cod' ); ?></span>
						<?php else : ?>
							<span class="qpp-badge qpp-badge-wait"><?php esc_html_e( 'Not paid', 'qadri-partial-cod' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'COD balance', 'qadri-partial-cod' ); ?></td>
					<td>
						<?php echo wp_kses_post( wc_price( $balance, array( 'currency' => $currency ) ) ); ?>
						<?php if ( $collect ) : ?>
							<span class="qpp-badge qpp-badge-paid"><?php esc_html_e( 'Collected', 'qadri-partial-cod' ); ?></span>
						<?php else : ?>
							<span class="qpp-badge qpp-badge-wait"><?php esc_html_e( 'Pending', 'qadri-partial-cod' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr><td><?php esc_html_e( 'Gateway', 'qadri-partial-cod' ); ?></td><td><?php echo esc_html( $gateway ? $gateway : '—' ); ?><?php echo $txn ? '<br /><code>' . esc_html( $txn ) . '</code>' : ''; ?></td></tr>
				<tr><td><?php esc_html_e( 'Order total now', 'qadri-partial-cod' ); ?></td><td><strong><?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $currency ) ) ); ?></strong></td></tr>
				<tr><td><?php esc_html_e( 'Courier will collect (COD)', 'qadri-partial-cod' ); ?></td><td><strong><?php echo wp_kses_post( wc_price( $final ? QPP_Shipping::cod_amount( $order ) : $balance, array( 'currency' => $currency ) ) ); ?></strong> <span class="description">(<?php echo esc_html( 'cod' ); ?>)</span></td></tr>
			</tbody>
		</table>

		<?php if ( ! $final ) : ?>
			<p class="qpp-warning"><?php esc_html_e( 'The advance is not confirmed yet. The order total is currently the amount to charge online. Once the gateway confirms the payment, the total switches to the COD balance automatically.', 'qadri-partial-cod' ); ?></p>
			<p style="margin-top:8px;">
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'qpp_manual_finalize', 'order_id' => $order->get_id() ), admin_url( 'admin-post.php' ) ), 'qpp_order_action_' . $order->get_id() ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Have you received the advance? This will change the order total to the COD balance and set the payment method to COD.', 'qadri-partial-cod' ) ); ?>');">
					<?php esc_html_e( 'Mark advance received & finalize COD', 'qadri-partial-cod' ); ?>
				</a>
			</p>
		<?php endif; ?>

		<?php if ( $final && ! $collect ) : ?>
			<p style="margin-top:8px;">
				<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'qpp_mark_balance', 'order_id' => $order->get_id(), 'complete' => 1 ), admin_url( 'admin-post.php' ) ), 'qpp_order_action_' . $order->get_id() ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Mark the COD balance as collected and complete the order?', 'qadri-partial-cod' ) ); ?>');">
					<?php esc_html_e( 'Mark COD balance collected & complete order', 'qadri-partial-cod' ); ?>
				</a>
			</p>
			<p>
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'qpp_mark_balance', 'order_id' => $order->get_id(), 'complete' => 0 ), admin_url( 'admin-post.php' ) ), 'qpp_order_action_' . $order->get_id() ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Mark the COD balance as collected without changing the order status?', 'qadri-partial-cod' ) ); ?>');">
					<?php esc_html_e( 'Only mark collected (keep status)', 'qadri-partial-cod' ); ?>
				</a>
			</p>
		<?php endif; ?>

		<?php if ( $collect ) : ?>
			<p class="description"><?php esc_html_e( 'COD balance marked as collected.', 'qadri-partial-cod' ); ?></p>
		<?php endif; ?>
		<style>
			.qpp-order-table td{padding:6px 8px}
			.qpp-badge{display:inline-block;padding:1px 7px;border-radius:10px;font-size:11px;line-height:1.6;background:#f0f0f1;color:#50575e}
			.qpp-badge-paid{background:#e7f7ed;color:#1a7f37}
			.qpp-badge-wait{background:#fcf3e6;color:#8a4b00}
			.qpp-warning{color:#8a4b00;background:#fcf3e6;border-left:4px solid #dba617;padding:8px 10px;margin:10px 0}
		</style>
		<?php
	}

	/**
	 * Mark COD balance collected.
	 */
	public static function mark_balance() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'qadri-partial-cod' ) );
		}
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		check_admin_referer( 'qpp_order_action_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'qadri-partial-cod' ) );
		}

		$balance = (float) $order->get_meta( '_qpp_balance' );
		$order->update_meta_data( '_qpp_balance_collected', 'yes' );
		$order->update_meta_data( '_qpp_balance_collected_at', current_time( 'mysql' ) );
		$order->add_order_note(
			sprintf(
				/* translators: %s: balance */
				__( 'COD balance %s marked as collected.', 'qadri-partial-cod' ),
				wp_strip_all_tags( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) )
			)
		);

		$complete = isset( $_REQUEST['complete'] ) && '1' === sanitize_text_field( wp_unslash( $_REQUEST['complete'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
		if ( $complete && ! in_array( $order->get_status(), array( 'completed', 'cancelled', 'refunded' ), true ) ) {
			$order->update_status( 'completed', __( 'Order completed after COD balance was collected.', 'qadri-partial-cod' ) );
		} else {
			$order->save();
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Manually finalize a partial order.
	 */
	public static function manual_finalize() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'qadri-partial-cod' ) );
		}
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		check_admin_referer( 'qpp_order_action_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'qadri-partial-cod' ) );
		}

		$done = QPP_Order::finalize( $order, 'manual' );
		if ( ! $done ) {
			$order->add_order_note( __( 'Manual finalize attempted, but the order could not be finalized. Check the advance/balance meta.', 'qadri-partial-cod' ) );
			$order->save();
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Add order list column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function order_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new['qpp_partial'] = __( 'Partial COD', 'qadri-partial-cod' );
			}
		}
		if ( ! isset( $new['qpp_partial'] ) ) {
			$new['qpp_partial'] = __( 'Partial COD', 'qadri-partial-cod' );
		}
		return $new;
	}

	/**
	 * Order list column content.
	 *
	 * @param string $column  Column.
	 * @param int    $order_id Order id.
	 */
	public static function order_column_content( $column, $order_id ) {
		if ( 'qpp_partial' !== $column ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || 'yes' !== $order->get_meta( '_qpp_partial' ) ) {
			echo '—';
			return;
		}
		$advance = (float) $order->get_meta( '_qpp_advance' );
		$balance = (float) $order->get_meta( '_qpp_balance' );
		$final   = 'yes' === $order->get_meta( '_qpp_finalized' );
		$collect = 'yes' === $order->get_meta( '_qpp_balance_collected' );

		echo '<span class="qpp-col-adv">' . wp_kses_post( wc_price( $advance, array( 'currency' => $order->get_currency() ) ) ) . ' ' . esc_html__( 'adv', 'qadri-partial-cod' ) . '</span><br />';
		echo '<span class="qpp-col-bal">' . wp_kses_post( wc_price( $balance, array( 'currency' => $order->get_currency() ) ) ) . ' ' . esc_html__( 'COD', 'qadri-partial-cod' ) . '</span>';
		if ( ! $final ) {
			echo '<br /><span class="qpp-badge qpp-badge-wait">' . esc_html__( 'advance pending', 'qadri-partial-cod' ) . '</span>';
		} elseif ( $collect ) {
			echo '<br /><span class="qpp-badge qpp-badge-paid">' . esc_html__( 'COD collected', 'qadri-partial-cod' ) . '</span>';
		}
	}
}
