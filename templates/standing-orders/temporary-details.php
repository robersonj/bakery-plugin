<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php foreach ( $temporary_deliveries as $delivery ) :
	$before_items = $delivery['standing_items'];
	$after_items  = $delivery['items'];
	?>
	<div class="bo-standing-inset">
		<strong>Temporary adjustment · <?php echo esc_html( bakery_ordering_standing_date_label( $delivery['date'], 'D, M j' ) ); ?></strong>
		<?php if ( $delivery['skipped'] ) : ?>
			<p>Delivery skipped for this date.</p>
		<?php else : ?>
			<ul><?php foreach ( array_keys( $before_items + $after_items ) as $product_id ) :
				$before = $before_items[ $product_id ] ?? 0;
				$after  = $after_items[ $product_id ] ?? 0;
				if ( $before !== $after ) :
					?><li><?php echo esc_html( sprintf( '%s: %d → %d', get_the_title( $product_id ) ?: 'Unavailable item', $before, $after ) ); ?></li><?php
				endif;
			endforeach; ?></ul>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
