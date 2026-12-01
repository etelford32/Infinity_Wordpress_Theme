# SEO metadata review — December 1, 2026

These are genuine Chromium screenshots of the changed Infinity theme running
in an isolated WordPress 7.1.5 / PHP 8.3.37 installation. The ETU article,
account, timestamps and settings are local review fixtures. They do not show
a production deployment or changes to the live article.

## Screenshots

| View | Capture |
| --- | --- |
| WordPress block editor, all SEO fields | [Desktop](editor-desktop.png) |
| WordPress block editor, title and description | [Mobile](editor-mobile.png) |
| WordPress block editor, image and schema controls | [Mobile](editor-mobile-social.png) |
| Appearance → Customize → SEO & Social Sharing | [Desktop](customizer-desktop.jpg) |
| Rendered sample article | [Desktop](article-desktop.jpg) · [Mobile](article-mobile.png) |

The [extracted metadata example](metadata-example.json) contains the values and
parsed JSON-LD read from the rendered sample article's head. Its localhost URLs
identify the isolated test site.

In current WordPress versions, open the **Meta Boxes** drawer to reveal the
**SEO & Social Sharing** panel below the block editor. The theme also registers
the panel for the Classic editor.

## Verified behavior

- Entered distinct SEO and social text through the block editor, selected an
  attachment through the Media Library, selected Blog post schema, saved, and
  reloaded the editor to verify persistence.
- Cleared the text, image and schema overrides through the editor, verified
  that the saved keys were removed and automatic values returned, then restored
  the review values.
- Saved the homepage description, default sharing image and X username through
  the local Customizer.
- Parsed the rendered article's actual head: one meta description, one Open
  Graph title, explicit Twitter Card tags, and valid WebSite, WebPage,
  BlogPosting and breadcrumb JSON-LD. The SEO title retained WordPress's site
  suffix while the social title remained independent.
- No JavaScript page errors were reported in the browser flow. The rendered
  article had no horizontal overflow at a 390-pixel viewport.
- Real WordPress integration tests passed **81 assertions** on PHP 8.3.37,
  including author/date accuracy, query independence, pagination, escaping,
  protected content, editor permissions, provider ownership, and existing
  video/ETU/Parker integrations. Existing GA4 tests also passed: **26 tests**.

The pull request's **SEO metadata integration** workflow separately verifies
WordPress 6.0 / PHP 8.0 and the latest WordPress / PHP 8.3 using MySQL.
Its status and logs are the source of truth for those runs.

## Running the integration checks

Use a disposable WordPress installation with Infinity activated:

    INFINITY_SEO_TESTING=1 WP_TEST_ROOT=/path/to/disposable/wordpress \
      php tools/seo-metadata-test.php

The script creates and removes fixtures and temporarily changes options.
It must not run against the production database.

## Review gate

This work remains on a draft feature branch. Merging the default branch can
trigger the existing production deployment workflow. Merge and deployment
require Elliott's approval after reviewing the screenshots.

The live homepage and Survival Mode article were observed without these tags
before this change. Public HTML did not establish why the old PHP emitters
were suppressed. The new provider controls expose plugin detection and allow
an explicit owner; production output still needs a fresh source check after
an approved deployment.
