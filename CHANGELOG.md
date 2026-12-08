# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.1.0] — 2026-12-08

### Changed

- Made the COD hand-off **shipping-agnostic**. After the advance is confirmed
  the order becomes a standard COD order: `total` = balance, `payment_method` =
  `cod`, payment title = the store's normal COD title. Any courier API,
  shipping plugin or ERP now collects the right amount without an adapter.
- The payment method title no longer includes the balance amount. Shipping
  plugins and courier dashboards match on the standard “Cash on delivery”
  title, so the amount moved to `total`, order meta and the REST payload.
- Renamed the delivery-partner class to `QPP_Shipping`. The old
  `QPP_Shiprocket` name is kept as an alias.

### Added

- `qpp_cod_amount` (float) and `qpp_partial_cod` (breakdown) fields on the
  WooCommerce REST order response.
- `qpp_get_cod_amount()` helper, `QPP_Shipping::cod_amount()`, the
  `qpp_cod_amount` filter and the `qpp_partial_finalized` action.
- `cod_amount()` returns `0` before the advance is confirmed, after the
  balance is marked collected, and for closed orders.

## [1.0.0] — 2026-12-07

### Added

- Partial payment choice on the classic WooCommerce checkout.
- Percentage or fixed advance, cart-total or subtotal base.
- Min/max order value, category and product exclusions, per-product override
  and per-product disable.
- Gateway filtering for the advance, offline gateway selection.
- Finalize flow that converts the order into a COD order for the balance.
- Admin metabox, orders-list column, Partial COD report with CSV export.
- Optional auto-cancel of unpaid partial orders.
- Administrator-only sandbox gateway for end-to-end testing.
- HPOS compatibility.
