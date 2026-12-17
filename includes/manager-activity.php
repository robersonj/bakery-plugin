<?php
/** Saved events for manager activity that has no existing order history. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function bakery_ordering_register_manager_events() {
	register_post_type( 'bo_manager_event', array(
		'label' => 'Bakery manager events', 'public' => false, 'publicly_queryable' => false,
		'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false, 'query_var' => false,
		'supports' => false, 'capabilities' => array( 'create_posts' => 'do_not_allow' ),
	) );
}
add_action( 'init', 'bakery_ordering_register_manager_events' );

/** Record one event per action, including actions run by cron. */
function bakery_ordering_record_manager_event( $label, $name, $url = '', $source_key = '' ) {
	if ( $source_key ) {
		$existing = get_posts( array(
			'post_type' => 'bo_manager_event', 'post_status' => 'private', 'posts_per_page' => 1,
			'meta_key' => '_bo_event_key', 'meta_value' => $source_key,
		) );
		if ( $existing ) {
			return $existing[0]->ID;
		}
	}
	return wp_insert_post( array(
		'post_type' => 'bo_manager_event', 'post_status' => 'private',
		'post_title' => sanitize_text_field( $name ), 'post_excerpt' => sanitize_text_field( $label ),
		'post_author' => get_current_user_id(),
		'meta_input' => array( '_bo_event_url' => wp_validate_redirect( $url, '' ), '_bo_event_key' => $source_key ),
	), true );
}

function bakery_ordering_saved_manager_events() {
	$events = array();
	foreach ( get_posts( array(
		'post_type' => 'bo_manager_event', 'post_status' => 'private', 'posts_per_page' => 8,
		'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
	) ) as $post ) {
		$events[] = array(
			'at' => get_post_time( 'U', true, $post ), 'label' => $post->post_excerpt,
			'name' => $post->post_title, 'url' => get_post_meta( $post->ID, '_bo_event_url', true ),
			'source_key' => get_post_meta( $post->ID, '_bo_event_key', true ),
		);
	}
	return $events;
}
