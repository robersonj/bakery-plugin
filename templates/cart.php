<?php if ( $bo_customer_mode ) : ?>
<div class="bo-shop-cart" data-bo-cart="<?php echo esc_attr( get_current_blog_id() . ':' . get_current_user_id() ); ?>">
	<button type="button" class="bo-cart-launch" aria-label="Open cart" aria-haspopup="dialog">
		<?php echo bakery_ordering_icon( 'cart' ); ?><span data-bo-cart-count hidden></span>
	</button>
	<dialog class="bo-cart-drawer" aria-label="Your cart and standing order draft">
		<header><h2>Your cart</h2><form method="dialog"><button aria-label="Close cart">×</button></form></header>
		<div class="bo-cart-tabs" role="group" aria-label="Choose list">
			<button type="button" data-bo-list="cart" aria-pressed="true">Cart</button>
			<button type="button" data-bo-list="standing" aria-pressed="false">Standing order draft</button>
		</div>
		<ul data-bo-cart-lines></ul>
		<p data-bo-cart-total aria-live="polite"></p>
	</dialog>
	<span class="bo-cart-announcement" role="status" data-bo-cart-status></span>
</div>
<?php endif; ?>
