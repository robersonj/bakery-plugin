<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$editor = bakery_ordering_customer_input( $_GET, 'editor' );
if ( '' === $editor ) {
	return;
}
$is_new = 'new' === $editor;
$order  = $order_map[ $editor ] ?? null;
if ( ! $is_new && ( ! $order || ! in_array( get_post_meta( $order->ID, '_bo_status', true ), array( 'active', 'paused' ), true ) ) ) {
	bakery_ordering_standing_notice( 'order_unavailable' );
	return;
}

$id      = $is_new ? 0 : $order->ID;
$schedule = $is_new ? array( 'name' => '', 'weekdays' => array(), 'items' => array() ) : bakery_ordering_standing_schedule( $order );
$name    = $schedule['name'];
$days    = $schedule['weekdays'];
$type    = $schedule['order_type'] ?? 'daily';
$columns = array_intersect_key( bakery_ordering_weekdays(), array_fill_keys( $settings['weekdays'], true ) );
$matrix  = $schedule['items'];
$catalog = array();
foreach ( bakery_ordering_products() as $product ) {
	if ( 'publish' === $product->post_status && bakery_ordering_is_wholesale_product( $product->ID ) ) {
		$catalog[ $product->ID ] = $product;
	}
}

$extra = isset( $_GET['extra'] ) && is_array( $_GET['extra'] ) ? wp_unslash( $_GET['extra'] ) : array();
$added = isset( $_GET['add_product'] ) && is_array( $_GET['add_product'] ) ? wp_unslash( $_GET['add_product'] ) : array();
$extra = array_merge( $extra, $added );
$extra = array_values( array_intersect( array_keys( $catalog ), array_filter( $extra, 'is_scalar' ) ) );
foreach ( $extra as $product_id ) {
	$matrix[ $product_id ] = $matrix[ $product_id ] ?? array();
}

$render_row = static function ( $product_id, $quantities ) use ( $columns, $customer_id ) {
	$product_name = get_the_title( $product_id ) ?: 'Unavailable product';
	$availability = metadata_exists( 'post', $product_id, '_bo_available_weekdays' ) ? bakery_ordering_clean_weekdays( get_post_meta( $product_id, '_bo_available_weekdays', true ) ) : array_keys( $columns );
	$increment    = max( 1, absint( get_post_meta( $product_id, '_bo_pack_quantity', true ) ) );
	$price        = bakery_ordering_standing_unit_price( $product_id, $customer_id );
	?>
	<tr data-product="<?php echo esc_attr( $product_id ); ?>" data-price="<?php echo esc_attr( $price ); ?>">
		<th scope="row"><span class="bo-standing-editor-product-image" aria-hidden="true"><?php echo bakery_ordering_icon( 'croissant' ); ?></span><span class="bo-standing-editor-product-copy"><span><?php echo esc_html( $product_name ); ?></span>
			<?php if ( is_numeric( $price ) ) : ?><small><?php echo esc_html( bakery_ordering_standing_price( $price ) . ' / ' . bakery_ordering_standing_unit( $product_id, 1 ) ); ?></small><?php endif; ?></span>
		</th>
		<?php foreach ( $columns as $day => $label ) : ?>
			<td>
				<?php if ( in_array( $day, $availability, true ) ) :
					bakery_ordering_standing_stepper( sprintf( 'items[%d][%s]', $product_id, $day ), $product_name . ' on ' . $label, $quantities[ $day ] ?? 0, $increment, $day );
				else : ?>
					<span title="Unavailable on <?php echo esc_attr( $label ); ?>">—</span>
				<?php endif; ?>
			</td>
		<?php endforeach; ?>
		<td class="bo-standing-editor-total"><output data-week-total><?php echo esc_html( array_sum( array_intersect_key( $quantities, $columns ) ) ); ?></output></td>
		<td class="bo-standing-editor-remove"><button class="bo-standing-remove" type="button" data-remove-product aria-label="<?php echo esc_attr( 'Remove ' . $product_name ); ?>" title="Remove product" hidden><?php echo bakery_ordering_icon( 'delete' ); ?></button></td>
	</tr>
	<?php
};
$cancel = bakery_ordering_standing_url( 'standing-orders' );
?>
<dialog open class="bo-standing-drawer" aria-labelledby="bo-standing-editor-title" data-standing-drawer>
	<header>
		<div><h2 id="bo-standing-editor-title" tabindex="-1"><?php echo esc_html( $is_new ? 'New standing order' : 'Edit ' . $name ); ?></h2>
		<p><?php echo $is_new ? 'Your standing order starts after the bakery approves it.' : 'Management reviews changes. Your current order stays in effect until approval.'; ?></p></div>
		<a class="bo-button bo-standing-close" aria-label="Close editor" href="<?php echo esc_url( $cancel ); ?>">×</a>
	</header>
	<form id="bo-standing-editor-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-standing-editor>
		<?php bakery_ordering_standing_fields( $is_new ? 'request' : 'edit', $context, $id ); ?>
		<div class="bo-standing-editor-body">
			<label class="bo-standing-field">Standing order name <input name="name" required value="<?php echo esc_attr( $name ); ?>"></label>
			<?php if ( $is_new ) : ?>
				<div class="bo-standing-request-fields">
					<label class="bo-standing-field">Requested start date
						<input type="date" name="start_date" value="<?php echo esc_attr( $today ); ?>" min="<?php echo esc_attr( $today ); ?>" required>
					</label>
					<label class="bo-standing-field">Order type
						<select name="order_type" required>
							<option value="">Choose an order type</option>
							<?php foreach ( bakery_ordering_standing_order_types() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
						</select>
					</label>
				</div>
			<?php else : ?><input type="hidden" name="order_type" value="<?php echo esc_attr( $type ); ?>"><?php endif; ?>
			<?php if ( $is_new || 'daily' === $type ) : ?>
				<fieldset class="bo-standing-day-field" data-order-days="daily">
					<legend>Daily delivery days</legend>
					<div class="bo-standing-weekdays"><?php foreach ( $columns as $day => $label ) : ?>
						<label class="bo-standing-day-option"><input type="checkbox" name="weekdays[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $days, true ) ); ?>><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?></div>
				</fieldset>
			<?php endif; ?>
			<?php if ( $is_new || 'weekly' === $type ) : ?>
				<label class="bo-standing-field bo-standing-type" data-order-days="weekly">Weekly delivery day
					<select name="weekly_day">
						<option value="">Choose one day</option>
						<?php foreach ( $columns as $day => $label ) : ?><option value="<?php echo esc_attr( $day ); ?>" <?php selected( 'weekly' === $type && ! $is_new && in_array( $day, $days, true ) ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php $billing = $schedule['billing'] ?? bakery_ordering_standing_default_billing(); ?>
			<div class="bo-standing-request-fields">
				<label class="bo-standing-field">Billing frequency
					<select name="billing_frequency">
						<option value="weekly" <?php selected( $billing['frequency'], 'weekly' ); ?>>Weekly</option>
						<option value="daily" <?php selected( $billing['frequency'], 'daily' ); ?>>Daily (requires manager approval)</option>
					</select>
				</label>
				<label class="bo-standing-field">Weekly billing day
					<select name="billing_day">
						<option value="">Choose a day for weekly billing</option>
						<?php foreach ( bakery_ordering_weekdays() as $day => $label ) : ?><option value="<?php echo esc_attr( $day ); ?>" <?php selected( $billing['day'], $day ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="bo-standing-toolbar"><h3>Quantities per delivery</h3></div>
			<?php if ( $catalog ) : ?>
				<p class="bo-standing-picker-required" id="bo-standing-order-type-note" data-order-type-required role="status" aria-live="polite" <?php echo $is_new ? '' : 'hidden'; ?>>Choose an order type before adding products.</p>
				<details class="bo-standing-catalog-picker" data-standing-picker hidden>
					<summary class="bo-button" aria-describedby="bo-standing-order-type-note">＋ Add products from catalog</summary>
					<div class="bo-standing-picker-filters">
						<label class="bo-standing-field">Search products <input type="search" data-product-search placeholder="Name or SKU"></label>
						<label class="bo-standing-field">Category
							<select data-product-category><option value="">All categories</option>
								<?php foreach ( (array) get_terms( array( 'taxonomy' => 'bo_product_category', 'hide_empty' => true ) ) as $category ) : ?>
									<?php if ( $category instanceof WP_Term ) : ?><option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option><?php endif; ?>
								<?php endforeach; ?>
								<option value="uncategorized">Uncategorized</option>
							</select>
						</label>
					</div>
					<label class="bo-standing-picker-all"><input type="checkbox" data-select-visible> Select all matching products</label>
					<div class="bo-standing-picker-results">
						<?php foreach ( $catalog as $product_id => $product ) :
							$terms = get_the_terms( $product_id, 'bo_product_category' );
							$term_ids = is_array( $terms ) ? implode( ' ', wp_list_pluck( $terms, 'term_id' ) ) : 'uncategorized';
							$sku = get_post_meta( $product_id, '_bo_sku', true );
							?>
							<label data-picker-product data-categories="<?php echo esc_attr( $term_ids ); ?>" data-search="<?php echo esc_attr( $product->post_title . ' ' . $sku ); ?>">
								<input type="checkbox" value="<?php echo esc_attr( $product_id ); ?>"><span><?php echo esc_html( $product->post_title ); ?><?php if ( $sku ) : ?> <small><?php echo esc_html( $sku ); ?></small><?php endif; ?></span>
							</label>
						<?php endforeach; ?>
						<p data-no-products hidden>No matching products available to add.</p>
					</div>
					<div class="bo-standing-actions"><button class="bo-button bo-primary" type="button" data-add-product disabled>Add selected products</button><span data-product-count role="status"></span></div>
				</details>
				<noscript><a href="#bo-standing-picker-fallback">Choose products from the catalog</a></noscript>
			<?php endif; ?>
			<div class="bo-standing-table-wrap">
				<table class="bo-standing-table bo-standing-editor-table">
					<thead><tr><th scope="col">Item / unit price</th><?php foreach ( $columns as $label ) : ?><th scope="col"><?php echo esc_html( substr( $label, 0, 3 ) ); ?></th><?php endforeach; ?><th scope="col">Per week</th><th scope="col"><span class="screen-reader-text">Actions</span></th></tr></thead>
					<tbody data-schedule-items><?php foreach ( $matrix as $product_id => $quantities ) { $render_row( $product_id, (array) $quantities ); } ?></tbody>
								<tfoot data-editor-estimate hidden><tr><th scope="row">Est. per delivery</th><?php foreach ( $columns as $day => $label ) : ?><td><output data-day-estimate="<?php echo esc_attr( $day ); ?>">—</output></td><?php endforeach; ?><td><output data-week-estimate>—</output></td><td></td></tr></tfoot>
				</table>
			</div>
			<p class="bo-standing-unselected-note" data-unselected-quantity-note role="status" aria-live="polite" hidden>Quantities for unselected delivery days won’t be submitted. Select those days to include them in this order.</p>
			<p class="bo-standing-empty bo-standing-editor-empty" data-empty-schedule role="status" aria-live="polite" <?php echo $matrix ? 'hidden' : ''; ?>>No products are selected. You can submit an empty order or add products from the catalog.</p>
			<?php foreach ( $catalog as $product_id => $product ) : ?><template data-catalog-product="<?php echo esc_attr( $product_id ); ?>"><table><tbody><?php $render_row( $product_id, array() ); ?></tbody></table></template><?php endforeach; ?>
			<section class="bo-standing-inset" data-change-summary hidden><strong data-change-count></strong><ul data-change-list></ul></section>
		</div>
		<footer class="bo-standing-actions"><div class="bo-standing-editor-bulk-actions"><button class="bo-button" type="button" data-clear-all-quantities <?php echo $matrix ? '' : 'disabled'; ?>>Clear all quantities</button><button class="bo-button bo-standing-remove-all" type="button" data-remove-all-products <?php echo $matrix ? '' : 'disabled'; ?>>Remove all products</button></div><a class="bo-button" href="<?php echo esc_url( $cancel ); ?>">Cancel</a><button class="bo-button bo-primary" type="submit"><?php echo $is_new ? 'Submit request for approval' : 'Submit changes for approval'; ?></button></footer>
	</form>
	<?php if ( ! $is_new ) :
		$week_end = $now->modify( '+' . ( 6 - (int) $now->format( 'w' ) ) . ' days' )->format( 'Y-m-d' );
		$open_weekdays = array();
		foreach ( $upcoming as $delivery ) {
			if ( (int) $delivery['standing_order']->ID === $id && $delivery['date'] <= $week_end && ! $delivery['locked'] && ! $delivery['closure'] && ! $delivery['skipped'] && ! $delivery['invalid_products'] ) {
				$open_weekdays[] = strtolower( ( new DateTimeImmutable( $delivery['date'], wp_timezone() ) )->format( 'l' ) );
			}
		}
		?>
		<dialog class="bo-standing-scope-dialog" data-standing-edit-scope data-open-weekdays="<?php echo esc_attr( implode( ' ', $open_weekdays ) ); ?>" data-week-nonce="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_standing_order_edit_week' ) ); ?>" aria-labelledby="bo-standing-scope-title">
			<h3 id="bo-standing-scope-title">Which deliveries should change?</h3>
			<p>Submit the recurring edit for approval or apply quantity changes to this week’s deliveries that are still open.</p>
			<p class="bo-standing-notice is-warning" data-week-blocked role="alert" hidden></p>
			<div class="bo-standing-actions">
				<button class="bo-button" type="button" data-scope-cancel autofocus>Back to editing</button>
				<button class="bo-button" type="submit" form="bo-standing-editor-form" data-scope-week formnovalidate>Just this week</button>
				<button class="bo-button bo-primary" type="button" data-scope-recurring>Entire standing order</button>
			</div>
		</dialog>
	<?php endif; ?>

	<?php if ( $catalog ) : ?>
		<noscript><form class="bo-standing-editor-body" id="bo-standing-picker-fallback" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="hidden" name="bakery_dashboard" value="1"><input type="hidden" name="mode" value="customer"><input type="hidden" name="view" value="standing-orders"><input type="hidden" name="editor" value="<?php echo esc_attr( $editor ); ?>">
			<?php foreach ( $extra as $product_id ) : ?><input type="hidden" name="extra[]" value="<?php echo esc_attr( $product_id ); ?>"><?php endforeach; ?>
			<p>Add catalog items before filling in your quantities. Adding a row reloads the editor.</p>
			<fieldset><legend>Wholesale products</legend><?php foreach ( array_diff_key( $catalog, $matrix ) as $product_id => $product ) : ?><label><input type="checkbox" name="add_product[]" value="<?php echo esc_attr( $product_id ); ?>"> <?php echo esc_html( $product->post_title ); ?></label><br><?php endforeach; ?></fieldset>
			<button class="bo-button" type="submit">Add item from catalog</button>
		</form></noscript>
	<?php endif; ?>
</dialog>
