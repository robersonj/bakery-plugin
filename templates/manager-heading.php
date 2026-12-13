<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="bo-workspace-hero"<?php echo ! empty( $bo_drawer_open ) ? ' inert' : ''; ?>>
	<div class="bo-workspace-title">
		<?php if ( $heading_context ) : ?><p><?php echo esc_html( $heading_context ); ?></p><?php endif; ?>
		<h1><?php echo esc_html( $heading_title ); ?></h1>
		<?php if ( $heading_description ) : ?><p><?php echo esc_html( $heading_description ); ?></p><?php endif; ?>
	</div>
	<span class="bo-workspace-role"><?php echo bakery_ordering_icon( 'user' ); ?> Bakery Manager</span>
</header>
