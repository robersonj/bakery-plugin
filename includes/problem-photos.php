<?php
/** Store issue evidence outside every known public document root. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_issue_photo_directory( $create = false ) {
	return bakery_ordering_private_upload_directory( 'problem-photos', $create );
}

function bakery_ordering_private_upload_directory( $folder, $create = false ) {
	if ( ! in_array( $folder, array( 'problem-photos', 'message-attachments' ), true ) ) {
		return '';
	}
	$root = $_SERVER['DOCUMENT_ROOT'] ?? '';
	$document_root = $root ? realpath( $root ) : false;
	if ( ! $document_root ) {
		return '';
	}
	$directory = defined( 'BAKERY_ORDERING_PRIVATE_UPLOAD_DIR' )
		? BAKERY_ORDERING_PRIVATE_UPLOAD_DIR
		: dirname( $document_root ) . '/bakery-ordering-private/uploads';
	if ( ! is_string( $directory ) || '' === $directory ) {
		return '';
	}
	$directory = rtrim( $directory, '/\\' ) . '/' . $folder . '-' . get_current_blog_id();
	$roots = array_filter( array_map( 'realpath', array( $document_root, ABSPATH, WP_CONTENT_DIR, wp_get_upload_dir()['basedir'] ) ) );

	// Resolve existing ancestors before any mkdir to catch symlinks and disallow relative paths.
	$ancestor = $directory;
	while ( ! file_exists( $ancestor ) && dirname( $ancestor ) !== $ancestor ) {
		$ancestor = dirname( $ancestor );
	}
	$base = realpath( $ancestor );
	if ( ! $base || ! path_is_absolute( $directory ) || preg_match( '~(?:^|[/\\\\])\.\.(?:$|[/\\\\])~', $directory ) ) {
		return '';
	}
	$path = trailingslashit( wp_normalize_path( $base . substr( $directory, strlen( $ancestor ) ) ) );
	foreach ( $roots as $root ) {
		if ( 0 === strpos( $path, trailingslashit( wp_normalize_path( $root ) ) ) ) {
			return '';
		}
	}
	if ( $create && ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
		return '';
	}
	return is_dir( $path ) ? $path : '';
}

function bakery_ordering_issue_photo_types() {
	return array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
}

function bakery_ordering_issue_store_photo( $file ) {
	if ( ! is_array( $file ) || ( $file && ! isset( $file['error'] ) ) ) {
		return new WP_Error( 'invalid_photo' );
	}
	if ( ! $file || UPLOAD_ERR_NO_FILE === $file['error'] ) {
		return null;
	}
	$tmp = $file['tmp_name'] ?? '';
	if ( UPLOAD_ERR_OK !== $file['error'] || ! is_string( $tmp ) || ! is_uploaded_file( $tmp ) || filesize( $tmp ) > 5 * MB_IN_BYTES ) {
		return new WP_Error( 'invalid_photo' );
	}
	$types = bakery_ordering_issue_photo_types();
	$mime  = wp_get_image_mime( $tmp );
	$ext   = array_search( $mime, $types, true );
	$name  = $file['name'] ?? '';
	$check = is_string( $name ) ? wp_check_filetype( $name, array( 'jpg|jpeg' => $types['jpg'], 'png' => $types['png'], 'webp' => $types['webp'] ) ) : array();
	if ( ! $ext || $mime !== ( $check['type'] ?? false ) ) {
		return new WP_Error( 'invalid_photo' );
	}
	$directory = bakery_ordering_issue_photo_directory( true );
	if ( ! $directory ) {
		return new WP_Error( 'photo_storage' );
	}
	$filename = wp_generate_uuid4() . '.' . $ext;
	if ( ! move_uploaded_file( $tmp, $directory . $filename ) ) {
		return new WP_Error( 'photo_storage' );
	}
	if ( ! chmod( $directory . $filename, 0600 ) ) {
		wp_delete_file( $directory . $filename );
		return new WP_Error( 'photo_storage' );
	}
	return $filename;
}

function bakery_ordering_issue_photo_path( $name ) {
	if ( ! is_string( $name ) || ! preg_match( '/\A[a-f0-9-]{36}\.(jpg|png|webp)\z/', $name ) ) {
		return '';
	}
	$directory = bakery_ordering_issue_photo_directory();
	$path = $directory ? $directory . $name : '';
	return $path && ! is_link( $path ) && is_file( $path ) ? $path : '';
}

function bakery_ordering_issue_delete_photo( $name ) {
	$path = bakery_ordering_issue_photo_path( $name );
	if ( $path ) {
		wp_delete_file( $path );
	}
}

function bakery_ordering_issue_remove_post_photo( $post_id ) {
	if ( 'bo_issue_report' === get_post_type( $post_id ) ) {
		$data = get_post_meta( $post_id, '_bo_issue', true );
		bakery_ordering_issue_delete_photo( $data['photo'] ?? '' );
	}
}
add_action( 'before_delete_post', 'bakery_ordering_issue_remove_post_photo' );

function bakery_ordering_issue_photo_url( $id ) {
	global $bakery_ordering_customer_view;
	$args = array( 'action' => 'bakery_ordering_issue_photo', 'report' => $id );
	if ( ! empty( $bakery_ordering_customer_view ) ) {
		$args['mode'] = 'customer';
	}
	return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'bakery_ordering_issue_photo_' . $id );
}

function bakery_ordering_issue_can_read( $report ) {
	$user = get_current_user_id();
	return $report && ( bakery_ordering_can_manage_orders() || ( $user && $user === $report['customer'] && bakery_ordering_can_access_wholesale( $user ) ) );
}

function bakery_ordering_handle_issue_photo() {
	$id = absint( bakery_ordering_customer_input( $_GET, 'report' ) );
	$report = bakery_ordering_issue_record( $id );
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! bakery_ordering_issue_can_read( $report ) ) {
		wp_die( esc_html__( 'You do not have access to this photo.', 'bakery-ordering' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'bakery_ordering_issue_photo_' . $id );
	$path = bakery_ordering_issue_photo_path( $report['photo'] ?? '' );
	if ( ! $path || ! is_readable( $path ) ) {
		wp_die( esc_html__( 'Photo unavailable.', 'bakery-ordering' ), '', array( 'response' => 404 ) );
	}
	$ext = pathinfo( $path, PATHINFO_EXTENSION );
	nocache_headers();
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Type: ' . bakery_ordering_issue_photo_types()[ $ext ] );
	header( 'Content-Disposition: inline; filename="problem-photo.' . $ext . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path );
	exit;
}
add_action( 'admin_post_bakery_ordering_issue_photo', 'bakery_ordering_handle_issue_photo' );
add_action( 'admin_post_nopriv_bakery_ordering_issue_photo', 'bakery_ordering_handle_issue_photo' );
