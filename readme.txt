=== Damgora – PDF Version Check with QR Code ===
Contributors: lsyavuz
Tags: pdf, qr code, document version, document control, price list
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Puts a QR code on your PDFs. Anyone holding a copy can scan it and see whether it is still current.

== Description ==

You can replace a PDF on your site. You cannot replace the copies people already downloaded, forwarded or pinned to a wall.

Damgora gives every version of a PDF its own QR code. Scanning a copy opens a page on your site that says one of three things:

* This copy is current.
* This copy is out of date, with a link to the current version and what changed.
* This document has been withdrawn.

= What you can do =

* Upload a PDF and have the QR code placed for you, in a corner or in a strip that covers nothing.
* Preview the result before publishing.
* Place the QR code in your own design instead, for example when the PDF must be signed.
* Share one permanent link, or the `[damgora id="1"]` shortcode, that always opens the current version.
* Go back to an earlier version, or withdraw a document.
* See how often current and old copies are scanned.

= Privacy =

Damgora does not contact any external service. Scans only add one to a counter. No IP address, cookie or device detail is stored by this plugin.

= Limits =

* PDFs that are signed, password-protected or contain fillable fields are not stamped, because that would damage them. You can place the QR code yourself.
* Stamped PDFs keep their pages and web links. Bookmarks, layers and accessibility tags are not carried over.
* Copies handed out before you started using the plugin have no QR code.

== Frequently Asked Questions ==

= What happens to printed codes if I change my permalinks? =

Nothing. The codes do not depend on the permalink setting.

= What if I move to another domain? =

Redirect the old domain to the new one and keep the part after the question mark. Printed codes then keep working.

= What if I remove the plugin? =

Documents are kept unless you choose otherwise in the settings, so reinstalling brings the codes back.

= I use nginx. Are drafts private? =

Files are stored in the uploads folder under long random names. Apache also blocks direct access. On nginx, add a rule that denies `/wp-content/uploads/damgora/`.

== Screenshots ==

1. What people see after scanning an old copy and a current copy.
2. Check where the QR code goes before you publish.
3. All documents, with scans of current and old copies.
4. One document: the permanent link, a new version and the version history.
5. Settings, with a live sample of the stamp.

== Changelog ==

= 1.0.1 =
* Uploads go through the WordPress upload handler.
* Translations are delivered by WordPress.org.

= 1.0.0 =
* First release.
