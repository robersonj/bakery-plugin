<?php
/** Incoming order read models and fulfillment changes. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_fulfillment_statuses() {
	return array(
		'new'           => array( 'New', 'box', 'Confirm order' ),
		'confirmed'     => array( 'Confirmed', 'layers', 'Mark in production' ),
		'in_production' => array( 'In production', 'bolt', 'Mark delivered' ),
		'delivered'     => array( 'Delivered', 'truck', '' ),
		'flagged'       => array( 'Flagged', 'help', '' ),
	);
}

function bakery_ordering_manager_fulfillment_status( $value, $fallback ) {
	return is_string( $value ) && isset( bakery_ordering_fulfillment_statuses()[ $value ] ) ? $value : $fallback;
}

function bakery_ordering_manager_incoming_target( $input ) {
	$source = bakery_ordering_customer_input( $input, 'source' );
	$id     = filter_var( bakery_ordering_customer_input( $input, 'order_id' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$date   = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $input, 'delivery_date' ) );
	if ( ! $id || ! in_array( $source, array( 'woocommerce', 'standing' ), true ) || ( 'standing' === $source && ! $date ) ) {
		return array();
	}
	return array( 'source' => $source, 'order_id' => $id ) + ( 'standing' === $source ? array( 'delivery_date' => $date ) : array() );
}

function bakery_ordering_manager_item_catalog_id( $item ) {
	$id = absint( $item->get_meta( '_bo_catalog_product_id' ) );
	if ( ! $id ) {
		$product = $item->get_product();
		$id = $product ? absint( $product->get_meta( '_bo_catalog_product_id' ) ) : 0;
		if ( ! $id && $product && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$id = $parent ? absint( $parent->get_meta( '_bo_catalog_product_id' ) ) : 0;
		}
	}
	return $id && 'bo_product' === get_post_type( $id ) ? $id : 0;
}

function bakery_ordering_manager_order_contains_wholesale( $order ) {
	if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || ! isset( wc_get_order_statuses()[ 'wc-' . $order->get_status() ] ) || $order->get_meta( '_bo_standing_order_id' ) || $order->get_meta( '_bo_weekly_order_id' ) ) {
		return false;
	}
	if ( 'yes' === $order->get_meta( '_bo_wholesale_checkout' ) && in_array( $order->get_status(), array( 'pending', 'failed', 'checkout-draft' ), true ) ) {
		return false;
	}
	foreach ( $order->get_items() as $item ) {
		$id = bakery_ordering_manager_item_catalog_id( $item );
		if ( $id && bakery_ordering_is_wholesale_product( $id ) ) {
			return true;
		}
	}
	return false;
}

function bakery_ordering_manager_woocommerce_row( $order ) {
	$target   = array( 'source' => 'woocommerce', 'order_id' => $order->get_id() );
	$owner    = $order->get_customer_id();
	$customer = $owner ? bakery_ordering_standing_customer_label( $owner ) : ( $order->get_billing_company() ?: $order->get_formatted_billing_full_name() );
	$created  = $order->get_date_created();
	$date = bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
	return array(
		'target'      => $target,
		'number'      => (string) $order->get_order_number(),
		'name'        => 'Order #' . $order->get_order_number(),
		'customer'    => $customer ?: 'Guest',
		'customer_id' => (int) $owner,
		'date'        => $date,
		'closure'     => $date ? bakery_ordering_get_closure( $date ) : null,
		'closure_notice_at' => $order->get_meta( '_bo_closure_notice_at' ),
		'created'     => $created ? $created->getTimestamp() : 0,
		'fulfillment' => bakery_ordering_manager_fulfillment_status( $order->get_meta( '_bo_fulfillment_status' ), 'new' ),
		'url'         => bakery_ordering_manager_url( 'manager-incoming', $target ),
	);
}

/** Read through WooCommerce in batches for both order storage engines. */
function bakery_ordering_manager_woocommerce() {
	static $rows;
	if ( ! bakery_ordering_can_manage_orders() || ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	if ( isset( $rows ) ) {
		return $rows;
	}

	$rows = array();
	for ( $page = 1, $last = 1; $page <= $last; ++$page ) {
		$result = wc_get_orders( array(
			'type'     => 'shop_order',
			'limit'    => 100,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'ID',
			'order'    => 'DESC',
		) );
		$last = $result->max_num_pages;
		foreach ( $result->orders as $order ) {
			if ( bakery_ordering_manager_order_contains_wholesale( $order ) ) {
				$rows[] = bakery_ordering_manager_woocommerce_row( $order );
			}
		}
	}
	return $rows;
}

function bakery_ordering_manager_standing_row( $delivery, $owner ) {
	$id     = $delivery['standing_order']->ID;
	$date   = $delivery['date'];
	$status = (array) get_post_meta( $id, '_bo_delivery_status', true );
	$target = array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date );
	return array(
		'target'      => $target,
		'number'      => (string) $id,
		'name'        => $delivery['standing_order']->post_title,
		'customer'    => bakery_ordering_standing_customer_label( $owner ),
		'customer_id' => $owner,
		'date'        => $date,
		'closure'     => bakery_ordering_get_closure( $date ),
		'created'     => 0,
		'fulfillment' => bakery_ordering_manager_fulfillment_status( $status[ $date ] ?? '', 'confirmed' ),
		'status'      => $delivery['closure'] ? 'Bakery closed · ' . $delivery['closure']['label'] : ( ! empty( $delivery['moved_delivery'] ) && ! empty( $delivery['invalid_products'] ) ? 'Moved delivery · Needs product review' : '' ),
		'url'         => bakery_ordering_manager_url( 'manager-incoming', $target ),
	);
}

function bakery_ordering_manager_incoming_rows( $filters, $snapshot ) {
	$rows = bakery_ordering_manager_woocommerce();
	$from = $filters['from'];
	$to   = $filters['to'];
	if ( $from && $to && $to < $from ) {
		return array();
	}

	if ( 'new' !== $filters['fulfillment'] ) {
		$weeks = absint( bakery_ordering_get_standing_order_settings()['visible_weeks'] );
		$start = $from ?: $snapshot['today'];
		$end   = $to ?: max( $snapshot['last'], $start );
		if ( ! $from && $to && $to < $start ) {
			$start = ( new DateTimeImmutable( $to, wp_timezone() ) )->modify( '-' . $weeks . ' weeks' )->format( 'Y-m-d' );
		}
		if ( ! $to && $start > $snapshot['last'] ) {
			$end = ( new DateTimeImmutable( $start, wp_timezone() ) )->modify( '+' . $weeks . ' weeks' )->format( 'Y-m-d' );
		}
		$owners = array();
		foreach ( bakery_ordering_standing_management_orders() as $order ) {
			$owner = (int) get_post_meta( $order->ID, '_bo_customer_id', true );
			if ( $owner && ( ! $filters['customer'] || $owner === $filters['customer'] ) ) {
				$owners[ $owner ] = true;
			}
		}
		foreach ( array_keys( $owners ) as $owner ) {
			foreach ( bakery_ordering_get_deliveries( $owner, $start, $end ) as $delivery ) {
				if ( ! $delivery['pending'] && ! $delivery['skipped'] ) {
					$rows[] = bakery_ordering_manager_standing_row( $delivery, $owner );
				}
			}
		}
	}

	$rows = array_filter( $rows, static function ( $row ) use ( $filters, $from, $to ) {
		if ( ( $filters['customer'] && $row['customer_id'] !== $filters['customer'] )
			|| ( $filters['fulfillment'] && $row['fulfillment'] !== $filters['fulfillment'] )
			|| ( ( $from || $to ) && ( ! $row['date'] || ( $from && $row['date'] < $from ) || ( $to && $row['date'] > $to ) ) ) ) {
			return false;
		}
		$search = $filters['q'];
		$number = ltrim( $search, '# ' );
		return '' === $search || false !== stripos( $row['customer'], $search ) || ( '' !== $number && false !== stripos( $row['number'], $number ) );
	} );
	$today = $snapshot['today'];
	usort( $rows, static function ( $a, $b ) use ( $today ) {
		$a_upcoming = $a['date'] >= $today;
		$b_upcoming = $b['date'] >= $today;
		return ( $b_upcoming <=> $a_upcoming )
			?: ( $a_upcoming ? strcmp( $a['date'], $b['date'] ) : strcmp( $b['date'], $a['date'] ) )
			?: ( $b['created'] <=> $a['created'] )
			?: ( $b['target']['order_id'] <=> $a['target']['order_id'] );
	} );
	return $rows;
}

/** Sort choices for the Incoming Orders list. */
function bakery_ordering_manager_incoming_sorts() {
	return array(
		'new'       => 'New first',
		'date_asc'  => 'Delivery date (soonest)',
		'date_desc' => 'Delivery date (latest)',
		'customer'  => 'Customer name',
		'recent'    => 'Recently placed',
	);
}

function bakery_ordering_manager_incoming_sort( $value ) {
	return is_string( $value ) && isset( bakery_ordering_manager_incoming_sorts()[ $value ] ) ? $value : 'new';
}

/** New orders, pending weekly requests, and flagged orders need a manager's review. */
function bakery_ordering_manager_incoming_needs_review( $row ) {
	return ! empty( $row['weekly_id'] ) || in_array( $row['fulfillment'] ?? '', array( 'new', 'flagged' ), true );
}

/** Build a list row for a pending weekly order so it sorts with the other orders. */
function bakery_ordering_manager_weekly_incoming_row( $id, $customer_name ) {
	$post    = get_post( $id );
	$created = $post && $post->post_date_gmt && '0000-00-00 00:00:00' !== $post->post_date_gmt ? strtotime( $post->post_date_gmt . ' UTC' ) : 0;
	return array(
		'weekly_id'   => (int) $id,
		'target'      => array( 'source' => 'weekly', 'order_id' => (int) $id ),
		'number'      => (string) $id,
		'name'        => 'Weekly order #' . $id,
		'customer'    => $customer_name,
		'customer_id' => (int) get_post_meta( $id, '_bo_customer_id', true ),
		'date'        => bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_delivery_date', true ) ),
		'created'     => (int) $created,
		'fulfillment' => 'new',
		'url'         => bakery_ordering_manager_url( 'manager-incoming', array( 'bo_weekly' => (int) $id ) ) . '#weekly-' . $id,
	);
}

/**
 * Sort list rows. "new" puts New and pending weekly orders first, then flagged orders, then the rest,
 * with the soonest delivery date first inside each group. Rows without a delivery date come last.
 */
function bakery_ordering_manager_sort_incoming_rows( $rows, $sort ) {
	$sort = bakery_ordering_manager_incoming_sort( $sort );
	$rows = array_values( $rows );
	usort(
		$rows,
		static function ( $a, $b ) use ( $sort ) {
			$date_a      = '' !== (string) ( $a['date'] ?? '' ) ? $a['date'] : '9999-12-31';
			$date_b      = '' !== (string) ( $b['date'] ?? '' ) ? $b['date'] : '9999-12-31';
			$by_date     = strcmp( $date_a, $date_b );
			$by_customer = strnatcasecmp( (string) $a['customer'], (string) $b['customer'] );
			$by_id       = ( $a['target']['order_id'] ?? 0 ) <=> ( $b['target']['order_id'] ?? 0 );
			if ( 'date_desc' === $sort ) {
				$dated = ( '' === (string) ( $a['date'] ?? '' ) ) <=> ( '' === (string) ( $b['date'] ?? '' ) );
				return $dated ?: ( strcmp( $date_b, $date_a ) ?: ( $by_customer ?: $by_id ) );
			}
			if ( 'customer' === $sort ) {
				return $by_customer ?: ( $by_date ?: $by_id );
			}
			if ( 'recent' === $sort ) {
				return ( (int) ( $b['created'] ?? 0 ) <=> (int) ( $a['created'] ?? 0 ) ) ?: ( $by_date ?: $by_customer );
			}
			if ( 'new' === $sort ) {
				$rank = static function ( $row ) {
					if ( ! bakery_ordering_manager_incoming_needs_review( $row ) ) {
						return 2;
					}
					return 'flagged' === ( $row['fulfillment'] ?? '' ) && empty( $row['weekly_id'] ) ? 1 : 0;
				};
				$by_rank = $rank( $a ) <=> $rank( $b );
				if ( $by_rank ) {
					return $by_rank;
				}
			}
			return $by_date ?: ( $by_customer ?: $by_id );
		}
	);
	return $rows;
}

/** Verify immutable WooCommerce links before using them for older deliveries. */
function bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, $linked_id ) {
	$order = $linked_id && function_exists( 'wc_get_order' ) ? wc_get_order( $linked_id ) : null;
	return $order instanceof WC_Order && 'shop_order' === $order->get_type()
		&& $id === (int) $order->get_meta( '_bo_standing_order_id' ) && $date === $order->get_meta( '_bo_delivery_date' )
		&& $owner === (int) $order->get_customer_id() ? $order : null;
}

/** Re-resolve every submitted target against the current WooCommerce or standing record. */
function bakery_ordering_manager_incoming_record( $target ) {
	if ( ! bakery_ordering_can_manage_orders() || ! $target ) {
		return array();
	}
	$id = $target['order_id'];
	if ( 'woocommerce' === $target['source'] ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
		return $order && bakery_ordering_manager_order_contains_wholesale( $order )
			? array( 'row' => bakery_ordering_manager_woocommerce_row( $order ), 'order' => $order )
			: array();
	}
	$post = get_post( $id );
	if ( ! $post || 'bo_standing_order' !== $post->post_type || ! in_array( $post->post_status, array( 'private', 'publish' ), true ) ) {
		return array();
	}
	$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
	$date  = $target['delivery_date'];
	foreach ( bakery_ordering_get_deliveries( $owner, $date, $date ) as $delivery ) {
		if ( (int) $delivery['standing_order']->ID === $id && ! $delivery['pending'] && ! $delivery['skipped'] ) {
			$linked = bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, $delivery['woocommerce_id'] );
			return array( 'row' => bakery_ordering_manager_standing_row( $delivery, $owner ), 'delivery' => $delivery, 'order' => $linked );
		}
	}
	$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
	$linked = $owner ? bakery_ordering_manager_linked_delivery_order( $id, $date, $owner, absint( $links[ $date ] ?? 0 ) ) : null;
	if ( ! $linked ) {
		return array();
	}
	$delivery = array( 'standing_order' => $post, 'date' => $date, 'closure' => bakery_ordering_get_closure( $date ), 'invalid_products' => array() );
	return array( 'row' => bakery_ordering_manager_standing_row( $delivery, $owner ), 'delivery' => $delivery, 'order' => $linked );
}

function bakery_ordering_manager_fulfillment_next( $status ) {
	return array(
		'new'           => 'confirmed',
		'confirmed'     => 'in_production',
		'in_production' => 'delivered',
		'flagged'       => 'confirmed',
	)[ $status ] ?? '';
}

function bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ) {
	return implode( ':', array( 'bakery_ordering_fulfillment', $target['source'], $target['order_id'], $target['delivery_date'] ?? '', $before, $after ) );
}

/** Keep the WooCommerce fulfillment metadata and the private audit note together. */
function bakery_ordering_manager_save_wc_fulfillment( $order, $after, $message ) {
	global $wpdb;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return false;
	}
	try {
		$order->update_meta_data( '_bo_fulfillment_status', $after );
		$order->save_meta_data();
		$order->read_meta_data( true );
		if ( $after !== $order->get_meta( '_bo_fulfillment_status' )
			|| ! $order->add_order_note( $message, false, true )
			|| false === $wpdb->query( 'COMMIT' ) ) {
			throw new RuntimeException( 'Could not save the fulfillment status and note.' );
		}
		return true;
	} catch ( Throwable $error ) {
		$wpdb->query( 'ROLLBACK' );
		clean_post_cache( $order->get_id() );
		WC_Cache_Helper::invalidate_cache_group( 'orders' );
		return false;
	}
}

function bakery_ordering_manager_apply_fulfillment( $target, $before, $after, $reason, $calendar_date = null ) {
	if ( ! bakery_ordering_can_manage_orders() || ! $target ) {
		return 'unavailable';
	}
	$id       = $target['order_id'];
	$standing = 'standing' === $target['source'];
	$owner    = $standing ? (int) get_post_meta( $id, '_bo_customer_id', true ) : 0;
	$lock     = $standing ? $owner : 'manager-order-' . $id;
	return bakery_ordering_with_standing_customer_lock( $lock, static function () use ( $id, $standing, $target, $before, $after, $reason, $owner, $calendar_date ) {
		if ( $standing ) {
			wp_cache_delete( $id, 'post_meta' );
			if ( ! $owner || $owner !== (int) get_post_meta( $id, '_bo_customer_id', true ) ) {
				return 'unavailable';
			}
		}
		$record = bakery_ordering_manager_incoming_record( $target );
		if ( ! $record ) {
			return 'unavailable';
		}
		if ( in_array( $after, array( 'confirmed', 'in_production', 'delivered' ), true ) && ! empty( $record['row']['closure'] ) ) {
			return 'closed';
		}
		$current = $record['row']['fulfillment'];
		if ( ! $standing ) {
			$record['order']->read_meta_data( true );
			$current = bakery_ordering_manager_fulfillment_status( $record['order']->get_meta( '_bo_fulfillment_status' ), 'new' );
		}
		if ( $before !== $current ) {
			return 'stale';
		}
		if ( null !== $calendar_date ) {
			if ( $standing || 'new' !== $before || 'confirmed' !== $after ) {
				return 'invalid';
			}
			$calendar_order = $record['order'];
			if ( in_array( $calendar_order->get_status(), array( 'cancelled', 'canceled', 'trash', 'failed', 'refunded' ), true ) ) {
				return 'unavailable';
			}
			$delivery_date = bakery_ordering_clean_product_date( $calendar_order->get_meta( '_bo_delivery_date' ) );
			$today         = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
			if ( ! $delivery_date || $delivery_date < $today ) {
				return 'past';
			}
			if ( $delivery_date !== $calendar_date ) {
				return 'date_changed';
			}
		}
		$valid = 'flagged' === $after
			? 'flagged' !== $before && '' !== $reason
			: '' !== $after && $after === bakery_ordering_manager_fulfillment_next( $before );
		if ( ! $valid ) {
			return 'invalid';
		}

		$statuses = bakery_ordering_fulfillment_statuses();
		if ( ! $standing ) {
			$message = sprintf( 'Bakery fulfillment changed from %1$s to %2$s.', $statuses[ $before ][0], $statuses[ $after ][0] );
			$saved   = bakery_ordering_manager_save_wc_fulfillment( $record['order'], $after, $message . ( $reason ? "\nReason: " . $reason : '' ) );
		} else {
			$date = $target['delivery_date'];
			$by_date = get_post_meta( $id, '_bo_delivery_status', true );
			$by_date = is_array( $by_date ) ? $by_date : array();
			$by_date[ $date ] = $after;
			$saved = bakery_ordering_write_standing_order_change(
				$id,
				'_bo_delivery_status',
				$by_date,
				'fulfillment_' . $after,
				get_current_user_id(),
				bakery_ordering_now()->setTimezone( wp_timezone() ),
				array( 'date' => $date, 'before' => $before, 'reason' => $reason )
			);
		}
		return $saved ? $after : 'save_failed';
	} );
}

function bakery_ordering_manager_calendar_confirmation_nonce( $target, $date ) {
	return bakery_ordering_manager_fulfillment_nonce( $target, 'new', 'confirmed' ) . ':calendar:' . $date;
}

/** Confirm a new WooCommerce order from the manager calendar and return JSON. */
function bakery_ordering_handle_calendar_order_confirmation() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to update bakery orders.' ), 403 );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	$date   = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'calendar_date' ) );
	if ( ! $target || 'woocommerce' !== $target['source'] || ! $date
		|| 'new' !== bakery_ordering_customer_input( $_POST, 'before' )
		|| 'confirmed' !== bakery_ordering_customer_input( $_POST, 'after' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid fulfillment action.' ), 400 );
	}
	$nonce = bakery_ordering_customer_input( $_POST, '_wpnonce' );
	if ( ! wp_verify_nonce( $nonce, bakery_ordering_manager_calendar_confirmation_nonce( $target, $date ) ) ) {
		wp_send_json_error( array( 'message' => 'This confirmation expired. Reload the calendar and try again.' ), 403 );
	}
	$result = bakery_ordering_manager_apply_fulfillment( $target, 'new', 'confirmed', '', $date );
	if ( 'confirmed' !== $result ) {
		$errors = array(
			'unavailable'  => 'This order is unavailable for confirmation.',
			'closed'       => 'The bakery is closed on this delivery date. This order cannot be confirmed.',
			'stale'        => 'This order is no longer awaiting confirmation. Reload the calendar.',
			'invalid'      => 'Invalid fulfillment action.',
			'past'         => 'Past deliveries cannot be confirmed from the calendar.',
			'date_changed' => 'The delivery date changed. Reload the calendar and try again.',
			'busy'         => 'This order is being updated. Please try again.',
			'save_failed'  => 'The order could not be saved. Please review it before retrying.',
		);
		wp_send_json_error( array( 'message' => $errors[ $result ] ?? 'The order could not be confirmed.' ), 'unavailable' === $result ? 404 : 409 );
	}
	$record = bakery_ordering_manager_incoming_record( $target );
	if ( $record ) {
		bakery_ordering_record_manager_event( 'Delivery marked ' . strtolower( bakery_ordering_fulfillment_statuses()['confirmed'][0] ) . ' for', $record['row']['name'], bakery_ordering_manager_url( 'manager-incoming', $target ) );
	}
	wp_send_json_success( array( 'message' => 'Order confirmed.' ) );
}

function bakery_ordering_handle_manager_fulfillment() {
	if ( '1' === bakery_ordering_customer_input( $_POST, 'calendar_confirm' ) ) {
		bakery_ordering_handle_calendar_order_confirmation();
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( esc_html__( 'You do not have permission to update bakery orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	$before = bakery_ordering_manager_fulfillment_status( bakery_ordering_customer_input( $_POST, 'before' ), '' );
	$after  = bakery_ordering_manager_fulfillment_status( bakery_ordering_customer_input( $_POST, 'after' ), '' );
	if ( ! $target || ! $before || ! $after ) {
		wp_die( esc_html__( 'Invalid fulfillment action.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ) );
	$reason = 'flagged' === $after ? sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'reason' ) ) : '';
	$result = bakery_ordering_manager_apply_fulfillment( $target, $before, $after, $reason );
	if ( 'woocommerce' === $target['source'] && $after === $result ) {
		$record = bakery_ordering_manager_incoming_record( $target );
		if ( $record ) {
			bakery_ordering_record_manager_event( 'Delivery marked ' . strtolower( bakery_ordering_fulfillment_statuses()[ $after ][0] ) . ' for', $record['row']['name'], bakery_ordering_manager_url( 'manager-incoming', $target ) );
		}
	}
	wp_safe_redirect( bakery_ordering_manager_url( 'manager-incoming', $target + array( 'bo_result' => $result ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_manager_fulfillment', 'bakery_ordering_handle_manager_fulfillment' );
add_action( 'admin_post_nopriv_bakery_ordering_manager_fulfillment', 'bakery_ordering_handle_manager_fulfillment' );

function bakery_ordering_manager_fulfillment_fields( $target, $before, $after ) {
	wp_nonce_field( bakery_ordering_manager_fulfillment_nonce( $target, $before, $after ), '_wpnonce', false );
	$fields = $target + array( 'action' => 'bakery_ordering_manager_fulfillment', 'before' => $before, 'after' => $after );
	foreach ( $fields as $key => $value ) {
		?>
		<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php
	}
}

/** Apply a closure decision while holding the standing customer or order lock. */
function bakery_ordering_manager_resolve_closure( $target, $action, $new_date, $note, $email, $request_token = '', $calendar_move = false ) {
	if ( ! bakery_ordering_can_manage_orders() || ! $target || ! in_array( $action, array( 'cancel', 'move', 'notice' ), true ) ) {
		return 'unavailable';
	}
	$standing = 'standing' === $target['source'];
	if ( $standing && ! bakery_ordering_can_manage_standing_orders() ) {
		return 'unavailable';
	}
	$id = $target['order_id'];
	$owner = $standing ? (int) get_post_meta( $id, '_bo_customer_id', true ) : 0;
	if ( $standing && ! $owner ) {
		return 'unavailable';
	}
	return bakery_ordering_with_standing_customer_lock( $standing ? $owner : 'manager-order-' . $id, static function () use ( $target, $action, $new_date, $note, $email, $standing, $id, $owner, $request_token, $calendar_move ) {
		if ( $standing ) {
			wp_cache_delete( $id, 'post_meta' );
			if ( $owner !== (int) get_post_meta( $id, '_bo_customer_id', true ) ) {
				return 'stale';
			}
		}
		$record = bakery_ordering_manager_incoming_record( $target );
		if ( ! $record || ( ! $calendar_move && empty( $record['row']['closure'] ) ) || 'delivered' === $record['row']['fulfillment'] ) {
			return 'stale';
		}
		if ( $calendar_move && ( 'move' !== $action || ! in_array( $record['row']['fulfillment'], array( 'new', 'confirmed', 'flagged' ), true )
			|| ( $standing && ( $record['order'] || empty( $record['delivery']['items'] ) || ! empty( $record['delivery']['locked'] ) ) ) ) ) {
			return 'stale';
		}
		$date = $record['row']['date'];
		if ( $calendar_move && ( ! $date || $date < bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) ) {
			return 'stale';
		}
		$label = $record['row']['closure']['label'] ?? '';
		$now = bakery_ordering_now()->setTimezone( wp_timezone() );
		$name = $record['row']['name'];
		$order = $record['order'];
		if ( $standing ) {
			if ( ! isset( $record['delivery']['items'] ) && 'move' === $action ) {
				return 'stale';
			}
			$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
			$current = $overrides[ $date ] ?? array();
			$origin = $date;
			if ( $calendar_move && ! empty( $record['delivery']['moved_delivery'] ) ) {
				foreach ( $overrides as $source_date => $change ) {
					if ( 'moved' === ( $change['closure_action'] ?? '' ) && $date === ( $change['moved_to'] ?? '' ) ) {
						$origin = $source_date;
						$current = $change;
						break;
					}
				}
			}
			if ( ! empty( $current['manager_canceled'] ) || ( 'moved' === ( $current['closure_action'] ?? '' ) && $origin === $date ) ) {
				return 'stale';
			}
			if ( $request_token ) {
				if ( ! empty( $current['handled_at'] ) || 'move_request' !== ( $current['closure_action'] ?? '' )
					|| ! hash_equals( bakery_ordering_standing_review_token( array( $date, $current ) ), $request_token ) ) {
					return 'stale';
				}
				$new_date = $current['requested_date'] ?? '';
			}
		} elseif ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return 'stale';
		}
		if ( 'move' === $action ) {
			$new_date = bakery_ordering_clean_product_date( $new_date );
			$links = $standing ? (array) get_post_meta( $id, '_bo_fulfilled_orders', true ) : array();
			if ( ! $new_date || $new_date === $date || $new_date < $now->format( 'Y-m-d' ) || bakery_ordering_is_closed( $new_date ) || ( $standing && ! empty( $links[ $new_date ] ) ) ) {
				return 'invalid_date';
			}
			if ( $calendar_move && $standing ) {
				if ( ! bakery_ordering_calendar_standing_weekdays_available( $record['delivery']['items'], $new_date ) ) {
					return 'product_unavailable';
				}
				$cutoff = bakery_ordering_get_cutoff( $new_date );
				if ( ! $cutoff || $now >= $cutoff ) {
					return 'invalid_date';
				}
				foreach ( bakery_ordering_get_deliveries( $owner, $new_date, $new_date ) as $destination ) {
					if ( (int) $destination['standing_order']->ID === $id && ! $destination['skipped'] ) {
						return 'date_occupied';
					}
				}
			}
		}
		$old_label = bakery_ordering_standing_date_label( $date, 'l, F j, Y' );
		$new_label = 'move' === $action ? bakery_ordering_standing_date_label( $new_date, 'l, F j, Y' ) : '';
		$messages = array(
			'cancel' => sprintf( 'Your %s delivery scheduled for %s has been canceled because Hos Bakery is closed for %s.', $name, $old_label, $label ),
			'move' => sprintf( 'Your %s delivery scheduled for %s has been moved to %s because Hos Bakery is closed for %s.', $name, $old_label, $new_label, $label ),
			'notice' => sprintf( 'Hos Bakery is closed for %s on %s. Your %s delivery cannot go out on that date. Please contact us to discuss the next steps.', $label, $old_label, $name ),
		);
		$message = $messages[ $action ];
		if ( $calendar_move ) {
			$message = sprintf( 'Your %s delivery has been moved from %s to %s as approved.', $name, $old_label, $new_label );
		}
		$titles = array(
			'cancel' => 'Bakery canceled your delivery',
			'move' => 'Bakery moved your delivery',
			'notice' => 'Bakery closure notice',
		);
		$request = bakery_ordering_customer_closure_request( $target, $date, $order );
		$approved_cancel = 'cancel' === $action && 'cancel' === ( $request['decision'] ?? '' );
		$approved_move = ! $calendar_move && 'move' === $action && ( $request_token || (
			'move' === ( $request['decision'] ?? '' ) && $new_date === ( $request['new_date'] ?? '' )
		) );
		$title = $titles[ $action ];
		if ( $approved_cancel ) {
			$title = 'Cancellation request approved';
			$message = 'The bakery approved your request to cancel this delivery. ' . $message;
		} elseif ( $approved_move ) {
			$title = 'Delivery date request approved';
			$message = 'The bakery approved your requested delivery date. ' . $message;
		}

		if ( $standing ) {
			$entry = array_merge( $current, array( 'handled_by' => get_current_user_id(), 'handled_at' => $now->format( DATE_ATOM ), 'manager_note' => $note ) );
			$operations = array( 'cancel' => 'closure_canceled_by_manager', 'move' => $calendar_move ? 'calendar_moved_by_manager' : 'closure_moved_by_manager', 'notice' => 'closure_notice_sent' );
			if ( 'cancel' === $action ) {
				$entry['closure_action'] = 'skip';
				$entry['skip'] = true;
				$entry['manager_canceled'] = true;
			} elseif ( 'move' === $action ) {
				$entry['closure_action'] = 'moved';
				$entry['skip'] = true;
				$entry['moved_to'] = $new_date;
				$entry['moved_items'] = $record['delivery']['items'];
			} else {
				// A notice must leave any customer request open for a decision.
				$entry = $current;
				$entry['notice_sent_at'] = $now->format( DATE_ATOM );
			}
			$overrides[ $origin ] = $entry;
			$saved = bakery_ordering_write_standing_order_change( $id, '_bo_overrides', $overrides, $operations[ $action ], get_current_user_id(), $now, array( 'date' => $date, 'note' => $note, 'moved_to' => $new_date ) );
			$customer = get_userdata( $owner );
			$address = $customer ? $customer->user_email : '';
		} else {
			$saved = true;
			if ( 'move' === $action ) {
				$order->update_meta_data( '_bo_delivery_date', $new_date );
				$order->save();
			} elseif ( 'cancel' === $action ) {
				$saved = $order->update_status( 'cancelled', 'Bakery canceled delivery because the shop is closed.' );
			} elseif ( 'notice' === $action ) {
				$order->update_meta_data( '_bo_closure_notice_at', $now->format( DATE_ATOM ) );
				$order->save();
			}
			if ( $saved ) {
				$saved = (bool) $order->add_order_note( $message . ( $note ? "\nManager note: " . $note : '' ), false, true );
			}
			$address = $order->get_billing_email();
			if ( ! is_email( $address ) && $order->get_customer_id() ) {
				$customer = get_userdata( $order->get_customer_id() );
				$address = $customer ? $customer->user_email : '';
			}
		}
		if ( ! $saved ) {
			return 'save_failed';
		}
		return array(
			'notice' => 'closure_' . $action,
			'subject' => $title,
			'message' => $message . ( $note ? "\n\nBakery note:\n" . $note : '' ),
			'address' => $address,
			'customer_id' => $record['row']['customer_id'],
			'notification_type' => $calendar_move ? 'delivery_moved' : ( $approved_cancel || $approved_move ? 'closure_request_approved' : array( 'cancel' => 'closure_canceled', 'move' => 'closure_moved', 'notice' => 'closure_notice' )[ $action ] ),
			'notification_url' => $standing ? bakery_ordering_customer_delivery_url( $id, 'move' === $action ? $new_date : $date ) : $order->get_view_order_url(),
			'notification_key' => implode( ':', array( $calendar_move ? 'calendar' : 'closure', $target['source'], $id, $date, $action, $new_date, hash( 'sha256', $note ) ) ),
			'email' => ! $calendar_move && ( ! $standing || 'cancel' !== $action || $email ),
		);
	} );
}

function bakery_ordering_manager_closure_nonce( $target, $action ) {
	return implode( ':', array( 'bakery_ordering_closure', $target['source'], $target['order_id'], $target['delivery_date'] ?? '', $action ) );
}

function bakery_ordering_handle_manager_closure() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( esc_html__( 'You do not have permission to resolve closures.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$target = bakery_ordering_manager_incoming_target( $_POST );
	$action = bakery_ordering_customer_input( $_POST, 'closure_action' );
	if ( ! $target || ! in_array( $action, array( 'cancel', 'move', 'notice' ), true ) || ( 'standing' === $target['source'] && ! bakery_ordering_can_manage_standing_orders() ) ) {
		wp_die( esc_html__( 'Invalid closure action.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( bakery_ordering_manager_closure_nonce( $target, $action ) );
	if ( '1' !== bakery_ordering_customer_input( $_POST, 'confirm' ) ) {
		wp_die( esc_html__( 'Please confirm the closure action.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	$result = bakery_ordering_manager_resolve_closure(
		$target, $action,
		bakery_ordering_customer_input( $_POST, 'new_date' ),
		sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'manager_note' ) ),
		'1' === bakery_ordering_customer_input( $_POST, 'email_customer' )
	);
	if ( is_array( $result ) ) {
		if ( 'woocommerce' === $target['source'] ) {
			$labels = array( 'cancel' => 'Delivery canceled by bakery for closure', 'move' => 'Delivery moved by bakery', 'notice' => 'Closure notice sent for' );
			$record = bakery_ordering_manager_incoming_record( $target );
			if ( $record ) {
				bakery_ordering_record_manager_event( $labels[ $action ], $record['row']['name'], bakery_ordering_manager_url( 'manager-incoming', $target ) );
			}
		}
		$sent = ! $result['email'] || ( is_email( $result['address'] ) && wp_mail( $result['address'], $result['subject'], $result['message'] ) );
		bakery_ordering_notify_customer( $result['customer_id'], $result['notification_type'], $result['subject'], $result['message'], $result['notification_url'], $result['notification_key'], $result['email'] && $sent );
		$result = $result['notice'] . ( $sent ? '' : '_mail_failed' );
	}
	$return_to_conflicts = '1' === bakery_ordering_customer_input( $_POST, 'return_to_conflicts' ) && 0 === strpos( $result, 'closure_' );
	$url = $return_to_conflicts
		? bakery_ordering_manager_url( 'manager-conflicts', array( 'bo_result' => $result ) )
		: bakery_ordering_manager_url( 'manager-incoming', $target + array( 'bo_result' => $result ) );
	wp_safe_redirect( $url, 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_manager_closure', 'bakery_ordering_handle_manager_closure' );
add_action( 'admin_post_nopriv_bakery_ordering_manager_closure', 'bakery_ordering_handle_manager_closure' );

function bakery_ordering_handle_calendar_move() {
	$background = '1' === bakery_ordering_customer_input( $_POST, 'background' ) || '1' === bakery_ordering_customer_input( $_POST, 'defer_notify' );
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		if ( $background ) {
			wp_send_json_error( array( 'message' => 'Your manager session has expired. Sign in and try again.' ), 403 );
		}
		wp_die( esc_html__( 'Manager access is required.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	if ( $background && ! wp_verify_nonce( bakery_ordering_customer_input( $_POST, '_wpnonce' ), 'bakery_ordering_calendar_move' ) ) {
		wp_send_json_error( array( 'message' => 'The calendar session expired. Reload the calendar and try again.' ), 403 );
	}
	check_admin_referer( 'bakery_ordering_calendar_move' );
	$source = bakery_ordering_customer_input( $_POST, 'source' );
	$id = absint( bakery_ordering_customer_input( $_POST, 'order_id' ) );
	$old_date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'delivery_date' ) );
	$target = 'weekly' === $source && $id && $old_date ? array( 'source' => 'weekly', 'order_id' => $id, 'delivery_date' => $old_date ) : bakery_ordering_manager_incoming_target( $_POST );
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'new_date' ) );
	if ( ! $target || ! $date || '1' !== bakery_ordering_customer_input( $_POST, 'customer_approved' ) ) {
		if ( $background ) {
			wp_send_json_error( array( 'message' => 'The order or destination date was missing.' ), 400 );
		}
		wp_die( esc_html__( 'Confirm customer approval and choose a delivery date.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}
	$linked = 'standing' === $source && $id && $old_date && ! empty( ( (array) get_post_meta( $id, '_bo_fulfilled_orders', true ) )[ $old_date ] );
	$previous_override = 'standing' === $source ? (array) get_post_meta( $id, '_bo_overrides', true ) : array();
	$result = $target && ( 'weekly' === $source || $linked )
		? bakery_ordering_calendar_move_linked( $source, $id, $old_date, $date )
		: bakery_ordering_manager_resolve_closure( $target, 'move', $date, '', false, '', true );
	if ( is_array( $result ) ) {
		$defer = '1' === bakery_ordering_customer_input( $_POST, 'defer_notify' );
		$undo_token = '';
		if ( $defer ) {
			$undo_token = bakery_ordering_calendar_queue_notice( $result, $source, $id, $old_date, $date, $previous_override );
		} else {
			bakery_ordering_notify_customer( $result['customer_id'], $result['notification_type'], $result['subject'], $result['message'], $result['notification_url'], $result['notification_key'] );
		}
		bakery_ordering_record_manager_event( 'Delivery moved by bakery', $result['message'], bakery_ordering_manager_calendar_url( $date ) );
		$result = 'moved';
	}
	$calendar_day = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'calendar_day' ) );
	if ( $background ) {
		$errors = array(
			'invalid_date' => 'That delivery date is closed, in the past, or past the standing order cutoff.',
			'product_unavailable' => 'One or more products are unavailable on the selected weekday.',
			'date_occupied' => 'This standing order already has a delivery on the selected date.',
			'stale' => 'The order changed or is no longer eligible to move.',
			'busy' => 'This order is being updated. Try the drop again.',
			'save_failed' => 'WordPress could not save the delivery date.',
		);
		if ( 'moved' !== $result ) {
			wp_send_json_error( array( 'message' => $errors[ $result ] ?? 'This delivery cannot be moved.' ), 409 );
		}
		wp_send_json_success( array(
			'result' => $result,
			'calendar_url' => wp_make_link_relative( bakery_ordering_manager_calendar_url( $calendar_day ?: $date, array( 'bo_calendar_move' => $result ) ) ),
		) + ( ! empty( $undo_token ) ? array(
			'undo_token' => $undo_token, 'old_date' => $old_date, 'new_date' => $date,
			'customer_name' => bakery_ordering_calendar_move_customer_name( $source, $id ),
		) : array() ) );
	}
	wp_safe_redirect( bakery_ordering_manager_calendar_url( $calendar_day ?: $date, array( 'bo_calendar_move' => $result ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_calendar_move', 'bakery_ordering_handle_calendar_move' );
add_action( 'admin_post_nopriv_bakery_ordering_calendar_move', 'bakery_ordering_handle_calendar_move' );

function bakery_ordering_manager_closure_fields( $target, $action ) {
	wp_nonce_field( bakery_ordering_manager_closure_nonce( $target, $action ) );
	foreach ( $target + array( 'action' => 'bakery_ordering_manager_closure', 'closure_action' => $action ) as $key => $value ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( $value ) );
	}
}
