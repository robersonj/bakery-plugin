<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$record_id = (int) $open_order->ID;
$record_status = get_post_meta( $record_id, '_bo_status', true );
$record_action = bakery_ordering_customer_input( $_GET, 'standing_action' );
$record_today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
$record_schedule = bakery_ordering_standing_schedule( $open_order, null, null, $record_today );
$record_editable = in_array( $record_status, array( 'active', 'paused' ), true ) && bakery_ordering_can_access_wholesale( $filter_owner );
$record_args = array( 'customer' => $filter_owner, 'standing_id' => $record_id );
$record_url = bakery_ordering_standing_management_url( 'orders', $record_args );
$record_token = bakery_ordering_standing_manager_revision( $open_order );
$record_reviews = (array) get_post_meta( $record_id, '_bo_schedule_reviews', true );
$latest_index = bakery_ordering_standing_applied_review( $record_reviews, null, '' );
$record_effective = null === $latest_index ? '' : ( $record_reviews[ $latest_index ]['effective_date'] ?? '' );
?>
<section class="bo-management-card bo-review-card" id="bo-standing-record">
	<header class="bo-review-heading">
		<div><span class="bo-manager-status"><?php echo bakery_ordering_icon( 'layers' ); ?> <?php echo esc_html( $states[ $record_status ] ?? 'Unavailable' ); ?></span>
			<h3><?php echo esc_html( $record_schedule['name'] ); ?></h3><p><?php echo esc_html( ( $customers[ $filter_owner ] ?? '' ) . ' · #' . $record_id ); ?></p>
		</div>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', array( 'customer' => $filter_owner ) ) ); ?>">Close</a>
	</header>
	<?php if ( $record_editable && 'edit' === $record_action ) :
		require __DIR__ . '/edit-order.php';
	elseif ( $record_editable && 'active' === $record_status && 'pause' === $record_action ) : ?>
		<form class="bo-management-decision bo-review-decision" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php bakery_ordering_standing_manager_fields( 'pause', $record_id, $record_token ); ?>
			<h4>Pause this standing order?</h4>
			<p>The pause applies to deliveries whose cutoff is still open. The customer will receive an email.</p>
			<label>Note to customer (optional)<textarea name="manager_note" rows="3"></textarea></label>
			<div class="bo-management-form"><button class="bo-button bo-primary" type="submit">Confirm pause</button><a class="bo-button" href="<?php echo esc_url( $record_url . '#bo-standing-record' ); ?>">Cancel</a></div>
		</form>
	<?php else : ?>
		<?php if ( $record_effective > $record_today ) : ?>
			<p><?php echo esc_html( 'The latest approved change starts ' . bakery_ordering_standing_date_label( $record_effective, 'l, F j, Y' ) . '.' ); ?></p>
		<?php endif; ?>
		<p><?php echo esc_html( bakery_ordering_standing_order_types()[ $record_schedule['order_type'] ] . ' · ' . bakery_ordering_weekday_summary( $record_schedule['weekdays'] ) ); ?></p>
		<?php if ( $record_schedule['items'] ) : ?>
			<ul><?php foreach ( $record_schedule['items'] as $product_id => $quantities ) : ?>
				<li><strong><?php echo esc_html( get_the_title( $product_id ) ?: 'Product #' . $product_id ); ?></strong>
					<?php foreach ( array_filter( $quantities ) as $day => $quantity ) : ?> · <?php echo esc_html( ( bakery_ordering_weekdays()[ $day ] ?? $day ) . ' ' . bakery_ordering_standing_unit( $product_id, $quantity ) ); ?><?php endforeach; ?>
				</li>
			<?php endforeach; ?></ul>
		<?php endif; ?>
		<?php if ( $record_editable ) : ?><div class="bo-manager-order-actions">
			<a class="bo-button bo-primary" href="<?php echo esc_url( add_query_arg( 'standing_action', 'edit', $record_url ) . '#bo-standing-record' ); ?>"><?php echo bakery_ordering_icon( 'edit' ); ?> Edit schedule</a>
			<?php if ( 'active' === $record_status ) : ?><a class="bo-button" href="<?php echo esc_url( add_query_arg( 'standing_action', 'pause', $record_url ) . '#bo-standing-record' ); ?>"><?php echo bakery_ordering_icon( 'pause' ); ?> Pause standing order</a><?php endif; ?>
		</div><?php endif; ?>
	<?php endif; ?>
</section>
