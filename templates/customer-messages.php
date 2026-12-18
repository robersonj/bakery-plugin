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
				<button type="button" class="bo-inbox-action bo-message-mute-toggle bo-customer-mute" data-bo-message-mute aria-pressed="false" aria-label="Mute message sounds" title="Mute message sounds" hidden><svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path class="bo-mute-waves" d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/><path class="bo-mute-slash" d="m16 9 5 6m0-6-5 6"/></svg></button>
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
