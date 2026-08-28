=== ScriptForge – Headers, Footers & Snippets ===
Contributors: scriptforge-contributors
Tags: headers, footers, snippets, css, javascript, php, pixels, schema
Requires at least: 5.0
Tested up to: 6.7
Requires PHP: 7.0
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage global scripts, custom code snippets, insertion rules, reusable templates, generator tools, pixels, virtual files, and diagnostics from one WordPress dashboard.

== Description ==

ScriptForge is an independently written WordPress plugin for adding and managing header/footer markup and custom snippets. It stores each managed snippet as a private WordPress custom post type, so snippets have durable authorship, dates, revisions, trash support, and familiar WordPress lifecycle behavior.

This plugin intentionally has distinct ScriptForge branding, user interface styling, source code, data keys, and local template library. It does not bundle the source code, images, remote services, branding, or license keys of any other plugin.

== Administration pages ==

* **Code Snippets** provides search, type/tag filters, status filters, bulk activation/deactivation, duplication, trash/restore, and permanent deletion.
* **Add Snippet** opens a starter-template library or a fully featured custom snippet editor.
* **Header & Footer** stores global header, body-open, and footer markup separately.
* **Conversion Pixels** provides Facebook, Google, Pinterest, TikTok, Snapchat, OpenAI measurement configuration pages and selector-based custom click tracking.
* **Library** contains independently supplied starter templates, locally saved templates, favorites, review-before-install, and local template deletion.
* **File Editor** serves editable virtual `ads.txt`, `app-ads.txt`, `service-worker.js`, and appended `robots.txt` content.
* **Search & Replace** supports preview-first literal replacement in WordPress post titles, content, and excerpts.
* **Secure Backups** exports a single portable ScriptForge configuration backup.
* **Tools** offers import/export, system information, and error-log viewing/deletion.
* **Settings** includes simple mode, interface preferences, error handling, uninstall cleanup, and role access settings.
* **Snippet Generators** creates editable PHP scaffolds and JSON-LD schema snippets for thirty generator workflows.
* **Live CSS Preview** provides an editor-plus-iframe preview for an existing CSS snippet.

== Snippet types ==

ScriptForge supports HTML, text, CSS, JavaScript, PHP, and mixed universal templates. Text snippets use WordPress paragraph formatting and shortcode processing. CSS and JavaScript can be embedded or delivered through a generated public asset endpoint. PHP and universal snippets are restricted to users with the `unfiltered_html` capability and can be disabled globally in Settings.

> PHP snippets are executable server-side code. Activate PHP or universal snippets only when they have been reviewed by a trusted WordPress administrator.

== Insertion and targeting ==

Automatic locations include site header, body open, footer, dashboard head/footer, global PHP lifecycle hooks, content before/after, paragraph positions, excerpts, and archive loop positions. Manual placement uses `[scriptforge id="123"]`, `[sf_snippet id="123"]`, or an optional custom shortcode name.

Conditional logic supports show/hide groups. Rules within a group are combined with AND; groups are combined with OR. Available rules include login state, role, page type, post type/ID/template/author/meta, user meta, referrer, page URL, taxonomy archive/term, device class, weekday, and date. Snippets may also be scheduled with a start/end date and restricted to desktop or mobile devices.

The supported server-side smart tags are `{site_url}`, `{site_name}`, `{site_description}`, `{current_url}`, `{post_id}`, `{post_title}`, `{user_id}`, `{user_email}`, `{date}`, `{time}`, and shortcode attributes in the form `{attr:name}`.

== Import and migration ==

The Tools import page accepts ScriptForge JSON exports and maps common compatible fields such as `title`, `code`, `code_type`, `location`, `tags`, `priority`, and conditions. Imported snippets are created as new ScriptForge records; the source plugin’s data is never altered.

On activation, ScriptForge optionally reads the legacy `ihaf_insert_header`, `ihaf_insert_body`, and `ihaf_insert_footer` values only when its own corresponding global-script values are empty. The legacy options are not edited or removed.

== Installation ==

1. Upload `scriptforge-snippets.zip` in **Plugins → Add New → Upload Plugin**.
2. Activate **ScriptForge – Headers, Footers & Snippets**.
3. Open **Code Snippets** from the WordPress sidebar, or open **Settings → Header & Footer** after enabling simple mode.
4. Add a template or create a custom snippet, review it, then activate it when ready.

== Uninstall behavior ==

Data remains in WordPress by default if the plugin is deleted. To permanently remove ScriptForge data during uninstallation, first enable **Settings → General Settings → Delete All Data on Uninstall**.

== Changelog ==

= 1.0.0 =
* Initial independently written ScriptForge release.
* Added global scripts, code snippets, targeting, virtual files, library, generator tools, pixels, tools, diagnostics, backups, and live CSS preview.
