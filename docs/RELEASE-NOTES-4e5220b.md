# Bakery Ordering: Release Notes through 4e5220b

Covers all changes after version 0.1.0 (`8a98eee`, Nov 16, 2026) through `4e5220b` ("Harden security, reliability, and UI/UX across messaging, profiles, and controls", Thursday, Dec 17, 2026, 8:08 PM ET).

> **Status (Dec 18, 2026):** All of these changes are on GitHub on the `main` branch, which is now at `4e5220b`. That includes the six commits Jessie made on Dec 17 after `73f4656`. The plugin header still says **0.1.0**, and there's no `CHANGELOG.md` in the repo yet. Recommended next version: **0.2.0**. Customers can't pay through checkout yet.

## Why these changes

The goal for Bakery Ordering is extreme simplicity: bakery and coffee shop staff who aren't technical should be able to use it with almost no training. The Dec 17 updates follow that goal:

- **Customers hear from the bakery in one place.** The customer dashboard now shows real orders and deliveries, and a private Bakery Updates feed collects decisions, closure notices, product news, and announcements.
- **Closures are handled from start to finish.** Customers can ask to cancel or move a delivery that falls on a closed day, and managers can settle each one from a card.
- **The bakery and customers can talk directly.** Private messages, with attachments, reactions, and replies, replace back-and-forth emails for everyday questions.
- **Customer files are better protected.** Tax-exemption certificates are now stored privately, and private files can't be opened without signing in.

## What's new since 73f4656 (Dec 17)

### Customer dashboard and Bakery Updates
- The customer dashboard now shows the customer's own standing orders, upcoming deliveries, closure conflicts, and counts of pending requests and problem reports, instead of sample content.
- A private **Bakery Updates** feed shows updates about problem resolutions, standing order decisions, and closure notices, cancellations, and moves, plus wholesale products becoming available or unavailable. Customers can mark updates as read, browse past updates ten at a time, and delete updates they no longer need.
- Managers can use **Make Announcement** on the Today screen to post a titled message to every currently approved wholesale customer. Announcements appear in the app only and don't send email.
- The Today screen's recent activity now also includes product edits, products turning on or off, announcements, and fulfillment and closure actions.

### Closures and holidays
- Holidays checked in the catalog's Availability settings now close standing-order delivery dates, move cutoffs, and keep those deliveries out of production.
- Managers can cancel or move a delivery on a closed day, send a notice, decide on customer move requests, and reschedule or cancel one-off WooCommerce orders. Closure cards put these actions in one place.
- Customers can ask to cancel an affected delivery or suggest an open date, and a manager reviews the request first.

### Problems and refunds
- Managers can decide on each reported item separately. All refund decisions in one confirmation become a single WooCommerce refund, which can be matched to partial quantities. Reports show **Partially handled** until every item has a decision.
- Re-deliveries are grouped by date. A closed re-delivery date shows a warning, and that re-delivery is flagged and left out of production totals.

### Use as customer
- An administrator can choose **Use as customer** on an approved customer's profile to see the customer workspace as that account, then **Return to Manager**. Anything submitted this way is a real change for that account, so use a test account for practice.
- Deleting a customer now asks for confirmation in a dialog that names the customer.

### Messages
- Each approved wholesale customer has one private conversation with the bakery, on Messages pages and in a floating chat window.
- Messages can include photos or PDFs, stored privately. There's an emoji picker, reactions, quoted replies, read receipts, typing dots, Enter to send, and send and receive sounds.
- Senders can edit their own sent messages, delete their own messages for everyone, or hide someone else's message just for themselves.

## Security and stability fixes in 4e5220b

- **Tax-exemption certificates are stored privately.** New uploads go to private storage outside the public website instead of the WordPress Media Library. Only a signed-in bakery administrator, store manager, or the customer the certificate belongs to can open one, using a protected download link.
- **Private files need a sign-in.** Message attachments and problem photos can no longer be opened by visitors who aren't signed in. This is safe for all current workflows, because emails don't include direct download links. One small drawback: opening a copied download link while signed out shows a blank error page instead of the sign-in page. Deleting a message for everyone now also deletes its attachments.
- **Use as customer leaves carts alone.** Switching into or out of a customer's view no longer touches that customer's saved WooCommerce cart. Previewing as a customer can't read or change that customer's saved cart on the server.
- **WooCommerce order storage.** The plugin now tells WooCommerce it fully works with WooCommerce's newer order storage (HPOS). Compatibility with WooCommerce's newer block-based cart and checkout isn't formally declared yet, although the cart checks work there.
- **Cart checks.** Wholesale and retail items can't be mixed in one WooCommerce cart, and a cart with wholesale items can't continue for an account without active wholesale access. These checks work on both the classic WooCommerce cart and checkout and the newer block-based cart and checkout.
- **Keeps things quick.** Saved Bakery Updates are capped at 150 per customer, the customer dashboard looks up a limited number of orders and reports, and the messenger checks for new messages less often and pauses in hidden tabs.
- **Easier to use.** Messages have a **···** actions button, clear **Delete for everyone** and **Hide for me** labels, and a mute button for sounds. Buttons and form fields have darker outlines that are easier to see.

## Earlier changes since 0.1.0 (through 73f4656)

- **Wholesale customers:** online applications, a Customers area to approve, decline, or suspend customers, Add Customer, pricing groups, tax settings, and customer history. Only approved wholesale customers can open the dashboard, catalog, and cart.
- **Products:** QuickBooks import with a preview, automatic categories, Bulk Edit, search by name or SKU, seasonal products that turn on and off by date, and syncing to WooCommerce. Wholesale products are hidden from the public shop.
- **Side cart:** quantity buttons that follow order increments, line totals, and an estimated subtotal. The Checkout button is turned off.
- **Standing orders:** customers set up Daily or Weekly recurring orders, make permanent or this-week-only changes, and skip or adjust deliveries. The bakery approves requests, and each locked delivery becomes an unpaid WooCommerce production order.
- **Manager workspace:** Today, Incoming Orders, Problems & Refunds, Production & Deliveries with printable sheets, Calendar, and Settings.

## Still open before 1.0.0

- **Checkout for wholesale customers isn't connected yet.** The side cart is saved only in the browser, its Checkout button still says "Coming soon," and it doesn't send items to WooCommerce checkout yet. Wholesale pricing groups and tax-exempt status aren't applied at checkout yet either. The new cart checks don't connect the side cart to checkout.
- **Older tax-exemption certificates.** Certificates uploaded before Dec 17 may still be in the Media Library until they're replaced or removed, or the customer is deleted. Certificate downloads aren't logged yet. Until older files are checked, use only test files.
- **Not built or decided yet:** pricing groups and tax on orders, standing-order invoicing, which products and prices wholesale customers see in the catalog (currently both types at base price), and how product weekdays, weekly closed days, and specific closed dates should limit ordering.
- **Sample content:** the manager dashboard still shows a "Design preview · Sample account, dates, and orders" note, and the "latest order" preview in the customer list is still sample content.
- **Messaging decisions:** email alerts for unread messages, which staff can answer messages, how long messages and attachments are kept, a typing-indicator off switch, and managing customer logos and location tags.
- Several settings are still placeholders, and there's no separate manager role yet. Manager screens require a WordPress Administrator.

## Version

The header still says **0.1.0**. Recommended next version: **0.2.0** (a minor bump). Since `73f4656`, the update has added more new features (customer updates, announcements, closure handling, and messaging) and security fixes, but it doesn't break anything customers rely on, and checkout still isn't connected, so it isn't ready for 1.0. Change the header only when Jessie decides to release.
