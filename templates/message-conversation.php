<?php
/** Shared full-page conversation. Expects $message_customer, $message_thread, $message_role. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$before = absint( bakery_ordering_customer_input( $_GET, 'before_id' ) );
$history = bakery_ordering_messages_history( $message_thread, $before, $message_role );
?>
<div class="bo-message-conversation" data-bo-full-conversation data-thread="<?php echo esc_attr( $message_thread ); ?>" data-customer="<?php echo esc_attr( $message_customer ); ?>">
	<div class="bo-inbox-stream" data-bo-inbox-stream>
		<?php if ( $history['has_more'] ) : ?>
			<a class="bo-inbox-action bo-inbox-older" data-bo-load-older href="<?php echo esc_url( add_query_arg( array( 'before_id' => $history['before_id'], 'thread' => 'manager' === $message_role ? $message_thread : false, 'message_list' => false ) ) ); ?>">Load older messages</a>
		<?php endif; ?>
		<div class="bo-message-history" data-bo-message-history aria-live="polite" data-today="<?php echo esc_attr( bakery_ordering_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ); ?>">
			<?php $previous_day = ''; ?>
			<?php foreach ( $history['messages'] as $message ) :
				if ( $message['hidden_for_me'] ) {
					continue;
				}
				$at = strtotime( $message['at'] );
				$day = wp_date( 'Y-m-d', $at );
				if ( $day !== $previous_day ) :
					$now = bakery_ordering_now()->setTimezone( wp_timezone() );
					$label = $day === $now->format( 'Y-m-d' ) ? 'Today' : ( $day === $now->modify( '-1 day' )->format( 'Y-m-d' ) ? 'Yesterday' : wp_date( 'D, M j', $at ) );
					?>
					<div class="bo-inbox-date"><?php echo esc_html( $label ); ?></div>
				<?php endif; $previous_day = $day; ?>
				<article class="bo-inbox-message<?php echo $message['role'] === $message_role ? ' is-own' : ''; ?>" data-bakery_ordering_reactions="<?php echo esc_attr( wp_json_encode( $message['reactions'] ) ); ?>" data-message-id="<?php echo esc_attr( $message['id'] ); ?>" data-sender="<?php echo esc_attr( $message['role'] . ':' . $message['name'] ); ?>" data-message-day="<?php echo esc_attr( $day ); ?>" data-sender-name="<?php echo esc_attr( $message['name'] ); ?>"<?php echo ! empty( $message['deleted'] ) ? ' data-message-deleted' : ''; ?><?php echo $message_role === $message['role'] && get_current_user_id() === $message['sender_id'] ? ' data-can-delete' : ''; ?>>
					<?php if ( $message['deleted'] ) : ?>
						<div class="bo-message-deleted">Message deleted</div>
					<?php else : ?>
					<?php if ( $message['reply'] ) : ?>
						<blockquote class="bo-message-quote" data-bo-quote-id="<?php echo esc_attr( $message['reply']['id'] ); ?>" data-bakery-ordering-edit-version="<?php echo esc_attr( $message['reply']['edit_version'] ); ?>"><strong><?php echo esc_html( 'Reply to ' . $message['reply']['name'] ); ?></strong><span><?php echo esc_html( $message['reply']['excerpt'] ); ?></span></blockquote>
					<?php endif; ?>
					<?php if ( ! empty( $message['order_card'] ) ) : $card = $message['order_card']; ?>
						<?php if ( ! empty( $card['unavailable'] ) ) : ?>
							<div class="bo-message-order-card is-unavailable"><?php echo esc_html( $card['label'] ); ?></div>
						<?php else : ?>
							<?php
							$type_label = $card['type_label'] ?? 'Order';
							$type_class = 'Weekly' === $type_label ? 'is-type-weekly' : ( 'Standing' === $type_label ? 'is-type-standing' : 'is-type-one-off' );
							$urgent = (bool) preg_match( '/conflict|urgent/i', $card['status_label'] ?? '' );
							?>
							<a class="bo-message-order-card bo-order-card bo-message-order-card--<?php echo esc_attr( $card['tone'] ); ?> <?php echo esc_attr( $type_class ); ?> <?php echo $urgent ? 'is-urgent' : ''; ?>" data-tone="<?php echo esc_attr( $card['tone'] ); ?>" href="<?php echo esc_url( $card['url'] ); ?>">
								<div class="bo-order-card-customer"><?php echo esc_html( $card['customer_name'] ?? 'Customer' ); ?></div>
								<div class="bo-message-order-card-heading"><span class="bo-order-card-number"><?php echo esc_html( $card['order_number_display'] ?? '' ); ?></span><span class="bo-message-order-card-type bo-order-card-type <?php echo esc_attr( $type_class ); ?>"><?php echo esc_html( 'is-type-one-off' === $type_class ? 'One-off' : $type_label ); ?></span><span class="bo-message-order-status bo-order-card-status"><?php echo esc_html( ( 'warning' === $card['tone'] ? '● ' : ( 'danger' === $card['tone'] ? '⚠ ' : '' ) ) . $card['status_label'] ); ?></span></div>
								<span class="bo-message-order-card-meta"><?php echo esc_html( $card['summary'] ); ?></span>
								<span class="bo-message-order-card-footer"><span class="bo-order-card-date"><?php echo esc_html( $card['date_label'] ); ?></span><span class="bo-message-order-card-open">Open Order</span></span>
							</a>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( '' !== $message['body'] ) : ?>
						<div class="bo-inbox-bubble-text">
					<?php if ( $message['role'] !== $message_role ) : ?>
						<span class="bo-message-sender-avatar" role="img" aria-label="<?php echo esc_attr( $message['name'] ); ?>">
							<?php echo esc_html( $message['sender_initials'] ); ?>
							<?php if ( $message['sender_avatar'] ) : ?><img src="<?php echo esc_url( $message['sender_avatar'] ); ?>" alt="" loading="lazy"><?php endif; ?>
						</span>
					<?php endif; ?>
							<span class="bo-message-body" data-bakery-ordering-edit-version="<?php echo esc_attr( $message['edit_version'] ); ?>"><?php echo esc_html( $message['body'] ); ?></span>
							<?php if ( $message['edit_version'] ) : ?><span class="bakery-ordering-message-edited">Edited</span><?php endif; ?>
							<?php if ( empty( $message['attachments'] ) ) : ?><time class="bo-message-time" datetime="<?php echo esc_attr( $message['at'] ); ?>"><?php echo esc_html( wp_date( 'g:i A', $at ) ); ?></time><?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( '' === $message['body'] ) : ?>
					<?php if ( $message['role'] !== $message_role ) : ?>
						<span class="bo-message-sender-avatar" role="img" aria-label="<?php echo esc_attr( $message['name'] ); ?>">
							<?php echo esc_html( $message['sender_initials'] ); ?>
							<?php if ( $message['sender_avatar'] ) : ?><img src="<?php echo esc_url( $message['sender_avatar'] ); ?>" alt="" loading="lazy"><?php endif; ?>
						</span>
					<?php endif; ?>
					<?php endif; ?>
					<?php require __DIR__ . '/message-attachments.php'; ?>
					<?php if ( $message_role === $message['role'] ) : ?>
						<span class="bo-message-receipt" data-bo-message-receipt><?php echo esc_html( $message['receipt'] ); ?></span>
					<?php endif; ?>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	</div>
	<?php if ( $message_customer ) : ?>
		<form class="bo-message-compose" data-bo-message-compose method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bakery_ordering_message_send' ); ?>
			<input type="hidden" name="action" value="bakery_ordering_message_send">
			<input type="hidden" name="message_side" value="<?php echo esc_attr( $message_role ); ?>">
			<input type="hidden" name="customer_id" value="<?php echo esc_attr( $message_customer ); ?>">
			<input type="hidden" name="thread_id" value="<?php echo esc_attr( $message_thread ); ?>">
			<input type="hidden" name="client_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
			<div class="bo-message-reply-preview" data-bo-reply-preview hidden>
				<div class="bo-message-reply-context" role="status"><strong data-bo-reply-author></strong><span data-bo-reply-excerpt></span></div>
				<button type="button" data-bo-reply-cancel aria-label="Cancel reply" title="Cancel reply">×</button>
			</div>
			<?php require __DIR__ . '/message-attachment-input.php'; ?>
			<div class="bo-message-order-ref-preview" data-bo-order-ref-preview hidden>
				<div><div class="bo-order-card-customer" data-bo-order-ref-customer></div><div class="bo-message-order-card-heading"><span class="bo-order-card-number" data-bo-order-ref-label></span><span class="bo-message-order-card-type bo-order-card-type" data-bo-order-ref-type></span><span class="bo-message-order-status bo-order-card-status" data-bo-order-ref-status></span></div><span data-bo-order-ref-meta></span><div class="bo-message-order-card-footer"><span class="bo-order-card-date" data-bo-order-ref-date></span><a class="bo-message-order-card-open" data-bo-order-ref-open target="_blank" rel="noopener" hidden>Open Order</a></div></div>
				<button type="button" data-bo-order-ref-remove aria-label="Remove order attachment">×</button>
			</div>
			<textarea aria-label="Message" name="body" rows="1" maxlength="2000" placeholder="Reply..."></textarea>
			<button class="bo-button bo-primary" type="submit">Send</button>
			<?php $notice = sanitize_key( bakery_ordering_customer_input( $_GET, 'message_notice' ) ); ?>
			<span role="status" aria-live="polite" data-bo-message-status><?php echo esc_html( 'sent' === $notice ? 'Sent' : ( bakery_ordering_message_attachment_error( $notice ) ?: ( $notice ? "Couldn't send — try again" : '' ) ) ); ?></span>
		</form>
		<?php if ( $message_thread && $history['messages'] ) : ?>
			<form class="bo-inbox-read" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bakery_ordering_message_read' ); ?>
				<input type="hidden" name="action" value="bakery_ordering_message_read">
				<input type="hidden" name="message_side" value="<?php echo esc_attr( $message_role ); ?>">
				<input type="hidden" name="customer_id" value="<?php echo esc_attr( $message_customer ); ?>">
				<input type="hidden" name="thread_id" value="<?php echo esc_attr( $message_thread ); ?>">
				<input type="hidden" name="last_read_id" value="<?php echo esc_attr( max( array_column( $history['messages'], 'id' ) ) ); ?>">
				<button class="bo-button" type="submit">Mark as read</button>
			</form>
		<?php endif; ?>
	<?php endif; ?>
</div>
