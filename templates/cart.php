<?php if ( $bo_customer_mode ) : ?>
<?php
$bo_clear_cart_now = ! bakery_ordering_wholesale_checkout_blocked_for_admin() && get_user_meta( get_current_user_id(), bakery_ordering_wholesale_checkout_clear_key(), true );
if ( $bo_clear_cart_now ) {
	delete_user_meta( get_current_user_id(), bakery_ordering_wholesale_checkout_clear_key() );
}
?>
<div class="bo-shop-cart" data-bo-cart="<?php echo esc_attr( get_current_blog_id() . ':' . get_current_user_id() ); ?>"<?php echo $bo_clear_cart_now ? ' data-bo-cart-clear-now' : ''; ?>>
	<button type="button" class="bo-cart-launch" aria-label="Open cart" aria-haspopup="dialog">
		<?php echo bakery_ordering_icon( 'cart' ); ?><span data-bo-cart-count hidden></span>
	</button>
	<dialog class="bo-cart-drawer" aria-label="<?php esc_attr_e( 'Your cart', 'bakery-ordering' ); ?>">
		<header><h2><?php esc_html_e( 'Your cart', 'bakery-ordering' ); ?></h2><form method="dialog"><button class="bo-cart-close" aria-label="<?php esc_attr_e( 'Close cart', 'bakery-ordering' ); ?>" autofocus>×</button></form></header>
		<ul data-bo-cart-lines></ul>
		<div class="bo-cart-empty" data-bo-cart-empty role="status" hidden>
			<span class="bo-cart-empty-icon" aria-hidden="true"><?php echo bakery_ordering_icon( 'cart' ); ?></span>
			<p><?php esc_html_e( 'Your cart is empty.', 'bakery-ordering' ); ?></p>
		</div>
		<footer class="bo-cart-footer">
			<button type="button" class="bo-cart-clear" data-bo-cart-clear data-confirm="<?php esc_attr_e( 'Clear all items from your cart?', 'bakery-ordering' ); ?>" hidden><?php esc_html_e( 'Clear Cart', 'bakery-ordering' ); ?></button>
			<p class="bo-cart-subtotal" aria-live="polite" aria-atomic="true">
				<span><?php esc_html_e( 'Estimated subtotal', 'bakery-ordering' ); ?></span>
				<strong data-bo-cart-total></strong>
			</p>
			<?php
			$bo_checkout_blocked = bakery_ordering_wholesale_checkout_blocked_for_admin();
			$bo_checkout_date = bakery_ordering_wholesale_checkout_delivery_date();
			$bo_checkout_error = sanitize_key( bakery_ordering_customer_input( $_GET, 'bo_checkout_error' ) );
			$bo_checkout_note = '';
			if ( $bo_checkout_blocked ) {
				$bo_checkout_note = __( 'Checkout is turned off while viewing as a customer.', 'bakery-ordering' );
			} elseif ( 'items' === $bo_checkout_error ) {
				$bo_saved_errors = get_transient( 'bakery_ordering_wc_errors_' . get_current_user_id() );
				delete_transient( 'bakery_ordering_wc_errors_' . get_current_user_id() );
				$bo_checkout_note = is_array( $bo_saved_errors ) ? implode( ' ', array_map( 'strval', $bo_saved_errors ) ) : __( 'Some items in your cart need attention.', 'bakery-ordering' );
			} elseif ( 'retail' === $bo_checkout_error ) {
				$bo_checkout_note = __( 'Your WooCommerce cart has retail items. Finish or empty that cart first.', 'bakery-ordering' );
			} elseif ( '' !== $bo_checkout_error ) {
				$bo_checkout_note = __( 'Checkout could not start. Please try again.', 'bakery-ordering' );
			}
			?>
			<?php if ( '' !== $bo_checkout_date ) : ?>
				<p class="bo-cart-delivery" data-bo-cart-delivery>Delivery: <?php echo esc_html( bakery_ordering_format_short_calendar_date( $bo_checkout_date ) ); ?></p>
			<?php endif; ?>
			<p class="bo-cart-checkout-note" data-bo-cart-checkout-note<?php echo ( ! $bo_checkout_blocked && '' !== $bo_checkout_error ) ? ' data-bo-cart-checkout-error' : ''; ?> role="status"<?php echo '' === $bo_checkout_note ? ' hidden' : ''; ?>><?php echo esc_html( $bo_checkout_note ); ?></p>
			<div class="bo-cart-actions">
				<?php if ( $bo_checkout_blocked ) : ?>
					<button type="button" class="bo-button bo-primary" disabled aria-disabled="true">Checkout</button>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bo-cart-checkout-form>
						<input type="hidden" name="action" value="bakery_ordering_wholesale_checkout">
						<input type="hidden" name="items" value="" data-bo-cart-checkout-items>
						<input type="hidden" name="return_url" value="<?php echo esc_url( home_url( remove_query_arg( 'bo_checkout_error', add_query_arg( null, null ) ) ) ); ?>">
						<?php wp_nonce_field( 'bakery_ordering_wholesale_checkout' ); ?>
						<button type="submit" class="bo-button bo-primary" data-bo-cart-checkout>Checkout</button>
					</form>
				<?php endif; ?>
				<?php // TODO(bakery_ordering): third action button, label and behavior to be defined by Jessie ?>
			</div>
		</footer>
	</dialog>
	<span class="bo-cart-announcement" role="status" data-bo-cart-status></span>
</div>
<?php endif; ?>
