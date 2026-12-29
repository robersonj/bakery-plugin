# Development log

## Manager calendar date tiles

- Removed cutoff reminders from the month grid and selected-day details. Extended date links, selection highlights, and keyboard focus outlines to the full height of each grid cell.
- Set the date tile minimum height to 156px to match the approximate row height in the reference screenshot after removing the cutoff content.
- PHP syntax and whitespace checks passed. The Local site was unreachable, so browser verification remains pending.

## Manager calendar layout

- Moved the selected date, closures, and deliveries above the full-width month grid. The details use three columns when space allows and wrap in narrower layouts.
- PHP syntax and whitespace checks passed. The Local site was unreachable, so browser verification remains pending.

## Manager calendar pending weekly orders

- Added an awaiting-confirmation count to the manager's month view on each pending weekly order's saved delivery date. Pending orders stay visible in the day details and excluded from production totals.
- PHP syntax and whitespace checks passed. Next verify the order expected on the 22nd in Local. The database connection was unavailable during this check.

## 2026-12-17 — Direct messaging tap actions, delete/hide labels, and sound mute toggle

- Added a compact hover-revealed `···` ("More actions") trigger inside `.bakery_ordering_message_controls` on both own (left side) and received (right side) message bubbles—tightening icon sizes/spacing and clamping horizontal overflow so no bottom scrollbar appears—to open `openMessageActions()` on click alongside existing reaction, right-click, and keyboard shortcuts.
- Renamed message removal actions and confirmations to distinguish `"Delete for everyone"` from `"Hide for me"`, and added a `localStorage`-persisted, cross-header/tab-synced sound mute/unmute toggle with `aria-pressed`/`aria-label` updates in the floating popup, Manager inbox, and Customer messages headers.
- Verified PHP syntax (`php -l`), JavaScript syntax (`node --check`), and `git diff --check`; live runtime verification in Local remains to be run.

## 2026-12-17 — Bound customer notifications user meta and dashboard snapshot queries

- Capped active `_bo_notifications` entries at 150 per customer (keeping all unread items first, then newest read items) and pruned `deleted_at` tombstones older than 90 days (capped at the 200 most recent) across notification create, read/unread, and delete writes.
- Bounded `bakery_ordering_customer_dashboard_snapshot()` by replacing unbounded `wc_get_orders()` (`limit => -1`) with an HPOS-compatible active-status query (`_bo_delivery_date >= $today`, newest first, `limit => 100`) and bounding the `bo_issue_report` query (`posts_per_page => 100`, newest first, filtered to open `new`/`in_review` reports).
- Verified PHP syntax (`php -l`) and `git diff --check`; live runtime verification in Local remains to be run.

## 2026-12-17 — Declare WooCommerce HPOS compatibility and prevent mixed wholesale/retail carts

- Declared `custom_order_tables` (HPOS) compatibility on `before_woocommerce_init` via `FeaturesUtil::declare_compatibility()`.
- Preserved `bakery_ordering_exclude_wholesale_from_retail()` and added `woocommerce_add_to_cart_validation` and `woocommerce_check_cart_items` guards to block mixing linked wholesale products with retail products and block checkout when a cart holds wholesale items for an account without active wholesale access or `manage_woocommerce`.
- Verified PHP syntax (`php -l`) and `git diff --check`; live runtime verification in Local remains to be run.

## 2026-12-17 — Harden Use as customer identity switching

- Cleared active WooCommerce sessions and expired `wp_woocommerce_session_*` and cart cookies when entering or leaving `Use as customer` without deleting or overwriting a wholesale customer's live database cart, and prevented WooCommerce session/persistent-cart writes during switched requests.
- Emitted `nocache_headers()` inside `bakery_ordering_enter_customer_view()` whenever customer view is active, and audited all customer-facing `admin_post_bakery_ordering_*` and `wp_ajax_bakery_ordering_*` endpoints—adding `tax_exempt_form` with `mode=customer` gating so both manager and customer-view downloads match their nonce identity.
- Verified PHP syntax (`php -l`) and `git diff --check`; live runtime verification in Local remains to be run.

## 2026-12-17 — Messaging counter cache safety, attachment hardening, and poll tuning

- Hardened `bakery_ordering_messages_last_id` and `bakery_ordering_messages_revision` for persistent object caches by enforcing `autoload = 'no'`, converting any existing autoloaded rows (and clearing `alloptions` once), performing atomic `INSERT ... ON DUPLICATE KEY UPDATE` writes after `add_option()`, and invalidating both the option key and `notoptions` in the `options` cache group.
- Removed `admin_post_nopriv_` hooks for message attachments and problem photos while keeping `Content-Disposition: attachment` for PDFs, `X-Content-Type-Options: nosniff`, and `Content-Security-Policy: default-src 'none'; sandbox` on message attachment downloads; added disk file and post-meta cleanup for attachments when a sender deletes a message for everyone.
- Adjusted messenger polling intervals to 6s (active open view) and 30s (collapsed/idle), pausing scheduled poll timers completely while the tab is hidden and triggering a single immediate poll when visibility returns to `visible`.
- Verified PHP syntax (`php -l`), JavaScript syntax (`node --check`), and `git diff --check`; live runtime verification in Local remains to be run.

## 2026-12-17 — Private storage for tax-exemption certificates

- Moved customer tax-exemption certificate uploads out of the public WordPress Media Library into the plugin's private outside-web-root `tax-exempt-forms-<blog ID>` directory with UUID filenames and `0600` permissions, storing file metadata on the customer profile and cleaning up old private files and legacy Media Library attachments on replace, removal, and customer deletion.
- Added an authenticated `admin_post_bakery_ordering_tax_exempt_form` download endpoint (with no `nopriv` handler) requiring `manage_options`/`manage_woocommerce` or the owning customer and streaming files as `attachment` with `nosniff` and sandbox CSP headers; updated the customer profile link and activity history accordingly while preserving the profile header layout.
- Verified with Local's PHP 8.2.36 syntax checks (`php -l`), `git diff --check`, and isolated PHP unit checks; live WordPress upload/download/delete verification in Local remains to be run.

## 2026-12-17 — Edit sent messages

- Added Edit to the context menu for sent text in both Messages views. Edits keep the original message and update the conversation, quotes, and thread preview. The server checks the sender and conversation, and rejects a stale edit from another window.
- PHP and JavaScript syntax checks and Git whitespace checks passed. Isolated checks covered sender permissions, stale edits, and delivery to the recipient through polling. Jessie will verify editing from both sides in Local.
- Moved editing into the reply box in both Messages views. Save, Cancel, and Escape restore the unsent draft. Editing keeps pending attachments and quoted replies available for the restored draft.
- Isolated composer checks covered saving, retrying after an error, and canceling while preserving the draft, quote, and attachments. Jessie will check the inline layout in Local.

## 2026-12-17 — Popup behavior on the Messages tab

- Incoming messages refresh the full Messages tab without automatically opening the floating messenger. Automatic popups still work elsewhere in the workspace.
- JavaScript syntax and Git whitespace checks passed. Jessie will verify in Local.

## 2026-12-17 — Full Messages bubble sizing

- Limited preserved whitespace to the message body so template indentation no longer stretches short messages. Sender-entered line breaks still display in the full Messages tab.
- Git whitespace check passed. Jessie will verify the layout in Local.

## 2026-12-17 — Message sounds

- Added a soft send confirmation and a higher incoming-message chime in both Messages views. Tabs coordinate incoming sounds through the same browser storage used for popup notifications.
- JavaScript syntax and Git whitespace checks passed. Jessie will verify the sounds in Local.
- Made the send confirmation a more audible descending tone and let it play when audio activation finishes shortly after a successful send.
- After the send sound remained silent in Safari, switched it to a bundled audio file played directly from the Send click or Enter gesture. The cue now marks the start of a valid send.
- Confirmed that Local served the audio file and current script, and Jessie reported that the incoming chime played. The send cue now uses the same audio context and tone generator as the incoming chime, starting directly from the Send or Enter gesture.
- Jessie confirmed the send tone played in Safari. Removed the temporary diagnostic label after verification.

## 2026-12-17 — Send Messages with Enter

- Enter submits the full and floating message composers. Shift+Enter inserts a line break. Removed the old keyboard hint.
- PHP and JavaScript syntax checks and the Git whitespace check passed. Jessie will verify the keyboard behavior in Local.

## 2026-12-17 — Customer chat width

- Widened the customer popup on desktop and reserved space beside incoming messages for Reply and React. Larger reaction groups wrap inside customer conversations to avoid horizontal scrolling.
- The Git whitespace check passed. Jessie will verify the customer popup in Local.

## 2026-12-17 — Live message typing indicators

- Added expiring, access-checked typing status to the full Messages tab and floating messenger for managers and customers. The conversation shows an incoming reply bubble and the manager popup rail shows dots for other active conversations. The animations respect reduced motion.
- PHP and JavaScript syntax checks and the Git whitespace check passed. Jessie will verify the interaction in Local with separate manager and customer sessions.
- After a missed indicator during the North Vernon test, made open conversations poll immediately on focus and kept a newer typing status when an older message arrives in the same poll. Local retest remains with Jessie.
- Registered the typing request with the same customer-session switch as message sending and polling. The typing nonce and thread ownership are now checked under the selected customer during **Use as customer**.
- Jessie verified the indicator in the North Vernon popup workflow. Removed the reply arrow from the typing bubble at her request, leaving the three dots. JavaScript syntax and Git whitespace checks passed after the visual change.

## 2026-12-17 — Quick reply icon

- Added a reply arrow beside the reaction smiley on incoming messages in both chat views. The arrow and context-menu Reply use the same quoted composer action.
- Verification was left to Jessie. Next, try replying from the full Messages tab and the floating popup.

## 2026-12-17 — Shared subtle outlines

- Used the reaction badge’s faint one-pixel border for neutral outlines in the dashboard, catalog, manager tools, standing orders, cart, order actions, and Messages. Focus, status, and higher-contrast control borders retain their own styles.
- Applied the same faint border to selected reaction badges. The green fill indicates the viewer’s reaction.
- Verification was left to Jessie. Next, spot-check cards, panels, and forms in the Manager and Customer workspaces.

## 2026-12-17 — Reactions on received messages

- Moved the reaction smiley to the right of received messages. Sent messages display incoming reaction badges, and their context menu offers Reply and Delete. The server rejects reactions to messages sent from the viewer’s side of the conversation.
- Verification was left to Jessie. Next, check a sent and received message in each chat view.

## 2026-12-17 — Reaction badges

- Moved saved reactions to smaller oval badges on the upper-right corner of the message bubble or attachment group. Shared reactions show a count. Verification was left to Jessie. Next, check single and shared reactions in both chat views.

## 2026-12-17 — Reaction picker alignment

- Anchored the smiley to the vertical midpoint of the message bubble or attachment group and aligned the quick reaction row with it. Verification was left to Jessie. Next, check a multiline message and an attachment-only message in both chat views.

## 2026-12-17 — Message reactions

- Replaced the three-dot control with a muted smiley centered to the left of messages. The smiley opens six quick reactions and a plus button for the shared emoji picker. The right-click and keyboard context menus also provide Reply and Delete.
- Each account can add, change, or remove one reaction per message. Both chat views show grouped reaction counts, persist them across reloads, and update through the existing polling endpoint.
- Verified the Manager and Use as customer views in Local, including quick and custom reactions, polling, reload persistence, removal, keyboard context actions, and composer emoji insertion. Removed the test reactions afterward. PHP and JavaScript syntax checks passed. Next, spot-check the compact popup on a touch device.

## 2026-12-17 — Messages emoji picker

- Added a muted inline smiley and a keyboard-accessible picker with 195 searchable emojis and 16 browser-local recents per account. The same picker works in the full and floating Messages composers and replaces the current selection when inserting.
- Message bodies and thread previews keep native Unicode on utf8mb4. Legacy connections or columns use reversible ASCII storage. The existing nonce and access checks still apply to sending and polling.
- Verified PHP and JavaScript syntax, the emoji catalog, and the legacy encoding round trip in isolation. In Local, exercised both composers as Manager and through Use as customer. A text-and-emoji message and an emoji-only reply arrived through live polling. The emoji-only preview and message survived a reload. Two verification messages remain in the Local conversation.
- Next, repeat the live checks with independent Manager and Customer logins and a database configured for utf8mb3.

## 2026-12-17 — Confirm customer deletion

- The customer profile’s Delete action opens a named confirmation dialog, with Cancel focused first. Without JavaScript, a confirmation appears on the profile after navigating. The deletion handler requires the confirmation form’s customer-specific nonce.
- Verified PHP and JavaScript syntax, the dialog’s open and cancel handlers, and the diff. Local was unreachable. Next, verify the dialog and deletion with a disposable wholesale account in Local.

## 2026-12-17 — Use Bakery Ordering as a customer

- Added an administrator action on approved customer profiles. The selected account applies to the customer workspace and its standing orders, problem reports, updates, and messaging actions for the current WordPress login session. The sidebar identifies the account and returns to its manager profile.
- Verified PHP syntax, the diff, and isolated request checks. Local was unreachable. Next, use a dedicated Local customer to submit a standing order and confirm that it appears under that customer in the manager approval queue.

## 2026-12-17 — Partial problem handling

- Allow managers to resolve selected items and leave others in review. Completed items retain their decisions and cannot be refunded again through the report.
- Show Partially handled until all items are resolved. Include scheduled re-deliveries in production as soon as their item is handled.

## 2026-12-17 — Resolve problem reports by item

- Captured affected quantities by problem type and clarified the display of legacy wrong-item reports.
- Added item decisions with one confirmation, one refund batch, and re-delivery planning grouped by date.
- Defaulted refunds to the saved charge for the selected quantity, including tax. Verified in Local that two Apple Fritters filled in 4.16 and changing the quantity to one recalculated 2.08.
- Verified the existing report and mixed confirmation in Local, including the closed-date warning. PHP fixtures checked quantity bounds, refund permission, balance, and line allocation. Live refund creation, email delivery, and downstream production still need an end-to-end test on a disposable order.

## 2026-12-17 — Sync Availability holidays with standing closures

- Added effective closures for selected recurring holidays while retaining the manual closure list and its editing indexes.
- Applied effective closures to scheduling, calendar and production reads. Managers see Availability holidays as read-only, and linked WooCommerce orders retain their saved quantities.
- Verified in Local that Christmas Eve and Christmas Day are closed and excluded from production totals, with four holiday conflicts shown in Today and the conflict queue. Checked customer calendar styling and a temporary manual closure add, edit and removal.
- Checked cross-year cutoffs, previous-open-day calculations and fulfillment eligibility with Local’s PHP runtime and stubbed WordPress functions. Next, verify the hourly cron in a controlled Local run and confirm remaining availability rules with Jessie.

## 2026-12-11 — Restore quantities in standing-order cards

- Seeded each week’s table from the standing-order schedule, so quantities remain visible when a delivery projection has no matching occurrence.
- Delivery occurrence quantities still take precedence, including zeros for skipped or closed dates, and estimates use the customer’s current product prices.

Verification: PHP syntax and `git diff --check` pass. Local browser rendering was not available to confirm the updated sheet.

## 2026-12-11 — Standing order week arrows

- Fixed per-card week selection by normalizing standing-order IDs before comparing the selected card against the `week_order` query value.
- Labeled the previous and next controls so their destinations are clear; the previous-week control remains disabled at the current week.

Verification: PHP syntax and `git diff --check` pass. Local browser navigation was not available to confirm the click flow.

## 2026-11-11 — Repository setup and documentation

- Verified the working directory and Git root are `/Users/mom/Local Sites/hos-bakery/app/public/wp-content/plugins/bakery-ordering`.
- Verified `origin` points to `https://github.com/robersonj/bakery-plugin.git` for fetch and push.
- Found an initial README commit on `main`, with no plugin implementation.
- Added project instructions, scope and open decisions, ignore rules, and a Mac Studio handoff guide.
- Expanded the README to explain the current state and documentation.

Verification: reviewed the documentation and checked the patch for whitespace errors. No application tests apply to this documentation-only setup. WordPress activation and runtime behavior have not been tested because there is no plugin entry point.

Next step: confirm the first version's ordering workflow and whether it will use WooCommerce before building the plugin skeleton.

## 2026-11-12 — Preliminary wholesale dashboard

- Added the plugin entry point, Bakery Ordering admin menu, protected standalone preview, and `[bakery_ordering_dashboard]` shortcode.
- Built the reference layout: dark green navigation, welcome header, next delivery, standing order, upcoming deliveries, quick actions, account control, and help panel.
- Added scoped responsive styles, keyboard focus indicators, decorative SVG icons, locally bundled generated pastry artwork, and accessible placeholder notices.
- Preserved the reference's sample account, dates, and quantities. No business rules, order mutations, messaging, or customer-access permissions were introduced.
- Updated setup documentation. The plugin has not been activated and no WordPress pages were created.

Verification: both PHP files pass Local PHP 8.2.35 syntax checks; `git diff --check` passes. A read-only check using the running Local WordPress database verified administrator shortcode rendering, all four sections, asset enqueueing, and restricted guest output. The Local homepage returned HTTP 200. Browser navigation to the Local hostname timed out, so visual desktop/mobile review and browser interaction verification remain outstanding. No established automated test environment exists.

Next step: activate Bakery Ordering and review the dashboard in a local browser, then refine visual details before building ordering functionality.

## 2026-11-12 — Fixed preview login loop

- Replaced `auth_redirect()` on the front-end preview with `is_user_logged_in()` and a WordPress login URL returning to the preview. The previous check validated an admin-area authentication cookie that is normally absent on front-end requests.
- Kept the administrator capability check and normal WordPress authentication intact.

Verification: PHP syntax and whitespace checks pass. A Local WordPress runtime check with an authenticated administrator and no admin-area authentication cookies rendered the standalone dashboard. A complete interactive browser login was not verified.

Next step: reopen the dashboard preview in the same browser as WordPress and confirm the login completes.

## 2026-11-16 — In-dashboard product catalog

- Moved product and pricing group management into the Bakery Ordering dashboard shell; removed the separate WordPress catalog screens.
- Added product creation/editing/deletion, SKU, description, selling unit, base price, per-group prices, image upload and preview, and save-and-add-another.
- Added custom price group creation, editing, and deletion. Deleting a group removes its product prices.
- Kept catalog access restricted to administrators. Records remain plugin-owned until WooCommerce is active and a mapping plan is implemented.

Verification: PHP syntax checks pass for the plugin and both templates; `git diff --check` passes. Local runtime rendering was not available because the Local site was not reachable during this session. Product image upload and save flows have not been exercised in a browser.

Next step: review the product workspace in Local, then define customer assignment to pricing groups and WooCommerce mapping.


## 2026-11-16 — Product pack sizes

- Added required pack quantity and pack item label fields to the in-dashboard product editor.
- Catalog cards now show the explicit selling unit, such as “Pack of 4 croissants,” next to the product photo. Product prices are for the configured sellable pack.
- Kept the prior unit field as a fallback for existing catalog entries.

Verification: PHP syntax and whitespace checks pass. Customer ordering screens are not yet implemented; this product data can be reused there later.


## 2026-11-16 — Money field focus styling

- Fixed the base and group price controls so focus styling wraps the full money input, including its currency prefix, instead of drawing a mismatched outline around only the number input.
- Added focus-within styling to preserve a clear keyboard focus indicator.

Verification: `git diff --check` passes. Visual browser review was not available in this session.


## 2026-11-16 — Clarified item ordering increments

- Reframed the product quantity field as an order increment: products are individual items and orders should be entered in multiples of the configured quantity.
- Clarified that base and group prices are per individual item.
- Updated catalog cards to state the individual selling unit and order multiple explicitly.
- Existing quantity values are preserved in the same product metadata field.

Verification: pending PHP syntax and whitespace checks. Customer-facing quantity enforcement will be implemented with the ordering flow.


## 2026-11-16 — Product save handler hook

- Fixed the dashboard form submit handler to run on WordPress `init`, where front-end dashboard POST requests are processed. The previous `admin_init` hook only runs in wp-admin and therefore never received catalog form submissions.
- Corrected product card metadata to display individual sale with the configured order increment.

Verification: PHP syntax and whitespace checks pass. Local/browser save verification remains outstanding.


## 2026-11-16 — Product card hover actions

- Replaced the product overflow menu with separate edit and delete icon buttons at the upper right of each card.
- Styled each action with an independent rounded background, visible on hover/focus and persistently visible on touch devices.
- Kept deletion behind the existing confirmation prompt and nonce-protected form.

Verification: pending PHP syntax and whitespace checks.


- Refined product card actions: positioned them over the upper-right of the product image and reduced button/icon size.

## 2026-11-16 — Duplicate product action

- Added a duplicate icon button before edit in the product image action cluster.
- Duplicate opens a prefilled unsaved product form, prefixes the name with “Copy of,” copies product details and pricing, and reuses the existing image until replaced. Saving creates a separate catalog product.

Verification: PHP syntax and whitespace checks pass. Local visual and save-flow review not performed.

## 2026-11-16 — Live product editor preview

- Added a product card preview beneath the in-dashboard editor, initialized from the product being edited or duplicated.
- Updated the preview live for product name, item unit, order increment, description, base price, pricing group prices, and newly selected photo.
- Kept duplicate as an unsaved new product with a “Copy of …” name; the live preview shows the copy rather than replacing the source catalog card.

Verification: PHP template syntax and `git diff --check` pass. Local browser interaction and visual review were not available.

- Ensured the live preview is also revealed when starting a blank product from either Add Product button.


## 2026-11-16 — Live preview refresh and duplicate card cleanup

- Removed the source product card from the catalog while editing or duplicating it, leaving the live preview as the single card in that position.
- Bumped catalog asset versions to force browsers to load the current live-preview JavaScript and styles.

Verification: PHP syntax and whitespace checks pass. Browser interaction could not be confirmed locally in this session.

## 2026-11-16 — Side-by-side product editor

- Moved the live preview into the product form and positioned it in the left column beside the fields and pricing controls.
- Kept the preview sticky near the top on larger screens; on phones it stacks above the fields.

Verification: template PHP syntax and `git diff --check` pass. Browser layout review was unavailable.


- Kept the photo picker directly below the live preview at the same width as the card.
- Restored the other product fields to the form flow so they sit beside the preview where space allows and continue below it; the photo picker is the only control in the preview column.
- Preserved the hidden state for the preview when starting a new product.
- Placed the preview and product fields inside the same layout container so the fields can actually flow alongside the floated preview.

Verification: `git diff --check` passes. PHP lint and Local visual review were unavailable in this session.

## 2026-11-16 — Explicit product editor columns

- Replaced float based wrapping with a fixed desktop grid: product fields occupy the left column, while the live preview and photo picker occupy the right column.
- Stacked the columns on narrow screens and kept the photo picker directly below the preview at full preview width.

Verification: `git diff --check` passes. PHP lint was unavailable, and the open Local editor was not reloaded to avoid discarding any in-progress form changes.

## 2026-11-16 — Product and bakery-wide availability settings

- Added multi-select weekday availability to product create/edit forms, the live preview, and catalog cards. Products default to all weekdays for compatibility.
- Added a dashboard Availability page for recurring bakery-wide closed weekdays and specific holiday dates, with optional reasons and removal controls.
- Saved global settings in a prefixed WordPress option and product weekdays in product metadata; actions use the existing administrator and nonce checks with sanitized inputs.
- Recorded that order-date filtering is future work because customer ordering and delivery scheduling are not implemented yet.

Verification: PHP lint for the main plugin and catalog template passes; `git diff --check` passes. Verified the Availability page and the live product weekday preview in Local without submitting changes. End-to-end saving was not exercised.

## 2026-11-16 — Recurring holiday closures

- Added a curated holiday selector to Availability with fixed-date holidays and calculated annual dates for movable holidays, including Thanksgiving, Easter, and weekday-based observances.
- Saved selected holiday rule IDs so managers choose holidays once; the page shows each holiday’s date for the current year. Manual one-off date closures remain available.
- Documented that selected holidays use their actual dates; observed weekday rules remain an open business choice.

Verification: PHP lint for the main plugin and catalog template passes; `git diff --check` passes. Confirmed the holiday choices and current-year dates render in Local. Did not submit the settings form, so persistence of holiday selections was not verified in the browser.

## 2026-11-16 — Product card missing from catalog

- Fixed an unclosed product editor wrapper that caused the browser to treat the product grid as part of the editor’s `hidden` container. Product count and query were correct; the cards were hidden by invalid wrapper structure.
- Enqueued catalog styles and scripts before `wp_head()` for both the standalone dashboard and shortcode route.
- Set the catalog hero image URL directly in the template, avoiding the previous undefined variable warning.

Verification: PHP syntax checks pass for the plugin and catalog template; `git diff --check` passes. Reloaded the Local catalog and confirmed the Blueberry Muffin card, photo, availability, order increment, base price, and edit link are visible.

## 2026-11-16 — Simplified product cards

- Removed availability days, the redundant order-increment line, and the bottom edit link from product cards. The order increment remains visible over the photo; edit stays in the hover actions.
- Displayed the base price without the “Base (each)” label and kept named custom group prices.
- Added a four-column grid on large screens while retaining the narrower tablet and mobile layouts.
- Matched the live preview’s pricing details to the simplified card.

Verification: PHP syntax and `git diff --check` pass. Reloaded the Local catalog and confirmed the availability and base label are gone, the price remains, and the card is narrower within the four-column large-screen grid.

## 2026-11-16 — Product selling units and price labels

- Replaced the free-text item unit field with a “Sold by” selector for each, dozen, pan, loaf, box, case, pound, and tray.
- Added an inline “Add unit” control. A manager-added unit is stored as a reusable catalog option when the product is saved, and existing custom labels remain available when editing.
- Prices show their selected unit (for example, `$2.87 / ea` or `$24.00 / doz`) in catalog cards and the live editor preview. The editor preview updates the label when the selected unit changes.
- Clarified that order increments apply to multiples of the selected unit.

Verification: PHP syntax checks, `node --check`, and `git diff --check` pass. In Local, confirmed the standard unit choices, changed the live preview from `$2.87 / ea` to `$2.87 / doz`, added a temporary “Half Sheet” option and saw the preview update to `$2.87 / half sheet`. Cancelled without saving changes to the existing product; the custom option’s persistence after product save was not exercised in the browser.

## 2026-11-16 — Clickable product cards

- Made each catalog card a full-card edit link, with a keyboard focus indicator. The hover duplicate, edit, and delete controls remain above the link and keep their individual actions.

Verification: PHP syntax and `git diff --check` pass. In Local, clicked the product title area and confirmed it opened that product’s edit page; no product changes were saved.

## 2026-11-16 — Product photo removal control

- Replaced the “Remove current photo” checkbox with a compact delete icon beside the product photo picker.
- Added an in-app confirmation prompt and staged-removal status. The live preview switches to the default bakery image immediately; the saved photo is detached only when the product form is submitted.
- Choosing a replacement photo clears the staged removal flag.

Verification: PHP syntax checks, JavaScript syntax check, and `git diff --check` pass. Local browser interaction was not performed in this change.

## 2026-11-16 — Sharper product photos

- Increased the source image size used by catalog cards and the live editor preview from WordPress “medium” to “large”. This gives the compact photo frames enough source resolution, especially on high density displays, without increasing their displayed dimensions.
- Kept the small picker thumbnail at WordPress “thumbnail” size because it displays at roughly 52 px.

Verification: PHP syntax check and `git diff --check` pass. Image clarity was not visually rechecked in Local.

## 2026-11-16 — Product categories

- Added a private Bakery Product Categories taxonomy and a Categories section in the plugin dashboard for creating and deleting categories.
- Added multi-select category checkboxes to the product editor. Assignments save with the product and preselect when editing or duplicating.
- Category actions require the existing administrator capability check and action nonces; product category IDs are validated against the registered taxonomy before assignment.

Verification: PHP syntax checks and `git diff --check` pass. Category creation and assignment were not exercised in Local.

## 2026-11-16 — Inline product category creation

- Added “Add category” inside the product editor. Newly added categories appear immediately as selected chips and are created and assigned when the product is saved, keeping the user on the product form.
- Reuses existing categories by name and retains the Categories section for management.

Verification: PHP syntax checks, `node --check`, and `git diff --check` pass. Inline creation and persistence were not exercised in Local.

## 2026-11-16 — Category chips on product cards

- Added compact category chips at the lower left of each product card for all assigned categories. Cards without categories do not show an empty chip area.

Verification: PHP syntax check and `git diff --check` pass. Visual layout was not checked in Local.

## 2026-11-16 — Tighter product card footer

- Reduced spacing above and below product pricing and removed excess bottom padding from card details to keep the category and price visually anchored near the card bottom without enlarging the card.

Verification: `git diff --check` passes. Visual spacing was not rechecked in Local.

## 2026-11-16 — Add category from product cards

- Unassigned products now show a subdued “+ Category” chip on the pricing row. Clicking it opens an inline card panel to assign an existing category or create and assign a new one without leaving the catalog.
- The card action uses a nonce and the existing administrator-only catalog handler; category assignments append without replacing any existing assignments.

Verification: PHP syntax checks, `node --check`, and `git diff --check` pass. The card workflow was not exercised in Local.

## 2026-11-16 — Edit categories from product cards

- Made assigned category chips clickable. Each opens an inline editor to rename that category across products or remove it from the current product; removal asks for confirmation.
- Category changes use nonce-protected, administrator-only dashboard actions.

Verification: PHP syntax checks, `node --check`, and `git diff --check` pass. The inline category editor was not exercised in Local.

## 2026-11-16 — Searchable product categories

- Replaced the product editor’s category checklist with a searchable dropdown at the top of the field and removable selected-category chips.
- Search filters available categories as the user types; selecting or removing a chip updates the submitted category IDs. Inline creation remains available and newly created categories are selected automatically.

Verification: PHP syntax checks, `node --check`, and `git diff --check` pass. Search and persistence were not exercised in Local.

## 2026-11-16 — Product editor field order

- Expanded Product name across the top row.
- Moved Product code / SKU to the third position beside Order Increment and Sold by.
- Moved Base price back outside that three-field row, below the ordering fields.

Verification: PHP syntax check and `git diff --check` pass. Visual layout was not rechecked in Local.

## 2026-11-16 — Product editor preview placement

- Closed the product editor grid immediately after its fields and live preview. Pricing group controls and save actions now remain outside that two-column grid, preventing them from affecting preview placement.
- Kept Product name full width within the editor fields column, alongside the full-width Categories field.

Verification: PHP syntax check and `git diff --check` pass. The corrected layout was not visually rechecked in Local.

## 2026-11-16 — Verified preview placement fix

- Closed the Order Increment / Sold by / SKU row immediately after SKU. Its missing closing tag had nested Base price, Availability, Description, and the live preview inside that row.
- Reloaded the Local product editor in Safari and visually confirmed the preview is at the upper right beside the fields; Product name spans the left editor column.

Verification: PHP syntax check and `git diff --check` pass; Local visual layout verified after reload.

## 2026-11-16 — Product edit view shows only current product

- Suppressed the catalog card grid while editing or duplicating a product. The current product’s live preview remains in the editor.

Verification: PHP syntax check and `git diff --check` pass. Reloaded the Local edit page in Safari and confirmed the extra product card is absent from the accessibility tree and screenshot.

## 2026-11-16 — Preview card alignment

- Removed the gap below the live preview heading so the preview card begins level with the Product name input.

Verification: Reloaded the Local edit page in Safari and visually confirmed the top edges align. `git diff --check` passes.

## 2026-11-16 — Product description placement

- Moved Description / ingredients directly beneath Product name in the editor fields.

Verification: PHP syntax check and `git diff --check` pass. Reloaded Local in Safari and visually confirmed the new order and preview placement.

## 2026-11-16 — Description field style

- Changed the product description field to a bordered fieldset with a “Description” legend that matches Categories; ingredient details remain a future field.

Verification: PHP syntax check and `git diff --check` pass. Reloaded Local in Safari and visually confirmed the field style.

## 2026-11-16 — Base price field width

- Sized Base price and its attached pricing note to one column of the three-column product details row. Reduced the note text size slightly.

Verification: PHP syntax check and `git diff --check` pass. Reloaded the Local product editor in Safari and visually confirmed the narrower field and note.

## 2026-11-16 — Product availability beside price

- Placed Product availability to the right of Base price in the product editor, with compact weekday selectors that wrap within the available space. The two fields stack on narrow screens.

Verification: PHP syntax check and `git diff --check` pass. Purged the Local page cache and visually confirmed the side-by-side layout in Safari.

## 2026-11-16 — Abbreviated weekday selectors

- Shortened weekday labels in product availability and bakery-wide weekly closures to three-letter abbreviations.

Verification: PHP syntax check and `git diff --check` pass. Reloaded the Local editor and visually confirmed the abbreviated product availability labels.

## 2026-11-16 — Categories below product photo

- Placed the product category search and assignment controls directly below the photo picker in the editor’s right column.

Verification: PHP syntax check and `git diff --check` pass. Reloaded the Local editor and confirmed the existing Muffins assignment, category search, and add button are visible below the photo picker.


## 2026-11-16 — Product editor footer actions

- Closed the live preview wrapper before the photo picker so the existing closing tags correctly end the two-column editor before group pricing and form actions.
- Right-aligned the existing product action row below the complete editor. Categories remain directly below Product photo; field controls, column widths, and submit behavior are unchanged.

Verification: Local PHP 8.2.35 syntax check for `templates/catalog.php` and `git diff --check` pass. Reloaded the actual Edit Product page in Safari and inspected its rendered screenshot: Save Product and Cancel appear at the bottom-right below both columns, and Categories remains below Product photo. No product was saved. The referenced Bakery Plugin Features.rtf and Codex Instructions.rtf were not found in the repository or searched local document folders.

Next step: user review of the corrected editor; save-flow behavior was not exercised for this markup/CSS repair.


## 2026-11-16 — Category spacing below photo

- Added 16px top margin to Categories inside the product photo picker, preserving the existing columns and footer actions.

Verification: `git diff --check` passes. CSS-only change; no PHP changed. Visual runtime verification was not performed for this spacing adjustment.

Next step: review the extra spacing in the product editor.

## 2026-11-16 — Product editor footer alignment

- Left-aligned the existing Save Product and Cancel buttons in their shared footer row.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

## 2026-11-16 — Product schedule finish-date chip

- Added a compact calendar chip to catalog cards for products with a saved finish date.
- Positioned the chip in the upper-left corner of the product photo, opposite the hover action controls, and formatted the date using the WordPress site date format.

Verification: Refreshed the product catalog in Local using Safari and visually confirmed the finish-date chip on a scheduled product. `git diff --check` passes. PHP syntax checking was unavailable because PHP is not installed in the shell environment.

## 2026-11-16 — Abbreviated schedule chip month

- Changed the catalog schedule chip to display finish dates with a three-letter month, such as `Jan 1, 2027`.
- Kept the chip tooltip in the WordPress site date format.

Verification: `git diff --check` passes. PHP syntax checking was unavailable because PHP is not installed in the shell environment.

## 2026-11-16 — Product photo field label placement

- Styled the existing Product photo wrapper as a bordered field area and positioned its label over the border to match Categories and Description.

- Restored the white fill on the Product photo container while keeping the label itself free of a white background.

## 2026-11-16 — Product photo field geometry

- Matched the Product photo container’s margin, sizing, padding, and label line-height to the Categories field treatment while preserving its white container.

- Interrupted the container border behind the Product photo label using the container’s existing background, preventing the border from running through the text.

- Removed that masking approach and kept the label transparent; the Product photo field now leaves the top border clear behind the label without adding a text background.

## 2026-11-16 — Product photo preview spacing

- Added 4px of space between the live product preview and the Product photo area.

- Matched Product photo label sizing to the inherited Categories and Description legend size.

- Removed the forced Product photo pixel size so it uses the browser’s native legend sizing, matching Categories directly.

## 2026-11-16 — Product photo and Categories spacing

- Matched the screenshot’s vertical rhythm by keeping Product photo 16px below the live preview and moving Categories to 24px below the Product photo container.

## 2026-11-16 — Product photo label alignment

- Shifted the Product photo label 5px right so its text start aligns with the Categories label.

- Set Product photo typography to the catalog form’s explicit 15px size and 1.45 line-height so it matches the neighboring field labels.

## 2026-11-16 — Unified editor header sizing

- Set Product photo, Categories, and Description headers to the same explicit 16px size and 1.45 line-height.

- Included Product availability in the shared editor header sizing rule.

## 2026-11-16 — Product photo picker header spacing

- Added 5px of top padding inside the Product photo field so the dotted picker has more space below its header.

## 2026-11-16 — Base price unit display

- Removed the redundant “Per selected unit · optional default” hint beneath Base price.
- Added a non-editable grey unit label inside the Base price control, synchronized with Sold by (for example, `$2.87 each`).

## 2026-11-16 — Base price field styling

- Styled Base price as a bordered section matching Product photo, with its header on the border.
- Added top spacing so the editable price control sits comfortably below the header and retained the synchronized unit label.

- Matched the native fieldset border treatment used by Description, Product availability, and Categories: the grey top border remains, with only the label gap cleared behind each header.

- Replaced the visual masking workaround with actual runtime `fieldset`/`legend` elements for Product photo and Base price, so their borders behave exactly like the existing fields without a text background.

- Restored the shared 600 font weight and header color after the structural conversion.

## 2026-11-16 — Reusable editor section header style

- Added the reusable `.bo-form-section-header` class for consistent Product photo, Base price, Description, Product availability, and Categories headers.
- Applied the class to all product editor legends from the catalog script.

## 2026-11-16 — Equal price and availability field heights

- Stretched Product availability to match the Base price field height within their shared row.

## 2026-11-16 — Responsive weekday controls

- Changed Product availability weekday controls to a full-width responsive grid, using equal columns when space allows and wrapping as the field narrows.

## 2026-11-16 — Base price vertical spacing

- Moved the Base price control and pricing note 5px upward while preserving the field’s overall height, keeping Product availability aligned beside it.

- Moved the Base price contents another 5px upward while preserving the same overall height.

- Shifted Product availability contents up by the same 5px and preserved its total height so both boxes remain aligned.

## 2026-11-16 — Product seasonal schedule

- Added optional Start date and End date controls inside Product availability for seasonal product windows.
- Saved valid dates in product metadata; blank dates leave products available continuously. End dates earlier than Start date are normalized to the Start date.
- Added responsive two-column date controls that stack on narrow screens.

- Reduced the seasonal date picker controls to a more compact 160px maximum width and smaller input height.

- Increased the date picker selector specificity so the catalog-wide input sizing rules no longer override the compact dimensions.

- Reduced the date pickers again to 120px wide with tighter padding and 11px text.

- Restored full horizontal width and constrained only the vertical size to a 32px compact control.

## 2026-11-16 — Seasonal schedule guidance

- Styled blank date inputs in grey and added an explicit note that leaving both dates blank means year-round availability.
- Date text returns to the normal color as soon as a date is selected.

## 2026-11-16 — Seasonal schedule heading and compact inputs

- Added a small “Schedule Product (Optional)” heading below the weekday divider and above the date fields.
- Reduced date picker height to 27px.

- Increased the schedule heading to 14px and tightened surrounding spacing to preserve the availability box’s overall size.

## 2026-11-16 — Recurring schedule control

- Added a Recurring checkbox beside Schedule Product (Optional) and persisted its state for the upcoming recurring-schedule implementation.
- No recurring behavior has been applied yet.

## 2026-11-16 — White navigation panel

- Restored the green navigation panel with white text and icons, preserving the existing green active state and help-panel contrast.

Verification: `git diff --check` passes. Visual runtime verification was not performed.

Verification: `git diff --check` and PHP syntax checks pass. Browser interaction was not exercised.

Verification: `git diff --check` passes. Browser interaction was not exercised.

## 2026-11-16 — Pricing group summary under Base price

- Added a compact summary beneath Base price showing each existing pricing group and its current price.
- Shows “No pricing groups attached.” when no groups exist; values update as group prices are edited.

## 2026-11-16 — Pricing group picker chip

- Added a `+ Pricing Group` chip beneath the Base price pricing-group summary.
- Clicking it opens the future pricing-group picker; when no groups exist, it reports that none are available.

- Placed the chip on its own row directly beneath the “No pricing groups attached.” message.

- Reduced `+ Pricing Group` to the compact sizing used by the `+ Add category` chip.

- Reused the product-card `.bo-card-add-category` class directly, matching the actual `+ Category` chip dimensions and typography.

- Explicitly preserved the category chip’s bold 600 font weight on `+ Pricing Group`.

Verification: `git diff --check` passes. Browser interaction was not exercised.

Verification: `git diff --check` passes. Browser interaction was not exercised.

Verification: `git diff --check` passes. Browser interaction was not exercised.

Verification: `git diff --check` passes. PHP syntax and browser save behavior were not verified in Local.

- Removed the compensating bottom padding so both aligned boxes are 5px shorter along with the upward content shift.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. Browser rendering was not rechecked after this CSS/JS refactor.

Verification: `git diff --check` passes. Browser rendering was not rechecked after this structural correction.

Verification: `git diff --check` passes. CSS-only layout styling; visual runtime verification was not performed.

Verification: `git diff --check` passes. PHP was unchanged; browser interaction was not exercised.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

## 2026-11-16 — Product photo label styling

- Matched the Product photo label’s size, weight, and color to the Categories and Description labels.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

## 2026-11-16 — Responsive compact catalog cards

- Capped catalog grid columns at 280px, with the column count determined by available space instead of fixed desktop and tablet counts.
- Kept a single column on mobile, shrinking below 280px when necessary. Cards remain aligned to the left with the existing 18px gap.
- Removed the older grid overrides that stretched cards across the row.

Verification: Refreshed the product catalog in Local using Safari and visually confirmed the compact desktop cards. `git diff --check` passes. Mobile and tablet viewport rendering was not exercised; PHP was unchanged.

Next step: Review the new card width on phone and tablet screens.

## 2026-11-16 — Product photo chooser spacing

- Moved the dotted photo chooser 10px upward inside the Product photo field by reducing only its top padding.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

## 2026-11-16 — Catalog card selling rule placement

- Removed the selling-unit chip from the product photo on catalog cards.
- Moved the selling rule into the card body above the category and price divider, using the wording `Sold each · Ordered in multiples of 4.`

Verification: Refreshed the product catalog in Local using Safari and visually confirmed the selling rule above the category and price divider on both cards. `git diff --check` passes. PHP syntax checking is unavailable because PHP is not installed in the shell environment.

## 2026-11-16 — Centered catalog selling rule

- Centered the selling-unit and order-increment text above the category and price divider.

Verification: `git diff --check` passes. CSS-only change; visual runtime verification was not performed.

## 2026-11-16 — Category card popup

- Changed the catalog card category controls from an expanding in-flow panel to a compact popup layered over the card.
- Preserved the existing category fields and actions, added a short popup animation, and made the popup close when clicking elsewhere.

Verification: Refreshed the product catalog in Local using Safari, opened an existing category editor, visually confirmed the over-card popup, and confirmed it closes when clicking elsewhere. `git diff --check` passes. PHP was unchanged.

## 2026-11-16 — Distinct catalog navigation icons

- Changed Categories to a tag icon and Pricing Groups to a customer-group icon in the catalog sidebar.
- Added both icons to the plugin's fixed decorative icon set.

Verification: Refreshed the product catalog in Local using Safari and visually confirmed the distinct tag and customer-group icons in the sidebar. `git diff --check` passes. PHP syntax checking is unavailable because PHP is not installed in the shell environment.

## 2026-11-16 — Clearer Products navigation icon

- Replaced the small croissant navigation icon with a simple product-box icon in both dashboard and catalog sidebars.

Verification: Refreshed the product editor in Local using Safari and visually confirmed the product-box icon in the catalog sidebar. `git diff --check` passes. PHP syntax checking is unavailable because PHP is not installed in the shell environment.

## 2026-11-16 — Clear product schedule dates

- Added a compact `Clear Dates` chip beside the Recurring control in the product schedule editor.
- The control clears both the start and end date fields immediately while leaving the Recurring setting unchanged.

Verification: Refreshed the product editor in Local using Safari, confirmed the chip appears beside Recurring, and verified that it clears both populated date inputs. Reloaded afterward to restore the saved dates. `git diff --check` passes. PHP was unchanged.

## 2026-11-16 — Compact Clear Dates chip

- Reduced the Clear Dates control to a 20px pill with smaller type and tighter horizontal padding.
- Increased the chip font selector specificity so the dashboard's general button typography no longer overrides the 9px label.

Verification: Refreshed the product editor in Local using Safari and visually confirmed the smaller 9px label inside the compact chip. `git diff --check` passes. CSS-only refinement.

## 2026-11-16 — Product photo save crash

- Traced the product-save Bad Gateway response to a PHP-FPM segmentation fault during `media_handle_upload()` image processing.
- Changed Bakery Ordering photo uploads to store the validated original image as the WordPress attachment and product thumbnail without invoking Local's crashing image metadata generator.
- Removed the temporary save-stage logging after isolating the failure.

Verification: Reproduced the PHP-FPM crash with the selected photo, then saved the same edited product successfully through the revised upload path. The catalog displayed the uploaded chocolate-muffin image and the success notice. Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `git diff --check` passes.

## 2026-11-16 — Catalog schedule date popup

- Made the catalog finish-date chip interactive.
- Added a compact over-card popup containing the existing start and end date values plus a Save Dates action.
- Added a capability- and nonce-protected schedule-only save action that preserves the product's recurring setting.
- The popup closes when another card popup opens or when clicking elsewhere.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Preserve schedule chip colors

- Removed the unrequested hover color change from the newly interactive schedule chip and reset native button appearance so it retains its existing colors.
- Restored the original green text and icon color with enough selector specificity to override the dashboard's general button color rule.

Verification: `git diff --check` passes. Browser verification was intentionally skipped at the user's request.

## 2026-11-16 — Catalog add-product card

- Added a dotted-outline Add Product card at the end of the populated product catalog grid.
- Used a box-plus icon and connected the card to the existing add-product editor.
- Kept the card within the catalog's existing responsive 280px card grid for desktop, tablet, and mobile layouts.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `git diff --check` passes. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Product quantity included

- Added an optional Quantity included field to the product editor for recording the number of individual pieces in one selling unit, such as 20 pumpkin bars in one pan.
- Stored the value separately from Order increment so package contents and customer ordering multiples remain distinct.
- Arranged the product ordering fields in a responsive two-column layout that collapses to one column on narrow screens.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `git diff --check` passes. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Schedule chip hover colors

- Reversed the catalog schedule chip colors on mouseover to a green background with white text and calendar icon.

Verification: `git diff --check` passes. Browser verification was intentionally skipped at the user's request.

## 2026-11-16 — Dynamic product quantity wording

- Made the catalog order rule respond to the product's order increment and quantity included.
- Products ordered in multiples greater than one retain the ordered-in-multiples message.
- Products with an increment of one and a quantity included now identify their package contents, such as “Sold by pan. Pan includes 20 pieces.”
- Updated the live product preview to use the same wording while values are edited.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Card category assignment fix

- Added the missing handler for the product card's category assignment action.
- Creating a category from a card now creates or reuses the matching category, applies it to the selected product, and returns to the product catalog.
- Selecting an existing category from the same popup uses the same validated assignment path.
- The action retains the existing capability and nonce protections and validates both the product and taxonomy term.

Verification: Local PHP 8.2 syntax check passes for `bakery-ordering.php`; `git diff --check` passes. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Product card bottom alignment

- Anchored each catalog card's order rule, category, and pricing section to the bottom of the card body.
- Product titles can now wrap to a second line without pushing the bottom section out of alignment with neighboring cards.
- Limited the layout change to cards in the product catalog grid so the product editor's live preview is unaffected.

Verification: `git diff --check` passes. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Separate packaged-by unit

- Added a Packaged by selector separate from Sold by, allowing products such as danishes to be sold individually while packaged in a pan.
- Persisted the package unit independently and used it with Quantity included in the catalog card and live preview wording.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Packaged-by field sizing

- Styled Packaged by as a full-size select matching Sold by.
- Kept it in the product ordering row and made that row responsive from three columns to two and then one on narrower screens.

Verification: `git diff --check` passes. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Packaged product card wording

- Updated packaged product card and live-preview wording to say “Packaged in [unit] of [quantity].”
- Products without a Packaged by value retain the existing “[unit] includes [quantity] pieces” wording.

Verification: Local PHP 8.2 syntax check passes for `bakery-ordering.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-16 — Switch product categories from cards

- Added an existing-category selector to the category edit popover on product cards.
- Switching a category now replaces the product's current category while preserving the existing rename and remove actions.
- The selector receives focus when the popover opens for a faster card-view workflow.

Verification: Local PHP 8.2 syntax checks pass for `bakery-ordering.php` and `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. Browser and screenshot verification were intentionally skipped at the user's request.

## 2026-11-17 — Product category filter

- Added a labeled category dropdown above the product grid, populated from existing catalog categories with All categories as the default.
- Filters cards immediately, supports products assigned to multiple categories, and shows an accessible result count and an empty-result message. Uncategorized products remain visible under All categories.
- Added responsive styling and an explicit hidden-card rule; the Add Product card stays available while filtering. Preserved existing uncommitted work.

Verification: Local PHP 8.2 syntax check passes for `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` pass. An isolated JavaScript check of the actual filtering block passes for all categories, single and multiple category membership, empty results, and resetting the selection. WordPress browser/runtime verification was not performed.

Next step: Review the dropdown in Local and choose the next filter/icon controls.

## 2026-11-17 — Taller category filter dropdown

- Increased the category dropdown to a minimum height of 48px with more vertical padding for a roomier app-style control on desktop and mobile.

Verification: `git diff --check` passes. Browser verification in Local was not performed.

Next step: Review the control height in Local.

## 2026-11-17 — White category dropdown

- Removed native select appearance from the category filter so its white background renders consistently, and added a theme-colored dropdown chevron.

Verification: `git diff --check` passes. Browser verification in Local was not performed.

Next step: Review the dropdown appearance in Local.

## 2026-11-17 — White expanded category menu in Safari

- Confirmed in Local that Safari's native expanded select menu remained gray despite the white closed control.
- Replaced the native popup with a plugin-styled white listbox and matching trigger, preserving the category filtering behavior.
- Added keyboard navigation with arrow keys, Home/End, Enter/Space, Escape, and dismissal on outside click or focus leaving the picker.

Verification: `node --check assets/js/catalog.js` and `git diff --check` pass. Opened the updated category dropdown in Safari on Local and visually confirmed the expanded menu has a white background.

Next step: Review further product filter controls.

## 2026-11-17 — Category dropdown height adjustment

- Reduced the styled category dropdown trigger minimum height from 48px to 43px and its total vertical padding by 5px.

Verification: `git diff --check` passes. Browser verification was not performed for this spacing adjustment.

Next step: Review the adjusted height in Local.
## 2026-11-17 — Dynamic product search

- Added a product-name search field on the same filter row as the category dropdown.
- Search filters cards as the user types and combines with the selected category; result counts and the empty state update accordingly.

Verification: `node --check assets/js/catalog.js` and `git diff --check` pass. WordPress browser verification was not performed.

Next step: Review the combined category and search filters in Local.

## 2026-11-17 — Right-aligned product search

- Right-aligned the search control beside the category dropdown.
- Removed the placeholder text and added an inline search icon inside the white input.

Verification: `git diff --check` passes. Browser verification was not performed for this styling adjustment.

Next step: Review the filter row in Local.

## 2026-11-17 — Fluid product card grid

- Changed the product grid to use fluid columns that stretch cards across the full catalog width.
- Cards now fill available space to the right edge of the container and collapse to a single full-width column on mobile.

Verification: `git diff --check` passes. Browser verification was not performed for this layout adjustment.

Next step: Review the responsive card widths in Local.

## 2026-11-17 — Consistent filtered card widths

- Kept empty grid tracks when category or search filters reduce the visible products, preventing one or two results from expanding to half or all of the container.
- Retained the single-column mobile layout.

Verification: `git diff --check` passes. Browser verification was not performed for this layout adjustment.

Next step: Review filtered card widths in Local.

## 2026-11-17 — A–Z product sort control

- Added a round A–Z sort button immediately to the left of the product search field.
- Clicking it orders product cards alphabetically by name while keeping the Add Product card at the end.

Verification: `node --check assets/js/catalog.js` and `git diff --check` pass. Browser verification was not performed.

Next step: Review the sort control in Local.

## 2026-11-17 — Adjacent sort and search controls

- Grouped the A–Z button and search field so the sort button remains directly to the left of the search bar.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Filter icon weight and scale

- Increased the recent clock icon slightly.
- Replaced the A–Z text glyph with a heavier paired-arrow SVG so both sort controls share a consistent visual weight.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Refined recent icon

- Replaced the rough CSS clock construction with a clean inline SVG clock for sharper, consistent rendering.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Reference-matched recent icon

- Replaced the text glyph in the recent-sort button with a compact CSS clock icon to match the supplied reference image.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Centered recent sort icon

- Centered the enlarged recent-sort glyph within the circular button using a full-size flex wrapper.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Recent sort and clear filters

- Added a recently added sort control beside the existing A–Z option, using each product’s creation date.
- Added a Clear filters action to reset category, search text, and sort state in one click.

Verification: `node --check assets/js/catalog.js`, PHP syntax check, and `git diff --check` pass. Browser verification was not performed.

Next step: Review the expanded filter controls in Local.

## 2026-11-17 — Enlarged recent sort icon

- Increased the clock-style icon inside the recently added sort button for better visibility.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Enlarged sort glyph

- Increased the icon inside the 30px sort button while leaving the circle size unchanged.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Smaller sort button

- Reduced the entire circular sort button from 36px to 30px and adjusted its vertical offset to stay centered with the search input.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Sort glyph visual scaling

- Added an explicit scale transform to the sort glyph so its smaller size is visible across fallback fonts.

Verification: `git diff --check` passes. Browser verification was not performed.

Next step: Review the filter controls in Local.

## 2026-11-17 — Compact sort icon

- Replaced the A–Z text on the sort control with a compact vertical sort icon.
- Reduced the circular button to 36px and aligned it vertically with the search input.

Verification: `git diff --check` passes. Browser verification was not performed.

Next step: Review the compact sort control in Local.

## 2026-11-17 — Sort icon refinement

- Replaced the previous sort glyph with a clearer paired up/down arrow icon.

Verification: `git diff --check` passes. Browser verification was not performed.

Next step: Review the updated icon in Local.

## 2026-11-17 — Smaller sort glyph

- Reduced the sort glyph size to 18px while preserving the 36px circular button and its alignment.

Verification: `git diff --check` passes. Browser verification was not performed.

Next step: Review the icon scale in Local.

## 2026-11-17 — Further reduced sort glyph

- Reduced the sort glyph to 15px.

Verification: `git diff --check` passes. Browser verification was not performed.

## 2026-11-17 — Product count placement

- Moved the dynamic product count beneath the category dropdown on the left side of the filter row.
- Kept the search field aligned to the right on wider layouts and stacked responsively on smaller screens.

Verification: `git diff --check` passes. Browser verification was not performed for this layout adjustment.

Next step: Review the filter row in Local.
## 2026-11-17 — QBO product CSV import

- Added an administrator-only QBO CSV import form to the product catalog.
- Imports the QBO product/service export into plugin products, using Sales Description as the product name, Product/Service Name as the fallback name, SKU when supplied, Price as the base price, and Category as the plugin category.
- Existing products with a matching SKU are updated instead of duplicated. Invalid files and malformed headers receive an error notice; the result reports imported and skipped rows.

Verification: Local PHP 8.2 syntax checks pass for bakery-ordering.php and templates/catalog.php; git diff --check passes. The supplied CSV header was inspected against the importer mapping. The import was not executed in WordPress Local.

Next step: Run the import in Local and review the created products before adding any field-specific enhancements.

## 2026-11-17 — Wholesale Customer Management

- Specified the dedicated application page and the approval, pricing, tax, audit, WooCommerce, and standing-order workflows in [Customer Management](CUSTOMER-MANAGEMENT.md). Both requested RTF references were unavailable.
- Added the application shortcode, administrator Customers directory and profiles, wholesale role and access check, pricing-group and tax designations, and change history. Updated the Mac Studio setup instructions.
- Verified syntax with Local PHP 8.2. A rollback-only WP-CLI smoke test against Local WordPress passed for application creation and duplicate handling, pending access, authorization, approval, pricing-group and tax saves, stale saves, directory filters, and suspension. Browser verification and email delivery were outside the smoke test.

Next step: Publish the application shortcode on its dedicated page in Local and verify the browser and Mailpit flow. Resolve the pricing and tax decisions before integrating WooCommerce checkout.

## 2026-11-17 — Manager-added wholesale customers

- Added **Add Customer** to the Customers directory. Authorized administrators can immediately approve a customer using a business name and email. New WordPress accounts receive the setup email. Existing accounts retain their roles, and accounts with a wholesale profile open for review.
- The new profile records the manager in history and opens for pricing and tax changes. Updated the customer specification, README, and Mac Studio handoff.
- PHP 8.2 syntax checks, `git diff --check`, and rollback-only WordPress smoke tests in Local passed for both application and direct-add flows. Direct-add checks covered screen rendering, administrator authorization, nonce enforcement, setup email invocation, existing account linkage, and repeated submissions. Browser interaction and email delivery were outside the smoke test.

Next step: Review the add form in the Local browser and verify setup email delivery in Mailpit.

## 2026-11-17 — Customer add form fatal error

- Replaced the admin-only `submit_button()` call in the front-end Add Customer form with a dashboard-native submit button.
- Confirmed the Add Customer Dashboard form renders under a Local administrator without the fatal error. PHP syntax and diff checks pass.

## 2026-11-17 — Customer profile fatal error

- Replaced the remaining admin-only `submit_button()` call in the customer profile with the Dashboard-native save control.
- Confirmed the added customer profile renders against Local WordPress with its customer ID and save form. PHP syntax and diff checks pass.

## 2026-11-17 — Customer card view

- Replaced the customer directory table with responsive customer cards showing business, email, status, initials, and a profile link.
- Added a styled empty state for searches with no matches.

## 2026-11-17 — Broad customer search

- Replaced the narrow name/email filter with a customer search field that matches WordPress login, email, display name, nicename, and any stored user metadata. This covers business, contact, phone, and future WooCommerce billing fields without adding duplicate customer records.

## 2026-11-17 — Customer search control

- Enlarged the customer search field and matched the catalog search styling with an embedded magnifying-glass icon, placeholder guidance, and responsive sizing.

## 2026-11-17 — Live customer search

- Added instant card filtering as the customer types, matching business, contact, email, display name, and other indexed customer text on the current result page.
- The existing form submission still performs the broad server-side search across all WordPress user metadata for records outside the current page.

## 2026-11-17 — Customer search asset loading

- Fixed the Customers route so it loads the shared catalog JavaScript before rendering. This enables the live card filtering behavior on the Dashboard route.
- PHP and JavaScript syntax checks plus diff checks pass.

## 2026-11-17 — Inline live customer filter

- Added a self-contained input listener to the rendered Customers view so cards filter on every keystroke, independent of external asset timing.
- PHP syntax and diff checks pass.

## 2026-11-17 — Customer card hidden state

- Fixed card CSS so live search can hide nonmatching cards instead of the cards remaining visible beneath the empty-state message.

## 2026-11-17 — Customer card contact details

- Reworked customer card details into a clean contact block beneath the business name, with muted person, phone, and email icons.
- Replaced the outlined contact icons with solid gray person, phone, and email silhouettes.
- Added an Add Customer card to the directory grid using the same dashed-card styling as the catalog’s Add Product card.
- Replaced the customer card’s View customer text/arrow footer with an Order History shortcut chip on the left and a standard magnifying-glass profile link on the right.
- Tightened customer-card footer spacing and linked the Order History chip directly to the customer profile’s order-history section.
- Added a three-second hover preview to each customer card’s Order History chip. The interactive latest-order card remains open while hovered or focused and links to a plugin-styled Order details Coming soon screen.
- Reduced the latest-order preview delay to two seconds and added a 350ms hover-intent grace period so the pointer can cross into the popup without dismissing it.
- Shortened the latest-order hover delay again to 1.5 seconds while retaining the popup-entry grace period.
- Assigned each customer’s placeholder order a stable, distinct order number derived from the WordPress user ID so sample orders do not collide during future order-number search work.

## 2026-11-17 — Customer history tabs and sample order

- Split the customer profile history area into Profile activity and Order history tabs so account changes are not confused with purchases.
- Added one clearly labeled sample order card to every customer for layout review. Real order queries and order detail access remain planned and are not implemented.
- Made Order history the first and default customer-history tab; Profile activity is available as the secondary tab.
- Changed the order-card chip to display the order type. One-time, recurring, and standing-order chips have distinct color treatments ready for future real order data.
- Added disabled flag and refund action icons to the lower-left of the sample order card, using the product-card hover-tool style. The View order button remains on the lower right; these actions are visual placeholders only.
- Made the order actions permanently visible. The flag uses the standard WordPress icon in white on red; the refund action uses WooCommerce’s native refunded-order icon in white on gray.

## 2026-11-17 — Duplicate empty-state message

- Updated the shared live-search script to reuse the Customers view's existing empty-state element, preventing duplicate “No customers match that search” messages.

## 2026-11-17 — Customer search empty-state spacing

- Increased bottom padding on the live-search empty state so the message has balanced space before its lower dotted boundary.

## 2026-11-17 — Empty-state visual balance

- Set a minimum height and centered layout for the live-search empty state so the message has equal breathing room above and below the text.

## 2026-11-17 — Empty-state visibility

- Added an explicit hidden-state rule for the live-search message so it only appears when no customer cards match.

## 2026-11-17 — Empty-state optical centering

- Switched the live-search empty state to explicit flex centering with a controlled line height so the message sits evenly within its box.

## 2026-11-17 — Empty-state inline centering

- Applied the empty-state dimensions and flex alignment directly when the live message is created, ensuring the text remains centered even when cached stylesheet rules are present.

## 2026-11-17 — Rendered customer empty state

- Added the live-search message to the server-rendered customer markup as a hidden element. The input listener now toggles a stable element instead of depending on creating it at runtime.

## 2026-11-17 — Customer profile redesign

- Rebuilt individual customer pages with a profile summary, grouped account details, a three-column wholesale settings row, a right-aligned save action, and card-style audit history.
- Verified the redesigned profile visually in Local Safari. PHP syntax and diff checks pass.

## 2026-11-17 — Customer phone number

- Added an optional phone number to wholesale applications, manager-created customers, profile editing, customer cards, search text, and audit history.
- Phone entry formats live as `(999) 999-9999`. Server-side normalization accepts ten digits or eleven digits beginning with `1`, removes that country code, and stores the normalized U.S. format.
- PHP and JavaScript syntax checks, diff checks, and Local formatter checks pass.

## 2026-11-17 — Customer display names and usernames

- New WordPress/WooCommerce users now use the business name as their display name, falling back to the contact name when business name is blank.
- Business name is optional throughout customer creation and profile editing. Customer cards and profiles use the same fallback.
- Replaced UUID usernames with readable, unique usernames derived from the business or contact name. WordPress includes this fixed username in its standard setup email, where the customer chooses a password.

## 2026-11-17 — Tax-exempt form uploads

- Added PDF, JPG, and PNG tax-exempt form uploads to the customer profile’s Wholesale settings area.
- Files use the WordPress Media system, remain linked to the WordPress customer ID, can be replaced, and appear in profile history.
- Uploads require customer-management and media-upload capabilities and reuse the existing customer nonce.
- Fixed the upload interaction so selecting a file immediately submits the customer profile and displays an “Uploading…” state; the control no longer waits silently for the separate Save customer button.
- Added a compact red delete control beside the current filename. Deletion requires confirmation, permanently removes the Media Library attachment, and is recorded in customer history.
- The tax-exempt form controls now appear only when the customer’s Tax status is Exempt and update immediately when that selection changes.
- Fixed a front-end fatal error caused by calling the admin-only `hidden()` helper; the profile template now renders the native `hidden` attribute directly.

Launch blocker: move tax-exemption certificates to private storage with protected downloads before sensitive documents or production launch. The current Media Library upload is approved only for non-sensitive testing.

## 2026-11-17 — Customer contact name

- Added required contact name capture to wholesale applications and manager-created customers.
- Added editable business and contact fields to customer profiles, displayed contact names on cards, and included these changes in profile history.
- PHP syntax and diff checks pass. Existing profiles without a contact name fall back to the linked WordPress display name until the profile is edited.

## 2026-11-17 — Customer workspace styling

- Restyled the Dashboard Customers area to use the catalog workspace visual language, including the bakery panel, green actions, rounded filters, customer table, profile form, responsive layout, and shared Dashboard navigation.
- Removed the separate admin customer workspace route from the visible plugin menu. Customer management remains available within the plugin Dashboard.
- PHP syntax checks and `git diff --check` pass. Live visual verification requires the Local site to be running.

## 2026-11-17 — Customer action placement

- Moved **Add Customer** into the customer panel header, aligned to the right beside the directory title. Added a stacked mobile layout.
- PHP syntax and diff checks pass.

## 2026-11-17 — Customers inside the plugin Dashboard

- Moved the customer workspace into the existing front-end plugin Dashboard with a Customers navigation item, directory, profiles, and Add Customer flow.
- Customer actions retain nonce and capability checks. Successful saves and direct additions return to the Dashboard customer route. The WordPress admin page is no longer a separate customer workspace.
- PHP syntax checks and `git diff --check` pass. Browser verification remains pending.
## 2026-11-17 — Active and inactive catalog products

- Added a **Make Inactive** action below Save Dates in each dated product card’s schedule popover, with **Make Active** available for restoring inactive products.
- Active products remain at the top of the catalog; inactive products appear below a labeled divider and use a subdued card treatment.
- Category filtering, dynamic product search, and both sort modes operate across both sections while preserving the active/inactive split and hiding the divider when no inactive results match.
- Editing an inactive product preserves its inactive status. The catalog subtitle now reports active and inactive totals.
- Product status changes retain the existing manager capability and nonce protections.

## 2026-11-17 — Inactive product card label

- Replaced the persistent end-date label on inactive product cards with an **INACTIVE** pill.
- The pill retains the schedule popup, date editing, and **Make Active** action, including when an inactive product has no end date.

## 2026-11-17 — Seasonal product status automation

- Products with a future start date automatically remain inactive until that date; products automatically move inactive after their end date passes.
- Schedule-driven inactive products return to Active when their start date arrives, while manually inactive products without a future start date remain inactive.
- **Make Active** now checks the entered end date in the browser and on the server. An expired date blocks activation and instructs the manager to update the dates first.

## 2026-12-09 — Shared customer sidebar

- Dashboard and Product Catalog now render the same sidebar, preserving the brand, menu order, and View As control. Only the active menu item changes during navigation.
- Scoped customer card link styles so loading the catalog stylesheet no longer changes the app shell font, alignment, or logo sizes.
- PHP syntax checks passed for the workspace and Local plugin source. The Local files were updated in place. Visual comparison in the browser remains pending.

## 2026-12-09 — Customer catalog and cart draft

- Show active products of either type with customer cards and a shared cart drawer.
- Cart and standing order drafts persist in the same browser for the current account. Checkout, standing order scheduling, and account-based product filtering are pending.

## 2026-12-11 — Wholesale access and WooCommerce visibility

- Restricted the customer dashboard, catalog, product cards, and browser-local cart draft to approved accounts with the Wholesale Customer capability. Administrators retain the customer preview and see catalog management controls in admin view only.
- Synced active wholesale products as private WooCommerce products and blocked retail purchases of linked wholesale products. Inactive linked products use draft status. Status updates run on save and hourly through WP-Cron, with an upgrade check in WordPress Admin for existing stores.
- Fixed the dashboard preview link. Plugin activation registers the wholesale role and schedules catalog maintenance. Deactivation clears the schedule. Uninstall also removes the sync marker and preserves customer and product records.
- Updated the QuickBooks CSV import and WooCommerce documentation. Recorded open decisions about customer catalog pricing, import sync, and seasonal recurrence in PROJECT.md.
- Local verification covered authenticated and anonymous dashboard requests, the shortcode, administrator controls and form permissions, the preview link, product search and public Store API results, direct wholesale product URLs, retail and wholesale add-to-cart requests, and date transitions through the scheduled hook. A catalog render left product status untouched. PHP syntax and whitespace checks passed.

### Next session

- [ ] Upload a QuickBooks Online products/services CSV in Local. Check that a new SKU creates a catalog record, reimporting that SKU updates it, and saving the catalog product syncs its details to WooCommerce. Confirm whether the import should sync details automatically before changing that behavior.
- [ ] Complete a retail checkout with a test product in Local.
- [ ] Test the approved customer’s cart and standing order draft in a browser, including persistence after a reload.
- [ ] Test activation, deactivation, and uninstall on a disposable Local site. Confirm the role and scheduled job are set up on activation and customer and product records survive uninstall.

## 2026-12-11 — Side cart controls

- Removed the standing order draft tab and drawer-specific switching. The catalog standing-order action still saves to the existing browser draft. Added quantity steppers that honor product order increments, line totals, trash buttons, and a confirmed Clear Cart action.
- Local PHP 8.2 lint, JavaScript syntax, and whitespace checks passed. A Node check with a mock DOM and storage covered quantity validation, totals, removal, reload persistence, clear cancellation and confirmation, and standing draft isolation.
- Next step is to run the approved wholesale account flow in Local and check keyboard navigation, a narrow mobile viewport, and the browser console. The Local catalog redirected to WordPress sign-in.

## 2026-12-11 — Side cart product thumbnails

- Show 52px thumbnails from bakery product featured images. Missing images, failed loads, and older saved cart items use the same-size initial placeholder. Cart records can store an optional image URL.
- Local PHP 8.2 lint, JavaScript syntax, and whitespace checks passed. A Node check with mock DOM and storage exercised thumbnails, failed loads, unsupported URLs, legacy items, reload, quantity changes, removal, and Clear Cart.
- Next step is to verify layout, keyboard navigation, and the console in Local with an approved wholesale session. The Local HTTP probe could not connect from the shell, and the previous browser attempt reached WordPress sign-in.

## 2026-12-11 — Side cart footer

- Pinned the estimated subtotal, Clear Cart, and disabled View Cart and Checkout actions below the scrolling items. Recorded the open question about the third action in PROJECT.md.
- Local PHP 8.2 lint, JavaScript syntax, and whitespace checks passed. A PHP render with WordPress stubs verified the control order and disabled buttons. A Node check with mock DOM and storage verified the subtotal, quantity changes, Clear Cart cancellation and confirmation, and the empty state.
- Next step is to verify the approved wholesale flow in Local, including a long cart, a narrow viewport, keyboard navigation, and console output. The Local HTTP probe could not connect from the shell.

## 2026-12-11 — Customer WordPress display name choice

- Added a required contact-name or business-name choice when creating a new wholesale WordPress user. The selected value becomes the WordPress display name. Existing accounts keep their current display name.
- PHP syntax checks passed for the customer handler and form, and git diff --check passed. Local user creation was not runtime-tested.
- Next step is to create a test customer in Local using each display-name choice and confirm the WordPress Users list shows the selected value.

## 2026-12-11 — Existing customer display name choice

- Added a WordPress display-name choice to the existing customer profile. Saving the profile now uses the selected contact or business name and records the choice in the customer profile history.
- PHP lint passed for the profile template and customer handler, and git diff --check passed. Local profile editing was not runtime-tested.
- Next step is to change each display-name choice on an existing test customer in Local and confirm the WordPress Users list reflects it.

## 2026-12-11 — Display-name update error handling

- The existing customer profile now reports WordPress errors from updating the account display name instead of silently redirecting as if the update succeeded.
- PHP syntax and whitespace checks passed. The WordPress Users list was not runtime-tested in Local.
- Next step is to save each display-name option on a test profile and verify the Name column in WordPress Users.

## 2026-12-11 — Avoid username validation when changing display name

- Changed the existing customer display-name update to write only the WordPress users-table display_name field and clear the user cache. This avoids revalidating an established account's username while applying the profile's selected display name.
- PHP syntax and whitespace checks passed. The affected account was not available for runtime verification in Local.
- Next step is to save the display-name choice and verify the WordPress Users Name column for the affected account.

## 2026-12-11 — WordPress Users Name column

- Confirmed in the installed WordPress source that the Users Name column reads first and last name metadata. New accounts and existing customer saves now populate those fields so the selected name appears as entered. Saving an existing customer replaces the WordPress first and last name fields with the selected name in the first name field.
- PHP lint and whitespace checks passed. Confirm the result by saving an existing customer in Local and checking Users.

## 2026-12-11 — Customer display name form controls

- Gave the text fields and display name radios independent labels. The profile explains that Save applies the choice to WordPress Users.
- PHP lint and whitespace checks passed. The Local HTTP endpoint was unreachable, so an authenticated save and Users list check remain pending.

## 2026-12-11 — QuickBooks catalog import and product taxability

- Added a read-only QuickBooks details panel, a Taxable product checkbox, and per-row QuickBooks import and preview results.
- Verified with Local WordPress and WooCommerce in rolled-back database transactions. The supplied CSV preview showed 74 creates and 8 skips, split into 61 Wholesale and 13 Wholesale Donuts products, and reported the cleanup of item 2052. A test import created 74 linked taxable products and assigned SKU 1001-1 when 1001 was occupied. Re-import updated all 74 without duplicating products, changed only the one edited price, and preserved inactive status, unit, photo, description, and taxability. The rendered editor and product save handler also passed the Taxable checkbox check.
- PHP syntax and whitespace checks passed. After explicit authorization, imported the original CSV into Local permanently: 74 created, 8 skipped, and 0 errors. A fresh WordPress process verified all 74 unique two-way WooCommerce links, names, SKUs, prices, categories, publication statuses, and taxable settings. A re-import preview showed 74 updates and 0 creates.
- Uploaded the original CSV in the Local admin UI with Preview only checked. The results table showed 74 updates, 8 skips, 0 creates, and 0 errors. Before and after database fingerprints matched for bakery and WooCommerce product records, metadata, term relationships, and categories.
- Added Dismiss to QuickBooks preview results. Verified in Local Safari that clicking it hides the table, leaves Products open, clears the results URL parameter, and focuses Preview only. PHP and JavaScript syntax checks passed.

## 2026-12-11 — Editable QuickBooks preview

- Made names and base prices editable for rows marked Create or Update. Import products applies the reviewed CSV and edits through the existing importer. A blank base price on an update keeps the existing price. Dismiss leaves the catalog untouched.
- In Local Safari, uploaded the original CSV, entered a test name and price in the preview, then dismissed the edits. The Local WordPress apply handler separately passed a rolled-back import test with 74 updates and 8 skips, including WooCommerce name and price changes, blank-price preservation, and rejection of invalid edits. PHP and JavaScript syntax checks and whitespace checks passed.

## 2026-12-11 — Catalog SKU search and QuickBooks upload dialog

- Catalog search matches names and SKUs for administrators and wholesale customers. Customer catalog cards display the SKU when available.
- Replaced the inline QuickBooks upload controls with one button that opens a rounded dialog showing the selected filename and a preview choice. Preview only starts checked.
- Verified in Local Safari that SKU 2052 returned the same single product in the admin and customer preview views. The dialog displayed the whole filename, changed its action when Preview only was toggled, and submitted a preview showing 74 updates, 8 skips, and 0 errors. Direct import was not submitted. PHP and JavaScript syntax checks and whitespace checks passed.
- Verified the complete Import dialog flow in Local Safari. Edited the preview name and price for SKU 6008, applied the import, and confirmed the edits in both linked records. The import reported 74 updates, 8 skips, and 0 errors. The snapshot rollback hit PHP's memory limit, so restored the original name and price from the CSV and audited all 74 names, prices, and WooCommerce links. Import timestamps were not restored.

## 2026-12-11 — Skip duplicate QuickBooks SKUs

- Preview and import now skip incoming item codes already used as a SKU in Bakery Ordering or WooCommerce. The row names the catalog with the conflict, or identifies an earlier row in the same CSV that claimed the SKU. SKU suffixes are no longer assigned.
- Verified in Local Safari that the original CSV preview showed 82 skips, 0 creates, 0 updates, and 0 errors, including a reason naming both catalogs. In a rolled-back Local test, both preview and real import recognized Bakery-only, WooCommerce-only, and same-file conflicts and created only the unique SKU. PHP syntax and whitespace checks passed.

## 2026-12-11 — Bulk product editor

- Added an administrator Bulk Edit dialog with editable names, prices, categories, units, order increments, included quantities, and packaging types. Added row selection, select all, and delete buttons styled like the cart delete control. Saves sync edited products to WooCommerce.
- Verified the dialog renders in Local Safari with all requested fields and packaging controls. PHP and JavaScript syntax checks and whitespace checks passed. The browser was left on the open Bulk Edit dialog for review.
- Updated the Bulk Edit deletion controls: row checkboxes select products, and the bottom delete action appears only after selection. The Local dialog now opens with no visible delete action. PHP and JavaScript syntax and whitespace checks passed.

## 2026-12-11 — Add options from Bulk Edit

- Added inline creation for categories, selling units, and packaging types. Adding an option saves it to the catalog choices, selects it in the current row, and leaves Bulk Edit open. Product assignments are applied through Save changes.
- Verified in Local Safari that Add Option opened the selling unit dialog, reused an existing option, and selected it in the current row. A rolled-back Local server check covered creating all three option types, reusing an existing category, and rejecting blank names. PHP and JavaScript syntax and whitespace checks passed.
- Added space below Add Option and Add Category, and inspected a dropdown in Local Safari. Tested all three option creators and the Bulk Edit save handler together in Local, reloaded the saved product assignments, and verified the linked WooCommerce selling unit and category. Confirmed the database rollback removed the temporary product, WooCommerce link, and options. PHP syntax and whitespace checks passed.
- Reduced the space after Add Option and Add Category by replacing the blank dropdown row with a native separator. PHP syntax and whitespace checks passed. The revised spacing was not visually verified in Local.
- Added a discard confirmation for unsaved Bulk Edit fields when closing with Cancel, the close button, or Escape. Declining keeps edits in place. Confirming resets the form and closes the dialog. JavaScript checks covered all three paths and closing without edits. The Local Safari check was interrupted before the confirmation could be exercised.
- Narrowed Price, Order increment, and Quantity included in Bulk Edit and added photo pickers before Product name. Selected photos preview immediately and upload on Save changes through the existing image validation. Photo-only edits send no product fields, and selected photos count as unsaved edits. Verified the controls and multipart form render for every current product in Local. PHP and JavaScript syntax and whitespace checks passed. A browser upload was not submitted.
- Gave the Bulk Edit option menus a small bottom inset and replaced the default croissant with the first letter of the product name on a neutral tile. Existing photos and selected replacements still display in the photo column. PHP and JavaScript syntax and whitespace checks passed. Verified the updated Bulk Edit controls rendered in Local Safari. The browser timed out before visual inspection of the open menu.
- Moved the Add Product card to the first slot in the admin product grid. Verified that it renders first in Local and stays first after sorting, including when inactive products are present. PHP and JavaScript syntax and whitespace checks passed.

## 2026-12-11 — QuickBooks category mapping and recategorization

- Added a filterable item-code map for Donuts, Muffins, Pastries, Cookies & Bars, Bread & Bagels, Breakfast & Sandwiches, and Deli, plus the ordered case-insensitive name fallback. The CSV Category column is ignored; unmatched products remain uncategorized and show “needs category.”
- New imports default to Wholesale, and matched updates preserve product type. Import results show the type alongside the mapped category. Product categories are replaced with the mapped category on import and synchronized to WooCommerce. A matching product can update its own SKU; unrelated SKU conflicts remain skipped.
- Added an administrator-only, nonce-protected, preview-first action for recategorizing existing QBO-coded products (or products with a numeric SKU when no QBO code exists). It fills a missing product type with Wholesale, reports old/new categories and flags, syncs each product with per-product error reporting, and cleans up unused legacy terms. WooCommerce terms are deleted only when empty and marked as plugin-created; terms whose usage cannot be verified are retained.
- PHP lint passed for `bakery-ordering.php`, `includes/qbo-import.php`, and `templates/catalog.php`; `node --check assets/js/catalog.js` and `git diff --check` passed. An isolated importer preview using 74 mapped codes and 8 skip rows returned 74 creates, 8 skips, 0 errors, with category counts Donuts 13, Muffins 21, Pastries 8, Cookies & Bars 9, Bread & Bagels 9, Breakfast & Sandwiches 7, and Deli 7. Keyword fallback examples (“Maple Bar,” “Sourdough Loaf,” and “Mystery Item”) passed. A separate preview check confirmed a matched product can update its own SKU while an unrelated Bakery Ordering SKU is skipped.
- The original CSV was not present in the attachments, so the actual CSV import and its preview counts were not re-run. The Local PHP CLI could not connect to MySQL, but Local Safari was available. Its admin recategorization preview reviewed 63 products with no flags; applying it updated all 63 Bakery Ordering categories and synced their WooCommerce products. The WooCommerce category filters showed 63 linked products across Donuts 13, Muffins 16, Pastries 6, Cookies & Bars 8, Bread & Bagels 8, Breakfast & Sandwiches 5, and Deli 7. The old Bakery Ordering terms Wholesale and Wholesale Donuts were deleted. WooCommerce Wholesale remained because other store products still use it; WooCommerce Wholesale Donuts was kept because its plugin ownership marker is absent.
- Retail product save/sync and actual CSV import/re-import remain unverified in Local.

Next step: provide `ProductsServicesList_HOS_Bakery_LLC_12_11_2026.csv` if the real CSV preview/import counts still need confirmation.

## 2026-12-11 — Quick product end-date control

- Added a small calendar button at the upper-right of every admin product card. It opens the existing start/end date editor, including for products with no assigned dates; products with an end date show the date in an expanded pill.
- Kept customer cards on their separate display path. They show the end-date label only when an end date is assigned.
- PHP and JavaScript syntax checks and `git diff --check` passed. Local browser verification was not performed.
- Enlarged the circular date button slightly and refined the shared calendar icon with dot dates.

## 2026-12-11 — Standing Orders settings and closures

- Added the Standing Orders submenu in WordPress Admin with placeholder scheduling settings and editable single-day or inclusive multi-day closure rows. Added site-timezone cutoff and lock helpers and a filterable clock.
- PHP lint and whitespace checks passed. In the Local WordPress runtime, rendered the admin template and exercised saves in a rolled-back transaction. Covered access and nonce denials, settings validation, closure creation/edit/delete, invalid date rejection, cutoff shifts across adjacent closures, daylight saving time, and locking at the cutoff. Browser interaction was not tested.
- Next step is the private standing-order data model and shared delivery query. Documented the customer screen design and open scheduling decisions in PROJECT.md.

## 2026-12-11 — Standing Orders data model and delivery query

- Registered private standing-order records and their metadata. Added recurring schedule validation and the shared owner-scoped delivery query with pending previews, one-off overrides, closure flags, site-timezone cutoffs, and base-price estimates.
- Verified in Local WordPress with temporary records inside a rolled-back transaction. Covered manager and owner access, cross-customer and unauthorized denials, invalid schedules, recurrence, date bounds, pending and inactive states, adjustments, skips, closure resolution, exact cutoff, changed catalog increments, and missing prices. Confirmed the fixture rollback. PHP syntax and whitespace checks passed. Browser interaction was not tested.
- Next phase is customer mutation handlers. Customer screens, approvals, and fulfillment remain later phases.

## 2026-12-11 — Standing Orders customer actions

- Added authenticated, nonce-protected customer POST handlers for new requests, proposed edits, pause/resume, skips, one-off quantities, closure responses, and undo. Date-specific writes recompute the occurrence and cutoff server-side. Pause and resume preserve the status of deliveries that already reached cutoff.
- Exercised the registered handlers in Local WordPress with rolled-back fixtures and intercepted mail. Verified access, ownership, nonce and method denials, request notification, pending edits, pause and resume across a cutoff, exact cutoff enforcement, one-off effects, skip-next retry protection, each closure resolution and undo, and audit history. Confirmed fixture rollback. PHP syntax and whitespace checks passed. Browser forms and email transport were not tested.
- Next step is the customer screens and their form and notice integration.

## 2026-12-11 — Standing Orders customer screens

- Added the customer standing-order overview and request/edit drawer, weekly delivery filters and inline adjustments, closure actions, and the Month/Agenda calendar with day details. Existing customer forms return to the originating view and show a result.
- In Local Safari, opened the drawer, toggled a delivery day, added a catalog product, increased its quantity, observed the change summary, dismissed the drawer with Escape, and switched the calendar to Agenda. The Safari session had no saved deliveries. In Local WordPress, rendered the forms with temporary records and submitted their actual fields to the registered handlers. Covered requests, edits, pause/resume, skip next, adjustments, closure actions and undo, route preservation, calendar markers and date bounds, and access denials. Rolled back the fixtures and intercepted test email. PHP and JavaScript syntax and whitespace checks passed.
- Next step is the management approval queue, closure requests, and production planning screens.

## 2026-12-11 — Standing Orders management and layout

- Added administrator order filters, a current-versus-proposed approval queue with customer notifications, closure follow-up, and deliveries by date with per-customer breakdowns and product totals. Saved approved versions preserve the schedule in effect before each delivery cutoff.
- Reworked the customer header so the account, heading, and introduction have separate layout rows. Long labels wrap, and management comparisons and tables adapt to narrower widths.
- In Local WordPress, exercised rendered review and closure forms with rolled-back fixtures. Verified approvals and rejections, stale submissions, permission and nonce denials, exact cutoff and multiple-revision behavior, closure handling, customer views, and production totals. Intercepted decision email; transport was not tested. In Safari, verified management tab navigation and inspected desktop header spacing. A narrow Safari layout was not visually verified. PHP and JavaScript syntax and whitespace checks passed.
- WooCommerce fulfillment remains outside this phase.

## 2026-12-11 — Front-end standing-order management and WooCommerce fulfillment

- Moved management and scheduling settings into the bakery workspace. WordPress Admin has one bakery launcher.
- Added hourly and on-demand fulfillment for eligible locked deliveries. The WooCommerce order and its durable delivery link commit together. Retries recover existing links or roll back partial writes. The dedicated Standing fulfillment status is unpaid and carries the catalog price, delivery date, and effective quantities without calculating tax or creating invoices.
- Local WordPress checks covered the front-end management and settings render, manual action redirect and access denial, exact and shifted cutoffs, excluded delivery states, quantity overrides, group and base pricing, missing-link recovery, repeated runs, and a simulated failure after saving the WooCommerce order. Repeated the save, failure, and retry checks using Local’s HPOS tables with a process-only override. Removed temporary orders and fixtures. The Safari launcher check did not complete. PHP syntax and whitespace checks passed.

## 2026-12-11 — Standing-order types and bulk product picker

- Added Daily and Weekly types for new standing orders. Daily schedules use bakery-enabled delivery days. Weekly schedules use a single enabled day. A separate weekly ordering day and submission deadline remain open.
- Added catalog search by name or SKU, category filtering, product checkboxes, and Select all matching products. The no-JavaScript picker supports bulk addition before quantities are entered.
- Verified form rendering and request validation in Local WordPress with rolled-back data, including persistence of a weekly schedule, rejection of disallowed days, and the bulk-picker fallback. PHP lint, JavaScript syntax, and whitespace checks passed. Browser interaction was not tested.

## 2026-12-11 — Standing-order product picker layout

- Matched the category selector and product search heights, reduced the search field's share of the row, and changed the catalog results to a compact two-column scroll area with consistent checkbox alignment.
- `git diff --check` passed. PHP lint was unavailable. The pre-change Local screen was inspected; updated browser rendering still needs a reload and visual check.
- Next step is verifying the picker at desktop and mobile widths.

## 2026-12-11 — Roomier standing-order editor

- Changed the modal editor from a right-side drawer to a large centered dialog, widened the product-name column and its header, and reduced the quantity stepper footprint. Small screens use an almost full-screen dialog.
- `git diff --check` passed. Browser verification of the updated modal is still needed.
- Next step is checking the editor at desktop and mobile widths.

## 2026-12-11 — Empty standing orders and bulk-clear actions

- Added separate customer editor actions to zero all quantities or remove every product row. Empty schedules can now be submitted and approved; the delivery query already excludes occurrences with no products. Customer order cards and the approval queue explain that empty orders schedule no deliveries.
- `git diff --check` passed. PHP was unavailable; browser verification is still needed.
- Next step is checking both actions and empty-order approval in Local.

## 2026-12-11 — Standing-order product row layout

- Replaced the text Remove control under unit price with an accessible trash icon in its own column to the right of each Per week total. Increased the unit-price text slightly and enlarged the product image placeholder to align with the name and price lines.
- `git diff --check` passed. PHP lint and browser verification were unavailable.
- Next step is checking individual product removal and row alignment in Local.

## 2026-12-11 — Standing-order quantity entry usability

- Quantity inputs and steppers remain editable before a weekday is selected. Totals only include selected days, and a live note explains that quantities on unselected days are excluded from submission.
- `node --check assets/js/standing-orders.js` and `git diff --check` passed. Browser verification is still needed.
- Next step is checking quantity entry before and after selecting delivery days in Local.

## 2026-12-11 — Gate product selection on order type

- The catalog picker is visibly disabled and cannot be opened until a new standing order has Daily or Weekly selected. A nearby instruction tells the customer to choose an order type first.
- `node --check assets/js/standing-orders.js` and `git diff --check` passed. Browser verification is still needed.
- Next step is confirming the picker unlocks immediately after choosing an order type in Local.

## 2026-12-11 — Standing order billing preferences and shortages

- Added billing preferences to standing order requests and approvals. Added customer shortage reports and a manager-authorized correction function with an audit entry and adjusted billable line amounts.
- The next billing phase can use the corrected amounts when generating invoices. Manager correction screens are deferred.
- PHP lint, JavaScript syntax, and whitespace checks passed. The customer report and correction flows were not exercised in Local WordPress.

## Standing order edit scope

- Added a confirmation dialog for recurring edits. The weekly option opens the current week’s deliveries for the selected order so customers can save date-specific changes.

## Customer standing order change summaries

- Added an order card summary above the actions for pending permanent changes and upcoming temporary delivery adjustments.

- Added date-specific pending, approved permanent, and recorded temporary indicators to Upcoming Deliveries. Standing order cards now show temporary changes in an expandable chip and in the action-area summary.

## 2026-12-11 — Manager workspace and Today

- Added the administrator Today screen, shared attention counts, delivery summaries, and recent standing-order activity. The manager sidebar reuses the existing approval, production-by-date, and settings screens. New wholesale orders and unresolved standing closure conflicts have read-only queues.
- PHP lint passed for all seven PHP files changed in this phase. A direct Local WordPress PHP smoke test rendered the manager views and existing standing-management tabs, checked the rendered counts, and verified access as logged out and as a non-admin wholesale account. Local had zero attention items during the test. Nonzero states, browser keyboard navigation, print preview, and mockup fidelity remain unverified.
- Stopped at the Phase A checkpoint. Phase B adds the combined Incoming Orders queue, details, and fulfillment actions.

- Just this week now saves draft quantity differences to eligible deliveries in the current week and shows the result. Delivery adjustment chips expand to show before and after quantities.

## 2026-12-11 — Incoming Orders and fulfillment

- Added the combined and paginated Incoming Orders queue, order and delivery details, search and filters, per-customer links, and an order print view. Connected Today’s New orders tile to the combined queue’s New filter.
- Added nonce-bound fulfillment actions with stale-state checks, a flag confirmation form and required reason, and audit history. Existing WooCommerce order statuses remain independent.
- PHP lint, JavaScript syntax, and whitespace checks passed. A Local PHP smoke test created and removed temporary WooCommerce and standing-order fixtures. It verified filtering, linked-order deduplication, detail and print markup, all four WooCommerce fulfillment steps, date-specific standing updates, audit records, rollback after a simulated note failure, and rejection of stale, tampered, or unauthorized submissions. Local used legacy WooCommerce storage. Browser keyboard navigation, actual print preview, and an HPOS-enabled runtime were not verified.
- Stopped at the Phase B checkpoint. Phase C adds problem reporting and resolutions.

- Disabled the weekly edit option when changed delivery days are unavailable. The popup names the affected days, and the server rejects edits that include a delivery past cutoff.

- Added delivery week navigation, a tinted future-week view, dated adjustment instructions, and an explicit warning after tomorrow’s cutoff. Saving an adjustment returns to the selected week.

- Added week arrows to each standing order card. The dated product table shows that week’s scheduled quantities and estimates, including temporary adjustments, with a link to adjust the selected week’s deliveries.

## 2026-12-11 — Problem reports and refund requests

- Added customer reporting, private photo evidence, manager review and confirmed resolutions, email notifications, and real customer order history with working Flag order and Open refund request actions. Re-deliveries appear in Production & Deliveries with manager-entered quantities.
- Added a responsive report queue and detail pane, a simpler customer form, and improvements to manager card spacing, focus, and action sizing. Reporting window, photo requirement, and customer wording are editable placeholders.
- Local smoke tests covered customer ownership, duplicate reports, report and profile rendering, manual WooCommerce refunds with line items, simulated gateway success and failure, replay prevention, credit, re-delivery, decline, Mark as handled, and notification calls. A Local multipart test verified image validation, storage outside the public root, owner and manager photo access, denial to another wholesale customer and signed-out viewers, and a 404 at a direct uploads URL. PHP lint and whitespace checks passed.
- Tests cleaned up their temporary records and files. Mail transport, a live gateway, HPOS runtime, and visual browser checks remain unverified. Stopped at the Phase C checkpoint.

## 2026-12-12 — Standing order management

- Reworked approval cards with Now and Requested schedules, changed quantities, a plain-language summary, and a proposed start date. Added a required note and confirmation for rejection.
- Added per-customer standing order records, deliveries, open problems and history, with immediate manager edits and confirmed pauses for unlocked deliveries. Later approved schedule dates stay in place.
- Added customer replies and confirmation for closure follow-up. Today and its sidebar count link to unresolved replies, including older requests.
- PHP lint and whitespace checks passed. A Local smoke test used temporary standing orders, a fixed site-local clock, and intercepted email calls. It covered initial and revised start dates, rejection, edits, pauses, closure replies, locked delivery protection, customer access, and tampered and stale submissions. Temporary records were removed. Browser visual checks and email delivery were not exercised.
- Stopped at the Phase D checkpoint. Phase E expands Production & Deliveries and adds the manager calendar.

## 2026-12-12 — Production, delivery sheets, and manager calendar

- Added the seven-day production picker, totals in selling units, grouped customer deliveries, and printable production and delivery sheets. Production, Calendar and Today share the same dated delivery rows and closure follow-up.
- Added the month calendar, selected-day panel, cutoff markers, and confirmed closure add, edit and removal. The preview shows the affected delivery count and asks for a fresh confirmation when that count or its underlying deliveries change.
- Local fixture tests verified two customers and 14 dozen across standing quantities, an adjustment, a re-delivery and a wholesale WooCommerce order. The tests also checked pending flags, a cross-month cutoff, closure saves and removal, confirmation refresh, matching Today and sidebar counts of five, and rejection of unauthorized or tampered requests. Temporary records and closure changes were removed.
- Safari print preview showed a single production page and two delivery pages for two customers. Checked the real Local calendar, visible keyboard focus and the closure form in Safari. PHP lint and whitespace checks passed. Actual printer output, other browsers, and HPOS runtime remain unverified.
- Stopped at Phase E. The next phase finishes the Settings and permissions presentation.

## 2026-12-12 — Manager workspace design and Phase F Settings

- Applied the supplied design references to Today, standing order approvals, Production & Deliveries, and the customer and manager problem drawers. Cards, counts, estimates, and activity use Local WordPress data. The existing approval, reporting, and resolution workflows still handle submissions.
- Completed Phase F with a read-only “Who can do what” panel. Reporting window, photo requirement, and customer-facing refund and credit wording remain editable. Manager actions require a WordPress Administrator.
- Local WordPress and WooCommerce fixture checks passed for Settings validation and access control, customer reporting, manager review, Today activity, approval comparisons, production totals, and print markup. Temporary records were removed. Browser visual and keyboard checks remain pending because the test session reached WordPress sign-in.
- All phases in the brief are implemented. The next check is a signed-in desktop and mobile review of the updated layouts and drawer keyboard interactions.

## 2026-12-17 — Manager closure resolution

- Added closure warnings and fulfillment blocking, manager cancellation, movement and notice actions, and decisions for customer move requests.
- Standing moves retain source quantities and merge with the target projection. Linked WooCommerce payments require separate review. One-off changes use WooCommerce CRUD.
- Local fixture checks passed for closure detection, fulfillment rejection, cancellation metadata, move merging, production totals, request approval, WooCommerce rescheduling and notes, and unauthorized resolution rejection. Temporary fixtures were removed and email delivery was suppressed.
- The Local browser showed the December 24 closure banner and cancellation confirmation. A notes warning found during review was fixed and the page rechecked. Live email delivery, direct HTTP rejection, and the customer-facing cancellation screen remain unverified.

## 2026-12-17 — Customer dashboard and bakery updates

- Replaced sample dashboard data with standing orders, upcoming deliveries, closure conflicts, and pending request and report counts. The dashboard and sidebar share the same snapshot.
- Added private bakery updates for problem resolutions, standing order decisions, and closure notices, cancellations, and moves. Customers can mark individual updates or all updates as read.
- Local WordPress CLI verified dashboard rendering, fixture closure and standing updates, duplicate suppression, failed-email status, badge rendering, and guest access. Fixture changes were rolled back. Next checks are browser form submissions, manager actions through their normal screens, and mail delivery.

## 2026-12-17 — Restored customer dashboard card design

- Restored the original two-row card layout, heading icons, Next Delivery artwork, Upcoming Deliveries list, and Quick Actions styling. Live data and links remain in the four cards. Closure and bakery updates follow the main cards.
- PHP lint and whitespace checks passed. Browser layout review remains pending.

## 2026-12-17 — Customer closure requests

- Moved the closure review panel above Next Delivery and made it open from Review closures. Each affected delivery has its own request form.
- Customers can request cancellation or propose an open date. Managers review the request on the existing closure detail page before changing the delivery.
- PHP lint and whitespace checks passed. The next check is a complete customer request and manager confirmation in Local.

## 2026-12-17 — Manager closure cards

- Replaced the closure queue list with cards that highlight customer requests. Managers can open confirmation forms directly on the card for moves, cancellations, and request approvals.
- Local WordPress rendered the existing cancellation request with an approval action and other conflicts with move and cancel actions. PHP lint and whitespace checks passed. Confirming a live request was left for the manager.

## 2026-12-17 — Bakery update history

- Kept bakery updates full width and split the cards into unread and past updates. Past updates can be browsed ten at a time.
- Removed automatic age and count limits. Local fixtures verified retention beyond both former limits and rendered the last archive page. PHP lint and whitespace checks passed.

## 2026-12-17 — Wholesale product updates

- Added arrival and removal badges to Bakery Updates for wholesale products that become available or unavailable. Scheduled changes use the existing hourly catalog update, and product announcements are in-app.
- Local fixture checks passed for publishing, scheduled expiration, date-based reactivation, and deletion. The fixture and notifications were rolled back. PHP lint and whitespace checks passed.

## 2026-12-17 — Manager broadcasts

- Added a right-aligned Today action and message dialog that publishes to approved wholesale customers’ private Bakery Updates feeds. Messages record the manager ID and show a Manager Message · All Customers badge. Publishing is in-app only.
- Added capability and nonce checks, message validation, and per-customer duplicate suppression. PHP lint, JavaScript syntax, and whitespace checks passed. Local browser submission and customer rendering remain unverified. Next, verify both views in Local and consider individual customer messaging.

## 2026-12-17 — Manager recent activity

- Added private manager activity records for product availability transitions, product edits, broadcasts, and WooCommerce fulfillment and closure actions. Scheduled product changes also record activity.
- Today combines these records with standing-order, problem-report, and customer-profile history. Older product and broadcast entries are recovered from customer feeds and deduplicated by source key.
- PHP lint, whitespace checks, and an isolated activity sorting and deduplication test passed. Live Local browser verification remains pending.

## 2026-12-17 — Announcement wording and Messages navigation

- Renamed the Today action to Make Announcement and clarified the audience in the dialog.
- Renamed the customer badge to Bakery Manager Announcement.
- Added Messages below Calendar in the manager sidebar. The page provides a placeholder for future customer conversations. Direct messaging is still pending.
- Added a required announcement title shown in customer updates and manager activity.
- Replaced the inline announcement success notice with a centered, dismissible confirmation. Validation and partial publishing notices remain visible inline.

## 2026-12-17 — Customer update deletion

- Added a same-size Delete action beside the customer update actions and a confirmation step. Only the signed-in owner can delete an update, with an action-specific nonce.
- Deleted updates leave the feed and unread count. A minimal source-key record prevents retries from restoring them. Local browser verification remains pending.

## 2026-12-17 — Centered update deletion confirmation

- Replaced the inline confirmation with a viewport-centered dialog and dimmed backdrop. Cancel and Escape return to the dashboard without deleting.
- PHP lint, JavaScript syntax, and whitespace checks passed. Verify the dialog while scrolled down in Local next.

## 2026-12-17 — In-place update deletion

- Open the centered confirmation without navigation and submit confirmed deletions in place. Remove the deleted card and refresh the unread tile count without scrolling. The server confirmation remains available when JavaScript is unavailable.
- PHP lint, JavaScript syntax, and whitespace checks passed. Verify scrolling and error handling in Local next.

## 2026-12-17 — Direct bakery messaging

- Added private customer conversations, manager and customer Messages pages, a floating messenger, unread badges, and polling. Full-page sending and marking read also support standard forms.
- Local browser checks used an administrator with an approved wholesale profile in two tabs. Customer sending, manager inbox rendering, unread count clearing, and replies from the full inbox and popup succeeded.
- Separate-account automatic popup timing, no-JavaScript submissions, print and responsive layouts, and adversarial endpoint tests remain to be verified in Local. No chat emails or attachments were added.

## 2026-12-17 — Messages tab redesign

- Replaced the manager inbox cards with a searchable split view, inline customer picker, and default conversation. Matched the customer chat to the same message stream and composer.
- Local browser verification covered manager default selection, the inline picker, live filtering, and the customer chat. PHP lint, JavaScript syntax, and whitespace checks passed. Sending, live unread updates, and narrow-screen navigation still need end-to-end verification.

## 2026-12-17 — Message bubble text alignment

- Scoped bubble typography to the dashboard and set equal top and bottom padding with an explicit line height. Whitespace check passed. Local browser verification remains pending.

- Local confirmed that paragraph styling removed the bottom padding. Used a dedicated bubble text element for both server-rendered and live messages. After reload, all four visible bubbles measured 10px of padding above and below. PHP lint, JavaScript syntax, and whitespace checks passed.

## 2026-12-17 — Customer read receipts

- Manager messages show Sent or Read by customer in the inbox and popup using the customer’s existing read position. Active conversations update through polling.
- Verified existing receipts in the Local manager inbox. PHP lint, JavaScript syntax, and whitespace checks passed. A fresh two-account receipt transition remains unverified.

## 2026-12-17 — Messenger popup redesign

- Added the round launcher, manager avatar rail, searchable customer picker, and customer chat pane. Existing conversations open from the rail. Selecting a new customer prepares a draft and the first successful send saves the thread.
- Added real UTC read timestamps to newly read messages and formatted receipts in site time. Older receipts retain their recorded read status without an invented timestamp.
- PHP lint, JavaScript syntax, and whitespace checks passed. Local manager verification covered opening the launcher, searching approved customers, and opening a new conversation draft. The customer account, shared-logo fixtures, sending, and the live two-account receipt transition still need verification.

- Centered the popup launcher and New conversation icons with fixed-size SVGs and flex alignment. PHP lint and whitespace checks passed. Visual verification in Local remains pending.

- The manager popup rail compares initials and shared logos across approved customers, including customers without an active thread. Node checks confirmed CAR, MAD, and NV appear for matching initials and a distinct customer stays untagged. Local visual verification remains pending.

## 2026-12-17 — Message attachments

- Added file selection, screenshot paste, drag and drop, removable previews, and private downloads in both chat composers. Files can accompany text or be sent on their own. The full Messages form supports multipart submission without JavaScript.
- Used the existing outside-web-root private storage pattern to protect attachments on nginx as well as Apache. Local browser checks covered PNG selection, preview and removal, and the popup Attach control. PHP lint, JavaScript syntax, and whitespace checks passed.
- End-to-end sending, clipboard paste, PDF upload, live recipient rendering, download access checks, and the no-JavaScript form still need Local verification with test conversations.

## 2026-12-17 — Attachment previews and customer-view access

- Routed customer-view attachment requests through the same identity switch used to generate their nonces. Conversation permissions still apply. Reload the chat to regenerate links created before the fix.
- Store a private WebP preview up to 480 × 400 pixels for large new image uploads when the site image editor supports it. Chat uses the preview and opens the original on demand. Existing images and images without an available preview use the original.
- PHP lint, JavaScript syntax, and whitespace checks passed. Local download and thumbnail generation still need an end-to-end check.

## 2026-12-17 — Message replies and deletion

- Added a right-click and keyboard-accessible message menu to both chat views. Replies carry a same-conversation quote. Senders can delete their own messages for both parties after confirmation, leaving a placeholder and blocking attachment access.
- Verified the incoming Reply menu, quoted draft, and outgoing Reply and Delete menu in Local. Also verified the popup menu. PHP lint, JavaScript syntax, and whitespace checks passed. Sending a quoted reply and confirming deletion between two accounts remain unverified.

- Made Delete available for received messages as a per-account hide. Sent messages retain deletion for everyone. Reply now clearly labels its quote above the composer and keeps focus in place. Verified both menu items and the incoming-message quote in the Local popup. Confirmed deletion and sending a reply remain untested.

- Added sender avatars beside incoming message groups in Messages and the popup. Customer logos use the existing avatar source with initials as a fallback. Bakery messages use the bakery mark. PHP lint, JavaScript syntax, and whitespace checks passed. Local visual verification remains pending.

## 2026-12-18 — Weekly Order Sheet backend and manager confirmation

- Added private weekly sheets, site-local cutoff and holiday shifting, catalog validation and preload, and dedicated Weekly Order Sheet settings. A customer-cycle lock protects submissions and moves.
- Added the manager confirmation queue to Today and Incoming Orders. Confirmation writes and links a WooCommerce order in one transaction. Move and decline send Bakery Updates. Production and Calendar include confirmed quantities, and pending sheets stay outside production totals. Moved standing deliveries retain their quantities and flag weekday conflicts for review.
- Verified in Local with temporary records. Checks covered cutoff and deadline boundaries, calendar year rollover, closure shifts, scheduled product eligibility, zero rows, selling increments, duplicate protection, manager confirmation and retry, WooCommerce pricing and fees, planning inclusion, manager queue rendering, move, decline, and Bakery Updates. PHP lint and whitespace checks passed.
- Next step is to connect the customer-facing Weekly Order Sheet form and verify the layout and actions in a browser.

## 2026-12-18 — Customer Weekly Order Sheet

- Added the customer dashboard link and a separate Weekly Order route. The sheet shows prior quantities, eligible additions, removals, undo, and a running total. Late choices use the actual delivery date and keep separate quantities when switching dates. The next cycle is selected by default when available.
- Connected the sheet to the existing submission endpoint. Added server checks for an empty sheet and changes to the displayed date or fee. Submission returns to the saved sheet and displays its status.
- Verified Local route rendering, dashboard links, cutoff choices, empty submission rejection, on-time edits, and the manager confirmation gate with temporary records. WebKit checks at 390px and 1200px covered quantity steps, zero and undo, product additions, choice switching, submitted fields, 44px controls, and horizontal overflow. PHP lint, JavaScript syntax, and whitespace checks passed.
- Next step is a walkthrough with a wholesale test account during the bakery's actual ordering window.

- Added per-row removal to the customer Weekly Order Sheet. A submitted sheet carries removals forward to later preloads, and Add another product restores a removed row. Local checks covered saved removal, next-week preload, and restoration. WebKit checked the controls at 390px and 1200px. PHP lint, JavaScript syntax, and whitespace checks passed.

- Alphabetized the customer Weekly Order Sheet, new products, and product picker by product name. Local WebKit checks at 390px and 1200px verified that adding or restoring a product keeps its alphabetical position. PHP lint, JavaScript syntax, and whitespace checks passed.

- Kept the neighboring row in view when removing a product from a long Weekly Order Sheet. WebKit verified scroll position and keyboard focus at 390px and 1200px. JavaScript syntax and whitespace checks passed.

- Excluded the Donuts category and its legacy Wholesale Donuts category from Weekly Order Sheet eligibility. The rule covers preload, product discovery, the picker, and submission. Standing-order eligibility continues to use its own rules.

- Grouped editable and saved weekly sheets and the product picker by catalog category. Products remain alphabetical within each category. Products with multiple categories appear once under their first alphabetical category, and uncategorized products appear under Other products. Local and WebKit checks at 390px and 1200px verified category headings, adding to an empty category, and removal and restoration. PHP lint, JavaScript syntax, and whitespace checks passed.

- Added a Seasonal product checkbox to the catalog schedule. Seasonal products require a valid start and end date before saving. Existing products with both dates are treated as seasonal until a manager explicitly saves the checkbox unchecked. The Weekly Order Sheet separates seasonal options within each category and keeps the existing delivery-date eligibility rules. Local checks verified invalid and valid saves and quick schedule edits. WebKit verified the divider at 390px and 1200px. PHP lint, JavaScript syntax, and whitespace checks passed.

- Saving a changed start and end date in the catalog quick date editor automatically marks the product seasonal. Unchanged dates preserve the checkbox setting. Fixed an undefined variable in that editor’s activity logging. Verified the save behavior in Local, and ran PHP lint and whitespace checks.

- Expanded New from the Bakery to surface recently reactivated products and products whose availability starts around the selected delivery cycle, using the configured new-product window and the existing delivery-date checks. Verified in Local with older catalog products, and verified card quantities and category placement in WebKit at 390px and 1200px. PHP lint and whitespace checks passed.

- Routed newly available products to New from the Bakery before applying the prior-sheet preload. Returning cards suggest the previous quantity when it still matches the pack increment. Once ordered again, the product preloads normally. Local fixtures and WebKit checks at 390px and 1200px verified the prior-order case, card quantities, and category placement. PHP lint and whitespace checks passed.

- Replaced the capped three-column New from the Bakery card layout with wrapping flex cards that fill the sheet width, with ordering controls aligned along each row. Verified one-card and five-card layouts in Local WebKit at 390px, 1200px, and 1680px. PHP lint and whitespace checks passed.

- Limited New from the Bakery cards to the site-local week of addition or manual reactivation. Opening a seasonal availability window keeps the product in its usual category without surfacing a card. Featured products remain in their category and share one quantity with the card, including when zeroing the sheet or undoing that action. Local fixtures and WebKit checks at 390px and 1680px verified the weekly reset and both directions of quantity syncing. PHP lint, JavaScript syntax, and whitespace checks passed.

- Changed New from the Bakery to use recorded catalog creation, manual Make Active, and recurring scheduled activation events. Renaming a product or editing its WordPress post date no longer makes it new. Local checks verified all three qualifying events, ordinary edits, nonrecurring scheduled openings, and next-week expiration. PHP lint and whitespace checks passed.

- Capped the Weekly Order Sheet’s New from the Bakery cards at 21rem while keeping the flex row wrapping. Matched the customer catalog’s photo, availability badge, product details, and price layout. PHP lint and whitespace checks passed. Local visual verification remains pending.

## 2026-12-18 — Weekly order icing

- Added an optional no-charge icing panel beneath cinnamon roll lines with a positive quantity. The choice is saved for the current order and shown in customer summaries, manager review, and WooCommerce fulfillment.
- PHP lint, JavaScript syntax, and whitespace checks passed. Local submission and fulfillment verification remain pending.

- Replaced the icing checkbox with a whole-number selector. Production sheets total known icing quantities, and packing sheets show how much to include on each cinnamon roll line. Older requests without a quantity remain marked unspecified.
- PHP lint, JavaScript syntax, whitespace checks, and an isolated production totals check passed. Local order submission and printed sheet verification remain pending.

- Added Edit order to the submitted weekly sheet. Changes update the same order while it is unconfirmed and before delivery day. Existing date and fee terms are preserved, and stale edits are rejected under the customer lock. PHP lint, JavaScript syntax, whitespace checks, and isolated edit eligibility checks passed. The Local submit-and-edit flow remains unverified.

- Weekly orders awaiting confirmation now count toward the Incoming Orders badge and Today’s New orders to confirm tile. Review new orders opens the filtered Incoming Orders screen, where weekly requests expand individually. Verified the badge, tile, navigation, and expanded confirmation control using the existing test order in Local. PHP lint and whitespace checks passed.

- Polished the expanded weekly order review with category groups, aligned quantity badges, and a product count on the collapsed row. PHP lint and whitespace checks passed. Local visual verification stopped at the WordPress sign-in screen.

- Limited weekly review to three responsive columns and kept Deli below Cookies & Bars when both are present. PHP lint and whitespace checks passed. Visual verification in Local remains pending.

- Added an estimated total to the weekly order review header using customer prices, line rounding, and any saved late fee. PHP lint and whitespace checks passed. Local verification remains pending.

- Collapsed delivery groups by default and added separate printable packing lists. Lists include checkboxes, actual packed quantities, icing lines, and shortage notes. Documented the manager handoff and payment decisions. PHP lint and whitespace checks passed. Print rendering in Local remains pending.

- Added a compact grayscale print layout for packing lists. It preserves per-item notes, printable checkboxes, repeated table headings, and customer page breaks. Whitespace checks passed. Local print preview remains unverified.

- Styled packing-list printouts with a compact customer header and separate, repeatable category tables. Category tables prefer to stay together. Horizontal rules give complete rows clean page edges. Inspected the original PDF and ran PHP lint and whitespace checks. The revised browser PDF remains unverified.

- Connected Print packing lists to a manager-only PDF export generated from the selected day’s included deliveries. Kept the editable HTML checklist as Fill in packing lists. Verified PHP syntax, whitespace, one-page output, and multi-page output with repeated headers and no missing rows using standalone fixtures. Local authenticated download remains unverified.

- Replaced the remaining webpage print button on the editable packing list with a PDF download. Both packing actions now return a PDF file. The editable form includes checkmarks, actual quantities, and shortage notes in the export. PHP lint, whitespace checks, and an isolated PDF endpoint fixture passed. Authenticated browser download remains unverified.

- Manager calendar dates now list clickable customer names linking to the corresponding order details. Removed dozen totals from the calendar grid. PHP syntax and whitespace checks passed. Local visual verification remains pending.

- Styled manager calendar customer links as chips and removed customer counts.

- Added keyboard-accessible delivery previews to manager calendar chips, showing status and item quantities on hover or focus. Local visual verification remains pending.

- Fixed manager calendar hover previews by enqueueing their script and shared preview styles on the calendar view. PHP and JavaScript syntax and whitespace checks passed.

- Added manager calendar delivery dragging and a date-picker alternative with customer approval confirmation and Bakery Updates notifications. Added links and dates to overflow cells. Calendar moves exclude linked fulfillment, weekly sheets, and re-deliveries. PHP and JavaScript syntax and whitespace checks passed. Authenticated Local verification remains pending at the WordPress login screen.

- Replaced native calendar link dragging with a dedicated pointer-based calendar script, visible grips, and drop highlights. Pointer gesture fixture, JavaScript syntax, PHP syntax, and whitespace checks passed. Authenticated Local visual verification remains pending.

- Expanded calendar dragging to confirmed weekly orders and ready linked standing deliveries, which were previously excluded. Linked changes update both the source record and WooCommerce under a transaction. Removed pointer interception from the date overlay. PHP and JavaScript syntax, pointer gesture fixture, and whitespace checks passed. Authenticated Local verification remains pending.

- Removed calendar Move controls and confirmation dialogs. Dropping an eligible chip now immediately saves the date change and sends the customer update. The manager is assumed to have obtained customer approval beforehand.

- Enabled dragging for submitted weekly orders and pending late requests while retaining their approval status. PHP lint and the simulated pointer drop passed. Local HTTP access was unavailable. Next, verify with a submitted weekly order in the authenticated calendar.

- Calendar drops now save in the background and update the calendar grid and day panel in place. The selected day and horizontal scroll position are preserved. PHP and JavaScript syntax, whitespace, and a simulated background drop passed. Next, verify the in-place update in the authenticated Local calendar.

- Calendar drops now display the chip at the destination immediately while saving in the background. Failed requests restore the previous display, and invalid drops explain the allowed destination. The simulated drop verified the immediate placement and server reconciliation. Live calendar verification remains pending.

- Calendar drops now post to a same-origin endpoint and receive a JSON response directly from the save handler. Manager session and nonce failures report actionable errors. Verified syntax and the simulated background drop. Local was unreachable, so the reported save failure could not be reproduced live.

- Separated the calendar save response from the calendar redraw. A successful save keeps the chip at its destination even if loading updated calendar details fails. Verified the live endpoint rejection without a manager session, plus syntax and a simulated successful drop. An authenticated save still needs verification with a test delivery.

- Calendar redraws now verify that the returned grid contains the saved delivery at its destination. Save rejections return their specific reason directly. Verified a real Local database move from December 31 to December 30 using a temporary submitted weekly order, then removed the fixture. PHP and JavaScript syntax and whitespace checks passed. The original order’s browser drop remains unverified.

- Matched the browser drop encoding to the form-encoded request verified against Local. An authenticated HTTP test moved a temporary confirmed weekly order from December 31 to December 30, verified its chip in the destination cell, and verified one Bakery Updates notification. Removed the temporary order, customer, and login session after testing.

- Added side-by-side View and Delete controls to calendar previews. Previews remain open while hovered or focused. View uses the existing order URL and Delete is disabled until its action is defined. Syntax and whitespace checks passed.

- Calendar month navigation, Today, and date selection now update the calendar in place and support browser history. JavaScript syntax and whitespace checks passed.

- Added Month and Week calendar navigation, with Sunday–Saturday weekly cards, cross-month delivery and closure ranges, and responsive stacking. Reused the day dialog, previews, and drag targets. PHP and JavaScript syntax and whitespace checks passed. Next, verify navigation and dragging in the authenticated Local workspace.

- Standardized sidebar submenu spacing and cleared flyout positioning when closing or switching sidebar modes. Checked the inline JavaScript and whitespace. Next, visually verify Orders, Calendar, and Catalog after toggling the sidebar in Local.

- Moved the sidebar collapse handle onto the sidebar edge and styled it as a circular button with a rotating chevron. PHP syntax and whitespace checks passed. Next, verify the handle in Local at desktop and mobile widths.

- Replaced the sidebar circle with a curved SVG handle and rotating chevron. Set a shared solid dark green for the sidebar and handle to keep their seam consistent. PHP syntax and whitespace checks passed. Next, verify the handle visually in Local.

- Added automatic sidebar rails at narrow desktop widths while retaining the desktop preference. Week calendars now stack by viewport or container width and allow cards to grow naturally. Inline sidebar JavaScript and whitespace checks passed. Next, verify split-screen and tablet layouts in Local.

- Added phone bottom navigation and a dismissible More sheet for managers and customers. Reserved space for the bar and raised floating messaging controls. PHP lint, inline JavaScript syntax, and whitespace checks passed. Next, verify phone navigation and safe-area spacing in Local.

- Changed the Manager Calendar default to Week. Explicit Month links still open Month view.

- Added hover and touch sidebar flyouts with group headings and anchored phone submenus for Orders and Calendar. Moved sidebar handlers into a dedicated script. PHP and JavaScript syntax and whitespace checks passed. Next, verify pointer transitions and touch dismissal in Local.

- Organized the manager sidebar into expanded section headings and icon-only flyouts, with a pinned footer. PHP and JavaScript syntax and whitespace checks passed. Next, verify desktop and tablet sidebar interactions in Local.

- Combined manager section headings and toggles. Expanded sections remember their open state, and the icon rail keeps its flyouts. PHP and JavaScript syntax and whitespace checks passed. Next, verify section persistence and flyouts in Local.

- Restored the Manager sidebar’s icon-and-title dropdowns and standalone navigation rows. Kept the active group open and retained rail flyouts and phone navigation. PHP and JavaScript syntax and whitespace checks passed. Next, verify sidebar behavior in Local.

- Restyled Week calendar cards with message-card typography and status accents. Moved closure chips below each day's orders. PHP lint and whitespace checks passed. Next, verify the desktop grid and stacked layout in Local.

- Added a saved Week calendar Sunday visibility toggle with a hidden-Sunday order count. PHP and JavaScript syntax and whitespace checks passed. Next, verify the toggle across grid and stacked layouts in Local.

- Added manager calendar order duplication and sorted customer choices. Published duplicates are recognized by weekly-order management while existing weekly sheets remain private. Next, verify duplication from each source in Local.

- Added the calendar duplicate button and dialog with customer selection and a shared date picker. Successful duplication refreshes the target calendar window. PHP and JavaScript syntax and whitespace checks passed. Next, verify the flow in Local.

- Removed calendar confirmation count text and added direct weekly approval to delivery previews. Calendar approval uses the weekly queue's revision-bound nonce. Standardized preview action heights. Syntax and whitespace checks passed. Next, verify approval in Local.

- Reordered delivery preview actions into View and Skip / Cancel, Message Customer, and Approve rows. PHP and JavaScript syntax and whitespace checks passed.

- Added standing, weekly, and one-off destinations to calendar duplication. Standing schedules use validated weekday quantities and one-off orders use customer catalog pricing. Syntax and whitespace checks passed. Next, verify each destination in Local.

- Restricted closure conflicts to unresolved deliveries on the exact closed date. Message cards no longer use the parent conflict flag. PHP lint, whitespace checks, and classification cases passed. Next, verify closure resolution in Local.

- Added matching weekly, standing, and one-off accents and type chips to calendar and message cards. Conflict accents stay red. PHP and JavaScript syntax and whitespace checks passed. Next, verify the colors in Local.

- Color-coded calendar and message cards by weekly, standing, and one-off order type. Conflict accents remain red and status pills retain their existing colors. PHP and JavaScript syntax and whitespace checks passed. Next, verify the colors in Local.

- Removed canceled and skipped calendar occurrences and handled empty deliveries from calendar totals. Strengthened order-type accents and chips. PHP syntax and whitespace checks passed. Next, verify closure resolution and colors in Local.

- Removed the calendar's bottom selected-day panel and moved closure management into the day dialog. Month and Week order clicks open the dialog. PHP and JavaScript syntax and whitespace checks passed. Next, verify closure editing and deep links in Local.

- Extended the saved Sunday visibility preference to Month view, including a count of Sunday orders in the month. PHP and JavaScript syntax and whitespace checks passed. Next, verify the six-column layout in Local.

- Connected the manager refund template to its backend and added refund result notices to order details. `git diff --check` passed; PHP lint and Local runtime verification were unavailable in this environment. Next, verify the refund flow in Local.

- Added the manager refund confirmation dialog, double-submit protection, and screen-specific script loading. JavaScript syntax and `git diff --check` passed; PHP lint and Local runtime verification were unavailable in this environment. Next, verify the confirmation flow in Local.

- Added scoped manager refund screen styles with consistent 36px action controls. `git diff --check` passed. Next, verify the refund layout in Local at desktop and mobile widths.

- Added refund table alignment, item status text, quantity steppers, and form field styling. `git diff --check` passed. Next, verify quantity controls and the form layout in Local.

- Added manager refund note, summary, and confirmation dialog styling. `git diff --check` passed. Next, verify the full refund screen in Local.

- Added a mobile card layout for refund lines and explicit hidden-state handling for refund controls and dialogs. `git diff --check` passed. Next, verify the refund screen at narrow widths in Local.
