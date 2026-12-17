<?php
/** Wholesale applications and customer administration. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_wholesale_role() {
	add_role(
		'bakery_ordering_wholesale',
		__( 'Wholesale Customer', 'bakery-ordering' ),
		array( 'read' => true, 'bakery_ordering_access_wholesale' => true )
	);
}

function bakery_ordering_customer_meta_key() {
	return '_bakery_ordering_customer_' . get_current_blog_id();
}

function bakery_ordering_customer_login_status( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return 'missing';
	}
	return '' === $user->user_activation_key ? 'ready' : 'pending';
}

/** Check both the site's approval and the user's wholesale capability. */
function bakery_ordering_can_access_wholesale( $user_id ) {
	$profile = get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true );
	return 'approved' === ( $profile['status'] ?? '' ) && user_can( $user_id, 'bakery_ordering_access_wholesale' );
}

function bakery_ordering_customer_input( $source, $field ) {
	return isset( $source[ $field ] ) && is_string( $source[ $field ] ) ? wp_unslash( $source[ $field ] ) : '';
}

function bakery_ordering_clean_phone( $value ) {
	$digits = preg_replace( '/\D+/', '', $value );
	if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
		$digits = substr( $digits, 1 );
	}
	if ( 10 !== strlen( $digits ) ) {
		return '';
	}
	return sprintf( '(%s) %s-%s', substr( $digits, 0, 3 ), substr( $digits, 3, 3 ), substr( $digits, 6, 4 ) );
}

function bakery_ordering_wholesale_application() {
	$message = sanitize_key( bakery_ordering_customer_input( $_GET, 'bakery_application' ) );
	$profile = get_user_meta( get_current_user_id(), bakery_ordering_customer_meta_key(), true );

	ob_start();
	if ( 'received' === $message ) {
		?>
		<p><?php esc_html_e( 'If a new account was created, check your email to set your password. If you already have an account, sign in to apply or check your application.', 'bakery-ordering' ); ?></p>
		<?php
	}
	if ( ! is_user_logged_in() ) {
		?>
		<p><a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Sign in with an existing account', 'bakery-ordering' ); ?></a></p>
		<?php
	}
	if ( ! empty( $profile['status'] ) ) {
		?>
		<p><?php echo esc_html( sprintf( __( 'Wholesale application status: %s', 'bakery-ordering' ), bakery_ordering_customer_statuses()[ $profile['status'] ] ?? '' ) ); ?></p>
		<?php
	} elseif ( ! is_multisite() || is_user_logged_in() ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bakery_ordering_apply_wholesale">
			<?php wp_nonce_field( 'bakery_ordering_apply_wholesale' ); ?>
			<p><label><?php esc_html_e( 'Business name (optional)', 'bakery-ordering' ); ?> <input type="text" name="business" maxlength="150"></label></p>
			<p><label><?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?> <input type="text" name="contact" maxlength="150" autocomplete="name" required></label></p>
			<p><label><?php esc_html_e( 'Phone number', 'bakery-ordering' ); ?> <input type="tel" name="phone" maxlength="14" autocomplete="tel" inputmode="tel" data-bo-phone></label></p>
			<?php if ( ! is_user_logged_in() ) : ?>
				<p><label><?php esc_html_e( 'Email address', 'bakery-ordering' ); ?> <input type="email" name="email" maxlength="100" autocomplete="email" required></label></p>
			<?php endif; ?>
			<p><button type="submit"><?php esc_html_e( 'Submit wholesale application', 'bakery-ordering' ); ?></button></p>
		</form>
		<?php
	}
	return ob_get_clean();
}
add_shortcode( 'bakery_ordering_wholesale_application', 'bakery_ordering_wholesale_application' );

function bakery_ordering_apply_wholesale() {
	check_admin_referer( 'bakery_ordering_apply_wholesale' );
	$business = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'business' ) ) );
	$contact = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'contact' ) ) );
	$phone_input = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'phone' ) ) );
	$phone = bakery_ordering_clean_phone( $phone_input );
	$user_id = get_current_user_id();
	$created = false;
	if ( '' === $contact || ( '' !== $phone_input && '' === $phone ) || strlen( $business ) > 150 || strlen( $contact ) > 150 || ( ! $user_id && is_multisite() ) ) {
		wp_die( esc_html__( 'Enter a contact name and sign in if required.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}

	if ( ! $user_id ) {
		$email = bakery_ordering_customer_input( $_POST, 'email' );
		if ( ! is_email( $email ) || strlen( $email ) > 100 ) {
			wp_die( esc_html__( 'Enter a valid email address.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}

		if ( ! email_exists( $email ) ) {
			$user_id = bakery_ordering_insert_customer_user( $email, bakery_ordering_customer_name( $business, $contact ) );
			$created = ! is_wp_error( $user_id );
			if ( ! $created && ! email_exists( $email ) ) {
				wp_die( esc_html__( 'Account creation failed. Please try again.', 'bakery-ordering' ), '', array( 'response' => 500 ) );
			}
		}
	}

	if ( $created ) {
		wp_new_user_notification( $user_id, null, 'user' );
	}
	if ( $user_id && ! is_wp_error( $user_id ) && ! get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true ) ) {
		if ( ! bakery_ordering_add_customer_profile( $user_id, $user_id, $business, $contact, $phone, 'pending' )
			&& ! get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true ) ) {
			wp_die( esc_html__( 'The application could not be saved. Sign in to retry if you have an account.', 'bakery-ordering' ), '', array( 'response' => 500 ) );
		}
	}
	wp_safe_redirect( add_query_arg( 'bakery_application', 'received', wp_get_referer() ?: home_url( '/' ) ) );
	exit;
}
add_action( 'admin_post_bakery_ordering_apply_wholesale', 'bakery_ordering_apply_wholesale' );
add_action( 'admin_post_nopriv_bakery_ordering_apply_wholesale', 'bakery_ordering_apply_wholesale' );

function bakery_ordering_customer_statuses() {
	return array(
		'pending'   => __( 'Pending', 'bakery-ordering' ),
		'approved'  => __( 'Approved', 'bakery-ordering' ),
		'declined'  => __( 'Declined', 'bakery-ordering' ),
		'suspended' => __( 'Suspended', 'bakery-ordering' ),
	);
}

function bakery_ordering_customer_event( $actor, $before, $after ) {
	unset( $before['history'], $after['history'] );
	return array( 'actor' => $actor, 'time' => time(), 'before' => $before, 'after' => $after );
}

function bakery_ordering_customer_search_ids( $term ) {
	global $wpdb;
	$term = trim( $term );
	if ( '' === $term ) {
		return array();
	}
	$like = '%' . $wpdb->esc_like( $term ) . '%';
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT u.ID
			FROM {$wpdb->users} AS u
			LEFT JOIN {$wpdb->usermeta} AS um ON um.user_id = u.ID
			WHERE (u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_nicename LIKE %s OR um.meta_value LIKE %s)",
			$like,
			$like,
			$like,
			$like,
			$like
		)
	);
	return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
}

function bakery_ordering_customer_name( $business, $contact ) {
	return '' !== trim( $business ) ? trim( $business ) : trim( $contact );
}

function bakery_ordering_customer_login( $name, $email ) {
	$base = sanitize_user( sanitize_title( $name ), true );
	if ( '' === $base ) {
		$base = sanitize_user( strtok( $email, '@' ), true );
	}
	$base = substr( $base ?: 'wholesale-customer', 0, 50 );
	$login = $base;
	$suffix = 2;
	while ( username_exists( $login ) ) {
		$ending = '-' . $suffix++;
		$login = substr( $base, 0, 60 - strlen( $ending ) ) . $ending;
	}
	return $login;
}

function bakery_ordering_insert_customer_user( $email, $name, $username = '' ) {
	$user_id = wp_insert_user(
		array(
			'user_login' => $username ?: bakery_ordering_customer_login( $name, $email ),
			'user_email' => $email,
			'user_pass'  => wp_generate_password( 32 ),
			'display_name' => $name,
			'first_name' => $name,
			'role'       => 'subscriber',
		)
	);
	if ( ! is_wp_error( $user_id ) ) {
		update_user_meta( $user_id, '_bakery_ordering_created_user', '1' );
	}
	return $user_id;
}

function bakery_ordering_add_customer_profile( $user_id, $actor, $business, $contact, $phone, $status ) {
	$profile = array( 'status' => $status, 'business' => $business, 'contact' => $contact, 'phone' => $phone, 'group' => 0, 'tax' => 'taxable' );
	$profile['history'] = array( bakery_ordering_customer_event( $actor, array(), $profile ) );
	return add_user_meta( $user_id, bakery_ordering_customer_meta_key(), wp_slash( $profile ), true );
}

function bakery_ordering_customer_add_error( $code, $posted ) {
	$key = 'bakery_ordering_customer_form_' . get_current_user_id();
	$values = array();
	foreach ( array( 'business', 'contact', 'phone', 'email', 'username', 'display_name_source' ) as $field ) {
		$values[ $field ] = isset( $posted[ $field ] ) && is_string( $posted[ $field ] ) ? sanitize_text_field( wp_unslash( $posted[ $field ] ) ) : '';
	}
	set_transient( $key, $values, 5 * MINUTE_IN_SECONDS );
	$dashboard = isset( $posted['dashboard'] );
	$redirect = $dashboard
		? add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'customers', 'customer_action' => 'add', 'error' => $code ), home_url( '/' ) )
		: add_query_arg( array( 'page' => 'bakery-ordering-customers', 'view' => 'add', 'error' => $code ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $redirect );
	exit;
}

function bakery_ordering_create_customer() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'create_users' ) ) {
		wp_die( esc_html__( 'You cannot add wholesale customers.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_create_customer' );

	$business = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'business' ) ) );
	$contact = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'contact' ) ) );
	$phone_input = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'phone' ) ) );
	$phone = bakery_ordering_clean_phone( $phone_input );
	$email = trim( bakery_ordering_customer_input( $_POST, 'email' ) );
	$username = trim( bakery_ordering_customer_input( $_POST, 'username' ) );
	$display_name_source = bakery_ordering_customer_input( $_POST, 'display_name_source' );
	if ( ! in_array( $display_name_source, array( 'contact', 'business' ), true ) || ( 'business' === $display_name_source && '' === $business ) ) {
		bakery_ordering_customer_add_error( 'display_name_source', $_POST );
	}
	if ( '' === $contact || ( '' !== $phone_input && '' === $phone ) || strlen( $business ) > 150 || strlen( $contact ) > 150 || ! is_email( $email ) || strlen( $email ) > 100 ) {
		wp_die( esc_html__( 'Enter a contact name and a valid email address.', 'bakery-ordering' ), '', array( 'response' => 400, 'back_link' => true ) );
	}

	$user = get_user_by( 'email', $email );
	$created = false;
	if ( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) || ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) ) {
			wp_die( esc_html__( 'You cannot use this WordPress account.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
		}
	} else {
		$clean_username = sanitize_user( $username, true );
		if ( $username !== $clean_username ) {
			bakery_ordering_customer_add_error( 'username_characters', $_POST );
		}
		if ( strlen( $username ) < 3 || strlen( $username ) > 60 || ! validate_username( $username ) ) {
			bakery_ordering_customer_add_error( 'username_invalid', $_POST );
		}
		$illegal_logins = apply_filters( 'illegal_user_logins', array() );
		if ( username_exists( $username ) ) {
			bakery_ordering_customer_add_error( 'username_taken', $_POST );
		}
		if ( in_array( strtolower( $username ), array_map( 'strtolower', (array) $illegal_logins ), true ) ) {
			bakery_ordering_customer_add_error( 'username_illegal', $_POST );
		}
		$display_name = 'business' === $display_name_source ? $business : $contact;
		$user_id = bakery_ordering_insert_customer_user( $email, $display_name, $username );
		if ( is_wp_error( $user_id ) ) {
			wp_die( esc_html( $user_id->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$user = new WP_User( $user_id );
		$created = true;
	}

	$added = bakery_ordering_add_customer_profile( $user->ID, get_current_user_id(), $business, $contact, $phone, 'approved' );
	if ( $added ) {
		$user->add_role( 'bakery_ordering_wholesale' );
	}
	if ( $created ) {
		wp_new_user_notification( $user->ID, null, 'user' );
	}

	if ( ! $added && ! get_user_meta( $user->ID, bakery_ordering_customer_meta_key(), true ) ) {
		wp_die( esc_html__( 'The wholesale profile could not be saved. Retry with the same email address.', 'bakery-ordering' ), '', array( 'response' => 500, 'back_link' => true ) );
	}

	$redirect_args = array( 'customer' => $user->ID, 'added' => $added ? '1' : 'existing' );
	$redirect = isset( $_POST['dashboard'] ) ? add_query_arg( array_merge( array( 'bakery_dashboard' => '1', 'view' => 'customers' ), $redirect_args ), home_url( '/' ) ) : add_query_arg( array_merge( array( 'page' => 'bakery-ordering-customers' ), $redirect_args ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_bakery_ordering_create_customer', 'bakery_ordering_create_customer' );

function bakery_ordering_save_customer() {
	$user_id = absint( bakery_ordering_customer_input( $_POST, 'customer_id' ) );
	if ( ! $user_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html__( 'You cannot manage this customer.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_save_customer_' . $user_id );

	$user = new WP_User( $user_id );
	$key = bakery_ordering_customer_meta_key();
	$before = get_user_meta( $user_id, $key, true );
	if ( ! $user->exists() || ! is_array( $before ) ) {
		wp_die( esc_html__( 'Wholesale application unavailable.', 'bakery-ordering' ), '', array( 'response' => 404 ) );
	}

	if ( count( $before['history'] ) !== absint( bakery_ordering_customer_input( $_POST, 'revision' ) ) ) {
		wp_die( esc_html__( 'This customer changed since you opened the profile. Reload it and try again.', 'bakery-ordering' ), '', array( 'response' => 409 ) );
	}

	$status = bakery_ordering_customer_input( $_POST, 'status' );
	$business = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'business' ) ) );
	$contact = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'contact' ) ) );
	$phone_input = trim( sanitize_text_field( bakery_ordering_customer_input( $_POST, 'phone' ) ) );
	$phone = bakery_ordering_clean_phone( $phone_input );
	$display_name_source = bakery_ordering_customer_input( $_POST, 'display_name_source' );
	$tax = bakery_ordering_customer_input( $_POST, 'tax' );
	$group_id = absint( bakery_ordering_customer_input( $_POST, 'group' ) );
	$tax_exempt_attachment = absint( $before['tax_exempt_attachment'] ?? 0 );
	$tax_exempt_attachment_to_delete = 0;
	$groups = wp_list_pluck( bakery_ordering_price_groups(), 'ID' );
	if ( '' === $contact || ( '' !== $phone_input && '' === $phone ) || strlen( $business ) > 150 || strlen( $contact ) > 150 || ! in_array( $display_name_source, array( 'contact', 'business' ), true ) || ( 'business' === $display_name_source && '' === $business ) || ! isset( bakery_ordering_customer_statuses()[ $status ] ) || ! in_array( $tax, array( 'taxable', 'exempt' ), true )
		|| ( $group_id && ! in_array( $group_id, $groups, true ) ) ) {
		wp_die( esc_html__( 'Select a valid status, pricing group, and tax setting.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
	}

	if ( '1' === bakery_ordering_customer_input( $_POST, 'remove_tax_exempt_form' ) && $tax_exempt_attachment ) {
		$tax_exempt_attachment_to_delete = $tax_exempt_attachment;
		$tax_exempt_attachment = 0;
	} elseif ( isset( $_FILES['tax_exempt_form'] ) && UPLOAD_ERR_NO_FILE !== $_FILES['tax_exempt_form']['error'] ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You cannot upload tax-exempt forms.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
		}
		if ( UPLOAD_ERR_OK !== $_FILES['tax_exempt_form']['error'] ) {
			wp_die( esc_html__( 'The tax-exempt form could not be uploaded. Please try again.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		$file = $_FILES['tax_exempt_form'];
		$checked_type = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ) );
		$allowed_types = array( 'application/pdf', 'image/jpeg', 'image/png' );
		if ( empty( $checked_type['type'] ) || ! in_array( $checked_type['type'], $allowed_types, true ) ) {
			wp_die( esc_html__( 'Upload a PDF, JPG, or PNG tax-exempt form.', 'bakery-ordering' ), '', array( 'response' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_upload( 'tax_exempt_form', 0 );
		if ( is_wp_error( $attachment_id ) ) {
			wp_die( esc_html( $attachment_id->get_error_message() ), '', array( 'response' => 400 ) );
		}
		$tax_exempt_attachment = (int) $attachment_id;
		update_post_meta( $attachment_id, '_bakery_ordering_customer_id', $user_id );
	}

	$after = array_replace( $before, array( 'status' => $status, 'business' => $business, 'contact' => $contact, 'phone' => $phone, 'group' => $group_id, 'tax' => $tax, 'display_name_source' => $display_name_source, 'tax_exempt_attachment' => $tax_exempt_attachment ) );
	if ( $after !== $before ) {
		$after['history'][] = bakery_ordering_customer_event( get_current_user_id(), $before, $after );
		if ( ! update_user_meta( $user_id, $key, wp_slash( $after ), $before ) ) {
			wp_die( esc_html__( 'The customer could not be saved. Reload the profile and try again.', 'bakery-ordering' ), '', array( 'response' => 409 ) );
		}
	}
	if ( $tax_exempt_attachment_to_delete ) {
		wp_delete_attachment( $tax_exempt_attachment_to_delete, true );
	}

	$display_name = 'business' === $display_name_source ? $business : $contact;
	global $wpdb;
	$updated = $wpdb->update(
		$wpdb->users,
		array( 'display_name' => $display_name ),
		array( 'ID' => $user_id ),
		array( '%s' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		wp_die( esc_html__( 'The WordPress display name could not be saved.', 'bakery-ordering' ), '', array( 'response' => 500 ) );
	}
	// The Users list builds its Name column from first_name and last_name.
	// Keep the selected name together so business names and single names render verbatim.
	update_user_meta( $user_id, 'first_name', wp_slash( $display_name ) );
	delete_user_meta( $user_id, 'last_name' );
	clean_user_cache( $user_id );
	$user = get_userdata( $user_id );
	if ( ! $user || $user->display_name !== $display_name || $user->first_name !== $display_name || '' !== (string) $user->last_name ) {
		wp_die( esc_html__( 'WordPress did not save the selected display name. Reload the profile and try again.', 'bakery-ordering' ), '', array( 'response' => 500 ) );
	}

	// Preserve existing roles. Read the latest profile in case another manager saved concurrently.
	$current = get_user_meta( $user_id, $key, true );
	if ( 'approved' === ( $current['status'] ?? '' ) ) {
		$user->add_role( 'bakery_ordering_wholesale' );
	} else {
		$user->remove_role( 'bakery_ordering_wholesale' );
	}

	$redirect = isset( $_POST['dashboard'] ) ? add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'customers', 'customer' => $user_id, 'saved' => 1 ), home_url( '/' ) ) : add_query_arg( array( 'page' => 'bakery-ordering-customers', 'customer' => $user_id, 'saved' => 1 ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_bakery_ordering_save_customer', 'bakery_ordering_save_customer' );

function bakery_ordering_delete_customer() {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( esc_html__( 'Invalid request method.', 'bakery-ordering' ), '', array( 'response' => 405 ) );
	}
	$user_id = absint( bakery_ordering_customer_input( $_POST, 'customer_id' ) );
	if ( ! $user_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'delete_user', $user_id ) ) {
		wp_die( esc_html__( 'You cannot delete this customer.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_confirm_delete_customer_' . $user_id );
	$user = get_userdata( $user_id );
	$profile = get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true );
	if ( ! $user || ! is_array( $profile ) || $user_id === get_current_user_id() || in_array( 'administrator', $user->roles, true ) || in_array( 'shop_manager', $user->roles, true ) || user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'This account cannot be deleted.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	$attachment_id = absint( $profile['tax_exempt_attachment'] ?? 0 );
	delete_user_meta( $user_id, bakery_ordering_customer_meta_key() );
	$user->remove_role( 'bakery_ordering_wholesale' );
	if ( $attachment_id && absint( get_post_meta( $attachment_id, '_bakery_ordering_customer_id', true ) ) === $user_id ) {
		wp_delete_attachment( $attachment_id, true );
	}
	$remaining_roles = array_diff( $user->roles, array( 'subscriber', 'customer' ) );
	$has_orders = function_exists( 'wc_get_orders' ) && wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 1, 'return' => 'ids' ) );
	$can_delete_account = '1' === get_user_meta( $user_id, '_bakery_ordering_created_user', true ) && ! $remaining_roles && ! $has_orders;
	if ( $can_delete_account ) {
		wp_delete_user( $user_id );
		$notice = 'deleted';
	} else {
		$notice = 'kept';
	}
	$dashboard = isset( $_POST['dashboard'] );
	$redirect = $dashboard
		? add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'customers', 'customer_deleted' => $notice ), home_url( '/' ) )
		: add_query_arg( array( 'page' => 'bakery-ordering-customers', 'customer_deleted' => $notice ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_bakery_ordering_delete_customer', 'bakery_ordering_delete_customer' );

function bakery_ordering_customer_status_meta_query( $status ) {
	// Status is the first key. Exclude old statuses inside the history.
	return array( 'key' => bakery_ordering_customer_meta_key(), 'compare' => 'REGEXP', 'value' => '^a:[0-9]+:[{]' . serialize( 'status' ) . serialize( $status ) );
}

function bakery_ordering_customers_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$dashboard_mode = isset( $_GET['bakery_dashboard'] );
	$base_url = $dashboard_mode ? add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'customers' ), home_url( '/' ) ) : admin_url( 'admin.php?page=bakery-ordering-customers' );
	$user_id = absint( bakery_ordering_customer_input( $_GET, 'customer' ) );
	$statuses = bakery_ordering_customer_statuses();
	$can_add = current_user_can( 'create_users' );
	$show_add = $dashboard_mode ? 'add' === bakery_ordering_customer_input( $_GET, 'customer_action' ) : 'add' === bakery_ordering_customer_input( $_GET, 'view' );
	echo '<div class="bo-customer-area"><div class="bo-card bo-catalog-panel bo-customer-panel">';
	$deleted_notice = bakery_ordering_customer_input( $_GET, 'customer_deleted' );
	if ( 'deleted' === $deleted_notice ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Customer and login deleted.', 'bakery-ordering' ) . '</p></div>';
	} elseif ( 'kept' === $deleted_notice ) {
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Customer removed. WordPress account kept because it has orders or other roles.', 'bakery-ordering' ) . '</p></div>';
	}
	if ( $user_id ) {
		echo '<p class="bo-customer-back"><a href="' . esc_url( $base_url ) . '">← ' . esc_html__( 'All customers', 'bakery-ordering' ) . '</a></p>';
	}
	if ( ! $user_id && ! $show_add ) {
		echo '<div class="bo-customer-panel-header"><div><h2>' . esc_html__( 'Customer directory', 'bakery-ordering' ) . '</h2><p>' . esc_html__( 'Review wholesale accounts and manage access.', 'bakery-ordering' ) . '</p></div>';
		if ( $can_add ) {
			echo '<a class="bo-customer-add-button" href="' . esc_url( add_query_arg( $dashboard_mode ? 'customer_action' : 'view', 'add', $base_url ) ) . '">' . esc_html__( 'Add Customer', 'bakery-ordering' ) . '</a>';
		}
		echo '</div>';
	}
	echo '<hr class="wp-header-end">';
	if ( $can_add && $show_add ) {
		require __DIR__ . '/../templates/customer-add.php';
		echo '</div></div>';
		return;
	}
	if ( $user_id ) {
		$user = get_userdata( $user_id );
		$profile = get_user_meta( $user_id, bakery_ordering_customer_meta_key(), true );
		if ( $user && is_array( $profile ) && current_user_can( 'edit_user', $user_id ) ) {
			require __DIR__ . '/../templates/customer-profile.php';
		} else {
			echo '<p>' . esc_html__( 'Customer profile unavailable.', 'bakery-ordering' ) . '</p>';
		}
		echo '</div></div>';
		return;
	}

	$status = sanitize_key( bakery_ordering_customer_input( $_GET, 'status' ) );
	$search = sanitize_text_field( bakery_ordering_customer_input( $_GET, 's' ) );
	$page = max( 1, absint( bakery_ordering_customer_input( $_GET, 'paged' ) ) );
	$search_ids = bakery_ordering_customer_search_ids( $search );
	if ( '' !== $search && ! $search_ids ) {
		$search_ids = array( 0 );
	}
	$query = new WP_User_Query(
		array(
			'meta_query'     => array(
				isset( $statuses[ $status ] )
					? bakery_ordering_customer_status_meta_query( $status )
					: array( 'key' => bakery_ordering_customer_meta_key(), 'compare' => 'EXISTS' ),
			),
			'include'        => '' === $search ? array() : $search_ids,
			'number'         => 25,
			'paged'          => $page,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		)
	);
	?>
	<form method="get" class="bo-customer-filters">
		<input type="hidden" name="page" value="bakery-ordering-customers">
	<label class="bo-product-search bo-customer-search" for="bo-customer-search-input"><?php esc_html_e( 'Search customers', 'bakery-ordering' ); ?> <input id="bo-customer-search-input" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, business, email, phone…', 'bakery-ordering' ); ?>"></label>
		<label><?php esc_html_e( 'Status', 'bakery-ordering' ); ?>
			<select name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'bakery-ordering' ); ?></option>
				<?php foreach ( $statuses as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button class="button"><?php esc_html_e( 'Filter', 'bakery-ordering' ); ?></button>
	</form>
	<?php $customers = $query->get_results(); ?>
	<div class="bo-customer-grid">
		<?php foreach ( $customers as $customer ) :
			$profile = get_user_meta( $customer->ID, bakery_ordering_customer_meta_key(), true );
			$contact_name = $profile['contact'] ?? $customer->display_name;
			$customer_name = bakery_ordering_customer_name( $profile['business'], $contact_name );
			$customer_initial = function_exists( 'mb_substr' ) ? mb_substr( $customer_name, 0, 1 ) : substr( $customer_name, 0, 1 );
			$sample_order_number = sprintf( 'HB-%04d', 1040 + (int) $customer->ID );
			$sample_order_url = add_query_arg( array( 'bakery_dashboard' => '1', 'view' => 'order', 'customer' => $customer->ID, 'order' => $sample_order_number ), home_url( '/' ) );
			?>
			<article class="bo-customer-card" data-bo-customer-card="<?php echo esc_attr( strtolower( implode( ' ', array( $customer_name, $profile['contact'] ?? '', $profile['phone'] ?? '', $customer->user_email, $customer->display_name, $sample_order_number ) ) ) ); ?>">
				<div class="bo-customer-card-top"><span class="bo-customer-avatar"><?php echo esc_html( strtoupper( $customer_initial ) ); ?></span><span class="bo-customer-status"><?php echo esc_html( $statuses[ $profile['status'] ] ?? '' ); ?></span></div>
				<h3><?php echo esc_html( $customer_name ); ?></h3>
				<div class="bo-customer-card-details">
					<?php if ( ! empty( $profile['business'] ) || $contact_name !== $customer_name ) : ?><p><?php echo bakery_ordering_icon( 'user-filled' ); ?><span><?php echo esc_html( $contact_name ); ?></span></p><?php endif; ?>
					<?php if ( ! empty( $profile['phone'] ) ) : ?><p><?php echo bakery_ordering_icon( 'phone-filled' ); ?><span><?php echo esc_html( $profile['phone'] ); ?></span></p><?php endif; ?>
					<p><?php echo bakery_ordering_icon( 'mail-filled' ); ?><span><?php echo esc_html( $customer->user_email ); ?></span></p>
				</div>
				<div class="bo-customer-card-actions">
					<div class="bo-customer-order-preview-wrap" data-bo-order-preview>
						<a class="bo-card-add-category bo-customer-order-history-link" href="<?php echo esc_url( add_query_arg( array( 'customer' => $customer->ID, 'history' => 'orders' ), $base_url ) . '#bo-customer-history' ); ?>"><?php esc_html_e( 'Order History', 'bakery-ordering' ); ?></a>
						<a class="bo-latest-order-preview" href="<?php echo esc_url( $sample_order_url ); ?>" data-bo-order-preview-card hidden>
							<span class="bo-latest-order-preview-label"><?php esc_html_e( 'Latest order', 'bakery-ordering' ); ?></span>
							<span class="bo-latest-order-preview-heading"><strong><?php echo esc_html( sprintf( __( 'Order #%s', 'bakery-ordering' ), $sample_order_number ) ); ?></strong><span><?php esc_html_e( 'Delivered', 'bakery-ordering' ); ?></span></span>
							<span class="bo-latest-order-preview-date"><?php esc_html_e( 'Delivered November 17, 2026', 'bakery-ordering' ); ?></span>
							<span class="bo-latest-order-preview-summary"><?php esc_html_e( '3 products · 24 total items', 'bakery-ordering' ); ?><strong><?php esc_html_e( '$128.50', 'bakery-ordering' ); ?></strong></span>
							<span class="bo-latest-order-preview-products"><?php esc_html_e( 'Croissants, Blueberry Muffins, Sourdough Loaves', 'bakery-ordering' ); ?></span>
							<span class="bo-latest-order-preview-action"><?php esc_html_e( 'View order', 'bakery-ordering' ); ?> <span aria-hidden="true">→</span></span>
						</a>
					</div>
					<a class="bo-customer-view-icon" href="<?php echo esc_url( add_query_arg( 'customer', $customer->ID, $base_url ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View %s', 'bakery-ordering' ), $customer_name ) ); ?>" title="<?php esc_attr_e( 'View customer', 'bakery-ordering' ); ?>"><span class="dashicons dashicons-search" aria-hidden="true"></span></a>
				</div>
			</article>
		<?php endforeach; ?>
		<?php if ( $can_add ) : ?>
			<a class="bo-add-product-card bo-add-customer-card" href="<?php echo esc_url( add_query_arg( $dashboard_mode ? 'customer_action' : 'view', 'add', $base_url ) ); ?>"><?php echo bakery_ordering_icon( 'user-add' ); ?><span><?php esc_html_e( 'Add Customer', 'bakery-ordering' ); ?></span></a>
		<?php elseif ( ! $customers ) : ?>
			<div class="bo-empty-state"><span><?php echo bakery_ordering_icon( 'users' ); ?></span><h3><?php esc_html_e( 'No customers found', 'bakery-ordering' ); ?></h3><p><?php esc_html_e( 'Try a different search or add a wholesale customer.', 'bakery-ordering' ); ?></p></div>
		<?php endif; ?>
		<p class="bo-customer-live-empty" hidden><?php esc_html_e( 'No customers match that search.', 'bakery-ordering' ); ?></p>
	</div>
	<?php
	echo wp_kses_post( paginate_links( array( 'current' => $page, 'total' => (int) ceil( $query->get_total() / 25 ) ) ) );
	?>
	<script>
	(function () {
		var input = document.getElementById('bo-customer-search-input');
		var grid = document.querySelector('.bo-customer-grid');
		if (!input || !grid) {
			return;
		}
		var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-bo-customer-card]'));
		var empty = grid.querySelector('.bo-customer-live-empty');
		if (!empty) {
			empty = document.createElement('p');
			empty.className = 'bo-customer-live-empty';
			empty.textContent = 'No customers match that search.';
			empty.hidden = true;
			grid.appendChild(empty);
		}
		empty.style.display = 'flex';
		empty.style.height = '96px';
		empty.style.minHeight = '0';
		empty.style.padding = '0 24px';
		empty.style.alignItems = 'center';
		empty.style.justifyContent = 'center';
		empty.style.lineHeight = '1.2';
		input.addEventListener('input', function () {
			var query = input.value.trim().toLowerCase();
			var visible = 0;
			cards.forEach(function (card) {
				var matches = !query || (card.getAttribute('data-bo-customer-card') || '').indexOf(query) !== -1;
				card.hidden = !matches;
				if (matches) {
					visible += 1;
				}
			});
			empty.hidden = !query || visible !== 0;
		});
	}());
	</script>
	<?php
	echo '</div></div>';
}
