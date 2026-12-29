<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$target = bakery_ordering_manager_incoming_target( $_GET );
$has_target = isset( $_GET['source'] ) || isset( $_GET['order_id'] );
if ( $has_target ) {
	$record = bakery_ordering_manager_incoming_record( $target );
	if ( $record ) {
		require __DIR__ . '/manager-order.php';
	} else {
		?>
		<a class="bo-manager-order-back" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming' ) ); ?>">← Back to orders</a>
		<section class="bo-card">
			<p role="alert">This order or delivery is unavailable.</p>
		</section>
		<?php
	}
	return;
}

$statuses = bakery_ordering_fulfillment_statuses();
$filters  = array(
	'fulfillment' => bakery_ordering_manager_fulfillment_status( bakery_ordering_customer_input( $_GET, 'fulfillment' ), '' ),
	'customer'    => absint( bakery_ordering_customer_input( $_GET, 'customer' ) ),
	'from'        => bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'from' ) ),
	'to'          => bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'to' ) ),
	'q'           => sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) ),
);
$customers = array();
foreach ( bakery_ordering_manager_woocommerce() as $order_row ) {
	if ( $order_row['customer_id'] ) {
		$customers[ $order_row['customer_id'] ] = $order_row['customer'];
	}
}
foreach ( bakery_ordering_standing_management_orders() as $standing_order ) {
	$owner = (int) get_post_meta( $standing_order->ID, '_bo_customer_id', true );
	if ( $owner && ! isset( $customers[ $owner ] ) ) {
		$customers[ $owner ] = bakery_ordering_standing_customer_label( $owner );
	}
}
$weekly_pending = array();
foreach ( $snapshot['weekly_pending'] as $weekly_id ) {
	$owner = (int) get_post_meta( $weekly_id, '_bo_customer_id', true );
	$customer_name = $customers[ $owner ] ?? bakery_ordering_standing_customer_label( $owner );
	$customers[ $owner ] = $customer_name;
	$delivery_date = get_post_meta( $weekly_id, '_bo_delivery_date', true );
	if ( ( $filters['fulfillment'] && 'new' !== $filters['fulfillment'] )
		|| ( $filters['customer'] && $filters['customer'] !== $owner )
		|| ( $filters['from'] && $delivery_date < $filters['from'] )
		|| ( $filters['to'] && $delivery_date > $filters['to'] )
		|| ( $filters['q'] && false === stripos( $customer_name . ' #' . $weekly_id, $filters['q'] ) ) ) {
		continue;
	}
	$weekly_pending[] = $weekly_id;
}
asort( $customers, SORT_NATURAL | SORT_FLAG_CASE );
$results = bakery_ordering_manager_incoming_rows( $filters, $snapshot );
$pages   = (int) ceil( count( $results ) / 25 );
$page    = min( max( 1, $pages ), max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
$rows    = array_slice( $results, ( $page - 1 ) * 25, 25 );
?>
<section class="bo-card">
	<form class="bo-manager-filters" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="hidden" name="bakery_dashboard" value="1">
		<input type="hidden" name="mode" value="admin">
		<input type="hidden" name="view" value="manager-incoming">
		<label>Search by customer or order number<input type="search" name="q" value="<?php echo esc_attr( $filters['q'] ); ?>"></label>
		<label>Status<select name="fulfillment">
			<option value="">All statuses</option>
			<?php foreach ( $statuses as $value => list( $label ) ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['fulfillment'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Customer<select name="customer">
			<option value="0">All customers</option>
			<?php foreach ( $customers as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['customer'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<label>Delivery from<input name="from" type="date" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
		<label>Delivery through<input name="to" type="date" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
		<button class="bo-button bo-primary" type="submit">Show orders</button>
		<?php if ( array_filter( $filters ) ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming' ) ); ?>">Clear filters</a><?php endif; ?>
	</form>
	<?php if ( $filters['from'] && $filters['to'] && $filters['to'] < $filters['from'] ) : ?><p role="alert">Choose an end date on or after the start date.</p><?php endif; ?>
	<?php if ( ! function_exists( 'wc_get_orders' ) ) : ?><p role="status">WooCommerce is unavailable. Showing standing deliveries only.</p><?php endif; ?>
	<?php if ( ! $filters['from'] && ! $filters['to'] && 'new' !== $filters['fulfillment'] ) : ?>
		<p>Standing deliveries are shown from today through <?php echo esc_html( bakery_ordering_standing_date_label( $snapshot['last'], 'F j, Y' ) ); ?>. Select delivery dates to see another period.</p>
	<?php endif; ?>
	<?php if ( ! $print ) { require __DIR__ . '/manager-weekly-orders.php'; } ?>
	<h2><?php echo esc_html( sprintf( 'Orders found (%s)', number_format_i18n( count( $results ) ) ) ); ?></h2>
	<?php require __DIR__ . '/manager-rows.php'; ?>
	<?php if ( $pages > 1 ) : ?>
		<nav class="bo-manager-pages" aria-label="Order pages">
			<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', array_filter( $filters ) + array( 'bo_page' => $page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
			<span><?php echo esc_html( sprintf( 'Page %1$d of %2$d', $page, $pages ) ); ?></span>
			<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', array_filter( $filters ) + array( 'bo_page' => $page + 1 ) ) ); ?>">Next</a><?php endif; ?>
		</nav>
	<?php endif; ?>
</section>
