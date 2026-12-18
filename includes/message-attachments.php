<?php
/** Private files shared in bakery conversations. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_message_attachment_limits() {
	return array(
		'bytes' => min( wp_max_upload_size(), max( 0, (int) apply_filters( 'bakery_ordering_message_attachment_max_bytes', 10 * MB_IN_BYTES ) ) ),
		'count' => max( 0, (int) apply_filters( 'bakery_ordering_message_attachment_max_count', 3 ) ),
	);
}

function bakery_ordering_message_attachment_types() {
	return array( 'png' => 'image/png', 'jpg|jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf' );
}

function bakery_ordering_message_attachment_error( $code ) {
	$errors = array(
		'attachment_count' => 'Too many files attached.',
		'attachment_size' => 'An attachment is too large. Choose a smaller file and try again.',
		'attachment_type' => 'Choose a PNG, JPEG, WebP, GIF, or PDF file.',
		'attachment_upload' => 'An attachment could not be uploaded. Please try again.',
	);
	return $errors[ $code ] ?? '';
}

function bakery_ordering_message_attachment_path( $filename, $create = false ) {
	if ( ! is_string( $filename ) || ! preg_match( '/\A[a-f0-9-]{36}\.(png|jpe?g|webp|gif|pdf)\z/', $filename ) ) {
		return '';
	}
	$directory = bakery_ordering_private_upload_directory( 'message-attachments', $create );
	$path = $directory ? $directory . $filename : '';
	return $path && ! is_link( $path ) ? $path : '';
}

/** Store a small, high-density preview separately from the original. */
function bakery_ordering_message_attachment_thumbnail( $path ) {
	$dimensions = wp_getimagesize( $path );
	if ( ! $dimensions || max( $dimensions[0], $dimensions[1] ) <= 480 ) {
		return '';
	}
	$editor = wp_get_image_editor( $path );
	if ( is_wp_error( $editor ) || is_wp_error( $editor->resize( 480, 400, false ) ) ) {
		return '';
	}
	$editor->set_quality( 84 );
	$name = wp_generate_uuid4() . '.webp';
	$preview = bakery_ordering_message_attachment_path( $name );
	if ( ! $preview ) {
		return '';
	}
	$saved = $editor->save( $preview, 'image/webp' );
	if ( is_wp_error( $saved ) || $saved['path'] !== $preview || ! is_file( $preview ) || ! chmod( $preview, 0600 ) ) {
		if ( ! is_wp_error( $saved ) && dirname( $saved['path'] ) === dirname( $preview ) ) {
			wp_delete_file( $saved['path'] );
		}
		return '';
	}
	return $name;
}

function bakery_ordering_message_remove_attachments( $files ) {
	if ( ! is_array( $files ) ) {
		return;
	}
	foreach ( $files as $file ) {
		if ( ! is_array( $file ) ) {
			continue;
		}
		foreach ( array( 'stored', 'thumbnail' ) as $key ) {
			$path = bakery_ordering_message_attachment_path( $file[ $key ] ?? '' );
			if ( $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}
}

function bakery_ordering_message_purge_attachments( $id ) {
	$files = get_post_meta( $id, '_bo_message_attachments', true );
	if ( is_array( $files ) && $files ) {
		bakery_ordering_message_remove_attachments( $files );
	}
	delete_post_meta( $id, '_bo_message_attachments' );
}

function bakery_ordering_message_store_attachments( $upload ) {
	$limits = bakery_ordering_message_attachment_limits();
	$types = bakery_ordering_message_attachment_types();
	$validated = array();
	if ( ! is_array( $upload ) ) {
		return new WP_Error( 'attachment_upload', bakery_ordering_message_attachment_error( 'attachment_upload' ) );
	}
	$names = $upload['name'] ?? array();
	if ( ! is_array( $names ) ) {
		return new WP_Error( 'attachment_upload', bakery_ordering_message_attachment_error( 'attachment_upload' ) );
	}
	foreach ( $names as $index => $original ) {
		$error = $upload['error'][ $index ] ?? null;
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			continue;
		}
		$tmp = $upload['tmp_name'][ $index ] ?? '';
		$code = '';
		if ( count( $validated ) >= $limits['count'] ) {
			$code = 'attachment_count';
		} elseif ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			$code = 'attachment_size';
		} elseif ( UPLOAD_ERR_OK !== $error || ! is_string( $tmp ) || ! is_uploaded_file( $tmp ) || ! is_string( $original ) ) {
			$code = 'attachment_upload';
		}
		if ( $code ) {
			return new WP_Error( $code, bakery_ordering_message_attachment_error( $code ) );
		}
		$size = filesize( $tmp );
		if ( ! $size || $size > $limits['bytes'] ) {
			return new WP_Error( 'attachment_size', bakery_ordering_message_attachment_error( 'attachment_size' ) );
		}
		$name = sanitize_file_name( wp_unslash( $original ) );
		$declared = wp_check_filetype( $name, $types );
		$checked = wp_check_filetype_and_ext( $tmp, $name, $types );
		$mime = $checked['type'];
		$real_mime = 'application/pdf' === $mime
			? ( function_exists( 'finfo_open' ) ? ( new finfo( FILEINFO_MIME_TYPE ) )->file( $tmp ) : '' )
			: wp_get_image_mime( $tmp );
		if ( ! $mime || $mime !== $declared['type'] || $mime !== $real_mime ) {
			return new WP_Error( 'attachment_type', bakery_ordering_message_attachment_error( 'attachment_type' ) );
		}
		$validated[] = array(
			'tmp' => $tmp, 'name' => $name, 'mime' => $mime, 'size' => $size,
			'stored' => wp_generate_uuid4() . '.' . strtolower( $checked['ext'] ),
		);
	}

	$stored = array();
	foreach ( $validated as $file ) {
		$path = bakery_ordering_message_attachment_path( $file['stored'], true );
		if ( ! $path || ! move_uploaded_file( $file['tmp'], $path ) || ! chmod( $path, 0600 ) ) {
			bakery_ordering_message_remove_attachments( array_merge( $stored, array( $file ) ) );
			return new WP_Error( 'attachment_upload', bakery_ordering_message_attachment_error( 'attachment_upload' ) );
		}
		unset( $file['tmp'] );
		if ( 0 === strpos( $file['mime'], 'image/' ) ) {
			$file['thumbnail'] = bakery_ordering_message_attachment_thumbnail( $path );
		}
		$stored[] = $file;
	}
	return $stored;
}

function bakery_ordering_message_attachment_payload( $id ) {
	$result = array();
	foreach ( (array) get_post_meta( $id, '_bo_message_attachments', true ) as $index => $file ) {
		if ( ! is_array( $file ) || empty( $file['stored'] ) ) {
			continue;
		}
		$args = array( 'action' => 'bakery_ordering_message_attachment', 'message_id' => $id, 'file' => $index,
			'_wpnonce' => wp_create_nonce( 'bakery_ordering_message_attachment_' . $id . '_' . $index ) );
		// The admin may be viewing the conversation under a wholesale customer's identity.
		if ( ! bakery_ordering_can_manage_orders() ) {
			$args['mode'] = 'customer';
		}
		$result[] = array(
			'name' => $file['name'], 'size_label' => size_format( $file['size'], 1 ),
			'image' => 0 === strpos( $file['mime'], 'image/' ),
			'url' => add_query_arg( $args, admin_url( 'admin-post.php' ) ),
			'preview' => add_query_arg( $args + array( 'preview' => 1 ), admin_url( 'admin-post.php' ) ),
			'download' => add_query_arg( $args + array( 'download' => 1 ), admin_url( 'admin-post.php' ) ),
		);
	}
	return $result;
}

function bakery_ordering_handle_message_attachment() {
	$id = absint( bakery_ordering_customer_input( $_GET, 'message_id' ) );
	$index = bakery_ordering_customer_input( $_GET, 'file' );
	$post = get_post( $id );
	$customer = $post && 'bo_message' === $post->post_type && 'private' === $post->post_status
		? bakery_ordering_messages_customer_for_thread( $post->post_parent ) : 0;
	$user = get_current_user_id();
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $user || ! $customer || ! ctype_digit( $index )
		|| ( ! bakery_ordering_can_manage_orders() && ( $user !== $customer || ! bakery_ordering_can_access_wholesale( $user ) ) ) ) {
		wp_die( 'Attachment access denied.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_message_attachment_' . $id . '_' . $index );
	$files = get_post_meta( $id, '_bo_message_deleted', true ) ? array() : (array) get_post_meta( $id, '_bo_message_attachments', true );
	$file = $files[ $index ] ?? array();
	$path = bakery_ordering_message_attachment_path( $file['stored'] ?? '' );
	$type = $path ? wp_check_filetype( $path, bakery_ordering_message_attachment_types() )['type'] : false;
	if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) || ! $type || $type !== $file['mime'] ) {
		wp_die( 'Attachment unavailable.', '', array( 'response' => 404 ) );
	}
	if ( 0 === strpos( $type, 'image/' ) && '1' === bakery_ordering_customer_input( $_GET, 'preview' ) ) {
		$thumbnail = bakery_ordering_message_attachment_path( $file['thumbnail'] ?? '' );
		if ( $thumbnail && is_file( $thumbnail ) && is_readable( $thumbnail ) ) {
			$path = $thumbnail;
			$type = 'image/webp';
		}
	}
	$disposition = 'application/pdf' === $type || '1' === bakery_ordering_customer_input( $_GET, 'download' ) ? 'attachment' : 'inline';
	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: default-src 'none'; sandbox" );
	header( 'Content-Type: ' . $type );
	header( 'Content-Disposition: ' . $disposition . '; filename="attachment.' . pathinfo( $path, PATHINFO_EXTENSION ) . '"; filename*=UTF-8' . "''" . rawurlencode( $file['name'] ) );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path );
	exit;
}
add_action( 'admin_post_bakery_ordering_message_attachment', 'bakery_ordering_handle_message_attachment' );

function bakery_ordering_message_attachment_delete_post( $id ) {
	if ( 'bo_message' === get_post_type( $id ) ) {
		bakery_ordering_message_remove_attachments( get_post_meta( $id, '_bo_message_attachments', true ) );
	}
}
add_action( 'before_delete_post', 'bakery_ordering_message_attachment_delete_post' );
