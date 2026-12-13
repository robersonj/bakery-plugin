<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$followups = array_filter( bakery_ordering_standing_management_closures( bakery_ordering_standing_management_orders() ), static function ( $row ) use ( $date ) {
	return empty( $row['request']['handled_at'] ) && ( $date === $row['date'] || $date === ( $row['request']['requested_date'] ?? '' ) );
} );
?>
<?php if ( $followups ) : ?>
	<section class="bo-plan-followups">
		<h3>Closure requests affecting this date</h3>
		<ul class="bo-manager-rows"><?php foreach ( $followups as $row ) :
			$id = (int) $row['order']->ID;
			$owner = (int) get_post_meta( $id, '_bo_customer_id', true );
			$url = bakery_ordering_standing_management_url( 'closure-requests', array( 'request' => $id, 'delivery_date' => $row['date'] ) ) . '#closure-' . $id . '-' . $row['date'];
			?><li><div><strong><?php echo esc_html( bakery_ordering_standing_customer_label( $owner ) ); ?></strong><br>
				<?php echo esc_html( $date !== $row['date'] ? 'Requested move to this date' : 'Waiting for a bakery reply' ); ?></div><a class="bo-button" href="<?php echo esc_url( $url ); ?>">Open</a></li>
		<?php endforeach; ?></ul>
	</section>
<?php endif; ?>
