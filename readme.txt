=== Shed Form ===
Contributors: teamstaccato
Tags: contact form, form, japanese, email, spam protection
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.16.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A contact form plugin for Japanese websites with confirmation screen, spam protection, and submission history.

== Description ==

Shed Form is a WordPress contact form plugin specifically designed for Japanese websites. It features a 3-step submission flow (Input → Confirmation → Complete), a visual form builder, built-in spam protection, and full submission history management.

**Key Features:**

* **3-Step Submission Flow** — Input → Confirmation → Complete, the standard expected by Japanese website visitors
* **Visual Form Builder** — Drag & drop field arrangement with 12 field types
* **Spam Protection** — Cloudflare Turnstile integration, NG phrase scoring with silent blocking, IP blocking, and rate limiting
* **Submission History** — View, search, manage status, export to CSV, and review blocked submissions
* **Email Logging** — Full log of sent emails with one-click resend for failed deliveries
* **Multiple Layouts** — Table, Stack, Inline, and DL layouts with responsive support
* **Form Scheduling** — Set start/end dates to automatically open and close forms
* **Japanese Validation** — Hiragana, Katakana, postal code, and Japanese phone number validation built in

**Supported Field Types:**

text, textarea, email, tel, number, select, radio, checkbox, consent, date, file, hidden

= 日本語の説明 =

Shed Form は、日本の Web サイトに特化した WordPress 用お問い合わせフォームプラグインです。

**主な機能:**

* 確認画面付き3ステップ送信（入力→確認→完了）
* ドラッグ＆ドロップでフィールドを配置するフォームビルダー
* Cloudflare Turnstile 連携、NGフレーズスコアリング、IPブロック、レート制限によるスパム対策
* 送信履歴管理（検索・ステータス管理・CSV出力・ブロック済み確認）
* メール送信履歴と再送信機能
* 4種類のレイアウト（テーブル・スタック・インライン・DL型）
* フォーム有効期限設定
* ひらがな・カタカナ・郵便番号・日本の電話番号バリデーション

== Installation ==

1. Upload the plugin folder to the `/wp-content/plugins/` directory, or install directly through the WordPress plugin screen.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to **Shed Form → Form List** to create your first form.
4. Copy the generated shortcode (e.g. `[shedform_form id="1"]`) and paste it into any page or post.
5. (Recommended) For spam protection with Cloudflare Turnstile, install and activate the plugin **Shed Turnstile** and set its Site Key and Secret Key. Then turn Turnstile on for each form in the form editor.

== Frequently Asked Questions ==

= How many forms can I create? =

There is no limit. You can create as many forms as you need.

= Can I place multiple forms on the same page? =

Yes. Use different shortcode IDs, e.g. `[shedform_form id="1"]` and `[shedform_form id="2"]`.

= How does the spam blocking work? =

The plugin scores submission content against NG (blocked) phrases. When the score exceeds a threshold, the submission is silently blocked — the user sees the completion screen, but no email is sent to the administrator. Blocked submissions can be reviewed in the Submission History under the "Blocked" tab.

= Does this plugin support Cloudflare Turnstile? =

Yes, through the separate plugin Shed Turnstile. Create a Turnstile site in your Cloudflare dashboard, install and activate Shed Turnstile, and enter the Site Key and Secret Key in its settings (or define SHEDTURN_SITE_KEY and SHEDTURN_SECRET_KEY in wp-config.php). Then enable Turnstile per form in the form editor. **Shed Form → Settings** shows whether Shed Turnstile is active and its keys are set.

= What happens if a form uses Turnstile but the keys are missing? =

A form with Turnstile turned on refuses to send while the Shed Turnstile keys are missing, so a submission is never accepted without a check (the form setting "Refuse to send when the keys are missing", on by default for new forms). Forms that already used Turnstile before version 1.13.2 keep accepting submissions and are listed in a warning in the admin screens; turn the setting on for them.

= What happens when a form reaches its expiration date? =

The form displays a custom message (HTML editable) and rejects all submissions, including direct POST requests.

= Can I export submission data? =

Yes. Go to **Shed Form → Submission History** and click the CSV export button.

= The admin notification email is not arriving. What should I check? =

1. Check **Shed Form → Email Log** — is the email status "sent" or "failed"?
2. If blocked, check the "Blocked" tab in Submission History.
3. If "failed", check the error message and consider installing an SMTP plugin (e.g. WP Mail SMTP).
4. Check your spam/junk folder.

= Is there a paid version? =

Shed Form itself is completely free. Optional paid add-ons are available at [wpshed.jp](https://wpshed.jp/).

= Why does the URL change to "?shedform_view=..." after I send the form? =

Since 1.16.0, after each step the form redirects to the same page and shows the result there. This way, the browser's Back button and reload do not show the "Confirm form resubmission" message. The parameter is a random key that works only in the same browser and expires (input screens after 15 minutes, confirm and complete screens after one hour). Forms placed in the content of a post or page use this; forms placed in widgets, theme templates or page builder elements work as before.

= Do I need to change my cache settings? =

Pages with "?shedform_view=" in the URL must not be cached. Shed Form sends "no-store" headers and defines DONOTCACHEPAGE, and most cache plugins do not cache URLs with query strings. If your cache or CDN ignores query strings, exclude this parameter, or turn the redirect off with the filter: add_filter( 'shedform_use_prg', '__return_false' );

= Does the form work if the browser blocks cookies? =

Since 1.16.0, the browser must accept cookies to go past the confirm screen (a cookie ties the result page to the browser, so that nobody else can open it from the URL). If cookies are blocked, the input screen is shown again. Turning the redirect off with the filter above removes this requirement.

== Third-Party Services ==

This plugin connects to external services in the following cases:

= Cloudflare Turnstile =

When Turnstile spam protection is enabled in the form settings, the plugin Shed Turnstile (which this plugin uses for Turnstile) sends verification requests to Cloudflare's API during form submission. Shed Form itself does not contact Cloudflare.

* Service: [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/)
* Privacy Policy: [https://www.cloudflare.com/privacypolicy/](https://www.cloudflare.com/privacypolicy/)
* Terms of Service: [https://www.cloudflare.com/website-terms/](https://www.cloudflare.com/website-terms/)
* Data sent: Turnstile token (generated client-side), site key, user IP address
* When: Only when Turnstile is enabled and a form is submitted

= ZipCloud (Postal Code Lookup) =

When a form includes a postal code field with auto-fill enabled, this plugin sends the entered postal code to the ZipCloud API to retrieve the corresponding address.

* Service: [ZipCloud](https://zipcloud.ibsnet.co.jp/)
* Privacy Policy: [https://zipcloud.ibsnet.co.jp/](https://zipcloud.ibsnet.co.jp/)
* Terms of Service: [https://zipcloud.ibsnet.co.jp/](https://zipcloud.ibsnet.co.jp/)
* Data sent: Postal code (zip code) entered by the user
* When: Each time a user enters a postal code in a field with auto-fill enabled
* Note: This is a free, publicly available Japanese postal code lookup service. No authentication or personal data is required.

= NG Phrase Cloud Update =

When the administrator manually clicks the "Update from Cloud" button in the plugin settings, this plugin fetches the latest spam phrase list from the WP Shed server.

* Service: [WP Shed](https://wpshed.jp/)
* Privacy Policy: [https://wpshed.jp/privacy/](https://wpshed.jp/privacy/)
* Terms of Service: [https://wpshed.jp/legal/](https://wpshed.jp/legal/)
* Data sent: None (one-way download only)
* When: Only when the administrator explicitly clicks the update button

== Screenshots ==

1. Form editor — drag & drop field arrangement
2. Frontend form display with confirmation screen
3. Submission history with status management
4. Email log with resend functionality
5. Turnstile and spam protection settings
6. NG phrase management

== Changelog ==

= 1.16.0 =
* Changed: After each step (confirm, input errors, back, complete), the form now redirects to the same page and shows the result there (Post/Redirect/Get). Going back with the browser's Back button or reloading no longer shows the browser's "Confirm form resubmission" message; the confirm or complete screen is shown again instead. This applies to forms placed in the content of a post or page. Forms placed elsewhere (widgets, theme templates, page builder elements) work as before. Use the filter shedform_use_prg to turn it off.
* Fixed: Two submissions sent at almost the same time could get the same serial number. Each submission now receives its own number.
* Fixed: Saving the form settings could set the serial number back if submissions arrived while the edit screen was open. The number is now saved only when you change "Next serial number".
* Fixed: The same confirm screen could be submitted twice at the same time (two mails). Now only one is accepted.
* Changed: If a serial number cannot be assigned (database error), the submission is not accepted and the confirm screen asks to send again.
* Changed: The default Turnstile error message now asks to press the confirm button again (it used to ask to reload the page). Forms that still use the old default message are updated.

= 1.15.0 =
* New: Retention period. Set a number of days per form (Form settings > Basic) and a number of days for the mail log (Shed Form > Settings). Older entries are deleted once a day, together with their fields, notes and stored attachments. The default is no limit, as before. A change takes effect after one hour, and the screen shows how many entries would be deleted.
* New: "Do not put the submitted content in notifications" (per form). The admin notification mail, Google Chat and LINE then carry only the form name, time, serial number and a link to the admin screen. The mail log keeps no content either. The auto-reply to the sender is not affected.
* New: When you delete a form that has submissions, you can also delete its submissions. The default is to keep them, as before.
* New: Hooks for add-ons (for example encryption): shedform_store_field_value, shedform_read_field_value, shedform_mail_log_args, shedform_session_data_store, shedform_session_data_read, shedform_session_ttl, shedform_keyword_condition, shedform_setting_keys, shedform_submissions_purged.
* Fix: The Turnstile "Position" setting now works. The widget can be placed right after the consent checkbox (all four layouts); before, the setting was saved but ignored and the widget always appeared before the submit button.
* Fix: The data of the confirm screen is now removed at once when the send limit is reached (it used to stay for up to an hour).

= 1.14.0 =
* New: A per-form setting "Save sent mail in the mail log" (on by default). Turn it off to keep names, addresses and message text out of the mail log.
* Fix: A mail resent from the mail log now keeps its original sender name and Reply-To, so replying goes to the person who filled in the form. The mail log stores them in two new columns (added automatically when you update). Logs made before this version have no stored values and are resent as before.

= 1.13.7 =
* Fix: Duplicating a form now copies its settings (messages, mail, spam, colours). Before, the copy started with the defaults.
* Fix: A text, textarea or email field sent as an array (a crafted request) no longer causes a fatal error. Other input checks were made stricter: regular-expression presets, full-width / half-width, Japanese phone types, date type, repeated checkbox values.
* Fix: Reserved or duplicate field keys are now refused when saving a field.
* Fix: Text typed into a field that looks like a placeholder (for example {email}) is no longer expanded a second time in the mail. A "<" or ">" in the sender name no longer stops the mail.
* Fix: A ZIP file renamed to .pdf is now inspected like a ZIP. A file attached to a field hidden by a condition is no longer accepted.
* Fix: A form whose expiry message is empty is now closed when it is outside the period. Titles over 200 characters are shortened on create.
* Fix: Admin: the "Delete all" confirmation now shows which forms are affected; the 7 error-message fields that were not saved now are; status "Blocked" can be chosen and is shown in CSV; CSV export no longer raises a PHP 8.4 notice; uninstall removes the transients.

= Earlier versions =
* The changelog of 1.13.6 and earlier is in the readme.txt of version 1.15.0: https://plugins.svn.wordpress.org/shed-form/tags/1.15.0/readme.txt

== Upgrade Notice ==

= 1.16.0 =
After each step, the form redirects to the same page (no more "Confirm form resubmission" on Back). The result page URL has a shedform_view parameter; do not cache those URLs. The browser must accept cookies to go past the confirm screen. Also fixes duplicate serial numbers.

= 1.15.0 =
Adds an optional retention period (automatic deletion of old submissions and mail logs; off by default), a setting to keep the submitted content out of notifications, and hooks for add-ons.

= 1.14.0 =
Adds a per-form option to not keep sent mail in the mail log, and a resent mail now keeps the original sender and Reply-To. Two columns are added to the mail log table on update.

= 1.13.7 =
Fixes form duplication (settings were lost), a fatal error on crafted input, and several mail, attachment and admin problems. Recommended for all users.

= 1.13.6 =
Fixes required file fields: a form could be confirmed and sent with no attachment at all. A form with a required file field now asks for the file. Also fixes a file chosen in a later input being ignored when the first input was empty.

= 1.13.4 =
Fixes forms with a field type that could not be drawn (for example "url" from an imported form): they showed an empty row and could not be sent when the field was required. Such fields are now shown as text fields.

= 1.13.3 =
Fixes a fatal error when updating from 1.13.1 or earlier on sites with a Turnstile form. Text is now saved as typed. A Turnstile form with missing keys now refuses to send (existing forms keep working with a warning). Back up first.

= 1.13.2 =
Text is now saved exactly as typed (fixes lost text around "<" and ">" and removed percent-encoding in URLs). A form with Turnstile on and missing keys now refuses to send, except forms that already used Turnstile before this update, which keep working and show a warning.

= 1.13.1 =
Hardens file uploads: executable, script, HTML/SVG and macro-enabled files are always refused, and ZIP files are inspected. Existing forms need no changes, but those formats can no longer be uploaded.

= 1.13.0 =
Adds multiple recipients in To, a URL parameter allow-list, form title editing, and fixes submissions failing with a 404 when a field key is a WordPress reserved word such as `name`. Existing forms need no changes.

= 1.12.6 =
Fixes conditional logic when one field is meant to appear for more than one value. Existing forms need no changes.

= 1.12.5 =
Security hardening: expiry message no longer uses innerHTML, and upload-directory .htaccess protection now works correctly on Apache 2.2 (not just 2.4). No action required — existing directories are updated automatically.

= 1.12.4 =
Security fix: the X-Forwarded-For header is no longer trusted unconditionally when determining the client IP, which previously allowed rate limiting and IP blocking to be bypassed. Sites behind an external CDN should define SHEDFORM_TRUSTED_PROXY_HEADER in wp-config.php.

= 1.6.21 =
Internal code quality improvements for WordPress.org compliance. Data migration runs automatically on update — no action required.

= 1.6.15 =
All internal prefixes have been renamed from wsf_/WSF_ to shedform_/SHEDFORM_. Database tables and options are migrated automatically on update.

= 1.6.0 =
This version adds GPL-2.0+ licensing and internationalization support. NG phrase updates are now manual (button in settings) instead of automatic cron.
