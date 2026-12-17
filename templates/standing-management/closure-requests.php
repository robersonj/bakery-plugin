<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$requests = bakery_ordering_standing_management_closures( $orders );
$open_id = absint( bakery_ordering_customer_input( $_GET, 'request' ) );
$open_date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'delivery_date' ) );
$show_handled = 'all' === bakery_ordering_customer_input( $_GET, 'request_status' );
if ( ! $show_handled ) {
	$requests = array_filter( $requests, static function ( $row ) { return empty( $row['request']['handled_at'] ); } );
}
?>
<h2>Closure requests</h2>
<p>Review the customer’s request and confirm the next step.</p>
<nav class="bo-manager-pages" aria-label="Closure request filter">
	<a class="bo-button<?php echo $show_handled ? '' : ' bo-primary'; ?>" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'closure-requests' ) ); ?>" <?php if ( ! $show_handled ) { echo 'aria-current="page"'; } ?>>Needs follow-up</a>
	<a class="bo-button<?php echo $show_handled ? ' bo-primary' : ''; ?>" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'closure-requests', array( 'request_status' => 'all' ) ) ); ?>" <?php if ( $show_handled ) { echo 'aria-current="page"'; } ?>>All requests</a>
</nav>
<?php if ( ! $requests ) : ?><p>No closure requests in this view.</p><?php endif; ?>
<?php foreach ( $requests as $row ) :
	$order = $row['order'];
	$id = (int) $order->ID;
	$date = $row['date'];
	$request = $row['request'];
	$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
	$handled = ! empty( $request['handled_at'] );
	$requested = bakery_ordering_clean_product_date( $request['requested_date'] ?? '' );
	?>
	<section class="bo-management-card bo-review-card" id="<?php echo esc_attr( 'closure-' . $id . '-' . $date ); ?>">
		<header><span class="bo-manager-status"><?php echo bakery_ordering_icon( $handled ? 'layers' : 'calendar' ); ?> <?php echo $handled ? 'Handled' : 'Waiting for follow-up'; ?></span>
			<h3><?php echo esc_html( ( $customers[ $owner ] ?? 'Unknown customer' ) . ' · ' . bakery_ordering_standing_date_label( $date, 'D, M j, Y' ) ); ?></h3>
			<p><?php echo 'move_request' === $request['closure_action'] ? 'Move requested' : 'Message to the bakery'; ?> · <?php echo esc_html( bakery_ordering_standing_schedule( $order )['name'] ); ?></p>
		</header>
		<details class="bo-review-followup"<?php echo $id === $open_id && $date === $open_date ? ' open' : ''; ?>>
			<summary class="bo-button">Open request</summary>
			<?php if ( $requested ) : ?><p><?php echo esc_html( 'Requested delivery ' . bakery_ordering_standing_date_label( $requested, 'D, M j, Y' ) ); ?></p><?php endif; ?>
			<?php if ( ! empty( $request['note'] ) ) : ?><p class="bo-manager-note"><?php echo esc_html( $request['note'] ); ?></p><?php endif; ?>
			<?php if ( $handled ) : ?>
				<p class="bo-manager-note"><strong>Bakery reply</strong><br><?php echo esc_html( $request['manager_note'] ?? 'Follow-up recorded.' ); ?></p>
			<?php elseif ( 'move_request' === $request['closure_action'] ) : ?>
				<?php foreach ( array( 'move' => 'Approve and move delivery', 'cancel' => 'Decline and cancel delivery' ) as $decision => $label ) : ?>
					<details class="bo-manager-closure-choice">
						<summary class="bo-button<?php echo 'move' === $decision ? ' bo-primary' : ''; ?>"><?php echo esc_html( $label ); ?></summary>
						<form class="bo-management-decision bo-review-decision" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php bakery_ordering_standing_manager_fields( 'handle_closure', $id, bakery_ordering_standing_review_token( array( $date, $request ) ) ); ?>
							<input type="hidden" name="date" value="<?php echo esc_attr( $date ); ?>">
							<input type="hidden" name="closure_decision" value="<?php echo esc_attr( $decision ); ?>">
							<h4>Confirm <?php echo esc_html( $label ); ?></h4>
							<label>Note to customer<textarea name="manager_note" rows="3" required></textarea></label>
							<label><input type="checkbox" name="confirm" value="1" required> I confirm this delivery change and customer email</label>
							<button class="bo-button bo-primary" type="submit"><?php echo esc_html( $label ); ?></button>
						</form>
					</details>
				<?php endforeach; ?>
			<?php else : ?>
				<form class="bo-management-decision bo-review-decision" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php bakery_ordering_standing_manager_fields( 'handle_closure', $id, bakery_ordering_standing_review_token( array( $date, $request ) ) ); ?>
					<input type="hidden" name="date" value="<?php echo esc_attr( $date ); ?>">
					<h4>Send this reply and mark the request as handled?</h4>
					<label>Reply to customer<textarea name="manager_note" rows="3" required></textarea></label>
					<button class="bo-button bo-primary" type="submit">Send reply and mark as handled</button>
				</form>
			<?php endif; ?>
		</details>
	</section>
<?php endforeach; ?>
