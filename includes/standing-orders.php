<?php
/** Private standing-order records and delivery projections. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_standing_orders() {
	register_post_type(
		'bo_standing_order',
		array(
			'labels'              => array( 'name' => 'Standing Order Records', 'singular_name' => 'Standing Order' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'query_var'           => false,
			'rewrite'             => false,
			'supports'            => array( 'title' ),
			'map_meta_cap'        => false,
			'capabilities'        => array(
				'edit_posts'         => 'manage_options',
				'edit_others_posts'  => 'manage_options',
				'read_private_posts' => 'manage_options',
				'read_post'          => 'manage_options',
				'create_posts'       => 'do_not_allow',
				'edit_post'          => 'do_not_allow',
				'delete_post'        => 'do_not_allow',
				'delete_posts'       => 'do_not_allow',
				'publish_posts'      => 'do_not_allow',
			),
		)
	);

	$fields = array(
		'_bo_customer_id'     => 'integer',
		'_bo_status'          => 'string',
		'_bo_weekdays'        => 'array',
		'_bo_order_type'      => 'string',
		'_bo_items'           => 'array',
		'_bo_start_date'      => 'string',
		'_bo_end_date'        => 'string',
		'_bo_pending_changes' => 'array',
		'_bo_overrides'       => 'array',
		'_bo_history'         => 'array',
		'_bo_schedule_reviews' => 'array',
		'_bo_activated_at'     => 'string',
		'_bo_approved_start_date' => 'string',
		'_bo_fulfilled_orders' => 'array',
		'_bo_delivery_status'  => 'array',
	);
	foreach ( $fields as $key => $type ) {
		register_post_meta(
			'bo_standing_order',
			$key,
			array(
				'type'          => $type,
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => static function () {
					return false;
				},
			)
		);
	}
}
add_action( 'init', 'bakery_ordering_register_standing_orders' );

/** Validate a quantity in the catalog product's selling units. Zero removes the line. */
function bakery_ordering_validate_standing_quantity( $product_id, $weekday, $quantity ) {
	if ( ! is_int( $quantity ) && ! is_string( $quantity ) ) {
		return false;
	}
	$quantity = filter_var( $quantity, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
	if ( false === $quantity || $product_id < 1 || 'bo_product' !== get_post_type( $product_id ) || in_array( get_post_status( $product_id ), array( 'trash', 'auto-draft' ), true ) || ! bakery_ordering_is_wholesale_product( $product_id ) ) {
		return false;
	}

	$increment = max( 1, absint( get_post_meta( $product_id, '_bo_pack_quantity', true ) ) );
	if ( 0 !== $quantity % $increment ) {
		return false;
	}
	if ( $quantity && metadata_exists( 'post', $product_id, '_bo_available_weekdays' ) ) {
		$available = bakery_ordering_clean_weekdays( get_post_meta( $product_id, '_bo_available_weekdays', true ) );
		if ( ! in_array( $weekday, $available, true ) ) {
			return false;
		}
	}
	return $quantity;
}

/** Validate the recurring weekday and item matrices before a future writer stores them. */
function bakery_ordering_standing_order_types() {
	return array( 'daily' => 'Daily', 'weekly' => 'Weekly' );
}

function bakery_ordering_validate_standing_schedule( $weekdays, $items, $type = 'daily' ) {
	$allowed = bakery_ordering_get_standing_order_settings()['weekdays'];
	$days    = bakery_ordering_clean_weekdays( $weekdays );
	if ( ! is_array( $weekdays ) || ! $days || count( $weekdays ) !== count( $days ) || array_diff( $days, $allowed ) || ! is_array( $items ) ) {
		return new WP_Error( 'bakery_ordering_invalid_standing_schedule', 'Choose valid delivery days and wholesale products.' );
	}

	if ( ! isset( bakery_ordering_standing_order_types()[ $type ] ) || ( 'weekly' === $type && 1 !== count( $days ) ) ) {
		return new WP_Error( 'bakery_ordering_invalid_standing_type', 'Choose an order type and one delivery day for a weekly order.' );
	}

	$normalized = array();
	foreach ( $items as $product_id => $quantities ) {
		if ( ! is_int( $product_id ) || ! is_array( $quantities ) || array_diff( array_keys( $quantities ), $days ) ) {
			return new WP_Error( 'bakery_ordering_invalid_standing_schedule', 'Each quantity must belong to a wholesale product and a selected delivery day.' );
		}
		foreach ( $quantities as $weekday => $quantity ) {
			$quantity = bakery_ordering_validate_standing_quantity( $product_id, $weekday, $quantity );
			if ( false === $quantity ) {
				return new WP_Error( 'bakery_ordering_invalid_standing_quantity', 'Check the product, available day, and order increment for each quantity.' );
			}
			$normalized[ $product_id ][ $weekday ] = $quantity;
		}
	}
	return array( 'order_type' => $type, 'weekdays' => $days, 'items' => $normalized );
}

/** Resolve the assigned group price before falling back to the catalog base price. */
function bakery_ordering_standing_unit_price( $product_id, $customer_id = 0 ) {
	$profile = $customer_id ? get_user_meta( $customer_id, bakery_ordering_customer_meta_key(), true ) : array();
	$group   = absint( $profile['group'] ?? 0 );
	$prices  = $group ? get_post_meta( $product_id, '_bo_group_prices', true ) : array();
	$price   = is_array( $prices ) && isset( $prices[ $group ] ) && '' !== $prices[ $group ]
		? $prices[ $group ]
		: get_post_meta( $product_id, '_bo_base_price', true );
	return is_numeric( $price ) && (float) $price >= 0 && is_finite( (float) $price ) ? (float) $price : null;
}

function bakery_ordering_estimate_standing_delivery( $items, $customer_id = 0 ) {
	$subtotal = 0.0;
	foreach ( $items as $product_id => $quantity ) {
		$price = bakery_ordering_standing_unit_price( $product_id, $customer_id );
		if ( null === $price ) {
			return null;
		}
		$subtotal += (float) $price * $quantity;
	}
	return round( $subtotal, 2 );
}

/** Rewind pauses and resumes that occurred at or after a locked delivery's cutoff. */
function bakery_ordering_standing_order_status_at_cutoff( $status, $history, $cutoff ) {
	foreach ( array_reverse( $history ) as $event ) {
		if ( ! in_array( $event['action'] ?? '', array( 'pause', 'resume' ), true ) ) {
			continue;
		}
		$time = DateTimeImmutable::createFromFormat( DATE_ATOM, $event['at'] ?? '' );
		if ( ! $time ) {
			continue;
		}
		if ( $time < $cutoff ) {
			break;
		}
		$status = $event['before'];
	}
	return $status;
}

/** Match the latest approved version on or after its effective date and before cutoff. */
function bakery_ordering_standing_applied_review( $reviews, $cutoff, $date ) {
	$selected = null;
	$selected_date = '';
	foreach ( array_reverse( (array) $reviews, true ) as $index => $review ) {
		if ( ! is_array( $review ) || 'approved' !== ( $review['decision'] ?? '' ) || empty( $review['schedule'] ) ) {
			continue;
		}
		$effective = $review['effective_date'] ?? '';
		if ( ( $date && $effective > $date ) || ( null !== $selected && $effective <= $selected_date ) ) {
			continue;
		}
		$approved = DateTimeImmutable::createFromFormat( DATE_ATOM, $review['at'] ?? '' );
		if ( ! $cutoff || ( $approved && $approved < $cutoff ) ) {
			$selected = $index;
			$selected_date = $effective;
		}
	}
	return $selected;
}

/** Return the latest approved schedule for the editor, or the one applicable to a delivery. */
function bakery_ordering_standing_schedule( $order, $cutoff = null, $reviews = null, $date = '' ) {
	$type = 'weekly' === get_post_meta( $order->ID, '_bo_order_type', true ) ? 'weekly' : 'daily';
	$reviews = $reviews ?? (array) get_post_meta( $order->ID, '_bo_schedule_reviews', true );
	$index = bakery_ordering_standing_applied_review( $reviews, $cutoff, $date );
	if ( null !== $index ) {
		return $reviews[ $index ]['schedule'] + array( 'order_type' => $type, 'billing' => bakery_ordering_standing_default_billing() );
	}
	return array(
		'name'     => $order->post_title,
		'billing'  => get_post_meta( $order->ID, '_bo_billing', true ) ?: bakery_ordering_standing_default_billing(),
		'order_type' => $type,
		'weekdays' => bakery_ordering_clean_weekdays( get_post_meta( $order->ID, '_bo_weekdays', true ) ),
		'items'    => (array) get_post_meta( $order->ID, '_bo_items', true ),
	);
}

function bakery_ordering_standing_start_date( $id ) {
	$approved = 'pending' !== get_post_meta( $id, '_bo_status', true )
		? bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_approved_start_date', true ) )
		: '';
	return $approved ?: bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_start_date', true ) );
}

/** The review log is authoritative even if cleanup of the proposal failed. */
function bakery_ordering_standing_pending_revision( $order_id ) {
	$proposal = get_post_meta( $order_id, '_bo_pending_changes', true );
	if ( ! is_array( $proposal ) || ! $proposal ) {
		return array();
	}
	$token = bakery_ordering_standing_review_token( $proposal );
	foreach ( (array) ( get_post_meta( $order_id, '_bo_schedule_reviews', true ) ?: array() ) as $review ) {
		if ( ( $review['token'] ?? '' ) === $token ) {
			return array();
		}
	}
	return $proposal;
}

function bakery_ordering_standing_review_token( $value ) {
	return hash_hmac( 'sha256', serialize( $value ), wp_salt( 'nonce' ) );
}

/**
 * Project one approved customer's occurrences over an inclusive site-local date range.
 *
 * Managers can query any approved customer. Customer screens must pass the signed-in
 * customer's ID. Pending schedules are previews and pending revisions are ignored.
 */
function bakery_ordering_get_deliveries( $customer_id, $from, $to ) {
	if ( ! is_int( $customer_id ) && ! is_string( $customer_id ) ) {
		return array();
	}
	$customer_id = filter_var( $customer_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( ! $customer_id || ( get_current_user_id() !== $customer_id && ! bakery_ordering_can_manage_standing_orders() ) || ! bakery_ordering_can_access_wholesale( $customer_id ) ) {
		return array();
	}

	return bakery_ordering_project_standing_deliveries( $customer_id, $from, $to );
}

/** Internal projection for already-authorized views and background fulfillment. */
function bakery_ordering_project_standing_deliveries( $customer_id, $from, $to, $manager_planning = false ) {
	$from = bakery_ordering_clean_product_date( $from );
	$to   = bakery_ordering_clean_product_date( $to );
	if ( '' === $from || '' === $to || $to < $from ) {
		return array();
	}

	$orders = get_posts(
		array(
			'post_type'      => 'bo_standing_order',
			'post_status'    => array( 'private', 'publish' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array(
				array( 'key' => '_bo_customer_id', 'value' => $customer_id ),
				array( 'key' => '_bo_status', 'value' => array( 'active', 'pending', 'paused' ), 'compare' => 'IN' ),
			),
		)
	);

	$deliveries = array();
	$dates      = array();
	$timezone   = wp_timezone();
	$now        = bakery_ordering_now();
	// Include cutoff look-backs and the start of any manual range a cutoff can jump over.
	$settings   = bakery_ordering_get_standing_order_settings();
	$closure_from = ( new DateTimeImmutable( $from, $timezone ) )->modify( '-' . (int) $settings['cutoff_days'] . ' days' )->format( 'Y-m-d' );
	foreach ( bakery_ordering_get_standing_order_closures() as $manual ) {
		$closure_from = min( $closure_from, $manual['start'] );
	}
	$closures = bakery_ordering_get_effective_closures( $closure_from, $to );

	foreach ( $orders as $order ) {
		$id      = $order->ID;
		$status  = get_post_meta( $id, '_bo_status', true );
		if ( (string) $customer_id !== (string) get_post_meta( $id, '_bo_customer_id', true ) || ! in_array( $status, array( 'active', 'pending', 'paused' ), true ) ) {
			continue;
		}
		$start   = bakery_ordering_standing_start_date( $id );
		$end     = get_post_meta( $id, '_bo_end_date', true );
		$reviews   = array_values( (array) ( get_post_meta( $id, '_bo_schedule_reviews', true ) ?: array() ) );
		$proposal = bakery_ordering_standing_pending_revision( $id );
		$activated = DateTimeImmutable::createFromFormat( DATE_ATOM, (string) get_post_meta( $id, '_bo_activated_at', true ) );
		$changes = get_post_meta( $id, '_bo_overrides', true );
		$history = get_post_meta( $id, '_bo_history', true );
		$history = is_array( $history ) ? $history : array();
		$fulfilled = get_post_meta( $id, '_bo_fulfilled_orders', true );
		$fulfilled = is_array( $fulfilled ) ? $fulfilled : array();
		if ( '' === $start || ( '' !== $end && '' === bakery_ordering_clean_product_date( $end ) ) ) {
			continue;
		}

		$last = new DateTimeImmutable( '' === $end ? $to : min( $to, $end ), $timezone );
		for ( $day = new DateTimeImmutable( max( $start, $from ), $timezone ); $day <= $last; $day = $day->modify( '+1 day' ) ) {
			$date    = $day->format( 'Y-m-d' );
			$weekday = strtolower( $day->format( 'l' ) );
			if ( ! isset( $dates[ $date ] ) ) {
				$closure = bakery_ordering_get_closure( $date, $closures );
				$cutoff  = bakery_ordering_get_cutoff( $date, $closures );
				$reference_cutoff = $cutoff;
				if ( $manager_planning && $closure ) {
					// Show what the bakery had scheduled before closures covering this delivery.
					$other_closures = array_filter( $closures, static function ( $entry ) use ( $date ) {
						return $date < $entry['start'] || $date > $entry['end'];
					} );
					$reference_cutoff = bakery_ordering_get_cutoff( $date, $other_closures );
				}
				$dates[ $date ] = array( $closure, $cutoff, $reference_cutoff );
			}
			list( $closure, $cutoff, $reference_cutoff ) = $dates[ $date ];
			$woocommerce_id = absint( $fulfilled[ $date ] ?? 0 );
			$linked_order = $woocommerce_id ? bakery_ordering_manager_linked_delivery_order( (int) $id, $date, (int) $customer_id, $woocommerce_id ) : null;
			$locked = $woocommerce_id || null === $cutoff || $now >= $cutoff;
			if ( ! $linked_order && 'pending' !== $status && $activated && $reference_cutoff && $reference_cutoff <= $activated ) {
				continue;
			}
			$schedule = bakery_ordering_standing_schedule( $order, $reference_cutoff, $reviews, $date );
			if ( ! $linked_order && ! in_array( $weekday, $schedule['weekdays'], true ) ) {
				continue;
			}

			$standing_items = bakery_ordering_standing_items_for_day( $schedule, $weekday );
			if ( ! $linked_order && ! $standing_items ) {
				continue;
			}
			$effective_status = $reference_cutoff && ( $woocommerce_id || $now >= $reference_cutoff ) && 'pending' !== $status
				? bakery_ordering_standing_order_status_at_cutoff( $status, $history, $reference_cutoff )
				: $status;
			if ( ! $linked_order && 'paused' === $effective_status ) {
				continue;
			}

			$pending  = 'pending' === $status;
			$override = ! $pending && isset( $changes[ $date ] ) && is_array( $changes[ $date ] ) ? $changes[ $date ] : array();
			$action   = $override['closure_action'] ?? '';
			$action   = in_array( $action, array( 'skip', 'move_request', 'ask', 'moved' ), true ) ? $action : '';
			$skipped  = true === ( $override['skip'] ?? false ) || 'skip' === $action;
			$adjusted = ! $skipped && isset( $override['items'] ) && is_array( $override['items'] );
			$source   = $adjusted ? $override['items'] : $standing_items;
			$items    = array();
			$invalid  = array();
			foreach ( $skipped ? array() : $source as $product_id => $quantity ) {
				$quantity = is_int( $product_id ) ? bakery_ordering_validate_standing_quantity( $product_id, $weekday, $quantity ) : false;
				if ( false === $quantity ) {
					$invalid[] = $product_id;
				} elseif ( $quantity > 0 ) {
					$items[ $product_id ] = $quantity;
				}
			}
			// A linked order is a historical snapshot even if scheduling rules change.
			if ( $linked_order && empty( $override['manager_canceled'] ) && 'moved' !== ( $override['closure_action'] ?? '' ) ) {
				$items = array();
				$invalid = array();
				$skipped = false;
				$pending = false;
				$action = '';
				$adjusted = false;
				foreach ( $linked_order->get_items() as $line ) {
					$product_id = absint( $line->get_meta( '_bo_catalog_product_id' ) );
					if ( $product_id && $line->get_quantity() > 0 ) {
						$items[ $product_id ] = (int) $line->get_quantity();
					}
				}
			}
			$proposed_items = $proposal ? bakery_ordering_standing_items_for_day( $proposal, $weekday ) : array();
			$pending_adjustment = ! $locked && ! $pending && $proposal && $standing_items !== $proposed_items;
			$prior_items = $standing_items;
			$permanent_adjustment = false;
			$index = bakery_ordering_standing_applied_review( $reviews, $reference_cutoff, $date );
			if ( null !== $index ) {
				$previous_reviews = $reviews;
				unset( $previous_reviews[ $index ] );
				$previous = bakery_ordering_standing_schedule( $order, $reference_cutoff, $previous_reviews, $date );
				$prior_items = bakery_ordering_standing_items_for_day( $previous, $weekday );
				$permanent_adjustment = $standing_items !== $prior_items;
			}
			$delivery_order = clone $order;
			$delivery_order->post_title = $schedule['name'];

			$deliveries[ $date ][] = array(
				'standing_order'     => $delivery_order,
				'woocommerce_id'     => ! empty( $override['manager_canceled'] ) || 'moved' === $action ? 0 : $woocommerce_id,
				'date'               => $date,
				'status'             => $effective_status,
				'pending'            => $pending,
				'items'              => $items,
				'standing_items'     => $standing_items,
				'pending_adjustment' => $pending_adjustment,
				'proposed_items'     => $proposed_items,
				'prior_items'        => $prior_items,
				'permanent_adjustment' => $permanent_adjustment,
				'invalid_products'   => $invalid,
				'cutoff'             => $cutoff,
				'locked'             => $locked,
				'closure'            => $closure,
				'closure_action'     => $action,
				'closure_handled'    => ! empty( $override['handled_at'] ) || ! empty( $override['closure_handled'] ),
				'closure_response'   => $override['manager_note'] ?? '',
				'manager_canceled'   => ! empty( $override['manager_canceled'] ),
				'moved_delivery'     => false,
				'moved_to'           => $override['moved_to'] ?? '',
				'conflict'           => ! $woocommerce_id && ! $pending && null !== $closure && ! $skipped
					&& empty( $override['manager_canceled'] ) && empty( $override['handled_at'] )
					&& empty( $override['closure_handled'] ) && 'moved' !== $action,
				'skipped'            => $skipped,
				'adjusted'           => $adjusted,
				'estimated_subtotal' => $invalid ? null : bakery_ordering_estimate_standing_delivery( $items, $customer_id ),
			);
		}
	}

	// Moves retain a snapshot at the source. Include them even when the source
	// lies outside the requested calendar range.
	foreach ( $orders as $order ) {
		$changes = (array) get_post_meta( $order->ID, '_bo_overrides', true );
		foreach ( $changes as $source_date => $move ) {
			$target = bakery_ordering_clean_product_date( $move['moved_to'] ?? '' );
			if ( 'moved' !== ( $move['closure_action'] ?? '' ) || ! $target || $target < $from || $target > $to || empty( $move['moved_items'] ) ) {
				continue;
			}
			$items = (array) $move['moved_items'];
			$index = null;
			foreach ( $deliveries[ $target ] ?? array() as $i => $existing ) {
				if ( (int) $existing['standing_order']->ID === (int) $order->ID && ! $existing['skipped'] ) {
					$index = $i;
					break;
				}
			}
			if ( null === $index ) {
				$target_link = absint( ( (array) get_post_meta( $order->ID, '_bo_fulfilled_orders', true ) )[ $target ] ?? 0 );
				$linked = bakery_ordering_manager_linked_delivery_order( (int) $order->ID, $target, (int) $customer_id, $target_link );
				$cutoff = bakery_ordering_get_cutoff( $target );
				$deliveries[ $target ][] = array(
					'standing_order' => $order, 'woocommerce_id' => $linked ? $target_link : 0, 'date' => $target,
					'status' => 'active', 'pending' => false, 'items' => array(), 'standing_items' => array(),
					'pending_adjustment' => false, 'proposed_items' => array(), 'prior_items' => array(),
					'permanent_adjustment' => false, 'invalid_products' => array(),
					'cutoff' => $cutoff, 'locked' => ! $cutoff || $now >= $cutoff || (bool) $linked,
					'closure' => bakery_ordering_get_closure( $target ), 'closure_action' => '',
					'closure_handled' => false, 'closure_response' => '', 'manager_canceled' => false,
					'moved_to' => '', 'moved_delivery' => true, 'conflict' => false, 'skipped' => false, 'adjusted' => true,
				);
				$index = count( $deliveries[ $target ] ) - 1;
			}
			// A linked order was created from the already-merged projection.
			if ( ! empty( $deliveries[ $target ][ $index ]['woocommerce_id'] ) ) {
				continue;
			}
			$row = &$deliveries[ $target ][ $index ];
			$row['moved_delivery'] = true;
			$weekday = strtolower( ( new DateTimeImmutable( $target, wp_timezone() ) )->format( 'l' ) );
			foreach ( $items as $product_id => $quantity ) {
				$row['items'][ $product_id ] = ( $row['items'][ $product_id ] ?? 0 ) + (int) $quantity;
				if ( false === bakery_ordering_validate_standing_quantity( $product_id, $weekday, $quantity )
					&& ! in_array( $product_id, $row['invalid_products'], true ) ) {
					$row['invalid_products'][] = $product_id;
				}
			}
			$row['estimated_subtotal'] = $row['invalid_products'] ? null : bakery_ordering_estimate_standing_delivery( $row['items'], $customer_id );
			unset( $row );
		}
	}
	$deliveries = array_filter( $deliveries, static function ( $rows, $date ) use ( $from, $to ) {
		return $date >= $from && $date <= $to;
	}, ARRAY_FILTER_USE_BOTH );
	ksort( $deliveries );
	return $deliveries ? array_merge( ...array_values( $deliveries ) ) : array();
}

/** Return comparable scheduled quantities for one weekday. */
function bakery_ordering_standing_items_for_day( $schedule, $weekday ) {
	$items = array();
	if ( in_array( $weekday, $schedule['weekdays'], true ) ) {
		foreach ( $schedule['items'] as $product_id => $quantities ) {
			if ( ! empty( $quantities[ $weekday ] ) ) {
				$items[ $product_id ] = (int) $quantities[ $weekday ];
			}
		}
	}
	ksort( $items );
	return $items;
}
