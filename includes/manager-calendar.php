<?php
/** Manager calendar and confirmed closure changes. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exclude canceled occurrences before building calendar cards and totals. */
function bakery_ordering_manager_calendar_rows( $from, $to ) {
	return array_values( array_filter( bakery_ordering_manager_plan_rows( $from, $to ), static function ( $row ) {
		return empty( $row['delivery_canceled'] ) && ! ( ! empty( $row['closure_resolved'] ) && empty( $row['items'] ) );
	} ) );
}

function bakery_ordering_manager_calendar_url( $date, $args = array() ) {
	return bakery_ordering_manager_url( 'manager-calendar', array( 'month' => substr( $date, 0, 7 ), 'day' => $date ) + $args ) . '#bo-manager-calendar-day';
}

/** Build the calendar window and navigation using site-local dates. */
function bakery_ordering_manager_calendar_window( $query, $today ) {
	$view = 'month' === bakery_ordering_customer_input( $query, 'cal_view' ) ? 'month' : 'week';
	$anchor = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $query, 'week' ) );
	$selected = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $query, 'day' ) );
	$month = bakery_ordering_customer_input( $query, 'month' );
	$fallback = $view === 'week' && $anchor ? $anchor : ( $selected ?: $today );
	$first_day = bakery_ordering_plan_date( $month . '-01', substr( $fallback, 0, 7 ) . '-01' );
	$first = new DateTimeImmutable( $first_day, wp_timezone() );
	$last = $first->modify( 'last day of this month' );
	$last_day = $last->format( 'Y-m-d' );
	if ( ! $selected || $selected < $first_day || $selected > $last_day ) {
		$selected = $today >= $first_day && $today <= $last_day ? $today : $first_day;
	}
	$anchor = $anchor ?: $selected;
	$anchor_date = new DateTimeImmutable( $anchor, wp_timezone() );
	$week_start = $anchor_date->modify( '-' . $anchor_date->format( 'w' ) . ' days' );
	$week_end = $week_start->modify( '+6 days' );
	$week_days = array();
	for ( $i = 0; $i < 7; ++$i ) {
		$day = $week_start->modify( '+' . $i . ' days' );
		$week_days[] = array( 'date' => $day->format( 'Y-m-d' ), 'day' => $day );
	}
	$start = $week_start->format( 'Y-m-d' );
	$end = $week_end->format( 'Y-m-d' );
	$week_label = $week_start->format( 'Y-m' ) === $week_end->format( 'Y-m' )
		? wp_date( 'M j', $week_start->getTimestamp() ) . ' – ' . wp_date( 'j, Y', $week_end->getTimestamp() )
		: wp_date( 'M j' . ( $week_start->format( 'Y' ) !== $week_end->format( 'Y' ) ? ', Y' : '' ), $week_start->getTimestamp() ) . ' – ' . wp_date( 'M j, Y', $week_end->getTimestamp() );

	// Preserve additional calendar filter parameters on navigation.
	$filters = array();
	foreach ( array( 'filter', 'search', 's' ) as $key ) {
		$value = bakery_ordering_customer_input( $query, $key );
		if ( '' !== $value ) {
			$filters[ $key ] = sanitize_text_field( $value );
		}
	}
	$url = static function ( $date, $mode ) use ( $filters ) {
		return bakery_ordering_manager_url( 'manager-calendar', array(
			'month' => substr( $date, 0, 7 ), 'day' => $date, 'week' => $date, 'cal_view' => $mode,
		) + $filters );
	};
	$current = $view === 'week' ? $anchor : $selected;
	$prev = $view === 'week' ? $anchor_date->modify( '-7 days' ) : $first->modify( '-1 month' );
	$next = $view === 'week' ? $anchor_date->modify( '+7 days' ) : $first->modify( '+1 month' );
	return array(
		'cal_view' => $view, 'first_day' => $first_day, 'first' => $first, 'last' => $last,
		'last_day' => $last_day, 'selected' => $selected, 'week_start' => $week_start,
		'week_end' => $week_end, 'week_days' => $week_days, 'week_label' => $week_label,
		'from' => 'week' === $view ? $start : $first_day, 'to' => 'week' === $view ? $end : $last_day,
		'prev_url' => $url( $prev->format( 'Y-m-d' ), $view ),
		'next_url' => $url( $next->format( 'Y-m-d' ), $view ),
		'today_url' => $url( $today, $view ),
		'month_view_url' => $url( $current, 'month' ), 'week_view_url' => $url( $current, 'week' ),
	);
}

function bakery_ordering_calendar_move_customer_name( $source, $id ) {
	$customer = 'woocommerce' === $source && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
	if ( $customer ) {
		return $customer->get_billing_company() ?: $customer->get_formatted_billing_full_name();
	}
	$user = get_userdata( (int) get_post_meta( $id, '_bo_customer_id', true ) );
	return $user ? $user->display_name : '';
}

/** Serialize notice consumption and updates to the pending-token index. */
function bakery_ordering_calendar_notice_lock( $callback ) {
	global $wpdb;
	$lock = 'bakery_calendar_notices_' . md5( DB_NAME . $wpdb->posts );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
		return false;
	}
	try {
		return $callback();
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

function bakery_ordering_calendar_queue_notice( $notice, $source, $id, $old_date, $new_date, $overrides ) {
	$token = wp_generate_password( 32, false );
	$payload = array(
		'notice' => $notice, 'source' => $source, 'order_id' => $id,
		'old_date' => $old_date, 'new_date' => $new_date,
		'user_id' => get_current_user_id(), 'created_at' => time(), 'overrides' => $overrides,
	);
	$queued = bakery_ordering_calendar_notice_lock( static function () use ( $token, $payload ) {
		if ( ! set_transient( 'bo_move_notice_' . $token, $payload, 10 * MINUTE_IN_SECONDS ) ) {
			return false;
		}
		$tokens = (array) get_option( 'bakery_ordering_pending_move_notices', array() );
		$tokens[ $token ] = time();
		update_option( 'bakery_ordering_pending_move_notices', $tokens, false );
		return true;
	} );
	if ( ! $queued ) {
		bakery_ordering_calendar_send_notice( $notice );
		return '';
	}
	return $token;
}

function bakery_ordering_calendar_send_notice( $notice ) {
	bakery_ordering_notify_customer( $notice['customer_id'], $notice['notification_type'], $notice['subject'], $notice['message'], $notice['notification_url'], $notice['notification_key'] );
}

function bakery_ordering_calendar_consume_notice( $token, $undo = false, $automatic = false ) {
	return bakery_ordering_calendar_notice_lock( static function () use ( $token, $undo, $automatic ) {
		$payload = get_transient( 'bo_move_notice_' . $token );
		if ( ! is_array( $payload ) || ( ! $automatic && (int) $payload['user_id'] !== get_current_user_id() ) ) {
			return false;
		}
		if ( $automatic && time() - $payload['created_at'] < 15 ) {
			return false;
		}
		if ( $undo ) {
			$source = $payload['source'];
			$id = $payload['order_id'];
			$old = $payload['old_date'];
			$new = $payload['new_date'];
			$linked = 'standing' === $source && ! empty( ( (array) get_post_meta( $id, '_bo_fulfilled_orders', true ) )[ $new ] );
			$target = array( 'source' => $source, 'order_id' => $id );
			if ( 'standing' === $source ) {
				$target['delivery_date'] = $new;
			}
			$result = 'weekly' === $source || $linked
				? bakery_ordering_calendar_move_linked( $source, $id, $new, $old )
				: bakery_ordering_manager_resolve_closure( $target, 'move', $old, '', false, '', true );
			if ( ! is_array( $result ) ) {
				return false;
			}
			if ( 'standing' === $source ) {
				$changes = (array) get_post_meta( $id, '_bo_overrides', true );
				foreach ( $changes as $origin => $change ) {
					if ( 'moved' !== ( $change['closure_action'] ?? '' ) || $old !== ( $change['moved_to'] ?? '' ) ) {
						continue;
					}
					if ( isset( $payload['overrides'][ $origin ] ) ) {
						$changes[ $origin ] = $payload['overrides'][ $origin ];
					} else {
						unset( $changes[ $origin ] );
					}
				}
				update_post_meta( $id, '_bo_overrides', wp_slash( $changes ) );
			}
		} else {
			bakery_ordering_calendar_send_notice( $payload['notice'] );
		}
		delete_transient( 'bo_move_notice_' . $token );
		$tokens = (array) get_option( 'bakery_ordering_pending_move_notices', array() );
		unset( $tokens[ $token ] );
		update_option( 'bakery_ordering_pending_move_notices', $tokens, false );
		return true;
	} );
}

function bakery_ordering_calendar_notice_action() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_send_json_error( array( 'message' => 'Manager access is required.' ), 403 );
	}
	if ( ! wp_verify_nonce( bakery_ordering_customer_input( $_POST, '_wpnonce' ), 'bakery_ordering_calendar_notice' ) ) {
		wp_send_json_error( array( 'message' => 'The calendar session expired. Reload and try again.' ), 403 );
	}
	$token = bakery_ordering_customer_input( $_POST, 'undo_token' );
	$undo = 'admin_post_bakery_ordering_calendar_move_undo' === current_action();
	if ( ! preg_match( '/^[a-zA-Z0-9]{32}$/', $token ) || ! bakery_ordering_calendar_consume_notice( $token, $undo ) ) {
		wp_send_json_error( array( 'message' => 'This move can no longer be changed.' ), 409 );
	}
	wp_send_json_success();
}
add_action( 'admin_post_bakery_ordering_calendar_move_undo', 'bakery_ordering_calendar_notice_action' );
add_action( 'admin_post_bakery_ordering_calendar_move_notify', 'bakery_ordering_calendar_notice_action' );

function bakery_ordering_calendar_flush_notices() {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'manager-calendar' !== bakery_ordering_customer_input( $_GET, 'view' ) || ! bakery_ordering_can_manage_orders() ) {
		return;
	}
	foreach ( (array) get_option( 'bakery_ordering_pending_move_notices', array() ) as $token => $created ) {
		if ( time() - $created >= 15 ) {
			bakery_ordering_calendar_consume_notice( $token, false, true );
		}
	}
}
add_action( 'wp', 'bakery_ordering_calendar_flush_notices' );

function bakery_ordering_handle_calendar_skip_delivery() {
	$background = '1' === bakery_ordering_customer_input( $_POST, 'background' );
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_send_json_error( array( 'message' => 'Manager access is required.' ), 403 );
	}
	if ( ! wp_verify_nonce( bakery_ordering_customer_input( $_POST, '_wpnonce' ), 'bakery_ordering_calendar_skip_delivery' ) ) {
		wp_send_json_error( array( 'message' => 'The calendar session expired.' ), 403 );
	}
	$source = bakery_ordering_customer_input( $_POST, 'source' );
	$id = absint( bakery_ordering_customer_input( $_POST, 'order_id' ) );
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'delivery_date' ) );
	if ( 'woocommerce' === $source && $id && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( $id );
		if ( $order ) {
			$standing_id = absint( $order->get_meta( '_bo_standing_order_id' ) );
			$weekly_id = absint( $order->get_meta( '_bo_weekly_order_id' ) );
			if ( $standing_id || $weekly_id ) {
				$source = $standing_id ? 'standing' : 'weekly';
				$id = $standing_id ?: $weekly_id;
				$date = bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
			}
		}
	}
	$types = array( 'standing' => 'bo_standing_order', 'weekly' => 'bo_weekly_order' );
	if ( ! $background || ! $date || ! $id || ! isset( $types[ $source ] ) || $types[ $source ] !== get_post_type( $id ) ) {
		wp_send_json_error( array( 'message' => 'Invalid delivery.' ), 400 );
	}
	$customer = (int) get_post_meta( $id, '_bo_customer_id', true );
	$ok = $customer && bakery_ordering_with_standing_customer_lock( $customer, static function () use ( $source, $id, $date, $customer ) {
		if ( 'standing' === $source ) {
			$record = bakery_ordering_manager_incoming_record( array( 'source' => 'standing', 'order_id' => $id, 'delivery_date' => $date ) );
			if ( ! $record || 'delivered' === $record['row']['fulfillment'] ) {
				return false;
			}
			$changes = (array) get_post_meta( $id, '_bo_overrides', true );
			$origin = $date;
			foreach ( $changes as $source_date => $change ) {
				if ( 'moved' === ( $change['closure_action'] ?? '' ) && $date === ( $change['moved_to'] ?? '' ) ) {
					$origin = $source_date;
					break;
				}
			}
			if ( $record['order'] && ! $record['order']->update_status( 'cancelled', 'Bakery canceled this delivery.' ) ) {
				return false;
			}
			if ( $record['order'] ) {
				$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
				unset( $links[ $date ] );
				update_post_meta( $id, '_bo_fulfilled_orders', $links );
			}
			$changes[ $origin ] = array_merge( $changes[ $origin ] ?? array(), array(
				'closure_action' => 'skip', 'skip' => true, 'manager_canceled' => true,
				'handled_by' => get_current_user_id(), 'handled_at' => bakery_ordering_now()->format( DATE_ATOM ),
			) );
			return bakery_ordering_write_standing_order_change( $id, '_bo_overrides', $changes, 'calendar_canceled_by_manager', get_current_user_id(), bakery_ordering_now(), array( 'date' => $date ) );
		}
		if ( ! bakery_ordering_weekly_record_status_valid( $id ) || $date !== get_post_meta( $id, '_bo_delivery_date', true )
			|| ! in_array( get_post_meta( $id, '_bo_status', true ), array( 'submitted', 'pending_late_approval', 'confirmed' ), true ) ) {
			return false;
		}
		$wc_id = (int) get_post_meta( $id, '_bo_woocommerce_order_id', true );
		$order = $wc_id && function_exists( 'wc_get_order' ) ? wc_get_order( $wc_id ) : null;
		if ( $wc_id && ( ! $order || $id !== (int) $order->get_meta( '_bo_weekly_order_id' ) || $customer !== (int) $order->get_customer_id()
			|| 'bo-fulfillment' !== $order->get_status() || ! $order->update_status( 'cancelled', 'Bakery canceled this delivery.' ) ) ) {
			return false;
		}
		return false !== update_post_meta( $id, '_bo_status', 'cancelled' );
	} );
	if ( ! $ok ) {
		wp_send_json_error( array( 'message' => 'This delivery could not be canceled.' ), 409 );
	}
	wp_send_json_success();
}
add_action( 'admin_post_bakery_ordering_calendar_skip_delivery', 'bakery_ordering_handle_calendar_skip_delivery' );

/** Normalize catalog IDs, Woo item IDs and calendar item keys without accepting invalid quantities. */
function bakery_ordering_calendar_edit_quantities( $input ) {
	if ( is_string( $input ) ) {
		$input = json_decode( $input, true );
	}
	if ( ! is_array( $input ) || ! $input ) {
		return new WP_Error( 'invalid_items', 'Provide order items and quantities.' );
	}
	$items = array();
	$positive = false;
	foreach ( $input as $key => $quantity ) {
		$key = (string) $key;
		$kind = 'auto';
		if ( preg_match( '/^bakery:(\d+)(?::.*)?$/D', $key, $match ) ) {
			$kind = 'catalog';
			$key = $match[1];
		} elseif ( preg_match( '/^woocommerce:(\d+)(?::.*)?$/D', $key, $match ) ) {
			$kind = 'product';
			$key = $match[1];
		} elseif ( preg_match( '/^item:(\d+)$/D', $key, $match ) ) {
			$kind = 'item';
			$key = $match[1];
		}
		if ( ! ctype_digit( $key ) || ! absint( $key ) || ! is_numeric( $quantity ) || ! is_finite( (float) $quantity ) || (float) $quantity < 0 ) {
			return new WP_Error( 'invalid_items', 'Item IDs and quantities must be valid.' );
		}
		$id = absint( $key );
		$index = $kind . ':' . $id;
		if ( isset( $items[ $index ] ) ) {
			return new WP_Error( 'invalid_items', 'An item was specified more than once.' );
		}
		$qty = (float) $quantity;
		$items[ $index ] = array( 'kind' => $kind, 'id' => $id, 'qty' => floor( $qty ) === $qty ? (int) $qty : $qty );
		$positive = $positive || $qty > 0;
	}
	return $positive ? array_values( $items ) : new WP_Error( 'invalid_items', 'Keep at least one item with a quantity greater than zero.' );
}

/** Update production lines, retaining each existing line's unit subtotal and discounted total. */
function bakery_ordering_calendar_edit_wc_items( $order, $items, $customer, $catalog_only = false ) {
	$lines = $order->get_items();
	$catalog = $products = array();
	foreach ( $lines as $line_id => $line ) {
		$catalog_id = bakery_ordering_manager_item_catalog_id( $line );
		if ( $catalog_id ) {
			$catalog[ $catalog_id ][] = $line_id;
		}
		$products[ $line->get_product_id() ][] = $line_id;
	}
	$updates = $new = array();
	foreach ( $items as $item ) {
		$id = $item['id'];
		$kind = $item['kind'];
		$matches = array();
		if ( ! $catalog_only && in_array( $kind, array( 'auto', 'item' ), true ) && isset( $lines[ $id ] ) ) {
			$matches = array( $id );
		} elseif ( 'item' !== $kind && 'product' !== $kind && isset( $catalog[ $id ] ) ) {
			$matches = $catalog[ $id ];
		} elseif ( ! $catalog_only && in_array( $kind, array( 'auto', 'product' ), true ) && isset( $products[ $id ] ) ) {
			$matches = $products[ $id ];
		}
		if ( ! $matches && $catalog_only && in_array( $kind, array( 'auto', 'catalog' ), true ) ) {
			$new[ $id ] = $item['qty'];
			continue;
		}
		if ( 1 !== count( $matches ) || isset( $updates[ $matches[0] ] ) ) {
			throw new InvalidArgumentException( 'An item was not found or matches more than one line.' );
		}
		$updates[ $matches[0] ] = $item['qty'];
	}
	if ( $catalog_only ) {
		foreach ( $catalog as $line_ids ) {
			foreach ( $line_ids as $line_id ) {
				if ( ! array_key_exists( $line_id, $updates ) ) {
					$updates[ $line_id ] = 0;
				}
			}
		}
	}
	foreach ( $updates as $line_id => $qty ) {
		$line = $lines[ $line_id ];
		if ( $qty <= 0 ) {
			$order->remove_item( $line_id );
			continue;
		}
		$previous = $line->get_quantity();
		if ( $previous <= 0 ) {
			throw new InvalidArgumentException( 'A line has no unit price. Review the order first.' );
		}
		$subtotal = (float) $line->get_subtotal() / $previous * $qty;
		$total = (float) $line->get_total() / $previous * $qty;
		$line->set_quantity( $qty );
		$line->set_subtotal( wc_format_decimal( $subtotal, wc_get_price_decimals() ) );
		$line->set_total( wc_format_decimal( $total, wc_get_price_decimals() ) );
	}
	foreach ( $new as $id => $qty ) {
		if ( $qty <= 0 ) {
			continue;
		}
		$linked = absint( get_post_meta( $id, '_bo_woocommerce_product_id', true ) );
		$product = $linked ? wc_get_product( $linked ) : false;
		$price = bakery_ordering_standing_unit_price( $id, $customer );
		if ( ! $product || $id !== (int) $product->get_meta( '_bo_catalog_product_id' ) || null === $price || ! is_finite( (float) $price * $qty ) ) {
			throw new InvalidArgumentException( 'A new product needs a valid WooCommerce link and price.' );
		}
		$line = new WC_Order_Item_Product();
		$line->set_product( $product );
		$line->set_quantity( $qty );
		$amount = wc_format_decimal( $price * $qty, wc_get_price_decimals() );
		$line->set_subtotal( $amount );
		$line->set_total( $amount );
		$line->add_meta_data( '_bo_catalog_product_id', $id, true );
		$order->add_item( $line );
	}
}

function bakery_ordering_handle_calendar_edit_order() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders()
		|| ! check_ajax_referer( 'bakery_ordering_calendar_edit_order', '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Manager access and a current calendar session are required.' ), 403 );
	}
	$source = bakery_ordering_customer_input( $_POST, 'source' );
	$source = 'order' === $source ? 'woocommerce' : $source;
	$id = absint( bakery_ordering_customer_input( $_POST, 'order_id' ) );
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'delivery_date' ) );
	$note = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
	$raw = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();
	$items = bakery_ordering_calendar_edit_quantities( $raw );
	$types = array( 'standing' => 'bo_standing_order', 'weekly' => 'bo_weekly_order' );
	if ( ! $id || ! in_array( $source, array( 'standing', 'weekly', 'woocommerce' ), true )
		|| ( isset( $types[ $source ] ) && get_post_type( $id ) !== $types[ $source ] ) || ( 'standing' === $source && ! $date ) ) {
		wp_send_json_error( array( 'message' => 'Invalid order or delivery date.' ), 400 );
	}
	if ( is_wp_error( $items ) ) {
		wp_send_json_error( array( 'message' => $items->get_error_message() ), 400 );
	}
	$catalog_items = array();
	if ( 'woocommerce' !== $source ) {
		foreach ( $items as $item ) {
			if ( ! in_array( $item['kind'], array( 'auto', 'catalog' ), true ) || 'bo_product' !== get_post_type( $item['id'] ) || isset( $catalog_items[ $item['id'] ] ) ) {
				wp_send_json_error( array( 'message' => 'Invalid or duplicate catalog product.' ), 400 );
			}
			$catalog_items[ $item['id'] ] = $item['qty'];
		}
	}
	$wc = 'woocommerce' === $source && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
	if ( 'woocommerce' === $source && ( ! $wc || ! is_a( $wc, 'WC_Order' ) ) ) {
		wp_send_json_error( array( 'message' => 'WooCommerce order not found.' ), 400 );
	}
	$customer = 'woocommerce' === $source ? (int) $wc->get_customer_id() : (int) get_post_meta( $id, '_bo_customer_id', true );
	$lock = $customer ?: 'calendar-edit-' . $source . '-' . $id;
	$result = bakery_ordering_with_standing_customer_lock( $lock, static function () use ( $source, $id, $date, $note, $items, $catalog_items, $wc, $customer ) {
		global $wpdb;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'save_failed', 'Could not start the order update.' );
		}
		$order = $wc;
		try {
			$now = bakery_ordering_now()->setTimezone( wp_timezone() );
			if ( 'standing' === $source ) {
				$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
				$entry = $overrides[ $date ] ?? array();
				$entry['items'] = array_filter( $catalog_items, static function ( $qty ) { return $qty > 0; } );
				$entry['manager_edited_at'] = $now->format( DATE_ATOM );
				$entry['manager_edited_by'] = get_current_user_id();
				if ( '' !== $note ) {
					$entry['manager_edit_note'] = $note;
				} else {
					unset( $entry['manager_edit_note'] );
				}
				unset( $entry['edited_by_customer'], $entry['customer_edited_at'] );
				$overrides[ $date ] = $entry;
				$link = absint( ( (array) get_post_meta( $id, '_bo_fulfilled_orders', true ) )[ $date ] ?? 0 );
				$order = $link && function_exists( 'wc_get_order' ) ? wc_get_order( $link ) : null;
				if ( ! bakery_ordering_write_standing_order_change( $id, '_bo_overrides', $overrides, 'delivery_edited_by_manager', get_current_user_id(), $now, array( 'date' => $date ) ) ) {
					throw new RuntimeException( 'Could not save the standing delivery.' );
				}
			} elseif ( 'weekly' === $source ) {
				$link = absint( get_post_meta( $id, '_bo_woocommerce_order_id', true ) ?: get_post_meta( $id, '_bo_wc_order_id', true ) );
				$order = $link && function_exists( 'wc_get_order' ) ? wc_get_order( $link ) : null;
				bakery_ordering_weekly_save( $id, array(
					'items' => array_filter( $catalog_items, static function ( $qty ) { return $qty > 0; } ),
					'manager_edited_at' => $now->format( DATE_ATOM ), 'manager_edited_by' => get_current_user_id(), 'manager_edit_note' => $note,
				) );
				delete_post_meta( $id, '_bo_edited_by_customer' );
				delete_post_meta( $id, '_bo_customer_edited_at' );
			}
			if ( 'woocommerce' !== $source && ! empty( $link ) && ( ! $order || ! is_a( $order, 'WC_Order' ) ) ) {
				throw new RuntimeException( 'The linked production order is unavailable.' );
			}
			if ( $order ) {
				if ( 'woocommerce' !== $source && $customer !== (int) $order->get_customer_id() ) {
					throw new RuntimeException( 'The linked production order belongs to another customer.' );
				}
				if ( 'woocommerce' !== $source ) {
					$link_key = 'standing' === $source ? '_bo_standing_order_id' : '_bo_weekly_order_id';
					$linked_id = (int) $order->get_meta( $link_key );
					$linked_date = $order->get_meta( '_bo_delivery_date' );
					if ( ( $linked_id && $id !== $linked_id ) || ( $date && $linked_date && $date !== $linked_date ) ) {
						throw new RuntimeException( 'The production link no longer matches this delivery.' );
					}
				}
				bakery_ordering_calendar_edit_wc_items( $order, $items, $customer, 'woocommerce' !== $source );
				$order->delete_meta_data( '_bo_edited_by_customer' );
				$order->delete_meta_data( '_bo_customer_edited_at' );
				if ( '' !== $note && ! $order->add_order_note( $note, false, true ) ) {
					throw new RuntimeException( 'Could not save the order note.' );
				}
				$order->calculate_totals();
				$order->save();
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Could not commit the order update.' );
			}
			return true;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			clean_post_cache( $id );
			if ( class_exists( 'WC_Cache_Helper' ) ) {
				WC_Cache_Helper::invalidate_cache_group( 'orders' );
			}
			return new WP_Error( 'save_failed', $error instanceof InvalidArgumentException ? $error->getMessage() : 'The order could not be updated. Review the production order and try again.' );
		}
	} );
	if ( is_wp_error( $result ) || 'busy' === $result ) {
		wp_send_json_error( array( 'message' => is_wp_error( $result ) ? $result->get_error_message() : 'This order is being updated. Try again.' ), 409 );
	}
	wp_send_json_success( array( 'message' => 'Order updated.' ) );
}
add_action( 'admin_post_bakery_ordering_calendar_edit_order', 'bakery_ordering_handle_calendar_edit_order' );

/** Lightweight customer choices for the calendar's duplicate dialog. */
function bakery_ordering_manager_calendar_customers() {
	if ( ! bakery_ordering_can_manage_orders() ) {
		return array();
	}
	$customers = array();
	foreach ( get_users( array( 'fields' => 'ID', 'meta_key' => bakery_ordering_customer_meta_key() ) ) as $id ) {
		$customers[] = array( 'id' => (int) $id, 'name' => bakery_ordering_standing_customer_label( $id ) );
	}
	usort( $customers, static function ( $a, $b ) {
		return strnatcasecmp( $a['name'], $b['name'] ) ?: ( $a['id'] <=> $b['id'] );
	} );
	return $customers;
}

/** Duplicate catalog quantities into a standing, weekly, or one-off order. */
function bakery_ordering_handle_calendar_duplicate_order() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders()
		|| ! check_ajax_referer( 'bakery_ordering_calendar_duplicate_order', '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Manager access and a current calendar session are required.' ), 403 );
	}
	$source = bakery_ordering_customer_input( $_POST, 'source' );
	$id = absint( bakery_ordering_customer_input( $_POST, 'order_id' ) );
	$raw_date = bakery_ordering_customer_input( $_POST, 'source_date' );
	$date = bakery_ordering_clean_product_date( $raw_date );
	$customer = absint( bakery_ordering_customer_input( $_POST, 'target_customer_id' ) );
	$target = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'target_date' ) );
	$types = array( 'weekly' => 'bo_weekly_order', 'standing' => 'bo_standing_order' );
	if ( ! $id || ! in_array( $source, array( 'weekly', 'standing', 'woocommerce', 'order' ), true )
		|| ( isset( $types[ $source ] ) && get_post_type( $id ) !== $types[ $source ] )
		|| ( '' !== $raw_date && ! $date ) || ! $customer || ! get_userdata( $customer ) || ! $target ) {
		wp_send_json_error( array( 'message' => 'Choose a valid source, customer, and delivery date.' ), 400 );
	}
	$type = bakery_ordering_customer_input( $_POST, 'target_order_type' );
	$type = $type ?: ( 'standing' === $source ? 'standing' : ( 'weekly' === $source ? 'weekly' : 'one_off' ) );
	$days = isset( $_POST['weekdays'] ) && is_array( $_POST['weekdays'] ) ? wp_unslash( $_POST['weekdays'] ) : array();
	$weekdays = bakery_ordering_clean_weekdays( $days );
	$name = isset( $_POST['standing_name'] ) && is_string( $_POST['standing_name'] ) ? sanitize_text_field( wp_unslash( $_POST['standing_name'] ) ) : '';
	if ( ! in_array( $type, array( 'standing', 'weekly', 'one_off' ), true )
		|| ( 'standing' === $type && ( ! $weekdays || count( $weekdays ) !== count( $days ) ) ) ) {
		wp_send_json_error( array( 'message' => 'Choose a valid order type and delivery weekdays.' ), 400 );
	}

	$items = $icing = array();
	if ( 'weekly' === $source ) {
		$items = (array) get_post_meta( $id, '_bo_items', true );
		$icing = bakery_ordering_weekly_icing_quantities( $id );
		if ( ! array_filter( $items, static function ( $qty ) { return is_numeric( $qty ) && $qty > 0; } )
			&& function_exists( 'wc_get_order' ) ) {
			$linked_id = absint( get_post_meta( $id, '_bo_woocommerce_order_id', true ) ?: get_post_meta( $id, '_bo_wc_order_id', true ) );
			$order = $linked_id ? wc_get_order( $linked_id ) : false;
		}
	} elseif ( 'standing' === $source ) {
		$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
		if ( $date && isset( $overrides[ $date ]['items'] ) && is_array( $overrides[ $date ]['items'] ) ) {
			$items = $overrides[ $date ]['items'];
		} else {
			$base = (array) get_post_meta( $id, '_bo_items', true );
			// Standing quantities are stored by product and weekday.
			$weekday = strtolower( ( new DateTimeImmutable( $date ?: $target, wp_timezone() ) )->format( 'l' ) );
			foreach ( $base as $product => $quantity ) {
				$items[ $product ] = is_array( $quantity ) ? ( $quantity[ $weekday ] ?? 0 ) : $quantity;
			}
		}
	} elseif ( function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( $id );
	}
	if ( isset( $order ) && $order && is_a( $order, 'WC_Order' ) ) {
		$items = array();
		foreach ( $order->get_items() as $line ) {
			$product = bakery_ordering_manager_item_catalog_id( $line );
			$qty = $line->get_quantity();
			if ( $product && is_numeric( $qty ) && $qty > 0 ) {
				$items[ $product ] = ( $items[ $product ] ?? 0 ) + $qty;
				$quantity = $line->get_meta( '_bo_weekly_icing_quantity' );
				if ( '' !== $quantity ) {
					$icing[ $product ] = (int) $quantity;
				} elseif ( $line->get_meta( '_bo_weekly_include_icing' ) ) {
					$icing[ $product ] = -1;
				}
			}
		}
	}
	$clean = array();
	foreach ( $items as $product => $qty ) {
		$product = absint( $product );
		if ( $product && 'bo_product' === get_post_type( $product ) && is_numeric( $qty ) && is_finite( (float) $qty ) && $qty > 0 ) {
			$clean[ $product ] = 0 + $qty;
		}
	}
	if ( ! $clean ) {
		wp_send_json_error( array( 'message' => 'The source order has no catalog items to duplicate.' ), 400 );
	}
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	if ( 'standing' === $type ) {
		if ( ! bakery_ordering_can_access_wholesale( $customer ) ) {
			wp_send_json_error( array( 'message' => 'Standing orders require an approved wholesale customer.' ), 400 );
		}
		$standing_type = 'standing' === $source && 'weekly' === get_post_meta( $id, '_bo_order_type', true ) ? 'weekly' : 'daily';
		$billing = 'standing' === $source ? get_post_meta( $id, '_bo_billing', true ) : array();
		$billing = is_array( $billing ) && $billing ? $billing : bakery_ordering_standing_default_billing();
		$base = 'standing' === $source ? (array) get_post_meta( $id, '_bo_items', true ) : array();
		$matrix = array();
		foreach ( $clean + $base as $product => $quantity ) {
			$product = absint( $product );
			if ( ! $product || 'bo_product' !== get_post_type( $product ) ) {
				continue;
			}
			foreach ( $weekdays as $weekday ) {
				$matrix[ $product ][ $weekday ] = isset( $base[ $product ][ $weekday ] )
					? $base[ $product ][ $weekday ] : ( $clean[ $product ] ?? 0 );
			}
		}
		if ( ! array_filter( $matrix, static function ( $quantities ) {
			return (bool) array_filter( $quantities, static function ( $quantity ) { return is_numeric( $quantity ) && $quantity > 0; } );
		} ) ) {
			wp_send_json_error( array( 'message' => 'The selected weekdays have no product quantities.' ), 400 );
		}
		$schedule = bakery_ordering_validate_standing_schedule( $weekdays, $matrix, $standing_type );
		if ( is_wp_error( $schedule ) ) {
			wp_send_json_error( array( 'message' => $schedule->get_error_message() ), 400 );
		}
		$new_id = wp_insert_post( wp_slash( array(
			'post_type' => 'bo_standing_order', 'post_status' => 'publish',
			'post_title' => $name ?: 'Standing Order', 'post_author' => get_current_user_id(),
			'meta_input' => array(
				'_bo_status' => 'active', '_bo_customer_id' => $customer,
				'_bo_weekdays' => $schedule['weekdays'], '_bo_order_type' => $schedule['order_type'],
				'_bo_billing' => $billing, '_bo_items' => $schedule['items'], '_bo_start_date' => $target,
				'_bo_history' => bakery_ordering_standing_order_history( array(), 'manager_created', get_current_user_id(), $now ),
				'_bo_duplicated_from' => $source . ':' . $id,
			),
		) ), true );
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			wp_send_json_error( array( 'message' => 'The standing order could not be duplicated.' ), 500 );
		}
		wp_send_json_success( array( 'message' => 'Order duplicated.', 'order_id' => $new_id, 'target_date' => $target ) );
	}
	if ( 'one_off' === $type ) {
		if ( ! function_exists( 'wc_create_order' ) || ! function_exists( 'wc_get_product' ) ) {
			wp_send_json_error( array( 'message' => 'WooCommerce is required to create a one-off order.' ), 400 );
		}
		$lines = array();
		foreach ( $clean as $product => $quantity ) {
			$linked = absint( get_post_meta( $product, '_bo_woocommerce_product_id', true ) );
			$wc_product = $linked ? wc_get_product( $linked ) : false;
			$price = bakery_ordering_standing_unit_price( $product, $customer );
			if ( ! $wc_product || 'private' !== $wc_product->get_status() || $product !== absint( $wc_product->get_meta( '_bo_catalog_product_id' ) )
				|| null === $price || ! is_finite( $price * $quantity ) ) {
				wp_send_json_error( array( 'message' => 'A catalog product needs a valid WooCommerce link and price.' ), 400 );
			}
			$lines[] = array( $wc_product, $quantity, $price, $product );
		}
		$order = wc_create_order( array( 'customer_id' => $customer, 'created_via' => 'bakery-ordering-calendar' ) );
		if ( is_wp_error( $order ) || ! $order ) {
			wp_send_json_error( array( 'message' => 'The one-off order could not be created.' ), 500 );
		}
		try {
			foreach ( $lines as list( $product, $quantity, $price, $catalog_id ) ) {
				$item = new WC_Order_Item_Product();
				$item->set_product( $product );
				$item->set_quantity( $quantity );
				$amount = wc_format_decimal( $price * $quantity, wc_get_price_decimals() );
				$item->set_subtotal( $amount );
				$item->set_total( $amount );
				$item->add_meta_data( '_bo_catalog_product_id', $catalog_id, true );
				$order->add_item( $item );
			}
			$order->update_meta_data( '_bo_delivery_date', $target );
			$order->update_meta_data( '_bo_fulfillment_state', 'ready' );
			$order->update_meta_data( '_bo_fulfillment_status', 'confirmed' );
			$order->update_meta_data( '_bo_duplicated_from', $source . ':' . $id );
			$order->update_meta_data( '_bo_duplicated_by', get_current_user_id() );
			$order->set_status( 'bo-fulfillment' );
			$order->calculate_totals();
			if ( ! $order->save() ) {
				throw new RuntimeException( 'The one-off order could not be saved.' );
			}
		} catch ( Throwable $error ) {
			$order->delete( true );
			wp_send_json_error( array( 'message' => 'The one-off order could not be saved.' ), 500 );
		}
		wp_send_json_success( array( 'message' => 'Order duplicated.', 'order_id' => $order->get_id(), 'target_date' => $target ) );
	}
	$week = ( new DateTimeImmutable( $target, wp_timezone() ) )->modify( 'monday this week' )->format( 'Y-m-d' );
	$meta = array(
		'_bo_customer_id' => $customer, '_bo_delivery_date' => $target, '_bo_items' => $clean,
		'_bo_status' => 'submitted', '_bo_duplicated_from' => $source . ':' . $id,
		'_bo_duplicated_by' => get_current_user_id(), '_bo_week_key' => $week,
		'_bo_submitted_at' => $now->format( DATE_ATOM ),
	);
	if ( 'weekly' === $source && metadata_exists( 'post', $id, '_bo_icing' ) ) {
		$meta['_bo_icing'] = get_post_meta( $id, '_bo_icing', true );
	}
	if ( $icing ) {
		$icing = array_intersect_key( $icing, $clean );
		$meta['_bo_icing_quantities'] = $icing;
		$meta['_bo_icing_products'] = array_keys( $icing );
	}
	$new_id = wp_insert_post( array(
		'post_type' => 'bo_weekly_order', 'post_status' => 'publish', 'post_title' => 'Weekly Order Sheet',
		'meta_input' => wp_slash( $meta ),
	), true );
	if ( is_wp_error( $new_id ) || ! $new_id ) {
		wp_send_json_error( array( 'message' => 'The order could not be duplicated.' ), 500 );
	}
	wp_send_json_success( array( 'message' => 'Order duplicated.', 'order_id' => $new_id, 'target_date' => $target ) );
}
add_action( 'admin_post_bakery_ordering_calendar_duplicate_order', 'bakery_ordering_handle_calendar_duplicate_order' );

/** Check the catalog weekday settings for each product in a standing delivery. */
function bakery_ordering_calendar_standing_weekdays_available( $items, $date ) {
	$weekday = strtolower( ( new DateTimeImmutable( $date, wp_timezone() ) )->format( 'l' ) );
	foreach ( $items as $product_id => $quantity ) {
		if ( $quantity <= 0 || ! metadata_exists( 'post', $product_id, '_bo_available_weekdays' ) ) {
			continue;
		}
		$days = (array) get_post_meta( $product_id, '_bo_available_weekdays', true );
		if ( ! in_array( $weekday, array_map( 'strtolower', $days ), true ) ) {
			return false;
		}
	}
	return true;
}

/** Move a saved weekly or linked standing fulfillment order with its source record. */
function bakery_ordering_calendar_move_linked( $source, $id, $old_date, $new_date ) {
	if ( ! bakery_ordering_can_manage_orders() || ! in_array( $source, array( 'weekly', 'standing' ), true ) ) {
		return 'unavailable';
	}
	$customer = (int) get_post_meta( $id, '_bo_customer_id', true );
	if ( ! $customer ) {
		return 'stale';
	}
	return bakery_ordering_with_standing_customer_lock( $customer, static function () use ( $source, $id, $old_date, $new_date, $customer ) {
		global $wpdb;
		wp_cache_delete( $id, 'post_meta' );
		$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		if ( $customer !== (int) get_post_meta( $id, '_bo_customer_id', true ) || $old_date < $today
			|| ! $new_date || $new_date === $old_date || $new_date < $today || bakery_ordering_is_closed( $new_date ) ) {
			return 'invalid_date';
		}
		$links = array();
		$pending_weekly = false;
		if ( 'weekly' === $source ) {
			$status = get_post_meta( $id, '_bo_status', true );
			$pending_weekly = in_array( $status, array( 'submitted', 'pending_late_approval' ), true );
			if ( 'bo_weekly_order' !== get_post_type( $id ) || ! bakery_ordering_weekly_record_status_valid( $id )
				|| ( ! $pending_weekly && 'confirmed' !== $status ) || $old_date !== get_post_meta( $id, '_bo_delivery_date', true ) ) {
				return 'stale';
			}
			$wc_id = (int) get_post_meta( $id, '_bo_woocommerce_order_id', true );
			$order = $wc_id && function_exists( 'wc_get_order' ) ? wc_get_order( $wc_id ) : null;
			if ( ( $pending_weekly && $wc_id ) || ( ! $pending_weekly && ( ! $order || $id !== (int) $order->get_meta( '_bo_weekly_order_id' )
				|| $customer !== (int) $order->get_customer_id() || $old_date !== $order->get_meta( '_bo_delivery_date' ) ) ) ) {
				return 'stale';
			}
			if ( $new_date !== bakery_ordering_weekly_open_date( new DateTimeImmutable( $new_date, wp_timezone() ) ) ) {
				return 'invalid_date';
			}
			foreach ( (array) get_post_meta( $id, '_bo_items', true ) as $product => $quantity ) {
				if ( $quantity && bakery_ordering_weekly_product_exclusion( $product, $new_date ) ) {
					return 'product_unavailable';
				}
			}
		} else {
			$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
			if ( 'bo_standing_order' !== get_post_type( $id ) || ! empty( $links[ $new_date ] ) ) {
				return 'date_occupied';
			}
			$order = bakery_ordering_manager_linked_delivery_order( $id, $old_date, $customer, absint( $links[ $old_date ] ?? 0 ) );
			foreach ( bakery_ordering_get_deliveries( $customer, $new_date, $new_date ) as $delivery ) {
				if ( (int) $delivery['standing_order']->ID === $id && ! $delivery['skipped'] ) {
					return 'date_occupied';
				}
			}
			$statuses = (array) get_post_meta( $id, '_bo_delivery_status', true );
			if ( ! in_array( $statuses[ $old_date ] ?? 'confirmed', array( 'new', 'confirmed', 'flagged' ), true ) ) {
				return 'stale';
			}
		}
		if ( ! $pending_weekly && ( ! $order || 'bo-fulfillment' !== $order->get_status() || 'ready' !== $order->get_meta( '_bo_fulfillment_state' )
			|| ! in_array( $order->get_meta( '_bo_fulfillment_status' ) ?: 'confirmed', array( 'new', 'confirmed', 'flagged' ), true ) ) ) {
			return 'stale';
		}
		if ( 'standing' === $source ) {
			$items = array();
			foreach ( $order->get_items() as $line ) {
				$product_id = absint( $line->get_meta( '_bo_catalog_product_id' ) );
				if ( $product_id ) {
					$items[ $product_id ] = (int) $line->get_quantity();
				}
			}
			if ( ! bakery_ordering_calendar_standing_weekdays_available( $items, $new_date ) ) {
				return 'product_unavailable';
			}
		}
		$message = sprintf( 'Your delivery has been moved from %s to %s as approved.', bakery_ordering_format_calendar_date( $old_date ), bakery_ordering_format_calendar_date( $new_date ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 'save_failed';
		}
		try {
			if ( $order ) {
				$order->update_meta_data( '_bo_delivery_date', $new_date );
				$order->save();
				$order->read_meta_data( true );
				if ( $new_date !== $order->get_meta( '_bo_delivery_date' ) ) {
					throw new RuntimeException( 'Could not save delivery date.' );
				}
			}
			$now = bakery_ordering_now()->setTimezone( wp_timezone() );
			if ( 'weekly' === $source ) {
				$history = bakery_ordering_standing_order_history( get_post_meta( $id, '_bo_history', true ), 'calendar_moved_by_manager', get_current_user_id(), $now, array( 'date' => $old_date, 'moved_to' => $new_date ) );
				bakery_ordering_weekly_save( $id, array( 'delivery_date' => $new_date, 'history' => $history ) );
			} else {
				$items = array();
				foreach ( $order->get_items() as $line ) {
					$product = absint( $line->get_meta( '_bo_catalog_product_id' ) );
					if ( $product ) {
						$items[ $product ] = (int) $line->get_quantity();
					}
				}
				if ( ! $items ) {
					throw new RuntimeException( 'Missing standing delivery items.' );
				}
				$changes = (array) get_post_meta( $id, '_bo_overrides', true );
				$origin = $old_date;
				foreach ( $changes as $source_date => $change ) {
					if ( 'moved' === ( $change['closure_action'] ?? '' ) && $old_date === ( $change['moved_to'] ?? '' ) ) {
						$origin = $source_date;
						break;
					}
				}
				$changes[ $origin ] = array_merge( $changes[ $origin ] ?? array(), array(
					'closure_action' => 'moved', 'skip' => true, 'moved_to' => $new_date, 'moved_items' => $items,
					'handled_by' => get_current_user_id(), 'handled_at' => $now->format( DATE_ATOM ),
				) );
				if ( ! bakery_ordering_write_standing_order_change( $id, '_bo_overrides', $changes, 'calendar_moved_by_manager', get_current_user_id(), $now, array( 'date' => $old_date, 'moved_to' => $new_date ) ) ) {
					throw new RuntimeException( 'Could not save standing delivery.' );
				}
				$links[ $new_date ] = $links[ $old_date ];
				unset( $links[ $old_date ] );
				if ( ! update_post_meta( $id, '_bo_fulfilled_orders', $links ) ) {
					throw new RuntimeException( 'Could not update fulfillment link.' );
				}
				$statuses = (array) get_post_meta( $id, '_bo_delivery_status', true );
				if ( isset( $statuses[ $old_date ] ) ) {
					$statuses[ $new_date ] = $statuses[ $old_date ];
					unset( $statuses[ $old_date ] );
					if ( ! update_post_meta( $id, '_bo_delivery_status', $statuses ) ) {
						throw new RuntimeException( 'Could not update delivery status.' );
					}
				}
			}
			if ( ( $order && ! $order->add_order_note( $message, false, true ) ) || false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Could not commit delivery change.' );
			}
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			clean_post_cache( $id );
			if ( class_exists( 'WC_Cache_Helper' ) ) {
				WC_Cache_Helper::invalidate_cache_group( 'orders' );
			}
			return 'save_failed';
		}
		return array(
			'customer_id' => $customer, 'notification_type' => 'delivery_moved', 'subject' => 'Bakery moved your delivery',
			'message' => $message, 'notification_url' => 'standing' === $source ? bakery_ordering_customer_delivery_url( $id, $new_date ) : ( $order ? $order->get_view_order_url() : bakery_ordering_standing_url( 'weekly-order' ) ),
			'notification_key' => implode( ':', array( 'calendar', $source, $id, $old_date, $new_date ) ),
		);
	} );
}

function bakery_ordering_calendar_dozen_quantity( $item ) {
	$unit = strtolower( trim( $item['unit'] ) );
	if ( in_array( $unit, array( 'dozen', 'doz', 'dz' ), true ) ) {
		return $item['qty'];
	}
	return in_array( $unit, array( 'each', 'ea', 'individually' ), true ) ? $item['qty'] / 12 : 0;
}

function bakery_ordering_closure_revision( $closures ) {
	return bakery_ordering_standing_review_token( $closures );
}

function bakery_ordering_reload_closures_option() {
	wp_cache_delete( 'bakery_ordering_closures', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}

function bakery_ordering_closure_store( $before, $next ) {
	return $before === $next || update_option( 'bakery_ordering_closures', $next, false );
}

function bakery_ordering_calendar_closure_changes( $task, $index, $day, $input, $closures ) {
	if ( ! in_array( $task, array( 'add', 'edit', 'remove' ), true ) ) {
		return null;
	}
	$before = 'add' === $task ? null : ( $closures[ $index ] ?? null );
	if ( 'add' !== $task && ( ! $before || $day < $before['start'] || $day > $before['end'] ) ) {
		return null;
	}
	$next = $closures;
	if ( 'remove' === $task ) {
		unset( $next[ $index ] );
		return array( 'closures' => array_values( $next ), 'closure' => $before );
	}

	$start = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $input, 'start' ) );
	$end   = bakery_ordering_customer_input( $input, 'end' );
	$end   = '' === $end ? $start : bakery_ordering_clean_product_date( $end );
	$label = sanitize_text_field( bakery_ordering_customer_input( $input, 'label' ) );
	if ( ! $start || ! $end || $end < $start || '' === $label || strlen( $label ) > 480 ) {
		return null;
	}
	$closure = array( 'start' => $start, 'end' => $end, 'label' => $label );
	if ( $before ) {
		$next[ $index ] = $closure;
	} else {
		$next[] = $closure;
	}
	return array( 'closures' => array_values( $next ), 'closure' => $closure );
}

/** Existing, unresolved deliveries on newly closed days, one entry per source. */
function bakery_ordering_calendar_closure_impact( $closure, $closures ) {
	// The preview counts newly closed dates; Availability holidays are already closed.
	$effective = bakery_ordering_get_effective_closures( $closure['start'], $closure['end'] );
	$holidays = array_filter( $effective, static function ( $entry ) {
		return 'holiday' === ( $entry['source'] ?? '' );
	} );
	$closures = array_merge( $closures, $holidays );
	$keys    = array();
	$days    = array();
	$from    = $closure['start'];
	$to      = $closure['end'];
	$covered = bakery_ordering_get_closure( $from, $closures );
	while ( $covered && $covered['end'] < $to ) {
		$from = ( new DateTimeImmutable( $covered['end'], wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );
		$covered = bakery_ordering_get_closure( $from, $closures );
	}
	if ( $covered ) {
		return array( 'keys' => $keys, 'days' => $days );
	}
	foreach ( bakery_ordering_manager_plan_rows( $from, $to, false ) as $row ) {
		if ( ! $row['affected'] || ! empty( $row['closure_resolved'] ) || bakery_ordering_get_closure( $row['date'], $closures ) ) {
			continue;
		}
		$keys[] = $row['key'];
		$days[ $row['date'] ] = ( $days[ $row['date'] ] ?? 0 ) + 1;
	}
	sort( $keys );
	ksort( $days );
	return array( 'keys' => $keys, 'days' => $days );
}

function bakery_ordering_calendar_closure_nonce( $task, $day, $index, $token = '' ) {
	return implode( ':', array( 'bakery_ordering_calendar_closure', $task, $day, $index, $token ) );
}

function bakery_ordering_calendar_closure_draft( $token ) {
	if ( ! preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
		return null;
	}
	$draft = get_transient( 'bakery_ordering_closure_' . $token );
	return is_array( $draft ) && $draft['manager'] === get_current_user_id() ? $draft : null;
}

function bakery_ordering_calendar_preview_closure( $day, $task, $index, $input, $revision ) {
	$closures = bakery_ordering_get_standing_order_closures();
	if ( ! hash_equals( bakery_ordering_closure_revision( $closures ), $revision ) ) {
		return 'closures_stale';
	}
	$change = bakery_ordering_calendar_closure_changes( $task, $index, $day, $input, $closures );
	if ( ! $change ) {
		return 'closure_invalid';
	}
	$impact = 'remove' === $task ? array( 'keys' => array(), 'days' => array() ) : bakery_ordering_calendar_closure_impact( $change['closure'], $closures );
	return array(
		'manager' => get_current_user_id(), 'day' => $day, 'task' => $task, 'index' => $index, 'revision' => $revision,
		'closures' => $change['closures'], 'closure' => $change['closure'], 'impact' => $impact,
	);
}

function bakery_ordering_calendar_confirm_closure( $draft ) {
	return bakery_ordering_with_standing_customer_lock( 'manager-closures', static function () use ( $draft ) {
		// Reload the option after the lock, even if WordPress read it earlier in this request.
		bakery_ordering_reload_closures_option();
		$closures = bakery_ordering_get_standing_order_closures();
		if ( ! hash_equals( bakery_ordering_closure_revision( $closures ), $draft['revision'] ) ) {
			return 'closures_stale';
		}
		if ( 'remove' !== $draft['task'] ) {
			$impact = bakery_ordering_calendar_closure_impact( $draft['closure'], $closures );
			if ( $impact !== $draft['impact'] ) {
				$draft['impact'] = $impact;
				return $draft;
			}
		}
		return bakery_ordering_closure_store( $closures, $draft['closures'] ) ? ( 'remove' === $draft['task'] ? 'closure_removed' : 'closure_saved' ) : 'closure_save_failed';
	} );
}

function bakery_ordering_handle_calendar_closure() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() || ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to edit bakery closures.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$token = bakery_ordering_customer_input( $_POST, 'confirmation' );
	$args = array();
	if ( $token ) {
		$draft = bakery_ordering_calendar_closure_draft( $token );
		if ( ! $draft ) {
			wp_safe_redirect( bakery_ordering_manager_calendar_url( $today, array( 'closure_result' => 'closure_expired' ) ), 303 );
			exit;
		}
		$day = $draft['day'];
		check_admin_referer( bakery_ordering_calendar_closure_nonce( $draft['task'], $day, $draft['index'], $token ) );
		$result = bakery_ordering_calendar_confirm_closure( $draft );
		if ( 'busy' !== $result ) {
			delete_transient( 'bakery_ordering_closure_' . $token );
		} else {
			$args['confirmation'] = $token;
		}
	} else {
		$day = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'day' ) );
		$task = bakery_ordering_customer_input( $_POST, 'closure_task' );
		$raw_index = bakery_ordering_customer_input( $_POST, 'closure_index' );
		$index = 'add' === $task ? '' : filter_var( $raw_index, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		if ( ! $day || false === $index || ! in_array( $task, array( 'add', 'edit', 'remove' ), true ) ) {
			wp_die( esc_html__( 'Invalid closure request.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( bakery_ordering_calendar_closure_nonce( $task, $day, $index ) );
		$result = bakery_ordering_calendar_preview_closure( $day, $task, $index, $_POST, bakery_ordering_customer_input( $_POST, 'revision' ) );
		if ( 'closure_invalid' === $result ) {
			$args = array( 'closure_task' => $task, 'closure_index' => $index );
		}
	}

	if ( is_array( $result ) ) {
		$draft = $result;
		$new_token = wp_generate_uuid4();
		if ( set_transient( 'bakery_ordering_closure_' . $new_token, $draft, 10 * MINUTE_IN_SECONDS ) ) {
			$args['confirmation'] = $new_token;
			$result = $token ? 'closure_preview_changed' : '';
		} else {
			$result = 'closure_save_failed';
		}
	} elseif ( 'closure_saved' === $result ) {
		$day = $draft['closure']['start'];
	}
	wp_safe_redirect( bakery_ordering_manager_calendar_url( $day, $args + ( $result ? array( 'closure_result' => $result ) : array() ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_calendar_closure', 'bakery_ordering_handle_calendar_closure' );
add_action( 'admin_post_nopriv_bakery_ordering_calendar_closure', 'bakery_ordering_handle_calendar_closure' );
