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
	array( 'Weekly Order', 'clipboard', 'weekly-order' ),
	array( 'Standing Orders', 'repeat', 'standing-orders' ),
	array( 'Calendar', 'calendar', 'delivery-calendar' ),
	array( 'Messages', 'mail', 'messages' ),
	array( 'Product Catalog', 'grid', 'products' ),
) : array(
	array( 'Today', 'home', 'manager-today' ),
	array( 'Orders', 'clipboard', 'orders', array(
		array( 'Incoming Orders', 'inbox', 'manager-incoming' ),
		array( 'Standing Orders', 'repeat', 'standing-management' ),
		array( 'Problems & Refunds', 'alert-circle', 'manager-problems' ),
		array( 'Order History', 'history', 'manager-history' ),
	) ),
	array( 'Production & Deliveries', 'truck', 'deliveries' ),
	array( 'Calendar', 'calendar', 'calendar', array(
		array( 'Calendar', 'calendar', 'manager-calendar' ),
		array( 'Closure Conflicts', 'alert-triangle', 'manager-conflicts' ),
	) ),
	array( 'Catalog', 'grid', 'catalog', array(
		array( 'Products', 'box', 'products' ),
		array( 'Categories', 'tag', 'categories' ),
		array( 'Pricing Groups', 'dollar', 'groups' ),
		array( 'Availability', 'clock', 'availability' ),
	) ),
	array( 'Customers', 'users', 'customers' ),
	array( 'Messages', 'mail', 'manager-messages' ),
);
$footer_menu = $bo_customer_mode ? array( array( 'Account', 'user', '' ) ) : array(
	array( 'Settings', 'settings', 'settings' ),
	array( 'Account', 'user', '' ),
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
$render_sidebar_item = static function ( $item, $sub = false ) use ( $sidebar_view, $sidebar_url, $counts, $nav_badges, $bo_customer_mode, $customer_snapshot ) {
	list( $label, $icon, $route ) = $item;
	$class = $sub ? 'bo-nav-subitem' : 'bo-nav-item';
	$tooltip = $sub ? '' : ' data-bo-tooltip="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"';
	if ( ! $route ) {
		?>
		<button type="button" class="<?php echo esc_attr( $class ); ?>" data-bo-preview<?php echo $tooltip; ?> aria-label="<?php echo esc_attr( $label ); ?>"><?php echo bakery_ordering_icon( $icon ); ?><span class="bo-nav-label"><?php echo esc_html( $label ); ?></span></button>
		<?php
		return;
	}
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
	$is_message = in_array( $route, array( 'messages', 'manager-messages' ), true );
	?>
	<a class="<?php echo esc_attr( $class . ( $active ? ' is-active' : '' ) ); ?>" href="<?php echo esc_url( $url ); ?>"<?php echo $tooltip; ?><?php echo $active ? ' aria-current="page"' : ''; ?>>
		<?php echo bakery_ordering_icon( $icon ); ?><span class="bo-nav-label"><?php echo esc_html( $label ); ?></span>
		<?php if ( $count || $is_message ) : ?><span <?php echo $is_message ? 'data-bo-messages-badge' : ''; ?> class="<?php echo $bo_customer_mode ? 'bo-customer-badge' : 'bo-manager-badge'; ?>"<?php echo $count ? '' : ' hidden'; ?>><?php echo esc_html( number_format_i18n( $count ) ); ?></span><?php endif; ?>
	</a>
	<?php
};
?>
	<aside class="bo-sidebar<?php echo $manager_nav ? ' bo-manager-nav' : ''; ?>"<?php echo ! empty( $bo_drawer_open ) ? ' inert' : ''; ?>>
		<button type="button" class="bo-sidebar-collapse-btn" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
			<svg class="bo-sidebar-collapse-ear" viewBox="0 0 22 56" aria-hidden="true" focusable="false"><path d="M0,0 C0,10 20,12 20,28 C20,44 0,46 0,56 Z" fill="currentColor"/></svg>
			<svg class="bo-sidebar-collapse-arrow" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M9.5 3.5L5 8l4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</button>
		<div class="bo-sidebar-brand">
		<a class="bo-brand" href="<?php echo esc_url( add_query_arg( 'view', 'dashboard', $sidebar_url ) ); ?>" aria-label="Hos Bakery dashboard">
			<span class="bo-wheat" aria-hidden="true">❧</span>
			<span class="bo-wordmark">Hos Bakery</span>
			<span class="bo-tagline"><?php echo $manager_nav ? 'MANAGER AREA' : 'WHOLESALE ORDERING'; ?></span>
		</a>
		</div>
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
			<?php foreach ( $menu as $item ) :
				if ( empty( $item[3] ) ) {
					$render_sidebar_item( $item );
					continue;
				}
				list( $label, $icon, $group_id, $children ) = $item;
				$group_active = in_array( $sidebar_view, array_column( $children, 2 ), true );
				$group_count = 0;
				foreach ( $children as $child ) {
					$group_count += (int) ( $counts[ $nav_badges[ $child[2] ] ?? '' ] ?? 0 );
				}
				?>
				<div class="bo-nav-group<?php echo $group_active ? ' is-open' : ''; ?>" data-bo-nav-group="<?php echo esc_attr( $group_id ); ?>"<?php echo $group_active ? ' data-bo-nav-active="1"' : ''; ?>>
					<button type="button" class="bo-nav-item bo-nav-group-toggle" data-bo-tooltip="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-expanded="<?php echo $group_active ? 'true' : 'false'; ?>" aria-controls="bo-nav-sub-<?php echo esc_attr( $group_id ); ?>">
						<span class="bo-nav-group-icon"><?php echo bakery_ordering_icon( $icon ); ?></span><span class="bo-nav-label"><?php echo esc_html( $label ); ?></span>
						<?php if ( $group_count ) : ?><span class="bo-manager-badge bo-nav-group-count"><?php echo esc_html( number_format_i18n( $group_count ) ); ?></span><?php endif; ?>
						<span class="bo-nav-chevron" aria-hidden="true">▾</span>
					</button>
					<div class="bo-nav-sub" id="bo-nav-sub-<?php echo esc_attr( $group_id ); ?>"<?php echo $group_active ? '' : ' hidden'; ?>>
						<span class="bo-nav-flyout-title" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
						<?php foreach ( $children as $child ) { $render_sidebar_item( $child, true ); } ?>
					</div>
				</div>
			<?php endforeach; ?>
		</nav>
		<div class="bo-sidebar-footer">
			<?php foreach ( $footer_menu as $item ) { $render_sidebar_item( $item ); } ?>
			<?php if ( $bo_customer_mode && bakery_ordering_customer_show_sign_out() ) : ?>
				<a class="bo-nav-item" href="<?php echo esc_url( bakery_ordering_customer_sign_out_url() ); ?>" data-bo-tooltip="<?php esc_attr_e( 'Sign out', 'bakery-ordering' ); ?>" title="<?php esc_attr_e( 'Sign out', 'bakery-ordering' ); ?>" aria-label="<?php esc_attr_e( 'Sign out', 'bakery-ordering' ); ?>"><?php echo bakery_ordering_icon( 'logout' ); ?><span class="bo-nav-label"><?php esc_html_e( 'Sign out', 'bakery-ordering' ); ?></span></a>
			<?php endif; ?>
		<?php if ( $bo_admin ) : ?>
			<div class="bo-view-switch" role="group" aria-label="Choose dashboard view">
				<span>View as</span>
				<a aria-label="View as Manager" title="View as Manager" class="<?php echo $bo_customer_mode ? '' : 'is-active'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'messages' === $sidebar_view ? 'manager-messages' : ( in_array( $sidebar_view, array( 'deliveries', 'settings' ), true ) ? 'standing-management' : $sidebar_view ), 'mode' => 'admin', 'tab' => $standing_tab ), $sidebar_url ) ); ?>"><span class="bo-view-full">Manager</span><span class="bo-view-short" aria-hidden="true">M</span></a>
				<a aria-label="View as Customer" title="View as Customer" class="<?php echo $bo_customer_mode ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => $customer_switch_view, 'mode' => 'customer' ), $sidebar_url ) ); ?>"><span class="bo-view-full">Customer</span><span class="bo-view-short" aria-hidden="true">C</span></a>
			</div>
		<?php endif; ?>
		</div>
	</aside>
	<div class="bo-toast" role="status" aria-live="polite" hidden>This is a design preview. This feature will be added in the next phase.</div>

	<?php
	$mobile_tabs = $bo_customer_mode ? array(
		array( 'Home', 'home', 'dashboard' ),
		array( 'Weekly', 'clipboard', 'weekly-order' ),
		array( 'Calendar', 'calendar', 'delivery-calendar' ),
		array( 'Messages', 'mail', 'messages' ),
	) : array(
		array( 'Today', 'home', 'manager-today' ),
		array( 'Orders', 'clipboard', 'manager-incoming' ),
		array( 'Calendar', 'calendar', 'manager-calendar' ),
		array( 'Messages', 'mail', 'manager-messages' ),
	);
	$mobile_tab_routes = array_column( $mobile_tabs, 2 );
	$mobile_more_active = ! in_array( $sidebar_view, $mobile_tab_routes, true );
	$mobile_groups = $bo_customer_mode ? array(
		'Orders' => array( array( 'My Orders', 'history', 'order-history' ), array( 'Standing Orders', 'repeat', 'standing-orders' ), array( 'Product Catalog', 'grid', 'products' ), array( 'Account', 'user', '' ) ),
	) : array(
		'Orders' => array( array( 'Incoming Orders', 'inbox', 'manager-incoming' ), array( 'Standing Orders', 'repeat', 'standing-management' ), array( 'Problems & Refunds', 'alert-circle', 'manager-problems' ), array( 'Order History', 'history', 'manager-history' ) ),
		'Operations' => array( array( 'Production & Deliveries', 'truck', 'deliveries' ), array( 'Closure Conflicts', 'alert-triangle', 'manager-conflicts' ), array( 'Customers', 'users', 'customers' ) ),
		'Catalog' => array( array( 'Products', 'box', 'products' ), array( 'Categories', 'tag', 'categories' ), array( 'Pricing Groups', 'dollar', 'groups' ), array( 'Availability', 'clock', 'availability' ) ),
		'Account' => array( array( 'Settings', 'settings', 'settings' ), array( 'Account', 'user', '' ) ),
	);
	?>
	<nav class="bo-mobile-tabbar" aria-label="Mobile navigation"<?php echo ! empty( $bo_drawer_open ) ? ' inert' : ''; ?>>
		<?php foreach ( $mobile_tabs as list( $label, $icon, $route ) ) :
			$active = $sidebar_view === $route;
			$count = 'manager-incoming' === $route ? (int) ( $counts['new'] ?? 0 ) + (int) ( $counts['approvals'] ?? 0 ) + (int) ( $counts['problems'] ?? 0 ) : 0;
			if ( 'messages' === $route ) {
				$count = bakery_ordering_messages_unread_for_customer( get_current_user_id() );
			} elseif ( 'manager-messages' === $route ) {
				$count = (int) ( $counts['messages'] ?? 0 );
			}
			?>
			<?php $submenu = ! $bo_customer_mode && 'manager-incoming' === $route ? 'orders' : ( ! $bo_customer_mode && 'manager-calendar' === $route ? 'calendar' : '' ); ?>
			<?php if ( $submenu ) : ?>
			<button type="button" class="bo-mobile-tab<?php echo $active ? ' is-active' : ''; ?>" data-bo-mobile-submenu="<?php echo esc_attr( $submenu ); ?>" aria-expanded="false" aria-controls="bo-mobile-submenu-<?php echo esc_attr( $submenu ); ?>">
			<?php else : ?>
			<a class="bo-mobile-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', $route, $sidebar_url ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
			<?php endif; ?>
				<span class="bo-mobile-tab-icon"><?php echo bakery_ordering_icon( $icon ); ?>
					<?php if ( in_array( $route, array( 'messages', 'manager-messages' ), true ) || 'manager-incoming' === $route ) : ?>
						<span class="bo-mobile-tab-badge" <?php echo in_array( $route, array( 'messages', 'manager-messages' ), true ) ? 'data-bo-messages-badge' : ''; ?><?php echo $count ? '' : ' hidden'; ?>><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
					<?php endif; ?>
				</span>
				<span><?php echo esc_html( $label ); ?></span>
			<?php echo $submenu ? '</button>' : '</a>'; ?>
		<?php endforeach; ?>
		<button type="button" class="bo-mobile-tab<?php echo $mobile_more_active ? ' is-active' : ''; ?>" data-bo-mobile-more-toggle aria-expanded="false" aria-controls="bo-mobile-more-sheet">
			<span class="bo-mobile-tab-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></span>
			<span>More</span>
		</button>
	</nav>
	<?php if ( ! $bo_customer_mode ) :
		$mobile_submenus = array(
			'orders' => $mobile_groups['Orders'],
			'calendar' => array( array( 'Calendar', 'calendar', 'manager-calendar' ), array( 'Closure Conflicts', 'alert-triangle', 'manager-conflicts' ) ),
		);
		foreach ( $mobile_submenus as $key => $items ) : ?>
			<div class="bo-mobile-submenu-popover" id="bo-mobile-submenu-<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( ucfirst( $key ) ); ?>" hidden>
				<strong class="bo-mobile-submenu-title"><?php echo esc_html( $key ); ?></strong>
				<?php foreach ( $items as $item ) { $render_sidebar_item( $item, true ); } ?>
			</div>
		<?php endforeach;
	endif; ?>
	<div class="bo-mobile-more-backdrop" hidden></div>
	<div class="bo-mobile-more-sheet" id="bo-mobile-more-sheet" role="dialog" aria-modal="true" aria-label="More navigation" hidden>
		<header class="bo-mobile-more-header"><strong>More</strong><button type="button" data-bo-mobile-more-close aria-label="Close more navigation">×</button></header>
		<?php foreach ( $mobile_groups as $section => $items ) : ?>
			<section class="bo-mobile-more-group">
				<h2><?php echo esc_html( $section ); ?></h2>
				<?php foreach ( $items as $item ) { $render_sidebar_item( $item, true ); } ?>
				<?php if ( $bo_customer_mode && 'Orders' === $section && bakery_ordering_customer_show_sign_out() ) : ?>
					<a class="bo-nav-subitem" href="<?php echo esc_url( bakery_ordering_customer_sign_out_url() ); ?>"><?php echo bakery_ordering_icon( 'logout' ); ?><span class="bo-nav-label"><?php esc_html_e( 'Sign out', 'bakery-ordering' ); ?></span></a>
				<?php endif; ?>
				<?php if ( 'Account' === $section && ! empty( $bakery_ordering_customer_view ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bakery_ordering_customer_view_stop">
						<input type="hidden" name="customer_id" value="<?php echo esc_attr( $bo_view_customer_id ); ?>">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $bakery_ordering_customer_view['stop_nonce'] ); ?>">
						<button type="submit" class="bo-nav-subitem"><?php echo bakery_ordering_icon( 'user' ); ?> Return to Manager</button>
					</form>
				<?php endif; ?>
				<?php if ( $bo_admin && ( 'Account' === $section || ( $bo_customer_mode && 'Orders' === $section ) ) ) : ?>
					<div class="bo-mobile-view-switch" role="group" aria-label="Choose dashboard view">
						<a class="<?php echo $bo_customer_mode ? '' : 'is-active'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'manager-today', 'mode' => 'admin' ), $sidebar_url ) ); ?>">Manager</a>
						<a class="<?php echo $bo_customer_mode ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'dashboard', 'mode' => 'customer' ), $sidebar_url ) ); ?>">Customer</a>
					</div>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
