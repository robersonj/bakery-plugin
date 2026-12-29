<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$weekly_results = array(
	'confirmed' => 'Weekly order confirmed.',
	'updated' => 'Weekly order updated.',
	'stale' => 'This weekly order changed. Review the current request.',
	'busy' => 'Another change is in progress. Try again.',
	'cycle_exists' => 'This customer already has a weekly order for the next cycle.',
	'unavailable' => 'The customer, delivery date, or WooCommerce is unavailable.',
	'delivery_closed' => 'The bakery is closed on the saved delivery date. Move or decline this request.',
	'save_failed' => 'The weekly order could not be saved. Check the products, selling increments, and WooCommerce links before retrying.',
);
$weekly_result = bakery_ordering_customer_input( $_GET, 'weekly_result' );
?>
<?php if ( isset( $weekly_results[ $weekly_result ] ) ) : ?>
	<p role="status" class="bo-standing-notice"><?php echo esc_html( $weekly_results[ $weekly_result ] ); ?></p>
<?php endif; ?>
