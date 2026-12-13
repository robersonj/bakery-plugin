<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! $rows ) : ?>
	<p>No entries to show.</p>
<?php else : ?>
	<ul class="bo-manager-rows">
		<?php foreach ( $rows as $row ) : ?>
			<li>
				<div>
					<strong><?php echo esc_html( $row['customer'] ); ?></strong><br>
					<?php echo esc_html( $row['name'] ); ?>
					<?php if ( 'standing' === ( $row['target']['source'] ?? '' ) ) : ?> · Standing order #<?php echo esc_html( $row['number'] ); ?><?php endif; ?>
					<?php if ( $row['date'] ) : ?> · <?php echo esc_html( bakery_ordering_standing_date_label( $row['date'], 'D, M j' ) ); ?><?php endif; ?>
					<?php if ( isset( $row['fulfillment'] ) ) :
						list( $label, $icon ) = bakery_ordering_fulfillment_statuses()[ $row['fulfillment'] ];
						?><br><span class="bo-manager-status"><?php echo bakery_ordering_icon( $icon ); ?> <?php echo esc_html( $label ); ?></span><?php endif; ?>
					<?php if ( ! empty( $row['status'] ) ) : ?><br><?php echo bakery_ordering_icon( 'calendar' ); ?> <?php echo esc_html( $row['status'] ); ?><?php endif; ?>
				</div>
				<a class="bo-button" href="<?php echo esc_url( $row['url'] ); ?>" aria-label="<?php echo esc_attr( 'Open ' . $row['name'] . ' for ' . $row['customer'] ); ?>">Open</a>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
