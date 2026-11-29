# GLOBUS Debug Control — UI contract

Rules for every new screen, panel, table or action. The visual language is
shared with the GLOBUS product family and with the BotBlocker template; treat
this file as the source of truth before inventing markup or CSS.

## 1. Tokens first

- Every colour, size, radius, shadow, duration and z-index comes from
  `assets/css/gdc-tokens.css`. No magic numbers in PHP or component CSS.
- Text colours have semantic pairs:
  - `--gdc-tx`, `--gdc-tx2`, `--gdc-tx3` for neutral copy.
  - `--gdc-green`, `--gdc-blue` for positive/informational text.
  - `--gdc-red-tx`, `--gdc-amber-tx` for danger/warning **text**.
    `--gdc-red` and `--gdc-amber` are surface/border colours, they fail AA as
    small text on white.
- Toasts use `--gdc-info-toast`; it is darker than the template value on
  purpose (white text needs 4.5:1).
- Toasts sit bottom-right, above the sticky save bar. `gdcToast()` measures the
  bar; do not reintroduce a fixed pixel offset.

## 2. Screen skeleton

```
.gdc-page[data-page]
  .gdc-pagehead
    .gdc-pagehead-title / .gdc-pagehead-sub / .gdc-pagehead-actions
  .gdc-settings-layout
    nav.gdc-snav
    .gdc-settings-content
```

- `render_module()` already wraps generic modules in `.gdc-page`.
- The page heading is part of the page, never rendered above the wrapper.
- Long settings screens end with `.gdc-settings-actions` (sticky save bar).
  Do not add a second floating save button.
- Use `.gdc-section`, `.gdc-card`, `.gdc-card-pad`; do not create bespoke
  surfaces.

## 3. Components

| Need | Class | Notes |
|---|---|---|
| Card | `.gdc-card` + `.gdc-card-pad` | Grid children are flex columns; pin footers with `.gdc-mt-auto`. |
| Primary action | `.gdc-btn.gdc-btn--pri` | One per view. |
| Secondary | `.gdc-btn` / `--surface` | |
| Destructive | `.gdc-btn--danger` | Always behind `gdcConfirm`. |
| Status | `.gdc-chip--green/blue/amber/red` | Red chip text uses `--gdc-red-tx`. |
| Toggle | `.gdc-switch` (form) / `.gdc-toggle` (JS) | Keep `aria-label` or visible label. |
| Field | `.gdc-field`, `.gdc-field-label`, `.gdc-field-box` | Selects are styled through `.gdc-app select.gdc-input`; any new control must be added there, not scoped to one page. |
| Table | `.gdc-card > .gdc-table-wrap > table.gdc-table` | Wide tables add `.gdc-table--wide` (horizontal scroll below 760px). |
| Empty | `.gdc-empty` | Always offer the next action. |
| Alert | `.gdc-alert--success/info/warning/danger` | |
| Modal | `.gdc-modal-overlay` + `.gdc-modal` | |
| Toast | `window.gdcToast(type, message)` | Do not call Toastify directly. |

## 4. Interaction rules

- **Destructive actions** go through `window.gdcConfirm(message, callback)`.
  The dialog starts focused on Cancel, names the object (`hook`, transient key,
  URL), and restores focus to the trigger.
- **AJAX actions** disable the trigger, show `.is-busy`, toast the result, and
  re-enable on failure.
- **Page reloads**: save transient UI state (scroll, cursor) before
  `window.location.reload()` and restore it on load.
- **Unsaved forms**: mark dirty on `input`/`change`, show
  `[data-gdc-unsaved]`, block `beforeunload` while dirty, clear on submit.
- **Keyboard**: `:focus-visible` is global for `.gdc-app`; never remove the
  outline. Shortcut labels carry `[data-gdc-shortcut]` and are rewritten to
  `⌘K` on macOS.

## 5. Tables and responsive

- The table wrapper scrolls; it must never be `overflow: hidden`.
- `≤760px`: wide tables keep a 640px minimum width and scroll inside the card;
  the HTTP log hides Transport and Error columns instead of squeezing URLs.
- Breakpoints follow the tokens/CSS: 1500 (search), 1400 (home rail),
  1200/1180 (hero and 2-col grids), 1024 (snav), 900 (chips/http columns),
  760 (single column, compact header), 580 (small phone), 500 (header icons).
- Check every change at 1600, 1366, 1024, 768, 390; no horizontal page
  overflow allowed.

## 6. Accessibility minimum

- Contrast: 4.5:1 for body text, 3:1 for large text and UI borders.
- Every icon-only button needs `aria-label`; every destructive label names its
  object.
- Dialogs need `role="dialog"`, `aria-modal`, and `aria-labelledby` pointing to
  the title.
- Tooltips: button trigger with `aria-describedby` pointing to the tip.
- Do not hide the WP_DEBUG state chip on small screens; only the version chip
  is expendable.

## 7. Adding a screen checklist

1. Register the module in `GDC_UI::modules()` and `GDC_UI::search_index()`.
2. Render through `render_module()` (or add a `.gdc-page` wrapper yourself).
3. Build with the components above; add CSS only if a component is missing.
4. New component CSS belongs in `gdc-ui.css` (generic) or
   `gdc-components.css` (product-specific), never inline.
5. Verify: `composer cs`, `composer test`, Playwright at five widths, keyboard
   pass (Tab/Shift+Tab/Escape/Enter), contrast check for new colours.
