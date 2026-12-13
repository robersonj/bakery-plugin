<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$counts = bakery_ordering_attention_counts();
$activity = bakery_ordering_manager_activity( bakery_ordering_standing_management_orders(), bakery_ordering_manager_woocommerce() );
$tiles = array(
	'new'       => array( 'New orders to confirm', 'Review new orders', 'Orders waiting for their first review.', bakery_ordering_manager_url( 'manager-incoming', array( 'fulfillment' => 'new' ) ) ),
	'approvals' => array( 'Standing orders to approve', 'Review requests', 'New standing orders and schedule changes.', bakery_ordering_standing_management_url( 'approvals' ) ),
	'problems'  => array( 'Problems & refund requests', 'Review problems', 'Customer reports waiting for a reply or resolution.', bakery_ordering_issue_manager_url() ),
	'conflicts' => array( 'Closure conflicts', 'Review closures', 'Affected deliveries and unanswered closure requests.', bakery_ordering_manager_url( 'manager-conflicts' ) ),
);
?>
<section aria-labelledby="bo-manager-attention">
	<h2 class="bo-workspace-section-title" id="bo-manager-attention"><?php echo bakery_ordering_icon( 'help' ); ?> Needs your attention</h2>
	<div class="bo-manager-tiles">
		<?php foreach ( $tiles as $key => list( $label, $action, $description, $url ) ) : ?>
			<article class="bo-card bo-manager-tile bo-tile-<?php echo esc_attr( $key ); ?>">
				<strong class="bo-tile-count"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></strong>
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
				<a class="bo-button bo-primary" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $action ); ?></a>
			</article>
		<?php endforeach; ?>
	</div>
</section>
<?php
$pending_applications = new WP_User_Query( array( 'fields' => 'ID', 'number' => 1, 'meta_query' => array( bakery_ordering_customer_status_meta_query( 'pending' ) ) ) );
$application_count = $pending_applications->get_total();
if ( $application_count ) :
	?>
	<div class="bo-card bo-application-reminder">
		<span class="bo-manager-status"><?php echo bakery_ordering_icon( 'user' ); ?> <?php echo esc_html( sprintf( _n( '%s wholesale application is waiting for approval.', '%s wholesale applications are waiting for approval.', $application_count, 'bakery-ordering' ), number_format_i18n( $application_count ) ) ); ?></span>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'customers', array( 'status' => 'pending' ) ) ); ?>">Open Customers</a>
	</div>
<?php endif; ?>
<section aria-labelledby="bo-going-out">
	<h2 class="bo-workspace-section-title" id="bo-going-out"><?php echo bakery_ordering_icon( 'truck' ); ?> Going out</h2>
	<div class="bo-manager-summary">
		<?php foreach ( array( 'today' => 'Today', 'tomorrow' => 'Tomorrow' ) as $key => $label ) :
			$date = $snapshot[ $key ];
			$rows = $snapshot['deliveries'][ $date ] ?? array();
			$summary = bakery_ordering_plan_summary( $rows );
			$totals = bakery_ordering_manager_plan_totals( $rows );
			?>
			<section class="bo-card bo-going-card">
				<h3><?php echo esc_html( $label . ' · ' . bakery_ordering_standing_date_label( $date, 'D, M j' ) ); ?></h3>
				<div class="bo-going-metrics">
					<div><strong><?php echo esc_html( number_format_i18n( $summary['customers'] ) ); ?></strong><?php echo esc_html( _n( 'customer', 'customers', $summary['customers'], 'bakery-ordering' ) ); ?></div>
					<div><strong><?php echo esc_html( bakery_ordering_plan_quantity( array( 'qty' => $summary['dozens'], 'unit' => '' ) ) ); ?></strong>dozen in all</div>
				</div>
				<?php if ( $totals ) : ?><ul class="bo-plan-items">
					<?php foreach ( array_slice( $totals, 0, 4 ) as $item ) : ?><li><span><?php echo esc_html( $item['name'] ); ?></span><strong><?php echo esc_html( bakery_ordering_plan_quantity( $item ) ); ?></strong></li><?php endforeach; ?>
				</ul><?php else : ?><p>No deliveries scheduled.</p><?php endif; ?>
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_management_url( 'deliveries', array( 'delivery_date' => $date, 'sheet' => 'production' ) ) ); ?>"><?php echo bakery_ordering_icon( 'print' ); ?> Open the production sheet</a>
			</section>
		<?php endforeach; ?>
	</div>
</section>
<section aria-labelledby="bo-recent-activity">
	<h2 class="bo-workspace-section-title" id="bo-recent-activity"><?php echo bakery_ordering_icon( 'history' ); ?> Recent activity</h2>
	<div class="bo-card">
		<?php if ( ! $activity ) : ?><p>No recent activity.</p><?php else : ?>
			<ul class="bo-manager-activity bo-today-activity">
				<?php foreach ( $activity as $event ) : ?>
					<li><time datetime="<?php echo esc_attr( wp_date( DATE_ATOM, $event['at'] ) ); ?>"><?php echo esc_html( wp_date( 'D, M j g:i a', $event['at'] ) ); ?></time>
						<span><?php echo esc_html( $event['label'] ); ?>
							<?php if ( ! empty( $event['url'] ) ) : ?><a href="<?php echo esc_url( $event['url'] ); ?>"><strong><?php echo esc_html( $event['name'] ); ?></strong></a>
							<?php else : ?><strong><?php echo esc_html( $event['name'] ); ?></strong><?php endif; ?>
						</span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</section>
