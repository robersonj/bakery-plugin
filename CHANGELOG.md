# Changelog

All notable changes to the Bakery Ordering plugin are listed here, newest first.

This file follows the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format, and the plugin uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html). While the version starts with 0, the plugin is still in early development and any part of it may change.

## [Unreleased]

> **Status (Dec 18, 2026):** This section covers everything after 0.1.0 (commit [`8a98eee`](https://github.com/robersonj/bakery-plugin/commit/8a98eee), Nov 16, 2026) through [`4e5220b`](https://github.com/robersonj/bakery-plugin/commit/4e5220b) ("Harden security, reliability, and UI/UX across messaging, profiles, and controls", Thursday, Dec 17, 2026, 8:08 PM ET). All of these changes, including the six commits made on Dec 17 after `73f4656`, are now on GitHub on the `main` branch. The plugin header still says **0.1.0**. Customers can't pay through checkout yet.

**Why these changes:** The goal for Bakery Ordering is extreme simplicity: bakery and coffee shop staff who aren't technical should be able to use it with almost no training. So each person sees only what applies to them, the screens use plain labels, and routine jobs, like turning seasonal products on and off or creating each day's production orders, happen on their own.

### Added

#### Wholesale customers

- **Wholesale customer applications.** A new "Apply for Wholesale Account" page lets a business apply online. It asks for a business name (optional), contact name, phone (optional), and email. The applicant gets an account and an email to set their password.
- **Customer management.** A Customers area in the bakery workspace lets you search and filter customers, open their profiles, and approve, decline, suspend, or return them to pending. Approved customers get wholesale access.
- **Add Customer.** You can add and approve a wholesale customer yourself, without waiting for them to apply.
- **Customer pricing and tax settings.** You can put each customer in a pricing group and mark them as taxable or tax-exempt. You can also attach their tax-exemption certificate as a PDF, JPG, or PNG. (Certificates are now stored privately. See Security below.)
- **Customer history.** Every customer profile keeps a record of changes, showing who made each change and when. Profiles have separate tabs for profile activity and order history. Order history now shows real saved orders and deliveries. The "latest order" preview in the customer list still shows sample content.
- **Customer cards.** The customer list shows each customer on a card with their contact details, plus a live search that updates as you type.
- **Choose how a customer's name appears.** When you add or edit a customer, you choose whether WordPress shows their contact name or their business name. That name appears in the Name column of the WordPress Users list, and the choice is recorded in the customer's history.
- **Wholesale-only access.** The customer dashboard, catalog, product cards, and cart open only for customers with an approved wholesale profile and the Wholesale Customer permission. Pending, declined, suspended, and retail accounts see a message about their account status instead.

#### Products and catalog

- **Import products from QuickBooks.** Choose **Import** in the catalog to upload a product list exported from QuickBooks Online. **Preview only** is checked to start, so you can review the results first and even fix product names and base prices before saving anything. Products are sorted into the bakery's seven categories (Donuts, Muffins, Pastries, Cookies & Bars, Bread & Bagels, Breakfast & Sandwiches, and Deli) by their QuickBooks item number, with a name-based backup. Any product that can't be matched is marked "needs category." New imports start as Wholesale and taxable. Re-importing updates products you've already imported, so you won't get duplicates. A few items are always skipped: Icing, Cream Cheese Icing, Pumpkin Bars Regular, and Chai Mix.
- **Fix categories on products you already imported.** A preview-first button re-sorts existing imported products into the right categories.
- **Taxable checkbox.** Each product can be marked taxable or not. Imported products also show a read-only panel with their QuickBooks details.
- **Active and inactive products.** You can switch a product to inactive and back to active. Inactive products sit in their own section below your active products.
- **Seasonal products turn on and off automatically.** A product with a future start date stays inactive until that date arrives, and it becomes inactive once its end date passes. This happens when you save the product and again every hour.
- **Catalog search, filter, and sort.** Filter by category, search by name or SKU, and sort A–Z or by most recently added. A "Clear filters" button resets everything. Customer product cards show the SKU when there is one.
- **More packaging details.** Each product can have a "Quantity included" (for example, 20 pieces in a pan) and a "Packaged by" unit, kept separate from how it's sold. Product cards spell this out, such as "Packaged in pan of 20."
- **Quicker editing from the catalog.** Change a product's dates or category, or add a category, right from its card. A small calendar button on every product card opens the date editor, and products with an end date show it on the card. An "Add Product" card and a "Clear Dates" button are included.
- **Bulk Edit.** Edit many products at once in one window: photo, name, price, category, selling unit, order increment, quantity included, and packaging. You can add a new category, selling unit, or packaging type without leaving the window, select products to delete them, and you'll be asked before unsaved changes are thrown away.
- **Retail or wholesale product type.** Each product can be marked as Retail or Wholesale.
- **WooCommerce product syncing.** Saving a bakery product creates or updates a matching WooCommerce product with the name, description, price, SKU, photo, categories, and Retail/Wholesale type.

#### Customer catalog and cart

- **Customer view of the catalog.** A "View as: Admin / Customer" switch lets you see the shop the way a customer would. Customers can browse active products, choose a quantity, and add items to the cart or a standing-order draft.
- **Side cart.** The cart slides out from the side. It has + and – buttons that follow each product's order increment, line totals, a trash button for each item, and a Clear Cart button that asks before emptying the cart. Each item shows a small photo, or the product's first letter if there's no photo. The estimated subtotal stays pinned at the bottom. The **View Cart** and **Checkout** buttons are shown but turned off for now. The cart is still saved only in the browser you're using.

#### Standing orders for customers

- **Request a standing order.** Approved customers can set up a recurring order as **Daily** (one or more of the bakery's delivery days) or **Weekly** (one delivery day). New orders and changes go to the bakery for approval. Until a change is approved, the current schedule stays in place.
- **Easy product picker.** Search by name or SKU, filter by category, and check off many products at once, including "Select all." Customers pick the order type first, then the picker unlocks.
- **Roomier order editor.** The editor opens as a large window with room for product names. Quantities can be typed in before choosing days, and the total counts only the days chosen. Buttons clear all quantities or remove all products, and each row has a trash button. An order with no products can be saved, but it won't schedule any deliveries.
- **Permanent or this-week-only changes.** When editing, customers choose whether a change is permanent (which needs approval) or applies just to this week's deliveries. Order cards summarize pending permanent changes and upcoming temporary adjustments.
- **Managing deliveries.** Customers can pause and resume an order, skip the next delivery, skip or adjust a single delivery, and undo. Upcoming deliveries are grouped by week with filters, each order card has week arrows, and a Month/Agenda calendar shows every delivery.
- **Bakery closures.** If the bakery is closed on a delivery day, customers can skip that delivery, ask to move it, or send the bakery a question.
- **Billing preference.** Customers choose weekly billing (the default, with a billing day) or daily billing, which needs approval.
- **Shortage reports.** Customers can report receiving less than they ordered, and the bakery reviews it.

#### Standing orders for the bakery

- **Settings & closures.** Set delivery days and closures, single days or date ranges. The starting values are placeholders: Tuesday to Saturday delivery, an order cutoff at 2:00 PM the day before delivery (in the site's time zone, and earlier when a closure falls in between), and an eight-week calendar.
- **Approvals.** Each request shows the current schedule next to the requested one, with a plain-language summary and a proposed start date. Rejecting a request requires a note. Either way, the customer gets an email.
- **Customer records.** See each customer's standing orders, deliveries, open problems, and history. Managers can make changes right away and pause deliveries that haven't been locked yet.
- **Closure follow-up.** Reply to customers' closure requests from the workspace.
- **Automatic production orders.** Every hour, or when a manager clicks a button, each delivery that has passed its cutoff becomes an **unpaid** WooCommerce order in a "Standing fulfillment" status, using the customer's quantities and price. It doesn't charge the customer, calculate tax or shipping, reduce stock, or create an invoice. It starts from the date it first runs and doesn't go back to earlier deliveries. Any that fail are listed under **Fulfillment** so they can be retried.

#### Manager workspace

- **Today.** A home screen with things that need attention, today's deliveries, and recent standing-order activity.
- **Incoming Orders.** Wholesale WooCommerce orders and standing deliveries in one list, with search, filters, details, and a print view. Orders move through New → Confirmed → In production → Delivered, and they can be flagged with a reason. These steps don't change the WooCommerce order status.
- **Problems & Refunds.** Customers can report a problem from their order history, a past standing delivery, or their WooCommerce account page, with an optional photo. Photos are stored privately, so only that customer and bakery managers can see them. The bakery reviews each report and chooses a refund, credit, re-delivery, decline, or "Mark as handled," confirming before anything is saved. The customer gets an email. Re-deliveries show up in Production & Deliveries.
- **Production & Deliveries.** Pick any of the next seven days to see totals by selling unit and deliveries grouped by customer. You can print a production sheet and delivery sheets, with each customer on their own page.
- **Calendar.** A month view with cutoff markers. You can add, edit, or remove closures. Before saving, it shows how many deliveries would be affected and asks you to confirm.
- **Settings.** A read-only "Who can do what" panel, plus editable settings for how long customers have to report a problem, whether a photo is required, and your refund and credit wording. These start as placeholders: no time limit, photos optional, and blank wording.

#### Setup

- **Setup on activation.** Turning the plugin on creates the Wholesale Customer role and starts the hourly jobs. Turning it off stops those jobs.

#### Customer dashboard and Bakery Updates (added Dec 17)

- **Live customer dashboard.** The customer dashboard now shows the customer's own standing orders, upcoming deliveries, closure conflicts, and counts of pending requests and problem reports, instead of sample content. It keeps the familiar card layout: Next Delivery, Upcoming Deliveries, and Quick Actions.
- **Bakery Updates.** Each approved wholesale customer has a private Bakery Updates feed on their dashboard. It shows updates about problem resolutions, standing order decisions, and closure notices, cancellations, and moves. It also shows when a wholesale product becomes available or unavailable. Customers can mark one update, or all updates, as read. The feed is split into unread and past updates, and past updates can be browsed ten at a time.
- **Delete updates.** Customers can delete individual updates from their own feed after confirming in a centered dialog. Deleting an update doesn't change the order or announcement it came from, and a deleted update won't come back.
- **Bakery Manager Announcements.** On the Today screen, managers can choose **Make Announcement** and send a titled message to the Bakery Updates feed of every currently approved wholesale customer. Announcements appear in the app only. They don't send email.
- **Recent Activity on Today.** The Today screen's recent activity now also includes product edits, products turning on or off (including scheduled changes), announcements, and WooCommerce fulfillment and closure actions, along with standing-order, problem-report, and customer-profile history.

#### Closures and holidays (added Dec 17)

- **Availability holidays close standing-order dates.** Holidays checked in the catalog's Availability settings now count as closures for standing orders. They close those delivery dates, move cutoffs earlier when a closure falls in between, and keep those deliveries out of automatic production orders and production totals. These holidays show as read-only closures in the manager views.
- **Manager closure resolution.** When a delivery falls on a closed day, managers can cancel it, move it to another date, or send the customer a notice without changing it. They can also approve or decline customers' requests to move a delivery, and reschedule or cancel a one-off WooCommerce order. Moving a standing delivery keeps its quantities and combines them with any delivery already planned for the new date. Linked WooCommerce payments are never refunded automatically and need a separate review.
- **Closure cards.** The manager closure list is now a set of cards that highlight customer requests. Managers can open the confirmation forms for moves, cancellations, and request approvals right on each card.
- **Customer closure requests.** When the bakery is closed on one of their delivery days, customers see a closure review panel on their dashboard. For each affected delivery, they can ask to cancel it or suggest an open date. A manager reviews the request before anything changes.

#### Problems and refunds, item by item (added Dec 17)

- **Decisions for each item.** Managers can decide on each reported item separately, and confirm all of their decisions at once. All refund decisions in one confirmation become a single WooCommerce refund, and refund amounts can be matched to the affected quantities on the original order, including partial quantities. Items that are already resolved keep their decision and can't be refunded again through the same report.
- **Re-deliveries grouped by date.** Re-deliveries are planned by date and appear in Production & Deliveries as soon as their item is handled. If a re-delivery date is a closed day, a warning appears before confirming. The re-delivery is then flagged and left out of production totals.
- **"Partially handled" status.** A report shows "Partially handled" until every item has a decision.

#### Use as customer and deleting customers (added Dec 17)

- **Use as customer.** On an approved wholesale customer's profile, an administrator can choose **Use as customer** to see the customer workspace the way that account does, using its pricing and saved records. This lasts for the administrator's current login session, and **Return to Manager** ends it and goes back to the customer's profile. Anything submitted while using it, such as a standing order request, is a real change for that account and can trigger the usual notifications, so use a dedicated test account for practice.
- **Delete customer confirmation.** Deleting a customer now opens a confirmation dialog that names the customer, with Cancel selected first.

#### Messages between the bakery and customers (added Dec 17)

- **Private conversations.** Each approved wholesale customer has one private conversation with the bakery. Managers have a **Messages** page below Calendar in the side menu, with a searchable list of customers and conversations. Customers have their own Messages page and can see only their own conversation.
- **Floating messenger.** A round button opens a small chat window on top of the workspace. Managers get a rail of customer pictures to switch between conversations, with initials when there's no picture and location tags for customers with matching initials. New messages appear without reloading the page.
- **Attachments.** Messages can include PNG, JPEG, WebP, GIF, or PDF files, chosen, pasted, or dragged in. By default, up to three files per message and 10 MB per file are allowed, or less if WordPress allows smaller uploads. Files are kept in private storage outside the public website and can be opened only by that customer and bakery managers. Large new photos get a smaller preview image.
- **Emoji, reactions, and replies.** A picker offers 195 searchable emoji. Each person can add one reaction to a message, and reactions show as small badges with counts. Replies quote the earlier message.
- **Deleting and editing.** Senders can delete their own messages for everyone, which leaves a "Message deleted" note. Deleting someone else's message hides it only for the person who did it. Senders can also edit their own sent text messages. Edited messages show an "Edited" label and keep their original send time.
- **Read receipts and typing.** Managers see "Sent" or "Read by customer" on their messages. While the other person is typing, three dots appear.
- **Everyday touches.** Press Enter to send and Shift+Enter for a new line. A soft sound plays when you send a message, and a chime plays when one arrives. The full Messages page also works without JavaScript.

### Changed

- **Saving a product needs WooCommerce.** WooCommerce has to be installed and active, or the product won't save and you'll see an error.
- **Wholesale products are hidden from the public shop.** Active wholesale products are copied to WooCommerce as private products. They don't appear in the shop, search, or category pages, and their direct web addresses show "not found" for everyone except store administrators and shop managers. Inactive products are saved as drafts. Retail products keep their normal shop visibility.
- **Wholesale products are kept out of the retail cart.** A purchase rule blocks them from regular retail checkout.
- **Wholesale and retail items can't share a cart (added Dec 17).** The WooCommerce cart now refuses to add a wholesale item when it already holds retail items, and the other way around. If a cart ends up with both, or holds wholesale items for an account without active wholesale access (and isn't a store manager), the cart and checkout pages show an error asking to remove items before continuing. These checks work on both the classic WooCommerce cart and checkout and WooCommerce's newer block-based cart and checkout. This doesn't connect the bakery's side cart to checkout. See Known issues.
- **Opening the catalog no longer changes anything.** Seasonal dates used to be applied whenever the catalog loaded. Now they're applied on save and every hour, and opening the catalog only shows products.
- **QuickBooks import skips duplicate item numbers.** If an item number is already used by a different product, that row is skipped and the reason is shown. The import used to add a suffix to make it unique. The Category column in the QuickBooks file is ignored, and the bakery's category rules are used instead.
- **One menu item in WordPress.** The WordPress admin menu now has a single **Open Bakery Ordering** launcher. Products, customers, standing orders, and their settings all live in the bakery workspace's side menu.
- **Administrators only, for now.** Catalog management and all manager screens require a WordPress Administrator. There's no separate manager role yet.
- **Uninstalling keeps your data.** Removing the plugin keeps customer accounts, approvals, roles, and product information.
- **Updating an existing site.** After installing this version over one that's already turned on, open the Bakery Ordering launcher once so existing products pick up the new WooCommerce settings.
- The side cart no longer has a separate standing-order tab. The catalog's standing-order button still saves a draft in the browser.
- The "Add Product" card is now first in the product grid. In Bulk Edit, products without a photo show their first letter instead of a croissant picture.
- The Dashboard and Product Catalog use the same side menu, with clearer icons for Products, Categories, and Pricing Groups.
- Product cards have a cleaner, more even layout that resizes to fit the screen, with the selling rule (for example, "Sold each · Ordered in multiples of 4") above the price.
- The project guides were updated: README, PROJECT, CUSTOMER-MANAGEMENT, DEVELOPMENT-LOG, and MAC-STUDIO-HANDOFF.

#### Changes added Dec 17

- **WooCommerce order storage.** The plugin now tells WooCommerce that it works with WooCommerce's newer order storage (called HPOS, or High-Performance Order Storage). The plugin reads and saves orders only through WooCommerce's standard order tools, so it works fully with HPOS. Compatibility with WooCommerce's newer block-based cart and checkout isn't formally declared yet, although the cart checks above work there.
- **Use as customer and WooCommerce carts.** Starting or ending **Use as customer** now clears the WooCommerce cart session in that browser without deleting or overwriting the customer's saved WooCommerce cart. While an administrator is using a customer's view, the plugin doesn't save WooCommerce cart changes, and the pages are marked so browsers and caches don't reuse them. Previewing as a customer can't read or change that customer's saved WooCommerce cart on the server.
- **Messages checks less often.** The messenger now checks for new messages about every 6 seconds while a chat is open and every 30 seconds when it's closed. It stops checking while the browser tab is hidden and checks once as soon as the tab is visible again.
- **Cleaner customer updates.** Each customer's saved Bakery Updates are limited to 150, keeping all unread updates first and then the newest read ones. Records of deleted updates older than 90 days are cleaned up. The customer dashboard now looks up at most 100 upcoming orders and 100 open problem reports at a time, which keeps it quick for customers with long histories.
- **Message controls.** Each message now has a small **···** ("More actions") button, which helps on phones and tablets. The delete choices are now clearly labeled **Delete for everyone** and **Hide for me**. A mute button in the messenger, the manager Messages page, and the customer Messages page turns message sounds off or on, and it remembers the choice across tabs.
- **Easier to see and use.** The outlines of buttons and form fields are darker, so they're easier to see (they meet the common 3:1 contrast guideline for controls). Cards, panels, and forms across the dashboard, catalog, manager tools, standing orders, cart, and Messages share the same subtle one-pixel outline.
- **Customer profile and delete dialog.** A layout problem with the subtitle on customer profiles is fixed. When JavaScript isn't available, the delete confirmation shown on the profile now opens as a pop-up dialog, and the page behind it can't scroll while it's open.
- **Re-delivery warning for whole orders.** When a whole order is being re-delivered on a closed date, the confirmation now shows the closed-date warning too.
- Incoming messages no longer pop open the floating messenger while you're on the Messages tab.
- Project guides updated: README, PROJECT, DEVELOPMENT-LOG, and MAC-STUDIO-HANDOFF.

### Fixed

- Saving a product with a photo could crash with a "Bad Gateway" error. Photos now save correctly.
- Adding a category from a product card didn't save. It works now.
- The Add Customer form and customer profile pages could show an error instead of loading. Both open normally now.
- The link for administrators to preview the customer view works now.
- Week arrows on standing order cards could show the wrong order's week. Fixed.
- Quantities could disappear from standing order cards for some weeks. They now always show.
- If changing a customer's display name failed, the page acted as though it had worked. It now shows the error. Changing the display name on an existing account no longer runs into a username check.

### Known issues

- **Checkout for wholesale customers is not connected yet.** The side cart's **View Cart** and **Checkout** buttons are still turned off and marked "Coming soon," and the project notes still list wholesale checkout, WooCommerce order integration, and applying pricing groups and tax rules at checkout as future work. On Dec 17, new checks were added to the WooCommerce cart: wholesale and retail items can't be in the same cart, and a cart with wholesale items can't continue if the account doesn't have active wholesale access (unless it's a store manager). These checks don't connect the bakery's side cart to WooCommerce checkout. The side cart is saved only in the browser and doesn't send items to WooCommerce checkout yet. Wholesale pricing groups and tax-exempt status aren't applied at checkout yet either.
- **Older tax-exemption certificates.** Certificates uploaded before Dec 17 may still be in the WordPress Media Library until they're replaced or removed, or the customer is deleted. There's no automatic move. See Security below.
- **Not built or decided yet.** Customer pricing groups and tax rules aren't applied to orders yet. Invoicing for standing orders is on hold. The customer catalog currently shows active products of both types at base price, and which products and prices wholesale customers should see is still undecided. Product weekdays, the bakery's weekly closed days, and specific closed dates from the catalog's Availability settings don't limit ordering yet, and it's still undecided how they should apply to customer ordering and standing schedules. The manager dashboard still shows a "Design preview · Sample account, dates, and orders" note, and the "latest order" preview in the customer list still shows sample content. Several settings are placeholders until the bakery decides on them.
- **Open messaging decisions.** Whether unread messages should send an email alert, and after how long. Which staff can answer messages, and whether there should be business hours or auto-replies. How long messages and attachments are kept. Whether people can turn off typing indicators. Whether staff should manage customer logos and location tags.
- **Other open questions.** Whether to block re-deliveries on closed dates. Whether moving a standing delivery to an earlier open day should override product weekday limits. Whether the closure screen should offer "Cancel & notify all affected customers." Whether customers should be notified about account approval changes, fulfillment status changes, or a new closure before a manager acts.

### Security

- **Tax-exemption certificates are now stored privately.** New certificate uploads (PDF, JPG, or PNG) are saved in private storage outside the public website, under a random file name, instead of the WordPress Media Library. They can be opened only through a download link that requires signing in, only by a bakery administrator or store manager or by the customer the certificate belongs to, and only with a security key tied to that customer. The file is sent as a download with extra browser safety settings. When a certificate is replaced or removed, or the customer is deleted, the old private file and any older Media Library copy are deleted.
- **Still to check before launch:** certificates uploaded before this change may still be in the Media Library, where anyone with the link could open them, until they're replaced or removed or the customer is deleted. Downloads of certificates aren't logged yet. The project notes at `4e5220b` still list certificate storage as a launch blocker. Until older files are checked, use only test files.
- **Message attachments and problem photos require signing in.** The links for opening message attachments and problem photos no longer respond to visitors who aren't signed in. Message attachment downloads also include extra browser safety settings. This is safe for all current workflows, because emails don't include direct download links. One small drawback: opening a copied download link while signed out shows a blank error page instead of sending the person to the sign-in page.
- **Deleted messages.** When a sender deletes a message for everyone, its attachments are now deleted from storage too.

## [0.1.0] - 2026-11-16

This is the first working version of the plugin. It's for staff only, and customers can't place orders yet.

### Added

- **Bakery Ordering menu and wholesale dashboard preview.** A Bakery Ordering menu now appears in WordPress, along with a sample wholesale dashboard. It shows a next delivery, standing order, upcoming deliveries, and quick actions. Everything on this dashboard is sample content for reviewing the design. You can also put the dashboard on any page with a shortcode.
- **Product catalog.** You can add, edit, duplicate, and delete bakery products. Each product has a name, SKU, description, photo, base price, and selling unit (each, dozen, pan, loaf, box, case, pound, tray, or one you add yourself). You can also set an order increment, such as "order in multiples of 4."
- **Live preview while editing.** While you edit a product, a preview card beside the form shows how it will look in the catalog.
- **Pricing groups.** You can create custom pricing groups and set a different price for each group on every product.
- **Product categories.** You can create categories, assign them to products, and see them as labels on product cards.
- **Availability settings.** You can choose which weekdays each product is available. You can also close the whole bakery on certain weekdays, holidays (including movable ones like Thanksgiving and Easter), or specific dates. These settings are saved for later, but they don't limit ordering yet.
- **Seasonal schedule.** You can give a product an optional start and end date for seasonal items. A "Recurring" checkbox is saved but doesn't do anything yet.
- Sample pastry photos are included for the design preview.
- Project notes and setup guides for working on the plugin.

### Fixed

- The dashboard preview kept sending you back to the login page. Fixed.
- Product saves weren't going through from the dashboard. Fixed.
- Product cards sometimes didn't appear in the catalog. Fixed.

[Unreleased]: https://github.com/robersonj/bakery-plugin/compare/8a98eee...main
[0.1.0]: https://github.com/robersonj/bakery-plugin/commit/8a98eee
