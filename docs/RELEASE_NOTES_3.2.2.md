# RAR Woo Smart Courier Pro v3.2.2

**Fix: a returned parcel no longer turns the order Failed.**

### Fixed
- **Returned orders ending as Failed.** Two settings decided the order status for a returned parcel: *Courier APIs → On returned set status* and *Rates & Checkout → When a parcel is Returned*. When they disagreed, the order was set to the first and then immediately to the second. Courier APIs → Automation is now the only one, for API updates and for manual edits on the board. On upgrade the old value is moved there if that setting was empty, then removed. Orders already changed are not touched.
- *On delivered set status* now also applies when staff mark a parcel Delivered. *Mark the order Completed* is used when no delivered status is chosen.

### Added
- Filter `rwsc_show_order_card`, used by RAR Woo Order Workflow & Notify 2.0.1 so View Order shows courier and tracking once.
- `tests/integration-return-status.php` (WP-CLI).

## Upgrade notes

- After updating, open Courier APIs → Automation and check *On returned set status*.
- Orders that already ended as Failed must be corrected by hand.

## Tested

WordPress 7.2, WooCommerce 11.4.1 (HPOS), PHP 8.5: 8 integration checks pass; the same checks reproduce the bug on v3.2.1. Courier APIs were not contacted.
