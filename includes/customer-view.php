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

function bakery_ordering_customer_view_change() {
	$auth = bakery_ordering_customer_view_session();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $auth ) {
		wp_die( esc_html__( 'An administrator session is required.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	list( $manager, $token, $session ) = $auth;
	$key = bakery_ordering_customer_view_session_key();
	$customer = absint( bakery_ordering_customer_input( $_POST, 'customer_id' ) );
	$stop = 'bakery_ordering_customer_view_stop' === bakery_ordering_customer_input( $_POST, 'action' );
	check_admin_referer( $stop ? 'bakery_ordering_customer_view_stop_' . $customer : 'bakery_ordering_customer_view_start_' . $customer );

	if ( $stop ) {
		if ( $customer === (int) ( $session[ $key ] ?? 0 ) ) {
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

	$stop_nonce = wp_create_nonce( 'bakery_ordering_customer_view_stop_' . $customer );
	if ( ! bakery_ordering_can_use_customer_view( $customer ) ) {
		if ( ! is_admin() ) {
			wp_safe_redirect( bakery_ordering_dashboard_redirect_url( array( 'mode' => 'admin', 'view' => 'customers' ) ) );
			exit;
		}
		wp_die( esc_html__( 'This customer account is no longer available for use.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}

	wp_set_current_user( $customer );
	return array( 'id' => $customer, 'stop_nonce' => $stop_nonce );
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
	if ( in_array( $action, array( 'admin_post_bakery_ordering_issue_photo', 'admin_post_bakery_ordering_message_attachment' ), true ) && 'customer' !== bakery_ordering_customer_input( $_GET, 'mode' ) ) {
		return;
	}

	bakery_ordering_enter_customer_view();
}

$bakery_ordering_customer_view_actions = array(
	'notification_read', 'notification_delete', 'customer_closure_request', 'create_issue', 'issue_photo', 'message_send', 'message_read', 'message_attachment',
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
