<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$incoming_groups = array();
if ( 'new' === $sort ) {
	$review = array();
	$other  = array();
	foreach ( $rows as $row ) {
		if ( bakery_ordering_manager_incoming_needs_review( $row ) ) {
			$review[] = $row;
		} else {
			$other[] = $row;
		}
	}
	$incoming_groups[] = array( 'title' => sprintf( 'Needs review (%s)', number_format_i18n( $review_count ) ), 'rows' => $review, 'review' => true );
	$incoming_groups[] = array( 'title' => 'Other orders', 'rows' => $other, 'review' => false );
} else {
	$incoming_groups[] = array( 'title' => '', 'rows' => $rows, 'review' => false );
}
?>
<?php if ( ! $results ) : ?>
	<p class="bo-incoming-empty">No orders match these filters.</p>
<?php else : ?>
	<?php foreach ( $incoming_groups as $group ) : ?>
		<?php if ( $group['review'] && ! $review_count && ! $filtered ) : ?>
			<p class="bo-incoming-quiet">No new orders to review.</p>
		<?php endif; ?>
		<?php if ( ! $group['rows'] ) { continue; } ?>
		<section class="bo-incoming-group">
			<?php if ( '' !== $group['title'] ) : ?><h2 class="bo-incoming-group-title"><?php echo esc_html( $group['title'] ); ?></h2><?php endif; ?>
			<div class="bo-incoming-table" role="table">
				<div class="bo-incoming-row bo-incoming-head" role="row">
					<span role="columnheader">Delivery date</span>
					<span role="columnheader">Customer</span>
					<span role="columnheader">Order</span>
					<span role="columnheader">Status</span>
					<span role="columnheader" class="bo-incoming-action-head">Action</span>
				</div>
				<?php foreach ( $group['rows'] as $row ) : ?>
					<?php if ( ! empty( $row['weekly_id'] ) ) : ?>
						<?php
						$id = $row['weekly_id'];
						require __DIR__ . '/manager-weekly-request.php';
						?>
					<?php else : ?>
						<?php
						$source    = $row['target']['source'] ?? '';
						$review    = bakery_ordering_manager_incoming_needs_review( $row );
						$status    = $row['fulfillment'] ?? '';
						$label     = bakery_ordering_fulfillment_statuses()[ $status ][0] ?? '';
						$secondary = 'standing' === $source ? 'Standing · ' . $row['name'] : 'One-off order';
						?>
						<div class="bo-incoming-row bo-incoming-item<?php echo $review ? ' is-review' : ''; ?>" role="row">
							<span class="bo-incoming-cell bo-incoming-date" role="cell" data-label="Delivery date"><?php echo esc_html( $row['date'] ? bakery_ordering_standing_date_label( $row['date'], 'D, M j' ) : 'No date' ); ?></span>
							<span class="bo-incoming-cell bo-incoming-customer" role="cell" data-label="Customer"><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['customer'] ); ?></a></span>
							<span class="bo-incoming-cell bo-incoming-order" role="cell" data-label="Order"><span class="bo-incoming-number"><?php echo esc_html( '#' . $row['number'] ); ?></span><span class="bo-incoming-sub"><?php echo esc_html( $secondary ); ?></span></span>
							<span class="bo-incoming-cell bo-incoming-status" role="cell" data-label="Status">
								<?php if ( $label ) : ?><span class="bo-incoming-pill is-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $label ); ?></span><?php endif; ?>
								<?php if ( ! empty( $row['status'] ) ) : ?><span class="bo-incoming-sub"><?php echo esc_html( $row['status'] ); ?></span><?php endif; ?>
							</span>
							<span class="bo-incoming-cell bo-incoming-action" role="cell"><a class="bo-incoming-open<?php echo $review ? ' is-review' : ''; ?>" href="<?php echo esc_url( $row['url'] ); ?>" aria-label="<?php echo esc_attr( ( $review ? 'Review ' : 'Open ' ) . $row['name'] . ' for ' . $row['customer'] ); ?>"><?php echo $review ? 'Review' : 'Open'; ?></a></span>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>
<?php endif; ?>
