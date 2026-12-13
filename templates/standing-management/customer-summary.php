<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$through = $now->modify( '+' . absint( bakery_ordering_get_standing_order_settings()['visible_weeks'] ) . ' weeks' );
$upcoming = array_values( array_filter( bakery_ordering_get_deliveries( $filter_owner, $now->format( 'Y-m-d' ), $through->format( 'Y-m-d' ) ), static function ( $row ) {
	return ! $row['skipped'];
} ) );
$problems = array_filter( bakery_ordering_issue_reports(), static function ( $report ) use ( $filter_owner ) {
	return $filter_owner === $report['customer'] && in_array( $report['status'], array( 'new', 'in_review' ), true );
} );
$history_orders = array_filter( $orders, static function ( $order ) use ( $filter_owner, $open_order ) {
	return ( ! $open_order || (int) $order->ID === (int) $open_order->ID ) && $filter_owner === (int) get_post_meta( $order->ID, '_bo_customer_id', true );
} );
$history = bakery_ordering_standing_manager_history( $history_orders );
?>
<div class="bo-review-customer-summary">
	<section class="bo-management-card">
		<h3>Upcoming deliveries</h3>
		<?php if ( ! $upcoming ) : ?><p>No deliveries in the upcoming calendar window.</p><?php else : ?>
			<ul class="bo-manager-rows"><?php foreach ( array_slice( $upcoming, 0, 7 ) as $delivery ) :
				$id = (int) $delivery['standing_order']->ID;
				$row = bakery_ordering_manager_standing_row( $delivery, $filter_owner );
				$url = $delivery['pending'] ? bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) ) . '#review-' . $id : $row['url'];
				$status = $delivery['pending'] ? 'Pending approval' : ( $delivery['closure'] ? 'Bakery closed' : ( $delivery['locked'] ? 'Locked' : 'Scheduled' ) );
				?>
				<li><div><strong><?php echo esc_html( bakery_ordering_standing_date_label( $row['date'], 'D, M j' ) ); ?></strong><br><?php echo esc_html( $row['name'] ); ?><br>
					<span class="bo-manager-status"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( $status ); ?></span></div><a class="bo-button" href="<?php echo esc_url( $url ); ?>">Open</a></li>
			<?php endforeach; ?></ul>
			<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', array( 'customer' => $filter_owner ) ) ); ?>">Open all incoming orders</a>
		<?php endif; ?>
	</section>
	<section class="bo-management-card">
		<h3>Open problems</h3>
		<?php if ( ! $problems ) : ?><p>No open problems for this customer.</p><?php else : ?>
			<ul class="bo-manager-rows"><?php foreach ( $problems as $report ) : ?>
				<li><div><strong><?php echo esc_html( 'Report #' . $report['id'] ); ?></strong><br><?php echo esc_html( $report['order_name'] ); ?><br>
					<span class="bo-manager-status"><?php echo bakery_ordering_icon( 'help' ); ?> <?php echo esc_html( bakery_ordering_issue_statuses()[ $report['status'] ] ); ?></span></div>
					<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'report' => $report['id'] ) ) . '#bo-issue-title' ); ?>">Open</a></li>
			<?php endforeach; ?></ul>
		<?php endif; ?>
	</section>
</div>
<section class="bo-management-card">
	<h3><?php echo $open_order ? 'Standing order history' : 'Customer standing order history'; ?></h3>
	<?php if ( ! $history ) : ?><p>No history recorded.</p><?php else : ?>
		<ul class="bo-manager-activity"><?php foreach ( $history as $event ) : ?>
			<li><span class="bo-manager-note"><strong><?php echo esc_html( $event['name'] ); ?></strong><br><?php echo esc_html( $event['label'] ); ?><?php if ( $event['message'] ) : ?><br><?php echo esc_html( $event['message'] ); ?><?php endif; ?><?php if ( $event['note'] ) : ?><br><?php echo esc_html( $event['note'] ); ?><?php endif; ?></span>
				<time datetime="<?php echo esc_attr( wp_date( DATE_ATOM, $event['at'] ) ); ?>"><?php echo esc_html( wp_date( 'M j, Y g:i a', $event['at'] ) ); ?></time></li>
		<?php endforeach; ?></ul>
	<?php endif; ?>
</section>
