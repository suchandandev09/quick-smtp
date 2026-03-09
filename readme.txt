=== SwiftMail SMTP ===
Contributors: suchandanhaldar
Tags: smtp, email, mail, phpmailer, gmail
Requires at least: 5.9
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight SMTP mailer for WordPress — configure outgoing email reliably and securely with AES-256 password encryption.

== Description ==

SwiftMail SMTP replaces WordPress's default PHP `mail()` function with a proper SMTP connection, so your
emails actually get delivered and don't land in spam.

**Key features:**

* Simple settings page under **Settings → SwiftMail SMTP**
* Supports SSL and TLS encryption
* SMTP password stored encrypted at rest using AES-256-CBC (requires PHP OpenSSL extension)
* From Email and From Name pre-filled from your site settings
* Built-in **Send Test Email** tool with full SMTP debug log
* Inline troubleshooting guide for Gmail, Outlook, and other providers
* Clean uninstall — removes all stored data when deleted
* Translation-ready (`.pot` file included)

**Compatible providers:**

* Gmail (requires an [App Password](https://myaccount.google.com/apppasswords))
* Outlook / Microsoft 365
* Yahoo Mail (requires App Password)
* Amazon SES
* Mailgun
* SendGrid
* Any standard SMTP server

**Privacy:** This plugin does not collect, store, or transmit any personal data to external services. The
SMTP credentials you enter are stored only in your WordPress database.

== Installation ==

1. Upload the `swift-mail-smtp` folder to the `/wp-content/plugins/` directory, or install directly via
   **Plugins → Add New** in your WordPress dashboard.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Settings → SwiftMail SMTP**.
4. Enter your SMTP host, port, encryption type, username, and password.
5. Click **Save Settings**.
6. Click **Send Test Email** to verify the connection.

== Frequently Asked Questions ==

= Does this work with Gmail? =

Yes. However, Google no longer allows sign-in with your regular account password from third-party apps.
You must generate an **App Password** at https://myaccount.google.com/apppasswords (Google 2-Step
Verification must be enabled). Use the 16-character App Password in the Password field.

Gmail recommended settings:
* Host: `smtp.gmail.com`
* Port: `587`
* Encryption: `TLS`
* Username: your full Gmail address

= What settings should I use for Outlook / Microsoft 365? =

* Host: `smtp.office365.com`
* Port: `587`
* Encryption: `TLS`
* Username: your full Outlook/Microsoft 365 email address
* Password: your account password (or an App Password if your account requires it)

= Is the SMTP password stored securely? =

Yes. When the PHP OpenSSL extension is available (it is on virtually all hosting providers), the password
is encrypted using AES-256-CBC before being saved to the database. The encryption key is derived from
your WordPress secret authentication salt, so it is unique per site.

= What is "Disable SSL Verification"? =

This option skips certificate validation during the SMTP TLS handshake. **Only enable it on local
development environments** (e.g. XAMPP, Local by Flywheel). It must never be enabled on a live site.

= The test email shows an SMTP debug log. What do the codes mean? =

* `220` — Server ready
* `250` — Command accepted
* `334` — Server authentication challenge (normal during login)
* `235` — Authentication successful
* `535` — Authentication failed (wrong username or password / App Password required)
* `530` — Authentication required

= Will my data be removed if I delete the plugin? =

Yes. Deleting the plugin via the WordPress dashboard triggers the uninstall hook, which removes all
stored settings and transients from the database.

= Is the plugin multisite compatible? =

The plugin stores settings per-site using `get_option` / `update_option`, so it works in a multisite
network on a per-site basis.

== Screenshots ==

1. SMTP Configuration settings page
2. Send Test Email with SMTP debug log
3. Troubleshooting Tips section

== Changelog ==

= 1.0.0 =
* Initial release.
* SMTP configuration via Settings page.
* AES-256-CBC password encryption.
* Send Test Email with live SMTP debug capture.
* From Email and From Name pre-seeded from site settings.
* Disable SSL Verification option for local environments.
* Translation-ready.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
