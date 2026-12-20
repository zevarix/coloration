# Coloration

Coloration is an open, offline-first Drupal 11.4+ and Drupal 12 base theme
powered by the [Zevarix Themes](https://github.com/zevarix/themes) v2.0.0
20-token palette specification.

It gives any Drupal site or subtheme instant light, dark, and system appearance
switching, multi-palette support, zero-FOUC first paint, strict offline JSON
palette import/export in the Drupal admin UI, a live specimen preview, and
non-blocking WCAG 2.2 contrast advisories, with zero external HTTP calls by
default, zero contrib module dependencies, and zero frontend build steps.


## Features

- **Zero-build native CSS foundation:** Emits strictly validated CSS custom
  properties scoped to `[data-coloration="<id>"][data-theme="light|dark"]`
  inside `@layer coloration.reset, coloration.tokens, coloration.base`.
- **Zero-FOUC mode and palette switching:** Supports `system`, `light`, and
  `dark` modes with a synchronous pre-paint head bootstrap script, live
  `prefers-color-scheme` updates, and a no-JS `@media (prefers-color-scheme:
  dark)` fallback.
- **Offline-first JSON import and export:** Paste or upload any Zevarix Themes
  v2.0.0 single-palette Workbench export (`*.themes.json`) or multi-palette
  collection pack (`themes.json`) directly in
  `/admin/appearance/settings/<theme>` without writing code or touching disk.
- **Live admin specimen preview and modals:** Inspect typography, surfaces,
  inputs, error states, tables, pop swatches, and semantic alerts across light
  and dark modes before saving, with dismissible WCAG 2.2 contrast and JSON
  export modals.
- **Optional Zevarix Themes catalog import:** Disabled by default so Coloration
  remains strictly offline (`allow_remote_catalog: false`); administrators can
  opt in per theme to browse and import curated packs directly from
  `zevarix/themes` on GitHub.
- **Six bundled starter palettes:** Includes six original, MIT-licensed Nature
  and Materials palettes (`slate`, `brushed-aluminum`, `sonoran-dusk`,
  `alpine-lake`, `redwood`, `aged-copper`) ready out of the box.
- **Fail-closed PHP validation:** Enforces 1 MiB payload cap, nesting depth and
  node budgets, duplicate JSON key rejection, strict `#RGB`/`#RRGGBB` hex
  checks, reserved key guards, and comment-free CSS emission.
- **WCAG 2.2 contrast advisories:** Evaluates 15 foreground/background pairs
  across light and dark modes in the admin UI using W3C relative luminance.
- **Reusable Single Directory Component:** Ships `coloration:appearance-switcher`
  for keyboard-accessible mode and palette controls.


## Requirements

- Drupal `^11.4 || ^12`
- PHP `>=8.3`
- Zero contributed module or base theme dependencies (`base theme: false`).


## Installation

Install with Composer and enable via Drush or `/admin/appearance`:

```bash
composer require drupal/coloration
drush theme:enable coloration
```

To build a custom site design on top of Coloration, create a subtheme with
`base theme: coloration`. See [Subtheme Author Guide](docs/SUBTHEME-GUIDE.md)
and the companion `coloration_demo` reference subtheme.


## Configuration

1. Visit `/admin/appearance/settings/coloration` (or your subtheme's settings
   page at `/admin/appearance/settings/<subtheme>`).
2. Choose the default appearance mode (`system`, `light`, or `dark`) and
   default palette.
3. Enable, disable, or drag-reorder available palettes and control whether
   visitors may switch modes or palettes.
4. Expand **Import Zevarix Themes JSON palette** to paste JSON or upload any
   `.json` file exported from the
   [Zevarix Themes Workbench](https://themes.zevarix.com/workbench/) or
   collection repository. Administrators may also opt into remote catalog
   imports (`allow_remote_catalog: true`) to pull packs from `zevarix/themes`.
5. Use the **Live palette preview** and dismissible **Inspect WCAG contrast** /
   **Export JSON** modals to verify every surface and contrast pair, then save
   configuration. All settings export cleanly with `drush config:export`.


## Local Quality Checks

```bash
composer check
npm run check
```


## Licensing and Third-Party Attribution

- Coloration PHP, Twig, CSS, JavaScript, and configuration files are licensed
  under **GPL-2.0-or-later** (Drupal.org release packaging injects `LICENSE.txt`
  automatically on published archives).
- Bundled starter palettes in `palettes/starter.themes.json` are redistributed
  verbatim from [Zevarix Themes](https://github.com/zevarix/themes) (`v2.0.0`)
  under the **MIT License** (see `palettes/LICENSE` and `palettes/CREDITS.md`).


## Maintainers

- Peder Klockmann ([zevarix](https://www.drupal.org/u/zevarix))
