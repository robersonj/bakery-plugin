<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$report_manager = true;
if ( '1' === bakery_ordering_customer_input( $_GET, 'create' ) ) {
	$target = bakery_ordering_manager_incoming_target( $_GET );
	$source = bakery_ordering_issue_source( $target, true );
	?>
	<a class="bo-button bo-issue-back" href="<?php echo esc_url( $target ? bakery_ordering_manager_url( 'manager-incoming', $target ) : bakery_ordering_issue_manager_url() ); ?>">Cancel and go back</a>
	<h2>Open a refund request</h2>
	<?php if ( $source ) { require __DIR__ . '/problem-form.php'; } else { ?>
		<p class="bo-manager-notice bo-manager-error" role="alert">This order or delivery is unavailable for reporting.</p>
	<?php }
	return;
}
$statuses = bakery_ordering_issue_statuses();
$id = absint( bakery_ordering_customer_input( $_GET, 'report' ) );
$active_report = bakery_ordering_issue_record( $id );
$requested = bakery_ordering_customer_input( $_GET, 'issue_status' );
$filter = isset( $statuses[ $requested ] ) || 'all' === $requested ? $requested : 'open';
$search = sanitize_text_field( bakery_ordering_customer_input( $_GET, 'q' ) );
$reports = array_values( array_filter( bakery_ordering_issue_reports(), static function ( $item ) use ( $filter, $search ) {
	$matches = 'all' === $filter || $filter === $item['status'] || ( 'open' === $filter && in_array( $item['status'], array( 'new', 'in_review' ), true ) );
	return $matches && ( '' === $search || false !== stripos( $item['order_name'], $search ) || false !== stripos( bakery_ordering_issue_customer_label( $item ), $search ) );
} ) );
usort( $reports, static function ( $a, $b ) use ( $filter ) {
	if ( 'all' === $filter ) {
		$active_statuses = array( 'new', 'in_review' );
		$a_active = in_array( $a['status'], $active_statuses, true );
		$b_active = in_array( $b['status'], $active_statuses, true );
		if ( $a_active !== $b_active ) {
			return $a_active ? -1 : 1;
		}
	}
	$a_time = $a['created_at'] ?? 0;
	$b_time = $b['created_at'] ?? 0;
	return ( 'open' === $filter || 'new' === $filter || 'in_review' === $filter ) ? $a_time <=> $b_time : $b_time <=> $a_time;
} );
$pages = max( 1, (int) ceil( count( $reports ) / 15 ) );
$page = min( $pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'bo_page' ) ) ) );
$queue_args = array_filter( array( 'issue_status' => $filter, 'q' => $search, 'bo_page' => $page > 1 ? $page : '' ) );
$now = bakery_ordering_now()->setTimezone( wp_timezone() );
?>
<div class="bo-issue-workspace<?php echo $active_report ? ' bo-issue-workspace-open' : ''; ?>">
	<section class="bo-card bo-issue-queue" aria-label="Problem reports"<?php echo $active_report ? ' inert' : ''; ?>>
		<p class="bo-workspace-info"><?php echo bakery_ordering_icon( 'help' ); ?> <?php echo in_array( $filter, array( 'open', 'new', 'in_review' ), true ) ? 'Oldest open requests appear first.' : 'Most recently created reports appear first.'; ?></p>
		<nav class="bo-issue-status-tabs" aria-label="Report status">
			<?php foreach ( array(
				'all'       => 'All',
				'new'       => $statuses['new'],
				'in_review' => $statuses['in_review'],
				'open'      => 'Needs attention',
				'declined'  => $statuses['declined'],
				'handled'   => $statuses['handled'],
			) as $value => $label ) : ?>
				<a href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'issue_status' => $value ) ) ); ?>" <?php echo $filter === $value ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<form class="bo-manager-filters" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="hidden" name="bakery_dashboard" value="1">
			<input type="hidden" name="mode" value="admin">
			<input type="hidden" name="view" value="manager-problems">
			<label>Status<select name="issue_status">
				<?php foreach ( array( 'open' => 'Needs attention' ) + $statuses + array( 'all' => 'All' ) as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filter, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label>Search customer or order<input type="search" name="q" value="<?php echo esc_attr( $search ); ?>"></label>
			<button class="bo-button bo-primary" type="submit">Show reports</button>
		</form>
		<h2><?php echo esc_html( sprintf( 'Requests (%s)', number_format_i18n( count( $reports ) ) ) ); ?></h2>
		<?php if ( ! $reports ) : ?><p>No requests match these filters.</p><?php else : ?>
			<ul class="bo-issue-requests">
				<?php foreach ( array_slice( $reports, ( $page - 1 ) * 15, 15 ) as $item ) :
					$open = in_array( $item['status'], array( 'new', 'in_review' ), true );
					$reported = $item['created_at'] ?? 0;
					$waiting = bakery_ordering_manager_waiting_label( $reported, $now->getTimestamp() );
					?>
					<li<?php echo $item['id'] === $id ? ' class="is-selected"' : ''; ?>>
						<div><strong><?php echo esc_html( bakery_ordering_issue_customer_label( $item ) . ' · ' . $item['order_name'] ); ?></strong>
							<p><?php echo esc_html( 'Report #' . $item['id'] ); ?><?php if ( ! empty( $item['delivery_date'] ) ) : ?> · <?php echo esc_html( bakery_ordering_standing_date_label( $item['delivery_date'], 'D, M j' ) ); ?><?php endif; ?></p>
							<span class="bo-manager-status"><?php echo bakery_ordering_icon( $open ? 'help' : 'layers' ); ?> <?php echo esc_html( bakery_ordering_issue_display_status( $item ) ); ?></span>
							<?php if ( ! $open && ! empty( $item['resolution'] ) ) : ?>
								<p class="bo-issue-history-summary"><strong><?php echo esc_html( bakery_ordering_issue_history_summary( $item ) ); ?></strong></p>
							<?php endif; ?>
							<?php if ( $open ) : ?><span class="bo-workspace-wait"><?php echo bakery_ordering_icon( 'history' ); ?> <?php echo esc_html( $waiting ); ?></span><?php endif; ?>
						</div>
						<a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( $queue_args + array( 'report' => $item['id'] ) ) . '#bo-issue-title' ); ?>" <?php if ( $item['id'] === $id ) { echo 'aria-current="true"'; } ?>>Open</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $pages > 1 ) : ?>
			<nav class="bo-manager-pages" aria-label="Request pages">
				<?php if ( $page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'bo_page' => $page - 1 ) + $queue_args ) ); ?>">Previous</a><?php endif; ?>
				<span><?php echo esc_html( sprintf( 'Page %d of %d', $page, $pages ) ); ?></span>
				<?php if ( $page < $pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_issue_manager_url( array( 'bo_page' => $page + 1 ) + $queue_args ) ); ?>">Next</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
	<?php if ( $active_report ) :
		require __DIR__ . '/manager-problem-detail.php';
	elseif ( $id ) : ?>
		<p class="bo-manager-notice bo-manager-error" role="alert">This report is unavailable.</p>
	<?php endif; ?>
</div>
