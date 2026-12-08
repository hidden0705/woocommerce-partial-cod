# WooCommerce Partial COD

**Let customers pay an advance online and the rest as Cash on Delivery — in one normal WooCommerce order.**

The plugin charges the advance through any online gateway, then turns the order into a standard COD order for the remaining balance. No courier-specific integration: Shiprocket, Delhivery, Bluedart, XpressBees, iThink, Shipway, Pickrr, NimbusPost, a custom API or any shipping plugin reads the balance straight from the order.

```
₹1,000 order · 50% advance
┌─────────────────────────────┐
│ ₹500 paid online (gateway)  │  order total becomes ₹500
│ ₹500 collected by courier   │  payment_method = cod
└─────────────────────────────┘
```

- **Version:** 1.1.0
- **Requires:** WordPress 6.5+, WooCommerce 8.0+, PHP 7.4+
- **Tested up to:** WordPress 7.1, WooCommerce 11.3
- **License:** GPL-2.0-or-later
- **Checkout:** classic `[woocommerce_checkout]` shortcode (block checkout not supported yet)

## How it works

1. The customer chooses **Pay the full amount** or **Pay part now** on the checkout page.
2. For partial payment a negative fee equal to the deferred balance is added, so the gateway charges **only the advance**.
3. When the gateway confirms the payment, the plugin:
   - renames the fee to “Advance paid online (N%)”,
   - sets the order total to the **balance**,
   - sets `payment_method` to `cod` and the payment title to the store’s standard COD title,
   - fires `qpp_partial_finalized` and adds an order note.
4. From that point it is an ordinary COD order. Every courier, shipping plugin or ERP that reads WooCommerce order data sees the right amount to collect.

The full order value, advance, balance, gateway and transaction ID stay in order meta and are shown in the order screen, customer order page and emails.

## Features

- Percentage or fixed advance amount, based on cart total or subtotal
- Per-product fixed advance override and per-product disable
- Minimum / maximum order value limits
- Category and product exclusions
- Restrict which online gateways may take the advance
- Choose which offline gateways (COD, BACS, cheque…) trigger the partial option
- Option to force partial payment (hide the full-payment choice)
- Works with HPOS (High-Performance Order Storage)
- Admin order metabox, orders-list column and a **Partial COD** report with CSV export
- Optional auto-cancel of partial orders whose advance is never paid
- Administrator-only **sandbox gateway** to test the whole flow without real gateway keys
- Fully translatable (`qadri-partial-cod` text domain)

## Shipping compatibility

After finalize the order is a plain WooCommerce COD order:

| Field | Value |
| --- | --- |
| `total` | COD balance (e.g. `500`) |
| `payment_method` | `cod` |
| `payment_method_title` | store COD title, normally `Cash on delivery` |
| `_qpp_cod_amount` | balance |
| status | `processing` |

So anything that reads the order — a shipping plugin, a courier API pulling orders, an ERP, a warehouse tool — collects the balance with **zero configuration**.

### REST API

`GET /wp-json/wc/v3/orders/<id>` additionally returns:

```json
"qpp_cod_amount": 500,
"qpp_partial_cod": {
  "is_partial": true,
  "full_order_value": 1000,
  "advance": 500,
  "advance_paid": true,
  "balance": 500,
  "cod_amount": 500,
  "collectable": 500,
  "balance_collected": false,
  "finalized": true,
  "gateway": "razorpay",
  "transaction_id": "pay_XXXXXXXX"
}
```

### Hooks and helpers

```php
// The amount the courier should collect (0 when nothing is collectable).
$amount = qpp_get_cod_amount( $order );
$amount = QPP_Shipping::cod_amount( $order );

// Change the amount before it is handed to a shipping service.
add_filter( 'qpp_cod_amount', function ( $amount, $order ) {
    return $amount;
}, 10, 2 );

// React right after the advance is confirmed.
add_action( 'qpp_partial_finalized', function ( $order, $advance, $balance ) {
    // Push the order to your courier here.
}, 10, 3 );

// Change the stored COD payment title.
add_filter( 'qpp_cod_payment_title', function ( $title, $order ) {
    return $title;
}, 10, 2 );
```

`cod_amount()` returns **0** before the advance is confirmed, **0** after the balance is marked collected, and **0** for cancelled, refunded, failed or trashed orders — so a re-sync never shows a courier an amount that is already paid. A normal full-COD order returns its order total.

The old `qpp_shiprocket_cod_amount` filter is still applied, and the old `QPP_Shiprocket` class name is kept as an alias of `QPP_Shipping`.

## Installation

1. Download the repository as a ZIP (or clone it into `wp-content/plugins/woocommerce-partial-cod`).
2. Activate **Qadri Partial COD** in *Plugins*.
3. Go to **WooCommerce → Partial COD** and set the advance rule.
4. Make sure at least one online payment gateway and Cash on Delivery are enabled in *WooCommerce → Settings → Payments*.
5. The checkout page must use the classic `[woocommerce_checkout]` shortcode.

The plugin deactivates itself gracefully if WooCommerce is not active.

## Testing without a real gateway

1. Enable **Sandbox gateway** in *WooCommerce → Partial COD* (visible to administrators only).
2. Create a test product and go to checkout.
3. Choose partial payment, select the sandbox gateway and place the order.
4. Confirm the simulated payment on the sandbox screen.
5. The thank-you page should show `Total = balance` and `Payment method = Cash on delivery`.

## Order meta

All keys are HPOS-safe and read with `$order->get_meta()`:

| Key | Meaning |
| --- | --- |
| `_qpp_partial` | `yes` for partial orders |
| `_qpp_full_total` | original order value |
| `_qpp_advance` | amount paid online |
| `_qpp_balance` | deferred amount |
| `_qpp_cod_amount` | amount the courier collects |
| `_qpp_gateway`, `_qpp_advance_txn` | gateway and transaction ID |
| `_qpp_advance_paid`, `_qpp_advance_paid_at` | payment confirmation |
| `_qpp_balance_collected`, `_qpp_balance_collected_at` | COD collection |
| `_qpp_finalized` | finalize flag |
| `_qpp_fee_item_id` | fee line used for the advance |

## Known limitations

- The payment choice is rendered on the classic checkout shortcode only; the block checkout is not supported yet.
- One partial payment per order. Refunds of the advance are handled through the gateway as usual.
- Couriers that ignore the WooCommerce order total and use their own hard-coded value will still need their own mapping — the plugin cannot fix a third-party integration that does not read order data.

## Development

```bash
# syntax check every PHP file
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

GitHub Actions runs the same lint on PHP 7.4 and 8.2 for every push and pull request.

Pull requests are welcome. Please keep the COD hand-off shipping-agnostic: the order total and `payment_method` are the contract, not a specific courier's API.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

Originally built for [Qadri Market](https://qadrimarket.com/).
