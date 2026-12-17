<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( empty( $message['attachments'] ) ) {
	return;
}
?>
<div class="bo-message-attachments">
	<?php foreach ( $message['attachments'] as $attachment_index => $attachment ) : ?>
		<div class="bo-message-file">
			<?php if ( $attachment['image'] ) : ?>
				<a href="<?php echo esc_url( $attachment['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( 'Open image: ' . $attachment['name'] ); ?>"><img src="<?php echo esc_url( $attachment['preview'] ); ?>" alt="<?php echo esc_attr( $attachment['name'] ); ?>" loading="lazy"></a>
			<?php endif; ?>
			<div><span><?php echo esc_html( $attachment['name'] ); ?></span> <small><?php echo esc_html( $attachment['size_label'] ); ?></small></div>
			<a href="<?php echo esc_url( $attachment['download'] ); ?>" aria-label="<?php echo esc_attr( 'Download ' . $attachment['name'] ); ?>">Download</a>
			<?php if ( $attachment_index === array_key_last( $message['attachments'] ) ) : ?>
				<time class="bo-message-time" datetime="<?php echo esc_attr( $message['at'] ); ?>"><?php echo esc_html( wp_date( 'g:i A', strtotime( $message['at'] ) ) ); ?></time>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>
