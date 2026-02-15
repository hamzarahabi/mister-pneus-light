=== MisterPneus Light ===
Contributors: misterpneus
Tags: woocommerce, tyres, inter-sprint, product-sync
Requires at least: 5.8
Tested up to: 6.4
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later

Connects WooCommerce to the Inter-Sprint middleware for tyre product sync, stock updates, and order forwarding.

== Description ==

MisterPneus Light is a lightweight WooCommerce plugin that integrates your store with the Inter-Sprint tyre middleware. It handles:

* **Product Sync** — Imports tyre products from the middleware with configurable markup pricing.
* **Stock Sync** — Keeps stock levels and prices up-to-date every 15 minutes.
* **Order Forwarding** — Sends paid orders to the middleware for drop-ship fulfilment.

== Installation ==

1. Upload the `mister-pneus-light` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu.
3. Go to **Settings → MisterPneus** and enter your middleware API URL and API key.
4. Set your markup percentage and brand filters.
5. Click **Test Connection** to verify, then **Sync Products** to import.

== Configuration ==

* **API URL** — Your Inter-Sprint middleware endpoint (e.g. `https://intersprint-middleware.onrender.com`).
* **API Key** — The `x-api-key` secret configured on the middleware.
* **Markup %** — Percentage applied to wholesale net price to calculate sale price (default 30%).
* **Brands** — Comma-separated brand codes to sync (e.g. `MI,CO,PI`). Leave empty for all.

== Pricing ==

* **Sale price** = net price × (1 + markup / 100)
* **Regular price** = gross price (Inter-Sprint retail price, shown as "was" price)

== Changelog ==

= 1.0.0 =
* Initial release.
* Product sync with pagination and brand filtering.
* Stock sync every 15 minutes via WP-Cron.
* Order webhook to middleware on order payment.
* Admin settings page with connection test.
