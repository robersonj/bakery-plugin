<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="bo-dashboard bo-customer-view">
	<?php $bo_view = 'messages'; $bo_admin = $admin; $bo_customer_mode = true; require __DIR__ . '/sidebar.php'; ?>
	<main class="bo-main">
		<header class="bo-header"><div class="bo-greeting"><p>Hos Bakery</p><h1>Messages</h1></div></header>
		<section class="bo-inbox-shell bo-inbox-chat">
			<header class="bo-inbox-chat-header">
				<span class="bo-inbox-avatar" aria-hidden="true">HB</span>
				<div><h2>Hos Bakery</h2><p>Direct messages with the bakery team</p></div>
			</header>
			<?php if ( ! bakery_ordering_can_access_wholesale( get_current_user_id() ) ) : ?>
				<p class="bo-inbox-note">Customer preview — sign in as a wholesale customer to send messages.</p>
			<?php else :
				$message_customer = get_current_user_id();
				$message_thread = bakery_ordering_messages_thread_id( $message_customer );
				$message_role = 'customer';
				$chat_name = 'Hos Bakery';
				require __DIR__ . '/message-conversation.php';
			endif; ?>
		</section>
	</main>
</div>
