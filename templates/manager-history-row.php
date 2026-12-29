<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php
$secondary = $types[ $row['type'] ];
if ( 'standing' === $row['type'] && $row['name'] ) {
	$secondary .= ' · ' . $row['name'];
}
$status_label = $statuses[ $row['status'] ];
$detail_url = '';
if ( ! empty( $row['detail'] ) ) {
	$record = bakery_ordering_manager_incoming_record( $row['target'] );
	if ( $record ) {
		$detail_url = bakery_ordering_manager_history_url( $list_args + ( $page > 1 ? array( 'bo_page' => $page ) : array() ) + $row['target'] );
	}
}
$expand = '' === $detail_url;
?>
<?php if ( $expand ) : ?>
	<details class="bo-history-expand">
		<summary class="bo-history-row bo-history-item">
<?php else : ?>
	<div class="bo-history-row bo-history-item" role="row">
<?php endif; ?>
		<span class="bo-history-cell bo-history-date" role="cell"><?php echo esc_html( $row['date'] ? bakery_ordering_standing_date_label( $row['date'], 'D, M j' ) : 'No date' ); ?><?php if ( $row['date'] && substr( $row['date'], 0, 4 ) !== substr( $today, 0, 4 ) ) : ?><span class="bo-history-sub bo-history-year"><?php echo esc_html( substr( $row['date'], 0, 4 ) ); ?></span><?php endif; ?></span>
		<span class="bo-history-cell bo-history-customer" role="cell">
			<?php if ( $detail_url ) : ?><a href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( $row['customer'] ); ?></a><?php else : ?><strong><?php echo esc_html( $row['customer'] ); ?></strong><?php endif; ?>
		</span>
		<span class="bo-history-cell bo-history-order" role="cell"><?php if ( $detail_url ) : ?><a class="bo-history-number-link" href="<?php echo esc_url( $detail_url ); ?>"><span class="bo-history-number"><?php echo esc_html( '#' . $row['number'] ); ?></span></a><?php else : ?><span class="bo-history-number"><?php echo esc_html( '#' . $row['number'] ); ?></span><?php endif; ?><span class="bo-history-sub"><?php echo esc_html( $secondary ); ?></span></span>
		<span class="bo-history-cell bo-history-total" role="cell">
			<?php if ( null === $row['total'] ) : ?>
				<span aria-label="No total">—</span>
			<?php else : ?>
				<span><?php echo wp_kses_post( wc_price( $row['total'] ) ); ?></span>
				<?php if ( $row['refunded'] > 0 ) : ?><span class="bo-history-sub"><?php echo esc_html( wp_strip_all_tags( wc_price( $row['refunded'] ) ) . ' refunded' ); ?></span><?php endif; ?>
			<?php endif; ?>
		</span>
		<span class="bo-history-cell bo-history-status" role="cell"><span class="bo-history-pill is-<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $status_label ); ?></span></span>
		<span class="bo-history-cell bo-history-action" role="cell">
			<?php if ( $detail_url ) : ?>
				<a class="bo-history-open" href="<?php echo esc_url( $detail_url ); ?>" aria-label="<?php echo esc_attr( 'Open ' . $row['name'] . ' for ' . $row['customer'] ); ?>">Open</a>
			<?php else : ?>
				<span class="bo-history-open">Details</span>
			<?php endif; ?>
		</span>
<?php if ( $expand ) : ?>
		</summary>
		<div class="bo-history-expand-body">
			<p><?php echo esc_html( $row['customer'] . ' · ' . $secondary . ' · ' . ( $row['date'] ? bakery_ordering_standing_date_label( $row['date'], 'F j, Y' ) : 'No date' ) ); ?></p>
			<?php $expand_items = bakery_ordering_manager_history_expand_items( $row ); ?>
			<?php if ( $expand_items ) : ?>
				<ul class="bo-history-items">
					<?php foreach ( $expand_items as $item ) : ?>
						<li><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p>No saved items are available for this record.</p>
			<?php endif; ?>
		</div>
	</details>
<?php else : ?>
	</div>
<?php endif; ?>
