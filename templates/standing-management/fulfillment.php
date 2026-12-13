<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$state    = get_option( 'bakery_ordering_fulfillment_state', array() );
$failures = $state['failures'] ?? array();
?>
<h2>WooCommerce fulfillment</h2>
<p>Locked standing-order deliveries are checked hourly. Orders are created for production with the Standing fulfillment status.</p>
<?php if ( ! empty( $state['last_run'] ) ) :
	$last_run = DateTimeImmutable::createFromFormat( DATE_ATOM, $state['last_run'] );
	if ( $last_run ) : ?>
		<p><?php echo esc_html( sprintf( 'Last run %s · %d orders created · %d awaiting retry', wp_date( 'M j, Y g:i A', $last_run->getTimestamp() ), $state['created'], count( $failures ) ) ); ?></p>
	<?php endif; ?>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bo-management-form">
	<?php wp_nonce_field( 'bakery_ordering_run_fulfillment', '_wpnonce', false ); ?>
	<input type="hidden" name="action" value="bakery_ordering_run_fulfillment">
	<button class="bo-button bo-primary" type="submit"><?php echo $failures ? 'Run fulfillment and retry' : 'Run fulfillment now'; ?></button>
</form>
<?php if ( $failures ) : ?>
	<h3>Awaiting retry</h3>
	<div class="bo-management-table-scroll"><table class="bo-management-table">
		<thead><tr><th scope="col">Standing order</th><th scope="col">Delivery date</th><th scope="col">Reason</th></tr></thead>
		<tbody><?php foreach ( $failures as $failure ) : ?>
			<tr><th scope="row"><?php echo esc_html( '#' . $failure['order_id'] ); ?></th><td><?php echo esc_html( $failure['date'] ); ?></td><td><?php echo esc_html( $failure['message'] ); ?></td></tr>
		<?php endforeach; ?></tbody>
	</table></div>
<?php endif; ?>
