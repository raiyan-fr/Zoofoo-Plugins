# Zoofoo Performance Food Core

A WooCommerce plugin for fitness-focused food ordering — macro tracking, size-based pricing, and delivery/pickup management.

**Version:** 1.0.0 | **Author:** [@raiyan-fr](https://www.github.com/raiyan-fr) | **Requires:** WooCommerce 7+, PHP 7.4+

---

## Functions

### Product Admin
- **`admin_product_fields()`** — Adds macro inputs (protein, carbs, fats, calories), food type selector, and size pricing (S/M/L) to the WooCommerce product edit page.
- **`save_product_meta()`** — Saves the above fields to `post_meta` with nonce verification and sanitization.

### Frontend
- **`display_nutrition_info()`** — Renders a styled macro bar (P / C / F / kcal) on the single product page if any macro values are set.
- **`frontend_fields()`** — Outputs a size selector (radio buttons with prices) above the Add to Cart button when sizes are enabled.

### Cart & Pricing
- **`add_cart_item_data()`** — Attaches the selected size name and price to the cart item on add-to-cart.
- **`override_cart_price()`** — Replaces the product price in the cart with the size-specific price.
- **`display_cart_item_data()`** — Shows the selected size label in cart and checkout line items.
- **`save_order_item_meta()`** — Persists the custom price to the WooCommerce order line item.

### Checkout
- **`checkout_order_type()`** — Renders a Delivery / Pickup radio toggle above billing fields (only if enabled in settings).
- **`save_order_meta()`** — Saves the selected order type to order meta.
- **`custom_checkout_fields()`** — Removes address fields when Pickup is selected.
- **`admin_order_view()`** — Displays the saved Order Type in the WP Admin order detail view.

### Settings
- **`settings_menu()`** — Registers a "Food Settings" page in the WP Admin sidebar.
- **`settings_page()`** — UI to enable/disable Delivery and Pickup order types, saved as WP options.

### Scripts & API
- **`enqueue_front_scripts()`** — Enqueues jQuery with inline JS that updates the displayed price via AJAX when a size is selected.
- **`ajax_format_price()`** — AJAX handler that returns a raw price formatted via `wc_price()`.
- **`register_rest_routes()` / `rest_product_data()`** — Exposes a public REST endpoint: `GET /wp-json/zoofoo/v1/product/{id}` returning `id`, `name`, and `price`.

---

## Setup

1. **Download** the Zoofoo-plugin.zip
1. **Activate** the plugin via WP Admin → Plugins.
2. **Configure** order types under **Food Settings** in the sidebar.
3. **Edit any product** → fill in macros and size prices under the *Zoofoo Performance Data* section → Publish.
4. The macro bar and size selector appear automatically on the product page. Checkout adapts based on order type selection.