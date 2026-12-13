# 🌌 Infinity WordPress Theme

**Version:** 3.23.0
**Author:** Elliot Telford
**License:** GPL v2 or later
**Live site:** [elliottelford.com](https://elliottelford.com)

Infinity is the custom WordPress theme powering elliottelford.com. It started
as a distributable theme for interactive astrophysical simulations and has
grown into a full site experience: a cinematic Three.js/WebGL front page, a
cross-promotion hub for the Telford properties, a fast classic-PHP blog with a
hand-rolled SEO layer, built-in email subscriptions, and an optional headless
React frontend for running physics simulations.

## ✨ What the theme does today

### Front page experience
- 🕳️ **Black hole hero** — WebGL accretion-disk shader with occlusion
  compositing and GPU spark particles (`assets/js/blackhole.js`), a beveled
  SVG wordmark with neon edge tracers, and a 3D logo orbit swarm
  (`assets/js/logo-orbits.js`). Follows the light/dark toggle, and answers
  the pointer: hovering stirs the disc, clicking triggers a feeding event
  that fires relativistic jets from both poles
- 🛰️ **Property strip** — live preview cards for the three external
  properties: *Explore the Universe 2175* (Steam game), *Parker's Physics*,
  and *Telford Landscaping*, with logos, key art, and an ETU teaser video
  (CDN cascade with bundled fallback art in `assets/img/`)
- 📰 **Editorial bands** — featured article, rotating deduplicated content
  pillars, latest posts
- 🎮 **Steam integration** — hero Steam store widget (auto-fit via
  `assets/js/steam-fit.js`), header CTA, and UTM-tagged outbound links
- 🌐 **3D category tag globe** — rotating globe of site categories
  (`assets/js/tag-globe.js`)

### Site-wide
- 🌗 **Four visual modes** — Dark Cosmic (default), Light Playful, Science
  Mode light/dark — plus automatic light/dark switching by local clock with a
  manual toggle in the header (`assets/js/theme-toggle.js`)
- 📌 **Collapsing sticky header** — enable *Sticky Header* in the Customizer
  and the header compacts to ~60% height past the first inch of scroll, then
  tucks away on sustained downward scrolling and returns on the way back up
- 🧭 **Dropdown navigation** — every primary-menu item carries a matched
  icon and, where it has children, a caret; panels spring down with a
  notch, staggered rows and a sweep highlight. Icon matching is filterable
  via `infinity_nav_icon_map` / `infinity_nav_icon`
- 🎛️ **Property CTAs in the header** — Parker's Physics and Explore the
  Universe 2175 as raised buttons carrying each property's own logo and an
  Orbitron label, lifting on hover and pressing down on click
  (`infinity_brand_mark()` in `inc/icons.php`; set `infinity_parkers_logo` /
  `infinity_etu_logo` to swap in other artwork)
- ✒️ **Custom icon set** — hand-drawn 24×24 stroke icons with a cyan→violet
  gradient and soft glow, replacing stock emoji (`inc/icons.php`,
  `infinity_icon('earth')`)
- 📧 **Built-in blog subscriptions** — no plugin needed. Subscribers are a
  private CPT, signups go through a rate-limited REST endpoint with a
  honeypot, new subscribers get a branded welcome email, publishing a post
  emails every active subscriber, and the subscribe band renders in the
  footer (`#subscribe` anchor) or anywhere via the `[infinity_subscribe]`
  shortcode (`inc/subscribe.php`)
- 📈 **Site & Speed analytics (RUM)** — anonymous, cookieless real-user
  monitoring: pageviews, sessions, Core Web Vitals (LCP/CLS/INP/TTFB/FCP),
  scroll depth, engaged time, exit/drop-off rates per page, referrers,
  device split, outbound clicks, and a subscribe funnel — all first-party,
  no external service, with a dashboard under **Analytics → Site & Speed**
  and 90-day retention (`inc/analytics-rum.php`, `assets/js/rum.js`)
- 🔎 **Audience & Journeys analytics** — the how and why behind the
  pageviews, from the same anonymous events: channels (search, social, AI
  assistants, email, your own sites...), sources and UTM campaigns,
  landing pages with bounce and next page, common journeys, site-search
  terms (zero-result searches flagged as content gaps), read-through by
  section and article, weekday × hour heatmap, new vs returning, device,
  time zone and language, and 404s with the pages linking to them. A
  "What stands out" list turns the period-on-period changes into plain
  sentences. **Analytics → Audience & Journeys** (`inc/analytics-audience.php`)
- 📈 **Analytics overview & funnel** — the top-level Analytics page
  shows traffic and conversion at a glance: headline tiles with
  sparklines and period-on-period change, a daily traffic chart against
  the previous period, the visitor funnel (arrived → engaged → went deep
  → converted) overall and per channel, project funnels (block seen →
  clicked through, Steam wishlists, placements), the newsletter funnel,
  and landing pages ranked by conversion. A "Traffic & funnel" widget puts
  the last 7 days on the WordPress Dashboard. (`inc/analytics-overview.php`)
- 🌐 **All your sites in one trend** — with the GA4 rollups' service
  account key in wp-config.php (`define('INFINITY_GA_SERVICE_ACCOUNT', '…')`),
  the Analytics overview and Dashboard widget add daily GA4 numbers for
  Parker's Physics, Explore the Universe 2175 and Telford Landscaping
  beside elliottelford.com (`inc/analytics-network.php`)
  The **GA4 key on WP Engine** workflow (`.github/workflows/wpengine-ga-key.yml`)
  writes that line for you from the existing `GA_SERVICE_ACCOUNT_KEY` secret
  over the deploy key's SSH connection, checks WordPress still boots (and
  puts the old wp-config.php back if not), then reports per site whether
  Google answered. It runs once when merged; re-run it from Actions after
  rotating the key.
- 🩺 **Search & SEO** — a health check that flags what holds search
  traffic back, each item with a button straight to the fix: metadata
  switched off, search engines discouraged, no homepage description or
  share image, posts without a written description, images without alt
  text, titles too long for results, thin pages, and thin or near-duplicate
  categories, all ordered by traffic. With Site Kit's Search Console
  connection it adds opportunities: pages with a low click rate for their
  position, queries just off page one, pages losing clicks, and searches
  you appear for without a page to match (plus on-site searches that found
  nothing). **Analytics → Search & SEO** (`inc/analytics-seo.php`)
- 🪧 **In-article project cards** — one card partway down each post for
  the project that fits it, chosen from its categories and tags: Parker's
  Physics for physics and astrophysics (linking the matching simulation),
  Explore the Universe 2175 for fiction, game-dev and music posts (with the
  Steam wishlist button), Telford Landscaping for landscaping posts, and a
  small "also by the author" card with all three for everything else.
  Topic lists, the fallback and an on/off switch are under
  Customizer → In-article project cards; each post has a "Project card"
  box to choose or turn it off, and `[project_card]` places it by hand.
  Links are tagged `article_card`, so the Analytics funnels and GA4 rollups
  report the cards as their own placement. (`inc/article-projects.php`)
- 🧭 **Navigation options** — sticky header, breadcrumbs, back-to-top button
  (all toggleable in the Customizer)
- 🔎 **Quick search** — `/`, Ctrl/⌘+K or the header button opens
  search-as-you-type over posts, pages, projects and topics, with keyboard
  navigation; a plain link to the search page without JS
  (`inc/quick-search.php`)
- 🌍 **Living Earth simulations** — `[parkers_sim]`, `[parkers_sims]` and
  `[climate_loop]` feature Parker's Physics' Inner Earth, Glacier Watch and
  Pollution Lab inside articles: cards that can run the live simulation in
  place, and a climate feedback-loop diagram, all GA4/UTM-tagged
  (`inc/parkers-sims.php`, see `LIVING_EARTH_CAMPAIGN.md`)
- 🪐 **Parker's Physics hub** — a page with the slug `parkers-physics`
  becomes the on-site home for Parker's Physics: live space-weather and
  earthquake readouts, the filterable 63-simulation catalog (generated by
  `tools/build-parkers-catalog.py`), audiences, articles and sign-up
  (`page-parkers-physics.php`, `inc/parkers-hub.php`)
- 🚀 **Explore the Universe 2175 hub** — a page with the slug
  `explore-the-universe` becomes a cinematic game page: key-art hero, live
  demo countdown, trailer, pillars, showcase panels, Cyl, MEGABOT's boss
  gauntlet, factions, real-astrophysics tie-ins to Parker's Physics,
  posters, demo-day checklist and FAQ, all from the game's Marketing Kit
  (`page-explore-the-universe.php`, `inc/etu-hub.php`)
- 📖 **Reading tools** — "On this page" table of contents (inline, and
  pinned in the sticky sidebar on wide screens), copy-link anchors on every
  h2/h3, and a reading progress bar (`inc/reading-tools.php`)
- ⚡ **Speed** — per-template stylesheets (`assets/css/front-page.css`,
  `projects.css`, `bands.css`, `single.css`) minified at deploy
  (`tools/minify-css.py`), self-hosted variable fonts (`assets/fonts/`),
  prerendering of hovered links (`inc/speculative-loading.php`) and
  crossfading page transitions

### SEO layer (no SEO plugin required)
- **SEO & Social Sharing** controls in the post/page editor: SEO title, meta
  description, social title/description, Media Library image, and generated
  structured-data type. Empty fields use automatic values.
- Site-wide defaults in **Appearance → Customize → SEO & Social Sharing**:
  homepage description, sharing image, X / Twitter account, and visible
  metadata-provider status.
- Meta descriptions, complete Open Graph and X / Twitter tags, JSON-LD
  (WebSite, WebPage, BlogPosting/Article, BreadcrumbList), and paginated
  canonical URLs. Automatic mode yields to Yoast, Rank Math, AIOSEO, SEOPress,
  or The SEO Framework. Protected content is excluded. See the
  [metadata guide](docs/SEO_METADATA.md) for controls, fallbacks and verification.
- `noindex, follow` on thin views: date/author/search/attachment pages, tag
  and post-format archives
- Attachment pages disabled entirely; legacy attachment URLs 301 to the file
- Slimmed XML sitemap (`inc/seo-cleanup.php`): tag/post-format taxonomies and
  the users provider removed, utility pages (checkout, account, sign-up, …)
  excluded and noindexed
- `X-Robots-Tag: noindex, follow` on all feeds
- 301 redirects for known duplicate pages
  (`/subjects/nutrition/ → /nutrition/`, `/subjects/patanjali-2/ → /patanjali/`)
- robots.txt hygiene: single `Sitemap:` line, stray `Crawl-delay` stripped
- `tools/audit-links.py` — stdlib Python crawler that checks every sitemap
  URL and internal link, reporting non-200s with their source pages:

  ```bash
  python3 tools/audit-links.py https://elliottelford.com --out audit-report
  ```

### Simulations platform (optional)
The original headless simulation stack is still here and activates
progressively:
- 🎮 **Custom post types** — Simulations, Blueprints, Challenges, with
  difficulty/category/engine taxonomies and JSON config meta
- 🔌 **REST API** — `/wp-json/infinity/v1/` endpoints for access checks, run
  tracking, user stats, blueprint voting and forking
- 💎 **Subscriptions** — free tier with daily simulation limits, premium via
  Stripe (keys in the Customizer, webhook handlers in `inc/stripe-api.php`);
  WooCommerce integration loads automatically if WooCommerce is active
- 📊 **Analytics dashboard** — simulation sessions, user activity, and
  admin reporting (`inc/analytics-dashboard.php`)
- ⚛️ **React frontend** — Vite + React 18 + TypeScript + React Three Fiber
  app in `frontend/`, with Cannon.js/Ammo.js physics; WPGraphQL extensions
  load automatically if WPGraphQL is active

## 📋 Requirements

- **WordPress:** 6.0 or higher
- **PHP:** 8.0 or higher
- **Plugins:** none required. Optional integrations light up automatically:
  - **WooCommerce** (+ Subscriptions) — e-commerce subscription flow
  - **WPGraphQL** — headless GraphQL API for the React frontend
  - **Yoast / RankMath / AIOSEO** — if present, the theme's canonical,
    breadcrumb, and JSON-LD output defers to them
- **Node.js 18+** — only if you build the optional React frontend

## 🚀 Installation

```bash
git clone https://github.com/etelford32/Infinity_Wordpress_Theme.git
mv Infinity_Wordpress_Theme /path/to/wordpress/wp-content/themes/infinity
```

Or zip the repo and upload via **Appearance → Themes → Add New → Upload
Theme**, then activate **Infinity**. Activation registers the custom post
types, user roles, and analytics tables.

The folder name does not have to be `infinity`. A zip downloaded from a
GitHub branch unpacks to `Infinity_Wordpress_Theme-<branch>`, and WordPress
is happy to run it under that name — so if you have more than one copy
installed, check **Appearance → Themes** for which one is actually active
before editing files over SFTP. The deploy workflow asks WordPress the same
question and ships into whichever directory is live.

### Email delivery

Subscriber email (confirmation, welcome, new-post notifications) is sent
through [Resend](https://resend.com). Without a key configured, WordPress
falls back to PHP `mail()`, which on most hosts leaves but lands in spam.

1. Verify your sending domain on Resend.
2. Add the key to `wp-config.php`:

```php
define('INFINITY_RESEND_API_KEY', 're_...');
define('INFINITY_MAIL_FROM', 'Elliot Telford <hello@elliottelford.com>');
```

The `From` domain must be the one you verified. If you cannot edit
`wp-config.php`, the same two values are in **Appearance → Customize →
Email delivery** — the constants win, and are preferable, because options
live in the database and the database gets exported and cloned.

Failures are not silent: the reason for the last one is shown on the
**Subscribers** screen.

New addresses must click a confirmation link before anything else is sent
to them. That protects the sending domain — without it, the public signup
endpoint will mail any address anyone types into it. To disable:

```php
add_filter('infinity_subscribe_double_optin', '__return_false');
```

The classic theme is fully functional with no build step. To build the
optional React frontend:

```bash
cd frontend
npm install
npm run build   # outputs to frontend/dist/, auto-enqueued when present
```

Detailed walkthroughs: [INSTALLATION.md](INSTALLATION.md) (full guide),
[QUICKSTART.md](QUICKSTART.md) (30-minute path).

## ⚙️ Configuration (Appearance → Customize)

| Section | Settings |
|---|---|
| Theme Mode | Dark Cosmic / Light Playful / Science light / Science dark |
| Steam & Properties | Steam store URL + label, ETU site URL, Parker's Physics URL, live-preview embed toggle, ETU band art override, ETU teaser video URL |
| Stripe | Publishable/secret/webhook keys, monthly & yearly price IDs, premium price |
| Navigation | Sticky header, breadcrumbs, back-to-top |
| Front Page | Band content sources (category slugs, counts, rotation) |

Menus: **Primary** (header) and **Footer**. Widget areas: Sidebar and Footer,
plus property-promo widgets (`inc/property-promos.php`) you can drop anywhere.

## 📁 Structure

```
Infinity_Wordpress_Theme/
├── style.css                  # Theme header + all classic CSS (4 visual modes)
├── functions.php              # Setup, enqueues, CPTs, Customizer, SEO layer
├── front-page.php             # The cinematic homepage (hero → bands → globe)
├── header.php / footer.php    # Animated logo, theme toggle, subscribe band
├── single.php, archive.php, page.php, search.php, 404.php, …
├── single-{simulation,blueprint,challenge}.php
├── template-app.php           # Full-screen React app template
├── inc/
│   ├── analytics-rum.php      # Site & Speed dashboard + RUM ingest
│   ├── analytics-audience.php # Audience & Journeys dashboard + insights
│   ├── analytics-seo.php      # Search & SEO: health scan + Search Console opportunities
│   ├── analytics-overview.php # Analytics overview (traffic + funnels) + Dashboard widget
│   ├── analytics-network.php  # GA4 for all four sites (trend, site cards)
│   ├── article-projects.php   # In-article project cards
│   ├── quick-search.php       # Search dialog + /search endpoint
│   ├── reading-tools.php      # TOC, heading anchors, progress bar
│   ├── speculative-loading.php  # Prerender rules for hovered links
│   ├── seo-cleanup.php        # Sitemap slimming, noindex rules, 301s
│   ├── subscribe.php          # Built-in email subscriptions
│   ├── property-promos.php    # Property cards + widgets
│   ├── icons.php              # Custom icon set
│   ├── analytics-dashboard.php
│   ├── api-endpoints.php      # /wp-json/infinity/v1/*
│   ├── stripe-api.php         # Checkout sessions + webhooks
│   ├── subscription-functions.php
│   ├── simulation-meta.php    # Simulation CPT meta boxes (no ACF needed)
│   ├── user-roles.php
│   ├── woocommerce-integration.php  # loaded only if WooCommerce active
│   └── graphql-extensions.php       # loaded only if WPGraphQL active
├── assets/
│   ├── css/                   # per-template sheets (front-page, projects, bands,
│   │                          # single, music, post-media); *.min.css built at deploy
│   ├── fonts/                 # Orbitron + Oxanium variable WOFF2 (SIL OFL)
│   ├── js/                    # blackhole, logo-orbits, tag-globe, theme-toggle,
│   │                          # property-previews, steam-fit, subscribe, rum, navigation,
│   │                          # reading-tools, quick-search
│   └── img/                   # bundled key art fallbacks
├── frontend/                  # Optional Vite + React + R3F simulation app
└── tools/
    ├── audit-links.py         # Sitemap + internal-link audit crawler
    └── minify-css.py          # Writes *.min.css during deploy
```

## 🔌 REST API

Base URL: `/wp-json/infinity/v1/`

| Endpoint | Method | Purpose |
|---|---|---|
| `/simulation/{id}/access` | GET | Can the current user run this simulation? |
| `/simulation/{id}/track` | POST | Record a run + duration |
| `/user/stats` | GET | Premium status, usage, remaining runs |
| `/blueprint/{id}/vote` | POST | Upvote/downvote a blueprint |
| `/blueprint/{id}/fork` | POST | Fork a blueprint config |
| `/search?q=` | GET | Quick search results (posts, pages, projects, topics); cacheable 5 min |

The subscribe endpoint (`inc/subscribe.php`) accepts public signups with
honeypot and rate limiting; `/rum` (`inc/analytics-rum.php`) ingests
anonymous performance/engagement beacons from `assets/js/rum.js`.

## 🌐 Deployment (elliottelford.com)

The live site runs on **WP Engine** behind **Cloudflare** with a minification
plugin. Deploy flow:

1. Merge to the default branch, deploy the theme to WP Engine.
2. **Purge all three cache layers** — minification plugin, WP Engine, and
   Cloudflare. Meta/robots changes are invisible until all three are purged.
3. Verify with the checks in `tools/audit-links.py` and spot-check curls
   (tag archives noindexed, feeds carry `X-Robots-Tag`, redirects fire,
   robots.txt has one `Sitemap:` line).

The React frontend (if used standalone) deploys to Vercel — see
[INSTALLATION.md](INSTALLATION.md).

## 🛠️ Development

```bash
# PHP: lint before committing
php -l functions.php && for f in inc/*.php; do php -l "$f"; done

# Frontend
cd frontend
npm run dev         # hot-reload dev server
npm run type-check  # TypeScript
npm run lint        # ESLint
npm run build       # production build
```

## 📖 Documentation

| File | What it covers |
|---|---|
| [QUICKSTART.md](QUICKSTART.md) | Fastest path to a running install |
| [INSTALLATION.md](INSTALLATION.md) | Full backend + frontend install guide |
| [STYLING_GUIDE.md](STYLING_GUIDE.md) | Colors, fonts, CSS variables, per-band styling |
| [CHANGELOG.md](CHANGELOG.md) | Version-by-version history |
| [PRODUCT_OUTLINE.md](PRODUCT_OUTLINE.md) | Original product vision (historical) |

## 📝 License

GNU General Public License v2 or later. Use it to make something cool, have
fun, and share what you've learned with others.

## 🙏 Credits

- **Three.js / React Three Fiber** — 3D rendering
- **Cannon.js / Ammo.js** — physics engines
- **WordPress** — CMS platform
- Built by Elliot Telford with Claude (Anthropic)

## 💬 Support

- **Issues:** [GitHub Issues](https://github.com/etelford32/Infinity_Wordpress_Theme/issues)
