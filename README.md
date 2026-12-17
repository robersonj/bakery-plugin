# Bakery Ordering

A WordPress plugin for bakeries. It provides a wholesale dashboard for approved customers and a bakery catalog workspace for products, photos, and custom customer pricing groups.

## Preview the dashboard

1. Start the WordPress site in Local.
2. In WordPress, open **Plugins** and activate **Bakery Ordering**.
3. Open **Bakery Ordering → Open Bakery Ordering**. Use the bakery workspace sidebar to manage products, pricing groups, customers, and standing orders.

The dashboard opens outside the theme for the full interface. Alternatively, add `[bakery_ordering_dashboard]` to a page. Catalog management requires an administrator (`manage_options`). Administrators can use **View as → Customer** to preview the customer dashboard and catalog. Customer access requires both an approved wholesale profile and the Wholesale Customer capability.

Activate WooCommerce before saving bakery products. Saving syncs the product to WooCommerce. Active wholesale products use private WooCommerce posts and cannot be purchased through retail checkout. Inactive products are drafts. Retail products retain their existing WooCommerce catalog visibility. Date changes are applied on save and checked hourly by WP-Cron. After deploying over an already active copy, open the Bakery Ordering launcher once to reconcile linked products.

Administrators can choose **Import** in the catalog to open the upload dialog and select a QuickBooks Online products and services export. **Preview only** starts checked. Choose **Preview import** to review and edit product names or base prices, then choose **Import products** to save them. Clear **Preview only** in the dialog to import directly. The import reads Product/Service Name, Sales Description, Price, Item type, and Income Account, and ignores the CSV Category column. It maps numbered item codes to the bakery's product categories, with a name-keyword fallback for unmapped codes. Rows without a category match are imported uncategorized and flagged for review. Existing matching products can be recategorized from the product catalog using a preview-first action. The importer skips codes used by an unrelated Bakery Ordering or WooCommerce SKU, while allowing a matching product to update itself. Each imported product syncs to WooCommerce.

Deactivation clears the scheduled jobs. Uninstall also clears the sync marker and preserves customer accounts, approvals, roles, and product data.

Some dashboard cards still show sample content. Approved wholesale customers can open **Standing Orders** or **Calendar** for their own records and delivery dates. Review requests and edits, follow up on closure requests, and view production totals in the bakery workspace under **Standing Orders**. Use its **Settings & closures** tab for scheduling and its **Fulfillment** tab to run the hourly process on demand and review failures. Eligible locked deliveries become unpaid WooCommerce production orders. The process starts with the first run’s local date and does not backfill earlier deliveries. Product, pricing group, and availability settings are managed in the plugin dashboard. Product weekdays and bakery-wide weekly, recurring holiday, or date-specific closures are saved for the future order workflow; they do not yet filter customer ordering. The wholesale cart and its separate standing-order draft are stored in the browser. Checkout and the other order and account actions are pending. The interface adapts to desktop, tablet, and phone widths.

## Use Bakery Ordering as a customer

In the manager workspace, open **Customers**, select an approved wholesale account, and choose **Use as customer**. The customer workspace uses that account’s pricing and saved records. Standing order requests and other submissions are real changes for that account and can trigger the usual notifications. Use a dedicated test account for practice. Choose **Return to Manager** in the sidebar to end the session and return to the customer profile.

## Development

There are no dependencies or build steps. PHP templates, scoped CSS, and a small plain JavaScript script provide the interface. Generated pastry artwork is bundled locally in `assets/images/`; the wordmark uses system script fonts and may vary by platform.

- [Project scope](docs/PROJECT.md)
- [Development log](docs/DEVELOPMENT-LOG.md)
- [Mac Studio handoff](docs/MAC-STUDIO-HANDOFF.md)

## Wholesale customer management

Create a WordPress page titled **Apply for Wholesale Account** with the shortcode `[bakery_ordering_wholesale_application]`. Review applications and manage approval, pricing group, tax designation, and direct customer creation inside the plugin's Dashboard under **Customers**. See the [Customer Management specification](docs/CUSTOMER-MANAGEMENT.md) for current behavior and planned ordering integration.
