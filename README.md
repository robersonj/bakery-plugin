# Bakery Ordering

A WordPress plugin for bakeries. It provides an administrator-only wholesale dashboard and a bakery catalog workspace for products, photos, and custom customer pricing groups.

## Preview the dashboard

1. Start the WordPress site in Local.
2. In WordPress, open **Plugins** and activate **Bakery Ordering**.
3. Open **Bakery Ordering → Open Product Catalog** to manage products and pricing groups, or open **Open Dashboard Preview**.

The dashboard opens outside the theme for the full interface. Alternatively, add `[bakery_ordering_dashboard]` to a page. Catalog management requires an administrator (`manage_options`). Products and pricing groups are stored by this plugin; Wholesale customer profiles can be assigned to catalog pricing groups. WooCommerce syncing is planned.

The account, delivery dates, and order quantities shown on the dashboard remain sample content. Product, pricing group, and availability settings are managed in the plugin dashboard. Product weekdays and bakery-wide weekly, recurring holiday, or date-specific closures are saved for the future order workflow; they do not yet filter customer ordering. Other order and account buttons remain previews. The interface adapts to desktop, tablet, and phone widths.

## Development

There are no dependencies or build steps. PHP templates, scoped CSS, and a small plain JavaScript script provide the interface. Generated pastry artwork is bundled locally in `assets/images/`; the wordmark uses system script fonts and may vary by platform.

- [Project scope](docs/PROJECT.md)
- [Development log](docs/DEVELOPMENT-LOG.md)
- [Mac Studio handoff](docs/MAC-STUDIO-HANDOFF.md)

## Wholesale customer management

Create a WordPress page titled **Apply for Wholesale Account** with the shortcode `[bakery_ordering_wholesale_application]`. Review applications and manage approval, pricing group, tax designation, and direct customer creation inside the plugin's Dashboard under **Customers**. See the [Customer Management specification](docs/CUSTOMER-MANAGEMENT.md) for current behavior and planned ordering integration.
