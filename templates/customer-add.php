<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><a href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'Back to customers', 'bakery-ordering' ); ?></a></p>
<h2><?php esc_html_e( 'Add Customer', 'bakery-ordering' ); ?></h2>
<p><?php esc_html_e( 'Add an approved wholesale customer using their email address. WordPress uses their existing account or emails them a link to set up a new one. You can set pricing and tax on the next screen.', 'bakery-ordering' ); ?></p>
<div class="bo-customer-form">
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="bakery_ordering_create_customer">
	<?php if ( isset( $_GET['bakery_dashboard'] ) ) : ?><input type="hidden" name="dashboard" value="1"><?php endif; ?>
	<?php wp_nonce_field( 'bakery_ordering_create_customer' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="bakery-ordering-phone"><?php esc_html_e( 'Phone number', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="tel" id="bakery-ordering-phone" name="phone" maxlength="14" autocomplete="tel" inputmode="tel" data-bo-phone></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-contact"><?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="text" id="bakery-ordering-contact" name="contact" maxlength="150" autocomplete="name" required></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-business"><?php esc_html_e( 'Business name (optional)', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="text" id="bakery-ordering-business" name="business" maxlength="150"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-email"><?php esc_html_e( 'Email address', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="email" id="bakery-ordering-email" name="email" maxlength="100" required></td>
		</tr>
	</table>
	<p class="bo-customer-form-actions"><button type="submit" class="bo-button bo-primary"><?php esc_html_e( 'Add and approve customer', 'bakery-ordering' ); ?></button></p>
</form>
</div>
