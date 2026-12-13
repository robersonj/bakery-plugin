<?php
/** Shared presentation helpers for customer standing orders. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_standing_views() {
	return array( 'standing-orders', 'upcoming-deliveries', 'delivery-calendar' );
}

function bakery_ordering_standing_url( $view, $args = array() ) {
	return add_query_arg( array_merge( array( 'bakery_dashboard' => '1', 'mode' => 'customer', 'view' => $view ), $args ), home_url( '/' ) );
}

function bakery_ordering_standing_filters() {
	return array( 'all' => 'All deliveries', 'attention' => 'Needs attention', 'adjusted' => 'One-off adjustments', 'skipped' => 'Skipped', 'locked' => 'Locked' );
}

function bakery_ordering_standing_return_args( $source ) {
	$view = bakery_ordering_customer_input( $source, 'return_view' );
	$args = array( 'view' => in_array( $view, bakery_ordering_standing_views(), true ) ? $view : 'standing-orders' );
	if ( 'upcoming-deliveries' === $args['view'] ) {
		$week = bakery_ordering_customer_input( $source, 'return_delivery_week' );
		if ( '' !== $week ) {
			$args['delivery_week'] = max( 0, (int) $week );
			$order = absint( bakery_ordering_customer_input( $source, 'return_week_order' ) );
			if ( $order ) {
				$args['this_week_order'] = $order;
			}
		}
		$filter = bakery_ordering_customer_input( $source, 'return_filter' );
		if ( isset( bakery_ordering_standing_filters()[ $filter ] ) ) {
			$args['filter'] = $filter;
		}
	} elseif ( 'delivery-calendar' === $args['view'] ) {
		$day = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $source, 'return_day' ) );
		if ( '' !== $day ) {
			$args['day']   = $day;
			$args['month'] = substr( $day, 0, 7 );
		}
		if ( 'agenda' === bakery_ordering_customer_input( $source, 'return_display' ) ) {
			$args['display'] = 'agenda';
		}
	}
	return $args;
}

function bakery_ordering_standing_owned_orders( $customer_id ) {
	return get_posts(
		array(
			'post_type'      => 'bo_standing_order',
			'post_status'    => array( 'private', 'publish' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_key'       => '_bo_customer_id',
			'meta_value'     => $customer_id,
		)
	);
}

function bakery_ordering_standing_date_label( $date, $format ) {
	return wp_date( $format, ( new DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp(), wp_timezone() );
}

function bakery_ordering_standing_deadline_label( $cutoff, $now ) {
	if ( ! $cutoff || $cutoff <= $now ) {
		return 'Locked · Contact the bakery for changes';
	}
	$seconds = $cutoff->getTimestamp() - $now->getTimestamp();
	$days    = intdiv( $seconds, DAY_IN_SECONDS );
	$hours   = intdiv( $seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS );
	$minutes = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );
	$left    = $days ? sprintf( '%dd %dh', $days, $hours ) : sprintf( '%dh %dm', $hours, $minutes );
	return sprintf( 'Adjust by %s · %s left', wp_date( 'D, M j g:i A', $cutoff->getTimestamp(), wp_timezone() ), $left );
}

function bakery_ordering_standing_unit( $product_id, $quantity ) {
	$unit = get_post_meta( $product_id, '_bo_pack_label', true ) ?: get_post_meta( $product_id, '_bo_unit', true ) ?: 'Each';
	return number_format_i18n( $quantity ) . ' ' . bakery_ordering_product_unit_suffix( $unit );
}

function bakery_ordering_standing_price( $price ) {
	return null === $price ? '—' : '$' . number_format_i18n( $price, 2 );
}

function bakery_ordering_standing_tone( $id ) {
	return 'bo-standing-tone-' . ( (int) $id % 4 );
}

function bakery_ordering_standing_fields( $task, $context, $order_id = 0, $date = '' ) {
	$action = 'bakery_ordering_standing_order_' . $task;
	$fields = array_merge( array( 'action' => $action, 'order_id' => $order_id, 'date' => $date ), $context );
	wp_nonce_field( $action, '_wpnonce', false );
	foreach ( $fields as $name => $value ) {
		?><input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php
	}
}

function bakery_ordering_standing_button( $task, $label, $context, $order_id, $date = '', $resolution = '' ) {
	?>
	<form class="bo-standing-action" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php bakery_ordering_standing_fields( $task, $context, $order_id, $date ); ?>
		<?php if ( '' !== $resolution ) : ?><input type="hidden" name="closure_action" value="<?php echo esc_attr( $resolution ); ?>"><?php endif; ?>
		<button class="bo-button" type="submit"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

function bakery_ordering_standing_stepper( $name, $label, $value, $increment, $day = '', $available = true ) {
	?>
	<span class="bo-quantity-stepper bo-standing-stepper" data-stepper>
		<button type="button" data-step="-1" aria-label="<?php echo esc_attr( 'Decrease ' . $label ); ?>" hidden>−</button>
		<input type="number" min="0" step="<?php echo esc_attr( $increment ); ?>" value="<?php echo esc_attr( $value ); ?>" name="<?php echo esc_attr( $name ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-original="<?php echo esc_attr( $value ); ?>" data-day="<?php echo esc_attr( $day ); ?>" <?php disabled( ! $available ); ?>>
		<button type="button" data-step="1" aria-label="<?php echo esc_attr( 'Increase ' . $label ); ?>" hidden>+</button>
	</span>
	<?php
}

function bakery_ordering_standing_matches( $row, $filter, $now ) {
	switch ( $filter ) {
		case 'attention':
			return $row['conflict'] || ( ! $row['locked'] && ! $row['skipped'] && ! $row['closure'] && $row['cutoff']->getTimestamp() - $now->getTimestamp() <= DAY_IN_SECONDS );
		case 'adjusted':
			return $row['adjusted'];
		case 'skipped':
			return $row['skipped'];
		case 'locked':
			return $row['locked'];
	}
	return true;
}

function bakery_ordering_standing_notice( $key ) {
	$messages = array(
		'dated_schedule_adjustment' => 'A dated standing-order change is scheduled. Open the individual delivery to adjust it.',
		'shortage_reported'         => 'Shortage report saved for manager review.',
		'invalid_shortage'          => 'Check the delivery and enter the quantity you received.',
		'requested'                 => 'Standing order submitted for management approval.',
		'submitted_for_approval'    => 'Changes submitted for approval. Your current schedule stays in effect.',
		'paused'                    => 'Standing order paused.',
		'active'                    => 'Standing order resumed.',
		'week_adjusted'             => 'Temporary adjustments saved for eligible deliveries this week.',
		'week_no_changes'           => 'There were no new quantity changes for the scheduled deliveries you selected this week.',
		'week_cutoff_passed'        => 'At least one delivery you changed is past cutoff or unavailable this week. No quantities were saved.',
		'delivery_adjusted'         => 'This delivery was adjusted.',
		'delivery_skipped'          => 'This delivery was skipped.',
		'closure_resolved'          => 'Your response was saved.',
		'override_removed'          => 'The one-off change was removed.',
		'invalid_schedule'          => 'Check the name, delivery days, start date, and product quantities.',
		'invalid_adjustment'        => 'Check the quantities and the products available for this delivery.',
		'invalid_resolution'        => 'Choose a closure option. Include a message when asking the bakery.',
		'order_unavailable'         => 'This standing order is unavailable.',
		'delivery_unavailable'      => 'This delivery is unavailable or the schedule has changed.',
		'delivery_locked'           => 'The cutoff has passed. Contact the bakery for changes.',
		'save_failed'              => 'The change could not be saved. Please try again.',
		'busy'                     => 'Another change is being saved. Please try again.',
	);
	$mail_failed = in_array( $key, array( 'shortage_reported_mail_failed', 'requested_mail_failed', 'closure_resolved_mail_failed' ), true );
	if ( $mail_failed ) {
		$key = str_replace( '_mail_failed', '', $key );
	}
	if ( ! isset( $messages[ $key ] ) ) {
		return;
	}
	$error = $mail_failed || in_array( $key, array( 'dated_schedule_adjustment', 'week_cutoff_passed', 'invalid_shortage', 'invalid_schedule', 'invalid_adjustment', 'invalid_resolution', 'order_unavailable', 'delivery_unavailable', 'delivery_locked', 'save_failed', 'busy' ), true );
	?>
	<p class="bo-standing-notice<?php echo $error ? ' is-warning' : ''; ?>" role="<?php echo $error ? 'alert' : 'status'; ?>"><?php echo esc_html( $messages[ $key ] . ( $mail_failed ? ' The bakery notification could not be sent.' : '' ) ); ?></p>
	<?php if ( in_array( $key, array( 'dated_schedule_adjustment', 'week_cutoff_passed' ), true ) ) : ?>
		<p><a href="<?php echo esc_url( bakery_ordering_standing_url( 'upcoming-deliveries' ) ); ?>">Choose a future delivery to adjust</a></p>
	<?php endif; ?>
	<?php
}
