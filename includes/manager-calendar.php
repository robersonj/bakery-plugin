<?php
/** Calendar cutoff markers and confirmed closure changes. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_manager_calendar_url( $date, $args = array() ) {
	return bakery_ordering_manager_url( 'manager-calendar', array( 'month' => substr( $date, 0, 7 ), 'day' => $date ) + $args ) . '#bo-manager-calendar-day';
}

function bakery_ordering_calendar_dozen_quantity( $item ) {
	$unit = strtolower( trim( $item['unit'] ) );
	if ( in_array( $unit, array( 'dozen', 'doz', 'dz' ), true ) ) {
		return $item['qty'];
	}
	return in_array( $unit, array( 'each', 'ea', 'individually' ), true ) ? $item['qty'] / 12 : 0;
}

function bakery_ordering_calendar_cutoffs( $first, $last, $month_rows ) {
	$settings = bakery_ordering_get_standing_order_settings();
	$lead     = absint( $settings['cutoff_days'] );
	$first_delivery = $first->modify( '+' . $lead . ' days' );
	$last_cutoff_day = $last;
	if ( $settings['shift_cutoff'] ) {
		// A closure immediately after the month can move a cutoff back into the month.
		while ( $closure = bakery_ordering_get_closure( $last_cutoff_day->modify( '+1 day' )->format( 'Y-m-d' ) ) ) {
			$last_cutoff_day = new DateTimeImmutable( $closure['end'], wp_timezone() );
		}
	}
	$last_delivery = $last_cutoff_day->modify( '+' . $lead . ' days' );
	$rows = $month_rows;
	if ( $last_delivery > $last ) {
		$outside = $last->modify( '+1 day' );
		$from = max( $first_delivery, $outside )->format( 'Y-m-d' );
		$rows += bakery_ordering_plan_standing_rows( bakery_ordering_standing_management_orders(), $from, $last_delivery->format( 'Y-m-d' ), false );
	}
	$cutoffs = array();
	$from = $first->format( 'Y-m-d' );
	$to = $last->format( 'Y-m-d' );
	foreach ( $rows as $row ) {
		if ( ! $row['cutoff'] ) {
			continue;
		}
		$date = $row['cutoff']->format( 'Y-m-d' );
		if ( $date >= $from && $date <= $to ) {
			$cutoffs[ $date ][ $row['date'] ] = $row['cutoff'];
		}
	}
	foreach ( $cutoffs as &$deliveries ) {
		ksort( $deliveries );
	}
	unset( $deliveries );
	return $cutoffs;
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
