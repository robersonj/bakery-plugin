<?php
/** Let approved wholesale customers reach Bakery Ordering without the WordPress backend. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Where a wholesale customer lands after signing in. Later this can point to a customer account page. */
function bakery_ordering_customer_landing_url() {
	return add_query_arg( 'bakery_dashboard', '1', home_url( '/' ) );
}

/** True for an approved wholesale customer who is not staff. */
function bakery_ordering_is_wholesale_customer( $user = null ) {
	if ( ! $user instanceof WP_User ) {
		$user = wp_get_current_user();
	}
	if ( ! $user instanceof WP_User || ! $user->ID ) {
		return false;
	}
	foreach ( array( 'manage_options', 'manage_woocommerce', 'edit_posts' ) as $cap ) {
		if ( user_can( $user, $cap ) ) {
			return false;
		}
	}
	return bakery_ordering_can_access_wholesale( $user->ID );
}

/** True when a login redirect should be left alone (checkout, paying an order, or already Bakery Ordering). */
function bakery_ordering_customer_keep_redirect( $url ) {
	$url = (string) $url;
	if ( '' === $url ) {
		return false;
	}
	if ( false !== strpos( $url, 'bakery_dashboard' ) ) {
		return true;
	}
	foreach ( array( 'order-pay', 'order-received' ) as $marker ) {
		if ( false !== strpos( $url, $marker ) ) {
			return true;
		}
	}
	if ( function_exists( 'wc_get_checkout_url' ) && untrailingslashit( wc_get_checkout_url() ) !== untrailingslashit( home_url() ) && 0 === strpos( $url, wc_get_checkout_url() ) ) {
		return true;
	}
	return false;
}

function bakery_ordering_customer_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
	if ( ! $user instanceof WP_User || ! bakery_ordering_is_wholesale_customer( $user ) ) {
		return $redirect_to;
	}
	if ( bakery_ordering_customer_keep_redirect( $requested_redirect_to ) ) {
		return $requested_redirect_to;
	}
	if ( bakery_ordering_customer_keep_redirect( $redirect_to ) ) {
		return $redirect_to;
	}
	return bakery_ordering_customer_landing_url();
}
add_filter( 'login_redirect', 'bakery_ordering_customer_login_redirect', 20, 3 );

function bakery_ordering_customer_wc_login_redirect( $redirect, $user ) {
	if ( ! $user instanceof WP_User || ! bakery_ordering_is_wholesale_customer( $user ) ) {
		return $redirect;
	}
	if ( bakery_ordering_customer_keep_redirect( $redirect ) ) {
		return $redirect;
	}
	return bakery_ordering_customer_landing_url();
}
add_filter( 'woocommerce_login_redirect', 'bakery_ordering_customer_wc_login_redirect', 20, 2 );

function bakery_ordering_customer_block_admin() {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	global $pagenow;
	$allowed = array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' );
	if ( in_array( (string) $pagenow, $allowed, true ) ) {
		return;
	}
	if ( ! bakery_ordering_is_wholesale_customer() ) {
		return;
	}
	wp_safe_redirect( bakery_ordering_customer_landing_url() );
	exit;
}
add_action( 'admin_init', 'bakery_ordering_customer_block_admin', 1 );

function bakery_ordering_customer_hide_admin_bar( $show ) {
	return bakery_ordering_is_wholesale_customer() ? false : $show;
}
add_filter( 'show_admin_bar', 'bakery_ordering_customer_hide_admin_bar', 20 );

/** True when the signed-in viewer is a wholesale customer acting for themselves. */
function bakery_ordering_customer_show_sign_out() {
	global $bakery_ordering_customer_view;
	if ( ! empty( $bakery_ordering_customer_view ) || current_user_can( 'manage_options' ) ) {
		return false;
	}
	return bakery_ordering_is_wholesale_customer();
}

function bakery_ordering_customer_sign_out_url() {
	return wp_logout_url( bakery_ordering_customer_landing_url() );
}

function bakery_ordering_customer_thankyou_link( $order_id ) {
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
	if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_bo_wholesale_checkout' ) ) {
		return;
	}
	echo '<p class="bo-wholesale-back-link"><a href="' . esc_url( bakery_ordering_customer_landing_url() ) . '">' . esc_html__( 'Back to Bakery Ordering', 'bakery-ordering' ) . '</a></p>';
}
add_action( 'woocommerce_thankyou', 'bakery_ordering_customer_thankyou_link', 6 );

/** Restore the Wholesale Customer role on an approved customer whose role was removed. */
function bakery_ordering_restore_wholesale_role( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! get_role( 'bakery_ordering_wholesale' ) ) {
		return;
	}
	$profile = get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true );
	if ( ! is_array( $profile ) || 'approved' !== ( $profile['status'] ?? '' ) ) {
		return;
	}
	$user = get_userdata( $user_id );
	if ( $user && ! in_array( 'bakery_ordering_wholesale', (array) $user->roles, true ) ) {
		$user->add_role( 'bakery_ordering_wholesale' );
	}
}
add_action( 'profile_update', 'bakery_ordering_restore_wholesale_role', 20 );

function bakery_ordering_restore_wholesale_role_on_login( $login, $user ) {
	if ( $user instanceof WP_User ) {
		bakery_ordering_restore_wholesale_role( $user->ID );
	}
}
add_action( 'wp_login', 'bakery_ordering_restore_wholesale_role_on_login', 1, 2 );

/** Add a Wholesale Ordering link to the website's main menu. */
function bakery_ordering_customer_menu_link( $items, $args ) {
	if ( ! isset( $args->theme_location ) || 'primary-menu' !== $args->theme_location ) {
		return $items;
	}
	if ( ! is_user_logged_in() || ( ! current_user_can( 'manage_options' ) && ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) ) {
		return $items;
	}
	if ( false !== strpos( (string) $items, 'bakery_dashboard' ) ) {
		return $items;
	}
	$url = bakery_ordering_customer_landing_url();
	$items .= '<li class="menu-item menu-item-type-custom menu-item-object-custom bo-wholesale-menu-link"><a href="' . esc_url( $url ) . '">' . esc_html__( 'Wholesale Ordering', 'bakery-ordering' ) . '</a></li>';
	return $items;
}
add_filter( 'wp_nav_menu_items', 'bakery_ordering_customer_menu_link', 20, 2 );

function bakery_ordering_repair_wholesale_roles() {
	if ( ! get_role( 'bakery_ordering_wholesale' ) ) {
		return;
	}
	if ( ! get_option( 'bakery_ordering_roles_repaired' ) ) {
		$ids = get_users( array( 'fields' => 'ID', 'meta_query' => array( bakery_ordering_customer_status_meta_query( 'approved' ) ) ) );
		foreach ( $ids as $id ) {
			bakery_ordering_restore_wholesale_role( $id );
			if ( (int) $id === get_current_user_id() ) {
				wp_set_current_user( 0 );
				wp_set_current_user( (int) $id );
			}
		}
		update_option( 'bakery_ordering_roles_repaired', 'yes', false );
	}
	if ( ! is_user_logged_in() ) {
		return;
	}
	$user = wp_get_current_user();
	if ( in_array( 'bakery_ordering_wholesale', (array) $user->roles, true ) ) {
		return;
	}
	$profile = get_user_meta( $user->ID, bakery_ordering_customer_meta_key(), true );
	if ( is_array( $profile ) && 'approved' === ( $profile['status'] ?? '' ) ) {
		$user->add_role( 'bakery_ordering_wholesale' );
	}
}
add_action( 'init', 'bakery_ordering_repair_wholesale_roles', 1 );
