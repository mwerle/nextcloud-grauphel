# Grauphel 2.0.0 Web Editor — Context Snapshot & Feature Backlog

## 1. Current State (Working & Verified)
* **Build, Lint & CI Pipeline:**
  * `npm` + `vite` (`package.json`, `package-lock.json`, `vite.config.js`) compiles `src/editor.js`, `src/grauphel.js`, and `src/loader.js` into classic CSP-safe IIFE bundles in `js/` (`grauphel-cm6.js`, `grauphel.js`, `loader.js`).
  * `Makefile` provides `node_modules`, `deps`, `js`, `check` (`js validate test precommit`), `validate`, `test` (10/10 PHPUnit tests passing), `htmltest`, `docs`, `zip`, `clean`, and `distclean`.
  * `.gitignore` is categorized and ignores `/dist/`, `/docs/*.html`, `/js/`, `/node_modules/`, `/README.html`, editor swap files, and `/.phpunit.result.cache`.
* **Local Dev Environment:**
  * Nextcloud 33 Docker container (`nc-grauphel-ro` on `http://localhost:8088`) with `~/Source/Tomboy/grauphel` mounted read-only (`:ro`) at `/var/www/html/custom_apps/grauphel`.
* **Completed Features & Fixes:**
  * Live CodeMirror 6 Markdown/Tomboy editor (`src/editor.js`) with inline styling (`*bold*`, `_italic_`, `~strike~`, `==highlight==`, `` `mono` ``), nested `- ` bullet lists (`Enter`, `Tab`, `Shift-Tab`), and live note title auto-linking.
  * Round-trip Tomboy XML <-> Markdown conversion (`lib/Converter/Markdown.php`) with proper newline separation around `<list>` and `<list-item>`.
  * `+ New Note` auto-numbers default titles (`New Note`, `New Note 2`, ...) and deletes the unedited placeholder if `Cancel` is clicked (`#new`).
  * `Save` enforces case-insensitive unique note titles, updates rendered HTML/title/notebooks in place, and bumps `latest-sync-revision`.
  * Full Nextcloud CSS theme variable support (`css/grauphel.css`) for dark and light themes (cursor, selection, highlights, aligned action buttons, red Delete button, notes list date column).

---

## 2. Immediate Pre-Release Checks (Before Deploying `v2.0.0`)
- [ ] **Browser smoke test (`http://localhost:8088`):**
  - [ ] Verify **Notebooks** in Edit mode (`Add notebook + Enter`, checking/unchecking notebooks, sidebar filtering).
  - [ ] Verify **Delete** button on a note (`POST /note/{guid}/delete`).
- [ ] **Sync verification:** Test Tomboy desktop / Android sync against a note created/edited on the web (`latest-sync-revision` + XML schema validity).
- [ ] **Release tarball check:** Run `make zip && tar -tzf dist/grauphel-*.tar.gz` to confirm `js/` is bundled and `src/`, `node_modules/`, and dev files are excluded.

---

## 3. Next-Session Feature Backlog & Ideas

### Tags & Notebooks
*Note: In Tomboy's data model, notebooks are stored as `system:notebook:<Name>` inside `$note->tags` (and a note's `tags` array in Tomboy JSON/SQLite can hold multiple tags/notebooks).*
- [ ] **Add/remove tags & notebooks on notes:** Clarify whether a note should support assigning multiple notebooks simultaneously (already supported in the `Save` backend & checkbox UI) and/or arbitrary non-notebook tags (`tag` without `system:notebook:` prefix).
- [ ] **Notebook management:** Rename or delete empty notebooks from the sidebar.
- [ ] **Pin / Favorite notes (`system:pinned` tag):** Pin important notes to the top of notebook lists.
- [ ] **Template notes (`system:template`):** Hide `system:template` notes from normal lists (or give them a dedicated sidebar entry) and allow creating a new note from a template.

### Editor Formatting & Keyboard Shortcuts (`src/editor.js` & `src/grauphel.js`)
- [ ] **Selection formatting shortcuts:** Highlight text and toggle inline formatting via `Ctrl+B` / `Cmd+B` (`*bold*`), `Ctrl+I` / `Cmd+I` (`_italic_`), `Ctrl+Shift+S` (`~strikethrough~`), `Ctrl+Shift+H` (`==highlight==`), and `` Ctrl+` `` (`` `monospace` ``).
- [ ] **Formatting toolbar above CodeMirror:** Subtle buttons for **Bold**, *Italic*, Strikethrough, ==Highlight==, `Monospace`, and Bullet List so formatting is discoverable without memorizing syntax.
- [ ] **Font size support (`<size:small>`, `<size:large>`, `<size:huge>`):** Map headings/sizes in Markdown <-> Tomboy XML (`#` -> `<size:huge>`, `##` -> `<size:large>`), matching existing `Html.php` and `css/grauphel.css` styles.
- [ ] **Save / Cancel hotkeys & dirty-state warning:** `Ctrl+S` / `Cmd+S` to Save, `Esc` to Cancel, and `beforeunload` warning when navigating away with unsaved edits.
- [ ] **Clickable internal links while editing:** `Ctrl+Click` (or `Alt+Click`) on a highlighted `.cm-tb-link` title inside CodeMirror to open that linked note.

### Notes List & View UX (`templates/tag.php`, `templates/gui-note.php`, `src/grauphel.js`)
- [ ] **Quick-action icons per row in the notes list:** Add inline **Edit** (links directly to `/note/{guid}#edit`) and **Delete** (with confirmation + AJAX delete) action icons on each row so notes can be edited or deleted without opening them first.
- [ ] **Stretch — Multi-select bulk actions:** Add row checkboxes + a select-all header checkbox in `#grauphel-notes` with a bulk action bar for **Delete selected** and **Assign/Remove notebook or tag**.
- [ ] **Backlinks ("Linked from") section on notes:** Show other notes that link to the current note at the bottom of View mode.
- [ ] **Native Nextcloud toast notifications:** Replace `alert()` on save errors with `OC.Notification.showTemporary(...)`.
- [ ] **Soft-delete / Trash bin (or Undo toast):** Allow recovering recently deleted notes.
- [ ] **Optional theme-aware age fade (`color-mix`):** Restore modified-date age fading in `tag.php` using `--date-mix` + `color-mix(in srgb, var(--color-main-text) var(--date-mix), var(--color-text-maxcontrast))`.
- [ ] **Markdown / `.note` import & export:** Download a note as `.md` alongside HTML/Text/JSON/XML, or import `.md` / Tomboy `.note` XML files.

### Search & About Page
- [ ] **In-app search & Nextcloud Unified Search:** Wire up `#searchresults` inside Grauphel (live/instant filter or backend search endpoint using `NoteStorage::search()`) and register a Nextcloud `OCP\Search\IProvider` so notes appear in Nextcloud's global search bar.
- [ ] **Update About / Info page (`templates/index.php` / `appinfo/info.xml`):** Display the installed Grauphel version (`appinfo/version`), update author/maintainer credits, and verify links/documentation.
