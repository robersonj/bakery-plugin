# Development log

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
