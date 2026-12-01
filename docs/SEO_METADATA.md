# SEO and social sharing

Infinity can supply meta descriptions, Open Graph tags, X / Twitter Card tags,
and JSON-LD structured data from WordPress content and editable overrides.

## Site-wide settings

Open **Appearance → Customize → SEO & Social Sharing**:

- **Automatic** (default): Infinity supplies metadata unless it detects a
  supported SEO plugin. The panel names the detected provider.
- **Theme — Infinity**: use Infinity explicitly. Disable overlapping output in
  another SEO plugin before choosing this mode; the theme does not turn that
  plugin off for you.
- **Off**: disable Infinity's metadata output. Other plugins keep their own
  settings and behavior.
- Set an optional **Homepage description**, **Default social image**, and
  **X / Twitter username**. Enter the account name, such as `@yourname`, rather
  than a profile URL.

Save the Customizer settings to apply them. A landscape social image around
1200 × 630 pixels is a practical starting point; choose images that represent
the content and supply useful image alt text in the Media Library.

If a static homepage has its own Meta description, that takes priority over
the Customizer's Homepage description. Otherwise Infinity uses the Customizer
summary, then the site tagline.

## Per-post and per-page controls

The **SEO & Social Sharing** metabox is available below the content in both the
Classic and Block editors for supported public post types. If hidden, enable
it through the editor's panel preferences or Screen Options. In WordPress
versions with a **Meta Boxes** drawer, open that drawer first.

| Field | Purpose |
| --- | --- |
| SEO title | Override the search/browser title without changing the visible content title. WordPress keeps its normal site-name suffix. |
| Meta description | Write a specific summary of this page. |
| Social title | Override the title used in shared links. |
| Social description | Override the summary used in shared links. |
| Social image | Select an image from the Media Library for this page. |
| Structured data type | Automatic, Blog post, Article, Web page, or no theme JSON-LD. |

**Save or Update the post after changing any field, including selecting or
removing an image.** Clearing an override restores its automatic value.
Removing the social-image override restores the featured image, then template
artwork (such as the ETU hub), then the site-wide default image. Empty social
text uses the page's SEO text.

JSON-LD is generated from saved content. Editors do not need to write JSON.
Automatic schema selection follows the kind of page; choose an explicit type
only when it accurately describes the content. **No theme JSON-LD on this
page** also suppresses the theme's hub and breadcrumb JSON-LD for that page.
This setting does not suppress structured data produced by other plugins.

These overrides remain saved if an SEO plugin takes over, but Infinity does
not transfer them into that plugin's own fields. Use the provider notice to
confirm which settings are currently active.

## Verification and privacy

Metadata is intentionally omitted on drafts, preview URLs, private content,
and password-protected content. Review the editor fields locally, then check
the source of a published page when the reviewed theme is deployed. The
Customizer preview is not a search-engine or social-network preview.

Confirm that the published document head contains one intended provider's
description and social tags, and parse its `application/ld+json` scripts.
Google's Rich Results Test can assess supported article markup; the Schema.org
validator is useful for the complete graph, including WebSite and WebPage.
Search engines and social services choose their final presentation and may
cache older metadata after an update.

## Reference specifications

- [WordPress escaping](https://developer.wordpress.org/apis/security/escaping/)
- [Open Graph](https://ogp.me/)
- [Google meta descriptions](https://developers.google.com/search/docs/appearance/snippet)
- [Google article structured data](https://developers.google.com/search/docs/appearance/structured-data/article)
- [Google site names](https://developers.google.com/search/docs/appearance/site-names)
