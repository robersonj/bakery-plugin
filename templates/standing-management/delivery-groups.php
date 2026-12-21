<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php foreach ( $groups as $group ) :
	$collapsed = ! $sheet && ! empty( $collapse_delivery_groups );
	?>
	<?php if ( $collapsed ) : ?><details class="bo-card bo-plan-customer bo-plan-customer-collapsed">
	<?php else : ?><section class="<?php echo $sheet ? 'bo-plan-delivery-sheet' : 'bo-card bo-plan-customer'; ?>">
	<?php endif; ?>
		<?php if ( $sheet ) : ?>
			<h1><?php echo esc_html( $group['name'] ); ?></h1>
			<p><?php echo esc_html( 'Delivery sheet · ' . $heading ); ?></p>
		<?php else : ?>
			<?php $group_summary = bakery_ordering_plan_summary( $group['rows'] ); ?>
			<?php if ( $collapsed ) : ?><summary class="bo-plan-group-title"><strong><?php echo esc_html( $group['name'] ); ?></strong>
				<span><?php echo esc_html( sprintf( _n( '%s order', '%s orders', count( $group['rows'] ), 'bakery-ordering' ), number_format_i18n( count( $group['rows'] ) ) ) ); ?></span>
			<?php else : ?><div class="bo-plan-group-title"><h4><?php echo esc_html( $group['name'] ); ?></h4><?php endif; ?>
				<?php if ( $group_summary['dozens'] > 0 ) : ?><span><?php echo esc_html( bakery_ordering_plan_quantity( array( 'qty' => $group_summary['dozens'], 'unit' => 'Dozen' ) ) ); ?></span><?php endif; ?>
			<?php if ( $collapsed ) : ?></summary><?php else : ?></div><?php endif; ?>
		<?php endif; ?>
		<?php foreach ( $group['rows'] as $delivery ) : ?>
			<div class="bo-plan-delivery-row">
				<header>
					<strong><?php echo esc_html( $delivery['label'] ); ?></strong>
					<?php if ( ! $sheet ) : ?>
						<span class="bo-manager-status"><?php echo bakery_ordering_icon( $delivery['included'] ? 'truck' : 'help' ); ?> <?php echo esc_html( implode( ' · ', $delivery['flags'] ) ); ?></span>
					<?php elseif ( in_array( 'One-off adjustment', $delivery['flags'], true ) ) : ?><p>One-off adjustment</p><?php endif; ?>
				</header>
				<?php if ( $delivery['items'] ) : ?>
					<ul class="bo-plan-items"><?php foreach ( $delivery['items'] as $item ) : ?>
						<li><span><?php echo esc_html( $item['name'] ); ?><?php if ( ! empty( $item['icing_quantity'] ) ) : ?> · <?php echo esc_html( bakery_ordering_weekly_icing_quantity_label( $item['icing_quantity'] ) ); ?><?php endif; ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></li>
					<?php endforeach; ?></ul>
				<?php else : ?><p>No item quantities available.</p><?php endif; ?>
				<?php if ( ! $sheet ) : ?><a class="bo-button bo-plan-tools" href="<?php echo esc_url( $delivery['url'] ); ?>">Open</a><?php endif; ?>
			</div>
		<?php endforeach; ?>
	<?php if ( $collapsed ) : ?></details><?php else : ?></section><?php endif; ?>
<?php endforeach; ?>
