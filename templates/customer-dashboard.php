<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$user = wp_get_current_user();
$snapshot = bakery_ordering_customer_dashboard_snapshot( $user->ID );
$profile = (array) get_user_meta( $user->ID, bakery_ordering_customer_meta_key(), true );
$next = null;
foreach ( $snapshot['deliveries'] as $delivery ) {
	if ( ! $delivery['skipped'] ) {
		$next = $delivery;
		break;
	}
}
$closure_open = '1' === bakery_ordering_customer_input( $_GET, 'review_closures' ) || '' !== bakery_ordering_customer_input( $_GET, 'bo_closure_request' );
$tiles = array(
	array( count( $snapshot['conflicts'] ), 'Store closure conflicts', 'Deliveries scheduled when the bakery is closed.', bakery_ordering_standing_url( 'dashboard', array( 'review_closures' => '1' ) ) . '#bo-customer-conflicts', 'Review closures' ),
	array( $snapshot['unread'], 'Unread bakery updates', 'Messages about your orders and requests.', '#bo-customer-notifications', 'View updates' ),
	array( $snapshot['requests'], 'Pending requests & open reports', 'Standing order requests and reports awaiting follow-up.', '#bo-customer-requests', 'Find requests and reports' ),
);
?>
<header class="bo-header">
	<img class="bo-hero-pastry" src="<?php echo esc_url( $bakery_ordering_pastry ); ?>" alt="">
	<div class="bo-greeting"><p>Welcome back,</p><h1><?php echo esc_html( ( $profile['business'] ?? '' ) ?: $user->display_name ); ?></h1></div>
</header>
<?php if ( ! bakery_ordering_can_access_wholesale( $user->ID ) ) : ?>
	<p class="bo-card">Customer preview. Delivery schedules and updates appear here for approved wholesale accounts.</p>
<?php else : ?>
<?php if ( bakery_ordering_weekly_settings()['enabled'] ) :
	$weekly_cycle = bakery_ordering_weekly_cycles();
	$weekly_order = bakery_ordering_weekly_for_cycle( $user->ID, $weekly_cycle['week_key'] );
	$weekly_next = ! $weekly_order && bakery_ordering_weekly_for_cycle( $user->ID, $weekly_cycle['d2']->modify( 'monday this week' )->format( 'Y-m-d' ) );
	$weekly_day = wp_date( 'l', $weekly_cycle['d1']->getTimestamp(), wp_timezone() );
	?>
	<div class="bo-weekly-dashboard-action">
		<a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_url( 'weekly-order', $weekly_next ? array( 'cycle' => 'next' ) : array() ) ); ?>"><?php echo esc_html( sprintf( $weekly_order || $weekly_next ? "View %s's weekly order" : "Start %s's weekly order", $weekly_day ) ); ?></a>
	</div>
<?php endif; ?>
<section aria-labelledby="bo-customer-attention">
	<h2 id="bo-customer-attention">Needs your attention</h2>
	<div class="bo-customer-tiles">
		<?php foreach ( $tiles as list( $count, $label, $description, $url, $action ) ) : ?>
			<article class="bo-card bo-customer-tile">
				<strong class="bo-customer-tile-count"<?php echo 'Unread bakery updates' === $label ? ' data-bo-unread-count' : ''; ?>><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
				<a class="bo-button" href="<?php echo esc_url( $url ); ?>"<?php if ( 'Review closures' === $action ) : ?> data-bo-closure-open aria-controls="bo-customer-conflicts" aria-expanded="<?php echo $closure_open ? 'true' : 'false'; ?>"<?php endif; ?>><?php echo esc_html( $action ); ?></a>
			</article>
		<?php endforeach; ?>
	</div>
</section>
<section class="bo-card bo-customer-section bo-closure-panel" id="bo-customer-conflicts" aria-labelledby="bo-closure-panel-title" tabindex="-1"<?php echo $closure_open ? '' : ' hidden'; ?>>
	<div class="bo-card-heading">
		<h2 id="bo-closure-panel-title">Store closure conflicts</h2>
		<a class="bo-text-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'dashboard' ) . '#bo-customer-attention' ); ?>" data-bo-closure-close>Close</a>
	</div>
	<?php
	$request_result = bakery_ordering_customer_input( $_GET, 'bo_closure_request' );
	$request_messages = array(
		'pending' => 'Your request is awaiting manager confirmation.',
		'invalid_date' => 'Choose an available open date today or later.',
		'unavailable' => 'This delivery is no longer available for a closure request.',
		'busy' => 'Another change is being saved. Please try again.',
		'save_failed' => 'Your request could not be saved. Please try again.',
	);
	if ( isset( $request_messages[ $request_result ] ) ) :
		?><p role="status"><?php echo esc_html( $request_messages[ $request_result ] ); ?></p><?php
	endif;
	$today = bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	?>
	<?php if ( ! $snapshot['conflicts'] ) : ?><p>No upcoming closure conflicts.</p><?php endif; ?>
	<div class="bo-closure-cards">
		<?php foreach ( $snapshot['conflicts'] as $delivery ) : ?>
			<article class="bo-card bo-closure-card">
				<h3><?php echo esc_html( bakery_ordering_standing_date_label( $delivery['date'], 'l, M j' ) ); ?></h3>
				<p><?php echo esc_html( $delivery['name'] ); ?></p>
				<?php if ( $delivery['request'] ) : ?>
					<p><strong><?php echo esc_html( 'move' === $delivery['request']['decision']
						? sprintf( 'Move to %s requested', bakery_ordering_standing_date_label( $delivery['request']['new_date'], 'D, M j' ) )
						: 'Cancellation requested' ); ?></strong></p>
					<p>Waiting for manager confirmation.</p>
				<?php else : ?>
					<?php foreach ( array( 'cancel' => 'Request cancellation', 'move' => 'Request a new date' ) as $decision => $label ) : ?>
						<details class="bo-closure-request" name="<?php echo esc_attr( 'bo-closure-' . $delivery['source'] . '-' . $delivery['order_id'] . '-' . $delivery['date'] ); ?>">
							<summary class="bo-button"><?php echo esc_html( $label ); ?></summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bakery_ordering_customer_closure_request', '_wpnonce', false ); ?>
								<input type="hidden" name="action" value="bakery_ordering_customer_closure_request">
								<input type="hidden" name="source" value="<?php echo esc_attr( $delivery['source'] ); ?>">
								<input type="hidden" name="order_id" value="<?php echo esc_attr( $delivery['order_id'] ); ?>">
								<input type="hidden" name="delivery_date" value="<?php echo esc_attr( $delivery['date'] ); ?>">
								<input type="hidden" name="decision" value="<?php echo esc_attr( $decision ); ?>">
								<?php if ( 'move' === $decision ) : ?>
									<label>Preferred delivery date <input type="date" name="new_date" min="<?php echo esc_attr( $today ); ?>" required></label>
								<?php endif; ?>
								<p>The bakery will review your request before changing the delivery.</p>
								<button class="bo-button bo-primary" type="submit">Send request</button>
							</form>
						</details>
					<?php endforeach; ?>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
</section>
<div class="bo-top-grid">
	<section class="bo-card bo-next" aria-labelledby="bo-next-title">
		<div class="bo-card-heading">
			<h2 id="bo-next-title"><?php echo bakery_ordering_icon( 'truck' ); ?>Next Delivery</h2>
			<?php if ( $next ) : ?><span class="bo-badge bo-editable"><?php echo esc_html( $next['status'] ); ?></span><?php endif; ?>
		</div>
		<?php if ( $next ) : ?>
			<div class="bo-next-body">
				<div><h3><?php echo esc_html( bakery_ordering_standing_date_label( $next['date'], 'l, M j' ) ); ?></h3><p><?php echo esc_html( sprintf( '%d products', $next['count'] ) ); ?></p></div>
				<img src="<?php echo esc_url( $bakery_ordering_pastry ); ?>" alt="">
			</div>
			<div class="bo-buttons">
				<a class="bo-button bo-primary" href="<?php echo esc_url( $next['url'] ); ?>"><?php echo bakery_ordering_icon( 'edit' ); ?><?php echo esc_html( $next['action'] ); ?></a>
			</div>
		<?php else : ?>
			<div class="bo-next-body"><p>No upcoming deliveries scheduled.</p><img src="<?php echo esc_url( $bakery_ordering_pastry ); ?>" alt=""></div>
			<div class="bo-buttons"><a class="bo-button bo-primary" href="<?php echo esc_url( bakery_ordering_standing_url( 'products' ) ); ?>">Browse catalog</a></div>
		<?php endif; ?>
	</section>
	<section class="bo-card bo-standing" id="bo-customer-requests">
		<div class="bo-card-heading"><h2><?php echo bakery_ordering_icon( 'layers' ); ?>Your Standing Orders</h2></div>
		<ul class="bo-products">
		<?php foreach ( $snapshot['orders'] as $order ) :
			$status = get_post_meta( $order->ID, '_bo_status', true );
			if ( ! in_array( $status, array( 'active', 'pending', 'paused' ), true ) ) {
				continue;
			}
			$schedule = bakery_ordering_standing_schedule( $order );
			?>
			<li><span><?php echo esc_html( $schedule['name'] ); ?> <span class="bo-badge"><?php echo esc_html( ucfirst( $status ) ); ?></span></span>
			<span><?php foreach ( $schedule['weekdays'] as $day ) : ?><span class="bo-badge"><?php echo esc_html( ucfirst( $day ) ); ?></span> <?php endforeach; ?></span>
			<strong><?php echo esc_html( sprintf( '%d products', count( $schedule['items'] ) ) ); ?></strong></li>
		<?php endforeach; ?>
		</ul>
		<a class="bo-button bo-full" href="<?php echo esc_url( bakery_ordering_standing_url( 'standing-orders', $snapshot['orders'] ? array() : array( 'editor' => 'new' ) ) ); ?>"><?php echo $snapshot['orders'] ? 'Manage Standing Orders' : 'Request a Standing Order'; ?></a>
		<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'order-history' ) ); ?>">View problem reports</a>
	</section>
</div>
<div class="bo-bottom-grid">
	<section class="bo-card bo-upcoming">
		<div class="bo-card-heading">
			<h2><?php echo bakery_ordering_icon( 'calendar' ); ?>Upcoming Deliveries</h2>
			<a class="bo-text-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'delivery-calendar' ) ); ?>">View Calendar <?php echo bakery_ordering_icon( 'arrow' ); ?></a>
		</div>
		<div class="bo-deliveries">
		<?php foreach ( array_slice( $snapshot['deliveries'], 0, 5 ) as $delivery ) : ?>
			<a class="bo-delivery" href="<?php echo esc_url( $delivery['url'] ); ?>">
				<?php echo bakery_ordering_icon( 'calendar' ); ?>
				<strong><?php echo esc_html( bakery_ordering_standing_date_label( $delivery['date'], 'D, M j' ) ); ?></strong>
				<span class="bo-badge"><?php echo esc_html( $delivery['status'] ); ?></span>
				<span class="bo-delivery-count"><?php echo esc_html( sprintf( '%d products', $delivery['count'] ) ); ?></span>
				<?php echo bakery_ordering_icon( 'chevron' ); ?>
			</a>
		<?php endforeach; ?>
		</div>
	</section>
	<section class="bo-card bo-quick">
		<div class="bo-card-heading"><h2><?php echo bakery_ordering_icon( 'bolt' ); ?>Quick Actions</h2></div>
		<div class="bo-actions">
			<?php foreach ( array( 'products' => 'Place a One-Time Order', 'standing-orders' => 'Manage Standing Orders', 'order-history' => 'View Order History', 'delivery-calendar' => 'View Calendar' ) as $route => $label ) :
				$icons = array( 'products' => 'cart', 'standing-orders' => 'layers', 'order-history' => 'history', 'delivery-calendar' => 'calendar' );
				?>
				<a href="<?php echo esc_url( bakery_ordering_standing_url( $route ) ); ?>"><?php echo bakery_ordering_icon( $icons[ $route ] ); ?><span><?php echo esc_html( $label ); ?></span><?php echo bakery_ordering_icon( 'chevron' ); ?></a>
			<?php endforeach; ?>
		</div>
	</section>
</div>
<?php
$update_groups = array( 'Unread updates' => array(), 'Past updates' => array() );
foreach ( $snapshot['updates'] as $update ) {
	$update_groups[ empty( $update['read_at'] ) ? 'Unread updates' : 'Past updates' ][] = $update;
}
$past_pages = max( 1, (int) ceil( count( $update_groups['Past updates'] ) / 10 ) );
$past_page = min( $past_pages, max( 1, absint( bakery_ordering_customer_input( $_GET, 'past_updates_page' ) ) ) );
$update_groups['Past updates'] = array_slice( $update_groups['Past updates'], ( $past_page - 1 ) * 10, 10 );
?>
<section class="bo-card bo-customer-section bo-customer-updates" id="bo-customer-notifications">
	<dialog class="bo-delete-update-confirm" data-bo-delete-update-dialog aria-labelledby="bo-delete-dialog-heading" aria-describedby="bo-delete-dialog-description">
		<h3 id="bo-delete-dialog-heading">Delete this update?</h3>
		<p id="bo-delete-dialog-description" data-bo-delete-description></p>
		<p role="alert" data-bo-delete-error hidden></p>
		<div class="bo-customer-update-actions">
			<button class="bo-button" type="button" data-bo-delete-cancel autofocus>Cancel</button>
			<button class="bo-button" type="button" data-bo-delete-submit>Confirm delete</button>
		</div>
	</dialog>
	<?php
	$delete_update_id = bakery_ordering_customer_input( $_GET, 'delete_update' );
	if ( wp_is_uuid( $delete_update_id, 4 ) ) :
		foreach ( $snapshot['updates'] as $delete_update ) :
			if ( $delete_update_id !== ( $delete_update['id'] ?? '' ) ) {
				continue;
			}
			?>
			<dialog open class="bo-delete-update-confirm" data-bo-delete-update-confirm aria-labelledby="bo-delete-update-heading" aria-describedby="bo-delete-update-description">
				<h3 id="bo-delete-update-heading">Delete this update?</h3>
				<p id="bo-delete-update-description"><?php echo esc_html( $delete_update['title'] ); ?> will be removed from your Bakery Updates.</p>
				<div class="bo-customer-update-actions">
					<a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'dashboard' ) . '#bo-customer-notifications' ); ?>">Cancel</a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'bakery_ordering_notification_delete_' . $delete_update_id ); ?>
						<input type="hidden" name="action" value="bakery_ordering_notification_delete">
						<input type="hidden" name="notification_id" value="<?php echo esc_attr( $delete_update_id ); ?>">
						<button class="bo-button" type="submit" name="confirm_delete" value="1">Confirm delete</button>
					</form>
				</div>
			</dialog>
			<?php break; ?>
		<?php endforeach; endif; ?>
	<div class="bo-card-heading">
		<h2>Updates from the bakery</h2>
		<?php if ( $snapshot['unread'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bakery_ordering_notification_read' ); ?>
				<input type="hidden" name="action" value="bakery_ordering_notification_read">
				<button class="bo-button" type="submit" name="mark_all" value="1">Mark all read</button>
			</form>
		<?php endif; ?>
	</div>
	<?php foreach ( $update_groups as $heading => $group ) :
		$is_unread = 'Unread updates' === $heading;
		?>
		<section class="bo-customer-update-group">
			<h3><?php echo esc_html( $heading ); ?></h3>
			<?php if ( ! $group ) : ?><p><?php echo $is_unread ? 'No unread updates.' : 'No past updates yet.'; ?></p><?php endif; ?>
			<?php foreach ( $group as $update ) :
				$timestamp = strtotime( $update['created_at'] );
				$product_badges = array( 'product_arrival' => 'New Product Arrival', 'product_removed' => 'Product Removed', 'manager_broadcast' => 'Bakery Manager Announcement' );
				$update_label = $product_badges[ $update['type'] ] ?? bakery_ordering_closure_update_label( $update, $user->ID );
				$positive_badge = in_array( $update_label, array( 'Request approved', 'New Product Arrival' ), true );
				?>
				<details class="bo-customer-update<?php echo $is_unread ? ' is-unread' : ''; ?>"<?php echo $is_unread ? ' open' : ''; ?>>
					<summary>
						<span class="bo-update-toggle" aria-hidden="true">⌄</span>
						<span class="bo-update-heading">
							<?php if ( $update_label ) : ?>
								<span class="bo-update-kind<?php echo $positive_badge ? ' is-approved' : ''; ?>"><?php echo esc_html( $update_label ); ?></span>
							<?php endif; ?>
						<strong class="bo-update-title"><?php echo esc_html( $update['title'] ); ?></strong>
						</span>
						<time datetime="<?php echo esc_attr( $update['created_at'] ); ?>"><?php echo esc_html( wp_date( 'M j, Y g:i a', $timestamp ) ); ?></time>
					</summary>
					<div class="bo-customer-update-body">
						<p class="bo-customer-message"><?php echo esc_html( $update['message'] ); ?></p>
						<div class="bo-customer-update-footer">
						<time class="bo-update-body-time" datetime="<?php echo esc_attr( $update['created_at'] ); ?>"><?php echo esc_html( wp_date( 'M j, Y g:i a', $timestamp ) ); ?></time>
						<div class="bo-customer-update-actions">
							<?php if ( $update['url'] ) : ?><a class="bo-button" href="<?php echo esc_url( $update['url'] ); ?>">View details</a><?php endif; ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bakery_ordering_notification_read', '_wpnonce', false ); ?>
								<input type="hidden" name="action" value="bakery_ordering_notification_read">
								<?php if ( ! $is_unread ) : ?><input type="hidden" name="mark_unread" value="1"><?php endif; ?>
								<button class="bo-button" type="submit" name="notification_id" value="<?php echo esc_attr( $update['id'] ); ?>"><?php echo $is_unread ? 'Mark as read' : 'Mark as unread'; ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bo-delete-update-form>
								<?php wp_nonce_field( 'bakery_ordering_notification_delete_' . $update['id'], '_wpnonce', false ); ?>
								<input type="hidden" name="action" value="bakery_ordering_notification_delete">
								<button class="bo-button" type="submit" name="notification_id" value="<?php echo esc_attr( $update['id'] ); ?>">Delete</button>
							</form>
						</div>
						</div>
					</div>
				</details>
			<?php endforeach; ?>
			<?php if ( ! $is_unread && $past_pages > 1 ) : ?>
				<nav class="bo-customer-update-actions" aria-label="Past update pages">
					<?php if ( $past_page > 1 ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'dashboard', array( 'past_updates_page' => $past_page - 1 ) ) . '#bo-past-updates' ); ?>">Newer updates</a><?php endif; ?>
					<span id="bo-past-updates"><?php echo esc_html( sprintf( 'Page %d of %d', $past_page, $past_pages ) ); ?></span>
					<?php if ( $past_page < $past_pages ) : ?><a class="bo-button" href="<?php echo esc_url( bakery_ordering_standing_url( 'dashboard', array( 'past_updates_page' => $past_page + 1 ) ) . '#bo-past-updates' ); ?>">Older updates</a><?php endif; ?>
				</nav>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</section>
<?php endif; ?>
