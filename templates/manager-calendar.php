<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$today = $now->format( 'Y-m-d' );
$month_input = bakery_ordering_customer_input( $_GET, 'month' );
$first_day = bakery_ordering_plan_date( $month_input . '-01', $now->format( 'Y-m-01' ) );
$first = new DateTimeImmutable( $first_day, wp_timezone() );
$last = $first->modify( 'last day of this month' );
$last_day = $last->format( 'Y-m-d' );
$selected = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'day' ) );
if ( ! $selected || $selected < $first_day || $selected > $last_day ) {
	$selected = $today >= $first_day && $today <= $last_day ? $today : $first_day;
}

$rows = bakery_ordering_manager_plan_rows( $first_day, $last_day );
$by_day = $summaries = array();
foreach ( $rows as $row ) {
	$date = $row['date'];
	$by_day[ $date ][] = $row;
	if ( ! $row['included'] && ! empty( $row['awaiting_confirmation'] ) ) {
		$summaries[ $date ]['awaiting_confirmation'] = ( $summaries[ $date ]['awaiting_confirmation'] ?? 0 ) + 1;
	} elseif ( ! $row['included'] && $row['affected'] && bakery_ordering_is_closed( $date ) ) {
		$summaries[ $date ]['affected'] = ( $summaries[ $date ]['affected'] ?? 0 ) + 1;
	}
}
$closures = bakery_ordering_get_standing_order_closures();
$effective_closures = bakery_ordering_get_effective_closures( $first_day, $last_day );
$offset = ( (int) $first->format( 'w' ) - min( 6, max( 0, (int) get_option( 'start_of_week', 0 ) ) ) + 7 ) % 7;
$grid_start = $first->modify( '-' . $offset . ' days' );
$slots = (int) ceil( ( $offset + (int) $first->format( 't' ) ) / 7 ) * 7;
$groups = bakery_ordering_manager_plan_groups( $by_day[ $selected ] ?? array() );
$sheet = '';
$closure = bakery_ordering_get_closure( $selected, $effective_closures );
$move_result = bakery_ordering_customer_input( $_GET, 'bo_calendar_move' );
$move_notices = array(
	'moved' => 'Delivery moved. A customer update was created when an account is linked.',
	'stale' => 'This delivery can no longer be moved from the calendar.',
	'invalid_date' => 'Choose a different open date today or later.',
	'date_occupied' => 'This standing order already has a delivery on that date.',
	'product_unavailable' => 'A weekly order product is unavailable on the selected date.',
	'busy' => 'This order is being updated. Please try again.',
	'save_failed' => 'The delivery could not be saved. Please review it before retrying.',
	'unavailable' => 'This delivery is unavailable.',
);
?>
<div role="status" aria-live="polite"><p class="bo-manager-notice bo-calendar-move-status" data-bo-calendar-move-status><?php echo esc_html( $move_notices[ $move_result ] ?? '' ); ?></p></div>
<p class="bo-calendar-drag-help">Drag a chip to an open date to save the delivery change and notify the customer.</p>
<div class="bo-manager-calendar-layout" data-selected-day="<?php echo esc_attr( $selected ); ?>">
	<section class="bo-card bo-manager-calendar-panel" id="bo-manager-calendar-day" aria-labelledby="bo-manager-calendar-heading">
		<div>
			<h2 id="bo-manager-calendar-heading" tabindex="-1"><?php echo esc_html( bakery_ordering_standing_date_label( $selected, 'l, F j' ) ); ?></h2>
			<?php if ( $closure ) : ?><p class="bo-manager-notice bo-manager-error"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( 'Bakery closed · ' . $closure['label'] ); ?></p><?php endif; ?>
		</div>
		<div class="bo-calendar-panel-actions">
			<?php if ( bakery_ordering_can_manage_standing_orders() ) { require __DIR__ . '/manager-calendar-closure.php'; } ?>
			<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $selected ) ) ); ?>"><?php echo bakery_ordering_icon( 'truck' ); ?> Open Production &amp; Deliveries</a>
		</div>
		<div>
			<?php $date = $selected; require __DIR__ . '/standing-management/delivery-followups.php'; ?>
		</div>
	</section>
	<div class="bo-card bo-manager-calendar-scroll">
		<header class="bo-plan-heading">
			<h2><?php echo esc_html( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?></h2>
				<nav class="bo-calendar-month-nav" aria-label="Calendar month">
					<a class="bo-calendar-month-arrow is-previous" aria-label="Previous month" title="Previous month" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '-1 month' )->format( 'Y-m' ) ) ) ); ?>"><?php echo bakery_ordering_icon( 'chevron' ); ?></a>
					<a class="bo-calendar-today" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $today ) ); ?>">Today</a>
					<a class="bo-calendar-month-arrow" aria-label="Next month" title="Next month" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '+1 month' )->format( 'Y-m' ) ) ) ); ?>"><?php echo bakery_ordering_icon( 'chevron' ); ?></a>
			</nav>
		</header>
		<table class="bo-manager-calendar-grid" aria-label="<?php echo esc_attr( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?>">
			<thead><tr><?php for ( $index = 0; $index < 7; ++$index ) : ?>
				<th scope="col"><?php echo esc_html( wp_date( 'D', $grid_start->modify( '+' . $index . ' days' )->getTimestamp(), wp_timezone() ) ); ?></th>
			<?php endfor; ?></tr></thead>
			<tbody>
				<?php for ( $index = 0; $index < $slots; ++$index ) :
					$day = $grid_start->modify( '+' . $index . ' days' );
					$date = $day->format( 'Y-m-d' );
					if ( 0 === $index % 7 ) { echo '<tr>'; }
					if ( $date < $first_day || $date > $last_day ) :
						?>
						<td class="bo-calendar-outside">
							<a class="bo-manager-calendar-day" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $day->format( 'Y-m' ), 'day' => $date ) ) ); ?>">
								<time datetime="<?php echo esc_attr( $date ); ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( $day->format( 'j' ) ); ?></time>
							</a>
						</td>
						<?php
					else :
						$closed = bakery_ordering_get_closure( $date, $effective_closures );
						$affected = $summaries[ $date ]['affected'] ?? 0;
						?>
						<td data-bo-calendar-drop="<?php echo esc_attr( $date ); ?>" <?php echo $closed ? 'class="is-closed"' : ''; ?>>
							<a class="bo-manager-calendar-day" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date ) ); ?>" <?php echo $date === $selected ? 'aria-current="date"' : ''; ?>>
								<time datetime="<?php echo esc_attr( $date ); ?>" class="<?php echo $date === $today ? 'is-today' : ''; ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( $day->format( 'j' ) ); ?></time>
								<?php if ( $closed ) : ?><span class="bo-calendar-closed-label"><?php echo esc_html( 'Closed · ' . $closed['label'] ); ?></span><?php endif; ?>
								<?php $awaiting_confirmation = $summaries[ $date ]['awaiting_confirmation'] ?? 0; ?>
								<?php if ( $awaiting_confirmation ) : ?><span><?php echo esc_html( sprintf( _n( '%d order awaiting confirmation', '%d orders awaiting confirmation', $awaiting_confirmation, 'bakery-ordering' ), $awaiting_confirmation ) ); ?></span><?php endif; ?>
								<?php if ( $affected ) : ?><span><?php echo esc_html( sprintf( _n( '%d delivery affected', '%d deliveries affected', $affected, 'bakery-ordering' ), $affected ) ); ?></span><?php endif; ?>
							</a>
							<?php foreach ( $by_day[ $date ] ?? array() as $delivery ) : $preview_id = wp_unique_id( 'bo-calendar-preview-' ); $can_drag = $date >= $today && ! empty( $delivery['calendar_move_target'] ); ?>
								<div class="bo-manager-calendar-preview" data-bo-calendar-preview data-bo-delivery-key="<?php echo esc_attr( $delivery['key'] ); ?>">
									<a class="bo-manager-calendar-customer" href="<?php echo esc_url( $delivery['url'] ); ?>" aria-describedby="<?php echo esc_attr( $preview_id ); ?>" <?php if ( $can_drag ) : ?>draggable="false" data-bo-move-target="<?php echo esc_attr( wp_json_encode( $delivery['calendar_move_target'] ) ); ?>" data-bo-move-date="<?php echo esc_attr( $date ); ?>" data-bo-move-name="<?php echo esc_attr( $delivery['customer'] ); ?>"<?php endif; ?>><?php if ( $can_drag ) : ?><span class="bo-calendar-drag-grip" aria-hidden="true">⠿</span> <?php endif; ?><?php echo esc_html( $delivery['customer'] ); ?></a>
									<div class="bo-latest-order-preview" id="<?php echo esc_attr( $preview_id ); ?>" role="region" aria-label="Delivery overview" hidden>
										<span class="bo-latest-order-preview-label">Delivery overview</span>
										<span class="bo-latest-order-preview-heading"><strong><?php echo esc_html( $delivery['customer'] ); ?></strong></span>
										<span class="bo-latest-order-preview-date"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F j' ) . ' · ' . $delivery['label'] ); ?></span>
										<?php if ( $delivery['flags'] ) : ?><span class="bo-latest-order-preview-summary"><?php echo esc_html( implode( ' · ', $delivery['flags'] ) ); ?></span><?php endif; ?>
										<?php if ( $delivery['items'] ) : ?>
											<span class="bo-calendar-preview-items"><?php foreach ( $delivery['items'] as $item ) : ?>
												<span><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></span>
											<?php endforeach; ?></span>
										<?php else : ?><span class="bo-latest-order-preview-products">No item quantities available.</span><?php endif; ?>
										<div class="bo-calendar-preview-actions">
											<a class="bo-calendar-preview-view" href="<?php echo esc_url( $delivery['url'] ); ?>"><?php echo bakery_ordering_icon( 'view' ); ?> View</a>
											<button class="bo-calendar-preview-delete" type="button" disabled title="Delete action is not yet available"><?php echo bakery_ordering_icon( 'delete' ); ?> Delete</button>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</td>
						<?php
					endif;
					if ( 6 === $index % 7 ) { echo '</tr>'; }
				endfor; ?>
			</tbody>
		</table>
	</div>
</div>
	<form hidden data-bo-calendar-move-form data-today="<?php echo esc_attr( $today ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'relative' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_calendar_move' ); ?>
		<input type="hidden" name="action" value="bakery_ordering_calendar_move">
		<input type="hidden" name="source">
		<input type="hidden" name="order_id">
		<input type="hidden" name="delivery_date">
		<input type="hidden" name="new_date">
		<input type="hidden" name="customer_approved" value="1">
	</form>
