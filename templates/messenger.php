<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$bo_message_manager = ! $customer_mode && bakery_ordering_can_manage_orders();
$bo_message_user = get_current_user_id();
$bo_message_config = array(
	'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'bakery_ordering_messages' ),
	'manager' => $bo_message_manager, 'user' => $bo_message_user,
	'timezone' => wp_timezone_string(),
	'revision' => (int) get_option( 'bakery_ordering_messages_revision', 0 ),
	'last' => (int) get_option( 'bakery_ordering_messages_last_id', 0 ),
	'unread' => $bo_message_manager ? bakery_ordering_messages_unread_total_for_manager() : bakery_ordering_messages_unread_for_customer( $bo_message_user ),
	'fullUrl' => $bo_message_manager ? bakery_ordering_manager_url( 'manager-messages' ) : bakery_ordering_dashboard_redirect_url( array( 'mode' => 'customer', 'view' => 'messages' ) ),
);
?>
<aside class="bo-messenger" data-bo-messenger data-config="<?php echo esc_attr( wp_json_encode( $bo_message_config ) ); ?>"<?php echo ! empty( $bo_drawer_open ) ? ' hidden' : ''; ?>>
	<a class="bo-messenger-launch" href="<?php echo esc_url( $bo_message_config['fullUrl'] ); ?>" data-bo-messenger-launch aria-label="Open messages" title="Messages" aria-controls="bo-messenger-window">
		<svg aria-hidden="true" viewBox="0 0.5 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H8l-5 2 1.5-5A8.5 8.5 0 0 1 3 11.5C3 6.8 7 3 12 3s9 3.8 9 8.5Z"/><path d="M8 11.5h.01m4 0h.01m4 0h.01" stroke-width="3"/></svg>
		<span data-bo-messenger-count<?php echo $bo_message_config['unread'] ? '' : ' hidden'; ?>><?php echo esc_html( $bo_message_config['unread'] ); ?></span>
	</a>
	<section class="bo-messenger-window<?php echo $bo_message_manager ? ' bo-messenger-manager' : ''; ?>" id="bo-messenger-window" aria-label="Bakery messages" hidden>
		<?php if ( $bo_message_manager ) : ?>
			<nav class="bo-messenger-rail" aria-label="Recent conversations">
				<div data-bo-messenger-threads></div>
				<button type="button" class="bo-messenger-new" data-bo-messenger-new aria-label="New conversation" title="New conversation"><svg aria-hidden="true" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
			</nav>
		<?php endif; ?>
		<div class="bo-messenger-pane">
			<header>
				<span class="bo-messenger-avatar" data-bo-popup-avatar aria-hidden="true"><?php echo $bo_message_manager ? 'M' : '❧'; ?></span>
				<div class="bo-messenger-heading"><h2 data-bo-popup-name><?php echo $bo_message_manager ? 'Messages' : 'Hos Bakery'; ?></h2><span data-bo-popup-subtitle><?php echo $bo_message_manager ? 'Wholesale conversations' : 'Direct message'; ?></span></div>
				<div class="bo-messenger-controls">
					<button type="button" class="bo-message-mute-toggle" data-bo-message-mute aria-pressed="false" aria-label="Mute message sounds" title="Mute message sounds" hidden><svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path class="bo-mute-waves" d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/><path class="bo-mute-slash" d="m16 9 5 6m0-6-5 6"/></svg></button>
					<a data-bo-messenger-full href="<?php echo esc_url( $bo_message_config['fullUrl'] ); ?>" aria-label="Open full Messages" title="Open full Messages">⤢</a>
					<button type="button" data-bo-messenger-minimize aria-label="Minimize" title="Minimize">−</button>
					<button type="button" data-bo-messenger-close aria-label="Close" title="Close">×</button>
				</div>
			</header>
			<div class="bo-messenger-history" data-bo-messenger-history aria-live="polite"></div>
			<form data-bo-messenger-compose enctype="multipart/form-data">
				<div class="bo-message-reply-preview" data-bo-reply-preview hidden>
				<div class="bo-message-reply-context" role="status"><strong data-bo-reply-author></strong><span data-bo-reply-excerpt></span></div>
				<button type="button" data-bo-reply-cancel aria-label="Cancel reply" title="Cancel reply">×</button>
			</div>
			<?php require __DIR__ . '/message-attachment-input.php'; ?>
				<div class="bo-message-order-ref-preview" data-bo-order-ref-preview hidden>
					<div><div class="bo-order-card-customer" data-bo-order-ref-customer></div><div class="bo-message-order-card-heading"><span class="bo-order-card-number" data-bo-order-ref-label></span><span class="bo-message-order-card-type bo-order-card-type" data-bo-order-ref-type></span><span class="bo-message-order-status bo-order-card-status" data-bo-order-ref-status></span></div><span data-bo-order-ref-meta></span><div class="bo-message-order-card-footer"><span class="bo-order-card-date" data-bo-order-ref-date></span><a class="bo-message-order-card-open" data-bo-order-ref-open target="_blank" rel="noopener" hidden>Open Order</a></div></div>
					<button type="button" data-bo-order-ref-remove aria-label="Remove order attachment">×</button>
				</div>
				<textarea name="body" rows="1" maxlength="2000" aria-label="Message" placeholder="Reply..."></textarea>
				<button type="submit">Send</button>
				<span role="status" aria-live="polite" data-bo-messenger-status></span>
			</form>
			<?php if ( $bo_message_manager ) : ?>
				<div class="bo-messenger-picker" data-bo-popup-picker hidden>
					<input type="search" aria-label="Search customers" placeholder="Search customers…">
					<div class="bo-messenger-picker-list" data-bo-popup-customers></div>
					<button type="button" data-bo-popup-cancel>Cancel</button>
				</div>
			<?php endif; ?>
		</div>
	</section>
	<span class="bo-messenger-sr" role="status" aria-live="polite" data-bo-messenger-announcement></span>
</aside>
