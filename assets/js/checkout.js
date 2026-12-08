/**
 * Refresh checkout totals and payment methods when the customer switches
 * between full payment and partial payment.
 */
( function ( $ ) {
	'use strict';

	$( function () {
		$( document ).on( 'change', 'input[name="qpp_pay_mode"]', function () {
			var $box = $( '#qpp-payment-choice' );
			$box.addClass( 'qpp-updating' );
			$( document.body ).trigger( 'update_checkout' );
		} );

		$( document.body ).on( 'updated_checkout', function () {
			$( '#qpp-payment-choice' ).removeClass( 'qpp-updating' );
		} );

		$( document.body ).on( 'checkout_error', function () {
			$( '#qpp-payment-choice' ).removeClass( 'qpp-updating' );
		} );
	} );
}( jQuery ) );
