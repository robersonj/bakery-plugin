<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filter_status = bakery_ordering_customer_input( $_GET, 'status' );
$filter_owner  = absint( bakery_ordering_customer_input( $_GET, 'customer' ) );
$filter_search = sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) );
$open_id = absint( bakery_ordering_customer_input( $_GET, 'standing_id' ) );
$open_order = bakery_ordering_standing_manager_order( $open_id );
$records_today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );

if ( $open_order && $filter_owner !== (int) get_post_meta( $open_id, '_bo_customer_id', true ) ) {
	$open_order = null;
}
$visible = array_filter( $orders, static function ( $order ) use ( $filter_status, $filter_owner, $filter_search, $states, $customers, $records_today ) {
	$owner = (int) get_post_meta( $order->ID, '_bo_customer_id', true );
	if ( ( $filter_owner && $filter_owner !== $owner )
		|| ( isset( $states[ $filter_status ] ) && $filter_status !== get_post_meta( $order->ID, '_bo_status', true ) ) ) {
		return false;
	}
	return '' === $filter_search || false !== stripos( ( $customers[ $owner ] ?? '' ) . ' ' . bakery_ordering_standing_schedule( $order, null, null, $records_today )['name'] . ' #' . $order->ID, $filter_search );
} );
$pages = max( 1, (int) ceil( count( $visible ) / 25 ) );
$page = min( $pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
$filters = array_filter( array( 'status' => $filter_status, 'customer' => $filter_owner, 'q' => $filter_search ) );
?>
<h2><?php echo esc_html( $customers[ $filter_owner ] ?? 'Standing order records' ); ?></h2>
<form id="bo-standing-filter" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="bo-management-form">
	<input type="hidden" name="bakery_dashboard" value="1"><input type="hidden" name="mode" value="admin"><input type="hidden" name="view" value="standing-management">
	<input type="hidden" name="tab" value="orders">
	<label>Status <select name="status"><option value="">All statuses</option><?php foreach ( $states as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $filter_status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
	<label>Customer <select name="customer"><option value="">All customers</option><?php foreach ( $customers as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $filter_owner ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
	<label>Search customer or order <input type="search" name="q" value="<?php echo esc_attr( $filter_search ); ?>"></label>
	<button class="bo-button bo-primary" type="submit">Show standing orders</button>
	<?php if ( $filters ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders' ) ); ?>">Clear filters</a><?php endif; ?>
</form>
<?php if ( $open_order ) : ?>
	<?php require __DIR__ . '/order-detail.php'; ?>
<?php elseif ( $open_id ) : ?>
	<p class="bo-manager-notice bo-manager-error" role="alert">This standing order is unavailable for the selected customer.</p>
<?php endif; ?>
<?php if ( ! $visible ) : ?><p>No standing orders match these filters.</p><?php else : ?>
	<div class="bo-management-table-scroll"><table class="bo-management-table">
		<thead><tr><th scope="col">Standing order</th><th scope="col">Customer</th><th scope="col">Status</th><th scope="col">Delivery days</th><th scope="col">Starts</th><th scope="col">Details</th></tr></thead>
		<tbody><?php foreach ( array_slice( $visible, ( $page - 1 ) * 25, 25 ) as $order ) :
			$id       = (int) $order->ID;
			$owner    = (int) get_post_meta( $id, '_bo_customer_id', true );
			$status   = get_post_meta( $id, '_bo_status', true );
			$schedule = bakery_ordering_standing_schedule( $order, null, null, $records_today );
			$weekdays = array_intersect_key( bakery_ordering_weekdays(), array_fill_keys( $schedule['weekdays'], true ) );
			$start = bakery_ordering_standing_start_date( $id );
			?>
			<tr><th scope="row"><strong><?php echo esc_html( $schedule['name'] ); ?></strong> <span class="description">#<?php echo esc_html( $id ); ?></span></th>
				<td><a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', array( 'customer' => $owner ) ) ); ?>"><?php echo esc_html( $customers[ $owner ] ?? 'Unknown customer' ); ?></a></td>
				<td><span class="bo-manager-status"><?php echo bakery_ordering_icon( array( 'active' => 'layers', 'paused' => 'pause', 'pending' => 'help' )[ $status ] ?? 'history' ); ?> <?php echo esc_html( $states[ $status ] ?? 'Unavailable' ); ?></span>
					<?php if ( bakery_ordering_standing_needs_review( $order ) ) : ?><br><a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id ); ?>">Review request</a><?php endif; ?></td>
				<td><?php echo esc_html( implode( ', ', $weekdays ) ?: '–' ); ?></td>
				<td><?php echo esc_html( $start ? bakery_ordering_standing_date_label( $start, 'M j, Y' ) : '–' ); ?></td>
				<td><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', array( 'customer' => $owner, 'standing_id' => $id ) ) . '#bo-standing-record' ); ?>">Open</a></td>
			</tr>
		<?php endforeach; ?></tbody>
	</table></div>
<?php endif; ?>
<?php if ( $pages > 1 ) : ?>
	<nav class="bo-manager-pages" aria-label="Standing order pages">
		<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', $filters + array( 'bo_page' => $page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
		<span><?php echo esc_html( sprintf( 'Page %d of %d', $page, $pages ) ); ?></span>
		<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', $filters + array( 'bo_page' => $page + 1 ) ) ); ?>">Next</a><?php endif; ?>
	</nav>
<?php endif; ?>
<?php if ( isset( $customers[ $filter_owner ] ) ) : ?>
	<?php require __DIR__ . '/customer-summary.php'; ?>
<?php endif; ?>
