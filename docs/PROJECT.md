# Project scope

## Confirmed

- The project is a WordPress plugin for bakeries.
- The plugin directory is `bakery-ordering` inside the Local site's `wp-content/plugins` directory.
- The repository remote is `https://github.com/robersonj/bakery-plugin.git`.
- Build the preliminary dashboard to match the supplied design reference before implementing ordering functionality.
- Use sample data and placeholder actions during this visual phase.
- Product and custom customer price group management should live in the Bakery Ordering dashboard.
- Keep the bakery catalog and pricing groups plugin-owned and sync saved products into WooCommerce.

## Current state

The plugin includes an administrator workspace and an approved wholesale customer preview, with an administrator-only catalog management workspace for bakery products, photos, base prices, selling units, custom customer pricing groups, and availability settings. Products can be made inactive from their date popover and restored later; inactive products remain searchable and appear in a separate catalog section below active products. Product status is reconciled on save and hourly by WP-Cron using the WordPress site date. A future start date keeps the product inactive, and a passed end date makes it inactive. Catalog views only read product records. An expired product cannot be manually reactivated until its end date is updated. Each product can have multiple available weekdays; bakery-wide settings can close multiple weekdays, recurring holidays, or specific calendar dates across all products. Holiday rules include fixed dates and moving dates such as Thanksgiving, and the manager can choose which holidays recur annually. New and legacy products default to all weekdays selected. Product cards show their weekday selection. Saving a bakery product syncs its details to WooCommerce, including base price and stored pricing-group metadata. Active wholesale WooCommerce products are private, inactive ones are drafts, and the retail purchase path excludes linked wholesale products. Active retail products retain their catalog visibility. The administrator-only QuickBooks Online CSV import previews or applies numbered catalog updates and syncs each saved row to WooCommerce. Administrators can manage product taxability, and imported products start taxable. Wholesale application, approval, pricing group assignment, tax designation, and profile history are implemented. Customer profiles distinguish profile activity from order history with tabs. The manager customer profile and wholesale Order History use saved orders and deliveries. The directory's separate latest-order preview still uses sample data. The dashboard and catalog use the wholesale approval and capability check for customer accounts. Administrators can preview the customer interface. The wholesale cart and its separate standing-order draft are browser-local. The Standing Orders and Calendar screens use saved server records. Wholesale checkout, WooCommerce order integration, and application of pricing groups and tax rules at checkout remain future work. Each product has a reusable selling unit (such as each, dozen, pan, or a manager-added unit) and an order increment; prices are per selected unit. Dashboard delivery dates are sample content and are not calculated. There are no dependencies or build tooling.

Visual limitation: the wordmark uses system script fonts rather than an approved brand font. The pastry artwork is generated rather than extracted from the reference.

## QuickBooks product import

- The importer skips 5001 (Icing), 4009 (Cream Cheese Icing), 4008 (Pumpkin Bars Regular), and 6003 (Chai Mix). Plugins can adjust this list with the `bakery_ordering_qbo_import_skip_codes` filter.
- Item-code categories and name-keyword fallbacks are defined by `bakery_ordering_qbo_category_for_code()`. The seven categories and item-code map are bakery-specific catalog rules for Jessie to adjust. The CSV Category column is ignored. Unmatched names are imported without a category and flagged as “needs category.”
- The importer skips an incoming item code used by an unrelated SKU in Bakery Ordering, WooCommerce, or an earlier row in the same file. A matching product may update its own SKU. Existing products match by QuickBooks item code, then exact title for products with no QuickBooks code. New products are Wholesale; updates preserve the existing product type.
- Quantity on hand, Cost, Preferred Vendor, Reorder Point, Expense Account, and Inventory asset account are intentionally ignored. Category, SKU, and Taxable are managed by the bakery catalog rules rather than copied from the export.
- Administrators can preview or apply category corrections to existing imported products. The action uses `_bo_qbo_item_code`, or a numeric `_bo_sku` when no QuickBooks code exists. It only fills a missing product type with Wholesale. Unused legacy Bakery Ordering category terms are removed; matching WooCommerce terms are removed only when empty and marked as created by this plugin. Existing WooCommerce terms without an ownership marker are kept.
- Icing is an optional, no-charge add-on on the Weekly Order Sheet for products whose names include “cinnamon roll” or “cinnamon rolls.” Customers enter a whole-number icing quantity for each eligible line. It is saved for that order, totaled on production sheets, and shown by order on packing sheets. Older checkbox requests are marked quantity unspecified. Confirm the icing portion size and any quantity limits, plus which catalog products should offer icing if eligibility needs to be configured separately from product names.

## Launch blockers

- Move customer tax-exemption certificates out of the public WordPress Media Library before uploading sensitive production documents. Use private storage outside the public web root or private object storage, and serve files only through an authenticated, capability-checked download endpoint with audit logging. Until this is complete, use the current upload field only for non-sensitive test files.

See the [Customer Management specification](CUSTOMER-MANAGEMENT.md) for the implemented workflow and decisions pending for application requirements, staffing, pricing, tax, and standing orders.

## Decisions to confirm before feature development

- First version's customer workflow and staff workflow.
- How to apply customer pricing groups and tax rules to wholesale WooCommerce orders.
- Product choices, variations, quantities, and customization requirements.
- Which active retail products should appear in the approved wholesale customer preview, and which prices the preview should show. It currently shows active products of either type at base price.
- How the recurring seasonal schedule setting should roll dates forward. Current status switching uses the stored dates.
- Whether the availability rules apply to delivery only, pickup only, or both; scheduling, lead times, and order cutoffs.
- Whether holidays that fall on a weekend should also close an observed weekday. The current holiday selector uses the holiday’s actual calendar date.
- Availability holiday checkboxes now close standing-order delivery dates, calendars, cutoff calculations and fulfillment. Product weekdays and bakery-wide `closed_weekdays` and `blocked_dates` still need a decision on how they apply to customer ordering and standing schedules.
- Payment requirements and order confirmation behavior.
- What label and behavior should the third side-cart action have? Jessie to define both before it is shown.
- Staff permissions, order management, and notifications.
- Supported WordPress and PHP versions, and the active theme or other required plugins.

These are open questions, not approved features. Start by confirming the smallest useful ordering workflow.

## Standing Orders design

The supplied mockups define the customer layout. The existing dashboard sidebar, account header, pastry artwork, card styles, and quantity controls provide the visual foundation. Pending orders, sample holidays, product quantities, and prices in the mockups are illustrative.

| Screen | Design |
| --- | --- |
| Standing Orders | Show the closure alert above a responsive grid of recurring schedules. Each card shows per-weekday quantities, estimates, status, and the next delivery and editable date. New and edited schedules go into an approval queue. |
| Schedule drawer | Edit the name, days, and per-day quantities in a right-side drawer with a catalog picker, changed-cell highlights, and a change summary. Keep the form usable without JavaScript. |
| Upcoming deliveries | Group occurrences by week. Provide All, Needs attention, Adjusted, and Skipped filters. Edit one occurrence inline and show cutoff, locked status, or closure actions where applicable. A requested move is routed to staff for review. |
| Delivery Calendar | Render Month and Agenda views from the same occurrence query. A day link opens details and actions for that date. Use labeled delivery pills, dashed pending entries, hatched closures, adjusted markers, and cutoff markers. |
| Management | Review pending requests alongside the current schedule, handle closure messages, and see production quantities by delivery date. |

Scheduling settings are available in the bakery workspace under **Standing Orders → Settings & closures**. The placeholders are Tue–Sat delivery, a cutoff one calendar day before delivery at 14:00 in the site timezone, an earlier cutoff when it falls on a closure, and an eight-week calendar horizon. Manual standing-order closures accept inclusive date ranges. Checked Availability holidays recur on their actual calendar dates and appear as read-only closures in the manager views. Manual closures take label precedence when dates overlap. The cutoff is locked at the stated time. Whether to include `closed_weekdays`, `blocked_dates`, or observed-holiday shifting remains open for Jessie.

Phase 2 adds the private `bo_standing_order` post type. Managers can see the filtered record list in the Standing Orders management page. The generic editor and public and REST routes are disabled. The model uses the following metadata:

| Fields | Stored values |
| --- | --- |
| `_bo_customer_id`, `_bo_status` | The owner's WordPress user ID and lifecycle status (pending, active, paused, rejected, ended). |
| `_bo_order_type` | Daily or Weekly. Existing schedules without a saved type use Daily and keep their delivery days. |
| `_bo_weekdays`, `_bo_items` | Selected weekdays and product IDs mapped to per-weekday integer quantities. The schedule validator checks allowed weekdays, wholesale product type, product availability, and selling increments. |
| `_bo_start_date`, `_bo_end_date` | Inclusive site-local dates in `Y-m-d` format, with an optional end date. |
| `_bo_pending_changes` | Proposed name, weekdays, and items, with `submitted_at` and `submitted_by`. The delivery query uses the current schedule. |
| `_bo_overrides` | Site-local dates mapped to a skip, replacement quantities, or a closure action (`skip`, `move_request`, or `ask`), with optional note and update attribution. |
| `_bo_history` | Customer action, initial approval, and closure follow-up audit history. Keep pause/resume events for cutoff-time projections, plus up to 50 other recent actions. |
| `_bo_schedule_reviews`, `_bo_activated_at`, `_bo_approved_start_date` | Approved schedule versions and their effective dates, the timestamp of initial approval, and the chosen first date. The original requested date and schedule remain available as the baseline. |

The shared `bakery_ordering_get_deliveries()` query returns date-ordered occurrences over an inclusive range. It requires an approved owner making the request or a manager querying that approved customer's records. It marks pending schedules as previews, retains skipped rows for filtering, and keeps requested moves on the original closed date for staff review. It returns site-local cutoffs, lock and closure flags, effective quantities, and estimates based on the customer’s current group price with catalog base price as the fallback. If a saved line no longer passes catalog validation, the occurrence remains visible with the affected product IDs flagged for review. A missing price or invalid line leaves the estimate unavailable. Customer views use the visible-weeks setting to choose the range they request.

Phase 3 adds authenticated POST actions at `admin-post.php`. Pause and resume already use the status at the current cutoff, reconstructed from the audit history. A later scheduling-policy or closure edit can recalculate that cutoff. Keep the future delivery-lock event in an idempotent process so opening a calendar cannot trigger fulfillment.

| Actions | Form contract |
| --- | --- |
| All actions | Use the `bakery_ordering_standing_order_` action prefix and a nonce for the full action name. After authentication, authorization and validation results redirect to the customer dashboard with `bo_standing_notice`. All actions except request require an owned `order_id`. |
| `request`, `edit` | Submit `name`, `weekdays[]`, and `items[product_id][weekday]`. Request also takes `start_date` on or after the current site-local date. A request creates a pending record and emails the site administrator. An edit saves a proposed revision for review and leaves the current schedule in effect. |
| `pause`, `resume` | Change the schedule status immediately for deliveries that can still be adjusted. |
| `skip_next`, `skip`, `adjust`, `undo_override` | Submit `date` in local `Y-m-d` format. Skip next checks that the displayed date is still the next editable, open delivery in the configured customer window. Adjustment sends the full replacement `items[product_id]` map using products scheduled for that date. |
| `resolve_closure` | Submit `date`, `closure_action` (skip, move_request, ask), and `note` (required for ask). A move request records the previous open date computed from the standing-order closures and emails the site administrator. It does not move the delivery. Closure actions and undo use the same server-side cutoff check as other date-specific changes. |

A date-specific override holds one outcome. Saving a new outcome replaces an earlier override, and undo returns the delivery to the standing schedule or to the unresolved closure. The customer screens display notices and pass the displayed delivery date with each action.

Phase 4 adds the customer overview and schedule editor, weekly Upcoming Deliveries with filters and inline adjustments, and the Month/Agenda calendar with a linked day panel. The views use existing customer actions and show their results on return. Needs attention includes unresolved closures and open deliveries whose cutoff is within 24 hours; this affects display only. Schedule forms, delivery actions, filters, and calendar day links work without JavaScript. Without JavaScript, the catalog picker reloads the editor to add rows before quantities are entered. The mockup's pending-request withdrawal has no Phase 3 handler and remains an open workflow decision.

Phase D adds the dated standing-order review workflow. The approval queue compares current and requested quantities and defaults the start date to the next unlocked delivery affected by either schedule. Rejection requires a customer note. Both decisions email the customer. An initial approval keeps the requested start date and stores the manager's chosen start separately. A delivery uses the latest applicable effective date and a revision approved strictly before its cutoff. When two revisions share an effective date, the later review takes precedence. Earlier approvals without an effective date retain their original cutoff behavior. A saved one-off override still applies when the date remains on the approved schedule. Changing cutoff settings can recalculate which schedule version applies.

Marking a closure request as handled requires a customer reply. The reply is saved with the request and emailed. The delivery stays on its original date. The date report lists pending, skipped, closed, and product-review rows separately from the quantities included in production totals. All management actions require the manager capability and an action-specific nonce. Production totals are for planning. WordPress Admin provides only the bakery workspace launcher. Standing-order settings, approvals, closure requests, daily production totals, and fulfillment controls live in the workspace.

### WooCommerce fulfillment

- An hourly WP-Cron job and a manager-only manual run process eligible locked occurrences for approved customers, starting from the first run’s local date. The worker catches up on missed work since that date. Pending, skipped, closed, and empty deliveries are excluded. Invalid products, missing wholesale links, and missing prices appear in the retry list.
- Fulfillment creates unpaid orders in **Standing fulfillment** status using the locked occurrence quantities and the customer’s catalog group price, falling back to base price. Order totals are for production and exclude tax and shipping calculation. The plugin does not charge customers, reduce retail stock, or create invoices.
- The WooCommerce order and its date-to-order link commit together under the customer mutation lock. A deterministic WooCommerce key supports link recovery, and an already-linked delivery is not recreated if the WooCommerce order is removed. Failures remain visible under **Standing Orders → Fulfillment**. **Deliveries by date** displays linked WooCommerce order numbers.
- Review later closure or cutoff changes against already-created orders. Schedule changes do not cancel or regenerate orders that have already been created.

### Upcoming work: standing-order invoicing

Deferred for now. Add invoicing for WooCommerce standing-order deliveries in the front-end Bakery Ordering workspace. Make retries safe so they cannot create duplicate invoices. Verify the flow in Local, including a repeated request and a retry after an interrupted attempt.

### Standing order billing and delivery shortages

Billing frequency is a separate preference from delivery frequency. Weekly is preselected and requires a billing day. Daily billing requests take effect through management approval. Existing schedules have no assigned billing day until one is selected.

Customers can report the quantity received for a linked delivery on or after its delivery date. Reports await manager review. The correction function records the manager’s decision for that delivery and calculates the billable line amount from the locked WooCommerce quantity and price. Manager correction screens and invoice generation are deferred. The weekly billing integration still needs a billing period boundary, a policy for corrections received after invoicing, and existing account billing day assignments.

### Daily and weekly standing orders

New requests require an order type. Daily orders can use one or more delivery days enabled in Settings & closures. Weekly orders use one enabled delivery day. The catalog picker adds products in bulk by name, SKU, or category. Select all applies to matching products, and manually checked selections carry across filters.

Standing orders may be submitted or approved with no products. They remain saved but do not generate delivery occurrences until products are added. In the customer editor, **Clear all quantities** keeps the product rows at zero, while **Remove all products** removes the rows from the proposed schedule.

Weekly orders currently use the existing delivery cutoff. The separate weekly ordering day and submission deadline need bakery settings once those rules are confirmed.

### Standing Orders decisions pending

- Confirm delivery days, closure dates, whether catalog-wide closures apply, and what counts as an open day for cutoff shifts.
- Confirm lead times, cutoff rules (including whether daily and weekly schedules differ), the customer calendar horizon, and the handling of late requests.
- Confirm which actions require approval, when approved changes and pauses take effect, and how staff handle closure move requests.
- Confirm start/end date behavior, multi-week vacation skips, and caps on one-off adjustments.
- Confirm whether customers see estimated prices and how their pricing groups apply.
- Confirm delivery versus pickup, staff roles, and tax, payment, and invoicing for the WooCommerce production orders.

### Manager workspace decisions pending

- Decide when to offer refunds, credits, or re-delivery, who sets the amount, and how store credit should work.
- Set the customer problem reporting window, decide when a photo is required, and approve the wording for refunds and credits.
- Confirm staff roles for order management, standing-order approval, and refunds. The manager capability helpers currently require an administrator.
- Decide whether standing deliveries require manual confirmation and whether managers should edit standing orders on a customer's behalf.
- Confirm how staff should handle closures, including orders already linked to WooCommerce, and whether customers need different cutoffs.
- Confirm the date source for one-off orders and the contents and grouping of production and delivery printouts.

Today uses the standing-order visibility setting for deliveries with no closure response. It also shows saved move requests and customer messages until they are handled, including older requests. Each source and date appears once in the attention count. WooCommerce orders enter the delivery summary when they have an explicit delivery date. Orders generated by standing fulfillment are represented by the standing occurrence. The Phase C queue uses New and In review reports for the Problems & Refunds attention count.

### Incoming Orders

Phase B combines wholesale WooCommerce orders and standing delivery occurrences in the administrator workspace. It shows upcoming dated deliveries soonest first and older dated deliveries newest first. Undated WooCommerce orders use their creation time for ordering within that group. The standing projection defaults to today through the configured visibility horizon. Delivery date filters use the saved WooCommerce delivery date or the standing occurrence date. Linked WooCommerce fulfillment orders appear with their standing occurrence, with their saved items and WooCommerce state shown in the detail view.

WooCommerce fulfillment is stored in order meta `_bo_fulfillment_status` and defaults to New. Standing fulfillment is stored in standing order meta `_bo_delivery_status`, keyed by site-local delivery date, and defaults to Confirmed. The current flow advances from New through Confirmed, In production, and Delivered. Flagging requires a reason and a second action to submit. A manager can return a flagged order to Confirmed. These changes leave the WooCommerce order status alone. The audit trail uses private WooCommerce order notes or standing-order history, respectively.

### Problems and Refunds

Customers can report problems from their wholesale order history, past standing deliveries, and the WooCommerce My Account order view. An approved wholesale customer can submit one open report per owned source. For one-off orders without a saved delivery date, report availability and the reporting window use the site-local order creation date. The reporting window starts with no time limit, photos start optional, and customer wording starts blank. The settings are placeholders under **Settings → Problem report settings**. Existing standing shortage records and billing adjustments remain visible. New problem reports do not change billable quantities.

`bo_issue_report` keeps an exact `_bo_issue_source` key and a private `_bo_issue` record with the customer, source, item quantities, preferred outcome, evidence filename, status, history and resolution. The three reporting fields are stored in `bakery_ordering_standing_order_settings`. Resolution confirmation uses a short-lived, manager-bound transient. Reports written by managers may contain a note in place of item quantities.

Photos use a private upload directory outside the document root and an authenticated owner-or-manager endpoint. The photo directories need to be included with the site's private backups. Tax-exemption certificate storage remains a separate launch blocker.

A manual WooCommerce refund records the manager's confirmed amount. Gateway refunds require a supported payment method and explicit confirmation. A confirmation combines all refund decisions into one WooCommerce refund. Matching amounts can be allocated to the affected quantities on the original lines, including partial quantities. Custom amounts may be recorded without line allocation. Refunds never restock automatically. An uncertain gateway outcome stays in review and blocks another payment through the report. The manager can reconcile an existing WooCommerce refund record from the report. Confirm the bakery's operational procedure for gateway failures without a matching WooCommerce refund. A standing-delivery refund is record-only. Credit records an amount for staff and does not create a store balance. Managers resolve all reported items together, and re-deliveries appear in Production & Deliveries grouped by date. Closed dates show a warning at confirmation and are excluded from production totals. Managers can resolve selected items across multiple visits. Reports show Partially handled until all items have decisions. Whether to block re-delivery on closed dates remains open.

### Manager standing-order edits and customer view

Administrators can open the customer workspace from an approved profile with **Use as customer**. That workspace uses the selected account’s pricing and saved records, and customer submissions follow the usual customer workflow. The selection applies to Bakery Ordering customer routes in the administrator’s current login session. **Return to Manager** clears the selection and reopens the customer profile.

The customer view shows standing orders, upcoming deliveries, open problems, and review history. Administrators can edit an active or paused schedule or pause an active order on the customer's behalf. The edit or pause takes effect for open cutoffs, attributes the change to the manager and customer, and emails the customer. A later approved schedule keeps its effective date. A customer proposal already awaiting review remains in the queue. Whether managers should edit standing orders on a customer's behalf remains an open bakery policy decision.

### Production, deliveries, and calendar

Production and the manager calendar use the same set of dated delivery rows. The plan includes approved standing occurrences, their one-off adjustments, dated wholesale WooCommerce orders, and scheduled problem-report re-deliveries. When a standing occurrence has a linked WooCommerce fulfillment order, its saved line quantities take precedence and it appears only once. The production summary includes quantities on open days, with pending, skipped, closed, invalid standing lines, and cancelled, failed, or refunded WooCommerce orders shown separately for review.

The calendar shows a count of customers with scheduled deliveries and a dozen total. Individually sold items contribute at 12 per dozen, and other units are displayed on the day panel. Production sheets list totals by product and selling unit. Delivery sheets start each customer on a new page, with guest orders kept separate when no customer account is available. Final delivery-sheet fields, including routing and address information, still need confirmation.

Calendar closure changes use the existing standing-order closures option. Before an add or edit, the preview counts unresolved deliveries on dates that would newly close. Confirming checks the closure list and recomputes the affected deliveries before writing. When the affected deliveries change, the calendar presents a new confirmation. The preview covers delivery dates in the closure range. Indirect changes to cutoffs on other dates still follow the existing cutoff policy. Removal requires confirmation. Saving a closure leaves delivery records in place for follow-up.

### Manager Settings and reference layouts

Settings brings the three problem-report placeholders together with the delivery schedule and closures. The read-only **Who can do what** section reflects the existing administrator checks. No manager role or refund authority is granted by the panel. The supplied reference screenshots guide the workspace layout and labels. Counts, prices, customer names, dates, and photos come from saved records. The customer report still accepts a different problem for each item, and the manager drawer retains the existing confirmation steps for resolutions.

### Closure resolution

Managers can cancel or move a closed-day standing delivery, send a notice without resolving it, and reschedule or cancel a one-off WooCommerce order. Moving a standing delivery retains the source quantities and combines them with the target delivery. A linked WooCommerce order is never automatically refunded. Review linked payments through WooCommerce or Problems & Refunds.

Open questions remain about whether moving a standing delivery to an earlier open day should override product weekday restrictions, and whether the Calendar/Closures screen should offer “Cancel & notify all affected customers for this closure.”

### Customer dashboard updates

Managers can publish a message from Today to the Bakery Updates feed of all currently approved wholesale customers. These in-app updates carry the Bakery Manager Announcement badge and record the manager ID. Publishing does not send email.

### Direct messages

Each approved wholesale customer has one private conversation with the bakery. Managers can open or start conversations from Messages. Customers can access only their own thread. Both sides can send from the full view or floating messenger. Messages use in-app unread counts and polling. The send cue plays when a valid submission starts, and the incoming chime plays after the user interacts with the visible workspace. Full-page forms also work without JavaScript.

The messenger pauses polling while the page is hidden or a workspace drawer is open. Browser tabs coordinate popup notifications through local storage. A customer preview can use messaging only when the signed-in account has an approved wholesale profile.

Both message composers share a live typing indicator. Typing sends only status for an existing conversation. The status expires after eight seconds and the other side sees three dots with a screen-reader announcement. The open manager popup also shows dots on other recent conversations while viewing an existing thread. Visible conversations poll about every 2.8 seconds, with an eight-second idle interval.

Open messaging decisions remain.

- Should unread chat messages trigger an email notification, and after how long?
- Which staff roles can answer messages, and should there be business hours or auto-replies?
- Should customers be able to attach photos or link a chat message to a specific order?
- What is the message retention and archiving policy?
- Should users be able to turn off typing indicators?

New announcements require a title of up to 120 characters. The title appears in the customer’s Bakery Updates feed and in manager activity.

Customers can confirm deletion of individual updates from their own feed. Deleting an update leaves the underlying order or announcement intact and retains its source key to prevent duplicate delivery on retry.

Approved wholesale customers can see live delivery conflicts and read private bakery updates about report resolutions, standing order decisions, and manager closure actions. Closure conflicts are recalculated from scheduled deliveries. Saved updates are independent of email success, and the dashboard badge combines unresolved conflicts with unread updates.

Open questions for Jessie include whether to notify customers about wholesale account approval status changes, internal WooCommerce fulfillment status changes, or a newly added closure before a manager acts.

Open messaging design question: should staff manage customer logos and location tags? The popup uses available local avatar attachments and derives initials and location labels when needed.

### Message attachments

Messages accept PNG, JPEG, WebP, GIF, and PDF files. Defaults are three files per message and 10 MB per file, capped by the WordPress upload limit. Files use the plugin's outside-web-root private storage and authenticated download endpoint. They are excluded from the public Media Library.

Confirm the permanent file types, upload limits, and attachment retention and cleanup policy.

Senders can delete their own messages from both sides of a conversation. Deleted messages leave a placeholder, and quoted replies to them show “Message deleted.” This action removes access to attachments through chat. Permanent storage retention and cleanup remain open.

Deleting a message sent by someone else hides it only for the account that chose Delete. The confirmation distinguishes this from deleting a message for everyone.

Senders can right-click their own sent text and choose **Edit** in either Messages view. Editing uses the reply box and restores any unsent draft, queued attachments, and quoted reply when the sender saves or cancels. The edited message and its quoted excerpts update for both sides. The conversation shows an Edited label, and the original send time, receipts, and attachments stay with the message.

### Weekly Order Sheet

Weekly sheets use a separate private record keyed to the Monday of the configured delivery week. The actual delivery date shifts forward across bakery closures. The late fee deadline, when configured, is the first occurrence of the configured weekday and time after the cutoff. The manager confirmation action creates the WooCommerce production order. Pending weekly sheets remain visible in planning and excluded from bake totals. Move and decline decisions appear in Bakery Updates.

The customer dashboard links to the Weekly Order Sheet. Customers can review the preloaded quantities, add eligible products, clear and restore quantities, and see the total before submitting. After the cutoff, the next delivery cycle is selected by default when available. Each choice uses the products eligible on its actual delivery date.

Decide how to repair a submitted sheet whose products become unavailable between submission and confirmation. The manager currently sees those lines for review and can move or decline the sheet.

Customers can edit a submitted Weekly Order Sheet or a pending late request until bakery confirmation or the start of its scheduled delivery day. Edits keep the saved delivery date and fee terms and update the original order.

### Packing and shortages

Production & Deliveries provides separate packing lists with checkboxes, ordered quantities, actual packed quantities, and notes for the bakery manager. The packer can fill the fields before printing or write on the printed sheet. Packing entries are a handoff to the manager and do not update the order. Confirm how managers should record the final billable amounts after packing, whether customers should pay on Tuesday or Wednesday of the delivery week, and how to handle shortages when payment has already been collected.

The Print packing lists action opens a manager-only, print-ready PDF generated for the selected delivery date. The separate Fill in packing lists view remains available for typing quantities and notes before printing.

### Manager calendar date changes

Managers can drag an eligible delivery to an open date. Dropping saves the change immediately and treats the manager’s action as confirmation that the customer approved the date. The customer receives a confirmation in Bakery Updates when a linked account exists. Standing deliveries must remain before their cutoff and cannot move onto another occurrence of the same schedule. Submitted weekly sheets can move before confirmation and retain their approval status. Confirmed weekly sheets and ready linked fulfillment orders also move their saved WooCommerce delivery date. Orders in production and problem-report re-deliveries are excluded from calendar dragging. Overflow dates link to their respective month.
