<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sidebar_mode = $bo_customer_mode ? 'customer' : 'admin';
$sidebar_view = 'order' === $bo_view ? 'customers' : $bo_view;
$customer_switch_view = in_array( $bo_view, array( 'products', 'categories', 'groups', 'availability' ), true ) ? 'products' : 'dashboard';
$menu = $bo_customer_mode ? array(
	array( 'Dashboard', 'home', 'dashboard' ),
	array( 'My Orders', 'calendar', '' ),
	array( 'Standing Orders', 'layers', '' ),
	array( 'Product Catalog', 'box', 'products' ),
	array( 'Order History', 'history', '' ),
	array( 'Account', 'user', '' ),
) : array(
	array( 'Dashboard', 'home', 'dashboard' ),
	array( 'Orders', 'calendar', '' ),
	array( 'Standing Orders', 'layers', '' ),
	array( 'Products', 'box', 'products' ),
	array( 'Customers', 'users', 'customers' ),
	array( 'Order History', 'history', '' ),
	array( 'Account', 'user', '' ),
	array( 'Categories', 'tag', 'categories' ),
	array( 'Pricing Groups', 'users', 'groups' ),
	array( 'Availability', 'calendar', 'availability' ),
);
$sidebar_url = add_query_arg( array( 'bakery_dashboard' => '1', 'mode' => $sidebar_mode ), home_url( '/' ) );
?>
	<aside class="bo-sidebar">
		<a class="bo-brand" href="<?php echo esc_url( add_query_arg( 'view', 'dashboard', $sidebar_url ) ); ?>" aria-label="Hos Bakery dashboard">
			<span class="bo-wheat" aria-hidden="true">❧</span>
			<span class="bo-wordmark">Hos Bakery</span>
			<span class="bo-tagline">WHOLESALE ORDERING</span>
		</a>
		<nav class="bo-nav" aria-label="Bakery navigation">
			<?php foreach ( $menu as list( $label, $icon, $route ) ) : ?>
				<?php if ( $route ) : $active = $route === $sidebar_view; ?>
					<a class="bo-nav-item<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', $route, $sidebar_url ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
						<?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span>
					</a>
				<?php else : ?>
					<button type="button" class="bo-nav-item" data-bo-preview><?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span></button>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php if ( $bo_admin ) : ?>
			<div class="bo-view-switch" role="group" aria-label="Choose dashboard view">
				<span>View as</span>
				<a class="<?php echo $bo_customer_mode ? '' : 'is-active'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => $sidebar_view, 'mode' => 'admin' ), $sidebar_url ) ); ?>">Admin</a>
				<a class="<?php echo $bo_customer_mode ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => $customer_switch_view, 'mode' => 'customer' ), $sidebar_url ) ); ?>">Customer</a>
			</div>
		<?php endif; ?>
		<div class="bo-help"><?php echo bakery_ordering_icon( 'help' ); ?><h2>Need Help?</h2><p>Contact our bakery team.</p><button type="button" data-bo-preview><?php echo bakery_ordering_icon( 'mail' ); ?> Send a Message</button></div>
		<div class="bo-toast" role="status" aria-live="polite" hidden>This is a design preview. This feature will be added in the next phase.</div>
	</aside>
