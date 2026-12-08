=== Qadri Partial COD – Advance Payment for WooCommerce ===
Contributors: qadrimarket
Tags: woocommerce, partial payment, cod, advance payment, shipping, courier
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers pay an advance online and the rest as Cash on Delivery. After the advance is received the order becomes a standard COD order for the balance, so any courier API, shipping plugin or ERP collects exactly the remaining amount.

== Description ==

Qadri Partial COD adds a “pay part now, rest on delivery” option to the classic WooCommerce checkout.

* Percentage or fixed advance (store-wide, with optional per-product override).
* Minimum / maximum order value limits and category/product exclusions.
* The advance is charged through any online gateway (Razorpay, PhonePe, Cashfree, PayU, Stripe…).
* After the gateway confirms the payment, the order total becomes the COD balance and the payment method becomes a standard Cash on Delivery.
* Shipping-agnostic: no courier-specific integration. Any service that reads WooCommerce order data — Shiprocket, Delhivery, Bluedart, XpressBees, iThink, Shipway, Pickrr, NimbusPost, a custom API or a shipping plugin — sees `total` = balance and `payment_method` = `cod`.
* API-based services can also read `qpp_cod_amount` and the `qpp_partial_cod` object from the WooCommerce REST order response, or hook `qpp_cod_amount` / `qpp_partial_finalized`.
* The full order value, advance, balance and transaction are stored in order meta and shown in the order screen, emails and the customer’s order page.
* Admin order metabox, orders-list column, partial COD report with CSV export.
* Optional auto-cancel of partial orders whose advance is never paid.
* Built-in administrator-only sandbox gateway for testing the complete flow without real gateway keys.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.
3. Go to WooCommerce → Partial COD and set the advance rule.
4. Make sure at least one online payment gateway is enabled.
5. The checkout page must use the classic `[woocommerce_checkout]` shortcode.

== Frequently Asked Questions ==

= Does it work with the block checkout? =

Not yet. The option is rendered on the classic checkout shortcode.

= Which shipping services does it work with? =

All of them. The plugin does not integrate with a specific courier; it turns the order into a normal COD order. Any shipping plugin, courier API or ERP that reads WooCommerce orders sees the balance as the order total and `cod` as the payment method. Services pulling through the WooCommerce REST API additionally get `qpp_cod_amount` (float) and `qpp_partial_cod` (breakdown).

= What does the courier collect? =

The final order total, which equals the COD balance. The advance is already paid online and recorded in order meta (`_qpp_advance`, `_qpp_full_total`, `_qpp_balance`). For the exact amount use `qpp_get_cod_amount( $order )` or the `qpp_cod_amount` filter.

= What happens after the balance is collected? =

Mark the order’s COD balance as collected in the Partial COD metabox. `qpp_get_cod_amount()` then returns 0, so a re-sync will not show the courier an amount that is already paid.

= Can I test without a real gateway? =

Yes. Enable the sandbox gateway in WooCommerce → Partial COD. It is visible to administrators only and simulates a successful payment.

== Changelog ==

= 1.1.0 =
* Made the COD hand-off shipping-agnostic: the order is a standard COD order for the balance; added `qpp_cod_amount` REST field, `qpp_get_cod_amount()` helper and `qpp_cod_amount` filter.
* COD amount returns 0 until the advance is confirmed, and 0 after the balance is collected or the order is closed.
* Payment method title is now the store’s standard COD title (no amount appended), so shipping plugins and dashboards recognise it.
* Renamed the delivery-partner class to `QPP_Shipping` (old `QPP_Shiprocket` name kept as an alias).

= 1.0.0 =
* First release.
