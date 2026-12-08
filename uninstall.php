<?php
/**
 * Uninstall routine.
 *
 * Order data is accounting history and is never removed. Only the plugin
 * settings are deleted, and only when the store owner opted in.
 *
 * @package Qadri_Partial_COD
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$qpp_settings = get_option( 'qpp_settings' );

if ( is_array( $qpp_settings ) && isset( $qpp_settings['delete_data'] ) && 'yes' === $qpp_settings['delete_data'] ) {
	delete_option( 'qpp_settings' );
	wp_clear_scheduled_hook( 'qpp_cleanup_unpaid_orders' );
}
