<?php
/** Private wholesale customer updates and dashboard data. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Cap active notifications at 150 (all unread first, then newest read) and prune tombstones (>90 days or >200). */
function bakery_ordering_prune_notifications( $entries, $now = null ) {
	if ( ! is_array( $entries ) ) {
		return array();
	}
	$now_ts = $now instanceof DateTimeInterface ? $now->getTimestamp() : bakery_ordering_now()->getTimestamp();
	$tombstone_cutoff = $now_ts - ( 90 * DAY_IN_SECONDS );

	$active = array();
	$unread_indices = array();
	$read_indices = array();
	$tombstones = array();

	foreach ( array_values( array_filter( $entries, 'is_array' ) ) as $index => $entry ) {
		if ( ! empty( $entry['deleted_at'] ) ) {
			$deleted_ts = is_string( $entry['deleted_at'] ) ? strtotime( $entry['deleted_at'] ) : false;
			if ( false !== $deleted_ts && $deleted_ts >= $tombstone_cutoff ) {
				$tombstones[] = array( 'ts' => $deleted_ts, 'index' => $index, 'entry' => $entry );
			}
			continue;
		}
		$created_ts = isset( $entry['created_at'] ) && is_string( $entry['created_at'] ) ? ( strtotime( $entry['created_at'] ) ?: 0 ) : 0;
		$active[ $index ] = array( 'ts' => $created_ts, 'index' => $index, 'entry' => $entry );
		if ( empty( $entry['read_at'] ) ) {
			$unread_indices[] = $index;
		} else {
			$read_indices[] = $index;
		}
	}

	$by_newest_active = static function ( $a, $b ) use ( $active ) {
		return ( $active[ $b ]['ts'] <=> $active[ $a ]['ts'] ) ?: ( $a <=> $b );
	};
	usort( $unread_indices, $by_newest_active );
	usort( $read_indices, $by_newest_active );

	$kept_unread = array_slice( $unread_indices, 0, 150 );
	$remaining = max( 0, 150 - count( $kept_unread ) );
	$kept_read = $remaining > 0 ? array_slice( $read_indices, 0, $remaining ) : array();
	$keep_set = array_fill_keys( array_merge( $kept_unread, $kept_read ), true );

	$kept_active = array();
	foreach ( $active as $index => $item ) {
		if ( isset( $keep_set[ $index ] ) ) {
			$kept_active[] = $item['entry'];
		}
	}

	usort( $tombstones, static function ( $a, $b ) {
		return ( $b['ts'] <=> $a['ts'] ) ?: ( $a['index'] <=> $b['index'] );
	} );
	$kept_tombstones = array_map(
		static function ( $item ) {
			return $item['entry'];
		},
		array_slice( $tombstones, 0, 200 )
	);

	return array_merge( $kept_active, $kept_tombstones );
}

function bakery_ordering_notify_customer( $user_id, $type, $title, $message, $url, $source_key, $email_sent = null, $manager_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! $source_key ) {
		return;
	}
	return bakery_ordering_with_standing_customer_lock( $user_id, static function () use ( $user_id, $type, $title, $message, $url, $source_key, $email_sent, $manager_id ) {
		$now = bakery_ordering_now()->setTimezone( wp_timezone() );
		wp_cache_delete( $user_id, 'user_meta' );
		$raw_entries = get_user_meta( $user_id, '_bo_notifications', true );
		$entries = is_array( $raw_entries ) ? array_values( array_filter( $raw_entries, 'is_array' ) ) : array();
		foreach ( $entries as $entry ) {
			if ( $source_key === ( $entry['source_key'] ?? '' ) ) {
				return true;
			}
		}
		array_unshift( $entries, array(
			'id' => wp_generate_uuid4(), 'type' => sanitize_key( $type ),
			'title' => sanitize_text_field( $title ), 'message' => sanitize_textarea_field( $message ),
			'url' => wp_validate_redirect( $url, '' ), 'source_key' => $source_key,
			'created_at' => $now->format( DATE_ATOM ), 'read_at' => '', 'email_sent' => (bool) $email_sent,
			'manager_id' => absint( $manager_id ),
		) );
		$entries = bakery_ordering_prune_notifications( $entries, $now );
		return update_user_meta( $user_id, '_bo_notifications', wp_slash( $entries ) );
	} );
}

function bakery_ordering_notification_read() {
	$user_id = get_current_user_id();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_access_wholesale( $user_id ) ) {
		wp_die( 'Wholesale access is required.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_notification_read' );
	$id = bakery_ordering_customer_input( $_POST, 'notification_id' );
	$all = '1' === bakery_ordering_customer_input( $_POST, 'mark_all' );
	$unread = '1' === bakery_ordering_customer_input( $_POST, 'mark_unread' );
	if ( ( $unread && $all ) || ( ! $all && ! wp_is_uuid( $id, 4 ) ) ) {
		wp_die( 'Invalid update.', '', array( 'response' => 400 ) );
	}
	bakery_ordering_with_standing_customer_lock( $user_id, static function () use ( $id, $all, $unread, $user_id ) {
		wp_cache_delete( $user_id, 'user_meta' );
		$raw_entries = get_user_meta( $user_id, '_bo_notifications', true );
		$entries = is_array( $raw_entries ) ? array_values( array_filter( $raw_entries, 'is_array' ) ) : array();
		$now_dt = bakery_ordering_now()->setTimezone( wp_timezone() );
		$now = $now_dt->format( DATE_ATOM );
		$changed = false;
		foreach ( $entries as &$entry ) {
			if ( ! empty( $entry['deleted_at'] ) || ( ! $all && $id !== ( $entry['id'] ?? '' ) ) ) {
				continue;
			}
			if ( $unread && ! empty( $entry['read_at'] ) ) {
				$entry['read_at'] = '';
				$changed = true;
			} elseif ( ! $unread && empty( $entry['read_at'] ) ) {
				$entry['read_at'] = $now;
				$changed = true;
			}
		}
		unset( $entry );
		$pruned = bakery_ordering_prune_notifications( $entries, $now_dt );
		if ( ! $changed && $pruned === $entries ) {
			return true;
		}
		return (bool) update_user_meta( $user_id, '_bo_notifications', wp_slash( $pruned ) );
	} );
	wp_safe_redirect( bakery_ordering_standing_url( 'dashboard' ) . '#bo-customer-notifications', 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_notification_read', 'bakery_ordering_notification_read' );

/** Delete only an update belonging to the signed-in customer after confirmation. */
function bakery_ordering_notification_delete() {
	$user_id = get_current_user_id();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_access_wholesale( $user_id ) ) {
		wp_die( 'Wholesale access is required.', '', array( 'response' => 403 ) );
	}
	$id = bakery_ordering_customer_input( $_POST, 'notification_id' );
	if ( ! wp_is_uuid( $id, 4 ) ) {
		wp_die( 'Invalid update.', '', array( 'response' => 400 ) );
	}
	check_admin_referer( 'bakery_ordering_notification_delete_' . $id );
	$confirmed = '1' === bakery_ordering_customer_input( $_POST, 'confirm_delete' );
	$result = bakery_ordering_with_standing_customer_lock( $user_id, static function () use ( $user_id, $id, $confirmed ) {
		wp_cache_delete( $user_id, 'user_meta' );
		$raw_entries = get_user_meta( $user_id, '_bo_notifications', true );
		$entries = is_array( $raw_entries ) ? array_values( array_filter( $raw_entries, 'is_array' ) ) : array();
		$now = bakery_ordering_now();
		foreach ( $entries as $index => $entry ) {
			if ( $id !== ( $entry['id'] ?? '' ) || ! empty( $entry['deleted_at'] ) ) {
				continue;
			}
			if ( ! $confirmed ) {
				return 'confirm';
			}
			// Keep the source key to prevent a retried publication from restoring the update.
			$entries[ $index ] = array( 'source_key' => $entry['source_key'] ?? '', 'deleted_at' => $now->format( DATE_ATOM ) );
			$entries = bakery_ordering_prune_notifications( $entries, $now );
			return update_user_meta( $user_id, '_bo_notifications', wp_slash( $entries ) ) ? 'deleted' : 'failed';
		}
		return 'missing';
	} );
	if ( $confirmed && '1' === bakery_ordering_customer_input( $_POST, 'delete_in_place' ) ) {
		if ( 'deleted' === $result ) {
			$entries = (array) get_user_meta( $user_id, '_bo_notifications', true );
			$unread = count( array_filter( $entries, static function ( $entry ) {
				return is_array( $entry ) && empty( $entry['deleted_at'] ) && empty( $entry['read_at'] );
			} ) );
			wp_send_json_success( array( 'unread' => $unread ) );
		}
		wp_send_json_error( array( 'message' => 'This update could not be deleted. Please try again.' ), 409 );
	}
	if ( 'confirm' === $result ) {
		wp_safe_redirect( bakery_ordering_standing_url( 'dashboard', array( 'delete_update' => $id ) ), 303 );
		exit;
	}
	if ( 'deleted' !== $result ) {
		wp_die( 'This update could not be deleted. Please return to the dashboard and try again.', '', array( 'response' => 409 ) );
	}
	wp_safe_redirect( bakery_ordering_standing_url( 'dashboard' ) . '#bo-customer-notifications', 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_notification_delete', 'bakery_ordering_notification_delete' );

/** Publish a manager message to the current approved wholesale customers. */
function bakery_ordering_send_manager_broadcast() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_orders() ) {
		wp_die( 'Manager access is required.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_manager_broadcast' );
	$title = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
	$message = isset( $_POST['message'] ) && is_string( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
	$token = bakery_ordering_customer_input( $_POST, 'broadcast_id' );
	$title_length = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
	if ( '' === trim( $title ) || $title_length > 120 || '' === trim( $message ) || strlen( $message ) > 5000 || ! wp_is_uuid( $token, 4 ) ) {
		wp_safe_redirect( bakery_ordering_manager_url( 'manager-today', array( 'broadcast_notice' => 'invalid' ) ), 303 );
		exit;
	}
	$customers = get_users( array( 'fields' => 'ID', 'meta_key' => bakery_ordering_customer_meta_key() ) );
	$failed = 0;
	$recipients = 0;
	foreach ( $customers as $customer ) {
		if ( ! bakery_ordering_can_access_wholesale( $customer ) ) {
			continue;
		}
		++$recipients;
		$result = bakery_ordering_notify_customer( $customer, 'manager_broadcast', $title, $message, '', 'manager_broadcast:' . $token, false, get_current_user_id() );
		if ( ! $result || 'busy' === $result ) {
			++$failed;
		}
	}
	if ( $recipients ) {
		bakery_ordering_record_manager_event( $failed ? 'Announcement partially published' : 'Announcement sent to all customers', $title, '', 'manager_broadcast:' . $token );
	}
	wp_safe_redirect( bakery_ordering_manager_url( 'manager-today', array( 'broadcast_notice' => $failed ? 'partial' : 'sent' ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_manager_broadcast', 'bakery_ordering_send_manager_broadcast' );

function bakery_ordering_customer_delivery_url( $id, $date ) {
	return bakery_ordering_standing_url( 'delivery-calendar', array( 'day' => $date, 'month' => substr( $date, 0, 7 ) ) ) . '#delivery-' . absint( $id ) . '-' . $date;
}

function bakery_ordering_customer_dashboard_snapshot( $user_id ) {
	static $cache = array();
	$user_id = (int) $user_id;
	$empty = array( 'orders' => array(), 'deliveries' => array(), 'conflicts' => array(), 'updates' => array(), 'unread' => 0, 'requests' => 0 );
	if ( $user_id !== get_current_user_id() || ! bakery_ordering_can_access_wholesale( $user_id ) ) {
		return $empty;
	}
	if ( isset( $cache[ $user_id ] ) ) {
		return $cache[ $user_id ];
	}
	$data = $empty;
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	$today = $now->format( 'Y-m-d' );
	$weeks = absint( bakery_ordering_get_standing_order_settings()['visible_weeks'] );
	$data['orders'] = bakery_ordering_standing_owned_orders( $user_id );
	foreach ( $data['orders'] as $order ) {
		if ( 'pending' === get_post_meta( $order->ID, '_bo_status', true ) || bakery_ordering_standing_pending_revision( $order->ID ) ) {
			++$data['requests'];
		}
	}
	foreach ( bakery_ordering_get_deliveries( $user_id, $today, $now->modify( "+$weeks weeks" )->format( 'Y-m-d' ) ) as $row ) {
		if ( $row['pending'] ) {
			continue;
		}
		$delivery = array(
			'date' => $row['date'], 'name' => $row['standing_order']->post_title,
			'summary' => implode( ', ', array_map( 'get_the_title', array_keys( $row['items'] ) ) ),
			'count' => count( $row['items'] ), 'skipped' => $row['skipped'],
			'action' => $row['closure'] ? 'Review closure' : ( $row['locked'] || ! empty( $row['moved_delivery'] ) ? 'View delivery' : 'Adjust or skip delivery' ),
			'url' => bakery_ordering_customer_delivery_url( $row['standing_order']->ID, $row['date'] ),
			'status' => $row['skipped'] ? 'Skipped' : ( $row['closure'] ? 'Shop closed' : ( $row['locked'] ? 'Locked' : ( $row['adjusted'] ? 'Adjusted' : bakery_ordering_standing_deadline_label( $row['cutoff'], $now ) ) ) ),
		);
		$data['deliveries'][] = $delivery;
		if ( $row['conflict'] ) {
			$target = array( 'source' => 'standing', 'order_id' => $row['standing_order']->ID );
			$data['conflicts'][] = $delivery + $target + array( 'request' => bakery_ordering_customer_closure_request( $target, $row['date'] ) );
		}
	}
	if ( function_exists( 'wc_get_orders' ) ) {
		$active_statuses = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( array_keys( wc_get_order_statuses() ) as $status_key ) {
				$slug = 0 === strpos( $status_key, 'wc-' ) ? substr( $status_key, 3 ) : $status_key;
				if ( ! in_array( $slug, array( 'cancelled', 'failed', 'refunded', 'trash' ), true ) ) {
					$active_statuses[] = $slug;
				}
			}
		}
		if ( ! $active_statuses ) {
			$active_statuses = array( 'pending', 'processing', 'on-hold', 'completed' );
		}
		$orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'type'        => 'shop_order',
			'status'      => $active_statuses,
			'orderby'     => 'date',
			'order'       => 'DESC',
			'limit'       => 100,
			'meta_query'  => array(
				array(
					'key'     => '_bo_delivery_date',
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'CHAR',
				),
			),
		) );
		foreach ( $orders as $order ) {
			$date = bakery_ordering_clean_product_date( $order->get_meta( '_bo_delivery_date' ) );
			if ( ! $date || $date < $today || ! bakery_ordering_manager_order_contains_wholesale( $order ) || in_array( $order->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
				continue;
			}
			$closed = bakery_ordering_get_closure( $date );
			$delivery = array(
				'date' => $date, 'name' => 'Order #' . $order->get_order_number(), 'skipped' => false,
				'summary' => implode( ', ', array_map( static function ( $item ) { return $item->get_name(); }, $order->get_items() ) ),
				'count' => count( $order->get_items() ), 'url' => $order->get_view_order_url(), 'action' => 'View order',
				'status' => $closed ? 'Shop closed' : wc_get_order_status_name( $order->get_status() ),
			);
			$data['deliveries'][] = $delivery;
			if ( $closed && 'delivered' !== $order->get_meta( '_bo_fulfillment_status' ) ) {
				$target = array( 'source' => 'woocommerce', 'order_id' => $order->get_id() );
				$data['conflicts'][] = $delivery + $target + array( 'request' => bakery_ordering_customer_closure_request( $target, $date, $order ) );
			}
		}
	}
	foreach ( array( 'deliveries', 'conflicts' ) as $list ) {
		usort( $data[ $list ], static function ( $a, $b ) { return strcmp( $a['date'], $b['date'] ); } );
	}
	$issue_ids = get_posts( array(
		'post_type'              => 'bo_issue_report',
		'post_status'            => 'private',
		'author'                 => $user_id,
		'fields'                 => 'ids',
		'posts_per_page'         => 100,
		'orderby'                => 'ID',
		'order'                  => 'DESC',
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
		'meta_query'             => array(
			'relation' => 'OR',
			array(
				'key'     => '_bo_issue',
				'value'   => serialize( 'status' ) . serialize( 'new' ),
				'compare' => 'LIKE',
			),
			array(
				'key'     => '_bo_issue',
				'value'   => serialize( 'status' ) . serialize( 'in_review' ),
				'compare' => 'LIKE',
			),
		),
	) );
	if ( $issue_ids ) {
		update_meta_cache( 'post', $issue_ids );
	}
	foreach ( $issue_ids as $id ) {
		$report = bakery_ordering_issue_record( $id );
		if ( $report && (int) $report['customer'] === $user_id && bakery_ordering_issue_can_read( $report ) && in_array( $report['status'], array( 'new', 'in_review' ), true ) ) {
			++$data['requests'];
		}
	}
	$data['updates'] = array_filter( (array) get_user_meta( $user_id, '_bo_notifications', true ), static function ( $entry ) {
		return is_array( $entry ) && empty( $entry['deleted_at'] );
	} );
	$data['unread'] = count( array_filter( $data['updates'], static function ( $entry ) { return empty( $entry['read_at'] ); } ) );
	return $cache[ $user_id ] = $data;
}

/** Read the dashboard request for the current occurrence only. */
function bakery_ordering_customer_closure_request( $target, $date, $order = null ) {
	if ( 'standing' === $target['source'] ) {
		$overrides = (array) get_post_meta( $target['order_id'], '_bo_overrides', true );
		return $overrides[ $date ]['customer_closure_request'] ?? array();
	}
	$request = $order ? $order->get_meta( '_bo_customer_closure_request' ) : array();
	return ( $request['date'] ?? '' ) === $date ? $request : array();
}

function bakery_ordering_handle_customer_closure_request() {
	$customer = get_current_user_id();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_access_wholesale( $customer ) ) {
		wp_die( 'Wholesale access is required.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_customer_closure_request' );
	$target = bakery_ordering_manager_incoming_target( $_POST );
	$date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'delivery_date' ) );
	$decision = bakery_ordering_customer_input( $_POST, 'decision' );
	$new_date = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_POST, 'new_date' ) );
	$now = bakery_ordering_now()->setTimezone( wp_timezone() );
	$today = $now->format( 'Y-m-d' );
	$result = 'unavailable';
	if ( $target && $date >= $today && in_array( $decision, array( 'cancel', 'move' ), true ) ) {
		$standing = 'standing' === $target['source'];
		$id = $target['order_id'];
		$result = bakery_ordering_with_standing_customer_lock( $standing ? $customer : 'manager-order-' . $id, static function () use ( $customer, $id, $target, $date, $decision, $new_date, $today, $now, $standing ) {
			if ( ! bakery_ordering_is_closed( $date ) ) {
				return 'unavailable';
			}
			if ( 'move' === $decision && ( $new_date < $today || bakery_ordering_is_closed( $new_date ) ) ) {
				return 'invalid_date';
			}
			$order = null;
			if ( $standing ) {
				wp_cache_delete( $id, 'post_meta' );
				if ( $customer !== (int) get_post_meta( $id, '_bo_customer_id', true ) ) {
					return 'unavailable';
				}
				$eligible = false;
				foreach ( bakery_ordering_get_deliveries( $customer, $date, $date ) as $delivery ) {
					if ( $id === (int) $delivery['standing_order']->ID && $delivery['conflict'] ) {
						$eligible = true;
						break;
					}
				}
				if ( ! $eligible ) {
					return 'unavailable';
				}
				$links = (array) get_post_meta( $id, '_bo_fulfilled_orders', true );
				if ( 'move' === $decision && ! empty( $links[ $new_date ] ) ) {
					return 'invalid_date';
				}
			} else {
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
				if ( ! $order || $customer !== (int) $order->get_customer_id()
					|| ! bakery_ordering_manager_order_contains_wholesale( $order )
					|| $date !== $order->get_meta( '_bo_delivery_date' )
					|| 'delivered' === $order->get_meta( '_bo_fulfillment_status' )
					|| in_array( $order->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
					return 'unavailable';
				}
			}
			if ( bakery_ordering_customer_closure_request( $target, $date, $order ) ) {
				return 'pending';
			}
			$request = array(
				'date' => $date, 'decision' => $decision,
				'new_date' => 'move' === $decision ? $new_date : '',
				'requested_at' => $now->format( DATE_ATOM ),
			);
			if ( $standing ) {
				$overrides = (array) get_post_meta( $id, '_bo_overrides', true );
				$overrides[ $date ]['customer_closure_request'] = $request;
				$saved = bakery_ordering_write_standing_order_change( $id, '_bo_overrides', $overrides, 'closure_change_requested', $customer, $now, $request );
			} else {
				$order->update_meta_data( '_bo_customer_closure_request', $request );
				$order->save_meta_data();
				$saved = true;
			}
			return $saved ? 'pending' : 'save_failed';
		} );
	}
	wp_safe_redirect( bakery_ordering_standing_url( 'dashboard', array( 'bo_closure_request' => $result ) ) . '#bo-customer-conflicts', 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_customer_closure_request', 'bakery_ordering_handle_customer_closure_request' );

/** Label current updates and identify older approvals from the saved request. */
function bakery_ordering_closure_update_label( $update, $customer_id ) {
	$type = $update['type'] ?? '';
	if ( 'delivery_moved' === $type ) {
		return 'Date change confirmed';
	}
	if ( 'closure_request_approved' === $type || in_array( $update['title'] ?? '', array( 'Cancellation request approved', 'Delivery date request approved' ), true ) ) {
		return 'Request approved';
	}
	if ( ! in_array( $type, array( 'closure_canceled', 'closure_moved' ), true ) ) {
		return '';
	}

	$parts = explode( ':', $update['source_key'] ?? '' );
	if ( count( $parts ) === 7 && 'closure' === $parts[0] ) {
		list( , $source, $id, $date, $action, $new_date ) = $parts;
		$id = absint( $id );
		$order = null;
		$owner = 0;
		if ( 'standing' === $source ) {
			$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
		} elseif ( 'woocommerce' === $source && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $id );
			$owner = $order ? (int) $order->get_customer_id() : 0;
		}
		if ( $owner && $owner === (int) $customer_id ) {
			$request = bakery_ordering_customer_closure_request( array( 'source' => $source, 'order_id' => $id ), $date, $order );
			if ( $action === ( $request['decision'] ?? '' )
				&& strtotime( $request['requested_at'] ?? '' ) <= strtotime( $update['created_at'] )
				&& ( 'cancel' === $action || $new_date === ( $request['new_date'] ?? '' ) ) ) {
				return 'Request approved';
			}
		}
	}
	if ( 'Hos Bakery delivery update' !== ( $update['title'] ?? '' ) ) {
		return 'Bakery-initiated change';
	}
	return 'closure_canceled' === $type ? 'Delivery canceled' : 'Delivery moved';
}

/**
 * Collect catalog changes until the product save has finished writing its
 * availability dates and wholesale settings.
 */
function bakery_ordering_queue_product_update( $new_status, $old_status, $product ) {
	if ( 'bo_product' !== $product->post_type || $new_status === $old_status
		|| ( 'publish' !== $old_status && 'publish' !== $new_status ) ) {
		return;
	}
	$product_id = (int) $product->ID;
	$was_published = 'publish' === $old_status;
	$was_active = $was_published && bakery_ordering_is_wholesale_product( $product_id );
	$name = $product->post_title;
	bakery_ordering_flush_product_updates( $product_id, array( 'active' => $was_active, 'published' => $was_published, 'name' => $name ) );
}
add_action( 'transition_post_status', 'bakery_ordering_queue_product_update', 10, 3 );

function bakery_ordering_queue_deleted_product_update( $id, $product ) {
	bakery_ordering_queue_product_update( 'deleted', $product->post_status, $product );
}
add_action( 'before_delete_post', 'bakery_ordering_queue_deleted_product_update', 10, 2 );

function bakery_ordering_flush_product_updates( $product_id = 0, $previous = array() ) {
	static $pending = array();
	if ( $product_id ) {
		$pending[ $product_id ] = $pending[ $product_id ] ?? $previous;
		return;
	}
	if ( ! $pending ) {
		return;
	}

	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$catalog_url = bakery_ordering_standing_url( 'products' );
	$customers = null;
	foreach ( $pending as $id => $previous ) {
		$product = get_post( $id );
		$start = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_product_start_date', true ) );
		$end = bakery_ordering_clean_product_date( get_post_meta( $id, '_bo_product_end_date', true ) );
		$published = $product && 'publish' === $product->post_status
			&& ( ! $start || $start <= $today ) && ( ! $end || $end >= $today );
		$active = $published && bakery_ordering_is_wholesale_product( $id );
		$name = $product ? $product->post_title : $previous['name'];
		if ( $published === $previous['published'] || '' === trim( $name ) ) {
			continue;
		}
		$reason = $product ? get_post_meta( $id, '_bo_inactive_reason', true ) : '';
		$label = $published ? 'Product became available' : ( 'expired' === $reason ? 'Product expired' : 'Product removed' );
		$key = implode( ':', array( $active ? 'product_arrival' : 'product_removed', $id, wp_generate_uuid4() ) );
		bakery_ordering_record_manager_event( $label, $name, $catalog_url, $key );
		if ( $active === $previous['active'] ) {
			continue;
		}
		if ( null === $customers ) {
			$customers = get_users( array( 'fields' => 'ID', 'meta_key' => bakery_ordering_customer_meta_key() ) );
			$customers = array_filter( $customers, 'bakery_ordering_can_access_wholesale' );
		}
		$type = $active ? 'product_arrival' : 'product_removed';
		$message = $active ? sprintf( '%s is now available in the wholesale catalog.', $name )
			: sprintf( '%s is no longer available in the wholesale catalog.', $name );
		foreach ( $customers as $customer ) {
			bakery_ordering_notify_customer( $customer, $type, $name, $message, $catalog_url, $key );
		}
	}
	$pending = array();
}
add_action( 'shutdown', 'bakery_ordering_flush_product_updates' );
