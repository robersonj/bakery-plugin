<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$history_filters = array(
	'q'        => sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) ),
	'customer' => absint( bakery_ordering_customer_input( $_GET, 'customer' ) ),
	'type'     => bakery_ordering_customer_input( $_GET, 'type' ),
	'status'   => bakery_ordering_customer_input( $_GET, 'status' ),
	'from'     => bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'from' ) ),
	'to'       => bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'to' ) ),
);
$history_filters['type']   = is_string( $history_filters['type'] ) && isset( bakery_ordering_manager_history_types()[ $history_filters['type'] ] ) ? $history_filters['type'] : '';
$history_filters['status'] = is_string( $history_filters['status'] ) && isset( bakery_ordering_manager_history_statuses()[ $history_filters['status'] ] ) ? $history_filters['status'] : '';
$history_sort = bakery_ordering_manager_history_sort( bakery_ordering_customer_input( $_GET, 'sort' ) );
$history_page = max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) );
$history_return_args = array_filter( $history_filters ) + ( 'newest' !== $history_sort ? array( 'sort' => $history_sort ) : array() ) + ( $history_page > 1 ? array( 'bo_page' => $history_page ) : array() );

$has_target = isset( $_GET['source'] ) || isset( $_GET['order_id'] );
if ( $has_target ) {
	$history_back_url = bakery_ordering_manager_history_url( $history_return_args );
	$source = bakery_ordering_customer_input( $_GET, 'source' );
	$target = 'weekly' === $source ? array() : bakery_ordering_manager_incoming_target( $_GET );
	$record = $target ? bakery_ordering_manager_incoming_record( $target ) : array();
	if ( $record ) {
		require __DIR__ . '/manager-order.php';
	} else {
		?>
		<a class="bo-manager-order-back" href="<?php echo esc_url( $history_back_url ); ?>">← Back to order history</a>
		<section class="bo-card">
			<p role="alert">This order or delivery is unavailable.</p>
		</section>
		<?php
	}
	return;
}

$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
$default_from = ( new DateTimeImmutable( $today, wp_timezone() ) )->modify( '-90 days' )->format( 'Y-m-d' );
$using_default_window = ! $history_filters['from'] && ! $history_filters['to'];
$query_filters = $history_filters;
if ( $using_default_window ) {
	$query_filters['from'] = $default_from;
}

$all_rows = bakery_ordering_manager_history_rows( $today );
$customers = array();
foreach ( $all_rows as $history_row ) {
	if ( $history_row['customer_id'] ) {
		$customers[ $history_row['customer_id'] ] = $history_row['customer'];
	}
}
asort( $customers, SORT_NATURAL | SORT_FLAG_CASE );

$invalid_range = $history_filters['from'] && $history_filters['to'] && $history_filters['to'] < $history_filters['from'];
$results = $invalid_range ? array() : bakery_ordering_manager_history_sorted( bakery_ordering_manager_history_filtered( $all_rows, $query_filters ), $history_sort );
$has_totals = (bool) array_filter( $all_rows, static function ( $row ) {
	return null !== $row['total'];
} );
$sorts = bakery_ordering_manager_history_sorts();
if ( ! $has_totals ) {
	unset( $sorts['total'] );
	if ( 'total' === $history_sort ) {
		$history_sort = 'newest';
		$results = bakery_ordering_manager_history_sorted( $results, $history_sort );
	}
}

$pages = max( 1, (int) ceil( count( $results ) / 25 ) );
$page  = min( $pages, $history_page );
$rows  = array_slice( $results, ( $page - 1 ) * 25, 25 );
$list_args = array_filter( $history_filters ) + ( 'newest' !== $history_sort ? array( 'sort' => $history_sort ) : array() );
$filtered = (bool) array_filter( $history_filters ) || 'newest' !== $history_sort;

$summary = sprintf( _n( '%s order', '%s orders', count( $results ), 'bakery-ordering' ), number_format_i18n( count( $results ) ) );

$types = bakery_ordering_manager_history_types();
$statuses = bakery_ordering_manager_history_statuses();

require __DIR__ . '/manager-history-list.php';
