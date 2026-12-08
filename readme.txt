=== FixLabs Internal Links ===
Contributors: fixlabs
Tags: internal links, orphan posts, link building, seo, related posts
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find orphan posts and add smart internal links in one click. Uses your Yoast or Rank Math focus keywords. No AI, no API.

== Description ==

Internal links help Google find your posts and help readers stay longer. But adding them by hand takes hours, and many posts end up with no links pointing to them at all. These are called orphan posts.

FixLabs Internal Links shows every post's links, finds the orphans, and shows you the exact sentences in your other posts where a link fits. Click "Add link" and it is done. Click "Undo" and it is gone again.

= Features =

* **Link report:** links in and links out for every post, with a status: Orphan, Weak or Good.
* **Orphan list:** posts with no links pointing to them, first in the list.
* **Find links:** for any post, see up to 10 sentences in other posts that mention its topic, with the words to link highlighted.
* **One-click links:** "Add link" turns those words into a link. Your post is saved as a normal revision.
* **Related reading:** when no post mentions an orphan, add a short "Read also:" line to posts on the closest topics, in one click.
* **Undo any time:** every added link is listed under "Links added", with a "Remove link" button.
* **Editor box:** while editing a post, see which other posts it mentions and copy their links.
* **Uses your SEO plugin:** reads focus keywords from Yoast SEO and Rank Math.
* **Your own words:** search for any phrase when the title is not enough.
* **Safe edits:** never touches headings, existing links, captions, buttons, code, shortcodes or blocks it cannot edit safely.
* **Keeps your dates:** adding a link does not change the post's "last updated" date (you can turn this off).
* **No AI, no account, no API.** Everything runs inside WordPress. Nothing is sent anywhere.

= How it finds links =

The plugin builds the link text from each post's focus keyword and the subject of its title. For "Who Is Jean Taynton? The Untold Story..." it looks for "Jean Taynton". For "Best Flea Markets in Denver 2025" it looks for "Flea Markets in Denver" and "flea market in Denver". It then finds those words as plain text in your other posts and ranks the matches by how close the two posts' topics are.

== Installation ==

1. Install and activate the plugin.
2. Open **Internal Links** in the admin menu. The plugin reads your posts once (keep the page open; nothing is changed).
3. Open the **Orphans** tab and click **Find links** on a post.
4. Click **Add link** on the sentences you like.

== Frequently Asked Questions ==

= Does it change my posts? =

Only when you click "Add link". It wraps the highlighted words in a normal link and saves the post. Nothing else in the post changes.

= Can I remove a link it added? =

Yes. Click "Undo" right away, or open the "Links added" tab later and click "Remove link". You can also restore an older revision of the post.

= What happens if I delete the plugin? =

Its settings and data are removed. Links you added stay in your posts, because they are normal links.

= Does it work with page builders? =

Posts built with Elementor, Divi, Beaver Builder or WPBakery are counted in the report, but the plugin does not add links inside them. Add those links in your builder.

= Who can use it? =

Editors and administrators can open the link report and add links. A link is only added to posts the user is allowed to edit.

= Does it work with the block editor and the classic editor? =

Yes. In the block editor it only adds links inside paragraph and list blocks.

= Does it slow down my site? =

No. Nothing runs for visitors. The index updates only when you save a post.

== Screenshots ==

1. Link report with orphan, weak and good posts.
2. Find links: sentences in other posts with the words to link highlighted.
3. Links added, with one-click removal.
4. Editor box with posts this post mentions.
5. Settings.

== Changelog ==

= 1.0.0 =
* First release.
