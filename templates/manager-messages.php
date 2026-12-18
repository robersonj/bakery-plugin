<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$page = max( 1, absint( bakery_ordering_customer_input( $_GET, 'message_page' ) ) );
$threads = bakery_ordering_messages_threads( $page );
$thread_param = absint( bakery_ordering_customer_input( $_GET, 'thread' ) );
$message_customer = absint( bakery_ordering_customer_input( $_GET, 'customer' ) );
$message_thread = $thread_param;
if ( ! $message_thread && ! $message_customer ) {
	$message_thread = (int) ( $threads['ids'][0] ?? 0 );
}
if ( $message_thread ) {
	$message_customer = bakery_ordering_messages_customer_for_thread( $message_thread );
}
if ( ! $message_customer || ! bakery_ordering_can_access_wholesale( $message_customer ) ) {
	$message_customer = $message_thread = 0;
} elseif ( ! $message_thread ) {
	$message_thread = bakery_ordering_messages_thread_id( $message_customer );
}
$inbox_url = bakery_ordering_manager_url( 'manager-messages' );
$list_url = add_query_arg( 'message_list', 1, $inbox_url );
$picking = '1' === bakery_ordering_customer_input( $_GET, 'new_message' );
$show_chat = $message_customer && ! $picking && '1' !== bakery_ordering_customer_input( $_GET, 'message_list' );
$chat_name = $message_customer ? bakery_ordering_messages_name( $message_customer ) : '';
$candidates = get_users( array( 'capability' => 'bakery_ordering_access_wholesale', 'orderby' => 'display_name' ) );
$candidates = array_filter( $candidates, static function ( $candidate ) {
	return bakery_ordering_can_access_wholesale( $candidate->ID ) && ! bakery_ordering_messages_thread_id( $candidate->ID );
} );
$initials = static function ( $name ) {
	$words = preg_split( '/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY );
	return implode( '', array_map( static function ( $word ) {
		return preg_match( '/^./u', $word, $match ) ? $match[0] : '';
	}, array_slice( $words ?: array(), 0, 2 ) ) );
};
$today = bakery_ordering_now()->setTimezone( wp_timezone() );
?>
<section class="bo-inbox-shell bo-inbox-manager<?php echo $show_chat ? ' bo-inbox-show-chat' : ''; ?>" data-bo-inbox-shell>
	<aside class="bo-inbox-list" data-bo-inbox-list data-page="<?php echo esc_attr( $page ); ?>" data-active-thread="<?php echo esc_attr( $message_thread ); ?>">
		<header class="bo-inbox-list-header">
			<div>
				<h2>Messages</h2>
				<div class="bo-inbox-header-actions">
					<button type="button" class="bo-inbox-action bo-message-mute-toggle" data-bo-message-mute aria-pressed="false" aria-label="Mute message sounds" title="Mute message sounds" hidden><svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path class="bo-mute-waves" d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/><path class="bo-mute-slash" d="m16 9 5 6m0-6-5 6"/></svg></button>
					<a class="bo-inbox-action bo-inbox-primary" data-bo-inbox-toggle href="<?php echo esc_url( $picking ? $list_url : add_query_arg( 'new_message', 1 ) ); ?>" aria-expanded="<?php echo $picking ? 'true' : 'false'; ?>"><?php echo $picking ? 'Close' : '+ New'; ?></a>
				</div>
			</div>
			<input type="search" aria-label="Search customers" placeholder="Search customers…" data-bo-inbox-search hidden>
		</header>
		<div class="bo-inbox-rows" data-bo-thread-rows<?php echo $picking ? ' hidden' : ''; ?>>
			<?php foreach ( $threads['ids'] as $id ) :
				$header = bakery_ordering_messages_header( $id );
				$at = strtotime( $header['at'] );
				$day = wp_date( 'Y-m-d', $at );
				$time = $day === $today->format( 'Y-m-d' ) ? wp_date( 'g:i A', $at ) : ( $day === $today->modify( '-1 day' )->format( 'Y-m-d' ) ? 'Yesterday' : wp_date( 'M j', $at ) );
				$active = (int) $id === $message_thread;
				$last_id = (int) get_post_meta( $id, '_bo_last_message_id', true );
				$preview = ( 'manager' === get_post_meta( $last_id, '_bo_sender_role', true ) ? 'You: ' : '' ) . $header['preview'];
				?>
				<a class="bo-inbox-row" data-thread-id="<?php echo esc_attr( $id ); ?>" href="<?php echo esc_url( $header['url'] ); ?>"<?php echo $active ? ' aria-current="true"' : ''; ?>>
					<span class="bo-inbox-avatar" aria-hidden="true"><?php echo esc_html( $initials( $header['name'] ) ); ?></span>
					<span class="bo-inbox-row-text"><strong><?php echo esc_html( $header['name'] ); ?></strong><span><?php echo esc_html( $preview ); ?></span></span>
					<span class="bo-inbox-row-meta"><time><?php echo esc_html( $time ); ?></time><span data-bo-thread-unread aria-label="<?php echo esc_attr( $header['unread'] . ' unread' ); ?>"<?php echo $header['unread'] ? '' : ' hidden'; ?>><?php echo esc_html( $header['unread'] ); ?></span></span>
				</a>
			<?php endforeach; ?>
			<?php if ( ! $threads['ids'] ) : ?><p class="bo-inbox-note">No conversations yet.</p><?php endif; ?>
			<?php if ( $threads['pages'] > 1 ) : ?>
				<nav class="bo-inbox-pages" aria-label="Conversation pages">
					<?php if ( $page > 1 ) : ?><a href="<?php echo esc_url( add_query_arg( array( 'message_page' => $page - 1, 'message_list' => 1 ), $inbox_url ) ); ?>">Previous</a><?php endif; ?>
					<?php if ( $page < $threads['pages'] ) : ?><a href="<?php echo esc_url( add_query_arg( array( 'message_page' => $page + 1, 'message_list' => 1 ), $inbox_url ) ); ?>">Next</a><?php endif; ?>
				</nav>
			<?php endif; ?>
		</div>
		<div class="bo-inbox-picker" data-bo-inbox-picker<?php echo $picking ? '' : ' hidden'; ?>>
			<p class="bo-inbox-note"><strong>Start a new conversation.</strong> Choose an approved wholesale customer.</p>
			<div class="bo-inbox-rows">
				<?php foreach ( $candidates as $candidate ) : $name = bakery_ordering_messages_name( $candidate->ID ); ?>
					<a class="bo-inbox-row" href="<?php echo esc_url( add_query_arg( 'customer', $candidate->ID, $inbox_url ) ); ?>">
						<span class="bo-inbox-avatar" aria-hidden="true"><?php echo esc_html( $initials( $name ) ); ?></span>
						<span class="bo-inbox-row-text"><strong><?php echo esc_html( $name ); ?></strong><span>Approved · no messages yet</span></span>
					</a>
				<?php endforeach; ?>
				<?php if ( ! $candidates ) : ?><p class="bo-inbox-note">No customers without a conversation.</p><?php endif; ?>
			</div>
			<a class="bo-inbox-action bo-inbox-cancel" data-bo-inbox-cancel href="<?php echo esc_url( $list_url ); ?>">Cancel</a>
		</div>
		<p class="bo-inbox-note" data-bo-inbox-no-results role="status" hidden>No matching customers.</p>
	</aside>
	<div class="bo-inbox-chat">
		<?php if ( $message_customer ) :
			$message_role = 'manager'; ?>
			<header class="bo-inbox-chat-header">
				<a class="bo-inbox-back bo-inbox-action" href="<?php echo esc_url( $list_url ); ?>">← All messages</a>
				<span class="bo-inbox-avatar" aria-hidden="true"><?php echo esc_html( $initials( $chat_name ) ); ?></span>
				<div><h2><?php echo esc_html( $chat_name ); ?></h2><p>Wholesale customer</p></div>
				<button type="button" class="bo-inbox-action bo-message-mute-toggle bo-inbox-chat-mute" data-bo-message-mute aria-pressed="false" aria-label="Mute message sounds" title="Mute message sounds" hidden><svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4V5Z"/><path class="bo-mute-waves" d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/><path class="bo-mute-slash" d="m16 9 5 6m0-6-5 6"/></svg></button>
				<a class="bo-inbox-action bo-inbox-profile" href="<?php echo esc_url( bakery_ordering_dashboard_redirect_url( array( 'view' => 'customers', 'customer' => $message_customer ) ) ); ?>">Customer profile</a>
			</header>
			<?php require __DIR__ . '/message-conversation.php'; ?>
		<?php else : ?><p class="bo-inbox-note">Choose a customer to start a conversation.</p><?php endif; ?>
	</div>
</section>
