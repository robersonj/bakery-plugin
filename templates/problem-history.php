<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$history_now = bakery_ordering_now()->setTimezone( wp_timezone() );
$history_today = $history_now->format( 'Y-m-d' );
$history_from = bakery_ordering_clean_product_date( bakery_ordering_customer_input( $_GET, 'history_from' ) );
$history_from = $history_from ?: $history_now->modify( '-' . absint( bakery_ordering_get_standing_order_settings()['visible_weeks'] ) . ' weeks' )->format( 'Y-m-d' );
$history_rows = bakery_ordering_issue_history_rows( $history_owner, $history_from, $history_today, $report_manager );
$history_pages = max( 1, (int) ceil( count( $history_rows ) / 15 ) );
$history_page = min( $history_pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'history_page' ) ) ) );
$history_args = $report_manager ? array( 'mode' => 'admin', 'view' => 'customers', 'customer' => $history_owner ) : array( 'mode' => 'customer', 'view' => 'order-history' );
$history_url = bakery_ordering_dashboard_redirect_url( $history_args + array( 'history_from' => $history_from ) );
?>
<section class="<?php echo $report_manager ? 'bo-issue-history' : 'bo-card bo-issue-history'; ?>">
	<form class="bo-manager-filters bo-issue-history-filter" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="hidden" name="bakery_dashboard" value="1">
		<?php foreach ( $history_args as $name => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
		<label>Show orders from<input type="date" name="history_from" value="<?php echo esc_attr( $history_from ); ?>" max="<?php echo esc_attr( $history_today ); ?>"></label>
		<button class="bo-button" type="submit">Show history</button>
		<?php if ( $report_manager ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-incoming', array( 'customer' => $history_owner ) ) ); ?>">Open incoming orders</a><?php endif; ?>
	</form>
	<?php if ( ! $history_rows ) : ?><p>No orders or deliveries in this period.</p><?php else : ?>
		<ul class="bo-manager-rows">
			<?php foreach ( array_slice( $history_rows, ( $history_page - 1 ) * 15, 15 ) as $history_row ) :
				$history_target = $history_row['target'];
				$history_status = bakery_ordering_fulfillment_statuses()[ $history_row['fulfillment'] ];
				$report_link = $report_manager
					? bakery_ordering_issue_manager_url( $history_target + array( 'create' => '1' ) )
					: bakery_ordering_issue_customer_url( 'report-problem', $history_target );
				$history_source = bakery_ordering_issue_source( $history_target, $report_manager );
				?>
				<li>
					<div><strong><?php echo esc_html( $history_row['name'] ); ?></strong><br>
						<?php echo esc_html( bakery_ordering_standing_date_label( $history_row['history_date'], 'M j, Y' ) ); ?> ·
						<span class="bo-manager-status"><?php echo bakery_ordering_icon( $history_status[1] ); ?> <?php echo esc_html( $history_status[0] ); ?></span>
					</div>
					<div class="bo-manager-order-actions">
						<?php if ( $report_manager ) : ?>
							<?php if ( bakery_ordering_manager_incoming_record( $history_target ) ) : ?>
								<a class="bo-button" href="<?php echo esc_url( $history_row['url'] ); ?>">Open</a>
								<?php if ( 'flagged' !== $history_row['fulfillment'] ) : ?>
								<a class="bo-button" href="<?php echo esc_url( add_query_arg( 'flag', '1', $history_row['url'] ) ); ?>"><?php echo bakery_ordering_icon( 'help' ); ?> Flag order</a>
								<?php endif; ?>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( $history_source ) : ?><a class="bo-button" href="<?php echo esc_url( $report_link ); ?>"><?php echo bakery_ordering_icon( 'help' ); ?> <?php echo $report_manager ? 'Open refund request' : 'Report a problem'; ?></a><?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ( $history_pages > 1 ) : ?>
		<nav class="bo-manager-pages" aria-label="History pages">
			<?php if ( $history_page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( add_query_arg( 'history_page', $history_page - 1, $history_url ) ); ?>">Previous</a><?php endif; ?>
			<span><?php echo esc_html( sprintf( 'Page %d of %d', $history_page, $history_pages ) ); ?></span>
			<?php if ( $history_page < $history_pages ) : ?><a class="bo-button" href="<?php echo esc_url( add_query_arg( 'history_page', $history_page + 1, $history_url ) ); ?>">Next</a><?php endif; ?>
		</nav>
	<?php endif; ?>
</section>
