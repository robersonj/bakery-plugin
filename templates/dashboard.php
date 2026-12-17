<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$bakery_ordering_pastry = plugins_url( 'assets/images/croissants.png', dirname( __FILE__ ) );
$bo_view = $view;
$bo_admin = $admin;
$bo_customer_mode = $customer_mode;
?>
<div class="bo-dashboard<?php echo $bo_customer_mode ? ' bo-customer-view' : ''; ?>">
	<?php require __DIR__ . '/sidebar.php'; ?>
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
		<?php require __DIR__ . '/customer-dashboard.php'; ?>
	<?php endif; ?>
	</main>
	<?php require __DIR__ . '/cart.php'; ?>
</div>
