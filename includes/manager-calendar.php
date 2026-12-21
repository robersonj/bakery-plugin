<?php
/** Manager calendar and confirmed closure changes. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_manager_calendar_url( $date, $args = array() ) {
	return bakery_ordering_manager_url( 'manager-calendar', array( 'month' => substr( $date, 0, 7 ), 'day' => $date ) + $args ) . '#bo-manager-calendar-day';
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
			if ( 'bo_weekly_order' !== get_post_type( $id ) || 'private' !== get_post_status( $id )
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
		if ( ! $row['affected'] || bakery_ordering_get_closure( $row['date'], $closures ) ) {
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
