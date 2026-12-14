=== WeRo Core ===
Contributors: wero
Tags: blocks, custom post types, acf, seo, abilities
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.3.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Content structure, fields, blocks, settings and SEO for the WeRo website, independent of the theme.

== Description ==

WeRo Core holds everything that must survive a theme change:

* Projects are regular posts in the "Progetto" category; the three Worlds are its subcategories (since 0.3.0).
* Custom post types (Report, Partner, Person).
* Advanced Custom Fields (free version) field groups stored as JSON in the acf-json folder.
* 14 dynamic blocks: video hero, project sphere, report timeline, partner logos, player, chapters and more.
* "Worlds" and "Voices" block styles for Home sections built with core blocks.
* Settings › WeRo page: organization data, global colors and font, animations, partner form.
* Block Bindings sources wero/site and wero/field.
* Yoast SEO schema extensions: Organization, VideoObject, PodcastEpisode.
* Read-only REST routes (wero/v1) and four Abilities API abilities for AI agents.

Advanced Custom Fields is needed to edit the fields. Yoast SEO, Contact Form 7, Site Mailer, Cookie Consent and Image Optimizer are used by the site but are not required for the plugin to run.

== Installation ==

1. Upload the wero-core folder to wp-content/plugins.
2. Activate the plugin.
3. Open Settings › WeRo and review the data.

== Changelog ==

= 0.3.6 =
* Merges the two lines of development that started from 0.3.3: everything in the 0.3.5 installed on the site (projects root category found by ID, "Nascondi il riassunto" switch) plus the projects sphere click from the repository 0.3.4.

= 0.3.5 =
* The projects root category is found by its ID (saved on first use), so renaming it or changing its slug in Posts › Categories no longer breaks the projects archive, the sphere, the "Tutti i progetti" button and the MCP abilities. Old /category/progetto/ addresses redirect (301) to the new one.

= 0.3.4 (site) =
* Posts: new "Nascondi il riassunto sotto il titolo" switch (field nascondi_riassunto) hides the excerpt under the title on that post only.

= 0.3.4 (repository) =
* Projects sphere: the card in front opens its project on click (desktop) or tap (mobile); Ctrl/Cmd-click opens it in a new tab; Enter opens the current project. Clicking another card still brings it to the front; dragging and swiping never open a project.

= 0.3.3 =
* Logo row block 0.2.0: show all partners, only Business, only Ricerca or only hand-picked partners (in the chosen order); optional founders; optional filter buttons (Tutti / Business / Ricerca) for visitors; legend shows only the types present. Existing blocks keep working as before.

= 0.3.2 =
* Projects archive: the world filters also appear when the archive template has no filters group (theme not updated or template edited in the Site Editor).

= 0.3.1 =
* Project short description: limit raised from 220 to 400 characters.
* Projects archive: filter buttons by world (group with class wero-project-filters in the template).

= 0.3.0 =
* Projects become regular posts in the "Progetto" category; the Worlds become its subcategories (reports use the same categories). Migration with the wero/migrate-projects ability (dry run by default), 301 redirects from the old /progetti/ addresses.
* New abilities for editors: wero/read-project, wero/update-project.

= 0.2.1 =
* Compatibility with older browsers: block scripts compiled for Safari 12+ / Chrome 70+, logo row measured in pixels (no container units) and white logos without canvas filters (Safari), aspect-ratio fallbacks for the video player and cards.

= 0.2.0 =
* Report download page: Contact Form 7 form with automatic list of downloadable reports, PDF links on the page and by email, notification to the site owner.
* Report timeline buttons lead to the download page with the report preselected.
* Home "Voices" section removed (now video projects): group style, REST route and schema removed.

= 0.1.0 =
* First release.
