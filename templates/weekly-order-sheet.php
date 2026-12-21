<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$preload = bakery_ordering_weekly_preload( $customer, $panel_date, $week );
$source = $preload['source_weekly_order_id'];
$previous = $source ? (array) get_post_meta( $source, '_bo_items', true ) : array();
$source_date = $source ? get_post_meta( $source, '_bo_delivery_date', true ) : '';
$active = $choice === $selected;
$items = $id ? (array) get_post_meta( $id, '_bo_items', true ) : $preload['items'];
$icing_quantities = $id ? bakery_ordering_weekly_icing_quantities( $id ) : array();
$removed_items = $preload['removed_items'];
$hidden_products = $id ? (array) get_post_meta( $id, '_bo_hidden_products', true ) : $preload['hidden_products'];
foreach ( $items as $product => $qty ) {
	$reason = bakery_ordering_weekly_product_exclusion( $product, $panel_date );
	if ( $reason ) {
		$removed_items[ $product ] = $reason;
		unset( $items[ $product ] );
	}
}
$removed = array_map( static function ( $product ) {
	return get_the_title( $product ) ?: 'Product #' . $product;
}, array_keys( array_diff( $removed_items, array( 'standing_order_only' ) ) ) );
$products = array();
foreach ( $product_names( $preload['eligible_products'] ) as $product => $name ) {
	$products[ $product ] = array(
		'name' => $name,
		'unit' => bakery_ordering_issue_catalog_unit( $product ) ?: 'Each',
		'price' => bakery_ordering_standing_unit_price( $product, $customer ),
		'step' => max( 1, absint( get_post_meta( $product, '_bo_pack_quantity', true ) ) ),
	);
}
$groups = $product_categories( array_keys( $products ) );
$new = array_diff( $preload['new_products'], $hidden_products );
foreach ( $new as $product ) {
	$items[ $product ] = $items[ $product ] ?? 0;
}
$subtotal = 0;
$fee_type = 'late_fee' === $choice ? $settings['late_fee_type'] : '';
$fee_amount = $fee_type ? (float) $settings['late_fee_amount'] : 0;
$stepper = static function ( $name, $step, $qty, $product = null, $enabled = true, $description_id = '' ) {
	?>
	<div class="bo-weekly-stepper">
		<button type="button" data-weekly-step="-1" aria-label="<?php echo esc_attr( 'Decrease ' . $name ); ?>" hidden>−</button>
		<input type="number" inputmode="numeric" min="0" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $qty ); ?>" aria-label="<?php echo esc_attr( 'Quantity for ' . $name ); ?>"
			<?php if ( $description_id ) : ?>aria-describedby="<?php echo esc_attr( $description_id ); ?>"<?php endif; ?>
			<?php if ( $product ) : ?>name="items[<?php echo esc_attr( $product ); ?>]" data-weekly-qty required <?php disabled( ! $enabled ); ?><?php else : ?>data-weekly-new-qty<?php endif; ?>>
		<button type="button" data-weekly-step="1" aria-label="<?php echo esc_attr( 'Increase ' . $name ); ?>" hidden>+</button>
	</div>
	<?php
};
?>
<fieldset class="bo-weekly-panel" data-weekly-panel="<?php echo esc_attr( $choice ); ?>" data-submit-label="<?php echo esc_attr( $submit_labels[ $choice ] ); ?>" data-fee-type="<?php echo esc_attr( $fee_type ); ?>" data-fee-amount="<?php echo esc_attr( $fee_amount ); ?>" <?php disabled( ! $active ); ?><?php echo $active ? '' : ' hidden'; ?>>
	<legend class="screen-reader-text"><?php echo esc_html( 'Order for ' . $date_label( $panel_date ) ); ?></legend>
	<input type="hidden" name="delivery_date" value="<?php echo esc_attr( $panel_date ); ?>">
	<?php if ( in_array( $choice, array( 'next_monday', 'late_fee' ), true ) ) : ?>
		<input type="hidden" name="late_choice" value="<?php echo esc_attr( $choice ); ?>" data-weekly-fallback-choice>
	<?php endif; ?>
	<?php if ( $fee_type ) : ?>
		<input type="hidden" name="fee_terms" value="<?php echo esc_attr( $fee_type . ':' . $settings['late_fee_amount'] ); ?>">
	<?php endif; ?>

	<?php if ( $new ) : ?>
		<section class="bo-weekly-new" data-weekly-enhanced hidden>
			<h2>New from the Bakery</h2>
			<div class="bo-weekly-new-grid">
				<?php foreach ( array_intersect_key( $products, array_flip( $new ) ) as $product => $entry ) :
					$photo = get_the_post_thumbnail( $product, 'medium', array( 'alt' => '', 'loading' => 'lazy' ) );
					?>
					<article class="bo-card bo-weekly-product" data-weekly-card="<?php echo esc_attr( $product ); ?>">
						<div class="bo-weekly-photo">
							<?php echo $photo ?: bakery_ordering_icon( 'croissant' ); // WordPress image markup or the catalog placeholder. ?>
							<?php $availability_chip( $product ); ?>
						</div>
						<div class="bo-weekly-product-details">
							<h3><?php echo esc_html( $entry['name'] ); ?></h3>
							<?php $description = wp_trim_words( get_post_field( 'post_content', $product ), 16 ); ?>
							<?php if ( '' !== $description ) : ?><p class="bo-weekly-product-description"><?php echo esc_html( $description ); ?></p><?php endif; ?>
							<p class="bo-weekly-product-rule"><?php echo esc_html( bakery_ordering_product_order_rule( $entry['unit'], $entry['step'], get_post_meta( $product, '_bo_unit_quantity', true ), get_post_meta( $product, '_bo_packaged_by', true ) ) ); ?></p>
							<div class="bo-weekly-product-order">
								<strong><?php echo null === $entry['price'] ? 'Price unavailable' : wp_kses_post( $money( $entry['price'] ) ) . esc_html( ' / ' . strtolower( $entry['unit'] ) ); ?></strong>
								<?php $stepper( $entry['name'], $entry['step'], $items[ $product ] ); ?>
								<button type="button" class="bo-button bo-primary" data-weekly-add="<?php echo esc_attr( $product ); ?>">Add to This Week’s Order</button>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $removed ) : ?>
		<div class="bo-weekly-info bo-weekly-inline" data-weekly-removals>
			<p><?php echo esc_html( "Removed from last week's sheet (no longer available): " . implode( ', ', $removed ) . '.' ); ?></p>
			<button type="button" class="bo-button" data-weekly-dismiss hidden>Dismiss</button>
		</div>
	<?php endif; ?>
	<section class="bo-card bo-weekly-sheet">
		<header class="bo-weekly-sheet-header">
			<div>
				<h2>Your Order Sheet</h2>
				<?php if ( $late ) : ?><p><strong><?php echo esc_html( $date_label( $panel_date ) . ' delivery' ); ?></strong></p><?php endif; ?>
				<p><?php echo esc_html( $editing ? 'Editing your submitted quantities.' : ( $source_date ? sprintf( 'Preloaded from your last order (%s). Adjust quantities or set any item to 0.', $date_label( $source_date ) ) : 'Your first sheet starts with products at 0. Enter quantities for the products you want.' ) ); ?></p>
			</div>
			<div class="bo-weekly-actions" data-weekly-enhanced hidden>
				<?php if ( $products ) : ?>
					<button type="button" class="bo-button" data-weekly-picker-toggle aria-expanded="false" aria-controls="bo-weekly-picker-<?php echo esc_attr( $choice ); ?>"<?php echo array_diff_key( $products, $items ) ? '' : ' hidden'; ?>>+ Add another product</button>
				<?php endif; ?>
				<button type="button" class="bo-button" data-weekly-zero>Zero out all</button>
			</div>
		</header>
		<?php if ( $products ) : ?>
			<div id="bo-weekly-picker-<?php echo esc_attr( $choice ); ?>" class="bo-weekly-inline" data-weekly-picker hidden>
				<label>Choose a product
					<select data-weekly-select>
						<option value="">Select a product</option>
						<?php foreach ( $groups as $group ) : ?>
							<optgroup label="<?php echo esc_attr( $group['label'] ); ?>"<?php echo array_diff_key( $group['products'], $items ) ? '' : ' hidden'; ?>>
								<?php foreach ( $group['products'] as $product => $name ) : ?>
									<option value="<?php echo esc_attr( $product ); ?>"<?php echo isset( $items[ $product ] ) ? ' disabled hidden' : ''; ?>><?php echo esc_html( $name . ' · ' . $products[ $product ]['unit'] ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="button" class="bo-button" data-weekly-pick disabled>Add product</button>
			</div>
		<?php endif; ?>
		<p data-weekly-removed-note role="status"></p>
		<div class="bo-weekly-info bo-weekly-inline" data-weekly-undo-bar hidden>
			<p role="status">All quantities set to 0.</p>
			<button type="button" class="bo-button" data-weekly-undo>Undo — restore quantities</button>
		</div>
		<?php if ( ! $products ) : ?><p>No wholesale products are available for this delivery date.</p><?php endif; ?>
		<div class="bo-weekly-columns" aria-hidden="true"><span>Product &amp; Unit</span><span>Last Week</span><span>This Week</span><span>Line Total</span></div>
		<div data-weekly-rows>
			<?php foreach ( $groups as $group ) : ?>
				<div data-weekly-category<?php echo array_intersect_key( $group['products'], $items ) ? '' : ' hidden'; ?>>
					<h3 class="bo-weekly-category-title"><?php echo esc_html( $group['label'] ); ?></h3>
					<?php foreach ( $group['products'] as $product => $name ) :
						$entry = $products[ $product ];
						$is_seasonal = isset( $group['seasonal'][ $product ] );
						$included = isset( $items[ $product ] );
						$qty = (int) ( $items[ $product ] ?? 0 );
						$line = round( $qty * (float) $entry['price'], $decimals );
						$subtotal += $line;
						?>
						<?php if ( $is_seasonal && $product === array_key_first( $group['seasonal'] ) ) : ?>
							<h4 class="bo-weekly-seasonal-divider" data-weekly-seasonal-divider<?php echo array_intersect_key( $group['seasonal'], $items ) ? '' : ' hidden'; ?>>Seasonal options</h4>
						<?php endif; ?>
						<div class="bo-weekly-row<?php echo $qty ? '' : ' is-zero'; ?>" data-weekly-row="<?php echo esc_attr( $product ); ?>" data-price="<?php echo esc_attr( $entry['price'] ?? 0 ); ?>"<?php echo $is_seasonal ? ' data-weekly-seasonal' : ''; ?><?php echo $included ? '' : ' hidden'; ?>>
							<div><div class="bo-weekly-product-name"><strong><?php echo esc_html( $entry['name'] ); ?></strong><?php $availability_chip( $product ); ?></div><span><?php echo esc_html( $entry['unit'] ); ?> · <?php echo null === $entry['price'] ? 'Price unavailable' : wp_kses_post( $money( $entry['price'] ) ); ?></span></div>
							<span class="bo-weekly-last">Last: <?php echo esc_html( number_format_i18n( $previous[ $product ] ?? 0 ) ); ?></span>
							<div class="bo-weekly-row-quantity">
								<?php
								$rule_id = 'bo-weekly-rule-' . $choice . '-' . $product;
								$stepper( $entry['name'], $entry['step'], $qty, $product, $included, $rule_id );
								?>
								<p id="<?php echo esc_attr( $rule_id ); ?>" class="bo-weekly-product-rule"><?php echo esc_html( bakery_ordering_product_order_rule( $entry['unit'], $entry['step'], get_post_meta( $product, '_bo_unit_quantity', true ), get_post_meta( $product, '_bo_packaged_by', true ) ) ); ?></p>
							</div>
							<div class="bo-weekly-row-end">
								<span class="bo-weekly-line" data-weekly-line><?php echo wp_kses_post( $money( $line ) ); ?></span>
								<button type="button" class="bo-button" data-weekly-remove data-product-name="<?php echo esc_attr( $entry['name'] ); ?>" aria-label="<?php echo esc_attr( 'Remove ' . $entry['name'] ); ?>" data-weekly-enhanced hidden>Remove</button>
							</div>
							<?php if ( bakery_ordering_weekly_product_offers_icing( $product ) ) : ?>
								<div class="bo-weekly-icing" data-weekly-icing>
									<label for="<?php echo esc_attr( 'bo-weekly-icing-' . $choice . '-' . $product ); ?>">Icing quantity</label>
									<div class="bo-weekly-stepper">
										<button type="button" data-weekly-step="-1" aria-label="<?php echo esc_attr( 'Decrease icing for ' . $entry['name'] ); ?>" hidden>−</button>
										<input id="<?php echo esc_attr( 'bo-weekly-icing-' . $choice . '-' . $product ); ?>" type="number" name="icing[<?php echo esc_attr( $product ); ?>]" inputmode="numeric" min="0" step="1" required value="<?php echo esc_attr( max( 0, (int) ( $icing_quantities[ $product ] ?? 0 ) ) ); ?>">
										<button type="button" data-weekly-step="1" aria-label="<?php echo esc_attr( 'Increase icing for ' . $entry['name'] ); ?>" hidden>+</button>
									</div>
									<strong>No charge</strong>
									<?php if ( -1 === (int) ( $icing_quantities[ $product ] ?? 0 ) ) : ?><small>Icing was previously requested without a quantity. Enter the amount you need.</small><?php endif; ?>
								</div>
							<?php endif; ?>
							<input type="hidden" name="hidden_products[]" value="<?php echo esc_attr( $product ); ?>" data-weekly-hidden <?php disabled( ! in_array( $product, $hidden_products, true ) ); ?>>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</section>
</fieldset>
<?php
if ( $active ) {
	$initial_count = array_sum( $items );
	$initial_total = $initial_count ? $subtotal + round( 'percent' === $fee_type ? $subtotal * ( $fee_amount / 100 ) : $fee_amount, $decimals ) : 0;
}
