<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$counts = bakery_ordering_attention_counts();
$compose_broadcast = isset( $_GET['compose_broadcast'] ) && '1' === $_GET['compose_broadcast'];
$broadcast_notice = isset( $_GET['broadcast_notice'] ) && is_string( $_GET['broadcast_notice'] ) ? sanitize_key( wp_unslash( $_GET['broadcast_notice'] ) ) : '';
$broadcast_notices = array(
	'invalid' => 'Enter a title of up to 120 characters and a message of up to 5,000 bytes, then try again.',
	'partial' => 'Some customer updates could not be saved. Review the affected accounts before sending again.',
);
$activity = bakery_ordering_manager_activity( bakery_ordering_standing_management_orders(), bakery_ordering_manager_woocommerce() );
$tiles = array(
	'new'       => array( 'New orders to confirm', 'Review new orders', 'Orders waiting for their first review.', bakery_ordering_manager_url( 'manager-incoming', array( 'fulfillment' => 'new' ) ) ),
	'approvals' => array( 'Standing orders to approve', 'Review requests', 'New standing orders and schedule changes.', bakery_ordering_standing_management_url( 'approvals' ) ),
	'problems'  => array( 'Problems & refund requests', 'Review problems', 'Customer reports waiting for a reply or resolution.', bakery_ordering_issue_manager_url() ),
	'conflicts' => array( 'Closure conflicts', 'Review closures', 'Affected deliveries and unanswered closure requests.', bakery_ordering_manager_url( 'manager-conflicts' ) ),
);
?>
<section aria-labelledby="bo-manager-attention">
	<div class="bo-today-heading">
		<h2 class="bo-workspace-section-title" id="bo-manager-attention"><?php echo bakery_ordering_icon( 'help' ); ?> Needs your attention</h2>
		<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-today', array( 'compose_broadcast' => '1' ) ) ); ?>" data-bo-broadcast-open>Make Announcement</a>
	</div>
	<?php if ( 'sent' === $broadcast_notice ) : ?>
		<dialog class="bo-card bo-broadcast-confirmation" data-bo-broadcast-confirmation open aria-labelledby="bo-broadcast-confirmation-title">
			<h2 id="bo-broadcast-confirmation-title">Announcement published</h2>
			<p>Customers can see it in Bakery Updates.</p>
			<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-today' ) ); ?>" data-bo-broadcast-confirmation-close>Done</a>
		</dialog>
	<?php elseif ( isset( $broadcast_notices[ $broadcast_notice ] ) ) : ?>
		<p class="bo-standing-notice" role="status"><?php echo esc_html( $broadcast_notices[ $broadcast_notice ] ); ?></p>
	<?php endif; ?>
	<dialog class="bo-broadcast-dialog bo-card" data-bo-broadcast-dialog aria-labelledby="bo-broadcast-title"<?php echo $compose_broadcast ? ' open' : ''; ?>>
		<h2 id="bo-broadcast-title">Make Announcement</h2>
		<p><strong>This announcement will go to all approved wholesale customers.</strong> It will appear in every customer’s Bakery Updates feed.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bakery_ordering_manager_broadcast' ); ?>
			<input type="hidden" name="action" value="bakery_ordering_manager_broadcast">
			<input type="hidden" name="broadcast_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
			<label for="bo-broadcast-subject">Announcement title</label>
			<input type="text" id="bo-broadcast-subject" name="title" maxlength="120" required>
			<label for="bo-broadcast-message">Announcement from the bakery manager</label>
			<textarea id="bo-broadcast-message" name="message" rows="6" maxlength="5000" required></textarea>
			<div class="bo-broadcast-actions">
				<a class="bo-button" href="<?php echo esc_url( bakery_ordering_manager_url( 'manager-today' ) ); ?>" data-bo-broadcast-close>Cancel</a>
				<button class="bo-button bo-primary" type="submit">Publish announcement to all customers</button>
			</div>
		</form>
	</dialog>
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
