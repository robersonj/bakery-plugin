<?php
/** Remove scheduling state while preserving catalog records and customer accounts. */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'bakery_ordering_catalog_update' );
wp_clear_scheduled_hook( 'bakery_ordering_fulfill_standing_orders' );
delete_option( 'bakery_ordering_private_wholesale_synced' );
