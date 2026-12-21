<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$groups = bakery_ordering_price_groups();
$product_categories = get_terms( array( 'taxonomy' => 'bo_product_category', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
$product_categories = is_array( $product_categories ) ? $product_categories : array();
$weekday_options = bakery_ordering_weekdays();
$weekday_abbreviations = array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' );
$holiday_options = bakery_ordering_holidays();
$holiday_year = (int) current_time( 'Y' );
$holiday_dates = bakery_ordering_holiday_dates( $holiday_year );
$global_availability = bakery_ordering_global_availability();
$products = bakery_ordering_products();
$bo_customer_mode = $customer_mode;
if ( $bo_customer_mode ) {
	$products = array_values( array_filter( $products, static function ( $product ) {
		return 'publish' === $product->post_status;
	} ) );
}
$active_product_count = count( array_filter( $products, static function ( $product ) { return 'publish' === $product->post_status; } ) );
$inactive_product_count = count( $products ) - $active_product_count;
$editing = ! $bo_customer_mode && isset( $_GET['edit_product'] ) ? get_post( absint( $_GET['edit_product'] ) ) : null;
if ( ! $editing || 'bo_product' !== $editing->post_type ) { $editing = null; }
$duplicate_source = ! $bo_customer_mode && isset( $_GET['duplicate_product'] ) ? get_post( absint( $_GET['duplicate_product'] ) ) : null;
if ( ! $duplicate_source || 'bo_product' !== $duplicate_source->post_type || $editing ) { $duplicate_source = null; }
$form_source = $editing ?: $duplicate_source;
$selected_product_categories = $form_source ? wp_get_object_terms( $form_source->ID, 'bo_product_category', array( 'fields' => 'ids' ) ) : array();
$selected_product_categories = is_array( $selected_product_categories ) ? array_map( 'absint', $selected_product_categories ) : array();
$product_unit_options = bakery_ordering_product_units();
$product_unit = $form_source ? ( get_post_meta( $form_source->ID, '_bo_pack_label', true ) ?: get_post_meta( $form_source->ID, '_bo_unit', true ) ?: 'Each' ) : 'Each';
if ( in_array( strtolower( $product_unit ), array( 'each', 'individually' ), true ) ) { $product_unit = 'Each'; }
if ( ! in_array( strtolower( $product_unit ), array_map( 'strtolower', $product_unit_options ), true ) ) { $product_unit_options[] = $product_unit; }
$product_unit_suffix = bakery_ordering_product_unit_suffix( $product_unit );
$product_available_weekdays = $form_source && metadata_exists( 'post', $form_source->ID, '_bo_available_weekdays' ) ? bakery_ordering_clean_weekdays( get_post_meta( $form_source->ID, '_bo_available_weekdays', true ) ) : array_keys( $weekday_options );
$editing_group = isset( $_GET['edit_group'] ) ? get_post( absint( $_GET['edit_group'] ) ) : null;
if ( ! $editing_group || 'bo_price_group' !== $editing_group->post_type ) { $editing_group = null; }
$bo_admin = $admin;
$bo_view = $view;
$bo_mode = $bo_customer_mode ? 'customer' : 'admin';
$url = add_query_arg( array( 'bakery_dashboard' => '1', 'mode' => $bo_mode ), home_url( '/' ) );
?>
<div class="bo-dashboard bo-catalog-app<?php echo $bo_customer_mode ? ' bo-retail-catalog' : ''; ?>">
	<?php require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main bo-catalog-main">
		<header class="bo-header bo-catalog-header"><img class="bo-hero-pastry" src="<?php echo esc_url( plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) ) ); ?>" alt=""><div class="bo-greeting"><p><?php echo $bo_customer_mode ? 'Shop' : 'Catalog management'; ?></p><h1><?php echo 'groups' === $view ? 'Pricing Groups' : ( 'categories' === $view ? 'Product Categories' : ( 'availability' === $view ? 'Availability' : ( $bo_customer_mode ? 'Product Catalog' : 'Your Products' ) ) ); ?></h1><p class="bo-intro"><?php echo 'availability' === $view ? 'Set product selling days and dates when the bakery is closed.' : ( 'categories' === $view ? 'Organize products into categories for your wholesale catalog.' : ( $bo_customer_mode ? 'Browse products available from the bakery.' : 'Add bakery products, photos, and the prices you offer each customer group.' ) ); ?></p></div></header>
		<?php if ( isset( $_GET['updated'] ) || isset( $_GET['created'] ) ) : ?><div class="bo-catalog-notice" role="status"><?php echo isset( $_GET['created'] ) ? 'Product added to your catalog.' : ( 'availability' === $view ? 'Availability settings saved.' : 'Your changes have been saved.' ); ?></div><?php endif; ?>
		<?php if ( isset( $_GET['error'] ) ) : $catalog_error = sanitize_key( wp_unslash( $_GET['error'] ) ); ?><div class="bo-catalog-notice is-error" role="alert"><?php echo 'expired_schedule' === $catalog_error ? 'Update the product dates before making it active. Its current end date has already passed.' : ( 'availability' === $view ? 'The date was not valid. Your weekly closure settings were saved; please check the date and try again.' : ( ( array(
			'qbo_file' => 'Choose a QuickBooks CSV export (up to 512 KB).',
			'qbo_format' => 'Choose a QuickBooks CSV export with the required product columns.',
			'qbo_preview_expired' => 'This QuickBooks preview is no longer available. Upload the CSV again to start a new preview.',
			'bulk_photo_limit' => 'The selected photos exceed the upload limit for one save. Try fewer or smaller photos.',
			'bulk_photo_failed' => 'Some product photos could not be saved or synced. Check the image formats and upload size.',
			'qbo_edits' => 'The preview edits could not be applied. Check the product names and prices, then try again.',
		)[ $catalog_error ] ?? 'Please enter a product name.' ) ) ); ?></div><?php endif; ?>
		<?php if ( 'availability' === $view ) : ?>
		<section class="bo-card bo-catalog-panel bo-availability-panel"><div class="bo-panel-title"><div><h2>Bakery-wide closures</h2><p>These closures apply across the whole catalog and override each product’s selected selling days.</p></div></div>
		<form method="post" class="bo-catalog-form bo-availability-form" action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="save_availability"><?php wp_nonce_field( 'bakery_ordering_catalog_save_availability' ); ?>
		<fieldset class="bo-weekday-field"><legend>Close every week on</legend><p class="bo-field-hint">Select any weekdays when no products can be ordered.</p><div class="bo-weekday-options"><?php foreach ( $weekday_options as $day => $label ) : ?><label class="bo-day-option"><input type="checkbox" name="closed_weekdays[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $global_availability['closed_weekdays'], true ) ); ?>><span><?php echo esc_html( $weekday_abbreviations[ array_search( $day, array_keys( $weekday_options ), true ) ] ?? $label ); ?></span></label><?php endforeach; ?></div></fieldset>
		<fieldset class="bo-holiday-field"><legend>Recurring holidays</legend><p class="bo-field-hint">Choose holidays to close on each year. Dates below show when each holiday falls in <?php echo esc_html( $holiday_year ); ?>. These use the calendar date itself, without shifting to an observed weekday.</p><div class="bo-holiday-options"><?php foreach ( $holiday_options as $holiday_id => $holiday ) : ?><label class="bo-holiday-option"><input type="checkbox" name="closed_holidays[]" value="<?php echo esc_attr( $holiday_id ); ?>" <?php checked( in_array( $holiday_id, $global_availability['closed_holidays'], true ) ); ?>><span><strong><?php echo esc_html( $holiday['name'] ); ?></strong><small><?php echo esc_html( $holiday['rule'] ); ?></small><small><?php echo esc_html( bakery_ordering_format_calendar_date( $holiday_dates[ $holiday_id ] ) ); ?></small></span></label><?php endforeach; ?></div></fieldset>
		<div class="bo-date-block-editor"><h3>Close a specific date</h3><p class="bo-field-hint">Use this for holidays or one-off closures. The date will be blocked for all products.</p><div class="bo-date-add-row"><label>Date<input type="date" name="blocked_date"></label><label>Reason (optional)<input type="text" name="blocked_date_note" maxlength="120" placeholder="e.g. Thanksgiving"></label></div></div>
		<?php if ( $global_availability['blocked_dates'] ) : ?><fieldset class="bo-date-list"><legend>Blocked dates</legend><?php foreach ( $global_availability['blocked_dates'] as $blocked_date => $note ) : ?><label class="bo-date-row"><input type="checkbox" name="remove_blocked_dates[]" value="<?php echo esc_attr( $blocked_date ); ?>"><span><strong><?php echo esc_html( bakery_ordering_format_calendar_date( $blocked_date ) ); ?></strong><?php if ( $note ) : ?><small><?php echo esc_html( $note ); ?></small><?php endif; ?></span><em>Mark to remove</em></label><?php endforeach; ?><p class="bo-field-hint">Select any dates you want to remove, then save.</p></fieldset><?php endif; ?>
		<div class="bo-form-actions"><button class="bo-button bo-primary" type="submit">Save Availability</button></div></form></section>
		<?php elseif ( 'categories' === $view ) : ?>
		<section class="bo-card bo-catalog-panel"><div class="bo-panel-title"><div><h2>Product categories</h2><p>Create categories, then select them on each product.</p></div></div>
		<form method="post" class="bo-catalog-form bo-category-form" action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="add_category"><?php wp_nonce_field( 'bakery_ordering_catalog_add_category' ); ?><label>Category name<input name="category_name" required maxlength="80" placeholder="e.g. Pastries"></label><div class="bo-form-actions"><button class="bo-button bo-primary" type="submit">Add Category</button></div></form>
		<?php if ( $product_categories ) : ?><div class="bo-category-list"><?php foreach ( $product_categories as $category ) : ?><article class="bo-category-row"><div><strong><?php echo esc_html( $category->name ); ?></strong><span><?php echo esc_html( (int) $category->count ); ?> products</span></div><form method="post" action="<?php echo esc_url( $url ); ?>" data-bo-confirm="Delete this category? Products assigned to it will become uncategorized."><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="delete_category"><input type="hidden" name="term_id" value="<?php echo esc_attr( $category->term_id ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_delete_category' ); ?><button type="submit" aria-label="Delete <?php echo esc_attr( $category->name ); ?>" title="Delete category"><?php echo bakery_ordering_icon( 'delete' ); ?></button></form></article><?php endforeach; ?></div><?php else : ?><div class="bo-empty-state"><span><?php echo bakery_ordering_icon( 'layers' ); ?></span><h3>No categories yet</h3><p>Add a category above to start organizing bakery products.</p></div><?php endif; ?></section>
		<?php elseif ( 'groups' === $view ) : ?>
		<section class="bo-card bo-catalog-panel"><div class="bo-panel-title"><div><h2>Customer pricing groups</h2><p>Create custom groups for customers who receive the same prices.</p></div><button type="button" class="bo-button bo-primary" data-bo-open-form="group">+ Add Price Group</button></div>
		<div class="bo-group-form-wrap" <?php echo $editing_group ? '' : 'hidden'; ?>><form method="post" class="bo-catalog-form" action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="save_group"><input type="hidden" name="group_id" value="<?php echo esc_attr( $editing_group ? $editing_group->ID : 0 ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_save_group' ); ?><h3><?php echo $editing_group ? 'Edit price group' : 'New price group'; ?></h3><label>Group name<input name="group_name" required maxlength="120" value="<?php echo esc_attr( $editing_group ? $editing_group->post_title : '' ); ?>" placeholder="e.g. Independent Cafés"></label><label>Notes (optional)<textarea name="group_description" rows="2" placeholder="Internal note about this pricing tier"><?php echo esc_textarea( $editing_group ? get_post_meta( $editing_group->ID, '_bo_group_description', true ) : '' ); ?></textarea></label><div class="bo-form-actions"><button class="bo-button bo-primary" type="submit"><?php echo $editing_group ? 'Save Group' : 'Create Group'; ?></button><a class="bo-button" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'groups', 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>">Cancel</a></div></form></div>
		<?php if ( ! $groups ) : ?><div class="bo-empty-state"><span><?php echo bakery_ordering_icon( 'layers' ); ?></span><h3>No pricing groups yet</h3><p>Create your first group, then enter different product prices for each group.</p><button type="button" class="bo-button bo-primary" data-bo-open-form="group">Create a Pricing Group</button></div><?php else : ?><div class="bo-group-grid"><?php foreach ( $groups as $group ) : ?><article class="bo-group-tile"><div class="bo-group-mark"><?php echo bakery_ordering_icon( 'layers' ); ?></div><div class="bo-group-copy"><h3><?php echo esc_html( $group->post_title ); ?></h3><p><?php echo esc_html( get_post_meta( $group->ID, '_bo_group_description', true ) ); ?></p></div><span class="bo-group-count"><?php echo esc_html( count( $products ) ); ?> products</span><div class="bo-tile-actions"><a href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'groups', 'edit_group' => $group->ID, 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>">Edit</a><form method="post" action="<?php echo esc_url( $url ); ?>" data-bo-confirm="Delete this pricing group? Its prices will be removed from products."><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="delete_group"><input type="hidden" name="group_id" value="<?php echo esc_attr( $group->ID ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_delete_group' ); ?><button type="submit">Delete</button></form></div></article><?php endforeach; ?></div><?php endif; ?>
		</section>
		<?php else : ?>
		<section class="bo-card bo-catalog-panel"><div class="bo-panel-title"><div><h2>Product catalog</h2><p><?php echo esc_html( $active_product_count ); ?> active<?php echo $inactive_product_count ? esc_html( ' · ' . $inactive_product_count . ' inactive' ) : ''; ?><?php if ( ! $bo_customer_mode ) : ?> · Add details, a photo, and pricing by group.<?php endif; ?></p></div><?php if ( ! $bo_customer_mode ) : ?><div class="bo-panel-buttons"><button class="bo-button" type="button" data-bo-open-bulk-edit>Bulk Edit</button><button class="bo-button" type="button" aria-haspopup="dialog" aria-controls="bo-qbo-import-dialog" data-bo-open-qbo-import>Import</button><a class="bo-button" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'groups', 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>"><?php echo bakery_ordering_icon( 'layers' ); ?>Pricing Groups</a><button class="bo-button bo-primary" type="button" data-bo-open-form="product">+ Add Product</button></div><?php endif; ?></div>
		<?php if ( ! $bo_customer_mode ) : ?>
			<dialog class="bo-bulk-edit-dialog" aria-labelledby="bo-bulk-edit-heading" data-bo-bulk-edit-dialog>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( $url ); ?>" data-bo-bulk-edit-form>
					<input type="hidden" name="bakery_ordering_mode" value="admin">
					<input type="hidden" name="bakery_ordering_action" value="bulk_update_products">
					<input type="hidden" name="bulk_photo_count" value="0">
					<input type="hidden" name="ajax_url" value="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
					<input type="hidden" name="delete_nonce" value="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_bulk_delete_products' ) ); ?>">
					<?php wp_nonce_field( 'bakery_ordering_catalog_bulk_update_products' ); ?>
					<header><div><h2 id="bo-bulk-edit-heading">Bulk edit products</h2><p>Edit catalog details, then save your changes.</p></div><button type="button" class="bo-bulk-close" aria-label="Close bulk edit" data-bo-close-bulk-edit>×</button></header>
					<div class="bo-bulk-edit-scroll" tabindex="0" role="region" aria-label="Editable products">
						<table>
							<thead><tr><th scope="col">Select</th><th scope="col">Photo</th><th scope="col">Product name</th><th scope="col">Price</th><th scope="col">Category</th><th scope="col">Sold by</th><th scope="col">Order increment</th><th scope="col">Quantity included</th><th scope="col">Packaged by</th></tr></thead>
							<tbody>
								<?php foreach ( $products as $bulk_product ) :
									$bulk_categories = wp_get_object_terms( $bulk_product->ID, 'bo_product_category', array( 'fields' => 'ids' ) );
									$bulk_category_id = is_array( $bulk_categories ) && $bulk_categories ? absint( $bulk_categories[0] ) : 0;
									$bulk_unit = get_post_meta( $bulk_product->ID, '_bo_pack_label', true ) ?: get_post_meta( $bulk_product->ID, '_bo_unit', true ) ?: 'Each';
									if ( ! in_array( strtolower( $bulk_unit ), array_map( 'strtolower', $product_unit_options ), true ) ) { $product_unit_options[] = $bulk_unit; }
									$bulk_packaging = get_post_meta( $bulk_product->ID, '_bo_packaged_by', true );
									if ( $bulk_packaging && ! in_array( strtolower( $bulk_packaging ), array_map( 'strtolower', bakery_ordering_packaging_types() ), true ) ) { $bulk_packaging = ''; }
								?>
								<tr data-bo-bulk-row>
									<td><input type="checkbox" class="bo-bulk-row-select" name="delete_products[]" value="<?php echo esc_attr( $bulk_product->ID ); ?>" aria-label="<?php echo esc_attr( 'Select ' . $bulk_product->post_title ); ?>" data-bo-bulk-delete></td>
									<td class="bo-bulk-photo-cell">
										<?php
										$bulk_photo_url = get_the_post_thumbnail_url( $bulk_product, 'thumbnail' );
										$bulk_name = wp_specialchars_decode( $bulk_product->post_title, ENT_QUOTES );
										$bulk_initial = preg_match( '/\p{L}/u', $bulk_name, $bulk_letters ) ? $bulk_letters[0] : '?';
										?>
										<label class="bo-bulk-photo">
											<input type="file" name="product_image_<?php echo esc_attr( $bulk_product->ID ); ?>" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="<?php echo esc_attr( 'Change photo for ' . $bulk_product->post_title ); ?>" data-bo-bulk-photo>
											<img <?php if ( $bulk_photo_url ) : ?>src="<?php echo esc_url( $bulk_photo_url ); ?>"<?php else : ?>hidden<?php endif; ?> alt="">
											<span class="bo-bulk-photo-initial" aria-hidden="true" <?php echo $bulk_photo_url ? 'hidden' : ''; ?>><?php echo esc_html( $bulk_initial ); ?></span>
											<span>Change</span>
										</label>
									</td>
									<td><input name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][name]" value="<?php echo esc_attr( $bulk_product->post_title ); ?>" required aria-label="Product name"></td>
									<td class="bo-bulk-number"><input type="number" min="0" step="0.01" name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][price]" value="<?php echo esc_attr( get_post_meta( $bulk_product->ID, '_bo_base_price', true ) ); ?>" aria-label="Base price"></td>
									<td><select name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][category]" aria-label="Category" data-bo-bulk-option="category"><option value="0">Uncategorized</option><?php foreach ( $product_categories as $bulk_category ) : ?><option value="<?php echo esc_attr( $bulk_category->term_id ); ?>" <?php selected( $bulk_category_id, (int) $bulk_category->term_id ); ?>><?php echo esc_html( $bulk_category->name ); ?></option><?php endforeach; ?><option disabled data-bo-option-divider>──────────</option><option data-bo-add-option>Add Category</option></select></td>
									<td><select name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][unit]" aria-label="Sold by" data-bo-bulk-option="unit"><?php foreach ( $product_unit_options as $bulk_option ) : ?><option value="<?php echo esc_attr( $bulk_option ); ?>" <?php selected( strtolower( $bulk_unit ), strtolower( $bulk_option ) ); ?>><?php echo esc_html( $bulk_option ); ?></option><?php endforeach; ?><option disabled data-bo-option-divider>──────────</option><option data-bo-add-option>Add Option</option></select></td>
									<td class="bo-bulk-number"><input type="number" min="1" step="1" name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][increment]" value="<?php echo esc_attr( max( 1, absint( get_post_meta( $bulk_product->ID, '_bo_pack_quantity', true ) ) ) ); ?>" aria-label="Order increment" required></td>
									<td class="bo-bulk-number"><input type="number" min="1" step="1" name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][unit_quantity]" value="<?php echo esc_attr( get_post_meta( $bulk_product->ID, '_bo_unit_quantity', true ) ); ?>" aria-label="Quantity included"></td>
									<td><select name="products[<?php echo esc_attr( $bulk_product->ID ); ?>][packaged_by]" aria-label="Packaged by" data-bo-bulk-option="packaged_by"><option value="">Not specified</option><?php foreach ( bakery_ordering_packaging_types() as $bulk_option ) : ?><option value="<?php echo esc_attr( $bulk_option ); ?>" <?php selected( strtolower( $bulk_packaging ), strtolower( $bulk_option ) ); ?>><?php echo esc_html( $bulk_option ); ?></option><?php endforeach; ?><option disabled data-bo-option-divider>──────────</option><option data-bo-add-option>Add Option</option></select></td>
								</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<footer><div class="bo-bulk-footer-selection"><label><input type="checkbox" data-bo-bulk-select-all> Select all</label><span data-bo-bulk-selected-count>0 selected</span></div><span role="status" data-bo-bulk-message></span><button type="submit" class="bo-button bo-danger" data-bo-bulk-delete-submit hidden>Delete selected</button><button type="button" class="bo-button bo-quiet" data-bo-close-bulk-edit>Cancel</button><button type="submit" class="bo-button bo-primary" data-bo-bulk-save>Save changes</button></footer>
				</form>
			</dialog>
			<dialog class="bo-qbo-dialog" aria-labelledby="bo-bulk-option-heading" data-bo-bulk-option-dialog>
				<form method="dialog" data-bo-bulk-option-form>
					<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_add_bulk_option' ) ); ?>">
					<h3 id="bo-bulk-option-heading">Add option</h3>
					<label class="bo-bulk-option-name">Name <input type="text" name="option_name" required autofocus></label>
					<p role="status" data-bo-bulk-option-message></p>
					<div class="bo-qbo-dialog-actions">
						<button type="button" class="bo-button bo-quiet" data-bo-cancel-bulk-option>Cancel</button>
						<button type="submit" class="bo-button bo-primary">Add</button>
					</div>
				</form>
			</dialog>
			<dialog class="bo-qbo-dialog" id="bo-qbo-import-dialog" aria-labelledby="bo-qbo-import-heading">
				<form class="bo-qbo-import" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $url ); ?>">
					<input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>">
					<input type="hidden" name="bakery_ordering_action" value="import_qbo_products">
					<?php wp_nonce_field( 'bakery_ordering_catalog_import_qbo_products' ); ?>
					<h3 id="bo-qbo-import-heading">Import QuickBooks products</h3>
					<p>Choose a Products and Services CSV export from QuickBooks Online.</p>
					<div class="bo-qbo-file-picker">
						<input id="bo-qbo-products-file" type="file" name="qbo_products_file" accept=".csv,text/csv" aria-describedby="bo-qbo-file-name" required autofocus>
						<label class="bo-button" for="bo-qbo-products-file">Choose file</label>
						<output id="bo-qbo-file-name" for="bo-qbo-products-file" data-bo-qbo-file-name>No file selected</output>
					</div>
					<label class="bo-qbo-preview"><input type="checkbox" name="qbo_preview" value="1" checked> Preview only</label>
					<p class="bo-qbo-preview-hint">Review rows and edit names or prices before saving.</p>
					<div class="bo-qbo-dialog-actions">
						<button type="button" class="bo-button bo-quiet" data-bo-close-qbo-import>Cancel</button>
						<button type="submit" class="bo-button bo-primary" data-bo-qbo-submit>Preview import</button>
					</div>
				</form>
			</dialog>
		<?php endif; ?>
		<?php if ( ! $bo_customer_mode && current_user_can( 'manage_options' ) && 'products' === $view ) : ?>
			<section class="bo-qbo-recategory-tools" aria-labelledby="bo-qbo-recategory-heading">
				<div><h3 id="bo-qbo-recategory-heading">Existing product categories</h3><p>Preview or apply the QuickBooks category rules to products already in Bakery Ordering.</p></div>
				<form method="post" action="<?php echo esc_url( $url ); ?>">
					<input type="hidden" name="bakery_ordering_action" value="recategorize_qbo_products">
					<input type="hidden" name="qbo_recategory_preview" value="0">
					<?php wp_nonce_field( 'bakery_ordering_catalog_recategorize_qbo_products' ); ?>
					<label><input type="checkbox" name="qbo_recategory_preview" value="1" checked> Preview only</label><span class="bo-field-hint">Clear Preview only to apply category changes.</span>
					<button type="submit" class="bo-button">Recategorize imported products</button>
				</form>
			</section>
		<?php endif; ?>
		<?php if ( ! $bo_customer_mode && current_user_can( 'manage_options' ) && isset( $_GET['qbo_recategory_results'] ) ) : ?>
			<?php $recategory_results = get_transient( bakery_ordering_qbo_recategory_results_key() ); ?>
			<?php if ( is_array( $recategory_results ) ) : ?>
				<section class="bo-qbo-results" aria-labelledby="bo-qbo-recategory-results-heading">
					<div class="bo-qbo-results-header"><h3 id="bo-qbo-recategory-results-heading">Existing product recategorization <?php echo $recategory_results['preview'] ? 'preview' : 'results'; ?></h3><?php if ( $recategory_results['preview'] ) : ?><a class="bo-button" href="<?php echo esc_url( remove_query_arg( 'qbo_recategory_results' ) ); ?>">Dismiss</a><?php endif; ?></div>
					<p role="status"><?php echo esc_html( sprintf( '%d products reviewed', count( $recategory_results['rows'] ) ) ); ?></p>
					<div class="bo-qbo-results-scroll" tabindex="0" role="region" aria-label="Existing product category results"><table>
						<thead><tr><th scope="col">Code</th><th scope="col">Name</th><th scope="col">Old categories</th><th scope="col">New category</th><th scope="col">Flags</th></tr></thead>
						<tbody><?php foreach ( $recategory_results['rows'] as $recategory_row ) : ?><tr><td><?php echo esc_html( $recategory_row['code'] ); ?></td><td><?php echo esc_html( $recategory_row['name'] ); ?></td><td><?php echo esc_html( implode( ', ', $recategory_row['old_categories'] ) ?: '—' ); ?></td><td><?php echo esc_html( $recategory_row['new_category'] ); ?></td><td><?php echo esc_html( implode( '; ', $recategory_row['flags'] ) ?: '—' ); ?></td></tr><?php endforeach; ?></tbody>
					</table></div>
					<?php if ( $recategory_results['cleanup'] ) : ?><h4>Legacy category cleanup</h4><ul class="bo-qbo-cleanup-list"><?php foreach ( $recategory_results['cleanup'] as $cleanup ) : ?><li><strong><?php echo esc_html( $cleanup['name'] ); ?>:</strong> <?php
						if ( $cleanup['products'] ) {
							echo esc_html( 'kept in Bakery Ordering; still assigned to ' . implode( ', ', array_map( static function ( $product ) { return ( $product['code'] ? $product['code'] . ' — ' : '' ) . $product['name']; }, $cleanup['products'] ) ) . '.' );
						} elseif ( $recategory_results['preview'] && ! empty( $cleanup['bo_exists'] ) ) {
							echo 'would be deleted from Bakery Ordering.';
						} elseif ( ! empty( $cleanup['deleted'] ) ) {
							echo 'deleted from Bakery Ordering.';
						} else {
							echo 'not present in Bakery Ordering.';
						}
						if ( $cleanup['woocommerce_note'] ) { echo ' ' . esc_html( $cleanup['woocommerce_note'] ); }
						if ( $cleanup['woocommerce_products'] ) { echo ' Used by WooCommerce products: ' . esc_html( implode( ', ', array_map( static function ( $product ) { return ( $product['sku'] ? $product['sku'] . ' — ' : '' ) . $product['name']; }, $cleanup['woocommerce_products'] ) ) ) . '.'; }
						if ( ! empty( $cleanup['woocommerce_deleted'] ) ) { echo ' WooCommerce category deleted.'; }
					?></li><?php endforeach; ?></ul><?php endif; ?>
				</section>
			<?php else : ?><p role="status">The recategorization results have expired.</p><?php endif; ?>
		<?php endif; ?>
		<?php if ( ! $bo_customer_mode && current_user_can( 'manage_options' ) && isset( $_GET['qbo_results'] ) ) : ?>
			<?php $qbo_results = get_transient( bakery_ordering_qbo_import_results_key() ); ?>
			<?php if ( is_array( $qbo_results ) ) : ?>
				<section class="bo-qbo-results" aria-labelledby="bo-qbo-results-heading">
					<div class="bo-qbo-results-header">
						<h3 id="bo-qbo-results-heading"><?php echo $qbo_results['preview'] ? 'QuickBooks preview' : 'QuickBooks import results'; ?></h3>
						<?php if ( $qbo_results['preview'] ) : ?>
							<button type="button" class="bo-button" data-bo-dismiss-qbo-preview>Dismiss</button>
						<?php endif; ?>
					</div>
					<p role="status"><?php echo esc_html( sprintf(
						$qbo_results['preview'] ? '%d to create · %d to update · %d skipped · %d errors' : '%d created · %d updated · %d skipped · %d errors',
						$qbo_results['totals']['create'], $qbo_results['totals']['update'], $qbo_results['totals']['skip'], $qbo_results['totals']['error']
					) ); ?></p>
					<?php $qbo_category_counts = array(); foreach ( $qbo_results['rows'] as $category_row ) { if ( in_array( $category_row['action'], array( 'create', 'update' ), true ) ) { $category_name = $category_row['category'] ?: 'needs category'; $qbo_category_counts[ $category_name ] = ( $qbo_category_counts[ $category_name ] ?? 0 ) + 1; } } ?>
					<?php if ( $qbo_category_counts ) : ?><p>Categories: <?php echo esc_html( implode( ' · ', array_map( static function ( $name, $count ) { return $name . ' ' . $count; }, array_keys( $qbo_category_counts ), array_values( $qbo_category_counts ) ) ) ); ?></p><?php endif; ?>
					<?php $qbo_editable = $qbo_results['preview'] && ! empty( $qbo_results['token'] ) && ( $qbo_results['totals']['create'] || $qbo_results['totals']['update'] ); ?>
					<?php if ( $qbo_editable ) : ?>
						<form method="post" action="<?php echo esc_url( $url ); ?>" data-bo-qbo-preview-form>
							<?php wp_nonce_field( 'bakery_ordering_catalog_apply_qbo_preview' ); ?>
							<input type="hidden" name="bakery_ordering_action" value="apply_qbo_preview">
							<input type="hidden" name="qbo_preview_token" value="<?php echo esc_attr( $qbo_results['token'] ); ?>">
							<input type="hidden" name="qbo_edits">
							<p>Edit names and base prices below. A blank price keeps the current price for an existing product.</p>
					<?php endif; ?>
					<div class="bo-qbo-results-scroll" tabindex="0" role="region" aria-label="QuickBooks result rows">
						<table>
						<thead><tr><th scope="col">Row</th><th scope="col">Code</th><th scope="col">Name</th><th scope="col">Base price</th><th scope="col">Action</th><th scope="col">Type</th><th scope="col">Category</th><th scope="col">SKU</th><th scope="col">Reason</th></tr></thead>
							<tbody>
								<?php foreach ( $qbo_results['rows'] as $qbo_row ) : ?>
									<?php $qbo_row_editable = $qbo_editable && in_array( $qbo_row['action'], array( 'create', 'update' ), true ); ?>
									<tr data-bo-qbo-row="<?php echo esc_attr( $qbo_row['row'] ); ?>">
										<td><?php echo esc_html( $qbo_row['row'] ); ?></td>
										<td><?php echo esc_html( $qbo_row['code'] ); ?></td>
										<?php if ( $qbo_row_editable ) : ?>
											<td><input type="text" data-bo-qbo-field="name" aria-label="<?php echo esc_attr( 'Name for item ' . $qbo_row['code'] ); ?>" value="<?php echo esc_attr( $qbo_row['name'] ); ?>" required></td>
											<td><input type="number" step="0.01" data-bo-qbo-field="price" aria-label="<?php echo esc_attr( 'Base price for item ' . $qbo_row['code'] ); ?>" value="<?php echo esc_attr( $qbo_row['price'] ); ?>" <?php echo 'create' === $qbo_row['action'] ? 'required' : ''; ?>></td>
										<?php else : ?>
											<td><?php echo esc_html( $qbo_row['name'] ); ?></td>
											<td><?php echo esc_html( $qbo_row['price'] ?? '' ); ?></td>
										<?php endif; ?>
										<td><?php echo esc_html( $qbo_row['action'] ); ?></td>
										<td><?php echo esc_html( ucfirst( $qbo_row['type'] ) ); ?></td>
										<td><?php echo esc_html( $qbo_row['category'] ); ?></td>
										<td><?php echo esc_html( $qbo_row['sku'] ); ?></td>
										<td><?php echo esc_html( $qbo_row['reason'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php if ( $qbo_editable ) : ?>
							<button type="submit" class="bo-button bo-primary bo-qbo-apply" disabled>Import products</button>
						</form>
					<?php endif; ?>
				</section>
			<?php else : ?>
				<p role="status">The QuickBooks results have expired. Upload the CSV again to review the rows.</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! $bo_customer_mode ) : ?>
		<div class="bo-product-form-wrap" <?php echo $form_source ? '' : 'hidden'; ?>><form method="post" enctype="multipart/form-data" class="bo-catalog-form bo-product-form" action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="save_product"><input type="hidden" name="product_id" value="<?php echo esc_attr( $editing ? $editing->ID : 0 ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_save_product' ); ?><input type="hidden" name="duplicate_source_id" value="<?php echo esc_attr( $duplicate_source ? $duplicate_source->ID : 0 ); ?>"><h3><?php echo $editing ? 'Edit product' : ( $duplicate_source ? 'Duplicate product' : 'Add a product' ); ?></h3>
			<div class="bo-product-editor-layout"><div class="bo-editor-fields"><div class="bo-form-grid"><label>Product type<select name="product_type" required><option value="wholesale" <?php selected( get_post_meta( $form_source ? $form_source->ID : 0, '_bo_product_type', true ) ?: 'wholesale', 'wholesale' ); ?>>Wholesale</option><option value="retail" <?php selected( get_post_meta( $form_source ? $form_source->ID : 0, '_bo_product_type', true ) ?: 'wholesale', 'retail' ); ?>>Retail</option></select><span class="bo-field-hint">Choose whether this catalog product is sold retail or wholesale.</span></label><label class="bo-field-wide">Product name *<input name="product_name" required maxlength="180" value="<?php echo esc_attr( $form_source ? ( $duplicate_source ? 'Copy of ' . $form_source->post_title : $form_source->post_title ) : '' ); ?>" placeholder="e.g. Butter Croissant"></label><fieldset class="bo-field-wide bo-description-field"><legend>Description</legend><textarea name="description" rows="3" placeholder="A short description for your team"><?php echo esc_textarea( $form_source ? $form_source->post_content : '' ); ?></textarea></fieldset><div class="bo-product-order-row"><label>Order increment<input name="order_increment" type="number" min="1" step="1" required value="<?php echo esc_attr( $form_source ? max( 1, absint( get_post_meta( $form_source->ID, '_bo_pack_quantity', true ) ) ) : 1 ); ?>" placeholder="1"><span class="bo-field-hint">Customers order in multiples of this many selected units.</span></label><div class="bo-sold-by-field"><label for="bo-product-unit-select">Sold by</label><div class="bo-sold-by-row"><select id="bo-product-unit-select" name="item_unit" data-bo-unit><?php foreach ( $product_unit_options as $unit_option ) : ?><option value="<?php echo esc_attr( $unit_option ); ?>" <?php selected( strtolower( $unit_option ), strtolower( $product_unit ) ); ?>><?php echo esc_html( $unit_option ); ?></option><?php endforeach; ?></select><button type="button" class="bo-button bo-add-unit-button" data-bo-add-unit>+ Add unit</button></div><span class="bo-field-hint">Prices are per selected unit.</span><div class="bo-add-unit-row" data-bo-new-unit-row hidden><input type="text" maxlength="40" placeholder="e.g. Half Sheet" aria-label="New unit name" data-bo-new-unit><button type="button" class="bo-button" data-bo-confirm-unit>Add</button></div></div><label>Packaged by<select name="packaged_by" data-bo-packaging-select><option value="">Not specified</option><?php foreach ( array_values( array_unique( array_merge( $product_unit_options, array( 'Bag' ) ) ) ) as $package_option ) : ?><option value="<?php echo esc_attr( $package_option ); ?>" <?php selected( strtolower( $package_option ), strtolower( $form_source ? get_post_meta( $form_source->ID, '_bo_packaged_by', true ) : '' ) ); ?>><?php echo esc_html( $package_option ); ?></option><?php endforeach; ?></select><button type="button" class="bo-button" data-bo-add-packaging>+ Add packaging type</button><div class="bo-add-unit-row" data-bo-new-packaging-row hidden><input type="text" maxlength="40" placeholder="e.g. Bag" aria-label="New packaging type" data-bo-new-packaging><button type="button" class="bo-button" data-bo-confirm-packaging>Add</button></div><span class="bo-field-hint">The container or package used to group these pieces.</span></label><label>Quantity included<input name="unit_quantity" type="number" min="1" step="1" value="<?php echo esc_attr( $form_source ? absint( get_post_meta( $form_source->ID, '_bo_unit_quantity', true ) ) : '' ); ?>" placeholder="e.g. 20"><span class="bo-field-hint">Individual pieces included in one package.</span></label><label>Product code / SKU<input name="sku" value="<?php echo esc_attr( $form_source ? get_post_meta( $form_source->ID, '_bo_sku', true ) : '' ); ?>" placeholder="Optional"></label></div><div class="bo-price-availability-row"><label class="bo-base-price-field">Base price <span class="bo-field-hint">Per selected unit · optional default</span><div class="bo-money-input"><span>$</span><input name="base_price" type="number" min="0" step="0.01" value="<?php echo esc_attr( $form_source ? get_post_meta( $form_source->ID, '_bo_base_price', true ) : '' ); ?>" placeholder="0.00"></div><?php if ( ! $groups ) : ?><div class="bo-inline-hint bo-base-price-hint">Want different prices for different customers? <a href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'groups', 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>">Create a pricing group</a> first.</div><?php endif; ?></label><fieldset class="bo-weekday-field bo-product-weekdays"><legend>Product availability</legend><p class="bo-field-hint">Select every weekday this product is offered. Bakery-wide closures will still block it.</p><div class="bo-weekday-options"><?php foreach ( $weekday_options as $day => $label ) : ?><label class="bo-day-option"><input type="checkbox" name="available_weekdays[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $product_available_weekdays, true ) ); ?>><span><?php echo esc_html( $weekday_abbreviations[ array_search( $day, array_keys( $weekday_options ), true ) ] ?? $label ); ?></span></label><?php endforeach; ?></div></fieldset></div></div></div><div class="bo-editor-preview-column"><div class="bo-live-preview-wrap" <?php echo $form_source ? '' : 'hidden'; ?>>
				<div class="bo-live-preview-heading"><h4>Live product preview</h4><span>Updates as you edit</span></div>
				<article class="bo-product-card bo-live-product-card">
					<div class="bo-product-photo"><img data-preview-image data-default-src="<?php echo esc_url( plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) ) ); ?>" src="<?php echo esc_url( $form_source && has_post_thumbnail( $form_source ) ? get_the_post_thumbnail_url( $form_source, 'large' ) : plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) ) ); ?>" alt=""><span class="bo-product-unit" data-preview-unit><?php echo esc_html( bakery_ordering_product_order_rule( $product_unit, $form_source ? get_post_meta( $form_source->ID, '_bo_pack_quantity', true ) : 1, $form_source ? get_post_meta( $form_source->ID, '_bo_unit_quantity', true ) : 0, $form_source ? get_post_meta( $form_source->ID, '_bo_packaged_by', true ) : '' ) ); ?></span></div>
					<div class="bo-product-details"><div class="bo-product-title-row"><div><h3 data-preview-name><?php echo esc_html( $form_source ? ( $duplicate_source ? 'Copy of ' . $form_source->post_title : $form_source->post_title ) : 'Product name' ); ?></h3></div></div><p class="bo-product-description" data-preview-description><?php echo esc_html( $form_source ? ( wp_trim_words( $form_source->post_content, 16 ) ?: 'Product description will appear here.' ) : 'Product description will appear here.' ); ?></p><div class="bo-product-prices"><span class="bo-base-price"><strong><span data-preview-base><?php echo $form_source && '' !== get_post_meta( $form_source->ID, '_bo_base_price', true ) ? '$' . esc_html( get_post_meta( $form_source->ID, '_bo_base_price', true ) ) : '—'; ?></span><small data-preview-price-unit<?php echo $form_source && '' !== get_post_meta( $form_source->ID, '_bo_base_price', true ) ? '' : ' hidden'; ?>> / <?php echo esc_html( $product_unit_suffix ); ?></small></strong></span><?php foreach ( $groups as $group ) : $stored_preview_prices = $form_source ? get_post_meta( $form_source->ID, '_bo_group_prices', true ) : array(); $stored_preview_prices = is_array( $stored_preview_prices ) ? $stored_preview_prices : array(); ?><span><?php echo esc_html( $group->post_title ); ?><strong><span data-preview-group="<?php echo esc_attr( $group->ID ); ?>"><?php echo isset( $stored_preview_prices[ $group->ID ] ) ? '$' . esc_html( $stored_preview_prices[ $group->ID ] ) : '—'; ?></span><small data-preview-price-unit<?php echo isset( $stored_preview_prices[ $group->ID ] ) ? '' : ' hidden'; ?>> / <?php echo esc_html( $product_unit_suffix ); ?></small></strong></span><?php endforeach; ?></div></div>
				</article>
				</div>
				<div class="bo-live-photo-picker"><div class="bo-field-wide"><span class="bo-field-label">Product photo</span><div class="bo-photo-controls"><label class="bo-upload"><input type="file" name="product_image" accept="image/jpeg,image/png,image/webp,image/gif" data-bo-image><span class="bo-upload-preview"><?php if ( $editing && has_post_thumbnail( $form_source ) ) { echo get_the_post_thumbnail( $form_source, 'thumbnail' ); } else { echo bakery_ordering_icon( 'croissant' ); } ?><span class="bo-upload-placeholder-overlay" aria-hidden="true"<?php echo $editing && has_post_thumbnail( $form_source ) ? ' hidden' : ''; ?>><?php echo bakery_ordering_icon( 'upload' ); ?></span></span><span><strong>Choose a photo</strong><small>JPG, PNG, WebP or GIF</small></span></label><input type="hidden" name="remove_image" value="0" data-bo-remove-image-flag><button type="button" class="bo-image-remove" data-bo-remove-image aria-label="Remove current product photo" title="Remove photo" <?php disabled( ! ( $editing && has_post_thumbnail( $form_source ) ) ); ?>><span aria-hidden="true"><?php echo bakery_ordering_icon( 'delete' ); ?></span></button></div><p class="bo-image-status" data-bo-image-status aria-live="polite"></p></div>
				<fieldset class="bo-product-category-field"><legend>Categories</legend><div class="bo-category-picker"><input type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="bo-category-results-<?php echo esc_attr( $editing ? $editing->ID : ( $duplicate_source ? $duplicate_source->ID : 'new' ) ); ?>" placeholder="Search categories…" aria-label="Search product categories" data-bo-category-search><div class="bo-category-results" role="listbox" id="bo-category-results-<?php echo esc_attr( $editing ? $editing->ID : ( $duplicate_source ? $duplicate_source->ID : 'new' ) ); ?>" data-bo-category-results hidden><?php foreach ( $product_categories as $category ) : ?><button type="button" role="option" data-bo-select-category data-category-id="<?php echo esc_attr( $category->term_id ); ?>" data-category-name="<?php echo esc_attr( $category->name ); ?>"><?php echo esc_html( $category->name ); ?></button><?php endforeach; ?><p data-bo-category-no-results hidden>No matching categories</p></div></div><div class="bo-selected-categories" data-bo-selected-categories><?php foreach ( $product_categories as $category ) : if ( in_array( (int) $category->term_id, $selected_product_categories, true ) ) : ?><label class="bo-selected-category"><input type="checkbox" name="product_categories[]" value="<?php echo esc_attr( $category->term_id ); ?>" checked><span><?php echo esc_html( $category->name ); ?></span><button type="button" data-bo-remove-selected-category aria-label="Remove <?php echo esc_attr( $category->name ); ?>">×</button></label><?php endif; endforeach; ?></div><div class="bo-add-category-row" data-bo-new-category-row hidden><input type="text" maxlength="80" placeholder="e.g. Pastries" aria-label="New product category" data-bo-new-category><button type="button" class="bo-button" data-bo-confirm-category>Add</button></div><button type="button" class="bo-button bo-inline-add-category" data-bo-add-category>+ Add category</button><span class="bo-field-hint">Search and select every category that applies.</span></fieldset>
			</div></div></div>
			<label class="bo-product-taxable"><input type="checkbox" name="taxable" value="yes" <?php checked( ! $editing || 'no' !== get_post_meta( $editing->ID, '_bo_taxable', true ) ); ?>> Taxable</label>
			<?php
			$qbo_details = array();
			if ( $editing ) {
				foreach ( array( 'item_code' => 'Item code', 'item_type' => 'Item type', 'income_account' => 'Income account', 'last_import' => 'Last import' ) as $qbo_field => $qbo_label ) {
					$qbo_value = get_post_meta( $editing->ID, '_bo_qbo_' . $qbo_field, true );
					if ( '' !== $qbo_value ) {
						$qbo_details[ $qbo_label ] = 'last_import' === $qbo_field ? bakery_ordering_format_calendar_date( $qbo_value ) : $qbo_value;
					}
				}
			}
			?>
			<?php if ( $qbo_details ) : ?>
				<section class="bo-qbo-details" aria-labelledby="bo-qbo-details-heading">
					<h4 id="bo-qbo-details-heading">QuickBooks details</h4>
					<dl>
						<?php foreach ( $qbo_details as $qbo_label => $qbo_value ) : ?>
							<div><dt><?php echo esc_html( $qbo_label ); ?></dt><dd><?php echo esc_html( $qbo_value ); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				</section>
			<?php endif; ?>
			<?php if ( $groups ) : ?><div class="bo-price-editor"><h4>Prices by customer group</h4><p>Set a price for any group. Leave a price blank if it has no special price yet.</p><div class="bo-price-grid"><?php foreach ( $groups as $group ) : $stored = $form_source ? get_post_meta( $form_source->ID, '_bo_group_prices', true ) : array(); $stored = is_array( $stored ) ? $stored : array(); ?><label><?php echo esc_html( $group->post_title ); ?><span class="bo-money-input"><span>$</span><input name="group_prices[<?php echo esc_attr( $group->ID ); ?>]" type="number" min="0" step="0.01" value="<?php echo esc_attr( isset( $stored[ $group->ID ] ) ? $stored[ $group->ID ] : '' ); ?>" placeholder="0.00"></span></label><?php endforeach; ?></div></div><?php endif; ?>
			<div class="bo-form-actions"><button class="bo-button bo-primary" type="submit" name="save_product" value="1">Save Product</button><?php if ( ! $editing ) : ?><button class="bo-button" type="submit" name="save_and_add" value="1">Save &amp; Add Another</button><?php endif; ?><a class="bo-button bo-quiet" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'products', 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>">Cancel</a></div></form>
		</div><?php endif; ?>
		<?php if ( ! $form_source ) : ?>
		<?php if ( $products ) : ?>
		<div class="bo-product-filters" data-bo-product-filters hidden>
			<div class="bo-filter-category-group"><label for="bo-product-category-filter">Category<select id="bo-product-category-filter" data-bo-product-category-filter aria-controls="bo-product-grid"><option value="">All categories</option><?php foreach ( $product_categories as $category ) : ?><option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option><?php endforeach; ?></select></label><p class="bo-filter-count" data-bo-filter-count role="status" aria-live="polite" aria-atomic="true"></p></div>
			<div class="bo-filter-search-group"><button type="button" class="bo-filter-clear" data-bo-clear-filters>Clear filters</button><button type="button" class="bo-filter-sort" data-bo-sort-az aria-label="Sort products A to Z" title="Sort products A to Z"><span aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M8 5v14m0 0-3-3m3 3 3-3M16 19V5m0 0-3 3m3-3 3 3"></path></svg></span></button><button type="button" class="bo-filter-sort bo-filter-sort-recent" data-bo-sort-recent aria-label="Sort products by recently added" title="Sort products by recently added"><span aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="12" r="8.5"></circle><path d="M12 7v5l3.5 2"></path></svg></span></button><label class="bo-product-search" for="bo-product-search-input">Search by name or SKU<input id="bo-product-search-input" type="search" autocomplete="off" data-bo-product-search aria-controls="bo-product-grid"></label></div>
		</div>
		<p class="bo-filter-empty" data-bo-filter-empty hidden>No products match your search and category filters.</p>
		<?php endif; ?>
		<?php if ( ! $products ) : ?><div class="bo-empty-state"><span><?php echo bakery_ordering_icon( 'croissant' ); ?></span><h3><?php echo $bo_customer_mode ? 'No products are available right now' : 'Your catalog is ready for its first product'; ?></h3><?php if ( ! $bo_customer_mode ) : ?><p>Add a product, upload a photo, and set its selling unit and customer group prices.</p><button type="button" class="bo-button bo-primary" data-bo-open-form="product">Add Your First Product</button><?php endif; ?></div><?php else : ?><div class="bo-product-grid" id="bo-product-grid"><?php if ( ! $bo_customer_mode ) : ?><button type="button" class="bo-add-product-card" data-bo-open-form="product"><?php echo bakery_ordering_icon( 'box-add' ); ?><span>Add Product</span></button><?php endif; ?><?php foreach ( $products as $product ) : if ( ( $editing && (int) $product->ID === (int) $editing->ID ) || ( $duplicate_source && (int) $product->ID === (int) $duplicate_source->ID ) ) { continue; } $prices = get_post_meta( $product->ID, '_bo_group_prices', true ); $prices = is_array( $prices ) ? $prices : array(); $product_unit = get_post_meta( $product->ID, '_bo_pack_label', true ) ?: get_post_meta( $product->ID, '_bo_unit', true ) ?: 'Each'; if ( in_array( strtolower( $product_unit ), array( 'each', 'individually' ), true ) ) { $product_unit = 'Each'; } $unit_suffix = bakery_ordering_product_unit_suffix( $product_unit ); $order_increment = max( 1, absint( get_post_meta( $product->ID, '_bo_pack_quantity', true ) ) ); $product_start_date = get_post_meta( $product->ID, '_bo_product_start_date', true ); $product_end_date = get_post_meta( $product->ID, '_bo_product_end_date', true ); $is_inactive = 'draft' === $product->post_status; $product_sku = get_post_meta( $product->ID, '_bo_sku', true ); $assigned_categories = wp_get_object_terms( $product->ID, 'bo_product_category' ); $filter_category_ids = is_array( $assigned_categories ) ? wp_list_pluck( $assigned_categories, 'term_id' ) : array(); ?><article class="bo-product-card<?php echo $is_inactive ? ' is-inactive' : ''; ?>" data-bo-product-status="<?php echo $is_inactive ? 'inactive' : 'active'; ?>" data-bo-product-name="<?php echo esc_attr( $product->post_title ); ?>" data-bo-product-sku="<?php echo esc_attr( $product_sku ); ?>" data-bo-product-added="<?php echo esc_attr( strtotime( $product->post_date ) ); ?>" data-bo-product-categories="<?php echo esc_attr( implode( ' ', $filter_category_ids ) ); ?>">
				<?php if ( $bo_customer_mode ) { require __DIR__ . '/customer-product.php'; echo '</article>'; continue; } ?>
				<a class="bo-card-open" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'products', 'edit_product' => $product->ID, 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>" aria-label="Edit details for <?php echo esc_attr( $product->post_title ); ?>"></a>
				<div class="bo-product-photo">
					<?php if ( has_post_thumbnail( $product ) ) { echo get_the_post_thumbnail( $product, 'large' ); } else { echo bakery_ordering_icon( 'croissant' ); } ?>
					<button type="button" class="bo-card-schedule<?php echo $is_inactive ? ' is-inactive' : ''; ?><?php echo $product_end_date ? ' has-end-date' : ''; ?>" data-bo-open-card-schedule aria-expanded="false" aria-label="Set schedule for <?php echo esc_attr( $product->post_title ); ?>" title="<?php echo esc_attr( $product_end_date ? 'Edit product schedule through ' . bakery_ordering_format_calendar_date( $product_end_date ) : 'Set product end date' ); ?>"><?php echo bakery_ordering_icon( 'calendar' ); ?><?php if ( $product_end_date || $is_inactive ) : ?><span><?php echo esc_html( $is_inactive ? 'INACTIVE' : bakery_ordering_format_short_calendar_date( $product_end_date ) ); ?></span><?php endif; ?></button>
					<div class="bo-card-tools">
						<a class="bo-card-tool bo-card-duplicate" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'products', 'duplicate_product' => $product->ID, 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>" aria-label="Duplicate <?php echo esc_attr( $product->post_title ); ?>" title="Duplicate product"><?php echo bakery_ordering_icon( 'duplicate' ); ?></a>
						<a class="bo-card-tool bo-card-edit" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'products', 'edit_product' => $product->ID, 'mode' => $bo_mode ), home_url( '/' ) ) ); ?>" aria-label="Edit <?php echo esc_attr( $product->post_title ); ?>" title="Edit product"><?php echo bakery_ordering_icon( 'edit' ); ?></a>
						<form method="post" action="<?php echo esc_url( $url ); ?>" data-bo-confirm="Delete this product from the catalog?">
							<input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="delete_product">
							<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->ID ); ?>">
							<?php wp_nonce_field( 'bakery_ordering_catalog_delete_product' ); ?>
							<button class="bo-card-tool bo-card-delete" type="submit" aria-label="Delete <?php echo esc_attr( $product->post_title ); ?>" title="Delete product"><?php echo bakery_ordering_icon( 'delete' ); ?></button>
						</form>
					</div>
				</div>
				<div class="bo-product-details">
					<div class="bo-product-title-row">
						<div><h3><?php echo esc_html( $product->post_title ); ?></h3>
						<?php if ( '' !== $product_sku ) : ?><p class="bo-sku">SKU <?php echo esc_html( $product_sku ); ?></p><?php endif; ?></div>
					</div>
					<p class="bo-product-description"><?php echo esc_html( wp_trim_words( $product->post_content, 16 ) ); ?></p>
					<p class="bo-card-order-rule"><?php echo esc_html( bakery_ordering_product_order_rule( $product_unit, $order_increment, get_post_meta( $product->ID, '_bo_unit_quantity', true ), get_post_meta( $product->ID, '_bo_packaged_by', true ) ) ); ?></p>
					<div class="bo-product-prices">
						<div class="bo-card-price-category-row"><?php if ( is_array( $assigned_categories ) && $assigned_categories ) : ?><div class="bo-product-category-chips" aria-label="Product categories"><?php foreach ( $assigned_categories as $assigned_category ) : ?><button type="button" class="bo-product-category-chip" data-bo-edit-card-category data-category-id="<?php echo esc_attr( $assigned_category->term_id ); ?>" data-category-name="<?php echo esc_attr( $assigned_category->name ); ?>" aria-label="Edit category <?php echo esc_attr( $assigned_category->name ); ?>"><?php echo esc_html( $assigned_category->name ); ?></button><?php endforeach; ?></div><?php else : ?><button type="button" class="bo-card-add-category" data-bo-open-card-category>+ Category</button><?php endif; ?><span class="bo-base-price"><strong><?php echo '' !== get_post_meta( $product->ID, '_bo_base_price', true ) ? '$' . esc_html( get_post_meta( $product->ID, '_bo_base_price', true ) ) : '—'; ?><small<?php echo '' !== get_post_meta( $product->ID, '_bo_base_price', true ) ? '' : ' hidden'; ?>> / <?php echo esc_html( $unit_suffix ); ?></small></strong></span></div>
						<?php if ( ! $bo_customer_mode ) : foreach ( $groups as $group ) : if ( isset( $prices[ $group->ID ] ) ) : ?><span><?php echo esc_html( $group->post_title ); ?><strong>$<?php echo esc_html( $prices[ $group->ID ] ); ?><small> / <?php echo esc_html( $unit_suffix ); ?></small></strong></span><?php endif; endforeach; endif; ?>
					</div>
					<?php if ( ! is_array( $assigned_categories ) || ! $assigned_categories ) : ?><form method="post" class="bo-card-category-popover" data-bo-card-category-popover hidden action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="assign_product_category"><input type="hidden" name="product_id" value="<?php echo esc_attr( $product->ID ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_assign_product_category' ); ?><?php if ( $product_categories ) : ?><label>Choose a category<select name="category_id"><option value="">Select category</option><?php foreach ( $product_categories as $category ) : ?><option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option><?php endforeach; ?></select></label><?php endif; ?><label>Create a new category<input type="text" name="new_category_name" maxlength="80" placeholder="e.g. Pastries"></label><button class="bo-button bo-primary" type="submit">Add to Product</button></form><?php endif; ?>
					<?php if ( is_array( $assigned_categories ) && $assigned_categories ) : ?><form method="post" class="bo-card-category-popover bo-card-category-edit-popover" data-bo-card-category-edit-popover hidden action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="edit_product_category"><input type="hidden" name="product_id" value="<?php echo esc_attr( $product->ID ); ?>"><input type="hidden" name="term_id" value="" data-bo-edit-category-id><?php wp_nonce_field( 'bakery_ordering_catalog_edit_product_category' ); ?><label>Switch category<select name="new_category_id"><option value="">Select category</option><?php foreach ( $product_categories as $category ) : ?><option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option><?php endforeach; ?></select></label><button class="bo-button bo-primary" type="submit" name="category_operation" value="switch_category">Switch category</button><label>Category name<input type="text" name="category_name" maxlength="80" data-bo-edit-category-name required></label><div class="bo-category-edit-actions"><button class="bo-button bo-primary" type="submit" name="category_operation" value="rename_category">Rename category</button><button class="bo-button bo-category-remove-action" type="submit" name="category_operation" value="remove_from_product">Remove from product</button></div></form><?php endif; ?>
					<form method="post" class="bo-card-schedule-popover" data-bo-card-schedule-popover hidden action="<?php echo esc_url( $url ); ?>"><input type="hidden" name="bakery_ordering_mode" value="<?php echo esc_attr( $bo_mode ); ?>"><input type="hidden" name="bakery_ordering_action" value="save_product_schedule"><input type="hidden" name="product_id" value="<?php echo esc_attr( $product->ID ); ?>"><?php wp_nonce_field( 'bakery_ordering_catalog_save_product_schedule' ); ?><div class="bo-card-schedule-fields"><label>Start date<input type="date" name="product_start_date" <?php echo '1' === get_post_meta( $product->ID, '_bo_product_seasonal', true ) ? 'required' : ''; ?> value="<?php echo esc_attr( $product_start_date ); ?>"></label><label>End date<input type="date" name="product_end_date" <?php echo '1' === get_post_meta( $product->ID, '_bo_product_seasonal', true ) ? 'required' : ''; ?> value="<?php echo esc_attr( $product_end_date ); ?>"></label></div><div class="bo-card-schedule-actions"><button class="bo-button bo-primary" type="submit">Save Dates</button><button class="bo-button bo-product-status-action<?php echo $is_inactive ? ' is-activate' : ''; ?>" type="submit" name="product_status_action" value="<?php echo $is_inactive ? 'active' : 'inactive'; ?>"><?php echo $is_inactive ? 'Make Active' : 'Make Inactive'; ?></button></div></form>
				</div>
			</article><?php endforeach; ?><?php if ( $inactive_product_count ) : ?><div class="bo-product-inactive-divider" data-bo-inactive-divider><span>Inactive products</span></div><?php endif; ?></div><?php endif; ?>
		<?php endif; ?>
		</section><?php endif; ?>
		<?php if ( ! $bo_customer_mode ) : ?><p class="bo-catalog-footer">Bakery catalog · Products sync to WooCommerce when saved. Wholesale products stay in the bakery workspace.</p><?php endif; ?>
	</main>
	<?php require __DIR__ . '/cart.php'; ?>
</div>
