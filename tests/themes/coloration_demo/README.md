# Coloration Demo

Coloration Demo is a minimal, zero-PHP demonstration subtheme built directly on
top of [Coloration](../coloration/README.md) (`base theme: coloration`).


## What This Subtheme Proves

1. **Complete independence from flagship consumer subthemes:** Contains zero flagship consumer subthemes
   classes, templates, typography, or layout assumptions. It implements a
   radically simple two-column documentation/blog shell using standard
   Coloration CSS custom properties (`--ground`, `--card`, `--sidebar`,
   `--ink`, `--line`, `--pop-1`, `--green-bg`, `--red-soft`).
2. **Zero PHP required:** Inherits Coloration's full palette validation engine,
   admin JSON import/export UI (`/admin/appearance/settings/coloration_demo`),
   zero-FOUC bootstrap script, and inline CSS emission automatically.
3. **Automatic subtheme palette discovery:** Drops a single original Zevarix
   Themes v2.0.0 palette (`paper-studio`) into `palettes/demo.themes.json` and
   sets it as the default in `config/install/coloration_demo.settings.yml`.
4. **Strict config schema inheritance:** Declares `type: coloration.settings`
   in `config/schema/coloration_demo.schema.yml` for full `ConfigSchemaChecker`
   compatibility.
5. **SDC reusability:** Renders `coloration_switcher`
   (`coloration:appearance-switcher`) directly inside `page.html.twig`.
