<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$bakery_ordering_pastry = plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) );
$bo_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'dashboard';
$bo_nav_view = 'order' === $bo_view ? 'customers' : $bo_view;
?>
<div class="bo-dashboard">
	<aside class="bo-sidebar">
		<a class="bo-brand" href="<?php echo esc_url( add_query_arg( 'bakery_dashboard', '1', home_url( '/' ) ) ); ?>" aria-label="Hos Bakery dashboard"><span class="bo-wheat" aria-hidden="true">❧</span><span class="bo-wordmark">Hos Bakery</span><span class="bo-tagline">WHOLESALE ORDERING</span></a>
		<nav class="bo-nav" aria-label="Bakery navigation">
		<?php foreach ( array( 'Dashboard' => 'home', 'My Orders' => 'calendar', 'Standing Orders' => 'layers', 'Products' => 'box', 'Customers' => 'users', 'Order History' => 'history', 'Account' => 'user' ) as $label => $icon ) : ?>
			<?php if ( in_array( $label, array( 'Products', 'Customers' ), true ) ) : ?><a class="bo-nav-item<?php echo strtolower( $label ) === $bo_nav_view ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'bakery_dashboard' => '1', 'view' => strtolower( $label ) ), home_url( '/' ) ) ); ?>" <?php echo strtolower( $label ) === $bo_nav_view ? 'aria-current="page"' : ''; ?>><?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span></a><?php else : ?><button type="button" class="bo-nav-item<?php echo 'Dashboard' === $label && 'dashboard' === $bo_view ? ' is-active' : ''; ?>" <?php echo 'Dashboard' === $label && 'dashboard' === $bo_view ? 'aria-current="page"' : 'data-bo-preview'; ?>><?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span></button><?php endif; ?>
		<?php endforeach; ?>
		</nav>
		<div class="bo-help"><?php echo bakery_ordering_icon( 'help' ); ?><h2>Need Help?</h2><p>Contact our bakery team.</p><button type="button" data-bo-preview><?php echo bakery_ordering_icon( 'mail' ); ?> Send a Message</button></div>
	</aside>
	<main class="bo-main">
	<?php if ( 'customers' === $bo_view ) : ?>
		<header class="bo-header"><div class="bo-greeting"><p>Wholesale accounts</p><h1>Customers</h1><p class="bo-intro">Manage customer access, pricing groups, and tax status.</p></div></header>
		<?php bakery_ordering_customers_page(); ?>
	<?php elseif ( 'order' === $bo_view ) :
		$bo_customer_id = absint( $_GET['customer'] ?? 0 );
		$bo_order_number = sanitize_text_field( wp_unslash( $_GET['order'] ?? '' ) );
		$bo_customer = $bo_customer_id ? get_userdata( $bo_customer_id ) : false;
		$bo_customer_url = add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'customers', 'customer' => $bo_customer_id, 'history' => 'orders' ), home_url( '/' ) ) . '#bo-customer-history';
		?>
		<header class="bo-header"><div class="bo-greeting"><p>Customer orders</p><h1>Order details</h1><p class="bo-intro">Review the complete wholesale order.</p></div></header>
		<section class="bo-card bo-catalog-panel bo-order-coming-soon">
			<a class="bo-customer-back" href="<?php echo esc_url( $bo_customer_url ); ?>">← <?php esc_html_e( 'Back to order history', 'bakery-ordering' ); ?></a>
			<div class="bo-order-coming-soon-icon"><?php echo bakery_ordering_icon( 'history' ); ?></div>
			<p class="bo-order-coming-soon-label"><?php esc_html_e( 'Coming soon', 'bakery-ordering' ); ?></p>
			<h2><?php esc_html_e( 'Order details are next', 'bakery-ordering' ); ?></h2>
			<p><?php echo esc_html( $bo_order_number ? sprintf( __( 'Order #%1$s for %2$s will be available here.', 'bakery-ordering' ), $bo_order_number, $bo_customer ? $bo_customer->display_name : __( 'this customer', 'bakery-ordering' ) ) : __( 'This order will be available here.', 'bakery-ordering' ) ); ?></p>
		</section>
	<?php else : ?>
		<header class="bo-header">
			<img class="bo-hero-pastry" src="<?php echo esc_url( $bakery_ordering_pastry ); ?>" alt="">
			<button class="bo-account" type="button" data-bo-preview><?php echo bakery_ordering_icon( 'user' ); ?> Main Street Café <span aria-hidden="true">⌄</span></button>
			<div class="bo-greeting"><p>Welcome back,</p><h1>Main Street Café</h1><p class="bo-intro">Manage your bakery orders, update deliveries, and view your schedule.</p></div>
		</header>
		<div class="bo-top-grid">
			<section class="bo-card bo-next" aria-labelledby="bo-next-title">
				<div class="bo-card-heading"><h2 id="bo-next-title"><?php echo bakery_ordering_icon( 'truck' ); ?>Next Delivery</h2><span class="bo-badge bo-editable">Editable until Mon, Nov 10 at 2:00 PM</span></div>
				<div class="bo-next-body"><div><h3>Tuesday, Nov 11</h3><p>3 products <span>•</span> 44 total items</p></div><img src="<?php echo esc_url( $bakery_ordering_pastry ); ?>" alt="Golden butter croissants"></div>
				<div class="bo-buttons"><button type="button" class="bo-button bo-primary" data-bo-preview><?php echo bakery_ordering_icon( 'edit' ); ?>Edit This Order</button><button type="button" class="bo-button" data-bo-preview><?php echo bakery_ordering_icon( 'calendar' ); ?>Skip This Delivery</button></div>
			</section>
			<section class="bo-card bo-standing" aria-labelledby="bo-standing-title">
				<div class="bo-card-heading"><h2 id="bo-standing-title"><?php echo bakery_ordering_icon( 'layers' ); ?>Your Standing Order</h2><span class="bo-badge bo-peach">Every Tuesday</span></div>
				<ul class="bo-products">
				<?php foreach ( array( array( 'Croissants', '24', 'croissant' ), array( 'Cinnamon Rolls', '12', 'roll' ), array( 'Sourdough Loaves', '8', 'bread' ) ) as $product ) : ?>
					<li><span class="bo-product-art bo-art-<?php echo esc_attr( $product[2] ); ?>" aria-hidden="true"><img src="<?php echo esc_url( plugins_url( 'assets/images/' . array( 'croissant' => 'croissants.png', 'roll' => 'cinnamon-roll.png', 'bread' => 'sourdough.png' )[ $product[2] ], dirname( __FILE__ ) ) ); ?>" alt=""></span><span><?php echo esc_html( $product[0] ); ?></span><strong><?php echo esc_html( $product[1] ); ?></strong></li>
				<?php endforeach; ?>
				</ul><button type="button" class="bo-button bo-full" data-bo-preview><?php echo bakery_ordering_icon( 'edit' ); ?>Edit Standing Order</button>
			</section>
		</div>
		<div class="bo-bottom-grid">
			<section class="bo-card bo-upcoming" aria-labelledby="bo-upcoming-title"><div class="bo-card-heading"><h2 id="bo-upcoming-title"><?php echo bakery_ordering_icon( 'calendar' ); ?>Upcoming Deliveries</h2><button class="bo-text-button" type="button" data-bo-preview>View Calendar <?php echo bakery_ordering_icon( 'arrow' ); ?></button></div>
			<div class="bo-deliveries"><?php foreach ( array( 'Tue, Nov 11', 'Tue, Nov 18', 'Tue, Nov 25' ) as $index => $date ) : ?><button class="bo-delivery" type="button" data-bo-preview><?php echo bakery_ordering_icon( 'calendar' ); ?><strong><?php echo esc_html( $date ); ?></strong><?php if ( 0 === $index ) : ?><span class="bo-badge">Next Delivery</span><?php endif; ?><span class="bo-delivery-count">3 products <span>•</span> 44 items</span><?php echo bakery_ordering_icon( 'chevron' ); ?></button><?php endforeach; ?></div></section>
			<section class="bo-card bo-quick" aria-labelledby="bo-quick-title"><div class="bo-card-heading"><h2 id="bo-quick-title"><?php echo bakery_ordering_icon( 'bolt' ); ?>Quick Actions</h2></div><div class="bo-actions"><?php foreach ( array( 'Add a One-Time Order' => 'cart', 'Pause Deliveries' => 'pause', 'View Order History' => 'history' ) as $label => $icon ) : ?><button type="button" data-bo-preview><?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span><?php echo bakery_ordering_icon( 'chevron' ); ?></button><?php endforeach; ?></div></section>
		</div>
		<p class="bo-preview-note">Design preview · Sample account, dates, and orders</p>
		<div class="bo-toast" role="status" aria-live="polite" hidden>This is a design preview. This feature will be added in the next phase.</div>
	<?php endif; ?>
	</main>
</div>
