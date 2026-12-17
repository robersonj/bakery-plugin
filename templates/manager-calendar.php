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
	if ( $row['included'] ) {
		$summaries[ $date ]['customers'][ $row['customer_key'] ] = true;
		$summaries[ $date ]['dozens'] = $summaries[ $date ]['dozens'] ?? 0;
		foreach ( $row['items'] as $item ) {
			$summaries[ $date ]['dozens'] += bakery_ordering_calendar_dozen_quantity( $item );
		}
	} elseif ( $row['affected'] && bakery_ordering_is_closed( $date ) ) {
		$summaries[ $date ]['affected'] = ( $summaries[ $date ]['affected'] ?? 0 ) + 1;
	}
}
$cutoffs = bakery_ordering_calendar_cutoffs( $first, $last, $rows );
$closures = bakery_ordering_get_standing_order_closures();
$effective_closures = bakery_ordering_get_effective_closures( $first_day, $last_day );
$offset = ( (int) $first->format( 'w' ) - min( 6, max( 0, (int) get_option( 'start_of_week', 0 ) ) ) + 7 ) % 7;
$grid_start = $first->modify( '-' . $offset . ' days' );
$slots = (int) ceil( ( $offset + (int) $first->format( 't' ) ) / 7 ) * 7;
$groups = bakery_ordering_manager_plan_groups( $by_day[ $selected ] ?? array() );
$sheet = '';
$closure = bakery_ordering_get_closure( $selected, $effective_closures );
?>
<header class="bo-plan-heading">
	<h2><?php echo esc_html( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?></h2>
	<nav class="bo-manager-pages" aria-label="Calendar month">
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '-1 month' )->format( 'Y-m' ) ) ) ); ?>">Previous month</a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $today ) ); ?>">Today</a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $first->modify( '+1 month' )->format( 'Y-m' ) ) ) ); ?>">Next month</a>
	</nav>
</header>
<div class="bo-manager-calendar-layout">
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
						?><td class="bo-calendar-outside"></td><?php
					else :
						$closed = bakery_ordering_get_closure( $date, $effective_closures );
						$count = count( $summaries[ $date ]['customers'] ?? array() );
						$dozens = $summaries[ $date ]['dozens'] ?? 0;
						$affected = $summaries[ $date ]['affected'] ?? 0;
						$day_cutoffs = $cutoffs[ $date ] ?? array();
						?>
						<td<?php echo $closed ? ' class="is-closed"' : ''; ?>>
							<a class="bo-manager-calendar-day" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date ) ); ?>" <?php echo $date === $selected ? 'aria-current="date"' : ''; ?>>
								<time datetime="<?php echo esc_attr( $date ); ?>" class="<?php echo $date === $today ? 'is-today' : ''; ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( $day->format( 'j' ) ); ?></time>
								<?php if ( $closed ) : ?><span class="bo-calendar-closed-label"><?php echo esc_html( 'Closed · ' . $closed['label'] ); ?></span><?php endif; ?>
								<?php if ( $count ) : ?><span><?php echo esc_html( sprintf( _n( '%d customer', '%d customers', $count, 'bakery-ordering' ), $count ) ); ?></span>
									<?php if ( $dozens > 0 ) : ?><span><?php echo esc_html( bakery_ordering_plan_quantity( array( 'qty' => round( $dozens, 2 ), 'unit' => 'Dozen' ) ) ); ?></span><?php endif; ?>
								<?php endif; ?>
								<?php if ( $affected ) : ?><span><?php echo esc_html( sprintf( _n( '%d delivery affected', '%d deliveries affected', $affected, 'bakery-ordering' ), $affected ) ); ?></span><?php endif; ?>
								<?php if ( $day_cutoffs ) : ?>
									<span class="bo-calendar-cutoff"><span><?php echo bakery_ordering_icon( 'history' ); ?> Cutoff</span><span><?php echo esc_html( wp_date( 'g:i a', reset( $day_cutoffs )->getTimestamp(), wp_timezone() ) ); ?></span></span>
								<?php endif; ?>
							</a>
						</td>
						<?php
					endif;
					if ( 6 === $index % 7 ) { echo '</tr>'; }
				endfor; ?>
			</tbody>
		</table>
		<p class="bo-calendar-quantity-note">Dozen totals include individual items at 12 per dozen. Other units are listed with the day’s deliveries.</p>
	</div>

	<section class="bo-card bo-manager-calendar-panel" id="bo-manager-calendar-day" aria-labelledby="bo-manager-calendar-heading">
		<h2 id="bo-manager-calendar-heading" tabindex="-1"><?php echo esc_html( bakery_ordering_standing_date_label( $selected, 'l, F j' ) ); ?></h2>
		<?php if ( $closure ) : ?><p class="bo-manager-notice bo-manager-error"><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( 'Bakery closed · ' . $closure['label'] ); ?></p><?php endif; ?>
		<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $selected ) ) ); ?>"><?php echo bakery_ordering_icon( 'truck' ); ?> Open Production &amp; Deliveries</a>
		<?php if ( bakery_ordering_can_manage_standing_orders() ) { require __DIR__ . '/manager-calendar-closure.php'; } ?>
		<h3>Deliveries</h3>
		<?php if ( ! $groups ) : ?><p>No deliveries on this date.</p><?php endif; ?>
		<?php require __DIR__ . '/standing-management/delivery-groups.php'; ?>
		<?php $date = $selected; require __DIR__ . '/standing-management/delivery-followups.php'; ?>
		<?php if ( isset( $cutoffs[ $selected ] ) ) : ?>
			<h3>Cutoffs on this date</h3>
			<ul class="bo-plan-cutoffs"><?php foreach ( $cutoffs[ $selected ] as $delivery_date => $deadline ) : ?>
				<li><?php echo esc_html( wp_date( 'g:i a', $deadline->getTimestamp(), wp_timezone() ) ); ?> ·
					<a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $delivery_date ) ) ); ?>"><?php echo esc_html( bakery_ordering_standing_date_label( $delivery_date, 'D, M j' ) . ' deliveries' ); ?></a>
				</li>
			<?php endforeach; ?></ul>
		<?php endif; ?>
	</section>
</div>
