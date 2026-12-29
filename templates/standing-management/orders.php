<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filter_status = bakery_ordering_customer_input( $_GET, 'status' );
$filter_owner  = absint( bakery_ordering_customer_input( $_GET, 'customer' ) );
$filter_search = sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) );
$sort          = bakery_ordering_standing_list_sort( bakery_ordering_customer_input( $_GET, 'sort' ) );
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
$visible = bakery_ordering_standing_list_sorted( $visible, $sort );
$pages = max( 1, (int) ceil( count( $visible ) / 25 ) );
$page = min( $pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
$filters = array_filter( array( 'status' => $filter_status, 'customer' => $filter_owner, 'q' => $filter_search ) );
$list_args = $filters + ( 'review' !== $sort ? array( 'sort' => $sort ) : array() );
$page_orders = array_slice( $visible, ( $page - 1 ) * 25, 25 );
$review_orders = array_values( array_filter( $page_orders, 'bakery_ordering_standing_needs_review' ) );
$other_orders = array_values( array_filter( $page_orders, static function ( $order ) { return ! bakery_ordering_standing_needs_review( $order ); } ) );
$groups = 'review' === $sort
	? array( array( 'title' => 'Needs approval', 'orders' => $review_orders ), array( 'title' => 'Other standing orders', 'orders' => $other_orders ) )
	: array( array( 'title' => '', 'orders' => $page_orders ) );
$weekday_short = array( 'monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu', 'friday' => 'Fri', 'saturday' => 'Sat', 'sunday' => 'Sun' );
?>
<?php if ( $open_order ) : ?>
	<?php require __DIR__ . '/order-detail.php'; ?>
<?php elseif ( $open_id ) : ?>
	<p class="bo-manager-notice bo-manager-error" role="alert">This standing order is unavailable for the selected customer.</p>
<?php endif; ?>
<section class="bo-card bo-standing-list">
	<form id="bo-standing-filter" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="bo-standing-filters">
		<input type="hidden" name="bakery_dashboard" value="1"><input type="hidden" name="mode" value="admin"><input type="hidden" name="view" value="standing-management">
		<input type="hidden" name="tab" value="orders">
		<label class="bo-standing-search">Search<input type="search" name="q" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="Customer or order"></label>
		<label>Status<select name="status"><option value="">All statuses</option><?php foreach ( $states as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $filter_status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<label>Customer<select name="customer"><option value="">All customers</option><?php foreach ( $customers as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $filter_owner ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<label>Sort by<select name="sort"><?php foreach ( bakery_ordering_standing_list_sorts() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $sort ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<div class="bo-standing-filter-actions">
			<button class="bo-button bo-primary" type="submit">Apply filters</button>
			<?php if ( $filters || 'review' !== $sort ) : ?><a class="bo-standing-clear" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders' ) ); ?>">Clear filters</a><?php endif; ?>
		</div>
	</form>
	<p class="bo-standing-count"><?php echo esc_html( sprintf( _n( '%s standing order', '%s standing orders', count( $visible ), 'bakery-ordering' ), number_format_i18n( count( $visible ) ) ) ); ?></p>
	<?php if ( ! $visible ) : ?><p class="bo-standing-empty">No standing orders match these filters.</p><?php endif; ?>
	<?php foreach ( $groups as $group ) : ?>
		<?php if ( ! $group['orders'] ) { continue; } ?>
		<section class="bo-standing-group">
			<?php if ( '' !== $group['title'] && ( 'Needs approval' === $group['title'] || $review_orders ) ) : ?><h2 class="bo-standing-group-title"><?php echo esc_html( $group['title'] ); ?></h2><?php endif; ?>
			<div class="bo-standing-table" role="table">
				<div class="bo-standing-row bo-standing-head" role="row">
					<span role="columnheader">Customer</span>
					<span role="columnheader">Standing order</span>
					<span role="columnheader">Delivery days</span>
					<span role="columnheader">Starts</span>
					<span role="columnheader">Status</span>
					<span role="columnheader" class="bo-standing-action-head">Action</span>
				</div>
				<?php foreach ( $group['orders'] as $order ) :
					$id       = (int) $order->ID;
					$owner    = (int) get_post_meta( $id, '_bo_customer_id', true );
					$status   = get_post_meta( $id, '_bo_status', true );
					$schedule = bakery_ordering_standing_schedule( $order, null, null, $records_today );
					$days     = array();
					foreach ( array_keys( bakery_ordering_weekdays() ) as $day ) {
						if ( in_array( $day, (array) $schedule['weekdays'], true ) ) {
							$days[] = $weekday_short[ $day ];
						}
					}
					$start  = bakery_ordering_standing_start_date( $id );
					$end    = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
					$review = bakery_ordering_standing_needs_review( $order );
					$customer_name = $customers[ $owner ] ?? 'Unknown customer';
					$open_url = $review
						? bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id
						: bakery_ordering_standing_management_url( 'orders', array( 'customer' => $owner, 'standing_id' => $id ) ) . '#bo-standing-record';
					?>
					<div class="bo-standing-row bo-standing-item<?php echo $review ? ' is-review' : ''; ?>" role="row">
						<span class="bo-standing-cell bo-standing-customer" role="cell"><a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', array( 'customer' => $owner ) ) ); ?>"><?php echo esc_html( $customer_name ); ?></a></span>
						<span class="bo-standing-cell bo-standing-order" role="cell"><span class="bo-standing-name"><?php echo esc_html( $schedule['name'] ); ?></span><span class="bo-standing-sub">#<?php echo esc_html( $id ); ?></span></span>
						<span class="bo-standing-cell bo-standing-days" role="cell" data-label="Delivery days"><?php echo esc_html( implode( ', ', $days ) ?: '–' ); ?></span>
						<span class="bo-standing-cell bo-standing-starts" role="cell" data-label="Starts"><?php echo esc_html( $start ? bakery_ordering_standing_date_label( $start, 'M j, Y' ) : '–' ); ?><?php if ( $end ) : ?><span class="bo-standing-sub"><?php echo esc_html( 'Ends ' . bakery_ordering_standing_date_label( $end, 'M j, Y' ) ); ?></span><?php endif; ?></span>
						<span class="bo-standing-cell bo-standing-status" role="cell"><span class="bo-standing-pill is-<?php echo esc_attr( isset( $states[ $status ] ) ? $status : 'unknown' ); ?>"><?php echo esc_html( $states[ $status ] ?? 'Unavailable' ); ?></span><?php if ( $review && 'pending' !== $status ) : ?><span class="bo-standing-sub">Change requested</span><?php endif; ?></span>
						<span class="bo-standing-cell bo-standing-action" role="cell"><a class="bo-standing-open<?php echo $review ? ' is-review' : ''; ?>" href="<?php echo esc_url( $open_url ); ?>" aria-label="<?php echo esc_attr( ( $review ? 'Review ' : 'Open ' ) . $schedule['name'] . ' for ' . $customer_name ); ?>"><?php echo $review ? 'Review' : 'Open'; ?></a></span>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>
	<?php if ( $pages > 1 ) : ?>
		<nav class="bo-manager-pages" aria-label="Standing order pages">
			<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', $list_args + array( 'bo_page' => $page - 1 ) ) ); ?>">Previous</a><?php endif; ?>
			<span><?php echo esc_html( sprintf( 'Page %d of %d', $page, $pages ) ); ?></span>
			<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', $list_args + array( 'bo_page' => $page + 1 ) ) ); ?>">Next</a><?php endif; ?>
		</nav>
	<?php endif; ?>
</section>
<?php if ( isset( $customers[ $filter_owner ] ) ) : ?>
	<?php require __DIR__ . '/customer-summary.php'; ?>
<?php endif; ?>
