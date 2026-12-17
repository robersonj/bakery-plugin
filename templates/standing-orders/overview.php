<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$by_order = array();
foreach ( $upcoming as $row ) {
	$by_order[ $row['standing_order']->ID ][] = $row;
}
$week_origin = $now->modify( '-' . (int) $now->format( 'w' ) . ' days' )->setTime( 0, 0 );
$week_card = absint( bakery_ordering_customer_input( $_GET, 'week_order' ) );
$requested_week = min( (int) $settings['visible_weeks'], max( 0, (int) bakery_ordering_customer_input( $_GET, 'delivery_week' ) ) );
$dated_rows = $forecast;
if ( $week_origin->format( 'Y-m-d' ) < $today && $orders ) {
	$dated_rows = array_merge( bakery_ordering_get_deliveries( $customer_id, $week_origin->format( 'Y-m-d' ), $now->modify( '-1 day' )->format( 'Y-m-d' ) ), $forecast );
}
$weekday_labels = bakery_ordering_weekdays();
$status_labels  = array( 'active' => 'Active', 'paused' => 'Paused', 'pending' => 'Pending management approval', 'rejected' => 'Not approved', 'ended' => 'Ended' );
?>
<div class="bo-standing-card-grid">
	<?php foreach ( $orders as $order ) :
		$id     = $order->ID;
		$status = get_post_meta( $id, '_bo_status', true );
		$start  = bakery_ordering_standing_start_date( $id );
		$reviews = (array) get_post_meta( $id, '_bo_schedule_reviews', true );
		$schedule = bakery_ordering_standing_schedule( $order, bakery_ordering_get_cutoff( $today ), $reviews, $today );
		$latest_review = bakery_ordering_standing_applied_review( $reviews, null, '' );
		$next_effective = null === $latest_review ? '' : ( $reviews[ $latest_review ]['effective_date'] ?? '' );
		$days     = $schedule['weekdays'];
		$matrix   = $schedule['items'];
		$next = $editable = null;
		foreach ( $by_order[ $id ] ?? array() as $row ) {
			if ( $row['skipped'] || $row['closure'] ) {
				continue;
			}
			$next = $next ?? $row;
			if ( ! $row['locked'] ) {
				$editable = $row;
				break;
			}
		}
		// Post IDs can arrive as either strings or integers depending on the
		// query path. Normalize before comparing so a card-specific week link
		// always selects the requested offset.
		$card_week = absint( $id ) === $week_card ? $requested_week : 0;
		$card_start = $week_origin->modify( '+' . $card_week . ' weeks' );
		$card_end = $card_start->modify( '+6 days' );
		$card_label = 0 === $card_week ? 'Current week' : ( 1 === $card_week ? 'Next week' : sprintf( '%d weeks ahead', $card_week ) );
		$week_dates = array();
		$week_items = array();
		$totals = array();
		$end_date = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_end_date', true ) );
		for ( $day = $card_start; $day <= $card_end; $day = $day->modify( '+1 day' ) ) {
			$date = $day->format( 'Y-m-d' );
			if ( ( $start && $date < $start ) || ( $end_date && $date > $end_date ) ) {
				continue;
			}
			$weekday = strtolower( $day->format( 'l' ) );
			$version = bakery_ordering_standing_schedule( $order, bakery_ordering_get_cutoff( $date ), $reviews, $date );
			if ( ! in_array( $weekday, $version['weekdays'], true ) ) {
				continue;
			}
			$week_dates[ $weekday ] = $date;
			$items = bakery_ordering_standing_items_for_day( $version, $weekday );
			$totals[ $weekday ] = bakery_ordering_estimate_standing_delivery( $items, $customer_id );
			foreach ( $items as $product_id => $quantity ) {
				$week_items[ $product_id ][ $weekday ] = $quantity;
			}
		}
		foreach ( $dated_rows as $delivery ) {
			if ( $id !== $delivery['standing_order']->ID || $delivery['date'] < $card_start->format( 'Y-m-d' ) || $delivery['date'] > $card_end->format( 'Y-m-d' ) ) {
				continue;
			}
			$day = strtolower( ( new DateTimeImmutable( $delivery['date'], wp_timezone() ) )->format( 'l' ) );
			$week_dates[ $day ] = $delivery['date'];
			$totals[ $day ] = ( $delivery['closure'] && ! $delivery['woocommerce_id'] ) || $delivery['skipped'] ? 0 : $delivery['estimated_subtotal'];
			foreach ( $week_items as $product_id => $quantities ) {
				$week_items[ $product_id ][ $day ] = 0;
			}
			if ( ( ! $delivery['closure'] || $delivery['woocommerce_id'] ) && ! $delivery['skipped'] ) {
				foreach ( $delivery['items'] as $product_id => $quantity ) {
					$week_items[ $product_id ][ $day ] = $quantity;
				}
			}
		}
		asort( $week_dates );
		$card_week_url = static function ( $offset ) use ( $id ) {
			return bakery_ordering_standing_url( 'standing-orders', array( 'week_order' => $id, 'delivery_week' => $offset ) ) . '#standing-week-' . $id;
		};
		$estimate = in_array( null, $totals, true ) ? null : array_sum( $totals );
		$pending_change = bakery_ordering_standing_pending_revision( $id );
		$temporary_deliveries = array_filter( $by_order[ $id ] ?? array(), static function ( $delivery ) {
			return $delivery['adjusted'] || ( $delivery['skipped'] && '' === $delivery['closure_action'] );
		} );
		?>
		<article id="<?php echo esc_attr( 'standing-week-' . $id ); ?>" class="bo-card bo-standing-order-card <?php echo esc_attr( bakery_ordering_standing_tone( $id ) . ( 'pending' === $status ? ' is-pending' : '' ) . ( $card_week ? ' is-future-week' : '' ) ); ?>">
			<header class="bo-standing-card-head">
				<div><h2><?php echo bakery_ordering_icon( 'layers' ); ?> <?php echo esc_html( $schedule['name'] ); ?></h2><p><?php echo esc_html( bakery_ordering_standing_order_types()[ $schedule['order_type'] ] ); ?></p><?php if ( $start ) : ?><p><?php echo esc_html( ( 'pending' === $status ? 'Requested start ' : 'Starts ' ) . bakery_ordering_standing_date_label( $start, 'M j, Y' ) ); ?></p><?php endif; ?></div>
				<div class="bo-standing-card-status">
					<span class="bo-standing-pill <?php echo esc_attr( 'is-' . sanitize_key( $status ) ); ?>"><?php echo esc_html( $status_labels[ $status ] ?? 'Unavailable' ); ?></span>
					<?php if ( $pending_change && in_array( $status, array( 'active', 'paused' ), true ) ) : ?>
						<a class="bo-standing-pill is-pending" href="<?php echo esc_url( '#bo-pending-change-' . $id ); ?>">Changes Pending Approval</a>
					<?php endif; ?>
					<?php if ( $temporary_deliveries ) : ?>
						<details class="bo-standing-temporary-chip">
							<summary class="bo-standing-pill is-adjusted">Temporary Adjustment Active</summary>
							<div class="bo-standing-temporary-popdown"><?php require __DIR__ . '/temporary-details.php'; ?></div>
						</details>
					<?php endif; ?>
				</div>
			</header>
			<?php if ( $next_effective > $today ) : ?><p class="bo-standing-inset"><?php echo esc_html( 'Approved schedule change starts ' . bakery_ordering_standing_date_label( $next_effective, 'M j, Y' ) . '.' ); ?></p><?php endif; ?>
			<div class="bo-standing-weekdays" aria-label="Delivery days">
				<?php foreach ( array_unique( array_merge( $settings['weekdays'], $days ) ) as $day ) : ?>
					<span class="bo-standing-pill<?php echo in_array( $day, $days, true ) ? ' is-selected' : ''; ?>" title="<?php echo esc_attr( $weekday_labels[ $day ] ); ?>"><?php echo esc_html( substr( $weekday_labels[ $day ], 0, 3 ) ); ?></span>
				<?php endforeach; ?>
			</div>
			<p class="bo-standing-card-week-label"><?php echo esc_html( $card_label . ' · ' . $card_start->format( 'M j' ) . ' – ' . $card_end->format( 'M j, Y' ) ); ?></p>
			<div class="bo-standing-table-wrap">
				<table class="bo-standing-table">
					<thead><tr><th scope="col">Item</th><?php foreach ( $week_dates as $day => $date ) : ?><th scope="col"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'D M j' ) ); ?></th><?php endforeach; ?><th scope="col">Week</th></tr></thead>
					<tbody><?php if ( ! $week_items ) : ?><tr><td colspan="<?php echo esc_attr( count( $week_dates ) + 2 ); ?>">No products assigned. No deliveries will be scheduled.</td></tr><?php endif; foreach ( $week_items as $product_id => $quantities ) : ?>
						<tr><th scope="row"><?php echo bakery_ordering_icon( 'croissant' ); ?> <?php echo esc_html( get_the_title( $product_id ) ?: 'Unavailable item' ); ?></th>
							<?php $weekly_quantity = 0; foreach ( $week_dates as $day => $date ) : $quantity = (int) ( $quantities[ $day ] ?? 0 ); $weekly_quantity += $quantity; ?><td><?php echo esc_html( $quantity ?: '—' ); ?></td><?php endforeach; ?>
							<td><?php echo esc_html( bakery_ordering_standing_unit( $product_id, $weekly_quantity ) ); ?></td></tr>
					<?php endforeach; ?></tbody>
					<tfoot><tr><th scope="row">Est. per delivery</th><?php foreach ( $week_dates as $day => $date ) : ?><td><?php echo esc_html( bakery_ordering_standing_price( $totals[ $day ] ) ); ?></td><?php endforeach; ?><td><?php echo esc_html( bakery_ordering_standing_price( $estimate ) ); ?></td></tr></tfoot>
				</table>
			</div>
			<p class="bo-standing-estimate">Estimated <?php echo count( $days ) > 1 ? 'per week' : 'per delivery'; ?> <strong><?php echo esc_html( bakery_ordering_standing_price( $estimate ) ); ?></strong></p>
			<?php if ( 'active' === $status ) : ?>
				<div class="bo-standing-inset">
					<p>Next delivery <strong><?php echo esc_html( $next ? bakery_ordering_standing_date_label( $next['date'], 'D, M j' ) : 'No open delivery in this window' ); ?></strong><?php if ( $next && $next['locked'] ) : ?> <span class="bo-standing-pill">Locked</span><?php endif; ?></p>
					<?php if ( $editable ) : ?><p>Next open to change <strong><?php echo esc_html( bakery_ordering_standing_date_label( $editable['date'], 'D, M j' ) ); ?></strong></p><small><?php echo esc_html( bakery_ordering_standing_deadline_label( $editable['cutoff'], $now ) ); ?></small><?php endif; ?>
				</div>
				<?php if ( array_filter( $by_order[ $id ] ?? array(), static function ( $row ) { return $row['conflict']; } ) ) : ?><p class="bo-standing-notice is-warning">A delivery falls on a shop closure. <a href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries', array( 'filter' => 'attention' ) ) ); ?>">Review options</a></p><?php endif; ?>
			<?php elseif ( 'pending' === $status ) : ?>
				<p class="bo-standing-notice is-info">Waiting for management. Deliveries begin after approval.</p>
			<?php elseif ( 'paused' === $status ) : ?>
				<p class="bo-standing-inset">Paused. Future editable deliveries will resume when you reactivate this order.</p>
			<?php endif; ?>
			<?php require __DIR__ . '/change-summary.php'; ?>
			<?php if ( in_array( $status, array( 'active', 'paused' ), true ) ) : ?>
				<div class="bo-standing-actions">
					<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_url( 'standing-orders', array( 'editor' => $id ) ) ); ?>"><?php echo bakery_ordering_icon( 'edit' ); ?> Edit</a>
					<?php bakery_ordering_standing_button( 'active' === $status ? 'pause' : 'resume', 'active' === $status ? 'Pause' : 'Resume', $context, $id ); ?>
					<?php if ( 'active' === $status && $editable ) : bakery_ordering_standing_button( 'skip_next', 'Skip next', $context, $id, $editable['date'] ); endif; ?>
				</div>
			<?php endif; ?>
			<nav class="bo-standing-actions bo-standing-week-nav" aria-label="<?php echo esc_attr( 'Weeks for ' . $schedule['name'] ); ?>">
				<?php if ( $card_week > 0 ) : ?><a class="bo-button" href="<?php echo esc_url( $card_week_url( $card_week - 1 ) ); ?>" aria-label="Previous week">← Previous week</a><?php else : ?><button class="bo-button" type="button" disabled aria-label="Previous week">← Previous week</button><?php endif; ?>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries', array( 'this_week_order' => $id, 'delivery_week' => $card_week ) ) ); ?>">View <?php echo $card_week ? 'selected week’s' : 'this week’s'; ?> deliveries</a>
				<?php if ( $card_week < (int) $settings['visible_weeks'] ) : ?><a class="bo-button" href="<?php echo esc_url( $card_week_url( $card_week + 1 ) ); ?>" aria-label="Next week">Next week →</a><?php else : ?><button class="bo-button" type="button" disabled aria-label="Next week">Next week →</button><?php endif; ?>
			</nav>
		</article>
	<?php endforeach; ?>
	<a class="bo-standing-new-card" href="<?php echo esc_url( bakery_ordering_standing_url( 'standing-orders', array( 'editor' => 'new' ) ) ); ?>"><span aria-hidden="true">＋</span><strong>New standing order</strong><small>Set up recurring deliveries that fit your schedule.</small></a>
</div>

<nav class="bo-standing-actions bo-standing-week-nav" aria-label="Upcoming delivery weeks">
	<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries', array( 'delivery_week' => 1 ) ) ); ?>">View next week’s deliveries →</a>
</nav>
