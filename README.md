# Bristlecone Markdown

WordPress plugin by [Bristlecone IT Services](https://bristleconeit.com). Write in Markdown without Jetpack, with syntax aligned to zFolio.

Plugin homepage: [https://bristleconeit.com/bristlecone-markdown](https://bristleconeit.com/bristlecone-markdown).

Development repository: [https://github.com/BITS-Freeware/bits-wp-markdown](https://github.com/BITS-Freeware/bits-wp-markdown).

## Requirements

- WordPress 6.4+
- PHP 8.3+

## Development

```bash
composer install
composer test
```

`vendor/` is not committed. A Git checkout needs `composer install` before the plugin will load; the release zip (below) bundles production dependencies.

## Dependency Updates

Dependabot (`.github/dependabot.yml`) opens weekly pull requests for Composer and GitHub Actions updates, grouping minor and patch releases. It leaves the WordPress copy the tests load (`roots/wordpress-no-content`) on 6.4, because CI already tests the latest release. CI (`.github/workflows/ci.yml`) runs the test suite on PHP 8.3, 8.4, and 8.5, each against WordPress 6.4 (the oldest supported release, pinned in `composer.lock`) and the latest release, and runs `composer audit` on every push and pull request, and weekly on a schedule so a newly published advisory turns the audit job red. KaTeX in `assets/vendor/katex/` is copied in by hand and is not covered by either.

The Gutenberg block is plain `wp.*` JavaScript (no build step). Editor writing-surface craft notes: `PRODUCT.md`, `DESIGN.md`, `docs/impeccable.md`.

## WordPress.org

This directory is the plugin root. `readme.txt` is the file WordPress.org uses. The directory contributor is `bristleconeit` (Bristlecone IT Services). Plugin URI is `https://bristleconeit.com/bristlecone-markdown`; Author URI is `https://bristleconeit.com`.

Do not include Jetpack in directory tags.

The plugin is listed at [wordpress.org/plugins/bristlecone-markdown](https://wordpress.org/plugins/bristlecone-markdown/). WordPress.org assets (icon, banner, screenshots) belong in the plugin’s SVN `/assets` directory, not in this zip.

Plugin settings are at **Bristlecone → Markdown** (`admin.php?page=bristlecone-markdown`). Older bookmarks under Settings (`options-general.php?page=bristlecone-markdown`) redirect there.

## Shared Bristlecone Menu

Bristlecone plugins share one top-level **Bristlecone** menu (slug `bristlecone`, capability `manage_options`, the same “B” icon). Whichever plugin runs first on `admin_menu` creates it; the others attach their pages to it. Each plugin hooks `admin_menu` at its own priority:

| Plugin | `admin_menu` priority |
| --- | --- |
| Bristlecone Admin Styles | 9 |
| Bristlecone Markdown | 10 |
| zFolio Connector | 11 |

A new Bristlecone plugin takes the next free priority and adds itself to this table in every plugin. The parent’s title is the literal brand name, never translated, because WordPress builds the screen ids (`bristlecone_page_…`) from it. `tests/MenuRegistrationTest.php` checks the guard, the icon, and this priority.

The public plugin page is `https://bristleconeit.com/bristlecone-markdown`. Copy and standards notes for that page live in `docs/plugin-home.md` (not shipped in the WordPress.org zip).

## Storage

Document-mode posts (Classic Editor, REST API, iA Writer) store HTML in `post_content` and Markdown in `post_content_filtered`, with `_bristlecone_markdown` (legacy `_bits_markdown` is still recognized; Jetpack’s `_wpcom_is_markdown` and `_wpcom_markdown` are also honored). The Markdown block keeps source in block attributes and saves HTML as a fallback if the plugin is deactivated. Existing `jetpack/markdown` blocks are adopted when Jetpack Markdown is inactive and converted to `bristlecone/markdown` on save (optional bulk converter under Tools, off by default). The same alias path covers `simple-markdown/markdown-block` (`content`) when that plugin is inactive, plus optional custom identifiers (`namespace/block-name|attribute`). A gated Tools scanner can list other unregistered blocks whose names contain “markdown” for review; it does not auto-register aliases.

## Footnotes

Footnote IDs are namespaced as `bristlecone-markdown-fn-{postId}-…` so archive pages and WordPress’s core Footnotes block are less likely to collide. New posts are converted a second time after insert so those IDs use the real post ID rather than a placeholder.

`wpautop` is disabled for document-mode Markdown posts because it can scramble footnote markup. Themes that restyle `sup` may still need a small CSS tweak. Footnote lists still appear on archives for every excerpted/full post that contains them. Inline footnotes (`[^text with spaces.]`) work alongside named `[^1]` definitions. The core Footnotes block is a separate feature; IDs do not overlap, but a post could contain both.

## Content Blocks

iA Writer Content Blocks transclude files from a local library WordPress cannot access. Compile the document in iA Writer (or publish the already-expanded Markdown) rather than expecting WordPress to resolve those paths.

## Web Pages

Every public page about Bristlecone Markdown, site by site. After each release or any change a visitor can see, check every page on this list and bring it current in the same session, with the release's notes taken from the `readme.txt` changelog. Add a new page here when it is published.

| Site | Page | What It Carries |
| --- | --- | --- |
| bristleconeit.com | [https://bristleconeit.com/bristlecone-markdown/](https://bristleconeit.com/bristlecone-markdown/) | Product page: features, requirements, links, and release notes |
| bristleconeit.com | [https://bristleconeit.com/wordpress-plugins/](https://bristleconeit.com/wordpress-plugins/) | Plugins index: one card with summary, current version, and links |
| bristleconeit.com | [https://bristleconeit.com/freeware/](https://bristleconeit.com/freeware/) | Freeware list: one-line summary and link |
| WordPress.org | [https://wordpress.org/plugins/bristlecone-markdown/](https://wordpress.org/plugins/bristlecone-markdown/) | Directory listing, built from `readme.txt` by each release |

## Release Zip

Build a production zip (single root folder `bristlecone-markdown`, Composer `--no-dev`):

```bash
composer release
```

The zip is written to `dist/bristlecone-markdown-{version}.zip`. The build refuses to run unless the plugin header, `BRISTLECONE_MARKDOWN_VERSION`, the `Stable tag` in `readme.txt`, the changelog, and the upgrade notice all name the same version, and it packages only files Git tracks, so untracked files never ship.

## Release Procedure

GitHub is the development tree; WordPress.org SVN is what sites install from. A release is:

1. A pull request that bumps the version everywhere at once (plugin header, `BRISTLECONE_MARKDOWN_VERSION`, `Stable tag`, changelog, and upgrade notice) and passes CI. Run `composer make-pot` in that pull request (and in any pull request that changes a translatable string); CI fails when `languages/bristlecone-markdown.pot` no longer matches the source.
2. After it merges, a `vA.B.C` tag on the merge commit and `composer release` from that commit.
3. The zip’s contents committed to SVN `trunk` and copied to `tags/A.B.C` by the WordPress.org account holder, the same day.
4. The same day, every page under [Web Pages](#web-pages) brought current, with the release notes.

The weekly **WordPress.org Listing** workflow (`.github/workflows/listing.yml`) compares the version WordPress.org serves with the plugin header on `main` and fails when they differ, so a missed SVN step shows up within a week.
