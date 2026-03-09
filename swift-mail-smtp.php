<?php

/**
 * Plugin Name:       SwiftMail SMTP
 * Plugin URI:        https://github.com/suchandandev09/swift-mail-smtp
 * Description:       Lightweight SMTP mailer for WordPress — configure outgoing email reliably and securely with AES-256 password encryption.
 * Version:           1.1.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Suchandan Haldar
 * Author URI:        https://profiles.wordpress.org/suchandan/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       swift-mail-smtp
 * Domain Path:       /languages
 *
 * @package SwiftMailSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWIFTMAIL_SMTP_VERSION', '1.1.0' );
define( 'SWIFTMAIL_SMTP_FILE', __FILE__ );
define( 'SWIFTMAIL_SMTP_DIR', plugin_dir_path( __FILE__ ) );

register_uninstall_hook( __FILE__, 'swiftmail_smtp_uninstall' );

/**
 * Remove all plugin data on uninstall.
 */
function swiftmail_smtp_uninstall(): void {
	delete_option( 'swiftmail_smtp_settings' );
	delete_transient( 'swiftmail_smtp_last_error' );
	delete_transient( 'swiftmail_smtp_test_result' );
}

/**
 * Main plugin class.
 */
final class SwiftMail_SMTP_Plugin {

	private const OPTION_KEY        = 'swiftmail_smtp_settings';
	private const PASSWORD_MARKER   = '__KEEP_EXISTING_PASSWORD__';
	private const ENCRYPTION_PREFIX = 'enc:v1:';
	private const LOG_OPTION_KEY    = 'swiftmail_smtp_email_log';
	private const LOG_MAX_ENTRIES   = 20;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Index of the log entry for the email currently being dispatched.
	 *
	 * @var int|null
	 */
	private ?int $pending_log_index = null;

	/**
	 * Get or create the singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — registers all hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'phpmailer_init', array( $this, 'configure_phpmailer' ) );
		add_filter( 'wp_mail_from', array( $this, 'filter_mail_from' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_mail_from_name' ) );
		add_filter( 'plugin_action_links_swift-mail-smtp/swift-mail-smtp.php', array( $this, 'add_action_links' ) );
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_error' ) );
		add_action( 'admin_post_swiftmail_test_email', array( $this, 'handle_test_email' ) );
		add_filter( 'wp_mail', array( $this, 'log_before_send' ) );
	}

	/**
	 * Load plugin translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'swift-mail-smtp',
			false,
			dirname( plugin_basename( SWIFTMAIL_SMTP_FILE ) ) . '/languages'
		);
	}

	/**
	 * Register the settings page under Settings menu.
	 */
	public function add_settings_page(): void {
		add_options_page(
			esc_html__( 'SwiftMail SMTP', 'swift-mail-smtp' ),
			esc_html__( 'SwiftMail SMTP', 'swift-mail-smtp' ),
			'manage_options',
			'swiftmail-smtp',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Add a Settings link in the Plugins list table.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array
	 */
	public function add_action_links( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=swiftmail-smtp' ) ),
			esc_html__( 'Settings', 'swift-mail-smtp' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register settings, sections and fields.
	 */
	public function register_settings(): void {
		register_setting(
			'swiftmail_smtp_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->get_default_settings(),
			)
		);

		add_settings_section(
			'swiftmail_smtp_main_section',
			esc_html__( 'SMTP Configuration', 'swift-mail-smtp' ),
			function (): void {
				echo '<p>' . esc_html__( 'Enter your outgoing SMTP server details. The password is encrypted at rest using AES-256 when OpenSSL is available.', 'swift-mail-smtp' ) . '</p>';
			},
			'swiftmail-smtp'
		);

		$this->add_field( 'enabled',            __( 'Enable SwiftMail SMTP', 'swift-mail-smtp' ), 'checkbox' );
		$this->add_field( 'host',               __( 'SMTP Host', 'swift-mail-smtp' ),             'text' );
		$this->add_field( 'port',               __( 'SMTP Port', 'swift-mail-smtp' ),             'number' );
		$this->add_field( 'encryption',         __( 'Encryption', 'swift-mail-smtp' ),            'select' );
		$this->add_field( 'auth',               __( 'Use Authentication', 'swift-mail-smtp' ),    'checkbox' );
		$this->add_field( 'username',           __( 'Username', 'swift-mail-smtp' ),              'text' );
		$this->add_field( 'password',           __( 'Password', 'swift-mail-smtp' ),              'password' );
		$this->add_field( 'from_email',         __( 'From Email', 'swift-mail-smtp' ),            'email' );
		$this->add_field( 'from_name',          __( 'From Name', 'swift-mail-smtp' ),             'text' );
		$this->add_field( 'disable_ssl_verify', __( 'Disable SSL Verification', 'swift-mail-smtp' ), 'checkbox' );
	}

	/**
	 * Helper to register a single settings field.
	 *
	 * @param string $key   Option key.
	 * @param string $label Field label.
	 * @param string $type  Field type.
	 */
	private function add_field( string $key, string $label, string $type ): void {
		add_settings_field(
			'swiftmail_smtp_' . $key,
			$label,
			array( $this, 'render_field' ),
			'swiftmail-smtp',
			'swiftmail_smtp_main_section',
			array(
				'key'        => $key,
				'type'       => $type,
				'label_for'  => 'swiftmail_smtp_' . $key,
			)
		);
	}

	/**
	 * Render a single settings field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_field( array $args ): void {
		$settings = $this->get_settings();
		$key      = $args['key'];
		$type     = $args['type'];
		$name     = self::OPTION_KEY . '[' . $key . ']';
		$id       = 'swiftmail_smtp_' . $key;
		$value    = $settings[ $key ] ?? '';

		if ( 'checkbox' === $type ) {
			printf(
				'<label for="%s"><input type="checkbox" id="%s" name="%s" value="1" %s /> %s</label>',
				esc_attr( $id ),
				esc_attr( $id ),
				esc_attr( $name ),
				checked( (bool) $value, true, false ),
				esc_html__( 'Enabled', 'swift-mail-smtp' )
			);
			if ( 'disable_ssl_verify' === $key ) {
				printf(
					'<p class="description" style="color:#b32d2e;">%s</p>',
					esc_html__( 'Only enable on local/development servers (e.g. XAMPP). Do not use in production.', 'swift-mail-smtp' )
				);
			}
			return;
		}

		if ( 'select' === $type ) {
			$options = array(
				'none' => __( 'None', 'swift-mail-smtp' ),
				'ssl'  => __( 'SSL', 'swift-mail-smtp' ),
				'tls'  => __( 'TLS (recommended)', 'swift-mail-smtp' ),
			);
			printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
			foreach ( $options as $option_value => $option_label ) {
				printf(
					'<option value="%s" %s>%s</option>',
					esc_attr( $option_value ),
					selected( $value, $option_value, false ),
					esc_html( $option_label )
				);
			}
			echo '</select>';
			return;
		}

		if ( 'password' === $type ) {
			printf(
				'<input type="password" id="%s" name="%s" value="" class="regular-text" autocomplete="new-password" placeholder="%s" />',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr__( 'Leave blank to keep existing password', 'swift-mail-smtp' )
			);
			if ( ! empty( $settings['password'] ) ) {
				printf(
					'<p class="description">%s</p>',
					esc_html__( 'A password is already saved. Leave this blank to keep it unchanged.', 'swift-mail-smtp' )
				);
			}
			return;
		}

		$allowed_types = array( 'text', 'number', 'email' );
		$input_type    = in_array( $type, $allowed_types, true ) ? $type : 'text';
		printf(
			'<input type="%s" id="%s" name="%s" value="%s" class="regular-text" />',
			esc_attr( $input_type ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( (string) $value )
		);

		if ( 'from_email' === $key ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'The email address outgoing mail is sent from. Must match your SMTP account for best deliverability.', 'swift-mail-smtp' )
			);
		}

		if ( 'from_name' === $key ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'The name outgoing mail is sent from. Defaults to the site title.', 'swift-mail-smtp' )
			);
		}
	}

	/**
	 * Sanitize and validate settings on save.
	 *
	 * @param array $input Raw POSTed data.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( array $input ): array {
		$existing = $this->get_settings();

		$sanitized                       = $this->get_default_settings();
		$sanitized['enabled']            = ! empty( $input['enabled'] );
		$sanitized['host']               = isset( $input['host'] ) ? sanitize_text_field( wp_unslash( $input['host'] ) ) : '';
		$sanitized['port']               = isset( $input['port'] ) ? absint( $input['port'] ) : 587;
		$sanitized['encryption']         = isset( $input['encryption'] ) ? sanitize_key( $input['encryption'] ) : 'tls';
		$sanitized['auth']               = ! empty( $input['auth'] );
		$sanitized['username']           = isset( $input['username'] ) ? sanitize_text_field( wp_unslash( $input['username'] ) ) : '';
		$sanitized['from_email']         = isset( $input['from_email'] ) ? sanitize_email( wp_unslash( $input['from_email'] ) ) : '';
		$sanitized['from_name']          = isset( $input['from_name'] ) ? sanitize_text_field( wp_unslash( $input['from_name'] ) ) : '';
		$sanitized['disable_ssl_verify'] = ! empty( $input['disable_ssl_verify'] );

		if ( ! in_array( $sanitized['encryption'], array( 'none', 'ssl', 'tls' ), true ) ) {
			$sanitized['encryption'] = 'tls';
		}

		if ( $sanitized['port'] < 1 || $sanitized['port'] > 65535 ) {
			add_settings_error(
				self::OPTION_KEY,
				'invalid_port',
				esc_html__( 'Invalid SMTP port. Reverted to 587.', 'swift-mail-smtp' )
			);
			$sanitized['port'] = 587;
		}

		if ( ! empty( $sanitized['from_email'] ) && ! is_email( $sanitized['from_email'] ) ) {
			add_settings_error(
				self::OPTION_KEY,
				'invalid_from_email',
				esc_html__( 'Invalid From Email address. Please enter a valid email.', 'swift-mail-smtp' )
			);
			$sanitized['from_email'] = $existing['from_email'];
		}

		$raw_password = isset( $input['password'] ) ? (string) wp_unslash( $input['password'] ) : self::PASSWORD_MARKER;
		if ( '' === trim( $raw_password ) || self::PASSWORD_MARKER === $raw_password ) {
			$sanitized['password'] = $existing['password'] ?? '';
		} else {
			$sanitized['password'] = $this->encrypt_password( $raw_password );
		}

		return $sanitized;
	}

	/**
	 * Store the last mail error in a short-lived transient.
	 *
	 * @param \WP_Error $error Mail error.
	 */
	public function capture_mail_error( \WP_Error $error ): void {
		set_transient( 'swiftmail_smtp_last_error', $error->get_error_message(), 300 );
	}

	/**
	 * Handle the Send Test Email form submission.
	 */
	public function handle_test_email(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'swift-mail-smtp' ), 403 );
		}
		check_admin_referer( 'swiftmail_test_email' );

		$settings    = $this->get_settings();
		$to          = get_option( 'admin_email' );
		$debug_lines = array();

		$debug_capture = static function ( string $str ) use ( &$debug_lines ): void {
			$debug_lines[] = rtrim( $str );
		};

		add_action(
			'phpmailer_init',
			static function ( $phpmailer ) use ( $debug_capture ): void {
				$phpmailer->SMTPDebug   = 2;
				$phpmailer->Debugoutput = $debug_capture;
			},
			99
		);

		$result = wp_mail(
			$to,
			/* translators: Subject line of the test email. */
			__( 'SwiftMail SMTP — Test Email', 'swift-mail-smtp' ),
			sprintf(
				/* translators: %s: current date/time string. */
				__( 'This test email was sent by the SwiftMail SMTP plugin at %s.', 'swift-mail-smtp' ),
				current_time( 'mysql' )
			)
		);

		$transient_data = array(
			'success' => $result,
			'to'      => $to,
			'debug'   => $debug_lines,
			'pw_ok'   => '' !== $this->decrypt_password( (string) $settings['password'] ) || empty( $settings['auth'] ),
		);
		set_transient( 'swiftmail_smtp_test_result', $transient_data, 120 );

		if ( $result ) {
			delete_transient( 'swiftmail_smtp_last_error' );
		}

		wp_safe_redirect( admin_url( 'options-general.php?page=swiftmail-smtp' ) );
		exit;
	}

	/**
	 * Render the plugin settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$last_error  = get_transient( 'swiftmail_smtp_last_error' );
		$test_result = get_transient( 'swiftmail_smtp_test_result' );

		if ( $test_result ) {
			delete_transient( 'swiftmail_smtp_test_result' );
			if ( $test_result['success'] ) {
				delete_transient( 'swiftmail_smtp_last_error' );
				$last_error = false;
			}
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'SwiftMail SMTP', 'swift-mail-smtp' ); ?></h1>

			<?php if ( $last_error ) : ?>
				<div class="notice notice-error is-dismissible">
					<p>
						<strong><?php esc_html_e( 'Last mail error:', 'swift-mail-smtp' ); ?></strong>
						<?php echo esc_html( $last_error ); ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( is_array( $test_result ) ) : ?>
				<div class="notice <?php echo $test_result['success'] ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p>
						<?php if ( $test_result['success'] ) : ?>
							<strong>&#10003; <?php esc_html_e( 'Test email sent successfully to', 'swift-mail-smtp' ); ?> <?php echo esc_html( $test_result['to'] ); ?>.</strong>
						<?php else : ?>
							<strong>&#10007; <?php esc_html_e( 'Test email failed.', 'swift-mail-smtp' ); ?></strong>
							<?php if ( ! $test_result['pw_ok'] ) : ?>
								<br><em>&#9888; <?php esc_html_e( 'Password could not be decrypted — please re-enter and save it.', 'swift-mail-smtp' ); ?></em>
							<?php endif; ?>
						<?php endif; ?>
					</p>
					<?php if ( ! empty( $test_result['debug'] ) ) : ?>
						<details style="margin-top:8px">
							<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'SMTP Debug Log (click to expand)', 'swift-mail-smtp' ); ?></summary>
							<pre style="background:#f6f7f7;padding:10px;overflow:auto;max-height:300px;font-size:12px;"><?php echo esc_html( implode( "\n", $test_result['debug'] ) ); ?></pre>
						</details>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'swiftmail_smtp_group' );
				do_settings_sections( 'swiftmail-smtp' );
				submit_button( __( 'Save Settings', 'swift-mail-smtp' ) );
				?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Send Test Email', 'swift-mail-smtp' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: admin email address. */
					esc_html__( 'Sends a test message to %s and shows the full SMTP conversation log below.', 'swift-mail-smtp' ),
					'<strong>' . esc_html( get_option( 'admin_email' ) ) . '</strong>'
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="swiftmail_test_email">
				<?php wp_nonce_field( 'swiftmail_test_email' ); ?>
				<?php submit_button( __( 'Send Test Email', 'swift-mail-smtp' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Troubleshooting Tips', 'swift-mail-smtp' ); ?></h2>
			<ul style="list-style:disc;padding-left:1.5em">
				<li>
					<strong><?php esc_html_e( 'Gmail:', 'swift-mail-smtp' ); ?></strong>
					<?php esc_html_e( 'Your regular Google password will not work. You must create an', 'swift-mail-smtp' ); ?>
					<a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'App Password', 'swift-mail-smtp' ); ?></a>
					<?php esc_html_e( '(requires 2FA) and paste that 16-character code in the Password field.', 'swift-mail-smtp' ); ?>
				</li>
				<li><?php esc_html_e( 'Gmail settings: Host smtp.gmail.com, Port 587, Encryption TLS.', 'swift-mail-smtp' ); ?></li>
				<li><?php esc_html_e( 'Outlook / Microsoft 365: Host smtp.office365.com, Port 587, Encryption TLS.', 'swift-mail-smtp' ); ?></li>
				<li><?php esc_html_e( 'Local / XAMPP: Enable "Disable SSL Verification" above if you see certificate errors.', 'swift-mail-smtp' ); ?></li>
				<li><?php esc_html_e( 'If the debug log shows 334 or 535 response codes, authentication is failing — check your username and password.', 'swift-mail-smtp' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Configure PHPMailer with the saved SMTP settings.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer|\PHPMailer $phpmailer PHPMailer instance passed by reference.
	 */
	public function configure_phpmailer( $phpmailer ): void {
		$settings = $this->get_settings();

		if ( empty( $settings['enabled'] ) || empty( $settings['host'] ) ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host        = $settings['host'];
		$phpmailer->Port        = (int) $settings['port'];
		$phpmailer->SMTPAuth    = (bool) $settings['auth'];
		$phpmailer->Username    = (string) $settings['username'];
		$phpmailer->Password    = $this->decrypt_password( (string) $settings['password'] );
		$phpmailer->CharSet     = 'UTF-8';
		$phpmailer->SMTPAutoTLS = false;

		if ( 'ssl' === $settings['encryption'] || 'tls' === $settings['encryption'] ) {
			$phpmailer->SMTPSecure = $settings['encryption'];
		} else {
			$phpmailer->SMTPSecure = '';
		}

		if ( ! empty( $settings['disable_ssl_verify'] ) ) {
			$phpmailer->SMTPOptions = array(
				'ssl' => array(
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
				),
			);
		}

		if ( ! empty( $settings['from_email'] ) ) {
			$from_name = ! empty( $settings['from_name'] ) ? $settings['from_name'] : get_bloginfo( 'name' );
			try {
				$phpmailer->setFrom( $settings['from_email'], $from_name, false );
			} catch ( \Exception $e ) {
				// Silently keep phpmailer defaults if setFrom fails.
			}
		}
	}

	/**
	 * Override the wp_mail from email when plugin is enabled.
	 *
	 * @param string $from_email Default from email.
	 * @return string
	 */
	public function filter_mail_from( string $from_email ): string {
		$settings = $this->get_settings();
		if ( ! empty( $settings['enabled'] ) && ! empty( $settings['from_email'] ) ) {
			return $settings['from_email'];
		}
		return $from_email;
	}

	/**
	 * Override the wp_mail from name when plugin is enabled.
	 *
	 * @param string $from_name Default from name.
	 * @return string
	 */
	public function filter_mail_from_name( string $from_name ): string {
		$settings = $this->get_settings();
		if ( ! empty( $settings['enabled'] ) && ! empty( $settings['from_name'] ) ) {
			return $settings['from_name'];
		}
		return $from_name;
	}

	/**
	 * Return default settings, seeded with site values.
	 *
	 * @return array
	 */
	private function get_default_settings(): array {
		return array(
			'enabled'            => false,
			'host'               => '',
			'port'               => 587,
			'encryption'         => 'tls',
			'auth'               => true,
			'username'           => '',
			'password'           => '',
			'from_email'         => get_option( 'admin_email', '' ),
			'from_name'          => get_bloginfo( 'name' ),
			'reply_to'           => '',
			'disable_ssl_verify' => false,
		);
	}

	/**
	 * Get saved settings merged with defaults, with live site fallbacks for blank fields.
	 *
	 * @return array
	 */
	private function get_settings(): array {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings = wp_parse_args( $saved, $this->get_default_settings() );

		if ( '' === $settings['from_email'] ) {
			$settings['from_email'] = get_option( 'admin_email', '' );
		}
		if ( '' === $settings['from_name'] ) {
			$settings['from_name'] = get_bloginfo( 'name' );
		}

		return $settings;
	}

	/**
	 * Encrypt a password string using AES-256-CBC with the site auth salt as key.
	 * Falls back to plaintext if OpenSSL is unavailable.
	 *
	 * @param string $password Plaintext password.
	 * @return string Encrypted or plaintext password.
	 */
	private function encrypt_password( string $password ): string {
		if ( ! function_exists( 'openssl_encrypt' ) || '' === $password ) {
			return $password;
		}

		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv     = random_bytes( 16 );
		$cipher = openssl_encrypt( $password, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return $password;
		}

		return self::ENCRYPTION_PREFIX . base64_encode( $iv . $cipher );
	}

	/**
	 * Decrypt a previously encrypted password.
	 *
	 * @param string $password Encrypted or plaintext password.
	 * @return string Decrypted plaintext, or empty string on failure.
	 */
	private function decrypt_password( string $password ): string {
		if ( '' === $password ) {
			return '';
		}

		if ( 0 !== strpos( $password, self::ENCRYPTION_PREFIX ) ) {
			return $password;
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$payload = substr( $password, strlen( self::ENCRYPTION_PREFIX ) );
		$decoded = base64_decode( $payload, true );

		if ( false === $decoded || strlen( $decoded ) <= 16 ) {
			return '';
		}

		$iv         = substr( $decoded, 0, 16 );
		$ciphertext = substr( $decoded, 16 );
		$key        = hash( 'sha256', wp_salt( 'auth' ), true );
		$plain      = openssl_decrypt( $ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}
}

// Boot the plugin.
SwiftMail_SMTP_Plugin::get_instance();
