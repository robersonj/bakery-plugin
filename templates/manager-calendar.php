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
	'save_failed' => 'The delivery could not be saved. Please review it before retrying.',
	'unavailable' => 'This delivery is unavailable.',
);
?>
<?php if ( isset( $move_notices[ $move_result ] ) ) : ?><p class="bo-manager-notice" role="status"><?php echo esc_html( $move_notices[ $move_result ] ); ?></p><?php endif; ?>
<header class="bo-plan-heading">
	<h2><?php echo esc_html( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?></h2>
	<nav class="bo-manager-pages" aria-label="Calendar month">
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '-1 month' )->format( 'Y-m' ) ) ) ); ?>">Previous month</a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $today ) ); ?>">Today</a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '+1 month' )->format( 'Y-m' ) ) ) ); ?>">Next month</a>
	</nav>
</header>
<div class="bo-manager-calendar-layout">
	<section class="bo-card bo-manager-calendar-panel" id="bo-manager-calendar-day" aria-labelledby="bo-manager-calendar-heading">
		<div>
			<h2 id="bo-manager-calendar-heading" tabindex="-1"><?php echo esc_html( bakery_ordering_standing_date_label( $selected, 'l, F j' ) ); ?></h2>
			<?php if ( $closure ) : ?><p class="bo-manager-notice bo-manager-error"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( 'Bakery closed · ' . $closure['label'] ); ?></p><?php endif; ?>
			<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $selected ) ) ); ?>"><?php echo bakery_ordering_icon( 'truck' ); ?> Open Production &amp; Deliveries</a>
		</div>
		<div>
			<?php if ( bakery_ordering_can_manage_standing_orders() ) { require __DIR__ . '/manager-calendar-closure.php'; } ?>
			<?php $date = $selected; require __DIR__ . '/standing-management/delivery-followups.php'; ?>
		</div>
		<div>
			<h3>Deliveries</h3>
			<?php if ( ! $groups ) : ?><p>No deliveries on this date.</p><?php endif; ?>
			<?php require __DIR__ . '/standing-management/delivery-groups.php'; ?>
		</div>
	</section>
	<div class="bo-card bo-manager-calendar-scroll">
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
							<?php foreach ( $by_day[ $date ] ?? array() as $delivery ) : $preview_id = wp_unique_id( 'bo-calendar-preview-' ); ?>
								<div class="bo-manager-calendar-preview" data-bo-calendar-preview>
									<a class="bo-manager-calendar-customer" href="<?php echo esc_url( $delivery['url'] ); ?>" aria-describedby="<?php echo esc_attr( $preview_id ); ?>" <?php if ( ! empty( $delivery['calendar_move_target'] ) ) : ?>draggable="true" data-bo-move-target="<?php echo esc_attr( wp_json_encode( $delivery['calendar_move_target'] ) ); ?>" data-bo-move-date="<?php echo esc_attr( $date ); ?>" data-bo-move-name="<?php echo esc_attr( $delivery['customer'] ); ?>"<?php endif; ?>><?php echo esc_html( $delivery['customer'] ); ?></a>
									<?php if ( ! empty( $delivery['calendar_move_target'] ) ) : ?><button type="button" class="bo-calendar-move-button" data-bo-calendar-move-button aria-label="<?php echo esc_attr( 'Move delivery for ' . $delivery['customer'] ); ?>">Move</button><?php endif; ?>
									<span class="bo-latest-order-preview" id="<?php echo esc_attr( $preview_id ); ?>" role="tooltip" hidden>
										<span class="bo-latest-order-preview-label">Delivery overview</span>
										<span class="bo-latest-order-preview-heading"><strong><?php echo esc_html( $delivery['customer'] ); ?></strong></span>
										<span class="bo-latest-order-preview-date"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F j' ) . ' · ' . $delivery['label'] ); ?></span>
										<?php if ( $delivery['flags'] ) : ?><span class="bo-latest-order-preview-summary"><?php echo esc_html( implode( ' · ', $delivery['flags'] ) ); ?></span><?php endif; ?>
										<?php if ( $delivery['items'] ) : ?>
											<span class="bo-calendar-preview-items"><?php foreach ( $delivery['items'] as $item ) : ?>
												<span><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></span>
											<?php endforeach; ?></span>
										<?php else : ?><span class="bo-latest-order-preview-products">No item quantities available.</span><?php endif; ?>
									</span>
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
<dialog class="bo-calendar-move-dialog" data-bo-calendar-move-dialog>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_calendar_move' ); ?>
		<input type="hidden" name="action" value="bakery_ordering_calendar_move">
		<input type="hidden" name="source">
		<input type="hidden" name="order_id">
		<input type="hidden" name="delivery_date">
		<h2>Move delivery</h2>
		<p data-bo-calendar-move-description></p>
		<label>New delivery date <input type="date" name="new_date" min="<?php echo esc_attr( $today ); ?>" required></label>
		<label class="bo-calendar-approval"><input type="checkbox" name="customer_approved" value="1" required> The customer approved this date change.</label>
		<p>Saving sends a confirmation to the customer’s Bakery Updates when an account is linked.</p>
		<div class="bo-form-actions"><button class="bo-button bo-primary" type="submit">Move delivery</button><button class="bo-button" type="button" data-bo-calendar-move-cancel>Cancel</button></div>
	</form>
</dialog>
