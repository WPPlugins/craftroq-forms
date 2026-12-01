=== CraftRoq Forms ===
Contributors: craftroq
Tags: form builder, contact form, order form, calculator, multi step form
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.3.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Free drag and drop form builder for contact, order, quote and multi-step forms, with calculations, entries and SMTP. No field type is locked.

== Description ==

**CraftRoq Forms is a drag and drop form builder for WordPress in which the free version is the whole builder.** All 25 field types, multi-step forms, calculations, order forms, file uploads, entries and SMTP are included, with no limit on the number of forms or entries.

Pick a template or start blank, drag in the fields you need, and add the form to a page with a block or a shortcode. Every submission is saved as an entry and emailed to whoever should see it.

> Need payments, conditional logic or integrations? [CraftRoq Forms Pro](https://www.craftroq.com/product/craftroq-forms-pro/) adds them. Everything on this page stays free.

= Up and running in three steps =

1. **Choose a template** (contact, order, survey, quote, job application, registration, newsletter) or start with a blank form.
2. **Drag in fields and set them up** in the sidebar, while the preview shows the form as visitors will see it.
3. **Add it to a page** with the "CraftRoq Form" block or the form's shortcode. Entries and emails start arriving straight away.

= What you can build =

* **Contact forms** whose notification replies go straight to the visitor.
* **Order and quote forms** with products, quantities, delivery options and a live total.
* **Surveys and feedback forms** with star ratings, sliders and choices.
* **Registration forms in several steps**, with a progress bar and checks on every step.
* **Job application forms** with a CV upload.
* **Newsletter signups** with a consent checkbox.

Each of these is a ready-made template, so a working form takes about a minute.

= Why CraftRoq Forms =

* **Nothing in the builder is held back.** Every field type is free, including file upload, signature, repeater, address, products and calculations.
* **Unlimited forms and entries**, stored in the plugin's own database tables on your site.
* **Email that arrives.** Send through any SMTP server, with presets for ten providers, a test email and a log of what was sent.
* **Spam blocked with no setup.** Every form has a honeypot and a signed submit-time check; a CAPTCHA is one setting away.
* **Totals you can trust.** Prices and formulas update live for the visitor, and the server works every number out again before saving.
* **Works with page caching.** Forms do not depend on a nonce in the page, so cached pages keep submitting.
* **Built for everyone.** Forms submit without a page reload, show errors beside the fields in a way screen readers announce, and still work with JavaScript turned off.

= The builder =

* Drag and drop with a live preview of the form as visitors will see it.
* Undo and redo, inline label editing, duplicate a field or a whole form.
* Preview at desktop, tablet and phone width.
* Keyboard shortcuts for the things you do most.
* Field widths for side-by-side fields, placeholders, default values, descriptions and required fields.
* Turn a form on or off without removing it from the page.

= 25 field types, all free =

* **Standard:** single line text, paragraph text, email, number, dropdown, multiple choice, checkboxes, name, phone, website, date.
* **Advanced:** hidden field, consent (GDPR), file upload with drag and drop, star rating, range slider, address, signature, repeater.
* **Pricing and calculations:** product, calculation, order total.
* **Layout:** section heading, custom HTML, page break.

Repeater fields let visitors add as many rows as they need, such as attendees or gift recipients. Page breaks turn any form into a multi-step form with a progress bar or step titles.

= Calculations and order forms =

* Calculation fields with formulas such as `{field:3} * {field:4}`, brackets, and round(), ceil(), floor(), min(), max(), abs(), sqrt() and pow().
* Product fields with a fixed price, a quantity, or price options as a dropdown, radio buttons or checkboxes.
* An order total in your currency that updates as visitors choose.
* Every result is worked out again on the server, so stored values cannot be changed in the browser.

Product and total fields work without taking payment, which suits quotes, bookings and orders you invoice later.

= Entries =

* Every submission is saved and listed with search, unread, starred and trash views.
* Open an entry to read it in full, star it, mark it unread, print it or move to the next one.
* Add private notes to an entry to keep track of follow-ups.
* A dashboard widget shows the week's entries, unread entries and the latest submissions.
* Bulk actions and CSV export, with a form's fields as columns.
* An unread count in the admin menu, so new entries are not missed.
* Turn storage off for a form if you only want the email.

= Notifications and confirmations =

* Any number of email notifications per form, for example one to you and one to the visitor.
* Smart tags such as `{field:2}`, `{all_fields}`, `{form_title}` and `{user_email}` in the recipient, subject and message.
* Reply-To set to the visitor, so you can answer from your inbox.
* After submitting: a confirmation message, a redirect to a page, or a redirect to any URL.

= Email and SMTP =

* Send form notifications, or every email your site sends, through any SMTP server.
* Presets for Gmail, Microsoft 365, Yahoo, Zoho, SendGrid, Mailgun, Brevo, Postmark, Amazon SES and MailerSend.
* The password is stored encrypted, or can be set in wp-config.php.
* Send a test email and read the server's replies when something is wrong.
* A log of the last 50 notifications and whether they were sent.

= Spam protection =

* A honeypot field and a signed submit-time check on every form, with nothing to configure.
* Optional Google reCAPTCHA v2 or v3, hCaptcha or Cloudflare Turnstile, switched on per form.
* Use the same CAPTCHA on the WordPress login, registration, lost password and comment forms, and on WooCommerce's login, registration, lost password and classic checkout forms.
* Optionally turn off XML-RPC, which bots use to get around the login page.

= Privacy =

* Works with WordPress's personal data export and erase tools.
* Choose whether to store IP addresses and browser details.
* Delete entries automatically after a number of days.
* No outside service is contacted unless you turn one on (see External services below).

= Moving and backing up forms =

Export forms with their fields and settings as a JSON file and import them on another site.

= For developers =

* `[crforms id="1"]` shortcode, a "CraftRoq Form" block and `crforms_render( 1 )`.
* Every colour and size is a CSS custom property, and the plugin's styles can be turned off.
* Actions and filters for fields, validation, submissions, notifications and the builder.
* Register your own field types with `crforms_register_fields`.
* Translation ready.

== Installation ==

1. Upload the `craftroq-forms` folder to `/wp-content/plugins/`, or install it from Plugins › Add New.
2. Activate the plugin.
3. Go to CraftRoq Forms › Add New, pick a template and build your form.
4. Add the "CraftRoq Form" block to a page, or paste the form's shortcode.

== Frequently Asked Questions ==

= Is the free version limited? =

No. There is no limit on forms, fields or entries, and all 25 field types are included. The paid add-on adds separate features such as conditional logic and online payments.

= How do I add a form to a page? =

In the block editor, add the "CraftRoq Form" block and choose your form. Anywhere else, including page builders and widgets, paste the form's shortcode, for example `[crforms id="1"]`. The shortcode is shown beside each form in the forms list.

= Emails are not arriving. =

Many hosts block or spam-filter mail sent from PHP. Go to CraftRoq Forms › Settings › Email & SMTP, choose "SMTP server", pick your provider and send a test email. If it fails, the SMTP conversation shown below the test tells you why.

= Can I build a multi-step form? =

Yes. Add a Page break field wherever a new step should start, or use the "Multi-step registration" template. Visitors see a progress bar or step titles, and each step is checked before the next one opens.

= Can visitors save a long form and finish it later? =

Yes. Turn on "Let visitors save and continue later" in the form's General settings. Visitors get a private link, which they can also have emailed to them, and their answers are filled back in when they return. Links work for 30 days. Files and signatures are not saved and need adding again.

= Can visitors upload files? =

Yes. The File upload field accepts drag and drop. You choose the allowed file types and the maximum size per field, and the files can be attached to notification emails.

= How do calculations work? =

Add a Calculation field and type a formula. Click a field tag below the formula box to insert it. Choice fields count the value of the chosen option, checkboxes add up their checked values, and product fields count their line total (price × quantity).

= Can I take payments? =

Product and total fields are free and work without payments, for example for quotes and orders you invoice later. CraftRoq Forms Pro sends the order total to Stripe Checkout or PayPal.

= Does it work with page caching? =

Yes. Forms do not rely on nonces, so cached pages keep working. Spam protection uses a honeypot, a signed time token and an optional CAPTCHA.

= Can I style the forms? =

Override the CSS custom properties on `.crforms-wrap`, for example `--crforms-primary`, `--crforms-radius` and `--crforms-border`. Turn off the plugin's styles in Settings to style forms from your theme.

= Can I export my entries? =

Yes. Choose a form on the Entries screen and export its entries as a CSV file, with one column per field.

= Can I move forms to another site? =

Yes. CraftRoq Forms › Import & Export downloads forms with their fields and settings as a JSON file, which you can import on another site. Entries are exported separately as CSV.

= Where is my data stored? =

In three tables: `{prefix}crforms_forms`, `{prefix}crforms_entries` and `{prefix}crforms_entrymeta`. They are removed on uninstall only if you turn on "Delete all data" in Settings › Privacy & data.

== External services ==

CraftRoq Forms does not contact any outside service by default. The services below are used only if you turn them on in CraftRoq Forms › Settings.

= Google reCAPTCHA =

Used to block spam when you choose reCAPTCHA v2 or v3 under Spam protection. Pages with a protected form load Google's reCAPTCHA script, which collects information about the visitor's browser and behaviour. Protected forms are the CraftRoq forms that have the CAPTCHA switched on, plus any of the login, registration, lost password, comment and WooCommerce forms you choose under Spam protection. When a protected form is submitted, the visitor's CAPTCHA response and IP address are sent to Google to check it. [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).

= hCaptcha =

Used the same way when you choose hCaptcha. Pages with a protected form load the hCaptcha script, and on submit the CAPTCHA response and the visitor's IP address are sent to hCaptcha. [Terms of Service](https://www.hcaptcha.com/terms), [Privacy Policy](https://www.hcaptcha.com/privacy).

= Cloudflare Turnstile =

Used the same way when you choose Turnstile. Pages with a protected form load the Turnstile script, and on submit the CAPTCHA response and the visitor's IP address are sent to Cloudflare. [Terms of Service](https://www.cloudflare.com/website-terms/), [Privacy Policy](https://www.cloudflare.com/privacypolicy/).

= SMTP email providers =

By default WordPress sends email from your own server and no email service is contacted. When you choose "SMTP server" under CraftRoq Forms › Settings › Email & SMTP, the emails your site sends are delivered through the mail server you enter. Each email goes to that server in full: the sender and recipient addresses, the subject, and the message, which for form notifications includes the visitor's answers and any attached uploads. Your SMTP username and password are sent to the same server to log in. This happens each time an email is sent, and when you send a test email.

The plugin includes the server name, port and encryption of the providers below as presets, to save typing. Nothing is sent to a provider unless you select it, or enter its server yourself, and save your own account details.

* Gmail / Google Workspace (smtp.gmail.com): [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).
* Outlook / Microsoft 365 (smtp.office365.com): [Services Agreement](https://www.microsoft.com/en-us/servicesagreement), [Privacy Statement](https://www.microsoft.com/en-us/privacy/privacystatement).
* Yahoo Mail (smtp.mail.yahoo.com): [Terms of Service](https://legal.yahoo.com/us/en/yahoo/terms/otos/index.html), [Privacy Policy](https://legal.yahoo.com/us/en/yahoo/privacy/index.html).
* Zoho Mail (smtp.zoho.com): [Terms of Service](https://www.zoho.com/terms.html), [Privacy Policy](https://www.zoho.com/privacy.html).
* SendGrid, a Twilio service (smtp.sendgrid.net): [Terms of Service](https://www.twilio.com/en-us/legal/tos), [Privacy Notice](https://www.twilio.com/en-us/legal/privacy).
* Mailgun (smtp.mailgun.org): [Terms of Service](https://www.mailgun.com/legal/terms/), [Privacy Policy](https://www.mailgun.com/legal/privacy-policy/).
* Brevo (smtp-relay.brevo.com): [Terms of Use](https://www.brevo.com/legal/termsofuse/), [Privacy Policy](https://www.brevo.com/legal/privacypolicy/).
* Postmark (smtp.postmarkapp.com): [Terms of Service](https://postmarkapp.com/terms-of-service), [Privacy Policy](https://postmarkapp.com/privacy-policy).
* Amazon SES (email-smtp.us-east-1.amazonaws.com): [Service Terms](https://aws.amazon.com/service-terms/), [Privacy Notice](https://aws.amazon.com/privacy/).
* MailerSend (smtp.mailersend.net): [Terms of Use](https://www.mailersend.com/legal/terms-of-use), [Privacy Policy](https://www.mailersend.com/legal/privacy-policy).

If you enter another SMTP server, that provider's own terms and privacy policy apply.

== CraftRoq Forms Pro ==

**CraftRoq Forms Pro turns the forms you build with the free plugin into forms that take payments, adapt to each visitor and feed your other tools.** It is a separate add-on: install it next to CraftRoq Forms, and your forms and entries stay exactly where they are.

**What Pro adds**

* **Online payments.** Send the order total to Stripe Checkout or PayPal. The entry is saved first and marked paid only when the payment is confirmed, and notifications wait for the payment, so an unpaid order is never passed on as a finished one.
* **Conditional logic.** Show or hide any field based on earlier answers, with "all" or "any" rules. The rules are enforced on the server too, so hidden fields are never required or saved.
* **Scheduling and limits.** Open and close a form on set dates, cap the number of entries, or limit a form to logged-in users, each with its own message.
* **Form styler.** Set accent, button, field and border colours, corner radius and button alignment per form, plus custom CSS.
* **Webhooks.** Send entries to Zapier, Make, n8n or your own endpoint, signed, with a delivery log on each entry.
* **Mailchimp, HubSpot and ActiveCampaign.** Add subscribers and create or update contacts, optionally only when a consent box is ticked.
* **Google Sheets.** Add every entry as a row in a sheet.
* **More templates.** Event registration and customer satisfaction, both built with conditional logic.

**What stays free:** all 25 field types, multi-step forms, calculations, product and total fields, entries, notifications, SMTP and spam protection. Pro adds to the free plugin; it never takes anything away from it.

**[See CraftRoq Forms Pro and pricing](https://www.craftroq.com/product/craftroq-forms-pro/)**

== Screenshots ==

1. The drag and drop builder. Every field type in the list is free.
2. Field options: a product with a price and a quantity on an order form.
3. Start from a template, or from a blank form.
4. An order form on the front end, with a total that updates as the visitor chooses.
5. A multi-step form with a progress bar.
6. All your forms, with their shortcodes and entry counts.
7. Entries from every form, with unread and starred views, search and bulk actions.
8. A single entry, ready to star, print or mark as unread.
9. Email notifications for a form, with smart tags.
10. Built-in SMTP with provider presets and a test email.
11. Spam protection: a honeypot on every form, plus an optional CAPTCHA.

== Changelog ==

= 1.3.0 =
* New: Protect uploaded files. When on, file links in emails and entries open only for logged-in form managers, and direct links are blocked on Apache servers (nginx needs a server rule).
* New: Signatures can be typed instead of drawn, so keyboard and screen reader users can sign.
* New: The builder warns before you delete a field that a notification or formula uses, and when two people save the same form.
* New: Warnings in the builder for a minimum above the maximum and for empty choice lists.
* New: Keyboard support in the builder: select fields with Enter or Space, and move choices and notifications with buttons.
* Security: Each IP address can send at most 60 accepted submissions an hour, and a form's anti-spam token expires after 7 days. Change these with the crforms_submissions_per_hour and crforms_time_token_max_age filters.
* Security: Forms saved for later are limited in size.
* Security: Files from forms that don't store entries are deleted after 30 days.
* Security: The SMTP test no longer shows the password for every login method.
* Improvement: Entry search looks only at the answers, and finds accented text in any case.
* Improvement: Notification emails are sent after the visitor sees the confirmation, on servers that support it.
* Improvement: Without JavaScript, refreshing after sending a form no longer sends it again.
* Improvement: CSV export keeps answers to fields that were later deleted.
* Improvement: Restoring a form from the trash keeps it active if it was active, and deleting a form says how many entries go with it.
* Improvement: Multisite: network activation, new sites, deleted sites and uninstalling cover every site.
* Fix: Typing in the field options right after saving was lost.
* Fix: Order totals counted the quantity of an optional product that was not chosen.
* Fix: Live totals in the browser could differ from the saved ones (text with numbers, dates, hidden fields, currencies without decimals).
* Fix: An optional repeater could not be left empty.
* Fix: A double-click on Delete in the builder removed a second field.
* Fix: The login CAPTCHA froze the page when an ad blocker stopped Google's script.
* Fix: After sending a notification, CraftRoq could switch other mail plugins back to PHP mail for the rest of the request.
* Fix: Uploaded files gave a server error on Apache hosts that don't allow "Options" in .htaccess.
* Fix: The privacy export and erase missed a registered user's entries without their email address.
* Fix: Save and continue brought back a pre-selected choice the visitor had cleared.
* Fix: "Today" date limits went out of date on cached pages.
* Fix: Editors saw "You have no forms yet" in the block.
* Fix: Accessibility of star ratings, grouped fields, settings switches and builder dialogs.

= 1.2.0 =
* New: The CAPTCHA can protect the WordPress login, registration, lost password and comment forms, and WooCommerce's login, registration, lost password and checkout forms. Each is switched on under Spam protection.
* New: An option to turn off XML-RPC, so bots cannot use it to get around the login CAPTCHA.
* Security: A CAPTCHA answer is only accepted when it was solved on your site and, for reCAPTCHA v3, for the same action.
* Security: CAPTCHA secret keys are stored encrypted, like the SMTP password.
* Security: Every uploads folder now has an index file, so files cannot be listed on servers that ignore .htaccess, such as nginx.
* Security: A file field whose allowed types are empty or all blocked by WordPress now refuses files instead of taking any type.
* Security: The site sends at most 50 resume-link emails an hour. Change this with the crforms_draft_emails_per_hour filter.
* Fix: Deleting the plugin with "Delete all data" turned on stopped with an error.
* Fix: Repeater columns with the same label, or with no label, overwrote each other's answers.
* Fix: Files stored by earlier fields were left behind when a later field failed to save.
* Fix: Malformed file uploads raised PHP warnings.

= 1.1.0 =
* New: Save and continue later. Visitors can save a form and come back to it with a private link, which they can have emailed to them.
* New: Private notes on entries.
* New: A CraftRoq Forms widget on the WordPress dashboard.
* New: A one-time request for a review after a week and ten entries. It can be put off or dismissed.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.3.0 =
Limits submissions per IP, fixes lost edits in the builder and wrong order totals, and adds protected file downloads. Updates the database; existing entries are re-indexed for search in the background. Security update.

= 1.2.0 =
Adds the CAPTCHA to login, registration, comment and WooCommerce forms, and fixes an error when deleting the plugin with "Delete all data" on. Security update.

= 1.1.0 =
Adds save and continue later, entry notes and a dashboard widget.
