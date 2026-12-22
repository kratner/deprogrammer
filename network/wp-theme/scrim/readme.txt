=== Scrim ===
Contributors: Four Ounces
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.6
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

== Description ==

Scrim is a video network theme: a wall of channels and highlighted videos with a full-width
hero, and timed overlay panes ("scrims") that sit over the picture.

It works with the Scrim engine plugin (Channel Network), which adds the video wall, the
suggestions queue and its admin approvals, Scrim Studio, WP-CLI (`wp scrim ...`) and the MCP
abilities. Keeping those in a plugin means your channels, videos and overlays survive a
theme switch.

Brand it from Appearance > Editor > Styles: your logo, colors and fonts, or start from a
style preset. The first preset is Deprogrammer (deprogrammer.org).

The header and footer show your site logo (or the site name when there is no logo). The
footer carries a "Made with Scrim · A Four Ounces project" credit; turn it off in the
engine's settings (Footer credit) or remove it in the Site Editor.

Ready for translation: text domain `scrim`, template in `languages/scrim.pot`.

== Changelog ==

= 0.4.6 =
* Title card preview in the editor: while a post's title card is on, the editor shows the card above
  the title as it will look on the page (kicker, large title, accent words, line under it), updating
  as you type. The title itself is still edited as plain text below it. The Title card panel now
  lists the small line and the large title separately, so the colon split is easy to see.

= 0.4.5 =
* Title card: a post or page can show its title as a large card in real type, in place of the plain
  title and the featured image. Turn it on in Post settings → Title card. Text before a colon in the
  title becomes the small line above it, chosen words can take the accent color, and the line under
  the title comes from the card's own field or the post's excerpt. The card holds the page's one
  heading, so screen readers and search engines read the whole title once; the featured image is
  still used in lists and when the post is shared.
* New theme font, Big Shoulders Display (bold, condensed), served from the theme.

= 0.4.4 =
* Form fields in the shadcn/ui look: text boxes, menus and the message box get a soft fill, a thin
  border, rounded corners and a green ring on focus, in light and dark. Contact Form 7 forms get a
  matching green button, red borders with a short note under a field that needs fixing, and a boxed
  message after sending.

= 0.4.3 =
* New Cover block style, "Fixed backdrop": the cover's picture stays put behind the whole page and
  the text scrolls over it. The page's text after the cover sits in a left column on a shade that
  follows light and dark; portrait screens shade the full width. For deprogrammer.org's home page.

= 0.4.2 =
* New pattern: Full-screen intro. A picture that fills the screen under the top bar
  (the page's featured image), with a headline, a line of text and two buttons.

= 0.4.1 =
* The footer shows the site's logo above its links, as large as the old footer's.

= 0.4.0 =
* The whole site takes the video wall's look: Inter (bundled), the wall's light and
  dark colors, its rounded buttons and chips, and its light/dark toggle (the same
  saved choice as the wall's, so the two always match).
* New header: logo, the page's section ("/ Data"), the site's menu and the
  light/dark toggle. Submenus open as dropdowns. On phones the menu folds into a
  button and the logo becomes the small mark.
* Menus: pick a Navigation menu on the Site menu and Footer blocks in the Site
  Editor. Left on Automatic, they keep the menus the previous theme's header and
  footer used, so switching to Scrim keeps the site's menus.
* The section is where the page sits in the menu; posts belong to the page that
  lists them. The video wall and the data pages share the same menu and section.
* New footer: site name, the footer's links (Privacy and Support when there are
  none), and the Scrim credit.
* Blog lists show excerpts; posts keep the text column for the byline and the
  previous/next links. A post with no author shows only its categories.
* Sites that saved the old 0.3 Deprogrammer styles move to the new ones once;
  the old styles are kept in the option scrim_styles_before_040.
* The brand lives in one place each: colors in Appearance → Editor → Styles → Colors
  (Accent; Accent (dark mode) for dark pages and the panels over videos), the video
  wall's page, name and logos in the Scrim plugin's Settings → Wall. Appearance →
  Customize → Brand is gone; its values move there once (the old ones are kept in
  the option scrim_brand_before_040).

= 0.3.1 =
* Brand logos can be SVG files (WordPress keeps no image sizes for them, so the
  file's own address is used).

= 0.3.0 =
* Appearance → Customize → Brand: the video wall's name, accent colors (light mode;
  dark mode and overlays) and logo (light, dark, small mark). Defaults keep the
  Deprogrammer greens. Colors saved inside panes keep their own values.

= 0.2.0 =
* The engine is now its own plugin, Scrim (split out of Channel Network). The notice
  for it has a one-click Activate link when the plugin is installed.

= 0.1.0 =
* First version, started from Twenty Twenty-Five 1.5: renamed, the sample patterns and
  their images removed, Deprogrammer style preset, logo header and credit footer, engine
  plugin notice, translation loading.

== Copyright ==

Scrim WordPress Theme, (C) 2026 Four Ounces.
Based on Twenty Twenty-Five WordPress Theme, (C) 2024-2026 WordPress.org and contributors.
Scrim is distributed under the terms of the GNU GPL.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

This theme incorporates code from:

Twenty Twenty-Four WordPress Theme, (C) 2023 WordPress.org
License: GPLv2 or later. License URI: http://www.gnu.org/licenses/gpl-2.0.html


This theme bundles the following third-party resources:

=== Fonts ===
.ttf files downloaded from fonts.google.com have been converted to .woff2 using
https://github.com/google/woff2


Fira Code Font
Copyright (c) 2014, The Fira Code Project Authors
License: SIL Open Font License, 1.1, https://opensource.org/licenses/OFL-1.1
Reference: https://github.com/tonsky/FiraCode
Source: https://fonts.google.com/specimen/Fira+Code

Inter Font
Copyright (c) 2016 The Inter Project Authors
License: SIL Open Font License, 1.1, https://opensource.org/licenses/OFL-1.1
Reference: https://github.com/rsms/inter
Source: the @fontsource-variable/inter package (latin and latin-ext subsets, variable weight)

Big Shoulders Display Font
Copyright 2019 The Big Shoulders Project Authors
License: SIL Open Font License, 1.1, https://opensource.org/licenses/OFL-1.1
Reference: https://github.com/xotypeco/big_shoulders
Source: https://fonts.google.com/specimen/Big+Shoulders+Display (latin and latin-ext subsets, weight 800)

=== Images ===

Northern Buttercups.
Free public domain CC0 image.
northern-buttercups-flowers.webp
https://www.rawpixel.com/image/8802603

License: CC0 https://creativecommons.org/publicdomain/zero/1.0/
Small totara tree on ridge above Long Point, Porirua Harbour, by Leslie Adkin.
Free public domain CC0 image.
404-image.webp
https://www.rawpixel.com/image/13029755

Old gray paris map.
Free public domain CC0 image.
location.webp
https://www.rawpixel.com/image/6033837

Delphinium (Larkspur).
Free public domain CC0 image.
delphinium-flowers.webp
https://www.rawpixel.com/image/2224378

Campanula Alliariifolia (Cornish Bellflower).
Free public domain CC0 image.
campanula-alliariifolia-flower.webp
https://www.rawpixel.com/image/2222755

Centaurea Ruthenica(Star Thristle).
Free public domain CC0 image.
star-thristle-flower.webp
https://www.rawpixel.com/image/2211732

Botany flowers.
Free public domain CC0 image.
botany-flowers.webp
botany-flowers-closeup.webp
https://www.rawpixel.com/image/8812207

Person typing on a typewriter.
Free public domain CC0 image.
typewriter.webp
https://www.rawpixel.com/image/12240004/photo-image-face-person-technology

Woman wearing a traditional nurse's cap, photographed from behind.
nurse.webp
Free public domain CC0 image.
https://www.rawpixel.com/image/8782633/photo-image-person-white

Woman splashing water, at Lake George.
woman-splashing-water.webp
Free public domain CC0 image.
https://www.rawpixel.com/image/9758986/photo-image-people-art-vintage

Man in hat, standing in front of a building.
man-in-hat.webp
Free public domain CC0 image.
https://www.slam.org/collection/objects/62642/

African Woman by Pascal Sébah and Jean Pascal Sébah
Free public domain CC0 image.
agenda-img-4.webp
https://www.rawpixel.com/image/14263497

Two Girls, Mill Workers by Lewis W Hine.
Free public domain CC0 image.
link-in-bio-background.webp
https://www.rawpixel.com/image/14265869

Cliff Palace, Mesa Verde National Park, Colorado (vertical orientation)
Free public domain CC0 image.
poster-image-background.webp
ruins-image.webp
https://www.rawpixel.com/image/8802835

Flower meadow in Llano, Texas.
Free public domain CC0 image.
coming-soon-bg-image.webp
flower-meadow-square.webp
services-subscriber-photo.webp
https://www.rawpixel.com/image/8800058

Hibiscus flower.
Free public domain CC0 image.
grid-flower-1.webp
red-hibiscus-closeup.webp
https://www.rawpixel.com/image/8799471

Phacelia tanacetifolia (Lacy Phacelia) enlarged 4 times from Urformen der Kunst (1928) by Karl Blossfeldt.
Free public domain CC0 image.
grid-flower-2.webp
https://www.rawpixel.com/image/2222743

At Hawaiian Greenhouse, Inc, near Pahoa, anthuriums grow under a sun screen.
Free public domain CC0 image.
category-anthuriums.webp
https://www.rawpixel.com/image/8799473

Sunflower
Free public domain CC0 image.
category-sunflowers.webp
https://www.rawpixel.com/image/8799614

Detail of cactus "Saguaros, Saguro National Monument," Arizona. Photographer: Adams, Ansel, 1902-1984
Free public domain CC0 image.
category-cactus.webp
https://www.rawpixel.com/image/8799351

Vash Gon - Jicarilla by Edward S Curtis.
Free public domain CC0 image.
vash-gon-square.webp
https://www.rawpixel.com/image/14262822

One of the 40 Or More Species of Coral at John Pennekamp Coral Reef State Park, a Few Miles Off Key Largo.
Free public domain CC0 image.
coral-square.webp
https://www.rawpixel.com/image/8799931

Parthenon op de Akropolis in Athene (westzijde) (c. 1880 - c. 1890) by Rhomaides Frères.
Free public domain CC0 image.
parthenon-square.webp
https://www.rawpixel.com/image/13759051

Near East Dallas Creek, 05/1972. Photographer: Norton, Boyd.
Free public domain CC0 image.
dallas-creek-square.webp
https://www.rawpixel.com/image/8802688

Marshland birds at the Lake Havasu National Wildlife Refuge.
Free public domain CC0 image.
marshland-birds-square.webp
https://www.rawpixel.com/image/8799403

Photograph - New York [Portrait - Washington Square] by Paul Strand.
Free public domain CC0 image.
hero-podcast.webp
https://www.rawpixel.com/image/14264288

Evening Breeze by Asahachi Kono.
Free public domain CC0 image.
link-in-bio-image
https://www.rawpixel.com/image/14262995

Bust by Mathew brady.
Free public domain CC0 image.
book-image-landing.webp
book-image.webp
https://www.rawpixel.com/image/8799536
Book template by Beatriz Fialho, public domain.

Flora of Akaka Falls State Park.
Free public domain CC0 image.
akaka-falls-state-park-flora.webp
https://www.rawpixel.com/image/8802845

Closeup of plantlife in the Malibu Canyon area of the Santa Monica Mountains.
Free public domain CC0 image.
malibu-plantlife.webp
https://www.rawpixel.com/image/8799918
