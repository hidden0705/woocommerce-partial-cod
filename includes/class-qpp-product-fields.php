<?php
/**
 * Per-product override fields.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Product_Fields
 */
class QPP_Product_Fields {

	/**
	 * Meta key.
	 */
	const META_KEY = '_qpp_product_rule';

	/**
	 * Hook.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'admin_head', array( __CLASS__, 'tab_icon_css' ) );
	}

	/**
	 * Add product data tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs['qpp_partial'] = array(
			'label'    => __( 'Partial COD', 'qadri-partial-cod' ),
			'target'   => 'qpp_partial_panel',
			'class'    => array(),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Tab icon.
	 */
	public static function tab_icon_css() {
		echo '<style>#woocommerce-product-data ul.wc-tabs li.qpp_partial_options a::before{content:"\f526";}</style>';
	}

	/**
	 * Render the panel.
	 */
	public static function render_panel() {
		global $post;
		$rule = self::get_raw_rule( $post->ID );
		?>
		<div id="qpp_partial_panel" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field">
					<label for="qpp_product_mode"><?php esc_html_e( 'Partial payment', 'qadri-partial-cod' ); ?></label>
					<select id="qpp_product_mode" name="qpp_product_mode">
						<option value="inherit" <?php selected( $rule['mode'], 'inherit' ); ?>><?php esc_html_e( 'Use store-wide rule', 'qadri-partial-cod' ); ?></option>
						<option value="disable" <?php selected( $rule['mode'], 'disable' ); ?>><?php esc_html_e( 'Do not allow partial payment for this product', 'qadri-partial-cod' ); ?></option>
						<option value="custom" <?php selected( $rule['mode'], 'custom' ); ?>><?php esc_html_e( 'Use a custom rule for this product', 'qadri-partial-cod' ); ?></option>
					</select>
				</p>
				<p class="form-field">
					<label for="qpp_product_type"><?php esc_html_e( 'Advance type', 'qadri-partial-cod' ); ?></label>
					<select id="qpp_product_type" name="qpp_product_type">
						<option value="percent" <?php selected( $rule['type'], 'percent' ); ?>><?php esc_html_e( 'Percentage', 'qadri-partial-cod' ); ?></option>
						<option value="fixed" <?php selected( $rule['type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'qadri-partial-cod' ); ?></option>
					</select>
				</p>
				<p class="form-field">
					<label for="qpp_product_value"><?php esc_html_e( 'Advance value', 'qadri-partial-cod' ); ?></label>
					<input type="number" min="0" step="0.01" id="qpp_product_value" name="qpp_product_value" value="<?php echo esc_attr( $rule['value'] ); ?>" />
				</p>
				<p class="form-field">
					<span class="description">
						<?php esc_html_e( 'A custom product rule is used when this product is the only item in the cart. In a mixed cart the store-wide rule applies. A fixed amount is charged per unit.', 'qadri-partial-cod' ); ?>
					</span>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Raw saved rule.
	 *
	 * @param int $product_id Product id.
	 * @return array
	 */
	public static function get_raw_rule( $product_id ) {
		$default = array(
			'mode'  => 'inherit',
			'type'  => 'percent',
			'value' => '',
		);
		$saved = get_post_meta( $product_id, self::META_KEY, true );
		if ( ! is_array( $saved ) ) {
			return $default;
		}
		$saved = wp_parse_args( $saved, $default );
		$saved['mode'] = in_array( $saved['mode'], array( 'inherit', 'disable', 'custom' ), true ) ? $saved['mode'] : 'inherit';
		$saved['type'] = 'fixed' === $saved['type'] ? 'fixed' : 'percent';
		return $saved;
	}

	/**
	 * Effective rule for a product.
	 *
	 * Returns null when the product inherits the global rule, an array with
	 * 'disabled' => true when partial is blocked, or a rule array otherwise.
	 *
	 * @param int $product_id Product id.
	 * @return array|null
	 */
	public static function get_rule( $product_id ) {
		$raw = self::get_raw_rule( $product_id );
		if ( 'disable' === $raw['mode'] ) {
			return array( 'disabled' => true );
		}
		if ( 'custom' === $raw['mode'] && '' !== $raw['value'] && (float) $raw['value'] > 0 ) {
			return array(
				'type'  => $raw['type'],
				'value' => (float) $raw['value'],
				'base'  => QPP_Settings::global_rule()['base'],
			);
		}
		return null;
	}

	/**
	 * Save product meta.
	 *
	 * @param int $product_id Product id.
	 */
	public static function save( $product_id ) {
		$mode = isset( $_POST['qpp_product_mode'] ) ? sanitize_key( wp_unslash( $_POST['qpp_product_mode'] ) ) : 'inherit'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce product save already verifies its nonce.
		$type = isset( $_POST['qpp_product_type'] ) ? sanitize_key( wp_unslash( $_POST['qpp_product_type'] ) ) : 'percent'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value = isset( $_POST['qpp_product_value'] ) ? wc_format_decimal( wp_unslash( $_POST['qpp_product_value'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $mode, array( 'inherit', 'disable', 'custom' ), true ) ) {
			$mode = 'inherit';
		}
		if ( ! in_array( $type, array( 'percent', 'fixed' ), true ) ) {
			$type = 'percent';
		}
		if ( '' !== $value && (float) $value < 0 ) {
			$value = '';
		}

		if ( 'inherit' === $mode ) {
			delete_post_meta( $product_id, self::META_KEY );
			return;
		}

		update_post_meta(
			$product_id,
			self::META_KEY,
			array(
				'mode'  => $mode,
				'type'  => $type,
				'value' => $value,
			)
		);
	}
}
