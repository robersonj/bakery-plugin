<?php
/** Run Bakery Ordering customer routes under a selected wholesale account. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_customer_view_session() {
	$token = wp_get_session_token();
	if ( ! $token || ! current_user_can( 'manage_options' ) ) {
		return null;
	}

	$manager = WP_Session_Tokens::get_instance( get_current_user_id() );
	$session = $manager->get( $token );
	return $session ? array( $manager, $token, $session ) : null;
}

function bakery_ordering_customer_view_session_key() {
	return 'bakery_ordering_customer_view_' . get_current_blog_id();
}

function bakery_ordering_can_use_customer_view( $customer ) {
	return $customer && current_user_can( 'manage_options' ) && current_user_can( 'edit_user', $customer )
		&& ( ! is_multisite() || is_user_member_of_blog( $customer ) )
		&& bakery_ordering_can_access_wholesale( $customer )
		&& ! user_can( $customer, 'manage_options' ) && ! user_can( $customer, 'manage_woocommerce' )
		&& ! user_can( $customer, 'edit_users' );
}

/** Clear active WooCommerce session cookies across switches without mutating a customer's live database cart. */
function bakery_ordering_clear_woocommerce_session( $protected_customer_ids = array() ) {
	if ( ! function_exists( 'WC' ) ) {
		return;
	}
	$protected = array_filter( array_map( 'absint', (array) $protected_customer_ids ) );
	$wc = WC();
	if ( isset( $wc->session ) && is_object( $wc->session ) ) {
		$session_customer_id = method_exists( $wc->session, 'get_customer_id' ) ? absint( $wc->session->get_customer_id() ) : 0;
		if ( $session_customer_id && in_array( $session_customer_id, $protected, true ) ) {
			remove_action( 'shutdown', array( $wc->session, 'save_data' ), 20 );
		} elseif ( method_exists( $wc->session, 'destroy_session' ) ) {
			$wc->session->destroy_session();
		}
	}
	if ( headers_sent() ) {
		return;
	}
	$expire = time() - YEAR_IN_SECONDS;
	$session_cookies = array();
	if ( defined( 'COOKIEHASH' ) ) {
		$session_cookies[] = (string) apply_filters( 'woocommerce_cookie', 'wp_woocommerce_session_' . COOKIEHASH );
	}
	foreach ( array_keys( $_COOKIE ) as $cookie_name ) {
		if ( is_string( $cookie_name ) && 0 === strpos( $cookie_name, 'wp_woocommerce_session_' ) ) {
			$session_cookies[] = $cookie_name;
		}
	}
	foreach ( array_unique( $session_cookies ) as $cookie_name ) {
		if ( '' === $cookie_name ) {
			continue;
		}
		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $cookie_name, '', $expire, is_ssl(), true );
		} else {
			setcookie( $cookie_name, '', $expire, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		unset( $_COOKIE[ $cookie_name ] );
	}
	foreach ( array( 'woocommerce_items_in_cart', 'woocommerce_cart_hash' ) as $cart_cookie ) {
		if ( isset( $_COOKIE[ $cart_cookie ] ) ) {
			if ( function_exists( 'wc_setcookie' ) ) {
				wc_setcookie( $cart_cookie, '', $expire, is_ssl(), false );
			} else {
				setcookie( $cart_cookie, '', $expire, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
			}
			unset( $_COOKIE[ $cart_cookie ] );
		}
	}
}

function bakery_ordering_customer_view_change() {
	$auth = bakery_ordering_customer_view_session();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $auth ) {
		wp_die( esc_html__( 'An administrator session is required.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	list( $manager, $token, $session ) = $auth;
	$key = bakery_ordering_customer_view_session_key();
	$previous_customer = (int) ( $session[ $key ] ?? 0 );
	$customer = absint( bakery_ordering_customer_input( $_POST, 'customer_id' ) );
	$stop = 'bakery_ordering_customer_view_stop' === bakery_ordering_customer_input( $_POST, 'action' );
	check_admin_referer( $stop ? 'bakery_ordering_customer_view_stop_' . $customer : 'bakery_ordering_customer_view_start_' . $customer );

	if ( $stop ) {
		if ( $customer === $previous_customer ) {
			unset( $session[ $key ] );
			$manager->update( $token, $session );
		}
		$url = bakery_ordering_dashboard_redirect_url( array( 'mode' => 'admin', 'view' => 'customers', 'customer' => $customer ) );
	} else {
		if ( ! bakery_ordering_can_use_customer_view( $customer ) ) {
			wp_die( esc_html__( 'Choose an approved wholesale customer account.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
		}
		$session[ $key ] = $customer;
		$manager->update( $token, $session );
		$url = bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'dashboard' ) );
	}

	bakery_ordering_clear_woocommerce_session( array( $customer, $previous_customer ) );
	if ( ! headers_sent() ) {
		nocache_headers();
	}
	wp_safe_redirect( $url, 303 );
	exit;
}
add_action( 'admin_post_bakery_ordering_customer_view_start', 'bakery_ordering_customer_view_change' );
add_action( 'admin_post_bakery_ordering_customer_view_stop', 'bakery_ordering_customer_view_change' );

/** Switch the user for this request only. The WordPress login cookies stay with the administrator. */
function bakery_ordering_enter_customer_view() {
	$auth = bakery_ordering_customer_view_session();
	$customer = (int) ( $auth[2][ bakery_ordering_customer_view_session_key() ] ?? 0 );
	if ( ! $customer ) {
		return null;
	}

	if ( ! headers_sent() ) {
		nocache_headers();
	}
	$stop_nonce = wp_create_nonce( 'bakery_ordering_customer_view_stop_' . $customer );
	if ( ! bakery_ordering_can_use_customer_view( $customer ) ) {
		if ( ! is_admin() ) {
			wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'mode' => 'admin', 'view' => 'customers' ) ) );
			exit;
		}
		wp_die( esc_html__( 'This customer account is no longer available for use.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	if ( function_exists( 'WC' ) ) {
		$wc = WC();
		if ( isset( $wc->session ) && is_object( $wc->session ) ) {
			remove_action( 'shutdown', array( $wc->session, 'save_data' ), 20 );
		}
		add_filter( 'woocommerce_persistent_cart_enabled', '__return_false' );
	}
	wp_set_current_user( $customer );
	global $bakery_ordering_customer_view;
	$bakery_ordering_customer_view = array( 'id' => $customer, 'stop_nonce' => $stop_nonce );
	return $bakery_ordering_customer_view;
}

function bakery_ordering_enter_customer_action() {
	$action = current_action();
	if ( ( 0 === strpos( $action, 'wp_ajax_' ) || in_array( $action, array( 'admin_post_bakery_ordering_message_send', 'admin_post_bakery_ordering_message_read' ), true ) )
		&& 'customer' !== bakery_ordering_customer_input( $_POST, 'message_side' ) ) {
		return;
	}
	if ( 'admin_post_bakery_ordering_create_issue' === $action && '1' === bakery_ordering_customer_input( $_POST, 'manager' ) ) {
		return;
	}
	if ( in_array( $action, array( 'admin_post_bakery_ordering_issue_photo', 'admin_post_bakery_ordering_message_attachment', 'admin_post_bakery_ordering_tax_exempt_form' ), true ) && 'customer' !== bakery_ordering_customer_input( $_GET, 'mode' ) ) {
		return;
	}

	bakery_ordering_enter_customer_view();
}

$bakery_ordering_customer_view_actions = array(
	'weekly_submit', 'notification_read', 'notification_delete', 'customer_closure_request', 'create_issue', 'issue_photo', 'message_send', 'message_read', 'message_attachment', 'tax_exempt_form',
);
foreach ( bakery_ordering_standing_order_customer_actions() as $bakery_ordering_customer_view_task ) {
	$bakery_ordering_customer_view_actions[] = 'standing_order_' . $bakery_ordering_customer_view_task;
}
foreach ( $bakery_ordering_customer_view_actions as $bakery_ordering_customer_view_action ) {
	add_action( 'admin_post_bakery_ordering_' . $bakery_ordering_customer_view_action, 'bakery_ordering_enter_customer_action', 0 );
}
foreach ( array( 'poll', 'thread', 'send', 'mark_read', 'delete', 'react', 'edit' ) as $bakery_ordering_customer_view_action ) {
	add_action( 'wp_ajax_bakery_ordering_messages_' . $bakery_ordering_customer_view_action, 'bakery_ordering_enter_customer_action', 0 );
}
add_action( 'wp_ajax_bakery_ordering_message_typing', 'bakery_ordering_enter_customer_action', 0 );
unset( $bakery_ordering_customer_view_actions, $bakery_ordering_customer_view_task, $bakery_ordering_customer_view_action );
