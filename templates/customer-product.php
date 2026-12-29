<?php
$bo_unit_price = bakery_ordering_standing_unit_price( $product->ID, get_current_user_id() );
$base_price = null === $bo_unit_price ? '' : $bo_unit_price;
$cart_image = is_numeric( $base_price ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $product ), 'thumbnail' ) : false;
?>
<div class="bo-product-photo">
	<?php
	echo has_post_thumbnail( $product ) ? get_the_post_thumbnail( $product, 'large' ) : bakery_ordering_icon( 'croissant' );
	if ( $product_end_date ) :
		?>
		<span class="bo-shop-dates"><?php echo esc_html( bakery_ordering_format_short_calendar_date( $product_end_date ) ); ?></span>
	<?php endif; ?>
	<?php if ( $assigned_categories && is_array( $assigned_categories ) ) : ?>
		<span class="bo-shop-category"><?php echo esc_html( implode( ', ', wp_list_pluck( $assigned_categories, 'name' ) ) ); ?></span>
	<?php endif; ?>
</div>
<div class="bo-product-details">
	<div class="bo-product-title-row"><h3><?php echo esc_html( $product->post_title ); ?></h3></div>
	<?php if ( '' !== $product_sku ) : ?><p class="bo-sku">SKU <?php echo esc_html( $product_sku ); ?></p><?php endif; ?>
	<p class="bo-product-description"><?php echo esc_html( wp_trim_words( $product->post_content, 16 ) ); ?></p>
	<p class="bo-card-order-rule"><?php echo esc_html( bakery_ordering_product_order_rule( $product_unit, $order_increment, get_post_meta( $product->ID, '_bo_unit_quantity', true ), get_post_meta( $product->ID, '_bo_packaged_by', true ) ) ); ?></p>
	<div class="bo-shop-actions">
		<strong><?php echo is_numeric( $base_price ) ? esc_html( '$' . number_format_i18n( (float) $base_price, 2 ) . ' / ' . $unit_suffix ) : 'Price unavailable'; ?></strong>
		<?php if ( is_numeric( $base_price ) ) : ?>
			<div class="bo-shop-purchase"<?php if ( $cart_image ) : ?> data-bo-cart-image="<?php echo esc_url( $cart_image, array( 'http', 'https' ) ); ?>"<?php endif; ?> data-product="<?php echo esc_attr( wp_json_encode( array( 'id' => $product->ID, 'name' => $product->post_title, 'price' => (float) $base_price, 'step' => $order_increment, 'unit' => $unit_suffix ) ) ); ?>">
				<div class="bo-quantity-stepper" aria-label="Choose quantity">
					<button type="button" data-quantity-change="-1" aria-label="Decrease quantity">−</button>
					<output data-quantity-value><?php echo esc_html( $order_increment ); ?></output>
					<button type="button" data-quantity-change="1" aria-label="Increase quantity">+</button>
				</div>
				<div class="bo-shop-add-actions">
					<button type="button" class="bo-button" data-bo-add-to="standing" aria-label="Add to standing order"><svg class="bo-add-symbol" viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4v12M4 10h12" /></svg><svg class="bo-purchase-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="3"/><path d="M8 3.5v4M16 3.5v4M4 10h16"/></svg></button>
					<button type="button" class="bo-button bo-primary" data-bo-add-to="cart" aria-label="Add to cart"><svg class="bo-add-symbol" viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4v12M4 10h12" /></svg><svg class="bo-purchase-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 5h2l2.2 10.2a2 2 0 0 0 2 1.6h8.1a2 2 0 0 0 1.9-1.5L21 9H6"/><circle cx="10" cy="19" r="1.2"/><circle cx="18" cy="19" r="1.2"/></svg></button>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>
