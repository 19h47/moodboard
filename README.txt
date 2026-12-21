=== Moodboard ===

Contributors: 19h47
Donate link: https://www.19h47.fr
Tags: moodboard, media, collections, images, curation
Requires at least: 7.1
Tested up to: 7.1
Stable tag: 0.11.0
Requires PHP: 8.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Collect images, files and texts in channels, as a moodboard, from a private app.

== Description ==

Moodboard gathers images, files, texts and links in channels, in a clean grid, on your own site: each curator has a moodboard of their own, in a private app.

= Features =

* **Blocks** – An image or another file of the media library, a text, or a link, a page or a video of the web, with its title, its description, who made it, such as an artist or a photographer, and its source, the URL it comes from; an image, that of a link too, has its alternative text, what it shows, which a search finds. Who made an image is the credit its file holds, who made a link the author its provider gives, until written otherwise. A video plays in its page.
* **Notes** – Notes on a block, for oneself, the notes of WordPress, which only its curator reads.
* **Presenting** – The blocks of a channel one at a time, over the whole screen, on black: by the arrows, a swipe, or on their own.
* **Channels** – The collections of a moodboard. A block is in as many channels as one likes, or in none, in the index, and a channel under another, as deep as one likes. A channel added while connecting a block opens its form, to choose where it goes.
* **Order** – The blocks of a channel in the order one gives them: its cards dragged to their place, or moved with the keys, a handle picking one up, the arrow keys moving it, Space putting it down; or the blocks selected put first or last. A block added since comes first. A block in several channels has a place in each; the index keeps the latest first.
* **The app** – Under **Media > Moodboard**, full screen, the images first: the index, every channel and every block, a page for each channel, its sub-channels and its blocks, and a page for each block: its image as large as the screen, beside it what it is, what changes it, its channels and its notes, its neighbours a key or a swipe away. An image shows its title once written, never the name of its file. A channel shows its latest images. The cards come in four sizes, the largest two a row, kept on the device. It installs on the home screen of a phone.
* **Adding** – Files dropped anywhere on the page or pasted, such as a screenshot, or a link dragged from another page, into the channel shown or the index, each showing at once as it uploads; with +, files picked, a text written, or a URL: an image WordPress downloads, or a link, its title and its image those of its page.
* **Similar** – On the page of a block, the blocks like it: those that say the same, by their words and their synonyms, the rarest the most, those of its channels, the smallest the most, those of who made it, and those of the same colors. Its page shows the colors of its image, the most of it first, a dot and a hex code each, a link to the blocks of that color.
* **Searching** – The index or a channel, by the words of their blocks and the names of their channels, or their synonyms, in French or in English, a word typed wrong taken for the closest one, and by the colors of their images, a hex code such as #848589, which a color of the page of a block searches; / unfolds the search.
* **Sharing** – From the share sheet of a phone: on Android, or in Chrome, once the app is installed, and on an iPhone with a shortcut. Shared from an iPhone, an image, a link or a text is added at once, without opening the app; shared from Android or Chrome, it opens the + of the app, written in it, to add with a tap.
* **Selecting** – Several blocks at once, to connect them to channels, put them first or last in the channel shown, take them out of it, or delete them: Shift ticks the blocks between two, Control or Command and A every one.
* **Deleting** – A block deleted, or the blocks selected, leave at once: Undo, or Control or Command and Z, brings them back a moment before they are deleted.
* **Curators** – The role **Curator** gives a moodboard of one's own: a curator sees and changes their own channels and blocks only, and writes as a contributor of WordPress does. The administrators curate their own too.
* **Translatable** – French translation included.

= Technical =

* A block is a media, `attachment`, marked by the meta `moodboard_block`, a text, the `moodboard_text` post type, or a link, the `moodboard_link` post type, both always private. A link has its URL as its source, the image of its page as its featured image, `moodboard_image` with its sizes, and its player, `moodboard_embed`, the one core embeds. A link added by its URL alone, `POST wp/v2/moodboard-links` with its source and no title, takes its title and its image from what core gives of its URL: its oEmbed, and the preview of its page for what its oEmbed leaves out, such as the image of a post of Tumblr, at its largest size; a URL of an image is its own image. The notes are the comments of the type note of core. A channel is a term of the hierarchical `moodboard_channel` taxonomy over both, its curator in the term meta `moodboard_author`. The source of a block is the meta `moodboard_source`, who made it the meta `moodboard_by`, which a search of the REST API finds too, as the alternative text of an image: each word of a search, or one of its synonyms, in any of them. A word in no block of the curator, and of no synonym, is taken for the closest word of their blocks, which the header `X-Moodboard-Search` of the response says.
* `GET wp/v2/media?moodboard_block=1` lists the media of the current user that are blocks, in a channel or none.
* A channel of the REST API has `moodboard_covers`, its latest images and those of its sub-channels, four at most, computed, and in its `meta` the order of its blocks, `moodboard_order`, their post IDs, which its curator writes: a block not in it comes first, the latest first.
* The app reads and writes through the REST API of WordPress: `wp/v2/media`, `wp/v2/moodboard-texts` and `wp/v2/moodboard-channels`. An image comes from its URL through `POST wp/v2/media` with `url`, as core sideloads it; the plugin gives it the channels and the source of the request.
* The manifest of the app declares a share target, `upload.php` with `moodboard-title`, `moodboard-text` and `moodboard-url`, which the plugin sends on to the app: a browser opens the target without the arguments of its URL. The app shows what is shared in its +, then takes it out of its URL: a link alone adds nothing.
* Each curator's moodboard is their own in the app and the REST API; the files of the media library stay reachable by their URL, as any media of WordPress.

== Installation ==

1. Download `moodboard.zip` from the latest release on GitHub.
2. In **Plugins > Add New > Upload Plugin**, upload it, then activate it.
3. Give the role **Curator** to the people who curate a moodboard, or curate as an administrator.
4. Open **Media > Moodboard**, and add a channel.

== Frequently Asked Questions ==

= Which URLs does an image come from? =

The URL of an image file, whose path ends with its extension, such as `.jpg`: WordPress downloads it, refusing a local address. Any other URL is a link, a page or a video, its title and its image those of its page; for an image without an extension in its URL, download it, then drop it in the channel.

= How do I share to my moodboard from an iPhone? =

iOS lets no web app into its share sheet: a shortcut takes its place, `Moodboard.shortcut`, attached to each release. The site must be served over HTTPS.

1. In **Users > Profile > Application Passwords**, add one, named after the iPhone, and copy it.
2. Open `Moodboard.shortcut` on the iPhone, or on a Mac whose shortcuts go to it, and add it: it asks for the address of the site, your login and the application password.
3. In the share sheet of Photos, Safari or another app, choose **Moodboard**. What is shared is added to the index without opening the app, as a notification says: an image, else a link, which WordPress names and illustrates, else a text. An image shared with the link of its post, as Tumblr shares one, is added alone. If WordPress refuses it, an alert says why.

The application password stays in the shortcut once added, never in its file: revoke it from the profile if the iPhone is lost.

= What happens to the blocks of a deleted channel? =

Its sub-channels go to its parent, as do the blocks in no other channel. Without a parent, they stay in the index, as every block.

== Changelog ==

= 0.11.0 =

* A color of the page of a block links to the blocks of that color: a search finds the blocks whose image has a color, by its hex code, such as #848589, a link by the image of its page, beside the words searched, in the index or in a channel.

= 0.10.0 =

* The page of a block shows the colors of its image, a link those of the image of its page, the most of it first, a dot and a hex code each, beside its dimensions: the REST API gives them to the media and the links, `moodboard_colors`.

= 0.9.0 =

* The page of a block has a tab of the blocks like it, Similar: by what they say, their words and their synonyms, the rarest the most, by their channels, the smallest the most, by who made them, and by the colors of their images, read as an image is added, and the first time they are asked for of an image added before.

= 0.8.1 =

* Fixed: a link to a post of Tumblr leaves the account it is on out of its title, which who made it says, and a post without a caption, whose page says only when it was posted, its tags or the blog it is reblogged from, is named after its URL, which the app does not show.

= 0.8.0 =

* A link has the alternative text of its image, what it shows, written in its form as that of an image: its image says it, and a search finds the link by it.

= 0.7.0 =

* A search finds a block by the synonyms of its words too, in French or in English: brun finds marron, leather finds cuir. A word finds the kinds of what it says, such as the shades of a color, marron finds chocolat, but not the other way round; a word in the plural finds its singular, and a word excluded excludes its synonyms.
* Changed: a word of synonyms in no block is no longer taken for the closest word of the blocks: its synonyms are searched.

= 0.6.1 =

* Fixed: the ring of the focus of the search is whole, drawn inside its field, rather than cut by the header above it.
* Code only: the styles of the app come from the revision 9b5ba0d of their base, whose field of one line takes a select.

= 0.6.0 =

* A channel of links shows the images of their pages on its card, as one of media.
* The image of a link goes from its card to its page, and back, as the one of a media.
* A video plays to its end while the blocks play, rather than for five seconds.
* Fixed: the library of WordPress, its grid, its list and its modal, leaves out the blocks of other curators and the images of their links, which only the REST API left out.
* Fixed: the image of a link is deleted with it, rather than left in the library, readable by anyone.
* Fixed: the image of a link is no larger than a file uploaded may be.
* Fixed: a link keeps the backslashes of its title.
* Fixed: an image imported from its URL takes who made it from its file, as one uploaded.
* Fixed: a curator names a channel as one of theirs renamed since.
* Fixed: the channels of a curator deleted go with their blocks, to the user who takes them or with them.
* Fixed: the lists load again once the session of the app has expired, rather than failing until the page reloads.
* Fixed: a block deleted is deleted once the app goes to the background, rather than lost on an iPhone.
* Fixed: a search typed cancels the one before, and a block added during a search no longer leaves the grid loading.
* Fixed: a block deleted from its page goes back to the channel it was opened from.
* Fixed: the notice is said by screen readers, the focus stays in the grid once blocks are selected, arranged or a note deleted, reduced motion stops the transitions, and the bar of the selection no longer hides the last row.
* Fixed: the form that adds keeps its text when adding fails.
* Fixed: a search of the library corrects its words for the blocks only, rather than for any media.

= 0.5.1 =

* Fixed: a link with an image no longer shows the name of its site behind it, which showed beside an image taller than wide.

= 0.5.0 =

* A block deleted, or the blocks selected, leave at once: Undo, or Control or Command and Z, brings them back a moment before they are deleted, rather than a confirmation asked first.
* A channel is searched as the index is, its blocks and its sub-channels by name, its search in its URL; / unfolds the search, which Escape folds once empty.
* A file added shows at once, first in the grid, until its block takes its place.
* Shift ticks the blocks between the one ticked last and another, Control or Command and A every block of the grid.
* The images of the blocks before and after the one shown, on its page and in the presentation, load before they open.
* Fixed: a channel and a block are read by their curator only in the REST API, by their ID or in the list of the media: another user, or a visitor, read them no more.
* Fixed: a link keeps its player once it is saved, or once the grid loads again.
* Fixed: a video no longer shown stops, on the page of a block and once the presentation closes.
* Fixed: the cards of the grid stay as they are while their block does, and the focus comes back to the card a block was opened from.
* Fixed: a change of the blocks selected that fails leaves the grid as the server has it.
* Fixed: a link to a post of Tumblr shows the image of its page, rather than a player that was only a link.
* Fixed: the login says an error, a success and caps lock in their colors.
* Changed: the app asks the server for less: a list shown again, the changes made together, the pages of a list, the covers of a channel, the image of a link and the words of a search.
* Changed: an error says what went wrong, rather than nothing.
* Code only: a link gives the image of its page in the REST field moodboard_image, rather than embedded, and its player, moodboard_embed, is a frame only, empty for an embed a provider draws by a script.

= 0.4.0 =

* A search finds each of its words in the alternative text of an image too, in any order, a word in the title and another in the alternative text; a word excluded, -tramway, leaves out the images whose alternative text says it.
* A word typed wrong, in no block, is taken for the closest word of one's blocks, a letter or two apart: betno searches béton, which the notice says. A word a block has, even in part or without its accents, and a word of fewer than four letters stay as typed; the words of the blocks of another curator are never one.

= 0.3.1 =

* Fixed: the image of a link is whole in its card, as the one of a media, rather than cut to its square: the images of Tumblr, most of them higher than wide, lost their top and their bottom.

= 0.3.0 =

* A presentation ended on another block leaves it under it: opened from the page of a block, the page of the block it ended on, in place, so that Back goes to the channel; opened from a grid, its card, brought into view.
* The place and the name of the block presented come in scrambled, their letters settling from the first to the last, as assistive technologies read them as they are; nothing moves for whom asks for less motion.
* Changed: the bar of the presentation is in the monospace of the app.

= 0.2.2 =

* Fixed: a link to Instagram, whose page shows the server its login, takes nothing of it: neither the title "Instagram" nor its logo, whose many sizes timed the host out before WordPress answered.
* Fixed: the shortcut of the iPhone says what the server answered when it is no answer of WordPress, such as an error of the host, rather than failing to read it.

= 0.2.1 =

* Changed: the banner of the plugin, in its details, takes the dark of its icon, #1a1a1a, rather than black.

= 0.2.0 =

* The blocks of a channel in the order one gives them: with the control of the order, its cards are dragged to their place, or moved with the keys, their handle picking one up, the arrow keys moving it, Space putting it down, Escape putting it back; the blocks selected go first or last. A block added since comes first.

= 0.1.9 =

* Changed: the description of the plugin says what it gathers, images, files, texts and links, for any use.

= 0.1.8 =

* Fixed: Moodboard is installed beside Library, as another app of the same admin: its scope is the Media page, where it is, rather than the whole admin, which took the page of Library for its own.

= 0.1.7 =

* Fixed: channels ticked one after the other in Connect are all kept, each change waiting for the one before, which only the last one was.
* Changed: a channel added from Connect opens its form, its name typed, to choose the channel it goes under and write its description; the block, or the blocks selected, go in it.

= 0.1.6 =

* Fixed: a link to a post of Tumblr takes its title and its image, at its original size, which its oEmbed does not give; a link to an image, as Pinterest shares one, takes it as its image.

= 0.1.5 =

* Changed: the header stays at the top of the screen, its tools at hand, as the grid scrolls under it; the image of a block stays under it, and what the keyboard reaches never goes under it.

= 0.1.4 =

* Who made a block, such as an artist, a photographer or an account, beside its page and in its form: an image takes the credit its file holds, a link the author its provider gives, until written otherwise; the search finds a block by it.

= 0.1.3 =

* Changed: blocks added take their place first in the grid at once, without loading it again: the cards shown stay as they are.
* Changed: after a change, such as a block deleted, the grid shows what it holds while it loads again, a card changing only if its block does.

= 0.1.2 =

* Changed: the page of a block, as Are.na has it: its image as large as the screen, never larger than it is, and beside it, on a wide screen, its details, Connect, a menu of its actions, and its channels and its notes, a tab each.
* Fixed: the image of a block shows at its size, rather than at the one of a thumbnail.
* Changed: files dropped or pasted say they are being added at once, until they are, in a notice that shows over any image.

= 0.1.1 =

* Fixed: the shortcut of the iPhone sends the image shared, and an image file only, never a page or a text drawn as one; it shows in the share sheet of any app, such as Tumblr, and says when WordPress refuses what it sends.
* Changed: the shortcut adds a link or a text itself, without opening the app.
* Changed: WordPress describes a link added by its URL alone, its title and its image from its oEmbed or its page, for the app and the shortcut alike; an image whose URL has no extension is taken too.
* Fixed: deleting a block from its page no longer says its ID is invalid.
* Fixed: deleting a link asks to delete a link, not a text.

= 0.1.0 =

* The index, the channels and their sub-channels, the blocks: media and texts, in several channels.
* The app, under Media > Moodboard: the grid, the page of a block, adding files, a text or the URL of an image, connecting a block to channels.
* Files dropped anywhere on the page or pasted go into the channel shown, or the index, where a block lives without a channel.
* Links and videos, notes on a block, and the blocks presented over the whole screen.
* Sharing to the app: the share target of its manifest, and a shortcut for the iPhone, attached to the release.
* The icons of the app, the bookmark of Material Symbols, as those of the other apps of the author: grey on white or on dark, as the theme, and dark on the home screen.
* A light or dark theme chosen over the system one, kept on the device.
* The images first: a header on one line, the titles written only, the image of a block as large as the screen, the latest images of a channel on its card, four sizes of cards, and the blocks selected together.
* The role Curator.
