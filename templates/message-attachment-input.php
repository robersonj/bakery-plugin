<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$attachment_limits = bakery_ordering_message_attachment_limits();
?>
<div class="bo-message-attachment-preview" data-bo-attachment-preview hidden></div>
<div class="bo-message-attachment-control" data-bo-attachment-control data-max-bytes="<?php echo esc_attr( $attachment_limits['bytes'] ); ?>" data-max-count="<?php echo esc_attr( $attachment_limits['count'] ); ?>">
	<label>Attach files <input type="file" name="attachments[]" multiple accept=".png,.jpg,.jpeg,.webp,.gif,.pdf" aria-label="Attach file" title="Attach image or PDF"></label>
	<button type="button" data-bo-attach aria-label="Attach file" title="Attach image or PDF" hidden><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m21.4 11.1-8.7 8.7a5 5 0 0 1-7.1-7.1l9.4-9.4a3.5 3.5 0 0 1 5 5l-9.4 9.4a2 2 0 0 1-2.8-2.8l8.7-8.7"/></svg></button>
</div>
