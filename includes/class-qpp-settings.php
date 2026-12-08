<?php
/**
 * Settings storage and helpers.
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class QPP_Settings
 */
class QPP_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'qpp_settings';

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hook (kept for symmetry; saving is handled by QPP_Admin).
	 */
	public static function init() {
		// Nothing to hook here.
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'              => 'yes',
			'type'                 => 'percent',
			'value'                => '50',
			'base'                 => 'total',
			'min_total'            => '',
			'max_total'            => '',
			'allow_full'           => 'yes',
			'excluded_categories'  => array(),
			'excluded_products'    => '',
			'online_gateways'      => array(),
			'offline_gateways'     => array( 'cod', 'bacs', 'cheque' ),
			'label_box_title'      => __( 'Payment option', 'qadri-partial-cod' ),
			'label_full'           => __( 'Pay the full amount (choose a payment method below)', 'qadri-partial-cod' ),
			'label_partial'        => __( 'Pay {advance} now and {balance} on delivery (COD)', 'qadri-partial-cod' ),
			'label_partial_note'   => __( 'The advance is charged securely through the payment gateway. The remaining amount is collected by the delivery partner.', 'qadri-partial-cod' ),
			'label_fee'            => __( 'Payable on delivery (COD) – not charged now', 'qadri-partial-cod' ),
			'label_fee_paid'       => __( 'Advance paid online ({percent}%)', 'qadri-partial-cod' ),
			'label_pay_now'        => __( 'Pay now', 'qadri-partial-cod' ),
			'label_cod'            => __( 'Pay on delivery (COD)', 'qadri-partial-cod' ),
			'label_full_total'     => __( 'Full order value', 'qadri-partial-cod' ),
			'cod_method_title'     => __( 'Cash on delivery', 'qadri-partial-cod' ),
			'sandbox_enabled'      => 'no',
			'auto_cancel_hours'    => '0',
			'delete_data'          => 'no',
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			self::$cache = wp_parse_args( $stored, self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Update settings.
	 *
	 * @param array $values Values.
	 */
	public static function update( array $values ) {
		$all = wp_parse_args( $values, self::all() );
		update_option( self::OPTION, $all );
		self::$cache = $all;
	}

	/**
	 * Plugin enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'yes' === self::get( 'enabled' );
	}

	/**
	 * Sandbox gateway enabled.
	 *
	 * @return bool
	 */
	public static function is_sandbox_enabled() {
		return 'yes' === self::get( 'sandbox_enabled' );
	}

	/**
	 * Offline gateway ids (hidden when the customer chooses partial).
	 *
	 * @return array
	 */
	public static function offline_gateway_ids() {
		$ids = self::get( 'offline_gateways', array( 'cod', 'bacs', 'cheque' ) );
		$ids = is_array( $ids ) ? $ids : array();
		return array_values( array_filter( array_map( 'sanitize_key', $ids ) ) );
	}

	/**
	 * Explicitly allowed gateway ids. Empty means "every online gateway".
	 *
	 * @return array
	 */
	public static function allowed_gateway_ids() {
		$ids = self::get( 'online_gateways', array() );
		$ids = is_array( $ids ) ? $ids : array();
		return array_values( array_filter( array_map( 'sanitize_key', $ids ) ) );
	}

	/**
	 * Get the rule for the cart. Product-level overrides are handled by QPP_Cart.
	 *
	 * @return array
	 */
	public static function global_rule() {
		return array(
			'type'  => 'fixed' === self::get( 'type' ) ? 'fixed' : 'percent',
			'value' => (float) self::get( 'value', 50 ),
			'base'  => 'subtotal' === self::get( 'base' ) ? 'subtotal' : 'total',
		);
	}

	/**
	 * Human readable rule.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function describe_rule( array $rule ) {
		if ( 'percent' === $rule['type'] ) {
			return sprintf(
				/* translators: %s: percentage */
				__( '%s%% advance', 'qadri-partial-cod' ),
				rtrim( rtrim( number_format_i18n( (float) $rule['value'], 2 ), '0' ), '.' )
			);
		}
		return sprintf(
			/* translators: %s: formatted price */
			__( '%s advance', 'qadri-partial-cod' ),
			wp_strip_all_tags( wc_price( (float) $rule['value'] ) )
		);
	}
}
