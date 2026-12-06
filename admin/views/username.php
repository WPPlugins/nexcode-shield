<?php
/**
 * Username Management screen view.
 *
 * @package NexcodeShield
 *
 * @var array   $data    View data.
 * @var bool    $enabled Whether the workflow is enabled.
 * @var bool    $reauth  Whether reauthentication is required.
 * @var WP_User $current Current user.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$enabled = $data['enabled'];
$reauth  = $data['reauth'];
$current = $data['current'];
?>
<div class="wrap saalsg">
	<h1 class="saalsg-h1"><?php esc_html_e( 'Username Management', 'nexcode-shield' ); ?></h1>
	<p class="saalsg-subtle saalsg-subtle--lead">
		<?php esc_html_e( 'Change a login username through an authorized, confirmed workflow. The user ID, roles, capabilities and all content ownership are preserved.', 'nexcode-shield' ); ?>
	</p>

	<div class="saalsg-note saalsg-note--danger">
		<?php
		echo wp_kses(
			__( 'Changing a username is <strong>not</strong> a substitute for a strong password, MFA, or correct permissions. It is an account-management action, not a brute-force defense.', 'nexcode-shield' ),
			array( 'strong' => array() )
		);
		?>
	</div>

	<?php if ( ! $enabled ) : ?>
		<div class="saalsg-card saalsg-pad">
			<p><?php esc_html_e( 'Username management is currently disabled.', 'nexcode-shield' ); ?></p>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=saalsg-settings' ) ); ?>"><?php esc_html_e( 'Enable in Settings', 'nexcode-shield' ); ?></a>
		</div>
	<?php else : ?>
		<div class="saalsg-card saalsg-pad">
			<div class="saalsg-userhead">
				<div>
					<div class="saalsg-subtle"><?php esc_html_e( 'Current username', 'nexcode-shield' ); ?></div>
					<div class="saalsg-userhead__v"><?php echo esc_html( $current->user_login ); ?></div>
				</div>
				<div>
					<div class="saalsg-subtle"><?php esc_html_e( 'User ID (unchanged)', 'nexcode-shield' ); ?></div>
					<div class="saalsg-userhead__v">#<?php echo esc_html( $current->ID ); ?></div>
				</div>
				<div>
					<div class="saalsg-subtle"><?php esc_html_e( 'Role', 'nexcode-shield' ); ?></div>
					<div class="saalsg-userhead__v"><?php echo esc_html( implode( ', ', $current->roles ) ); ?></div>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="saalsg-username-form">
				<input type="hidden" name="action" value="saalsg_change_username">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( $current->ID ); ?>">
				<?php wp_nonce_field( 'saalsg_change_username' ); ?>

				<label class="saalsg-label" for="saalsg-new-username"><?php esc_html_e( 'New username', 'nexcode-shield' ); ?></label>
				<input type="text" id="saalsg-new-username" name="new_username" placeholder="<?php esc_attr_e( 'e.g. secure_admin', 'nexcode-shield' ); ?>" class="regular-text" autocomplete="off">
				<div class="saalsg-validation" id="saalsg-validation" aria-live="polite"></div>

				<ul class="saalsg-hints">
					<li><?php esc_html_e( 'Letters, numbers, spaces, and . - _ @ are allowed.', 'nexcode-shield' ); ?></li>
					<li><?php esc_html_e( 'Must be unique across the site.', 'nexcode-shield' ); ?></li>
					<li><?php esc_html_e( 'Active sessions for this account will be invalidated after the change.', 'nexcode-shield' ); ?></li>
				</ul>

				<?php if ( $reauth ) : ?>
					<div class="saalsg-reauth">
						<label class="saalsg-label" for="saalsg-reauth"><?php esc_html_e( 'Confirm your password to continue', 'nexcode-shield' ); ?></label>
						<input type="password" id="saalsg-reauth" name="reauth_password" autocomplete="current-password" class="regular-text">
						<p class="saalsg-subtle"><?php esc_html_e( 'Reauthentication is required for sensitive account changes.', 'nexcode-shield' ); ?></p>
					</div>
				<?php endif; ?>

				<p class="submit saalsg-submit">
					<button type="submit" class="button button-primary" id="saalsg-submit-username"><?php esc_html_e( 'Change username', 'nexcode-shield' ); ?></button>
				</p>
			</form>
		</div>
	<?php endif; ?>
</div>
