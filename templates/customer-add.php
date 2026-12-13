<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><a href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'Back to customers', 'bakery-ordering' ); ?></a></p>
<h2><?php esc_html_e( 'Add Customer', 'bakery-ordering' ); ?></h2>
<p><?php esc_html_e( 'Add an approved wholesale customer using their email address. WordPress uses their existing account or emails them a link to set up a new one. You can set pricing and tax on the next screen.', 'bakery-ordering' ); ?></p>
<?php
$error = sanitize_key( bakery_ordering_customer_input( $_GET, 'error' ) );
$error_messages = array(
	'username_characters' => __( 'Usernames can only use letters, numbers, and . - _ @.', 'bakery-ordering' ),
	'username_invalid' => __( 'Enter a username between 3 and 60 characters.', 'bakery-ordering' ),
	'username_taken' => __( 'That username is already taken.', 'bakery-ordering' ),
	'username_illegal' => __( 'That username cannot be used.', 'bakery-ordering' ),
	'display_name_source' => __( 'Choose Contact name or enter a business name to use as the WordPress display name.', 'bakery-ordering' ),
);
$form_values = get_transient( 'bakery_ordering_customer_form_' . get_current_user_id() );
$form_values = is_array( $form_values ) ? $form_values : array();
delete_transient( 'bakery_ordering_customer_form_' . get_current_user_id() );
?>
<?php if ( isset( $error_messages[ $error ] ) ) : ?><p class="notice notice-error"><?php echo esc_html( $error_messages[ $error ] ); ?></p><?php endif; ?>
<div class="bo-customer-form">
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="bakery_ordering_create_customer">
	<?php if ( isset( $_GET['bakery_dashboard'] ) ) : ?><input type="hidden" name="dashboard" value="1"><?php endif; ?>
	<?php wp_nonce_field( 'bakery_ordering_create_customer' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="bakery-ordering-username"><?php esc_html_e( 'Username', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="text" id="bakery-ordering-username" name="username" maxlength="60" autocomplete="off" required value="<?php echo esc_attr( $form_values['username'] ?? '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-email"><?php esc_html_e( 'Email address', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="email" id="bakery-ordering-email" name="email" maxlength="100" required value="<?php echo esc_attr( $form_values['email'] ?? '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-business"><?php esc_html_e( 'Business name (optional)', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="text" id="bakery-ordering-business" name="business" maxlength="150" value="<?php echo esc_attr( $form_values['business'] ?? '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-contact"><?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="text" id="bakery-ordering-contact" name="contact" maxlength="150" autocomplete="name" required value="<?php echo esc_attr( $form_values['contact'] ?? '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'WordPress display name', 'bakery-ordering' ); ?></th>
			<td>
				<label><input type="radio" name="display_name_source" value="contact" <?php checked( $form_values['display_name_source'] ?? 'contact', 'contact' ); ?>> <?php esc_html_e( 'Contact name', 'bakery-ordering' ); ?></label><br>
				<label><input type="radio" name="display_name_source" value="business" <?php checked( $form_values['display_name_source'] ?? 'contact', 'business' ); ?>> <?php esc_html_e( 'Business name', 'bakery-ordering' ); ?></label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="bakery-ordering-phone"><?php esc_html_e( 'Phone number', 'bakery-ordering' ); ?></label></th>
			<td><input class="regular-text" type="tel" id="bakery-ordering-phone" name="phone" maxlength="14" autocomplete="tel" inputmode="tel" data-bo-phone value="<?php echo esc_attr( $form_values['phone'] ?? '' ); ?>"></td>
		</tr>
	</table>
	<p class="bo-customer-form-actions"><button type="submit" class="bo-button bo-primary"><?php esc_html_e( 'Add and approve customer', 'bakery-ordering' ); ?></button></p>
</form>
</div>
