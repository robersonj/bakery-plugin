# Wholesale customer management

WordPress users are the account records. The bakery plugin manages each site's wholesale application, approval, pricing group assignment, tax designation, and history on the WordPress user ID. Retail registration and account access continue through their existing flows.

## Implemented in the first increment

1. Publish a dedicated WordPress page titled **Apply for Wholesale Account** with the shortcode `[bakery_ordering_wholesale_application]`. A new applicant enters an optional business name, contact name, optional U.S. phone number, and email. The plugin creates a WordPress subscriber and sends WordPress's account setup email. The WordPress display name and readable username use the business name when supplied and otherwise use the contact name. WordPress usernames are fixed when the account is created; the customer chooses a password from the setup email. On single-site WordPress this form can create accounts independently of the general WordPress registration setting. A person with an existing account signs in to apply. An anonymous submission using an existing address leaves that account untouched. On multisite, applicants sign in first.
2. In the plugin Dashboard's **Customers** area, an administrator can search by WordPress name or email, filter by status, open an application, and review the linked WordPress user. Customers appear in the directory from submission onward. Managers currently use the same administrator permission as the catalog, with WordPress's per-user edit permission required to open or save a profile. The WordPress admin menu does not provide a separate customer workspace.
3. New applications start **Pending**, with business name, contact name, no pricing group, and a **Taxable** designation. A manager can edit business and contact names and set **Approved**, **Declined**, **Suspended**, or **Pending**. Approval adds the **Wholesale Customer** role alongside existing roles. The wholesale access helper checks both approved status and the wholesale capability on every use. Suspension, decline, or return to pending removes the wholesale role and leaves the WordPress account available.
4. Managers can assign an existing catalog pricing group, change the tax designation to **Exempt**, and attach a PDF, JPG, or PNG tax-exemption certificate. The current certificate is linked from the customer profile and replacements are recorded in history. These settings are stored on the profile for later use by ordering.

> **Launch blocker:** Certificates currently use the public WordPress Media Library. Upload only non-sensitive test files until private storage and protected downloads are implemented.
5. History records the initial application and profile changes with actor, timestamp, and before/after values. A save from a stale profile prompts the manager to reload. The history belongs to the WordPress user record and follows its deletion lifecycle.
6. Customer profiles separate **Profile activity** from **Order history** in a tabbed history section. The current order card is explicitly marked sample data and is present only for layout review; it is not connected to WooCommerce or stored orders.

Administrators with WordPress user-creation permission can choose **Dashboard → Customers → Add Customer** to create an approved profile without an application. The form collects an optional business name, contact name, optional U.S. phone number, and email. It links an eligible existing account by email or creates a subscriber and sends the WordPress account setup email. An existing wholesale profile opens as-is for review. New profiles start taxable with no pricing group, and the history identifies the administrator who added the customer.

Administrators can delete a customer profile from its dashboard or WordPress admin screen. The plugin removes wholesale access and the attached tax-exempt form. It deletes the WordPress login only when the plugin created it, it has no roles beyond Subscriber or Customer, and it has no WooCommerce orders. Otherwise, the account and order history remain.

Approved accounts with the wholesale capability can open the customer dashboard, catalog, product cards, and cart draft. The dashboard checks `bakery_ordering_can_access_wholesale()` before rendering customer content. Administrators can preview the customer experience. Catalog and customer management require administrator permissions. Apply the same wholesale check to future customer order endpoints.

## Ordering and integration increments

- **Customer price overrides.** Store overrides against the WordPress user ID and catalog product ID. Proposed lookup order is customer product override, assigned group product price, then base price. Preserve an explicit zero separately from an absent override if zero prices are approved. Ignore deleted groups and products in price resolution. Apply the same resolution to display, order validation, and order creation. Save the actual price on the order line for later review.
- **WooCommerce.** Product mapping is implemented. Use the same WordPress customer identity for WooCommerce orders and account access, and apply wholesale prices and eligible tax exemptions in the scoped wholesale order flow. Preserve retail cart and checkout behavior. Store the applied price and tax outcome on each order so later profile changes leave order history legible.
- **Standing orders.** Link standing orders to WordPress user IDs. Display those orders on the customer profile once a standing-order model exists. Recheck wholesale eligibility before each generated order. Decide when pricing and tax are reevaluated and what happens to scheduled orders on suspension before enabling generation.
- **Audit coverage.** Add price override changes and standing-order links to the profile's history when those actions exist. WooCommerce records the applied prices and taxes on orders. Set any separate audit retention and deletion rules before storing tax documentation.

## Decisions before the next increment

- Required application fields, whether email setup must be completed before approval, and whether managers or applicants need application and decision notifications beyond the WordPress account setup email.
- Whether to delegate Customers access to non-administrators, and who can approve, suspend, or set tax exemptions.
- Whether the proposed price precedence is correct, whether zero-price overrides are allowed, and how plugin catalog products map to WooCommerce products and variants.
- Tax exemption documentation, review and expiry rules, and where the exemption applies.
- Standing-order behavior on suspension and whether future orders use current or snapshotted prices and tax settings.

## References

This specification uses the Customer Portal Planning conversation and the existing plugin. The requested references `/mnt/data/Bakery Plugin Features.rtf` and `/mnt/data/Codex Instructions.rtf` were unavailable in this workspace. Reconcile their requirements with this specification once the files are available.
