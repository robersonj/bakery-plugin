<?php if ( $bo_customer_mode ) : ?>
<div class="bo-shop-cart" data-bo-cart="<?php echo esc_attr( get_current_blog_id() . ':' . get_current_user_id() ); ?>">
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
			<div class="bo-cart-actions">
				<?php // TODO(bakery_ordering): wire to WooCommerce cart/checkout ?>
				<button type="button" class="bo-button" disabled aria-disabled="true" title="<?php esc_attr_e( 'Coming soon', 'bakery-ordering' ); ?>"><?php esc_html_e( 'View Cart', 'bakery-ordering' ); ?></button>
				<button type="button" class="bo-button bo-primary" disabled aria-disabled="true" title="<?php esc_attr_e( 'Coming soon', 'bakery-ordering' ); ?>"><?php esc_html_e( 'Checkout', 'bakery-ordering' ); ?></button>
				<?php // TODO(bakery_ordering): third action button, label and behavior to be defined by Jessie ?>
			</div>
		</footer>
	</dialog>
	<span class="bo-cart-announcement" role="status" data-bo-cart-status></span>
</div>
<?php endif; ?>
