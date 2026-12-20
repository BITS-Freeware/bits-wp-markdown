# Writing Surface Craft Notes

How the block editor's writing surface for Bristlecone Markdown is designed. Visual craft sits **beside** the product docs. It is **not** a redesign of wp-admin, the Classic Editor, or published posts.

## Status

The 1.2.0 writing-surface pass borrowed the craft process of [Impeccable](https://impeccable.style/) (quieter chrome, inherited type, a canvas rather than a card). Its skill pack targets JavaScript application stacks, not a WordPress PHP plugin, so it is not installed here. The outcome is recorded in this repository only:

- Product context: [`PRODUCT.md`](../PRODUCT.md)
- Visual system: [`DESIGN.md`](../DESIGN.md), which **locks the writing canvas** (inherited placeholder, monospace source, borderless preview).

Do not vendor editor skill packs, agent configuration, hook files, launcher scripts, or `.impeccable/` settings into this repository.

## Complement, Not Replacement

Impeccable's general craft vocabulary (quieter, typeset, distill, polish) informed the pass. This plugin's product docs own what Bristlecone Markdown *is*.

| Source | Owns |
| --- | --- |
| `readme.txt` / `docs/plugin-home.md` | Public product copy, syntax, Jetpack coexistence |
| `PRODUCT.md` | Audience and constraints for writing-surface work |
| `DESIGN.md` | Visual rules for the **block editor writing surface** |
| PHP (`includes/`) | Parser, storage, REST preview, and the Classic Editor and document paths |

Do not let `DESIGN.md` invent Jetpack branding, another product's tokens, a bundler, or parser changes.

## Scope

**In:** `assets/js/block.js`, `assets/css/editor.css`, and the empty, selected, and unselected states of `bristlecone/markdown` (including the shared `markdownEdit` used by compatibility aliases).

**Out:** `assets/css/frontend.css` content styling, the Classic Editor, comments, the Tools converter, wp-admin settings screens, and marketing pages.

## Working on the Writing Surface

1. Read `PRODUCT.md` and `DESIGN.md` before changing the writing surface.
2. The surface should disappear into writing Markdown.
3. Prefer quieter chrome, inherited type, and distilling over adding UI. Do not start a bolder, trendier, or from-scratch direction unless the change is meant to replace the look.
4. Skip this process for parser, storage, REST, Classic Editor, comment, or Jetpack-adoption changes.

## Release Zip

`.distignore` and `.gitattributes` keep `PRODUCT.md`, `DESIGN.md`, and `docs/` out of the WordPress.org zip. These files are notes for the repository, not plugin runtime.

## Upstream

- https://impeccable.style/
- https://github.com/pbakaus/impeccable
