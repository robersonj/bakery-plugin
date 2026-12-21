<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $bakery_ordering_customer_view;

$sidebar_mode = $bo_customer_mode ? 'customer' : 'admin';
$sidebar_view = array( 'order' => 'customers', 'upcoming-deliveries' => 'standing-orders', 'report-problem' => 'order-history' )[ $bo_view ] ?? $bo_view;
$customer_switch_view = 'manager-messages' === $bo_view ? 'messages' : ( in_array( $bo_view, array( 'products', 'categories', 'groups', 'availability' ), true ) ? 'products' : 'dashboard' );
$menu = $bo_customer_mode ? array(
	array( 'Dashboard', 'home', 'dashboard' ),
	array( 'My Orders', 'history', 'order-history' ),
	array( 'Weekly Order', 'edit', 'weekly-order' ),
	array( 'Standing Orders', 'layers', 'standing-orders' ),
	array( 'Calendar', 'calendar', 'delivery-calendar' ),
	array( 'Messages', 'mail', 'messages' ),
	array( 'Product Catalog', 'box', 'products' ),
	array( 'Account', 'user', '' ),
) : array(
	array( 'Today', 'home', 'manager-today' ),
	array( 'Incoming Orders', 'box', 'manager-incoming' ),
	array( 'Problems & Refunds', 'help', 'manager-problems' ),
	array( 'Standing Orders', 'layers', 'standing-management' ),
	array( 'Production & Deliveries', 'truck', 'deliveries' ),
	array( 'Calendar', 'calendar', 'manager-calendar' ),
	array( 'Messages', 'mail', 'manager-messages' ),
	array( 'Settings', 'edit', 'settings' ),
	array( 'Closure conflicts', 'calendar', 'manager-conflicts' ),
	array( 'Products', 'box', 'products' ),
	array( 'Customers', 'users', 'customers' ),
	array( 'Order History', 'history', '' ),
	array( 'Account', 'user', '' ),
	array( 'Categories', 'tag', 'categories' ),
	array( 'Pricing Groups', 'users', 'groups' ),
	array( 'Availability', 'calendar', 'availability' ),
);
$manager_nav = ! $bo_customer_mode && bakery_ordering_can_manage_orders();
$counts      = $manager_nav ? bakery_ordering_attention_counts() : array();
$customer_snapshot = $bo_customer_mode ? bakery_ordering_customer_dashboard_snapshot( get_current_user_id() ) : null;
$nav_badges  = array( 'manager-incoming' => 'new', 'manager-problems' => 'problems', 'standing-management' => 'approvals', 'manager-conflicts' => 'conflicts', 'manager-messages' => 'messages' );
$standing_tab = 'standing-management' === $bo_view ? $tab : false;
if ( in_array( $standing_tab, array( 'deliveries', 'settings' ), true ) ) {
	$sidebar_view = $standing_tab;
}
$sidebar_url = add_query_arg( array( 'bakery_dashboard' => '1', 'mode' => $sidebar_mode ), home_url( '/' ) );
?>
	<aside class="bo-sidebar<?php echo $manager_nav ? ' bo-manager-nav' : ''; ?>"<?php echo ! empty( $bo_drawer_open ) ? ' inert' : ''; ?>>
		<a class="bo-brand" href="<?php echo esc_url( add_query_arg( 'view', 'dashboard', $sidebar_url ) ); ?>" aria-label="Hos Bakery dashboard">
			<span class="bo-wheat" aria-hidden="true">❧</span>
			<span class="bo-wordmark">Hos Bakery</span>
			<span class="bo-tagline"><?php echo $manager_nav ? 'MANAGER AREA' : 'WHOLESALE ORDERING'; ?></span>
		</a>
		<?php if ( ! empty( $bakery_ordering_customer_view ) ) :
			$bo_view_customer_id = $bakery_ordering_customer_view['id'];
			$bo_view_customer_profile = get_user_meta( $bo_view_customer_id, bakery_ordering_customer_meta_key(), true );
			$bo_view_customer_name = bakery_ordering_customer_name( $bo_view_customer_profile['business'] ?? '', wp_get_current_user()->display_name );
			?>
			<div class="bo-view-switch bo-view-customer">
				<span><?php echo esc_html( sprintf( __( 'Using Bakery Ordering as %s', 'bakery-ordering' ), $bo_view_customer_name ) ); ?></span>
				<span><?php esc_html_e( 'Changes are saved to this account.', 'bakery-ordering' ); ?></span>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bakery_ordering_customer_view_stop">
					<input type="hidden" name="customer_id" value="<?php echo esc_attr( $bo_view_customer_id ); ?>">
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $bakery_ordering_customer_view['stop_nonce'] ); ?>">
					<button type="submit"><?php esc_html_e( 'Return to Manager', 'bakery-ordering' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
		<nav class="bo-nav" aria-label="Bakery navigation">
			<?php foreach ( $menu as list( $label, $icon, $route ) ) : ?>
				<?php if ( $manager_nav && 'settings' === $route ) : ?><span class="bo-manager-nav-label">More</span><?php endif; ?>
				<?php if ( $route ) :
					$active = $route === $sidebar_view;
					$url = in_array( $route, array( 'deliveries', 'settings' ), true )
						? bakery_ordering_standing_management_url( $route )
						: add_query_arg( 'view', $route, $sidebar_url );
					$count = $counts[ $nav_badges[ $route ] ?? '' ] ?? 0;
					if ( $customer_snapshot && 'dashboard' === $route ) {
						$count = $customer_snapshot['unread'] + count( $customer_snapshot['conflicts'] );
					}
					if ( $bo_customer_mode && 'messages' === $route ) {
						$count = bakery_ordering_messages_unread_for_customer( get_current_user_id() );
					}
					?>
					<a class="bo-nav-item<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $url ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
						<?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span>
						<?php if ( $count || in_array( $route, array( 'messages', 'manager-messages' ), true ) ) : ?><span <?php echo in_array( $route, array( 'messages', 'manager-messages' ), true ) ? 'data-bo-messages-badge' : ''; ?> class="<?php echo $bo_customer_mode ? 'bo-customer-badge' : 'bo-manager-badge'; ?>"<?php echo $count ? '' : ' hidden'; ?>><?php echo esc_html( number_format_i18n( $count ) ); ?></span><?php endif; ?>
					</a>
				<?php else : ?>
					<button type="button" class="bo-nav-item" data-bo-preview><?php echo bakery_ordering_icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span></button>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php if ( $bo_admin ) : ?>
			<div class="bo-view-switch" role="group" aria-label="Choose dashboard view">
				<span>View as</span>
				<a class="<?php echo $bo_customer_mode ? '' : 'is-active'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'messages' === $sidebar_view ? 'manager-messages' : ( in_array( $sidebar_view, array( 'deliveries', 'settings' ), true ) ? 'standing-management' : $sidebar_view ), 'mode' => 'admin', 'tab' => $standing_tab ), $sidebar_url ) ); ?>">Manager</a>
				<a class="<?php echo $bo_customer_mode ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => $customer_switch_view, 'mode' => 'customer' ), $sidebar_url ) ); ?>">Customer</a>
			</div>
		<?php endif; ?>
		<div class="bo-help"><?php echo bakery_ordering_icon( 'help' ); ?><h2>Need Help?</h2><p>Contact our bakery team.</p><a href="<?php echo esc_url( $bo_customer_mode ? bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'messages' ) ) : bakery_ordering_manager_url( 'manager-messages' ) ); ?>" <?php echo $bo_customer_mode ? 'data-bo-messenger-open' : ''; ?>><?php echo bakery_ordering_icon( 'mail' ); ?> Send a Message</a></div>
		<div class="bo-toast" role="status" aria-live="polite" hidden>This is a design preview. This feature will be added in the next phase.</div>
	</aside>
