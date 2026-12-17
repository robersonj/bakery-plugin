<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$bo_view = $view;
$bo_admin = $admin;
$bo_customer_mode = true;
$report_manager = false;
$bo_drawer_open = 'report-problem' === $view;
$history_owner = get_current_user_id();
$history_url = bakery_ordering_issue_customer_url( 'order-history' );
?>
<div class="bo-dashboard bo-customer-view bo-manager">
	<?php require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main bo-manager-main">
		<div class="bo-customer-order-backdrop"<?php echo $bo_drawer_open ? ' inert' : ''; ?>>
			<header class="bo-customer-order-heading">
				<p><?php echo esc_html( bakery_ordering_standing_customer_label( $history_owner ) ); ?></p>
				<h1>My Orders</h1>
				<p>Find an order or delivery and report a problem to the bakery.</p>
			</header>
			<?php require __DIR__ . '/problem-history.php'; ?>
		</div>
		<?php if ( $bo_drawer_open ) :
			$id = absint( bakery_ordering_customer_input( $_GET, 'report' ) );
			$report = bakery_ordering_issue_record( $id );
			$target = bakery_ordering_manager_incoming_target( $_GET );
			$source = bakery_ordering_issue_source( $target );
			$own_report = $report && $history_owner === $report['customer'] && bakery_ordering_issue_can_read( $report );
			?>
			<div class="bo-workspace-overlay" aria-hidden="true"></div>
			<section class="bo-workspace-drawer" data-bo-drawer role="dialog" aria-modal="true" aria-labelledby="bo-customer-report-title">
				<header class="bo-workspace-drawer-header">
					<div><h2 id="bo-customer-report-title" tabindex="-1">Report a problem</h2>
						<?php if ( $source || $own_report ) : ?><p><?php echo esc_html( $source ? $source['row']['name'] : $report['order_name'] ); ?></p><?php endif; ?>
					</div>
					<a class="bo-button" data-bo-close-drawer href="<?php echo esc_url( $history_url ); ?>"><span aria-hidden="true">×</span> Close</a>
				</header>
				<div class="bo-workspace-drawer-body">
					<?php if ( $own_report ) : ?>
						<section class="bo-card bo-issue-panel">
							<h3><?php echo esc_html( 'Report #' . $id . ' · ' . $report['order_name'] ); ?></h3>
							<?php bakery_ordering_issue_render_notice(); ?>
							<p>Status <strong><?php echo esc_html( bakery_ordering_issue_statuses()[ $report['status'] ] ); ?></strong></p>
							<?php if ( $report['photo'] ) : ?><p><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_photo_url( $id ) ); ?>">Open your photo</a></p><?php endif; ?>
							<?php if ( ! empty( $report['resolution'] ) ) : ?><?php foreach ( bakery_ordering_issue_outcome_lines( $report ) as $outcome ) : ?><p class="bo-manager-note"><?php echo esc_html( $outcome ); ?></p><?php endforeach; ?><?php endif; ?>
							<?php if ( ! empty( $report['resolution']['customer_note'] ) ) : ?><p class="bo-manager-note"><?php echo esc_html( $report['resolution']['customer_note'] ); ?></p><?php endif; ?>
						</section>
					<?php elseif ( $source ) :
						require __DIR__ . '/problem-form.php';
					else : ?>
						<p class="bo-manager-notice bo-manager-error" role="alert">This report or delivery is unavailable. Contact the bakery if you need help.</p>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $show_report_submit ) ) : ?>
					<footer class="bo-workspace-drawer-footer">
						<button type="submit" form="bo-issue-create-form" class="bo-button bo-primary"><?php echo bakery_ordering_icon( 'mail' ); ?> Send to the bakery</button>
						<a class="bo-button" href="<?php echo esc_url( $history_url ); ?>">Cancel</a>
					</footer>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</main>
</div>
