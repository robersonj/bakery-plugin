<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
$today = $now->format( 'Y-m-d' );
$window = bakery_ordering_manager_calendar_window( $_GET, $today );
$cal_view = $window['cal_view'];
$first_day = $window['first_day'];
$first = $window['first'];
$last_day = $window['last_day'];
$selected = $window['selected'];
$week_days = $window['week_days'];
$week_label = $window['week_label'];
$prev_url = $window['prev_url'];
$next_url = $window['next_url'];
$today_url = $window['today_url'];
$month_view_url = $window['month_view_url'];
$week_view_url = $window['week_view_url'];

$rows = bakery_ordering_manager_calendar_rows( $window['from'], $window['to'] );
$by_day = $summaries = array();
foreach ( $rows as $row ) {
	$date = $row['date'];
	$by_day[ $date ][] = $row;
	if ( ! $row['included'] && empty( $row['awaiting_confirmation'] ) && $row['affected'] && bakery_ordering_is_closed( $date ) ) {
		$summaries[ $date ]['affected'] = ( $summaries[ $date ]['affected'] ?? 0 ) + 1;
	}
}
$closures = bakery_ordering_get_standing_order_closures();
$effective_closures = bakery_ordering_get_effective_closures( $window['from'], $window['to'] );
$offset = (int) $first->format( 'w' );
$grid_start = $first->modify( '-' . $offset . ' days' );
$slots = (int) ceil( ( $offset + (int) $first->format( 't' ) ) / 7 ) * 7;
$sunday_orders = 0;
if ( 'week' === $cal_view ) {
	$sunday_orders = count( $by_day[ $week_days[0]['date'] ] ?? array() );
} else {
	for ( $sunday = $first->modify( '+' . ( ( 7 - $offset ) % 7 ) . ' days' ); $sunday->format( 'Y-m-d' ) <= $last_day; $sunday = $sunday->modify( '+7 days' ) ) {
		$sunday_orders += count( $by_day[ $sunday->format( 'Y-m-d' ) ] ?? array() );
	}
}
$weekly_settings = bakery_ordering_weekly_settings();
$cutoff_weekday = strtolower( trim( (string) ( $weekly_settings['cutoff_weekday'] ?? 'wednesday' ) ) );
$weekday_names = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
if ( is_numeric( $cutoff_weekday ) ) {
	$cutoff_index = (int) $cutoff_weekday;
} else {
	$cutoff_index = array_search( substr( $cutoff_weekday, 0, 3 ), array_map( static function ( $name ) { return substr( $name, 0, 3 ); }, $weekday_names ), true );
}
if ( false === $cutoff_index || $cutoff_index < 0 || $cutoff_index > 6 ) {
	$cutoff_index = 3;
}
$cutoff_time = (string) ( $weekly_settings['cutoff_time'] ?? '14:00' );
$cutoff_timestamp = strtotime( '1970-01-01 ' . $cutoff_time . ' UTC' );
$cutoff_label = gmdate( 'i', false === $cutoff_timestamp ? 50400 : $cutoff_timestamp ) === '00' ? gmdate( 'g A', false === $cutoff_timestamp ? 50400 : $cutoff_timestamp ) : gmdate( 'g:i A', $cutoff_timestamp );
$attention_count = 0;
foreach ( $rows as $row ) {
	if ( in_array( $row['calendar_status'] ?? '', array( 'needs_attention', 'closure_conflict' ), true ) ) {
		++$attention_count;
	}
}
$sheet = '';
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
$calendar_order_ref = static function ( $delivery, $date ) {
	$closure_target = $delivery['closure_target'] ?? array();
	$move_target = $delivery['calendar_move_target'] ?? array();
	$key = explode( ':', (string) ( $delivery['key'] ?? '' ) );
	$source = $closure_target['source'] ?? $move_target['source'] ?? $key[0] ?? '';
	$source = in_array( $source, array( 'order', 'wc', 'woocommerce' ), true ) ? 'woocommerce' : $source;
	$id = absint( $closure_target['order_id'] ?? $move_target['order_id'] ?? $delivery['order_id'] ?? $delivery['standing_id'] ?? ( $key[1] ?? 0 ) );
	$status = $delivery['calendar_status'] ?? 'confirmed';
	$labels = array( 'confirmed' => 'Confirmed', 'needs_attention' => 'Needs attention', 'flagged' => 'Flagged', 'closure_conflict' => 'Closure conflict', 'past' => 'Past' );
	$tone = 'closure_conflict' === $status ? 'danger' : ( in_array( $status, array( 'needs_attention', 'flagged' ), true ) ? 'warning' : 'ok' );
	if ( ! $id || ! in_array( $source, array( 'weekly', 'standing', 'woocommerce' ), true ) ) {
		return array();
	}
	return array(
		'source' => $source, 'id' => $id, 'date' => $date,
		'number' => preg_match( '/#(.+)$/', (string) ( $delivery['calendar_order_label'] ?? '' ), $number_match ) ? $number_match[1] : $id,
		'label' => $delivery['label'] ?? ( 'Order #' . $id ),
		'date-label' => bakery_ordering_standing_date_label( $date, 'D, M j' ),
		'status' => $delivery['status_label'] ?? ( $labels[ $status ] ?? ucfirst( str_replace( '_', ' ', $status ) ) ),
		'tone' => $tone, 'summary' => $delivery['qty_summary'] ?? '',
	);
};
// Render a WooCommerce confirmation only for today's or future unconfirmed orders.
$calendar_wc_confirm = static function ( $delivery, $date, $preview ) use ( $today ) {
	$target = $delivery['closure_target'] ?? array();
	if ( ! bakery_ordering_can_manage_orders() || $date < $today || empty( $delivery['is_unconfirmed'] )
		|| 'new' !== ( $delivery['order_fulfillment'] ?? '' ) || ! empty( $delivery['delivery_canceled'] )
		|| 'woocommerce' !== ( $target['source'] ?? '' ) || empty( $target['order_id'] ) ) {
		return;
	}
	$target = array( 'source' => 'woocommerce', 'order_id' => (int) $target['order_id'] );
	if ( $preview ) {
		echo '<button type="button" class="bo-calendar-preview-approve" data-bo-preview-approve>Confirm</button>';
	} else {
		echo '<button type="button" class="bo-day-primary" data-bo-day-confirm>Confirm</button>';
	}
	$fields = $target + array(
		'action'           => 'bakery_ordering_manager_fulfillment',
		'calendar_confirm' => '1',
		'calendar_date'    => $date,
		'before'           => 'new',
		'after'            => 'confirmed',
		'_wpnonce'         => wp_create_nonce( bakery_ordering_manager_calendar_confirmation_nonce( $target, $date ) ),
	);
	echo '<span data-bo-approval-fields hidden>';
	foreach ( $fields as $name => $value ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
	}
	echo '</span>';
};
// Keep calendar approvals identical to the weekly queue's revision-bound action.
$calendar_approval_fields = static function ( $id ) {
	$status = get_post_meta( $id, '_bo_status', true );
	$revision = bakery_ordering_weekly_revision( $id );
	$fields = array(
		'action' => 'bakery_ordering_weekly_manager_confirm',
		'weekly_id' => $id, 'expected_status' => $status, 'revision' => $revision,
		'_wpnonce' => wp_create_nonce( 'bakery_ordering_weekly_manager_confirm_' . $id . '_' . $status . '_' . $revision ),
	);
	echo '<span data-bo-approval-fields hidden>';
	foreach ( $fields as $name => $value ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
	}
	echo '</span>';
};
$calendar_edit_payload = static function ( $delivery, $date, $ref ) {
	if ( ! $ref ) {
		return array();
	}
	$items = array();
	if ( 'woocommerce' === $ref['source'] && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( $ref['id'] );
		if ( $order ) {
			foreach ( $order->get_items() as $line_id => $line ) {
				$catalog_id = bakery_ordering_manager_item_catalog_id( $line );
				$items[] = array(
					'key' => 'item:' . $line_id, 'name' => $line->get_name(), 'quantity' => $line->get_quantity(),
					'unit' => $catalog_id ? bakery_ordering_issue_catalog_unit( $catalog_id ) : 'Each',
				);
			}
		}
	} else {
		foreach ( $delivery['items'] ?? array() as $item ) {
			$catalog_id = absint( $item['catalog_id'] ?? 0 );
			if ( $catalog_id ) {
				$items[] = array(
					'key' => 'bakery:' . $catalog_id, 'name' => $item['name'], 'quantity' => $item['qty'], 'unit' => $item['unit'] ?? 'Each',
				);
			}
		}
	}
	return array(
		'source' => $ref['source'], 'order_id' => $ref['id'], 'delivery_date' => $date,
		'customer' => $delivery['customer'], 'label' => $ref['label'],
		'edited_by_customer' => ! empty( $delivery['edited_by_customer'] ), 'items' => $items,
	);
};
?>
<div role="status" aria-live="polite"><p class="bo-manager-notice bo-calendar-move-status" data-bo-calendar-move-status><?php echo esc_html( $move_notices[ $move_result ] ?? '' ); ?></p></div>
<p class="bo-calendar-drag-help">Drag a chip to an open date to save the delivery change and notify the customer.</p>
<div class="bo-manager-calendar-layout" data-selected-day="<?php echo esc_attr( $selected ); ?>">
	<div class="bo-card bo-manager-calendar-scroll">
		<header class="bo-plan-heading">
			<h2 class="bo-calendar-range-heading"><?php echo esc_html( 'week' === $cal_view ? $week_label : bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?></h2>
			<div class="bo-calendar-toolbar">
				<nav class="bo-calendar-month-nav" aria-label="Calendar navigation">
					<a class="bo-calendar-month-arrow is-previous" aria-label="Previous <?php echo esc_attr( $cal_view ); ?>" href="<?php echo esc_url( $prev_url ); ?>"><?php echo bakery_ordering_icon( 'chevron' ); ?></a>
					<a class="bo-calendar-today" href="<?php echo esc_url( $today_url ); ?>">Today</a>
					<a class="bo-calendar-month-arrow" aria-label="Next <?php echo esc_attr( $cal_view ); ?>" href="<?php echo esc_url( $next_url ); ?>"><?php echo bakery_ordering_icon( 'chevron' ); ?></a>
				</nav>
				<nav class="bo-calendar-view-toggle" aria-label="Calendar view">
					<a href="<?php echo esc_url( $month_view_url ); ?>" <?php echo 'month' === $cal_view ? 'aria-current="page"' : ''; ?>>Month</a>
					<a href="<?php echo esc_url( $week_view_url ); ?>" <?php echo 'week' === $cal_view ? 'aria-current="page"' : ''; ?>>Week</a>
				</nav>
				<button type="button" class="bo-calendar-sunday-toggle" aria-pressed="false" data-sunday-orders="<?php echo esc_attr( $sunday_orders ); ?>">Hide Sun</button>
			</div>
		</header>
		<div class="bo-calendar-filters" role="group" aria-label="Filter calendar orders">
			<?php foreach ( array( 'all' => 'All', 'attention' => 'Needs attention', 'weekly' => 'Weekly', 'standing' => 'Standing' ) as $filter => $label ) : ?>
				<button type="button" data-bo-calendar-filter="<?php echo esc_attr( $filter ); ?>" aria-pressed="<?php echo 'all' === $filter ? 'true' : 'false'; ?>"><?php echo esc_html( $label . ( 'attention' === $filter && $attention_count ? ' (' . $attention_count . ')' : '' ) ); ?></button>
			<?php endforeach; ?>
		</div>
		<div class="bo-calendar-filter-empty" data-bo-calendar-filter-empty hidden><span aria-live="polite"></span> <button type="button" data-bo-calendar-show-all>Show All</button></div>
		<?php if ( 'week' === $cal_view ) : ?>
		<div class="bo-calendar-week-grid">
		<?php else : ?>
		<table class="bo-manager-calendar-grid" aria-label="<?php echo esc_attr( bakery_ordering_standing_date_label( $first_day, 'F Y' ) ); ?>">
			<thead><tr><?php for ( $index = 0; $index < 7; ++$index ) : ?>
				<?php $header_day = $grid_start->modify( '+' . $index . ' days' ); ?>
				<th scope="col" data-weekday="<?php echo esc_attr( $header_day->format( 'w' ) ); ?>"><?php echo esc_html( wp_date( 'D', $header_day->getTimestamp(), wp_timezone() ) ); ?><?php if ( (int) $header_day->format( 'w' ) === $cutoff_index ) : ?><span class="bo-calendar-cutoff"><?php echo esc_html( ' · ' . $cutoff_label . ' cutoff' ); ?></span><?php endif; ?></th>
			<?php endfor; ?></tr></thead>
			<tbody>
			<?php endif; ?>
			<?php for ( $index = 0; $index < ( 'week' === $cal_view ? 7 : $slots ); ++$index ) :
					$day = 'week' === $cal_view ? $week_days[ $index ]['day'] : $grid_start->modify( '+' . $index . ' days' );
					$date = $day->format( 'Y-m-d' );
					if ( 'month' === $cal_view && 0 === $index % 7 ) { echo '<tr>'; }
					if ( 'month' === $cal_view && ( $date < $first_day || $date > $last_day ) ) :
						?>
						<td class="bo-calendar-outside" data-weekday="<?php echo esc_attr( $day->format( 'w' ) ); ?>">
							<a class="bo-manager-calendar-day" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-calendar', array( 'month' => $day->format( 'Y-m' ), 'day' => $date ) ) ); ?>">
								<time datetime="<?php echo esc_attr( $date ); ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( $day->format( 'j' ) ); ?></time>
							</a>
						</td>
						<?php
					else :
						$closed = bakery_ordering_get_closure( $date, $effective_closures );
						$affected = $summaries[ $date ]['affected'] ?? 0;
						?>
						<?php if ( 'week' === $cal_view ) :
							$deliveries = $by_day[ $date ] ?? array();
							$week_quantity = 0;
							foreach ( $deliveries as $delivery ) {
								foreach ( $delivery['items'] as $item ) {
									$week_quantity += $item['qty'];
								}
							}
						?>
							<?php $weekday_num = $day->format( 'w' ); ?>
							<section class="bo-calendar-week-day <?php echo $closed ? 'is-closed' : ''; ?>" data-weekday="<?php echo esc_attr( $weekday_num ); ?>" data-bo-calendar-drop="<?php echo esc_attr( $date ); ?>">
								<header class="bo-calendar-week-day-header">
									<a class="bo-manager-calendar-day <?php echo $date === $today ? 'is-today' : ''; ?>" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date, array( 'cal_view' => 'week', 'week' => $date ) ) ); ?>">
										<time datetime="<?php echo esc_attr( $date ); ?>"><?php echo esc_html( wp_date( 'D j', $day->getTimestamp() ) ); ?></time>
									</a>
									<span class="bo-calendar-week-total"><?php echo esc_html( sprintf( _n( '%d order', '%d orders', count( $deliveries ), 'bakery-ordering' ), count( $deliveries ) ) . ' · ' . number_format_i18n( $week_quantity ) . ' qty' ); ?></span>
								</header>
						<?php else : ?>
							<td data-weekday="<?php echo esc_attr( $day->format( 'w' ) ); ?>" data-bo-calendar-drop="<?php echo esc_attr( $date ); ?>" <?php echo $closed ? 'class="is-closed"' : ''; ?>>
						<?php endif; ?>
						<?php if ( 'month' === $cal_view ) : ?>
							<a class="bo-manager-calendar-day" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date ) ); ?>" <?php echo $date === $selected ? 'aria-current="date"' : ''; ?>>
								<time datetime="<?php echo esc_attr( $date ); ?>" class="<?php echo $date === $today ? 'is-today' : ''; ?>"><span class="bo-plan-sr"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F' ) . ' ' ); ?></span><?php echo esc_html( $day->format( 'j' ) ); ?></time>
								<?php if ( $closed ) : ?><span class="bo-calendar-closed-label"><?php echo esc_html( 'Closed · ' . $closed['label'] ); ?></span><?php endif; ?>
								<?php if ( $affected ) : ?><span><?php echo esc_html( sprintf( _n( '%d delivery affected', '%d deliveries affected', $affected, 'bakery-ordering' ), $affected ) ); ?></span><?php endif; ?>
							</a>
						<?php endif; ?>
							<?php if ( 'week' === $cal_view ) : ?><div class="bo-calendar-week-orders"><?php endif; ?>
						<?php $day_chip_count = 0; foreach ( $by_day[ $date ] ?? array() as $delivery ) : $preview_id = wp_unique_id( 'bo-calendar-preview-' ); $can_drag = $date >= $today && ! empty( $delivery['calendar_move_target'] ); $status = $delivery['calendar_status'] ?? 'confirmed'; ?>
							<?php
							$card_source = $delivery['calendar_source'] ?? 'order';
							$card_type_class = 'weekly' === $card_source ? 'is-type-weekly' : ( 'standing' === $card_source ? 'is-type-standing' : 'is-type-one-off' );
							$card_type_label = 'weekly' === $card_source ? 'Weekly' : ( 'standing' === $card_source ? 'Standing' : 'One-off' );
							?>
							<div class="bo-manager-calendar-preview <?php echo esc_attr( $card_type_class ); ?> <?php echo 'week' === $cal_view ? 'bo-calendar-week-card' : ''; ?>" data-bo-calendar-preview <?php echo empty( $delivery['is_unconfirmed'] ) ? '' : 'data-bo-unconfirmed'; ?> data-bo-status="<?php echo esc_attr( $status ); ?>" data-bo-source="<?php echo esc_attr( $card_source ); ?>" data-bo-delivery-key="<?php echo esc_attr( $delivery['key'] ); ?>" <?php echo 'month' === $cal_view && $day_chip_count >= 3 ? 'hidden' : ''; $day_chip_count++; ?>>
									<a class="bo-manager-calendar-customer" href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date, array( 'cal_view' => $cal_view, 'week' => $date ) ) ); ?>" aria-describedby="<?php echo esc_attr( $preview_id ); ?>" <?php if ( $can_drag ) : ?>draggable="false" data-bo-move-target="<?php echo esc_attr( wp_json_encode( $delivery['calendar_move_target'] ) ); ?>" data-bo-move-date="<?php echo esc_attr( $date ); ?>" data-bo-move-name="<?php echo esc_attr( $delivery['customer'] ); ?>"<?php endif; ?>><?php if ( 'week' === $cal_view ) : ?>
										<?php
										$card_ref = $calendar_order_ref( $delivery, $date );
										$card_number = $card_ref['number'] ?? '';
										?>
										<span class="bo-calendar-week-card-name"><?php echo esc_html( $delivery['customer'] ); ?></span>
										<span class="bo-calendar-week-card-heading">
											<?php if ( '' !== (string) $card_number ) : ?><span class="bo-calendar-week-card-number"><?php echo esc_html( '#' . $card_number ); ?></span><?php endif; ?>
											<span class="bo-calendar-week-card-type bo-calendar-order-type <?php echo esc_attr( $card_type_class ); ?>"><?php echo esc_html( $card_type_label ); ?></span>
										</span>
										<span class="bo-calendar-week-card-pills">
											<span class="bo-calendar-week-card-status bo-day-status" data-bo-status="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $delivery['status_label'] ?? ( array( 'confirmed' => 'Confirmed', 'needs_attention' => 'Needs attention', 'closure_conflict' => 'Closure conflict', 'past' => 'Past' )[ $status ] ?? $status ) ); ?></span>
											<?php if ( ! empty( $delivery['edited_by_customer'] ) ) : ?><span class="bo-calendar-customer-edited-badge">Customer edited</span><?php endif; ?>
										</span>
										<span class="bo-calendar-week-card-meta">
											<?php
											$item_count = count( $delivery['items'] );
											$qty = 0;
											foreach ( $delivery['items'] as $item ) { $qty += $item['qty']; }
											echo esc_html( sprintf( _n( '%d item', '%d items', $item_count, 'bakery-ordering' ), $item_count ) . ' - ' . number_format_i18n( $qty ) . ' qty' );
											?>
										</span>
									<?php else : ?>
										<?php if ( 'needs_attention' === $status ) : ?><span aria-label="Needs attention">●</span> <?php elseif ( 'closure_conflict' === $status ) : ?><span aria-label="Closure conflict">⚠</span> <?php endif; ?><?php if ( $can_drag ) : ?><span class="bo-calendar-drag-grip" aria-hidden="true">⠿</span> <?php endif; ?><?php if ( ! empty( $delivery['edited_by_customer'] ) ) : ?><span class="bo-calendar-customer-edited-badge is-compact" aria-label="Customer edited" title="Customer edited">●</span> <?php endif; ?><span class="bo-calendar-month-customer"><?php echo esc_html( $delivery['customer'] ); ?></span><span class="bo-calendar-order-type <?php echo esc_attr( $card_type_class ); ?>"><?php echo esc_html( $card_type_label ); ?></span><?php endif; ?></a>
									<div class="bo-latest-order-preview" id="<?php echo esc_attr( $preview_id ); ?>" role="region" aria-label="Delivery overview" hidden>
										<?php $order_ref = $calendar_order_ref( $delivery, $date ); ?>
							<div class="bo-calendar-preview-heading">
								<span class="bo-latest-order-preview-label">Delivery overview</span>
								<?php if ( $order_ref ) : ?>
									<button type="button" class="bo-calendar-duplicate-trigger" title="Duplicate order" aria-label="Duplicate order"
										data-duplicate-order="<?php echo esc_attr( wp_json_encode( array(
											'source' => $order_ref['source'], 'orderId' => $order_ref['id'], 'sourceDate' => $date,
											'customerId' => (int) ( $delivery['customer_id'] ?? 0 ), 'customerName' => $delivery['customer'],
											'orderNumber' => $order_ref['number'], 'itemSummary' => $order_ref['summary'],
											'weekdays' => 'standing' === $order_ref['source'] ? bakery_ordering_clean_weekdays( get_post_meta( $order_ref['id'], '_bo_weekdays', true ) ) : array(),
											'label' => 'standing' === $order_ref['source'] ? get_the_title( $order_ref['id'] ) : $delivery['label'],
										) ) ); ?>"><?php echo bakery_ordering_icon( 'duplicate' ); ?></button>
								<?php endif; ?>
							</div>
										<span class="bo-latest-order-preview-heading"><strong><?php echo esc_html( $delivery['customer'] ); ?></strong></span>
										<span class="bo-latest-order-preview-date"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, F j' ) . ' · ' . $delivery['label'] ); ?></span>
										<?php
										$preview_flags = $delivery['flags'];
										$number_label = $delivery['calendar_order_label'] ?? '';
										if ( $number_label && ! in_array( $number_label, $preview_flags, true ) ) {
											$preview_flags[] = $number_label;
										}
										?>
										<?php if ( $preview_flags ) : ?><span class="bo-latest-order-preview-summary"><?php echo esc_html( implode( ' · ', $preview_flags ) ); ?></span><?php endif; ?>
										<?php if ( $delivery['items'] ) : ?>
											<span class="bo-calendar-preview-items"><?php foreach ( $delivery['items'] as $item ) : ?>
												<span><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></span>
											<?php endforeach; ?></span>
										<?php else : ?><span class="bo-latest-order-preview-products">No item quantities available.</span><?php endif; ?>
										<?php
										$preview_target = $delivery['calendar_move_target'] ?? array();
										$preview_key = explode( ':', (string) ( $delivery['key'] ?? '' ) );
										$preview_order_id = (int) ( $preview_target['order_id'] ?? $delivery['order_id'] ?? $delivery['standing_id'] ?? ( $preview_key[1] ?? 0 ) );
										$preview_source = $preview_target['source'] ?? $delivery['calendar_source'] ?? 'order';
										$customer_id = (int) ( $delivery['customer_id'] ?? 0 );
										$customer_name = $delivery['customer'];
										$order_ref = $calendar_order_ref( $delivery, $date );
										?>
										<div class="bo-calendar-preview-actions">
											<a class="bo-calendar-preview-view" href="<?php echo esc_url( $delivery['url'] ); ?>"><?php echo bakery_ordering_icon( 'view' ); ?> View</a>
											<?php if ( $preview_order_id && $date >= $today ) : ?><button type="button" class="bo-calendar-preview-skip" data-bo-preview-skip data-bo-order-id="<?php echo esc_attr( $preview_order_id ); ?>" data-bo-source="<?php echo esc_attr( $preview_source ); ?>" data-bo-date="<?php echo esc_attr( $date ); ?>" aria-expanded="false">Skip / Cancel</button><?php endif; ?>
											<?php if ( $customer_id > 0 ) : ?>
												<button type="button" class="bo-calendar-preview-message" data-bo-open-chat data-bo-customer-id="<?php echo esc_attr( $customer_id ); ?>" data-bo-customer-name="<?php echo esc_attr( $customer_name ); ?>" data-bo-fallback-url="<?php echo esc_url( $delivery['message_url'] ?? '' ); ?>"<?php foreach ( $order_ref as $key => $value ) { printf( ' data-bo-order-%s="%s"', esc_attr( $key ), esc_attr( $value ) ); } ?>>Message Customer</button>
											<?php endif; ?>
									<?php if ( ! empty( $delivery['awaiting_confirmation'] ) && 'weekly' === ( $order_ref['source'] ?? '' ) ) : ?>
										<button type="button" class="bo-calendar-preview-approve" data-bo-preview-approve>Confirm</button>
										<?php $calendar_approval_fields( $order_ref['id'] ); ?>
									<?php endif; ?>
									<?php $calendar_wc_confirm( $delivery, $date, true ); ?>
										</div>
										<p data-bo-preview-approval-status role="status"></p>
							<?php if ( $preview_order_id && $date >= $today ) : ?>
											<div class="bo-calendar-preview-confirm" data-bo-preview-confirm hidden>
												<p><?php echo esc_html( 'Skip ' . bakery_ordering_standing_date_label( $date, 'l, M j' ) . ' delivery for ' . $delivery['customer'] . '? Only this date will be skipped.' ); ?></p>
												<div class="bo-calendar-preview-actions">
													<button type="button" data-bo-preview-keep>Keep Delivery</button>
													<button type="button" class="bo-calendar-preview-skip" data-bo-preview-yes>Yes, Skip Delivery</button>
												</div>
												<input type="hidden" name="_bo_preview_skip_nonce" value="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_calendar_skip_delivery' ) ); ?>">
												<p data-bo-preview-error role="status"></p>
											</div>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
							<?php if ( 'week' === $cal_view ) : ?>
								</div>
								<?php if ( $closed ) : ?><div class="bo-calendar-week-closures"><span class="bo-calendar-closed-label"><?php echo esc_html( 'Closed · ' . $closed['label'] ); ?></span></div><?php endif; ?>
							<?php endif; ?>
							<?php if ( 'month' === $cal_view && $day_chip_count > 3 ) : ?><button type="button" class="bo-calendar-more" data-bo-open-day="<?php echo esc_attr( $date ); ?>" aria-expanded="false"><?php echo esc_html( '+' . ( $day_chip_count - 3 ) . ' more' ); ?></button><?php endif; ?>
							<?php
							$deliveries = $by_day[ $date ] ?? array();
							$quantity_totals = array();
							foreach ( $deliveries as $delivery ) {
								if ( preg_match( '/^([\d.]+)\s*(.*)$/', (string) ( $delivery['qty_summary'] ?? '' ), $quantity_match ) ) {
									$unit = trim( $quantity_match[2] );
									$quantity_totals[ $unit ] = ( $quantity_totals[ $unit ] ?? 0 ) + (float) $quantity_match[1];
								}
							}
							$quantity_labels = array();
							foreach ( $quantity_totals as $unit => $total ) {
								$quantity_labels[] = $total . ( $unit ? ' ' . $unit : '' );
							}
							?>
							<template data-bo-day-content="<?php echo esc_attr( $date ); ?>">
								<header class="bo-day-dialog-header">
									<div class="bo-day-dialog-title">
										<h2 id="bo-day-dialog-heading"><?php echo esc_html( bakery_ordering_standing_date_label( $date, 'l, M j' ) ); ?></h2>
										<?php if ( $closed ) : ?><span class="bo-day-closure"><?php echo esc_html( 'Closed · ' . $closed['label'] ); ?></span><?php endif; ?>
										<button type="button" class="bo-day-dialog-close" data-bo-day-close aria-label="Close day">×</button>
									</div>
									<p class="bo-day-rollup"><?php echo esc_html( sprintf( _n( '%d order', '%d orders', count( $deliveries ), 'bakery-ordering' ), count( $deliveries ) ) . ( $quantity_labels ? ' · ' . implode( ' + ', $quantity_labels ) : '' ) ); ?></p>
									<div class="bo-day-quick-actions">
										<a href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $date ) ) ); ?>">Open Production &amp; Deliveries</a>
										<a href="<?php echo esc_url( bakery_ordering_packing_pdf_url( $date ) ); ?>" target="_blank" rel="noopener">Print Packing Sheet</a>
										<?php if ( bakery_ordering_can_manage_standing_orders() ) : ?><a href="<?php echo esc_url( bakery_ordering_manager_calendar_url( $date, array( 'manage_closure' => '1' ) ) ); ?>"><?php echo $closed ? 'Edit / Remove Closure' : 'Add Closure'; ?></a><?php endif; ?>
									</div>
									<?php if ( bakery_ordering_can_manage_standing_orders() && $date === $selected && (
										bakery_ordering_customer_input( $_GET, 'manage_closure' ) ||
										bakery_ordering_customer_input( $_GET, 'closure_task' ) ||
										bakery_ordering_customer_input( $_GET, 'closure_result' ) ||
										bakery_ordering_customer_input( $_GET, 'confirmation' )
									) ) : ?>
										<section class="bo-calendar-closure-task">
											<?php require __DIR__ . '/manager-calendar-closure.php'; ?>
										</section>
									<?php endif; ?>
									<?php if ( count( $deliveries ) >= 3 ) : ?><button type="button" class="bo-day-expand-all" data-bo-day-expand>Expand all</button><?php endif; ?>
								</header>
								<div class="bo-day-card-list">
									<?php if ( ! $deliveries ) : ?><p>No deliveries for this day.</p><?php endif; ?>
									<?php foreach ( $deliveries as $delivery ) :
										$status = $delivery['calendar_status'] ?? 'confirmed';
										$status_labels = array( 'confirmed' => 'Confirmed', 'needs_attention' => 'Needs attention', 'closure_conflict' => 'Closure conflict', 'past' => 'Past' );
										$target = $delivery['calendar_move_target'] ?? array();
										$source = $delivery['calendar_source'] ?? 'order';
										$key_parts = explode( ':', (string) ( $delivery['key'] ?? '' ) );
										$order_id = (int) ( $target['order_id'] ?? $delivery['order_id'] ?? $delivery['standing_id'] ?? ( $key_parts[1] ?? 0 ) );
										$order_ref = $calendar_order_ref( $delivery, $date );
										$edit_payload = $calendar_edit_payload( $delivery, $date, $order_ref );
										$pending = ! empty( $delivery['awaiting_confirmation'] );
										$late = ! empty( $delivery['late_request'] ) || ! empty( $delivery['is_late'] ) || ! empty( $delivery['is_late_request'] ) || false !== stripos( implode( ' ', $delivery['flags'] ?? array() ) . ' ' . ( $delivery['label'] ?? '' ), 'late' );
										$weekday_items = array();
										foreach ( $delivery['items'] ?? array() as $item ) {
											$product_id = (int) ( $item['product_id'] ?? $item['id'] ?? 0 );
											$days = $product_id ? get_post_meta( $product_id, '_bo_available_weekdays', true ) : array();
											if ( is_string( $days ) && '' !== $days ) {
												$days = array_map( 'trim', explode( ',', $days ) );
											}
											if ( is_array( $days ) ) {
												$days = array_keys( $days ) === array_keys( array_values( $days ) ) ? $days : array_keys( array_filter( $days ) );
											}
											if ( is_array( $days ) && $days ) {
												$weekday_items[] = array( 'name' => $item['name'], 'days' => array_values( $days ) );
											}
										}
									?>
										<details class="bo-day-card" data-bo-day-key="<?php echo esc_attr( $delivery['key'] ); ?>" <?php echo empty( $delivery['is_unconfirmed'] ) ? '' : 'data-bo-unconfirmed'; ?> data-bo-day-order="<?php echo esc_attr( $order_id ); ?>" data-bo-day-source="<?php echo esc_attr( $target['source'] ?? $source ); ?>" data-bo-day-date="<?php echo esc_attr( $date ); ?>" data-bo-day-customer="<?php echo esc_attr( $delivery['customer'] ); ?>" data-bo-day-date-label="<?php echo esc_attr( bakery_ordering_standing_date_label( $date, 'l, M j' ) ); ?>" data-bo-weekday-items="<?php echo esc_attr( wp_json_encode( $weekday_items ) ); ?>" <?php echo count( $deliveries ) < 3 ? 'open' : ''; ?>>
										<summary><span class="bo-day-chevron" aria-hidden="true"></span><strong><?php echo esc_html( $delivery['customer'] ); ?></strong><span class="bo-day-status" data-bo-status="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ( $delivery['status_label'] ?? ( $status_labels[ $status ] ?? $status ) ) . ( ! empty( $delivery['calendar_order_label'] ) ? ' · ' . $delivery['calendar_order_label'] : '' ) ); ?></span><?php if ( ! empty( $delivery['edited_by_customer'] ) ) : ?><span class="bo-calendar-customer-edited-badge">Customer edited</span><?php endif; ?><span class="bo-day-quantity"><?php echo esc_html( $delivery['qty_summary'] ?? '' ); ?></span></summary>
											<div class="bo-day-card-body">
												<?php if ( ! empty( $delivery['items'] ) ) : ?><ul><?php foreach ( $delivery['items'] as $item ) : ?><li><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></li><?php endforeach; ?></ul><?php else : ?><p>No item quantities available.</p><?php endif; ?>
												<?php if ( ! empty( $delivery['flags'] ) ) : ?><p><?php echo esc_html( implode( ' · ', $delivery['flags'] ) ); ?></p><?php endif; ?>
												<div class="bo-day-card-actions">
													<div class="bo-calendar-card-actions-primary">
														<a href="<?php echo esc_url( $delivery['url'] ); ?>">View</a>
														<?php if ( $edit_payload ) : ?><button type="button" class="bo-calendar-edit-trigger" data-edit-order="<?php echo esc_attr( wp_json_encode( $edit_payload ) ); ?>">Edit</button><?php endif; ?>
														<?php if ( ! empty( $delivery['message_url'] ) ) : ?>
															<a href="<?php echo esc_url( $delivery['message_url'] ); ?>" <?php if ( (int) ( $delivery['customer_id'] ?? 0 ) > 0 ) : ?>data-bo-open-chat data-bo-customer-id="<?php echo esc_attr( $delivery['customer_id'] ); ?>" data-bo-customer-name="<?php echo esc_attr( $delivery['customer'] ); ?>"<?php foreach ( $order_ref as $key => $value ) { printf( ' data-bo-order-%s="%s"', esc_attr( $key ), esc_attr( $value ) ); } ?><?php endif; ?>>Send Message</a>
														<?php endif; ?>
														<?php if ( $pending && 'weekly' === $source && $order_id ) : ?>
															<button type="button" class="bo-day-primary" data-bo-day-confirm><?php echo $late ? 'Approve &amp; Confirm (+fee)' : 'Confirm'; ?></button>
															<?php $calendar_approval_fields( $order_id ); ?>
														<?php elseif ( $pending && 'standing' === $source && $order_id ) : ?>
															<a class="bo-day-primary" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'approvals', array( 'standing_id' => $order_id ) ) . '#review-' . $order_id ); ?>">Review standing approval</a>
														<?php endif; ?>
									<?php $calendar_wc_confirm( $delivery, $date, false ); ?>
													</div>
													<div class="bo-calendar-card-actions-secondary">
														<?php if ( $target && $date >= $today ) : ?>
															<form class="bo-day-change-date" data-bo-date-form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'relative' ) ); ?>" data-bo-day-date="<?php echo esc_attr( $date ); ?>" data-bo-day-customer="<?php echo esc_attr( $delivery['customer'] ); ?>" data-bo-weekday-items="<?php echo esc_attr( wp_json_encode( $weekday_items ) ); ?>">
																<input type="hidden" name="action" value="bakery_ordering_calendar_move">
																<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_calendar_move' ) ); ?>">
																<input type="hidden" name="source" value="<?php echo esc_attr( $target['source'] ); ?>">
																<input type="hidden" name="order_id" value="<?php echo esc_attr( $target['order_id'] ); ?>">
																<input type="hidden" name="from_date" value="<?php echo esc_attr( $date ); ?>">
																<input type="hidden" name="to_date" value="" data-bo-day-new-date>
																<button type="button" data-bo-date-picker aria-expanded="false" aria-haspopup="dialog">Change Date</button>
																<button type="submit" data-bo-day-move-confirm hidden>Move</button>
																<p class="bo-day-warning" data-bo-day-warning role="status" hidden></p>
																<p data-bo-day-action-status role="status" aria-live="polite" hidden></p>
															</form>
														<?php endif; ?>
														<?php if ( $order_id && $date >= $today ) : ?><button type="button" class="bo-day-danger" data-bo-day-skip aria-expanded="false">Skip / Cancel</button><?php endif; ?>
													</div>
												</div>
												<?php if ( $order_id && $date >= $today ) : ?>
													<div class="bo-day-inline-panel bo-day-skip-panel" data-bo-day-skip-panel hidden>
														<p><?php echo esc_html( 'Skip ' . bakery_ordering_standing_date_label( $date, 'l, M j' ) . ' delivery for ' . $delivery['customer'] . '? Only this date will be skipped.' ); ?></p>
														<div class="bo-day-quick-actions"><button type="button" data-bo-day-panel-cancel>Keep Delivery</button><button type="button" class="bo-day-danger" data-bo-day-skip-confirm>Yes, Skip Delivery</button></div>
														<?php wp_nonce_field( 'bakery_ordering_calendar_skip_delivery', '_bo_skip_nonce', false ); ?>
													</div>
												<?php endif; ?>
												<p class="bo-day-action-status" data-bo-day-action-status role="status" aria-live="polite"></p>
											</div>
										</details>
									<?php endforeach; ?>
								</div>
							</template>
						<?php echo 'week' === $cal_view ? '</section>' : '</td>'; ?>
						<?php
					endif;
					if ( 'month' === $cal_view && 6 === $index % 7 ) { echo '</tr>'; }
				endfor; ?>
			<?php if ( 'week' === $cal_view ) : ?>
				</div>
			<?php else : ?>
				</tbody>
			</table>
			<?php endif; ?>
	</div>
</div>
<dialog class="bo-calendar-day-dialog" aria-labelledby="bo-day-dialog-heading"></dialog>
<dialog class="bo-calendar-edit-dialog" aria-labelledby="bo-calendar-edit-title">
	<header class="bo-calendar-edit-header">
		<div><h2 id="bo-calendar-edit-title">Edit order</h2><p data-bo-edit-subtitle></p></div>
		<button type="button" data-bo-edit-close aria-label="Close edit order">×</button>
	</header>
	<form data-bo-edit-form data-action-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_calendar_edit_order' ) ); ?>">
		<div class="bo-calendar-edit-body">
			<div class="bo-calendar-edit-items" data-bo-edit-items></div>
			<label>Reason / note<textarea rows="2" name="note" placeholder="Optional note for production or audit log"></textarea></label>
			<p class="bo-calendar-edit-error" data-bo-edit-error role="alert" hidden></p>
		</div>
		<footer class="bo-calendar-edit-footer">
			<button type="button" data-bo-edit-close>Cancel</button>
			<button type="submit" class="bo-day-primary">Save changes</button>
		</footer>
	</form>
</dialog>
<dialog class="bo-calendar-duplicate-dialog" aria-labelledby="bo-calendar-duplicate-title">
	<header class="bo-calendar-edit-header">
		<div><h2 id="bo-calendar-duplicate-title">Duplicate order</h2><p data-bo-duplicate-subtitle></p></div>
		<button type="button" data-bo-duplicate-close aria-label="Close duplicate order">×</button>
	</header>
	<form data-bo-duplicate-form data-action-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bakery_ordering_calendar_duplicate_order' ) ); ?>">
		<div class="bo-calendar-duplicate-body">
			<fieldset class="bo-duplicate-type">
				<legend>Order type</legend>
				<div class="bo-duplicate-type-options">
					<?php foreach ( array( 'standing' => 'Standing', 'weekly' => 'Weekly', 'one_off' => 'One-off' ) as $value => $label ) : ?>
						<label><input type="radio" name="target_order_type" value="<?php echo esc_attr( $value ); ?>"> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<div class="bo-duplicate-standing-fields" hidden>
				<fieldset class="bo-duplicate-weekdays">
					<legend>Delivery weekdays</legend>
					<div class="bo-duplicate-weekday-options">
						<?php foreach ( array( 'sunday' => 'Sun', 'monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu', 'friday' => 'Fri', 'saturday' => 'Sat' ) as $value => $label ) : ?>
							<label><input type="checkbox" name="weekdays[]" value="<?php echo esc_attr( $value ); ?>"> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<label class="bo-duplicate-name">Order name <input type="text" name="standing_name" placeholder="Optional"></label>
			</div>
			<fieldset class="bo-duplicate-customer">
				<legend>Customer</legend>
				<div class="bo-duplicate-customer-options">
					<label><input type="radio" name="customer_choice" value="same" checked> Same customer</label>
					<label><input type="radio" name="customer_choice" value="different"> Different customer</label>
				</div>
				<p data-bo-duplicate-customer-name></p>
				<select name="different_customer_id" aria-label="Different customer" hidden>
					<option value="">Choose a customer</option>
					<?php foreach ( $calendar_customers ?? array() as $customer ) : ?>
						<option value="<?php echo esc_attr( $customer['id'] ); ?>"><?php echo esc_html( $customer['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</fieldset>
			<div class="bo-duplicate-date-field">
				<span data-bo-duplicate-date-caption>Delivery date</span>
				<button type="button" class="bo-duplicate-date-btn" aria-haspopup="dialog" aria-expanded="false"><?php echo bakery_ordering_icon( 'calendar' ); ?> <span data-bo-duplicate-date-label></span></button>
				<input type="hidden" name="target_date">
			</div>
			<p class="bo-calendar-edit-error" data-bo-duplicate-error role="alert" hidden></p>
		</div>
		<footer class="bo-calendar-edit-footer">
			<button type="button" data-bo-duplicate-close>Cancel</button>
			<button type="submit" class="bo-day-primary">Duplicate Order</button>
		</footer>
	</form>
</dialog>
<dialog class="bo-calendar-closed-dialog" aria-labelledby="bo-calendar-closed-heading">
	<h2 id="bo-calendar-closed-heading" data-bo-closed-question></h2>
	<div class="bo-day-quick-actions">
		<button type="button" data-bo-closed-cancel>Cancel</button>
		<button type="button" class="bo-day-primary" data-bo-closed-confirm>Move Anyway</button>
	</div>
</dialog>
<div class="bo-calendar-toast-stack" data-bo-calendar-toasts aria-live="polite"></div>
	<form hidden data-bo-calendar-move-form data-today="<?php echo esc_attr( $today ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'relative' ) ); ?>">
		<?php wp_nonce_field( 'bakery_ordering_calendar_move' ); ?>
		<?php $notice_nonce = wp_create_nonce( 'bakery_ordering_calendar_notice' ); ?>
		<input type="hidden" name="_bo_undo_nonce" value="<?php echo esc_attr( $notice_nonce ); ?>">
		<input type="hidden" name="_bo_notify_nonce" value="<?php echo esc_attr( $notice_nonce ); ?>">
		<input type="hidden" name="action" value="bakery_ordering_calendar_move">
		<input type="hidden" name="source">
		<input type="hidden" name="order_id">
		<input type="hidden" name="delivery_date">
		<input type="hidden" name="new_date">
		<input type="hidden" name="customer_approved" value="1">
	</form>
