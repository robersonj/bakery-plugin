<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$first_month = substr( $today, 0, 7 );
$last_month  = substr( $horizon, 0, 7 );
$month       = bakery_ordering_customer_input( $_GET, 'month' );
if ( '' === bakery_ordering_clean_product_date( $month . '-01' ) || $month < $first_month || $month > $last_month ) {
	$month = $first_month;
}
$first_day = $month . '-01';
$first     = new DateTimeImmutable( $first_day, wp_timezone() );
$last_day  = min( $horizon, $first->modify( 'last day of this month' )->format( 'Y-m-d' ) );
$selected  = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'day' ) );
$explicit  = '' !== $selected && $selected >= $first_day && $selected <= $last_day;
$selected  = $explicit ? $selected : ( $month === $first_month ? $today : $first_day );
$display   = 'agenda' === bakery_ordering_customer_input( $_GET, 'display' ) ? 'agenda' : 'month';
$context   = array( 'return_view' => $view, 'return_day' => $selected, 'return_display' => $display );
$day_url   = static function ( $date ) use ( $display ) {
	return bakery_ordering_standing_url( 'delivery-calendar', array( 'month' => substr( $date, 0, 7 ), 'day' => $date, 'display' => $display ) ) . '#bo-standing-day-panel';
};

$deliveries_by_day = array();
$deadlines = array();
$legend    = array();
$month_rows = $month === $first_month
	? array_merge( $first_day < $today ? bakery_ordering_get_deliveries( $customer_id, $first_day, $now->modify( '-1 day' )->format( 'Y-m-d' ) ) : array(), $forecast )
	: $forecast;
foreach ( $month_rows as $row ) {
	if ( $row['date'] >= $first_day && $row['date'] <= $last_day ) {
		$deliveries_by_day[ $row['date'] ][] = $row;
		$legend[ $row['standing_order']->ID ] = $row['standing_order']->post_title;
	}
	if ( ! $row['pending'] && ! $row['skipped'] && ! $row['closure'] && $row['cutoff'] ) {
		$cutoff_day = $row['cutoff']->format( 'Y-m-d' );
		if ( $cutoff_day >= $first_day && $cutoff_day <= $last_day ) {
			$deadlines[ $cutoff_day ][ $row['date'] ] = $row['cutoff'];
		}
	}
}
$calendar_dates = array();
for ( $day = $first; $day->format( 'Y-m-d' ) <= $last_day; $day = $day->modify( '+1 day' ) ) {
	$date = $day->format( 'Y-m-d' );
	$calendar_dates[ $date ] = bakery_ordering_get_closure( $date );
}
$selected_rows     = $deliveries_by_day[ $selected ] ?? array();
$selected_closure  = $calendar_dates[ $selected ] ?? null;
$previous_month    = $first->modify( '-1 month' )->format( 'Y-m' );
$next_month        = $first->modify( '+1 month' )->format( 'Y-m' );
$offset            = (int) $first->format( 'w' );
$calendar_slots    = (int) ceil( ( $offset + (int) $first->format( 't' ) ) / 7 ) * 7;
?>
<div class="bo-standing-toolbar bo-calendar-tools">
	<div class="bo-standing-actions">
		<?php if ( $previous_month >= $first_month ) : ?><a class="bo-button" aria-label="Previous month" href="<?php echo esc_url( bakery_ordering_standing_url( $view, array( 'month' => $previous_month, 'display' => $display ) ) ); ?>">‹</a><?php else : ?><button class="bo-button" aria-label="Previous month" disabled>‹</button><?php endif; ?>
		<?php if ( $next_month <= $last_month ) : ?><a class="bo-button" aria-label="Next month" href="<?php echo esc_url( bakery_ordering_standing_url( $view, array( 'month' => $next_month, 'display' => $display ) ) ); ?>">›</a><?php else : ?><button class="bo-button" aria-label="Next month" disabled>›</button><?php endif; ?>
		<h2><?php echo esc_html( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?></h2>
		<a class="bo-button" href="<?php echo esc_url( $day_url( $today ) ); ?>">Today</a>
	</div>
	<nav class="bo-standing-segments" aria-label="Calendar display">
		<?php foreach ( array( 'month' => 'Month', 'agenda' => 'Agenda' ) as $value => $label ) : ?><a href="<?php echo esc_url( bakery_ordering_standing_url( $view, array( 'month' => $month, 'day' => $selected, 'display' => $value ) ) ); ?>" <?php echo $display === $value ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
	</nav>
</div>
<div class="bo-calendar-legend" aria-label="Calendar legend">
	<?php foreach ( $legend as $order_id => $label ) : ?><span><i class="bo-calendar-event <?php echo esc_attr( bakery_ordering_standing_tone( $order_id ) ); ?>"></i><?php echo esc_html( $label ); ?></span><?php endforeach; ?>
	<span><i class="bo-calendar-event is-pending"></i>Pending approval</span>
	<span><i class="bo-calendar-event is-closed"></i>Shop closed</span>
	<span><i class="bo-calendar-event is-adjusted">±</i>One-off adjustment</span>
	<span><?php echo bakery_ordering_icon( 'history' ); ?>Adjustment deadline</span>
</div>
<div class="bo-calendar-layout">
	<?php if ( 'month' === $display ) : ?>
		<div class="bo-calendar-scroll">
			<table class="bo-calendar-grid" aria-label="<?php echo esc_attr( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?>">
				<thead><tr><?php foreach ( array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ) as $weekday ) : ?><th scope="col"><?php echo esc_html( $weekday ); ?></th><?php endforeach; ?></tr></thead>
				<tbody>
				<?php for ( $slot = 0; $slot < $calendar_slots; ++$slot ) :
					$date = $first->modify( sprintf( '%+d days', $slot - $offset ) )->format( 'Y-m-d' );
					if ( 0 === $slot % 7 ) : ?><tr><?php endif;
					?>
					<?php if ( ! array_key_exists( $date, $calendar_dates ) ) : ?>
						<td class="is-outside"><span class="bo-calendar-day-number"><?php echo esc_html( (int) substr( $date, -2 ) ); ?></span></td>
					<?php else :
						$closure = $calendar_dates[ $date ];
						$events  = $deliveries_by_day[ $date ] ?? array();
						?>
						<td class="<?php echo esc_attr( ( $closure ? 'is-closed ' : '' ) . ( $date < $today ? 'is-past' : '' ) ); ?>">
							<a class="bo-calendar-day" href="<?php echo esc_url( $day_url( $date ) ); ?>" <?php echo $date === $selected ? 'aria-current="date"' : ''; ?>>
								<time class="bo-calendar-day-number<?php echo $date === $today ? ' is-today' : ''; ?>" datetime="<?php echo esc_attr( $date ); ?>"><span class="screen-reader-text"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( (int) substr( $date, -2 ) ); ?></time>
								<?php if ( $closure ) : ?><strong class="bo-calendar-closure"><?php echo esc_html( $closure['label'] ); ?></strong><?php endif; ?>
								<?php foreach ( $events as $row ) : ?><span class="bo-calendar-event <?php echo esc_attr( bakery_ordering_standing_tone( $row['standing_order']->ID ) . ( $row['pending'] ? ' is-pending' : '' ) . ( $row['skipped'] || $row['closure'] ? ' is-cancelled' : '' ) ); ?>" title="<?php echo esc_attr( $row['standing_order']->post_title ); ?>"><?php echo esc_html( $row['standing_order']->post_title ); ?><?php if ( $row['adjusted'] ) : ?> <b aria-label="Adjusted">±</b><?php endif; ?></span><?php endforeach; ?>
								<?php if ( isset( $deadlines[ $date ] ) ) : ?><span class="bo-calendar-deadline"><?php echo bakery_ordering_icon( 'history' ); ?> <?php echo esc_html( wp_date( 'g:i A', reset( $deadlines[ $date ] )->getTimestamp(), wp_timezone() ) ); ?></span><?php endif; ?>
							</a>
						</td>
					<?php endif; ?>
					<?php if ( 6 === $slot % 7 ) : ?></tr><?php endif; ?>
				<?php endfor; ?>
				</tbody>
			</table>
		</div>
	<?php else : ?>
		<div class="bo-card bo-calendar-agenda">
			<?php $has_entries = false; foreach ( $calendar_dates as $date => $closure ) :
				$events = $deliveries_by_day[ $date ] ?? array();
				if ( ! $closure && ! $events && empty( $deadlines[ $date ] ) ) { continue; }
				$has_entries = true;
				?>
				<a class="bo-calendar-agenda-day<?php echo $closure ? ' is-closed' : ''; ?>" href="<?php echo esc_url( $day_url( $date ) ); ?>" <?php echo $selected === $date ? 'aria-current="date"' : ''; ?>>
					<strong><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'D, M j' ) ); ?></strong>
					<span><?php if ( $closure ) : ?><b><?php echo esc_html( 'Shop closed — ' . $closure['label'] ); ?></b><?php endif; ?>
					<?php foreach ( $events as $row ) : ?><span class="bo-calendar-event <?php echo esc_attr( bakery_ordering_standing_tone( $row['standing_order']->ID ) . ( $row['pending'] ? ' is-pending' : '' ) . ( $row['skipped'] || $row['closure'] ? ' is-cancelled' : '' ) ); ?>"><?php echo esc_html( $row['standing_order']->post_title . ( $row['adjusted'] ? ' ±' : '' ) ); ?></span><?php endforeach; ?>
					<?php if ( isset( $deadlines[ $date ] ) ) : ?><small>Adjustment deadline at <?php echo esc_html( wp_date( 'g:i A', reset( $deadlines[ $date ] )->getTimestamp(), wp_timezone() ) ); ?></small><?php endif; ?></span>
				</a>
			<?php endforeach; if ( ! $has_entries ) : ?><p class="bo-standing-empty">No deliveries, deadlines, or closures this month.</p><?php endif; ?>
		</div>
	<?php endif; ?>
	<section class="bo-card bo-calendar-panel" id="bo-standing-day-panel" aria-labelledby="bo-standing-day-heading">
		<header><p>Selected day</p><h2 tabindex="-1" id="bo-standing-day-heading"><?php echo esc_html( bakery_ordering_standing_date_label( $selected, 'l, F j' ) ); ?></h2></header>
		<?php if ( $selected_closure ) : ?><p class="bo-standing-notice is-warning"><?php echo esc_html( 'Shop closed — ' . $selected_closure['label'] ); ?></p><?php endif; ?>
		<?php if ( ! $selected_rows && ! $selected_closure ) : ?><p>No deliveries scheduled.</p><?php endif; ?>
		<?php foreach ( $selected_rows as $row ) { require __DIR__ . '/delivery.php'; } ?>
		<?php foreach ( $deadlines[ $selected ] ?? array() as $delivery_date => $cutoff ) : ?>
			<p class="bo-standing-inset"><?php echo esc_html( sprintf( 'Adjustment deadline for %s deliveries at %s.', bakery_ordering_standing_date_label( $delivery_date, 'D, M j' ), wp_date( 'g:i A', $cutoff->getTimestamp(), wp_timezone() ) ) ); ?></p>
		<?php endforeach; ?>
	</section>
</div>
