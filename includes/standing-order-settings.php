<?php
/**
 * Configuration and site-timezone scheduling for standing orders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_can_manage_standing_orders() {
	return current_user_can( 'manage_options' );
}

function bakery_ordering_standing_order_settings_defaults() {
	return array(
		'weekdays'       => array( 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' ),
		'cutoff_days'    => 1,
		'cutoff_time'    => '14:00',
		'shift_cutoff'   => true,
		'visible_weeks'          => 8,
		'issue_report_days'     => 0,
		'issue_photo_required'  => false,
		'issue_customer_wording' => '',
	);
}

function bakery_ordering_get_standing_order_settings() {
	return wp_parse_args( get_option( 'bakery_ordering_standing_order_settings', array() ), bakery_ordering_standing_order_settings_defaults() );
}

function bakery_ordering_get_standing_order_closures() {
	$closures = get_option( 'bakery_ordering_closures', array() );
	return is_array( $closures ) ? $closures : array();
}

/** Manual entries stay first so their labels take precedence over holidays. */
function bakery_ordering_get_effective_closures( $from = null, $to = null ) {
	static $dates_by_year = array();
	$closures = bakery_ordering_get_standing_order_closures();
	$from = bakery_ordering_clean_product_date( $from ?? '' ) ?: bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$to = bakery_ordering_clean_product_date( $to ?? '' ) ?: $from;
	$selected = bakery_ordering_global_availability()['closed_holidays'];
	$holidays = bakery_ordering_holidays();
	for ( $year = max( 1, (int) substr( $from, 0, 4 ) - 1 ); $year <= min( 9999, (int) substr( $to, 0, 4 ) + 1 ); ++$year ) {
		if ( ! $selected ) {
			break;
		}
		if ( ! isset( $dates_by_year[ $year ] ) ) {
			$dates_by_year[ $year ] = bakery_ordering_holiday_dates( $year );
		}
		$dates = $dates_by_year[ $year ];
		foreach ( $selected as $id ) {
			if ( isset( $dates[ $id ], $holidays[ $id ] ) ) {
				$closures[] = array( 'start' => $dates[ $id ], 'end' => $dates[ $id ], 'label' => $holidays[ $id ]['name'], 'source' => 'holiday', 'holiday_id' => $id );
			}
		}
	}
	return $closures;
}

/** Return the first saved closure covering the supplied local date, or null. */
function bakery_ordering_get_closure( $date, $closures = null ) {
	$date = bakery_ordering_clean_product_date( $date );
	if ( '' === $date ) {
		return null;
	}
	foreach ( $closures ?? bakery_ordering_get_effective_closures( $date, $date ) as $closure ) {
		if ( $date >= $closure['start'] && $date <= $closure['end'] ) {
			return $closure;
		}
	}
	return null;
}

function bakery_ordering_is_closed( $date ) {
	return null !== bakery_ordering_get_closure( $date );
}

function bakery_ordering_now() {
	return apply_filters( 'bakery_ordering_now', current_datetime() );
}

/** Return the cutoff in the site timezone, or null for an invalid delivery date. */
function bakery_ordering_get_cutoff( $delivery_date, $closures = null ) {
	$date = bakery_ordering_clean_product_date( $delivery_date );
	if ( '' === $date ) {
		return null;
	}

	$settings = bakery_ordering_get_standing_order_settings();
	$cutoff   = new DateTimeImmutable( $date, wp_timezone() );
	$cutoff   = $cutoff->sub( new DateInterval( 'P' . $settings['cutoff_days'] . 'D' ) );
	if ( $settings['shift_cutoff'] ) {
		while ( $closure = bakery_ordering_get_closure( $cutoff->format( 'Y-m-d' ), $closures ) ) {
			$cutoff = ( new DateTimeImmutable( $closure['start'], wp_timezone() ) )->modify( '-1 day' );
		}
	}
	list( $hour, $minute ) = explode( ':', $settings['cutoff_time'] );
	return $cutoff->setTime( (int) $hour, (int) $minute );
}

function bakery_ordering_is_locked( $delivery_date ) {
	$cutoff = bakery_ordering_get_cutoff( $delivery_date );
	return null === $cutoff || bakery_ordering_now() >= $cutoff;
}

function bakery_ordering_save_standing_order_settings() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to manage standing orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$section = bakery_ordering_customer_input( $_POST, 'section' );
	check_admin_referer( 'bakery_ordering_save_standing_order_settings', 'closures' === $section ? 'bakery_ordering_closures_nonce' : '_wpnonce' );
	$result  = 'saved';

	if ( 'settings' === $section ) {
		$days  = filter_var( bakery_ordering_customer_input( $_POST, 'cutoff_days' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => 9999 ) ) );
		$weeks = filter_var( bakery_ordering_customer_input( $_POST, 'visible_weeks' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 9999 ) ) );
		$time  = bakery_ordering_customer_input( $_POST, 'cutoff_time' );

		if ( false === $days || false === $weeks || ! preg_match( '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $time ) ) {
			$result = 'invalid_settings';
		} else {
			$settings = bakery_ordering_get_standing_order_settings();
			$weekdays = isset( $_POST['weekdays'] ) && is_array( $_POST['weekdays'] ) ? wp_unslash( $_POST['weekdays'] ) : array();
			update_option(
				'bakery_ordering_standing_order_settings',
				array(
					'weekdays'      => bakery_ordering_clean_weekdays( $weekdays ),
					'cutoff_days'   => $days,
					'cutoff_time'   => $time,
					'shift_cutoff'  => '1' === bakery_ordering_customer_input( $_POST, 'shift_cutoff' ),
					'visible_weeks' => $weeks,
				) + $settings
			);
		}
	} elseif ( 'issues' === $section ) {
		$days = filter_var( bakery_ordering_customer_input( $_POST, 'issue_report_days' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => 9999 ) ) );
		if ( false === $days ) {
			$result = 'invalid_issue_settings';
		} else {
			$settings = bakery_ordering_get_standing_order_settings();
			update_option( 'bakery_ordering_standing_order_settings', array(
				'issue_report_days'      => $days,
				'issue_photo_required'   => '1' === bakery_ordering_customer_input( $_POST, 'issue_photo_required' ),
				'issue_customer_wording' => sanitize_textarea_field( bakery_ordering_customer_input( $_POST, 'issue_customer_wording' ) ),
			) + $settings );
		}
	} elseif ( 'closures' === $section ) {
		$rows = isset( $_POST['closures'] ) && is_array( $_POST['closures'] ) ? $_POST['closures'] : array();
		$closures = array();
		if ( '1' !== bakery_ordering_customer_input( $_POST, 'bakery_ordering_closures_complete' ) ) {
			$result = 'invalid_closures';
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$result = 'invalid_closures';
				break;
			}
			if ( '1' === bakery_ordering_customer_input( $row, 'delete' ) ) {
				continue;
			}
			$start = bakery_ordering_customer_input( $row, 'start' );
			$end   = bakery_ordering_customer_input( $row, 'end' );
			$label = sanitize_text_field( bakery_ordering_customer_input( $row, 'label' ) );
			if ( '' === $start && '' === $end && '' === $label ) {
				continue;
			}
			$start = bakery_ordering_clean_product_date( $start );
			$end   = '' === $end ? $start : bakery_ordering_clean_product_date( $end );
			if ( '' === $start || '' === $end || $end < $start || '' === $label ) {
				$result = 'invalid_closures';
				break;
			}
			$closures[] = array( 'start' => $start, 'end' => $end, 'label' => $label );
		}
		if ( 'saved' === $result ) {
			$revision = bakery_ordering_customer_input( $_POST, 'closures_revision' );
			$result = bakery_ordering_with_standing_customer_lock( 'manager-closures', static function () use ( $closures, $revision ) {
				bakery_ordering_reload_closures_option();
				$before = bakery_ordering_get_standing_order_closures();
				if ( ! hash_equals( bakery_ordering_closure_revision( $before ), $revision ) ) {
					return 'closures_stale';
				}
				return bakery_ordering_closure_store( $before, $closures ) ? 'saved' : 'closure_save_failed';
			} );
		}
	} else {
		wp_die( esc_html__( 'Invalid settings section.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}

	wp_safe_redirect( bakery_ordering_standing_management_url( 'settings', array( 'bo_result' => $result ) ), 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_save_standing_order_settings', 'bakery_ordering_save_standing_order_settings' );

function bakery_ordering_standing_order_settings_page() {
	if ( ! bakery_ordering_can_manage_standing_orders() ) {
		wp_die( esc_html__( 'You do not have permission to manage standing orders.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$settings = bakery_ordering_get_standing_order_settings();
	$closures = bakery_ordering_get_standing_order_closures();
	require __DIR__ . '/../templates/standing-order-settings.php';
}
