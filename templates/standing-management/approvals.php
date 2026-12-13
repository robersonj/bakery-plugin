<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$queue = array_filter( $orders, 'bakery_ordering_standing_needs_review' );
$submitted_times = array();
foreach ( $queue as $queued ) {
	$revision = bakery_ordering_standing_pending_revision( $queued->ID );
	$submitted = DateTimeImmutable::createFromFormat( DATE_ATOM, $revision['submitted_at'] ?? '' );
	$submitted_times[ $queued->ID ] = $submitted ? $submitted->getTimestamp() : get_post_timestamp( $queued );
}
usort( $queue, static function ( $a, $b ) use ( $submitted_times ) {
	return ( $submitted_times[ $a->ID ] <=> $submitted_times[ $b->ID ] ) ?: ( $a->ID <=> $b->ID );
} );
$open_id = absint( bakery_ordering_customer_input( $_GET, 'standing_id' ) );
$reject = $open_id && 'reject' === bakery_ordering_customer_input( $_GET, 'review_action' );
$weekday_labels = bakery_ordering_weekdays();
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$today = $now->format( 'Y-m-d' );
?>
<p class="bo-workspace-info"><?php echo bakery_ordering_icon( 'help' ); ?> <span>Oldest request first. Compare <strong>Now</strong> and <strong>Requested</strong>, then choose when the approved schedule starts.</span></p>
<?php if ( ! $queue ) : ?><p>No standing order requests are waiting for approval.</p><?php endif; ?>
<?php foreach ( $queue as $order ) :
	$id = (int) $order->ID;
	$status = get_post_meta( $id, '_bo_status', true );
	$is_new = 'pending' === $status;
	$current = $is_new ? null : bakery_ordering_standing_schedule( $order, bakery_ordering_get_cutoff( $today ), null, $today );
	$proposed = $is_new ? bakery_ordering_standing_schedule( $order ) : bakery_ordering_standing_pending_revision( $id );
	$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
	$open_url = bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $id ) );
	?>
	<section class="bo-management-card bo-review-card" id="<?php echo esc_attr( 'review-' . $id ); ?>">
		<header class="bo-review-heading">
			<div>
				<h3><?php echo esc_html( ( $customers[ $owner ] ?? 'Unknown customer' ) . ' · ' . $proposed['name'] ); ?></h3>
				<p><?php echo $is_new ? 'New standing order' : 'Change to a standing order'; ?><?php if ( $submitted_times[ $id ] ) : ?> · <?php echo esc_html( wp_date( 'D, M j g:i a', $submitted_times[ $id ] ) ); ?><?php endif; ?></p>
			</div>
			<span class="bo-workspace-wait"><?php echo bakery_ordering_icon( 'history' ); ?> <?php echo esc_html( bakery_ordering_manager_waiting_label( $submitted_times[ $id ], $now->getTimestamp() ) ); ?></span>
			<?php if ( $open_id && $open_id !== $id ) : ?><a class="bo-button" href="<?php echo esc_url( $open_url . '#review-' . $id ); ?>">Open</a><?php endif; ?>
		</header>
		<?php if ( $open_id && $open_id !== $id ) : ?></section><?php continue; endif; ?>
		<?php
		$columns = array_intersect_key( $weekday_labels, array_fill_keys( array_merge( $current['weekdays'] ?? array(), $proposed['weekdays'] ), true ) );
		$products = array_unique( array_merge( array_keys( $current['items'] ?? array() ), array_keys( $proposed['items'] ) ) );
		$changes = array();
		if ( $is_new ) {
			$changes[] = 'Start a new standing order.';
		} elseif ( $current['name'] !== $proposed['name'] ) {
			$changes[] = sprintf( 'Rename the order from %1$s to %2$s.', $current['name'], $proposed['name'] );
		}
		if ( ! $is_new && ( $proposed['order_type'] ?? $current['order_type'] ) !== $current['order_type'] ) {
			$changes[] = 'Change to ' . strtolower( bakery_ordering_standing_order_types()[ $proposed['order_type'] ] ) . ' delivery.';
		}
		if ( ! $is_new && ( $proposed['billing'] ?? $current['billing'] ) !== $current['billing'] ) {
			$billing = $proposed['billing'];
			$changes[] = 'daily' === $billing['frequency'] ? 'Switch to daily billing.' : sprintf( 'Switch to weekly billing on %s.', $weekday_labels[ $billing['day'] ] ?? 'the day selected later' );
		}
		foreach ( $columns as $day => $label ) {
			$before = in_array( $day, $current['weekdays'] ?? array(), true );
			$after  = in_array( $day, $proposed['weekdays'], true );
			if ( $before !== $after ) {
				$changes[] = ( $after ? 'Add ' : 'Remove ' ) . $label . ' deliveries.';
			}
		}
		foreach ( $products as $product_id ) {
			foreach ( $columns as $day => $label ) {
				$before = (int) ( $current['items'][ $product_id ][ $day ] ?? 0 );
				$after  = (int) ( $proposed['items'][ $product_id ][ $day ] ?? 0 );
				if ( $before !== $after ) {
					$unit = get_post_meta( $product_id, '_bo_pack_label', true ) ?: get_post_meta( $product_id, '_bo_unit', true );
					$changes[] = sprintf( '%1$s on %2$s changes from %3$d to %4$d%5$s.', get_the_title( $product_id ) ?: 'Product #' . $product_id, $label, $before, $after, $unit ? ' ' . strtolower( $unit ) : '' );
				}
			}
		}
		?>
		<div class="bo-management-diff">
			<?php foreach ( array( 'Now' => $current, 'Requested' => $proposed ) as $side => $schedule ) : ?>
				<section class="<?php echo 'Requested' === $side ? 'bo-review-requested' : 'bo-review-now'; ?>">
					<h4><?php echo esc_html( $side ); ?></h4>
					<?php if ( ! $schedule ) : ?><p>No approved schedule yet.</p><?php else :
						$billing = $schedule['billing'] ?? ( $current['billing'] ?? bakery_ordering_standing_default_billing() );
						?>
						<p><strong><?php echo esc_html( $schedule['name'] ); ?></strong><br><?php echo esc_html( bakery_ordering_standing_order_types()[ $schedule['order_type'] ?? 'daily' ] ); ?> · <?php echo esc_html( implode( ', ', array_intersect_key( $weekday_labels, array_fill_keys( $schedule['weekdays'], true ) ) ) ); ?></p>
						<p><?php echo esc_html( 'daily' === $billing['frequency'] ? 'Daily billing' : 'Weekly billing · ' . ( $weekday_labels[ $billing['day'] ] ?? 'Day not selected' ) ); ?></p>
						<?php if ( $products ) : ?>
							<div class="bo-management-table-scroll"><table class="bo-management-table bo-review-matrix">
								<thead><tr><th scope="col">Product</th><?php foreach ( $columns as $label ) : ?><th scope="col"><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
								<tbody><?php foreach ( $products as $product_id ) : ?><tr>
									<th scope="row"><?php echo esc_html( get_the_title( $product_id ) ?: 'Product #' . $product_id ); ?></th>
									<?php foreach ( $columns as $day => $label ) :
										$quantity = (int) ( $schedule['items'][ $product_id ][ $day ] ?? 0 );
										$before = (int) ( $current['items'][ $product_id ][ $day ] ?? 0 );
										$after = (int) ( $proposed['items'][ $product_id ][ $day ] ?? 0 );
										$change = $before === $after ? '' : ( ! $before ? 'added' : ( ! $after ? 'removed' : 'changed' ) );
										?><td<?php if ( $change ) : ?> class="<?php echo esc_attr( 'bo-review-cell-' . $change ); ?>"<?php endif; ?>><?php echo esc_html( $quantity ?: '–' ); ?><?php if ( $change ) : ?><span class="bo-plan-sr"><?php echo esc_html( ' ' . $change ); ?></span><?php endif; ?></td><?php endforeach; ?>
								</tr><?php endforeach; ?></tbody>
							</table></div>
						<?php else : ?><p>No products selected.</p><?php endif; ?>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		</div>
		<ul class="bo-review-legend" aria-label="Quantity comparison key">
			<li class="bo-review-cell-changed">Changed</li><li class="bo-review-cell-added">Added</li><li class="bo-review-cell-removed">Removed</li>
		</ul>
		<div class="bo-review-changes">
			<h4>What changes, in plain words</h4>
			<?php if ( $changes ) : ?><ul><?php foreach ( $changes as $change ) : ?><li><?php echo esc_html( $change ); ?></li><?php endforeach; ?></ul>
			<?php else : ?><p>The quantities and schedule are the same.</p><?php endif; ?>
			<?php
			$estimate_week = static function ( $schedule ) use ( $owner ) {
				$quantities = array_map( 'array_sum', $schedule['items'] );
				return bakery_ordering_estimate_standing_delivery( array_filter( $quantities ), $owner );
			};
			$requested_estimate = $estimate_week( $proposed );
			if ( null !== $requested_estimate ) :
				$current_estimate = $current ? $estimate_week( $current ) : null;
				?>
				<p>Estimated per week <strong><?php echo esc_html( ( null !== $current_estimate ? bakery_ordering_standing_price( $current_estimate ) . ' → ' : '' ) . bakery_ordering_standing_price( $requested_estimate ) ); ?></strong></p>
			<?php endif; ?>
		</div>
		<?php if ( bakery_ordering_can_approve_standing_orders() ) :
			$default_date = bakery_ordering_standing_next_review_date( $order, $proposed, $now, $is_new );
			$start = bakery_ordering_standing_start_date( $id );
			$end = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-management-decision bo-review-decision">
				<?php bakery_ordering_standing_manager_fields( 'review', $id, bakery_ordering_standing_manager_revision( $order, $proposed ) ); ?>
				<?php if ( $reject && $open_id === $id ) : ?><h4>Reject this request?</h4><?php else : ?>
					<label>Change starts <input type="date" name="effective_date" value="<?php echo esc_attr( $default_date ); ?>" min="<?php echo esc_attr( max( $start, $today ) ); ?>" <?php if ( $end ) : ?>max="<?php echo esc_attr( $end ); ?>"<?php endif; ?> required></label>
					<p><?php echo esc_html( $default_date ? 'The next unlocked delivery is selected. Deliveries already past cutoff keep their previous schedule.' : 'Choose a start date whose delivery cutoff is still open.' ); ?></p>
				<?php endif; ?>
				<label>Note to customer <?php echo $reject ? '(required)' : '(optional)'; ?><textarea name="manager_note" rows="3" <?php echo $reject ? 'required' : ''; ?>></textarea></label>
				<div class="bo-management-form">
					<button class="bo-button bo-primary" type="submit" name="decision" value="<?php echo $reject ? 'reject' : 'approve'; ?>"><?php echo $reject ? 'Confirm rejection' : 'Approve'; ?></button>
					<a class="bo-button<?php echo $reject ? '' : ' bo-review-reject'; ?>" href="<?php echo esc_url( ( $reject ? $open_url : add_query_arg( 'review_action', 'reject', $open_url ) ) . '#review-' . $id ); ?>"><?php echo $reject ? 'Cancel' : 'Reject…'; ?></a>
					<?php if ( $owner ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'orders', array( 'customer' => $owner ) ) ); ?>"><?php echo bakery_ordering_icon( 'users' ); ?> Open this customer</a><?php endif; ?>
				</div>
			</form>
		<?php endif; ?>
	</section>
<?php endforeach; ?>
