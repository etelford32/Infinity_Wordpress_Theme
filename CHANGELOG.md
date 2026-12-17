# Changelog

Versions map to the `Version:` header in `style.css`. Dates are omitted;
entries are in release order, newest first.

## 3.31.0

- **Writing-first homepage** (`front-page.php`): your name and a one-line
  intro (Customizer → Homepage Content → One-line intro; empty = the site
  tagline), one lead article under "Start here" (Lead article post ID,
  else the newest sticky post, else the newest), five recent posts with
  at most two per topic, the topic chips, then the three projects once as
  a compact list. The subscribe band follows from the footer. Removed
  from the homepage: the ETU hero panel, the five-post "More new
  articles" grid, the three large project cards, the Featured slot (now
  the lead), the five category bands, the ETU / Parker's Physics /
  Landscaping bands and the tag globe. The large neon wordmark is off by
  default (Show the large wordmark brings it back).
- **One topic per post** (`inc/topics.php`): Games, Space & Simulations,
  Landscapes, Music, Mind & Body. A post belongs to the first of these,
  in that order, that lists one of its categories, so a landscaping post
  that also carries the old catch-all "health" category is Landscapes,
  and a game devlog filed under physics is Games. Topic pages
  (`/?cat=…&topic=<key>`, noindex) list only the posts whose primary
  topic it is. Category lists per topic are in the Customizer.
- **Fixes the mis-sorted homepage sections**: a band whose category
  slugs matched no category on the site (Travel: "travel", "blog"…; the
  site's is "traveling") ran an unfiltered query and showed the newest
  posts of any kind; Science listed "science" (the site's is
  "science-2"); and "any matching category" let broad categories like
  "health" pull in yoga and landscaping posts. The bands are gone; the
  topics above replace them.
- **End of an article** (`inc/article-projects.php`, `single.php`): the
  project card now comes after the last paragraph (Customizer →
  In-article project cards → Where the card goes; "Partway down" keeps
  the old placement). A Parker's Physics card opens the simulation the
  article itself links to (the ring-current article → the Ring Current
  simulation), before falling back to the topic match. Posts that match
  no project get no card by default (was: all three projects). After the
  article: one "Read next" from the same topic, then the subscribe form,
  then comments.
- **No sidebar wall on phones and tablets** (`assets/css/single.css`):
  below 1025px the stacked sidebar shows only the table of contents.
- README version brought up to date.

## 3.30.1

- **Simulation sessions can only be ended by whoever started them**
  (`inc/analytics-dashboard.php`): `POST .../session/start` now returns a
  `sessionToken`, and `POST .../session/{id}/end` must send it back in the
  JSON body. The token is single-use and expires after a day. Before,
  anyone could end or rewrite any session by guessing its sequential ID.
  Durations are clamped to 0–24 h.
- **Client IP is no longer spoofable, and is anonymized**:
  `infinity_get_client_ip()` reads only `REMOTE_ADDR` (it used to trust
  `CF-Connecting-IP` / `X-Forwarded-For` / `X-Real-IP`, which any request
  can set) and stores it through `wp_privacy_anonymize_ip()`.

## 3.30.0

- **Automated traffic is labelled, not counted** (`inc/ga-events.php`):
  in December 2026 about nine in ten GA sessions on elliottelford.com
  were automated Chrome (screens 1600×1600 and 1280×1200, 93% direct,
  99% Chrome). A small inline script at the top of `<head>` marks a
  browser as automated when it sets `navigator.webdriver`, calls itself
  headless, or reports one of those screen sizes
  (`infinity_automated_screens` filter). GA4 then gets
  `traffic_type=automated` on every event, so a GA4 data filter can
  exclude it (Testing mode first), and rum.js sends nothing, keeping bots
  out of the first-party Analytics pages.
- **GA rollups** (tools only): a "Traffic quality" section breaks the
  hub's sessions down by hostname, source, country, landing page,
  browser and screen size and marks suspect rows; the traffic table adds
  "Real visits" (engaged sessions); screen sizes listed in
  `tools/ga4-sites.json` (`automatedScreens`) are subtracted for a
  "Likely people" estimate; and the workflow can send a 28-day
  **monthly** rollup on demand.

## 3.28.0

- **Daily trend at the top of Analytics:** the overview now opens with a
  daily trend chart. With a Google service account key configured it
  shows all four sites — elliottelford.com, Parker's Physics, Explore the
  Universe 2175 and Telford Landscaping — one line each, switchable
  between sessions, users, pageviews and key events, with a hover listing
  every site's numbers and the total for the day. Under it, a card per
  site: sessions with change and sparkline, users, engaged rate, that
  site's key events (signups, Steam wishlists, leads, contact clicks...)
  and sessions that arrived from elliottelford.com. Without a key the
  chart shows this site's own visits and explains how to connect the
  others. The rest of the page becomes "elliottelford.com in detail".
- **All sites on the Dashboard widget:** the "Traffic & funnel" widget
  lists each site's 7-day sessions with a sparkline and change.
- **GA4 from WordPress** (`inc/analytics-network.php`): signs in as the
  same service account the emailed rollups use (Viewer on all four
  properties) and calls the GA4 Data API directly. The key is read only
  from wp-config.php (`INFINITY_GA_SERVICE_ACCOUNT`, raw JSON or base64,
  or `INFINITY_GA_SERVICE_ACCOUNT_FILE`) or the `GA_SERVICE_ACCOUNT_KEY`
  environment variable; it is never stored or shown, the token stays in
  memory, and errors keep only the HTTP status. Reports are cached for an
  hour and kept warm by an hourly WP-Cron job; a property the account
  cannot read fails alone with a clear message.
- **Tests:** `tools/analytics-network-test.php` (20 checks) signs a JWT
  with a throwaway key, runs the report against a stand-in for Google,
  covers a denied property and a rejected key, checks no secret reaches
  the page, and checks the PHP site list matches `tools/ga4-sites.json`.

## 3.27.0

- **Analytics overview:** the top-level Analytics page is rebuilt around
  traffic and conversion (`inc/analytics-overview.php`). Headline tiles
  for visits, pageviews, engaged, went deep, converted, project
  click-throughs and newsletter signups, each with a daily sparkline and
  the change against the period before; a daily traffic chart with the
  previous period dashed behind it; a four-step funnel (arrived → engaged
  → went deep → converted) showing the share that continues and drops at
  each step, with a tick where each step was last period; the same funnel
  per channel; a project funnel (block seen → clicked through) for
  Explore the Universe 2175, Parker's Physics and Telford Landscaping,
  with Steam wishlist clicks and the placements that send the clicks; a
  newsletter funnel (form seen → signed up) with list size and signups by
  form; and landing pages ranked by conversion. The older simulation and
  membership numbers move to a "Members & simulations" panel that only
  appears when there is something in it. Charts are plain SVG and CSS:
  Chart.js is no longer loaded from a CDN. 7/14/30/45-day periods.
- **Dashboard widget:** "Traffic & funnel, last 7 days" sits first on
  the WordPress Dashboard for administrators: visits with a sparkline and
  change, the funnel as bars, the channel mix, and a link to Analytics.
- **Funnel tracking:** rum.js now records when a project block comes into
  view (`seen` with `project:<key>`, once per project per page) and marks
  clicks to Steam with `:steam`. Audience aggregation adds per-session
  funnel flags (read, project clicked, wishlisted, subscribed, blocks
  seen) and reports funnel totals by channel and day, project and
  placement counts, newsletter seen/signed-up and landing-page
  conversions. The cached report is versioned so old copies are ignored.
- **Tests:** the analytics suite covers click classification, every
  funnel count, and renders the overview and the widget, with data and
  with none (66 checks).

## 3.26.0

- **Search & SEO page:** a new page under Analytics
  (`inc/analytics-seo.php`) with two parts. The health check flags
  site-wide problems (metadata provider off with no SEO plugin, search
  engines discouraged, plain permalinks, no homepage description or
  default share image) and scans every post and page for a missing written
  description, images without alt text (in the content and the featured
  image), titles over 60 characters with the site name, no share image,
  and under 300 words, plus categories with two posts or fewer and
  categories that look like the same one misspelled. Every item links
  straight to its fix (the Customizer control, the editor, or the
  category screen), and lists are ordered by the last 30 days of visits.
  The scan is cached for an hour.
- **Search Console opportunities:** with Site Kit's Search Console module
  connected, the same page reads the last 28 days (against the 28 before)
  through Site Kit's own REST datapoint, with no extra Google credentials,
  and lists pages whose click rate is well below what their position
  usually earns, queries ranking 8–20 that one push would bring onto page
  one, pages losing clicks, and searches the site appears for at position
  20+ alongside on-site searches that found nothing. Cached for six hours;
  without Site Kit the page explains how to connect it.
- **Tests:** `tools/analytics-seo-test.php` runs in the analytics CI
  workflow.

## 3.25.0

- **Audience & Journeys analytics:** a new page under Analytics answers
  where visitors come from, where they land, what they look for and read,
  and where they leave, from the existing anonymous RUM events
  (`inc/analytics-audience.php`). It opens with "What stands out": plain
  sentences about what changed against the previous period, such as a new
  source sending traffic, a landing page that loses visitors, a search
  that finds nothing, a mobile engagement gap, or a broken link that
  people keep hitting. Below that are channels and sources with
  period-on-period change, UTM campaigns, a daily chart of visits by
  channel, landing pages (bounce, onward rate, active time, most common
  next page), common three-page journeys, session depth, site-search terms
  with zero-result gaps, sections and pages by read-through (75% scrolled
  and 30+ seconds), a weekday × hour heatmap, devices, new vs returning,
  time zone and language, and 404s with their referrers. Visits are
  sessions; an engaged visit saw 2+ pages, spent 10+ active seconds, or
  took an action. The report is cached for ten minutes and streams events,
  so memory holds only a few hours of sessions at a time.
- **Richer RUM beacons:** a view now carries its channel (classified at
  ingest: search, social, AI assistants, email, paid, your sites and
  Steam, other sites, direct, or internal), UTM source, medium and
  campaign, new or returning (a yes/no localStorage flag, not an
  identifier), the browser's time zone and language, and the page type and
  section. Views and exits are tagged with page type and section. Site
  searches are recorded as `search` events with their result count, from
  quick search once a query is settled on (1.5s idle, or a result picked)
  and from the results page; email and phone-like terms are dropped.
  404s are recorded. The events table moves to schema v3 (new columns
  only; existing rows are kept, and their channel is inferred from the
  referrer).
- **Tests:** `tools/analytics-audience-test.php` exercises the table
  upgrade, channel rules, ingest cleaning, aggregation and the admin page
  against a real WordPress (`.github/workflows/analytics-tests.yml`).

## 3.24.1

- **ETU app window shows the game's site:** the Explore the Universe 2175
  window on the homepage now shows a screenshot of
  exploretheuniverse2175.com (`assets/img/previews/etu-site-preview.webp`),
  like the Parker's Physics and Telford windows. It no longer plays the
  ETU teaser video or uses the game-band image, and the ETU lettering
  overlay is gone (the screenshot has its own). A replacement can be
  uploaded under Customize → Steam Promotion → "Explore the Universe 2175
  homepage preview". The game-band image still drives the hero demo card
  and the game band.
- **App window buttons:** each window now has two full-width, equal-height
  3D "pushable" buttons (48px, easy to tap) instead of a button and an
  underlined link. A solid edge under each face gives depth, with a gloss
  on the top half. Hover lifts the face off its edge with a springy ease,
  sweeps a shine across it and makes the arrow bob; a click presses it
  flat. The primary is filled in the site's colour with a coloured glow,
  the secondary is a tinted outline. Motion is off for reduced-motion
  visitors, and label colours no longer pick up the theme's purple
  link-hover colour. All three windows line up at the
  bottom. Without the game page, the ETU window's second button is
  "Wishlist on Steam".

## 3.24.0

- **Search and click-through copy:**
  - **One real H1:** the homepage heading's text is now the plain name
    ("Elliot Telford") for search engines and screen readers. The layered
    wordmark SVG, which repeats the name seven times for its effects, is
    hidden from them and looks the same.
  - **Cleaner heading outline:** the hero demo card title is no longer a
    second "Explore the Universe 2175" section heading, and the quick-search
    dialog's "Latest"/"Topics" labels are no longer H2s.
  - **Latest row skips the hero article:** it lists the next five posts
    under "More new articles", so nothing repeats above the fold.
  - **Copy:** "Things I've built" with a one-line intro for the apps,
    "Launch a free simulation", "Get my free consultation", "All {topic}
    articles" instead of "View all", "Browse by topic", and a "Send me new
    articles" subscribe button (`subscribe.js` now restores the button's
    own label after an error).
  - **`Person` structured data** on the homepage (`inc/seo-metadata.php`):
    name, job title and `sameAs` links to YouTube and the three project
    sites; the WebSite names it as publisher. Name and job title are new
    fields under Customize → SEO & Social Sharing; an empty name turns it
    off. Filters: `infinity_seo_person`, `infinity_seo_person_same_as`,
    `infinity_home_h1`.
  - The wordmark keeps reading "ElliotTelford" if the site title becomes
    "Elliot Telford".

- **Homepage, decluttered** (`front-page.php`, `assets/css/front-page.css`):
  - **Hero demo card:** the Steam widget iframe is replaced by a compact
    Explore the Universe 2175 card with the official MEGABOT art and a
    "Free demo · live now" status. It stacks three links in falling order
    of emphasis: Play the free demo (bright button showing the real
    address, `exploretheuniverse2175.com/demo`), Wishlist on Steam (the
    ETU plate) and a quiet text link to ExploreTheUniverse2175.com. Before
    the release moment (`infinity_etu_demo_at()`) the demo link reads
    "Sign up for demo day" and goes to the sign-up instead. Every link is
    an ordinary link with no pop-up. The "Also new" pills are gone.
  - **Latest articles:** the five newest posts in one row right under the
    hero. There are two columns on tablets, with the newest as a wide
    card, and compact thumbnail rows on phones. Every card has the same
    shape. A post without a featured image gets a panel tinted by its
    pillar (health, space, mind, science, travel), so the row never goes
    ragged. The section replaces the "Latest from the blog" list at the
    bottom, and the pillar sections skip these five.
  - **Topic sections** use the same story cards as Latest (one shared
    renderer, `infinity_fp_story_card()`) in fixed columns: three, or four
    when a section has four posts. A section with two posts keeps two
    normal-size cards instead of stretching them across the row. On
    phones they become compact rows too.
  - **Application windows:** the property strip is now "Three apps, one
    universe". It shows ETU, Parker's Physics and Telford Landscaping as
    browser windows (address bar, Live / Demo live badge) with a
    description, a primary button and, where there is one, a secondary
    link. The windows show **static previews instead of live iframes**.
    The iframes were slow (3–8 s for Parker's Physics), loaded a whole
    site on the homepage, and showed its cookie banner and sign-in prompt
    at thumbnail size. Telford Landscaping's frame came up blank.
    - Bundled 1280x800 homepage screenshots of Parker's Physics and
      Telford Landscaping (`assets/img/previews/`). If an image is
      missing or fails, the window shows a branded panel instead.
    - Parker's Physics has a light and a dark capture (its own dark
      theme). The window shows the one matching this site's mode, and
      only that one downloads.
    - Telford Landscaping's copy and links follow the site itself: a
      "Free consultation" button (its `#contact` form) and "Try the
      design tool" (`/app`).
    - New Customizer fields under Steam Promotion ("... homepage preview")
      override either one: `infinity_property_preview_url()`.
  - **ETU art:** the app window, the game band and the demo card use the
    game's official marketing art (`assets/img/etu/`) instead of the
    Steam header and the generic key art. A Customizer upload
    (`infinity_etu_band_art`) still wins.
  - The game band's secondary button is now the demo link.
- `blackhole.js` treats the demo card like the old Steam card: it isn't
  backdrop, keeps the feed button above it, and records its clicks in the
  hero experiment as `demo`.
- `steam-fit.js` no longer loads on the front page, because the widget is
  gone.
- Removed the dead `.fp-latest-list` styles (the old bottom list).

## 3.22.0

- **Explore the Universe 2175 hub page** (`page-explore-the-universe.php`,
  `inc/etu-hub.php`, `assets/css/etu-hub.css`, `assets/js/etu-hub.js`): a
  cinematic marketing page for the game. All copy comes from the game's own
  site and Marketing Kit (`etelford32/ETUWebsite`, `docs/MARKETING_KIT.md`),
  and follows its "claims to avoid".
  - **Taglines:** "Discover new worlds. Chart a course for the unknown.
    Escape MEGABOT's influence. Be the hero in a galaxy at war. Rebel
    against the evil robots."
    - The hero decodes from one line to the next, burning red on the
      MEGABOT and evil-robot lines; it holds still while the hero is off
      screen.
    - A ticker band under the hero carries all five.
    - The section headings follow them, and the closing title reads "Rebel
      against the evil robots" in the official lettering.
    - Edit them in one place: `infinity_etu_hub_taglines()`.
    - The homepage game band, the Projects page, the promo widget, the
      share text, the schema description and the page excerpt use the
      same lines.
  - **Official typography and logo:** the hero title is the official
    lockup (EXPLORE, a ruled THE, UNIVERSE, 2175), rendered from the
    game's own sprite font by ETUWebsite's `scripts/render-title.py`, so
    the glyphs, kerning and spacing match the game site. The ETU logo is
    the official lettering cut off its black. Both also mark the MEGABOT
    section (in red), "Fly with CYL" and the closing "Thrust or bust".
    Files: `assets/img/etu/type/`.
  - **Hero:** full-bleed MEGABOT key art and "A new
    galaxy every run. A companion who remembers you." A live countdown to
    the free Steam demo (Thanksgiving, November 26) flips to "out now" by
    itself. Then the wishlist button, demo-day sign-up, and the galaxy in
    four counting numbers.
  - **Cinematic trailer:** click-to-play from ExploreTheUniverse2175.com.
  - **Six pillars:** a new galaxy every run, real cosmic danger, quests,
    bosses, co-op and ship builds.
  - **Showcase panels:** the Solar Shade, the Crimson Eye (with the Evil
    Eye loop), the Space Dwarves and the Mycelari.
  - **Cyl:** her line, her four archetypes and her docked stats.
  - **Boss gauntlet:** MEGABOT's lines type out as an incoming
    transmission over the Survival boss order.
  - **Six factions**, linking to their pages on the game site.
  - **Real astrophysics:** each phenomenon is paired with the Parker's
    Physics sim of the same thing.
  - **Then:** the poster wall (pointer tilt), a three-step demo-day
    checklist with the Steam widget, soundtrack, Discord, devlog and share
    links, blog posts, an FAQ, and a closing call to action.
  - **Motion:**
    - The hero arrives at warp speed on a canvas starfield that settles to
      a drift, steered by the pointer, with engine sparks trailing the
      cursor. The canvas pauses whenever the hero is off screen.
    - The official lettering slams in word by word, with a lens flare and
      a hit-shake when UNIVERSE lands. 2175 flickers on, and a glint
      sweeps across the exact letter shapes.
    - Pointer and scroll parallax.
    - Section headings decode from scrambled glyphs.
    - Every card tilts in 3D under a cursor spotlight.
    - The showcase art wipes in and drifts with scroll.
    - MEGABOT's section fires a red alarm and shake on entry, runs a laser
      sweep, and glitches its boss cards in.
    - Cyl has orbiting lights.
    - Countdown digits glitch-flip as they change.
    - Buttons shine, and clicks burst into sparks.
    - Factions get a scanner sweep on hover.
  - **Accessibility:** under reduced motion, nothing animates or
    autoplays, and without JS nothing is hidden.
  - **Art:** 17 pieces of key art, posters, emblems and boss sprites, plus
    the Evil Eye loop, are bundled as WebP/MP4 in `assets/img/etu/`
    (2.4 MB in total, lazy-loaded).
  - **Tracking:** every link carries GA4/UTM placement tags (`etu_hub_*`).
  - **Schema:** VideoGame JSON-LD (platforms, 1–4 players, publisher,
    trailer) and FAQPage. The key art is the social card image (new
    `infinity_og_image` filter).
- **Creating it:** a page with the slug `explore-the-universe` uses the
  template automatically. An admin notice offers a one-click **Create the
  game hub page**.
- **Elsewhere on the site:** the homepage's game band and the Projects page
  link to the hub. The Projects page's game copy no longer says enemies
  learn your tactics; per the Marketing Kit, Cyl is what learns you.

## 3.21.0

- **Parker's Physics hub page** (`page-parkers-physics.php`,
  `inc/parkers-hub.php`): a page on elliottelford.com for all of Parker's
  Physics.
  - **Hero:** the page title, a pitch and a fan of the live sim screenshots.
  - **"Right now" readouts:** geomagnetic Kp and solar wind from NOAA SWPC,
    and the latest M4.5+ earthquake from USGS. They're fetched server-side
    and cached for 10 minutes, and each opens the sim that models it.
  - **The page's own content**, as written in the editor.
  - **The Living Earth band**, ending with EarthView.
  - **The full catalog:** all 63 simulations in five categories, with
    category chips and search (`assets/js/parkers-hub.js`). Without
    JavaScript, the whole list shows.
  - **"How it's built" and "Who it's for"** sections; the latter covers
    educators, operators and researchers.
  - **Blog posts that feature the sims**, plus a sign-up call to action.
  - **Tracking:** every outbound link carries GA4/UTM placement tags
    (`hub_hero`, `hub_live`, `hub_catalog`, …).
  - **Schema:** the page emits CollectionPage/ItemList schema with every
    simulation listed as a free WebApplication.
- **Creating it:** a page with the slug `parkers-physics` uses the template
  automatically. An admin notice offers a one-click **Create the hub
  page**, or pick the "Parker's Physics Hub" template for any page.
- **Catalog data:** `inc/parkers-catalog.php` is generated from Parker's
  Physics' `simulations.html` by `tools/build-parkers-catalog.py`. Re-run
  the script when sims are added.
- **The site now points at the hub:**
  - The homepage's "Browse simulations here" button went to the empty
    `/simulations/` archive ("No items found"). It now goes to the hub,
    as "Browse all the simulations".
  - The empty archive itself forwards to the hub once the hub exists.
  - The Projects page links to the hub from its Parker's Physics section.
  - In articles, `[parkers_sims]`' "Browse every simulation" link goes to
    the hub's catalog.
- Posts that use the sim shortcodes or link to parkersphysics.com are
  flagged on save, so the hub lists them. Posts tagged `parkers-physics`,
  or with "Parker's Physics" in the title, are listed too.

## 3.20.0

- **Living Earth simulations** (`inc/parkers-sims.php`): shortcodes for
  featuring Parker's Physics simulations in articles.
  - `[parkers_sim id="…"]` renders a card for Inner Earth, Glacier Watch,
    Pollution Lab or Earth Volcanoes. With `embed="1"` it adds a
    "Run it here" button that loads the live simulation in place
    (`assets/js/parkers-sims.js`).
  - `[parkers_sims]` renders the trio as a compact band.
  - `[climate_loop]` draws the climate feedback-loop diagram: three Earth
    layers and five numbered links (drives / amplifies / steadies), with
    a legend that links each one to the sim where it can be watched.
  - All links carry the GA4 `project_click` attributes and UTM tags. Runs
    inside the article send `project_intent` (`sim_run_here`).
  - Posts that use the shortcodes list each sim as a `WebApplication`
    under `mentions` in their Article JSON-LD.
  - The stylesheet (`assets/css/parkers-sims.css`) loads only on pages
    that use the shortcodes.
  - Each sim's URL and card image are set in a new Customizer section,
    **Living Earth Simulations**, which also has a site-wide embed switch.
- The Parker's Physics feature grid on the homepage and /projects now
  lists Glacier Watch, Pollution Lab and Inner Earth.
- **Screenshots of the live sims** in `assets/img/sims/` (Inner Earth,
  Glacier Watch, Pollution Lab, EarthView; WebP, 1280×800, 35–80 KB) are
  the default card images. Each image links back to its sim on Parker's
  Physics. `living-earth-share.jpg` (1200×630) is ready to use as a
  featured or share image.
- **EarthView as the next destination:** `[parkers_next]` renders a
  "Next stop" banner (EarthView by default), and `[parkers_sims]` now ends
  with it (`next=""` turns it off). The homepage "Real-Time Earth Weather"
  feature now links to EarthView (`earth.html`) instead of the Parker's
  Physics homepage.
- New icons: `core`, `glacier`, `smoke`.
- Launch plan and article scaffold: `LIVING_EARTH_CAMPAIGN.md`.

## Unreleased (tools only; the theme itself is unchanged)

- **Reliable GA4 reports:** bounded retries and timeouts for reporting reads,
  safe HTTP diagnostics, and independent traffic/outcome/referral collection.
  Incomplete reports retain valid sections, label missing data `Unavailable`,
  and identify coverage in the email subject. They are emailed before the
  scheduled job flags failure. Tests run without GA credentials or real mail;
  see `tools/ga4/README.md`.

- **GA4 settings as code** (`tools/ga4-config.mjs`): applies the key
  events ("outcomes") and event-scoped custom dimensions listed per site
  in `tools/ga4-sites.json` to all four properties.
  - Run it with `--dry-run` first to see what it would change, or with
    `--site <key>` to apply one site only.
  - It never deletes anything, and it needs the Editor role on each
    property.
  - It replaces `tools/ga4-setup.py`, which only knew about this site.
- **The outcomes each site sends:**
  - Landscaping: `generate_lead` and `contact_click`
  - Parker's Physics: `sign_up`
  - ETU: `wishlist_steam` and `sign_up`, set up in advance. ETUWebsite
    doesn't send these to GA yet.
  - elliottelford.com: `project_click`, `wishlist_click` and `sign_up`
- **The rollup now reports outcomes:**
  - A new Outcomes section shows each site's outcomes, the change from
    the comparison period, and how many came from elliottelford.com or
    from another of the sites.
  - The hand-off, placement and referral tables count outcomes instead
    of key events, so they work before the events are marked as key
    events.
  - `--compare lastweek` compares a day with the same weekday one week
    earlier.
  - Reports are titled "Daily rollup" or "Weekly rollup" with real
    dates.
- **Scheduled emails** (`.github/workflows/ga-reports.yml` and
  `tools/ga4-email.mjs`): a daily rollup every morning, plus a weekly
  one on Mondays, sent through Resend.
  - The repo is public, so the report goes only to email. It is never
    printed to the Actions log or uploaded as an artifact.
- The shared Google sign-in code now lives in `tools/ga4/google.mjs`.

## 3.19.0

- **Narrow-phone header fix (320–420px).** The Parker's Physics and
  ETU buttons no longer overlap the site name, and the menu button no
  longer wraps onto a second row.
  - The mobile bar is now a single row that can't wrap. The site name
    is the part that gives way: on phones up to 420px it can take two
    lines, and anything longer ends in an ellipsis.
  - Below 480px the bar had a fixed 64px height, so a wrapped row spilled
    out over the page. It's now a minimum height.
  - Phones up to 420px get tighter gutters and gaps and a slightly
    smaller logo.
  - Sticky or not, the header layout is the same.
- **Sticky header:**
  - **Phones:** the collapsed bar drops the light/dark toggle instead of
    putting it beside the title, so it's about 53px tall. Before, it was
    about 65px and squeezed the title. The toggle comes back at the top
    of the page.
  - **Logged-in users:** the header now sits below the WordPress admin
    bar. Before, the admin bar covered its top 32–46px.
  - **Anchor jumps:** `scroll-padding-top` is set to the collapsed
    height, so links from other pages, `:target` and find-in-page land
    below the header too. The header's heights are also exposed to CSS
    as `--header-height` and `--header-height-collapsed`.
  - **Re-measuring:** the header is measured again on a width change
    (a ResizeObserver, which covers rotation and the 1024px breakpoint),
    when the logo or button images load, and after webfonts load.
  - **iOS and macOS overscroll:** the bounce at either end of the page
    no longer hides or shows the header.
  - **Keyboard:** tabbing into a hidden header brings it back.
  - **New Customizer option:** *Navigation & UX → Hide Sticky Header
    While Scrolling Down*. It's on by default, which matches the old
    behaviour. Turn it off to keep the header on screen at all times.
- **1024–1279px header (iPad landscape, small laptops).** Since 3.18.0
  added the search button, the action buttons dropped onto a row of
  their own at 1024–1130px. That made a three-row header, about 200px
  tall and pinned to the screen with Sticky Header on. In this range the
  buttons are now a little tighter and the tagline stops at 240px with
  an ellipsis, so the header is two rows again.
- **Section links no longer double the header gap.** Heading anchors on
  posts and project blocks on the projects page each added a fixed 80px
  for the sticky header. The page-wide `scroll-padding-top` already
  clears it, so with Sticky Header on they now add only a small gap.

## 3.18.0

Speed and reading: a lighter stylesheet, self-hosted fonts, links that
open already rendered, and a table of contents, progress bar and site
search.

- **Stylesheet split.** `style.css` goes from 150 KB to 122 KB, and to
  82 KB minified. Rules that only apply to one template moved to sheets
  that load only on that template:
  - `assets/css/front-page.css` (26 KB): the homepage hero and sections.
  - `assets/css/projects.css` (7 KB): the projects funnel.
  - `assets/css/bands.css` (2 KB): property bands used by both.
  - `assets/css/single.css`: was an inline `<style>` in `single.php`,
    re-sent with every post. As a file it is cached.
  - A rule moved only if it can only ever match on that template. A
    computed-style diff of every element on seven templates (desktop,
    mobile, light, dark) showed no differences.
- **Minified CSS at deploy.** `tools/minify-css.py` writes `foo.min.css`
  next to each sheet in the deploy job, and `infinity_css_url()` serves
  the `.min` file when it exists. It only removes comments and
  whitespace; it never rewrites or reorders rules. The `.min` files are
  not committed.
- **Self-hosted fonts.** Orbitron and Oxanium are served from
  `assets/fonts/` (variable WOFF2, SIL OFL) instead of Google Fonts. That
  removes a connection to a third-party server and a stylesheet that
  blocked rendering. Orbitron is preloaded because the header uses it.
  Oxanium only downloads on pages that show the ETU wishlist button.
- **Prerendering** (`inc/speculative-loading.php`). WordPress's
  speculation rules now prerender same-site links after about 200 ms of
  hover (on touch, on tap-down), instead of prefetching on click.
  - Checkout, cart, account, sign-up, feeds, REST and GraphQL are
    excluded. Logged-in users get no speculation.
  - Works in Chrome and Edge. Other browsers ignore it.
  - `rum.js` waits until a prerendered page is actually opened, so pages
    that were prerendered and never visited don't count. Paint timings
    are measured from that moment.
  - Site & Speed shows a **Prerendered views** share.
- **Page transitions.** Same-site navigations crossfade (180 ms) with the
  header held still, using CSS cross-document view transitions. They are
  off when the visitor prefers reduced motion.
- **Table of contents and section links** (`inc/reading-tools.php`).
  - Every h2/h3 in a post gets a stable id and a link icon. Clicking the
    icon copies the section's URL.
  - Posts with three or more headings get an "On this page" list with
    the reading time. It is collapsible at the top of the post, and on
    wide screens it is pinned at the top of the sticky sidebar. The
    section you're reading is highlighted.
  - Add the `no-toc` class to a heading to leave it out.
- **Reading progress bar.** A thin bar at the top of the screen tracks
  progress through the post body (not the comments). It only appears on
  posts longer than one and a half screens.
- **Quick search** (`inc/quick-search.php`).
  - Opens from a Search button in the header, with `/`, or with
    Ctrl/⌘+K. On phones it is at the top of the menu drawer.
  - Results appear as you type: topics, posts, pages and projects, with
    the matched words highlighted. Use ↑/↓ and Enter to pick one.
  - Before you type, it shows the latest posts and the biggest topics.
  - Without JavaScript, the button is a plain link to the search page.
  - The results come from `GET /wp-json/infinity/v1/search?q=` and are
    cached for 5 minutes.
  - Searches are sent to GA4 as the standard `search` event.
- **In-page links** (`navigation.js`) now put the `#section` in the
  address bar, so the Back button works, and they jump instantly when
  the visitor prefers reduced motion.

## 3.17.0

- **Lazy loading** (`inc/lazy-load.php`). Core WordPress already
  lazy-loads post thumbnails, content images and avatars. This release
  covers what it leaves eager:
  - **Videos:** a `<video>` used to fetch its poster image, and the
    start of the file, as soon as the page loaded. Now both wait until
    the video is about a screen away from the viewport. This applies to
    video blocks, GIF-replacement loops, and the teaser videos on the
    homepage and projects page.
    - The post header video still loads straight away.
    - You can turn this off with the `infinity_lazy_videos` filter.
  - **Iframes in post content:** core only lazy-loads iframes that have
    width and height attributes. Every content iframe without a
    `loading` attribute now gets `loading="lazy"`.
  - **Below the fold:** related posts, comments and the footer use
    `content-visibility: auto`. The browser skips laying them out and
    painting them until they are scrolled near.
  - **Header logo swarm** (`assets/js/logo-orbits.js`): the WebGL setup
    waits until the browser is idle, so it doesn't compete with first
    paint. The animation loop stops while the logo is off screen.
  - The header logo `<img>` now has width, height and
    `decoding="async"`.

## 3.16.0

- **Blog post media** (`inc/post-media.php`, `assets/js/post-media.js`,
  `assets/css/post-media.css`):
  - **GIFs keep animating.** WordPress resizes GIFs into static
    first-frame copies, so a GIF inserted at "Large" froze, and so did a
    GIF featured image shown at the hero size. Posts now serve the
    original GIF, in the content and in the header.
    - A large GIF is no longer replaced by a static `-scaled` copy when
      it is uploaded.
    - Visitors who prefer reduced motion get the still frame, without
      downloading the GIF.
    - Every GIF has a pause/play button. Pausing freezes the current
      frame.
    - On cards (homepage, archives, related posts), GIF thumbnails show
      the small still frame and animate on hover or focus. The GIF is
      only fetched then.
  - **GIF → video swap.** Upload `name.mp4` (or `.webm`) next to
    `name.gif`, or set the GIF's new "Loop video" field in the media
    library, and posts serve the video as a silent loop instead. It is
    typically 5–20× smaller. The media library flags GIFs over 2 MB.
  - **Video blocks:** every video gets `playsinline` and
    `preload="metadata"`. Videos set to autoplay, and videos with the new
    **"GIF-style loop"** block style, are muted and looped. They play only
    while on screen, don't start for reduced-motion visitors, and have a
    pause button.
  - **YouTube embeds load on click.** Posts show the thumbnail with a
    play button. The player (about 1 MB of script) loads from
    youtube-nocookie.com only when someone clicks. It works for embed
    blocks and for bare URLs in classic content. The editor preview is
    unchanged. You can turn it off with the `infinity_youtube_facade`
    filter.
  - **Header media box** on the post screen: set a header video (from the
    media library or a URL, with an optional WebM version) or a YouTube
    link. The video replaces the featured image, which becomes its
    poster.
    - Playback is either an ambient silent loop or a player with sound
      and controls.
    - The width is either contained or full width (cinematic).
    - The video is added to the Open Graph tags (`og:video`) and to the
      Article structured data (`VideoObject`).

## 3.15.0

- **Projects page funnel** (`page-projects.php`): `/projects/` now has its
  own template, picked up by slug or chosen as "Projects Funnel" from the
  Template dropdown.
  - **Hero, "pick a door":** three intent tiles ("I want to play",
    "I want to explore real physics", "I want a yard designed"). Each
    one goes straight to its site in one click, with a "Details ↓" link
    for visitors who want to read first. The page excerpt, if set,
    replaces the default lede.
  - **One block per project:** a status pill, a one-line pitch, three
    proof points, one primary CTA (the Steam wishlist for ETU), one
    secondary CTA, and the feature grid. On phones the copy and buttons
    come before the media.
  - Anything typed into the page in the editor still renders, under
    "From the workshop". A "Still deciding?" strip and the subscribe
    band close the page, so the footer doesn't repeat the band.
  - Copy and order can be changed with the `infinity_projects` filter.
- **GA4 events** (`inc/ga-events.php`, `assets/js/ga-events.js`): these
  ride on the gtag.js that Site Kit already prints, so there is no
  second tag and no extra pageview. The events are `project_click`,
  `wishlist_click`, `project_impression`, `project_intent` and
  `sign_up`. They carry `project`, `placement`, `cta`, `link_url`,
  `link_text` and `page_context`.
  - They are site-wide, so homepage cards and links typed into posts are
    attributed by hostname.
  - Add `?ga_debug=1` to a URL to send events to DebugView.
- **UTM-tagged outbound links** on the projects page
  (`infinity_project_href()`): `utm_campaign` is the placement and
  `utm_content` is the button, so the destination sites' own analytics
  can tell which button sent each visitor.
- **Optional cross-domain linker** (Customizer → Steam Promotion): for
  project sites that share this site's GA4 property. When it is on,
  links to those sites drop their UTM tags so the session carries
  across.
- **Homepage and promo-card links tagged the same way:** the property
  strip, the ETU / Parker's / Landscaping bands, their feature grids and
  the three promo-card widgets now carry UTM tags (placements
  `home_strip`, `home_*_band`, `widget`) plus the event attributes. That
  way homepage clicks can be matched to arrivals on each project site.
- **Cross-site GA4 rollup** (`tools/ga4-rollup.mjs`, `tools/ga4-sites.json`):
  one report across elliottelford.com, Parker's Physics, ETU and Telford
  Landscaping, each in its own GA4 property.
  - It covers traffic per site against the previous period, hand-offs
    (impressions → clicks on this site → arrivals and key events on the
    destination), which placement sent each visitor, and a site-to-site
    referral matrix.
  - It needs no dependencies (Node 18+) and signs in with one service
    account.
  - It looks properties up from their `G-` measurement ids. Run it with
    `--discover` to list what the account can see.
- The feature grid and the wishlist CTA now carry `data-project`,
  `data-placement` and `data-cta` attributes, which the RUM dashboard
  also reads.

## 3.14.0

- **Removed the Kerr readout panel** from the hero (the stats beside the
  hole, including the μ<sub>gal</sub> row) and its CSS. The "✦ galaxy ·
  drag me" tag stays, now on its own timing: a few seconds when the page
  loads, and again whenever the pointer is near the hole. The arrow-key
  announcement now gives only the spin.
- **Particles now move the plasma** (`assets/js/blackhole.js`): a new
  plasma field couples the particles to the disk.
  - **The field:** a 512×128 RGBA8 texture in the disk's polar
    coordinates, swapped between two buffers each frame. Its red channel
    holds heat and its green channel holds turbulence.
  - **What feeds it:** every spark, and every twistor particle where it
    crosses the disk plane, deposits heat and turbulence where it
    passes. These splats run through the same orbit functions as the
    drawn particles, so the wakes line up exactly with what you see.
  - **How it evolves:** each frame the field is carried along with the
    gas under Keplerian differential rotation, Ω ∝ r^−3/2 (the sparks'
    own orbital law). On a polar grid that is just a radius-dependent
    shift in angle, so wakes shear into trailing spirals on their own.
    The field also drifts slowly inward and fades over about 2.4 s.
  - **What the disk does with it:** the disk samples the field in every
    slice. Heated gas burns brighter and whiter, and turbulence warps the
    filaments, so the plasma visibly bends around each particle's path.
    Feeding raises the deposits.
  - **The cursor stirs it too:** pointer motion over the disk is mapped
    onto the disk plane and injects heat and turbulence in proportion to
    speed, so a still cursor stirs nothing.
  - **Fallbacks:** the field is off under reduced motion, and it switches
    itself off if a framebuffer can't be created.
- The spark and twistor-particle orbits now live in shared GLSL
  functions, `sparkOrbit()` and `twParticle()`.

## 3.13.0

- **Drag the galaxy behind the hole** (`assets/js/blackhole.js`):
  - **Grabbing it:** the lensed background galaxy can be grabbed with a
    mouse or pen. Each press is back-traced through the same lens map
    the shader uses (the frame-dragging twist, then the unclamped lens
    equation), so grabbing works on any image of the galaxy: the
    primary image, the counter-image or an arc.
  - **Dragging it:** the galaxy's source-plane position follows the
    back-traced cursor, so the image you hold stays under your pointer.
    Dragging onto the Einstein radius brings the galaxy into alignment
    and closes the ring.
  - **Letting go:** a release throws it with inertia, after which it
    rejoins its slow drift. Releasing it gently near alignment parks it
    for 10 seconds.
  - **Touch and keyboard:** on touch, tapping the galaxy flies it into
    alignment. The G key on the "Feed the black hole" button does the
    same and announces it.
  - **Cursors:** the cursor shows grab over the galaxy and grabbing while
    you hold it. The pointer lens steps aside while you hold the galaxy,
    so it doesn't bend the galaxy into a ring of its own.
- **Kerr readout**: a new μ<sub>gal</sub> row shows the galaxy's total
  point-lens magnification, (u² + 2) / (u√(u² + 4)), and reads "ring" at
  alignment. During the readout's intro, a "✦ galaxy · drag me" tag
  marks the galaxy's primary image (placed by the new `galaxyImage()`,
  which solves the lens equation forward).
- The galaxy starts just short of the hole, so a first visit catches
  the arcs forming. It is drawn a little softer, so at rest it looks
  like a galaxy rather than a white disc.
- **Analytics**: a new `galaxy` hero action, counted as playing with
  the hole.

## 3.12.0

Black hole physics, round three (`assets/js/blackhole.js`):

- **Plasma on the twistor field**: a new particle pass moves sparks
  along the Hopf fibres of the Robinson congruence (its null flow),
  frame-dragged with it. Over a slow cycle each spark drifts across the
  tori. Most keep circulating. Some move onto the near-axis fibres and
  are flung out along the spin axis, which is jet launching in the
  Blandford–Znajek spirit. The rest drift onto the core ring and plunge,
  heating from cyan to gold. Feeding tips the mix toward the jet, and
  both spin and feeding speed the flow up. Line and particle passes now
  share a single fibre function, so the particles always sit exactly
  on the threads.
- **Disk dynamics**:
  - two-armed logarithmic spiral density waves (m = 2), turning at a
    slower pattern speed than the gas so they shear;
  - accretion ripples drifting inward;
  - inner-disk QPOs at two incommensurate frequencies.
- **More lensing**:
  - A **background galaxy** drifts behind the hole about every 64s and
    is imaged by inverse ray-shooting through the unclamped lens
    equation. Arcs, the counter-image, magnification and the Einstein
    ring at alignment all come from the physics rather than being
    painted. Its Einstein radius is set wider than the starfield's,
    since a more distant source has a larger one.
  - **Frame-dragging twist**: the background sky near the hole is
    swirled in proportion to a*/b², so winding the spin up visibly
    twists the stars and nebula.
  - **Photon-ring echoes**: the hot spot's higher-order image circulates
    the photon ring half a turn behind the spot, brightest in the
    second-order ring. The ring singularity and the ergosphere sit inside
    the shadow and cannot be seen directly, so this is their observable
    signature.
- Fixed: the new particle colours were premultiplied by alpha and then
  blended by alpha again, which squared their brightness.

## 3.11.0

- **Twistor dynamics for the black hole** (`assets/js/blackhole.js`): a
  new render pass draws the hole's principal null congruence as a
  Robinson congruence. That is the linked, twisting light rays of
  Penrose's twistor picture, which the Kerr theorem identifies with a
  spinning hole's shear-free null congruence. It is built from
  stereographically projected Hopf fibres on three nested tori around
  the spin axis, with the ring radius tracking a*. The field is
  frame-dragged at a spin-dependent rate, light pulses run along every
  fibre (faster with spin and when feeding), and threads that pass
  behind the hole are point-lensed around the shadow. It is drawn as
  cool cyan-violet threads at night and as ink on paper.
- **Drag to spin and tilt**: dragging the backdrop horizontally with a
  mouse or pen winds the spin a* from 0 to 0.998, and dragging
  vertically tilts the camera. A press without a drag still feeds.
  Touch is unchanged (a tap feeds, a drag scrolls). The spin relaxes
  over ~20s and the tilt springs back in about 2s. Arrow keys on the
  "Feed the black hole" button do the same, and the new spin is
  announced.
- **Kerr geometry**: the shadow flattens into the Kerr "D" on the
  approaching side (scaled by a*² and how edge-on the view is), the
  disk's inner edge follows the spin-dependent ISCO, and the disk
  rotates faster as the spin rises.
- **Live Kerr readout** on wide screens: a*, inclination, r₊, prograde
  r_ph and r_isco, and thin-disk efficiency η, using exact formulas
  (Bardeen, Press & Teukolsky 1972). It shows while you interact and
  for a few seconds when the page loads.
- **Scroll tilt**: the disk lays toward edge-on as the hero scrolls out
  of view.
- **3D sparks**: the swarm uses the disk's exact camera, so it tilts
  with the view, and sparks behind the hole are lensed around the
  shadow instead of being drawn on top of it.
- The camera (`u_elev`, `u_phi`) and spin (`u_kerr`) are now driven from
  JS. The new config options are `cfg.twistor`, `cfg.scrollTilt`,
  `cfg.kerr` and `cfg.onState`, and the handle gains `nudge()` and
  `spinTarget()`.
- **Analytics**: a new `orbit` hero action (spin or tilt by drag or
  keys) counts as playing with the hole on Analytics → Homepage Hero.

## 3.10.0

- **Hero engagement metrics** (`assets/js/rum.js`, `inc/analytics-rum.php`):
  homepage hero actions are recorded as a new `hero` event type
  (impression, stir, lens, feed, feed button, read transition, lead
  click, lead category, "Also new", section links, wishlist).
  `blackhole.js` only pushes onto `window.infinityHeroQ`, and the
  collector drains it, so nothing is recorded for logged-in users or
  without the collector. Caps apply per pageview (feed 10, one-off
  actions 1).
- **Interactive-vs-calm experiment**: Customize → Homepage Content →
  Hero experiment: holdout % (0–50, off by default). Holdout sessions
  get the animated black hole with none of its interactions. The arm
  stays fixed for the life of the tab and is stored in a new `variant`
  column (the RUM table upgrades itself to DB version 2).
  Reduced-motion and no-WebGL visitors are recorded as `static` and
  kept out of the comparison.
- **Analytics → Homepage Hero** (`inc/analytics-hero.php`): lead-article
  CTR per arm, measured in sessions; a two-proportion z-test with 95%
  confidence interval and relative lift (shown once each arm has 100
  sessions; filter `infinity_hero_min_sessions`); an action breakdown;
  players vs non-players (labelled as descriptive); how often the read
  transition plays; median time to open the lead article; and daily CTR.
- **Black hole visuals**:
  - The disk now reaches in close to the shadow, as the ISCO does in a
    real image, which removes the dark "eye" gaps on either side of the
    hole.
  - A hot spot orbits just outside the inner edge, stretched along its
    orbit, Doppler-beamed and waxing and waning; feeding makes it flare.
  - A luminance-based filmic shoulder keeps detail in the core instead
    of clipping it to white (night mode only).
  - A faint corona glows around the inner disk.
  - Dithering removes banding in the dark gradients.
  - Spark tails now draw as continuous streaks instead of dotted rows.

## 3.9.0

Hero interactions, phase 1 of `HERO_ROADMAP.md`:

- **"Feed the black hole" button** (`front-page.php`,
  `assets/js/blackhole.js`): a keyboard and screen-reader route to the
  backdrop's click-to-feed, with a polite live-region announcement. It
  appears only when the scene is interactive (WebGL available and motion
  allowed). On screens 1100px and wider it floats just above the hole;
  on narrower screens it sits under the section links.
- **Read transition**: left-clicking the lead article's title or image
  feeds the hole and pulls the card into it, stretched along the line
  to the hole, then navigates after 340ms. Modifier clicks, middle
  clicks and new-tab links behave normally, and the card resets when
  the page is restored from the back/forward cache.
- **Pillar tint**: the lead article's section grades the disk palette
  (teal for health, green for science, violet for mind, gold for travel;
  space is unchanged). New helpers in `functions.php`:
  `infinity_pillar_slugs()` and `infinity_post_pillar()`.
- **Pointer lens**: in night mode, a faint gravitational lens follows
  the mouse across the sky, bending the stars and nebula and showing a
  soft Einstein ring. It fades out near the hole.
- `infinityBlackhole()` now returns a small handle
  (`{ interactive, feed(strength), hole() }`). `cfg.tint`
  (`[r, g, b, amount]`) and `cfg.probe` are new options.

## 3.8.0

- **Homepage hero leads with the newest article** (`front-page.php`):
  the latest post now sits above the fold in a lead card with its
  thumbnail, category, a "New" badge for posts under a week old, date,
  reading time and excerpt. The whole card is the click target. The
  next two posts follow as "Also new" links, then the section nav. The
  hero is sized to the viewport (up to 960px tall) so the card is always
  in the first screen. The lead thumbnail is now the eager,
  high-priority image; the Featured section's image loads lazily.
- **No duplicate posts**: the Featured slot below the hero now shows only
  a deliberate pick (the Customizer's Featured Post ID, or else the
  newest sticky post) and is skipped when neither is set. The bottom
  "Latest from the blog" list leaves out the three posts the hero shows.
- **`infinity_reading_minutes()`** helper in `functions.php`, using the
  same word rule as the admin Length column.
- **Black hole, redesigned** (`assets/js/blackhole.js`): the far inner
  disk is now lensed over the top of the shadow, and the disk's
  underside shows as a thin arc beneath it. The photon rings are
  Doppler-beamed (brighter on the approaching side), emissivity falls
  steeply with radius so the inner disk carries the image, the outer
  disk cools to dusky rose instead of a saturated violet band, and there
  is a second star layer plus a faint nebula that is lensed with the
  stars (night mode only).
- **Hole layout**: on wide screens the hole is the centrepiece of the
  right column, above the Steam card. Zoom is solved for a target disk
  radius, so the disk keeps its size relative to the column instead of
  growing with the section height on tall phone screens. `cfg.zoom` and
  `cfg.center` now accept functions of the canvas width and height.
- **Interaction**: hovering or focusing the lead card holds the disk at
  a gentle stir. Pressing links, the article card or the Steam widget no
  longer triggers a feeding event.
- **`HERO_ROADMAP.md`**: a phased plan for more interactive features in
  the hero.

## 3.7.0

- **Adjustable post list columns** (`inc/admin-posts.php`,
  `assets/js/admin-posts.js`, `assets/css/admin-posts.css`): on every
  wp-admin list screen (Posts, Pages, Simulations, Blueprints, Challenges,
  and any other post type) drag a header's right edge to resize it,
  double-click the edge to reset it, or focus the edge and use the arrow
  keys (Shift for bigger steps). Drag a header onto another to reorder.
  The layout is saved per user and per screen in user meta and printed
  server-side, so the table loads at your widths with no flash, and the
  order holds after Quick Edit. Widths only apply on desktop; the stacked
  mobile layout is unchanged.
- **Screen Options → Table layout**: "Compact rows" and "Reset column
  widths & order".
- **New columns**: featured image thumbnail, length (word count and
  reading time), last modified (relative time and who edited it, sortable)
  and ID (sortable, hidden until you turn it on in Screen Options).
- **Duplicate as draft**: a row action and a bulk action. The copy keeps
  content, excerpt, terms, featured image, template and custom fields, is
  owned by you, and opens in the editor. Edit bookkeeping and engagement
  counters (plays, votes, forks, completions, attempts, session time) are
  not copied; the list is filterable via `infinity_duplicate_skipped_meta`,
  and `infinity_post_duplicated` fires after each copy.
- **Copy link** row action on published items, an **author filter**
  dropdown for editors and admins, a coloured left edge on draft, pending,
  scheduled and private rows, and a sticky table header.
- **Keyboard shortcuts** on list screens: `/` focuses search, `n` adds a
  new item, Esc leaves the search box. All of this is described in the
  screen's Help tab.
- **Dashboard → Content pipeline** widget: drafts, pending review and
  scheduled counts per post type, the next five scheduled posts, and your
  five most recently edited drafts.

## 3.6.0

- **Sidebar widgets are now fully editable** (`inc/widgets.php`, `sidebar.php`):
  the post sidebar used to print the three property promo cards from PHP
  whenever it was empty, so they showed on the site but not in
  Appearance → Widgets and could not be moved or removed. On theme
  activation (or the first admin load after updating) they are placed
  into the sidebar once as real widgets. After that the widget area is
  the only source of truth, and clearing it hides the sidebar.
- **New widget areas**: *Page Sidebar* (beside regular pages, full width
  while empty, never on music pages) and *Footer Column 1–4*. The old
  *Footer* area keeps its id as Footer Column 1, so existing footer
  widgets stay put.
- **Customize → Sidebar & Footer**: post and page sidebar position (right,
  left or hidden), sticky sidebar on/off, footer column count (automatic
  or 1–4), the "Telford universe" footer links on/off, and a custom footer
  credit line (`{year}` and `{site}` placeholders, live preview).
- **Block widgets look right**: headings, lists, latest posts, search,
  tag cloud, calendar, buttons, images, social icons and groups are
  styled in both sidebars and the footer. A heading block at the top of a
  widget is styled like a classic widget title instead of a 2.25rem
  page heading. Footer columns collapse to two, then one, on small screens.
- The property promo widgets expose their settings to the block widget
  editor (`show_instance_in_rest`) and support Customizer selective
  refresh, so they edit and preview in place.
- Content + sidebar layout CSS moved from an inline `<style>` in
  `single.php` into `style.css` (section 13.5).

## 3.5.1

- **Steam wishlist CTA in the ETU 2175 lettering** (`inc/property-promos.php`,
  `style.css`, `assets/img/etu-type.webp`): a new `infinity_etu_wishlist_cta()`
  renders a chamfered steel plate with a hex-plated face, the ETU logotype as
  its emblem, and "Wishlist on Steam" set in Oxanium with a hex-cell steel/cyan
  fill, an extruded edge, a cyan seam flare and drifting sparks. It replaces
  the plain Steam button in the homepage band and the ETU promo card, and adds
  a full-width button under the hero's Steam widget. Each placement tags its
  link with its own `utm_campaign` (`homepage_hero`, `homepage_band`,
  `promo_card`). A card size (`'size' => 'md'`) scales with its container.
- Oxanium 700/800 joins Orbitron in the existing Google Fonts request.

## 3.5.0

- **Music pages get their own look, and only music pages** (`assets/css/music.css`,
  `functions.php`): any page whose slug, or a parent's, contains "music" (e.g.
  `/etmusic/`) gets `body.is-music-page` and a dedicated stylesheet that is
  enqueued nowhere else. Every rule is also scoped to that body class, so no
  other page changes. Detection is filterable via `infinity_is_music_page`;
  pages also gain a `page-slug-{slug}` body class.
- Block content on music pages gets the rhythm the global reset removed:
  a 760px reading measure with media up to 1120px, heading accent bars, styled
  lists, quotes, separators, buttons, captions and embeds. h4–h6 use the text
  face (an opening one becomes an intro card), and editor "large" paragraphs
  read as section titles. A column holding cover art plus an audio block
  becomes a release card, collapsing to a playlist row below 782px. Ordered
  lists become numbered tracklists. Accent is the nav's Music pink, with an
  equalizer over the title.
- **Featured album hero** (`template-parts/music/album-hero.php`): the top of
  the music hub now announces *Explore the Universe 2175*, the soundtrack
  album: cover with a vinyl sliding out behind it, kicker, title, blurb,
  release status, a Follow on SoundCloud button and a Wishlist link to Steam.
  Copy and cover art are set in Customize → Music Pages; with no cover
  uploaded the theme draws one. Shown only on top-level music pages.
- **Preview track in the hero**: SoundCloud's player under the cover and
  copy, labelled "Preview from the album · Buggin · Track 8". The track
  URL and label are in Customize → Music Pages; short on.soundcloud.com
  share links are followed server-side to the full soundcloud.com address
  the player needs (tracking parameters dropped, cached for a week, short
  link used as-is if the lookup fails).
- **"Follow the E.T. on SoundCloud" band** (`template-parts/music/soundcloud-cta.php`)
  closes every music page. Both SoundCloud buttons stay hidden from visitors
  until the profile URL is set in Customize → Music Pages; until then admins
  see a link to that setting instead.
- **Spotify and YouTube** sit beside SoundCloud: brand-coloured buttons in the
  album hero and outline chips in the follow band. Their URLs default to
  the E.T.'s artist page and channel, SoundCloud's to the E.T.'s profile,
  and each can be changed (or emptied to hide it) in Customize → Music Pages. Platforms are defined once in
  `infinity_music_platforms()`. Without a SoundCloud URL the band reads
  "Follow the E.T." and leads with the other two.
- **Official logos, badge-style buttons** (`assets/img/brands/`): SoundCloud,
  Spotify and YouTube marks are now the official logos, bundled as SVG files
  from Simple Icons (CC0) and inlined so each button can colour its mark.
  Buttons are app-store-style badges with a small verb over the platform
  name ("Follow on / SoundCloud"): white cloud on SoundCloud orange with a
  slow beacon ring, Spotify's green logo on black, YouTube's red logo on
  white. All glow in their brand colour and catch a light sweep on hover;
  motion is off under reduced-motion.

## 3.4.0

- **Property buttons wear their own brands** (`header.php`,
  `inc/icons.php`): the two header CTAs now carry each property's real
  artwork. Parker's Physics is back to the blue/orange nebula "P", replacing
  the line transcription, which lost the glow and soft edges that make the
  mark read at button size. Explore the Universe 2175 swaps its theme-drawn
  planet for the crystal ETU wordmark from the ETU site's own repo. Labels are
  set in Orbitron, uppercase and tracked.
- Buttons are a size up: 52px tall, with a nebula face for Parker's and
  deep-space cyan for ETU. On phones they shrink to marks only, sized so the
  menu button still fits the bar from 375px up, as before.
- The "Mega CTA" block no longer overrides the ETU header button's padding.
  That override was what made it taller than its neighbour on mobile.

## 3.3.1

- **A "send me a test email" button on the Subscribers screen**
  (`inc/mailer.php`): the signup flow turns out to be a poor way to test a
  mail transport. With confirmed opt-in the first message is a confirmation
  rather than a welcome; an address that is already subscribed is deliberately
  sent nothing at all; and neither of those looks any different from a broken
  API key. The button exercises the transport on its own and reports what came
  back — accepted, or the exact reason Resend refused. Admin-only, nonce-checked.
  The screen also states the From address it would send as, since a From on an
  unverified domain is the failure people hit first.

## 3.3.0

- **Subscriber email actually arrives** (`inc/mailer.php`): WordPress hands
  every `wp_mail()` to PHP's `mail()`, which on shared hosting is an
  unauthenticated message from an IP the receiving side was never asked to
  trust — it leaves, and it lands in spam, and nothing reports an error. A
  `pre_wp_mail` transport now posts to Resend's HTTP API instead. No call site
  changed: every existing `wp_mail()` keeps working and simply starts
  arriving. With no key configured the filter returns null and WordPress uses
  its own transport, so an unconfigured site behaves exactly as before rather
  than silently sending nothing. Attachments deliberately fall through too —
  the theme sends none, and quietly dropping one is worse than being slow.
  The key comes from `INFINITY_RESEND_API_KEY` in `wp-config.php`, with a
  Customizer field as a fallback; failures are recorded and surfaced on the
  Subscribers screen, because a silent mail failure needs somewhere to be seen.

- **Addresses are confirmed before anything is sent to them**
  (`inc/subscribe.php`): the signup endpoint is public, so it would previously
  mail a welcome to any address anybody typed into it — a way to spend a
  sending domain's reputation on other people's spam complaints. Signup now
  parks the address as `pending` and sends a confirmation link; the welcome
  goes out when that link is clicked. Confirm links are namespaced into the
  HMAC so they cannot be replayed as unsubscribe links or the reverse, and the
  empty namespace still hashes exactly what the old scheme hashed, so every
  unsubscribe link already sitting in an inbox keeps working. If the
  confirmation cannot be delivered the signup is recorded anyway — stranding
  someone behind a link they will never receive is the worse failure.
  `add_filter('infinity_subscribe_double_optin', '__return_false')` restores
  the old behaviour.

- **The subscribe band no longer renders twice on the sign-up page**
  (`inc/subscribe.php`): the footer renders it on every page and the sign-up
  page also carries `[infinity_subscribe]`, so that page showed the identical
  form twice. The `#subscribe` anchor now goes to whichever band renders
  first, so suppressing the footer copy does not take the anchor off the page
  with it, and two shortcodes on one page cannot duplicate the id.

- **`.screen-reader-text` is defined by the theme** (`style.css`): four
  templates use it and none of them defined it. It looks right today only
  because WordPress's block-library stylesheet happens to carry a definition —
  a stylesheet this site's asset optimiser is free to drop, at which point a
  stray "Email address" label appears in the middle of the subscribe form.
  Includes the `:focus` reveal, so skip links behave.

- **Sign-up page and its states** (`inc/subscribe.php`, `assets/js/subscribe.js`,
  `style.css`): the in-content band now answers "what do I get?" — cadence,
  what arrives first, what happens to the address. The three "yes" answers are
  distinguished rather than all reported as "Subscribed", since telling
  somebody they are subscribed when they still need to confirm costs a
  subscriber; re-signing up an address that is already confirmed no longer
  counts as a funnel conversion. Email links land on a banner at the top of
  the body: confirmed, expired-link, and unsubscribed. That last one has been
  redirected to since the feature shipped and never rendered anything, so
  one-click unsubscribe has always dropped people on a home page that gave no
  sign it had worked.

- **Dropped a deprecated call** (`inc/subscribe.php`): subscriber lookup used
  `get_page_by_title()`, deprecated in WordPress 6.2.

## 3.2.0

- **Subject accents on the top level of the navigation** (`style.css`,
  `functions.php`, `inc/icons.php`): each top-level item now carries a
  `nav-tone-*` class naming its subject, which sets a `--nav-accent` the chip,
  its icon, and its whole dropdown panel read from — so hovering Yoga turns
  that branch saffron and the section you are on keeps its colour whether or
  not the pointer is near it. The tone comes from `infinity_nav_icon_for()`
  rather than a second keyword table, so the icon and the colour cannot drift
  apart. Only hover, focus and the open/current states take colour: a nav
  where every chip is permanently coloured has nothing left to say which one
  is active. The panel's pointer arrow and its open-sweep highlight are tinted
  too, since leaving either on the shared accent is what makes a tinted panel
  look mismatched rather than themed.

- **Project, om and music icons** (`inc/icons.php`): Elliot's Projects, Yoga
  and Music all fell through to the default spark, because the keyword map had
  no entry for any of them. Adds a layered-stack project mark, beamed eighth
  notes, and a Devanagari om traced against the real glyph — two bumps facing
  right off a shared spine, the lower bowl much the larger, and the tail
  leaving at mid-height to hook down-right, with the crescent and bindu above
  the tail rather than the bowl. There is deliberately no bare `om` keyword:
  the haystack includes the item's URL and every URL here ends in `.com`,
  which would have handed the whole navigation the same symbol.

- **Steam wishlist card sized for wide screens** (`style.css`): the widget
  lays itself out for 646px and `steam-fit.js` scales it to whatever column it
  is given, so a 500px column was rendering it at 0.72 — small, and soft
  wherever it had been downscaled. The extra width now comes from the section
  rather than from the copy beside it: the hero container opens past its usual
  1280px, so at 1480px the copy column goes 684px to 724px while the widget
  goes 0.72 to 0.91, and at 1700px the widget reaches its native size with the
  copy at 736px. Both columns grow; neither pays for the other.

- **The event horizon is black** (`assets/js/blackhole.js`): the broad bloom
  around the photon ring was commented "outside the silhouette" but was never
  masked by it, so it painted over the void and the hole rendered as a muddy
  brown disc — most visible in light mode, where it sat on a pale page. Masked,
  and the silhouette's opacity raised, the hole is now the black it is supposed
  to be.

- **Gravitational lensing of the background sky** (`assets/js/blackhole.js`):
  stars are sampled at their true angle rather than their apparent one
  (`beta = theta - thetaE^2/theta`), which drags the sky inward and stacks it
  against the photon ring, brightened by the tangential stretch `theta/beta`
  that is what turns those stars into a rim instead of merely moving them.
  The field fades just before `beta` collapses, where neighbouring pixels
  would fall into one hash cell and a magnified star would stop being a point
  and become a visible block. Adds the second-order photon image as well — the
  light that looped the hole once more before escaping, landing just inside
  the primary ring and far thinner, which is what makes the ring read as a
  stack of images rather than a circle somebody drew.

- **The disk is a slab, not a sheet** (`assets/js/blackhole.js`): the disk
  had no vertical extent at all — it was one plane, sampled once. It is now
  integrated over three heights through a scale height that flares with
  radius, so the outer disk is thick and the inner disk is thin. The
  geometry is one line: `squash` is the foreshortening, so `sinE = 1/squash`
  is the sine of the viewing elevation and reading the disk at height `h`
  means sampling the plane at `uv.y - h*cosE`. From ~17 degrees above the
  plane the top of the slab is the near face, so the layers are integrated
  front to back and each absorbs the ones behind it; that self-occlusion is
  what stops the stack reading as three stacked sheets and starts it reading
  as a body. The near/far split widens with the scale height too, or a thick
  disk would still cross the hole on an infinitely thin line.

  Slice count is a quality knob baked into the shader source, since WebGL1
  needs a constant loop bound — three on desktop, two on small screens and
  for the second disk on the Parker's band, matching how the particle swarm
  already scales. `k` stays symmetric about the midplane and the vertical
  weights are normalised from the count, so dropping a slice changes neither
  the disk's tilt nor its brightness.

- **The horizon stays black while feeding** (`assets/js/blackhole.js`): two
  more terms were painting over the silhouette. The shock ring thrown outward
  on a click was unmasked while the jet beside it in the same block was
  masked, and the scene halo was unmasked as well — together they turned the
  hole tan in exactly the state that is meant to be most dramatic. Nothing
  escapes a black hole, including the parts of this scene that are drawn
  after it.

- **The disk tips, precesses and warps** (`assets/js/blackhole.js`): the disk
  plane was fixed, so the only motion in the scene was the pattern flowing
  through it. It now has a real orientation in 3D. The whole map from screen
  to disk plane collapses to *rotate by −phi, then divide one axis by
  sin(elev)* — the old constant `squash` was exactly the `1/sin(elev)` of
  that, with `phi` pinned at 90°, which is why generalising it cost almost
  nothing. `elev` breathes, so the disk opens toward the viewer and closes
  again; `phi` precesses, so the high point of the rim walks around the hole.
  Because Lense-Thirring precession falls off steeply with radius, `phi` is a
  function of `r` as well as `t`: the inner disk leads the outer one and the
  plane twists rather than tipping rigidly — a warp, not a rocking plate.

  Everything keyed to the old fixed axes had to move with it or a turning
  disk would have kept its highlights pinned to the screen: Doppler beaming
  is now measured along the line of nodes, and the near/far split, the
  vertical shading and the lensed far-side arc all key off the tilt azimuth.
  A height above the midplane displaces along that azimuth too, not straight
  up-screen. The jets are deliberately left alone — they ride the hole's spin
  axis, which is the axis the disk precesses around, so the disk wobbles and
  the beams hold still. The scene's own cant is now constant, since rocking
  the frame swung the starfield and the photon ring with it, which is not
  something a precessing disk does to the sky.

- **The far side is lensed over the hole, and the cross-section is a torus**
  (`assets/js/blackhole.js`): the disk's silhouette is now geometry rather
  than decoration. Rays are traced backwards, bent toward the axis at
  closest approach by the weak-field `2Rs/b`, and *then* intersected with the
  disk plane — so the far side, which sits behind the hole, arrives lifted
  and curls up over it and back under, which is what a real accretion disk
  looks like. The bend ramps in only on the far side; on the near side it is
  zero and the whole thing collapses exactly to the previous straight-line
  intersection. Verified against the full ray-plane derivation across three
  inclinations, three azimuths and four deflections: max error 3.5e-13, and
  at zero deflection it reproduces the old projection bit for bit.

  The deflection cap is load-bearing, not cosmetic. `2Rs/b` runs away at the
  photon sphere, and the harder the bend the deeper inside the ISCO the far
  side samples, which opens a dead band between the ring and where the lensed
  disk begins — 0.126 in screen radius at the first value tried, against a
  ring at 0.148. At 0.34 that band is ~0.05, tight enough to read as the
  inner shadow it physically is, while the far side is still compressed from
  a radius of ~0.98 to ~0.33.

  The cross-section changed with it: a slab of constant thickness is not what
  a thick disk looks like, so the half-height now swells in the middle and
  thins toward both edges — an ellipse in the (r, z) plane, skewed fatter
  outward because disks flare. Lifting the far side into view also exposed
  far more of the cool outer disk than the foreshortened version ever did, so
  the colour ramp moved outward to match, and the painted far-side arc is
  back to being a little extra glow on the ring rather than a stand-in for a
  curl the geometry now does itself.

## Unreleased

- **Deploy pipeline gated and verified** (`.github/workflows/deploy.yml`):
  the WP Engine deploy is now three stages — validate, deploy, verify. Nothing
  reaches the server until the tree parses: `php -l` over every PHP file,
  `node --check` over every script, a brace-balance check on `style.css`, and
  a check that `Version:` and `INFINITY_VERSION` agree, since rsync will
  happily ship a parse error and a parse error on a live WordPress install is
  a white screen for every visitor. Changing an asset without bumping the
  version now warns, because assets are enqueued with `?ver=` and returning
  visitors would otherwise keep their cached copies. After deploying, the
  homepage is polled until it actually serves the new version, so a deploy
  that quietly changed nothing can no longer report success. A failed run
  writes a summary naming the fix — the two runs before this both died on
  `Permission denied (publickey)` and said nothing about why. Also adds an
  optional Cloudflare purge when its secrets are present, a `wpe-deploy`
  concurrency group so two deploys can never overlap on the live theme
  directory, an install-name input for `workflow_dispatch`, and
  `actions/checkout@v5` to clear the Node 20 deprecation

## 3.1.0

- **Mobile and touch pass** (`style.css`, `assets/js/blackhole.js`): four
  things were broken on touch and are now fixed. Hover states stuck — a tap
  synthesises a `:hover` that persists until you tap elsewhere, leaving
  buttons floating and chips lit; motion now answers `:active` behind
  `(hover: none)` guards. Dropdown panels were unreachable on a touch tablet,
  where the only way in was hovering; the submenu toggle now appears on any
  coarse pointer and opens the panel by tap. The black hole fired its jets on
  `pointerdown`, so every swipe through the hero triggered a feeding event;
  it now needs a real tap, judged on travel accumulated during the gesture
  rather than on a `pointerup`'s own coordinates. And touch targets were
  under size — the theme toggle was 46x20 and the drawer's submenu toggle
  32x32, both now at least 44px
- **Three mobile-nav bugs fixed**: submenus in the drawer were unopenable
  between 769px and 1024px, because the toggle was still hidden at the old
  breakpoint after the drawer moved to 1024px; with Sticky Header on, the
  drawer's own overlay covered the drawer, since a fixed header with a
  z-index makes a stacking context the nested drawer cannot escape, so every
  tap landed on the scrim; and drawer rows sized themselves to the longest
  label instead of the panel, because the header lays `.main-navigation` out
  as a row and the drawer inherited it
- **Lighter on phones**: the hero's spark swarm drops from 720 points to 170
  below 620px, and backdrop blur — which re-samples everything behind it on
  every frame it moves — is dropped from the sticky header and dropdown
  panels at phone widths, keeping the translucency
- **Sticky header collapses on scroll** (`style.css`,
  `assets/js/navigation.js`): with Sticky Header enabled, the two-row header
  compacts from 149px to 90px past the first inch — the tagline folds away,
  the logo steps down, the theme toggle moves alongside the wordmark and
  every row tightens. It stays two rows; going single-row would mean
  dropping the nav's icons or the buttons' labels. Sustained downward
  scrolling tucks it away entirely and scrolling back up returns it, now
  driven by accumulated travel rather than per-frame deltas so a trackpad
  wobble no longer makes it flicker. It stays pinned while the mobile drawer
  is open or the keyboard is focused inside it. Three stale-measurement bugs
  fixed alongside: the body's top padding was measured once at load, so it
  went wrong on any resize across the 1024px line and after a late webfont;
  anchor jumps offset by the expanded height and so overshot, leaving a gap;
  and the focus call after a smooth scroll dragged the target back under the
  header, because a plain `focus()` scrolls on its own terms
- **Nav items are dropdown triggers** (`functions.php`, `inc/icons.php`,
  `style.css`): every primary-menu item now carries an icon matched to its
  label, and items with children carry a caret. Panels spring down from
  their trigger with a notch tying the two together, rows stagger in behind
  the panel, a highlight sweeps the face once on open, and the trigger sits
  down flat and squares its bottom corners so chip and panel read as one
  surface. Rows grow an accent bar and slide on hover. The gap between chip
  and panel is the panel's own padding, so the pointer never crosses dead
  space on the way down. Items with no children get no caret — a chevron
  over nothing is a promise the nav can't keep
- **Header goes two rows on desktop**: measured, not guessed — five pillar
  labels with icons and carets come to ~900px, branding ~430 and the two
  labelled CTAs ~400, so ~1750px of content cannot share one row on a 1440
  laptop. The nav now owns a full row, which fits it at 1024px with room to
  spare, and both CTAs keep their labels across the whole desktop range
  instead of collapsing at 1360px. A longer menu wraps to a second line
  rather than pushing the header off screen
- **Real Parker's Physics logo** (`inc/icons.php`,
  `inc/property-promos.php`, `assets/img/parkers-physics-logo.png`): the
  drawn stand-in is replaced by the actual mark — the vector transcription
  from that project's own repo for the inline nav icon, and its 256px raster
  bundled for the promo card, which also drops the per-pageview call to
  Google's favicon resolver
- **Navigation rebuilt around the property CTAs** (`header.php`, `style.css`,
  `inc/icons.php`, `assets/js/navigation.js`): the header now reads
  brand | nav | actions, with the CTAs grouped and a Parker's Physics button
  added beside the Explore the Universe one. Both carry a marketing brand
  mark, both are physical buttons — a solid lip under the face, a lift on
  hover and a press down onto the lip on click — and the nav items get a
  quieter version of the same so they read as pressable without competing.
  Two overflow bugs fixed on the way: the header spilled past the viewport
  between 768px and 1024px (the drawer now takes over below 1024px, in step
  with `navigation.js`), and on phones the site tagline made the branding
  wider than the screen, pushing the menu button off it entirely
- **Black hole cursor affordance**: the hero backdrop switches to a
  crosshair once the pointer is close enough for a click to do something.
  Scoped to the bare backdrop, so hero copy stays readable and selectable
  and links still read as links
- **Interactive black hole** (`assets/js/blackhole.js`): the hero scene now
  answers the pointer. Hovering stirs the plasma — a finer turbulence layer
  rides the filaments, the disc puffs up, doppler beaming hardens and
  differential rotation spins up, all ramping with proximity to the hole.
  Clicking anywhere in the hero triggers a feeding event: the disc flares,
  most of the spark swarm drops onto inspiral orbits, a shock ring runs
  outward and collimated relativistic jets fire from both poles, decaying
  over ~4s. Rotation runs off an accumulated `u_spin` clock so rate changes
  never teleport the disc's phase; the hover and jet passes sit behind
  uniform branches so an untouched hero costs what it always did.
  Interaction is skipped under `prefers-reduced-motion`
- **Hero light mode restored** (`style.css`, `assets/js/blackhole.js`,
  `front-page.php`): the front-page black-hole hero was pinned to the dark
  palette in both modes, so the light/dark toggle appeared to do nothing at
  the top of the page. Only the tag globe stays deliberately dark now. The
  hero restages for daylight rather than inverting — the event horizon stays
  black, the shader re-casts the accretion disk as pigment (`u_light`), the
  starfield drops out, sparks composite over the page instead of adding
  light to it, and the wordmark swaps polished chrome for dark metal. The
  Parker's Physics disk sits on its own dark backdrop art and keeps the
  night palette in both modes

- **Site & Speed analytics (RUM)** (`inc/analytics-rum.php`,
  `assets/js/rum.js`): first-party, anonymous, cookieless real-user
  monitoring — pageviews, sessions, Core Web Vitals (LCP/CLS/INP/TTFB/FCP),
  scroll depth, engaged time, per-page exit/drop-off rates, referrers,
  device split, outbound clicks, subscribe funnel. New admin dashboard at
  **Analytics → Site & Speed**; 90-day retention, logged-in users excluded
- **Welcome email** for new (and returning) subscribers — branded HTML with
  recent-post "start here" links and property links; filterable via
  `infinity_welcome_email_subject` / `infinity_welcome_email_body`
- **Sign-up linking**: footer subscribe band now carries the `#subscribe`
  anchor (link any "Sign up" CTA to `/#subscribe`), new
  `[infinity_subscribe]` shortcode embeds the form on any page (e.g.
  `/sign-up/`), subscribe JS handles multiple forms and focuses the email
  field on arrival via anchor
- **SEO cleanup** (from the 2026-07-18 Search Console audit): noindex tag and
  post-format archives; remove tag/format taxonomies and the users provider
  from the XML sitemap; noindex utility pages and drop them from the page
  sitemap; `X-Robots-Tag: noindex, follow` on feeds; 301
  `/subjects/nutrition/ → /nutrition/` and `/subjects/patanjali-2/ →
  /patanjali/`; deduplicate the robots.txt `Sitemap:` line and strip stray
  `Crawl-delay`
- New `tools/audit-links.py` — sitemap + internal-link audit crawler
- Documentation refresh (README, CHANGELOG, install/quickstart corrections)

## 3.0.0

- 3D logo orbit swarm around the header logo
- Automatic light/dark theme switching by local clock, with manual toggle
- Steam widget responsive fit

## 2.9.0

- Parker's Physics stage restack
- Weather-sim marketing content, rotating Earth
- Broader content-pillar slug matching

## 2.8.0

- Cosmic Parker's logo animation
- Rotating, deduplicated homepage sections

## 2.7.0

- Custom icon set (`inc/icons.php`) — hand-drawn stroke icons replacing emoji
- Parker's Physics hologram
- Auroracle + roadmap teasers

## 2.6.0

- Feature highlight grids for Parker's Physics and Telford Landscaping

## 2.5.0

- ETU teaser video in the game band and preview card

## 2.4.0

- Reliable ETU marketing art: CDN cascade with bundled key-art fallback

## 2.3.0

- Built-in blog subscriptions (`inc/subscribe.php`): subscriber CPT,
  rate-limited REST signup, email on publish, footer subscribe band

## 2.2.0

- Earth-sim spotlight band, big CTAs
- 3D category tag globe

## 2.1.0

- Property logos, ETU card fix
- Orbitron display type, hotter racer palette

## 2.0.0

- Orbital particle tails
- Hero Steam widget
- Live property previews

## 1.9.0

- Neon edge tracers on the wordmark
- Mega CTA
- Steam widget + UTM analytics on outbound links

## 1.8.0

- 3D accretion disk with occlusion compositing and GPU spark particles

## 1.7.0

- Data-driven SEO tuning from Search Console

## 1.6.0

- SEO layer: sitemap pointer, canonicals, breadcrumbs, JSON-LD, related posts
- Cinematic beveled wordmark, shader upgrades

## 1.5.0

- Hero wordmark swept into a hot accretion disk

## 1.4.0

- Phased animation for the site logo, performance pass

## 1.3.0

- Black hole hero shader, single animated header logo

## 1.2.0

- Unified property linkage: widgets, post sidebar, dual CTAs

## 1.0.0 – 1.1.x

- Initial platform: WordPress theme + React/Vite frontend for interactive
  astrophysical simulations
- Custom post types (Simulations, Blueprints, Challenges), user roles,
  subscription system with Stripe/WooCommerce, analytics dashboard,
  performance monitoring, Ammo.js physics engine, navigation and UX
  enhancements, editorial light mode
