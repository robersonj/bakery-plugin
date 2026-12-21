<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$today = $now->format( 'Y-m-d' );
$date = bakery_ordering_plan_date( bakery_ordering_customer_input( $_GET, 'delivery_date' ), $today );
$week_start = $date;
$dates = array();
if ( ! $sheet ) {
	$requested_week = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'week' ) );
	$week_start = $requested_week ?: $today;
	$week_end = ( new DateTimeImmutable( $week_start, wp_timezone() ) )->modify( '+6 days' )->format( 'Y-m-d' );
	if ( $date < $week_start || $date > $week_end ) {
		$week_start = $date;
	}
	$week_origin = new DateTimeImmutable( $week_start, wp_timezone() );
	for ( $offset = 0; $offset < 7; ++$offset ) {
		$dates[ $week_origin->modify( '+' . $offset . ' days' )->format( 'Y-m-d' ) ] = array();
	}
}
$week_rows = bakery_ordering_manager_plan_rows( $week_start, $sheet ? $date : array_key_last( $dates ) );
foreach ( $week_rows as $row ) {
	$dates[ $row['date'] ][] = $row;
}
$rows = $dates[ $date ] ?? array();
$totals = bakery_ordering_manager_plan_totals( $rows );
$groups = bakery_ordering_manager_plan_groups( $sheet ? array_filter( $rows, static function ( $row ) { return $row['included']; } ) : $rows );
$closure = bakery_ordering_get_closure( $date );
$heading = bakery_ordering_standing_date_label( $date, 'l, F j, Y' );
$date_url = bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $date ) );
$hold_count = count( array_filter( $rows, static function ( $row ) { return ! $row['included']; } ) );
if ( $sheet ) :
	$print_labels = array( 'production' => 'Print production sheet', 'deliveries' => 'Print delivery sheets', 'packing' => 'Print packing lists' );
	?>
	<div class="bo-manager-order-actions bo-plan-tools">
		<a class="bo-button" href="<?php echo esc_url( $date_url ); ?>">Back to Production &amp; Deliveries</a>
		<?php if ( 'packing' === $sheet ) : ?>
			<button type="submit" form="bo-packing-pdf-form" class="bo-button bo-primary">Download packing list PDF</button>
		<?php else : ?>
			<button type="button" class="bo-button bo-primary" data-bo-print hidden><?php echo esc_html( $print_labels[ $sheet ] ); ?></button>
			<noscript><p>Use your browser’s Print command.</p></noscript>
		<?php endif; ?>
	</div>
	<?php if ( 'production' === $sheet ) : ?>
		<h1>Production sheet</h1><h2><?php echo esc_html( $heading ); ?></h2>
		<?php if ( array_filter( $rows, static function ( $row ) { return in_array( 'Late Request', $row['flags'], true ); } ) ) : ?>
			<p class="bo-weekly-warning">Late weekly requests are awaiting approval for this delivery date. Their quantities are excluded from this sheet.</p>
		<?php endif; ?>
		<?php if ( $closure ) : ?><p><strong><?php echo esc_html( 'Bakery closed · ' . $closure['label'] ); ?></strong></p><?php endif; ?>
		<?php if ( $hold_count ) : ?><p><?php echo esc_html( sprintf( _n( '%d delivery is outside the production totals. See the selected day for details.', '%d deliveries are outside the production totals. See the selected day for details.', $hold_count, 'bakery-ordering' ), $hold_count ) ); ?></p><?php endif; ?>
		<?php require __DIR__ . '/production-totals.php'; ?>
	<?php elseif ( 'packing' === $sheet ) :
		require __DIR__ . '/packing-lists.php';
	else :
		if ( ! $groups ) : ?><h1>Delivery sheets</h1><h2><?php echo esc_html( $heading ); ?></h2><p>No deliveries scheduled for printing.</p><?php endif;
		require __DIR__ . '/delivery-groups.php';
	endif;
	return;
endif;
?>
<div class="bo-plan-tools">
	<div class="bo-plan-week-frame">
		<?php $previous = $week_origin->modify( '-7 days' )->format( 'Y-m-d' ); $next = $week_origin->modify( '+7 days' )->format( 'Y-m-d' ); ?>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $previous, 'week' => $previous ) ) ); ?>">Earlier</a>
		<nav class="bo-plan-week" aria-label="Seven delivery days">
			<?php foreach ( $dates as $day => $day_rows ) :
				$day_closure = bakery_ordering_get_closure( $day );
				$day_count = bakery_ordering_plan_summary( $day_rows )['deliveries'];
				?>
				<a class="bo-plan-date<?php echo $day_closure ? ' is-closed' : ''; ?>" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $day, 'week' => $week_start ) ) ); ?>" <?php echo $day === $date ? 'aria-current="date"' : ''; ?>>
					<span><?php echo esc_html( $day === $today ? 'Today' : bakery_ordering_standing_date_label( $day, 'D' ) ); ?></span>
					<time datetime="<?php echo esc_attr( $day ); ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $day, 'F' ) . ' ' ); ?></span><?php echo esc_html( bakery_ordering_standing_date_label( $day, 'j' ) ); ?></time>
					<small><?php echo esc_html( $day_closure ? 'Closed' : sprintf( _n( '%d delivery', '%d deliveries', $day_count, 'bakery-ordering' ), $day_count ) ); ?></small>
				</a>
			<?php endforeach; ?>
		</nav>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $next, 'week' => $next ) ) ); ?>">Later</a>
	</div>
	<details class="bo-plan-date-picker"><summary>Choose a different date</summary>
		<form method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="bo-management-form">
			<input type="hidden" name="bakery_dashboard" value="1"><input type="hidden" name="mode" value="admin"><input type="hidden" name="view" value="standing-management">
			<input type="hidden" name="tab" value="deliveries">
			<label>Delivery date <input name="delivery_date" type="date" required value="<?php echo esc_attr( $date ); ?>"></label>
			<button class="bo-button" type="submit">Show date</button>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date ) ); ?>">Open calendar</a>
		</form>
	</details>
</div>
<?php $day_summary = bakery_ordering_plan_summary( $rows ); ?>
<header class="bo-plan-heading bo-card bo-plan-day-heading">
	<div><h2><?php echo esc_html( $heading ); ?></h2>
		<p><?php echo esc_html( sprintf( _n( '%d customer', '%d customers', $day_summary['customers'], 'bakery-ordering' ), $day_summary['customers'] ) . ' · ' . bakery_ordering_plan_quantity( array( 'qty' => $day_summary['dozens'], 'unit' => 'Dozen' ) ) ); ?></p></div>
	<div class="bo-manager-order-actions bo-plan-tools">
		<a class="bo-button bo-primary" href="<?php echo esc_url( add_query_arg( 'sheet', 'production', $date_url ) ); ?>"><?php echo bakery_ordering_icon( 'print' ); ?> Print production sheet</a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_packing_pdf_url( $date ) ); ?>"><?php echo bakery_ordering_icon( 'print' ); ?> Print packing lists (PDF)</a>
		<a class="bo-button" href="<?php echo esc_url( add_query_arg( 'sheet', 'packing', $date_url ) ); ?>">Fill in packing lists</a>
		<a class="bo-button" href="<?php echo esc_url( add_query_arg( 'sheet', 'deliveries', $date_url ) ); ?>"><?php echo bakery_ordering_icon( 'print' ); ?> Print delivery sheets</a>
	</div>
</header>
<?php if ( $closure ) : ?><p class="notice notice-warning"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( 'Bakery closed · ' . $closure['label'] ); ?></p><?php endif; ?>
<?php if ( ! function_exists( 'wc_get_orders' ) ) : ?><p role="status">WooCommerce is unavailable. Standing deliveries and saved re-deliveries are shown.</p><?php endif; ?>
<?php
$waiting = array_filter( $rows, static function ( $row ) {
	return (bool) array_intersect( array( 'Pending approval', 'Pending schedule change', 'Proposed delivery · Pending approval' ), $row['flags'] );
} );
if ( $waiting ) : ?>
	<p class="notice notice-warning"><?php echo bakery_ordering_icon( 'history' ); ?> <strong>Waiting for approval</strong> ·
		<?php echo esc_html( implode( ', ', array_unique( array_column( $waiting, 'customer' ) ) ) ); ?>
		<a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'approvals' ) ); ?>">Review requests</a>
	</p>
<?php endif; ?>
<?php require __DIR__ . '/delivery-followups.php'; ?>
<div class="bo-plan-columns">
	<section class="bo-card bo-plan-totals">
		<h3>Totals by product</h3>
		<?php require __DIR__ . '/production-totals.php'; ?>
		<?php if ( $hold_count ) : ?><p><?php echo esc_html( sprintf( _n( '%d delivery outside the totals. Review its status in the deliveries list.', '%d deliveries outside the totals. Review their statuses in the deliveries list.', $hold_count, 'bakery-ordering' ), $hold_count ) ); ?></p><?php endif; ?>
	</section>
	<section class="bo-plan-customer-list">
		<h3>Deliveries by customer</h3>
		<?php if ( ! $groups ) : ?><p>No deliveries on this date.</p><?php endif; ?>
		<?php $collapse_delivery_groups = true; require __DIR__ . '/delivery-groups.php'; ?>
	</section>
</div>
