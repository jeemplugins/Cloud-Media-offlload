# Design Engineering Audit: Loom Cloud Media Offload admin UI

**Perspective**: Design Engineer
**Date**: 2026-11-06
**Plan**: admin/views/*.php, admin/assets/admin.css, admin/assets/admin.js, Media Library "Storage" column (includes/class-media-offload.php)

## Plan Summary
The settings screen (header, provider cards, six tabs), the new Health & Repair
tab (stats, three task rows, progress panel, activity log) and the Storage
badges in the Media Library list.

Calibration note: this is a WordPress admin screen, not the React/Tailwind app
the checklist assumes. "Design tokens" are the CSS custom properties on
`.cmo-wrap`; "dark mode" maps to WordPress admin colour schemes, because the
WordPress admin has no dark theme of its own.

## Files Reviewed
| File | Visual Role | Risk |
|------|-------------|------|
| admin/views/settings-page.php | Page shell, header, provider cards, tab nav, notices | Low |
| admin/views/tab-general.php | Provider radio cards, two option checkboxes | Low |
| admin/views/tab-s3.php | Credential form, advanced disclosure, test action | Low |
| admin/views/tab-oauth.php | OAuth status banner, credentials, redirect URI copy field | Low |
| admin/views/tab-tools.php | Stats grid, task rows, progress panel, activity log table | Medium (new) |
| admin/assets/admin.css | All styling and tokens | Medium |
| admin/assets/admin.js | Loading, progress and result states | Low |
| includes/class-media-offload.php | Storage badges in Media Library | Low |

## Verdict: APPROVE WITH CHANGES (changes applied in this pass)

## Critical Issues (Must Fix)
| # | Issue | File(s) | Impact | Fix |
|---|-------|---------|--------|-----|
| - | None found | - | - | - |

## Recommendations
| # | Issue | File(s) | Why | Fix (status) |
|---|-------|---------|-----|-----|
| 1 | Accent colour hard-coded to core blue | admin.css | Users on a different admin colour scheme saw a blue screen that clashed with their own buttons and menu | `--cmo-accent` now reads `--wp-admin-theme-color`, and the soft accent is derived with `color-mix()` (applied) |
| 2 | Three colours outside the token block (`#50575e`, `#e0e0e0`, `#f9f9f9`) | admin.css | Fragments the palette | Moved into tokens (applied) |
| 3 | Transitions ignore `prefers-reduced-motion` | admin.css | Motion-sensitive users | Reduced-motion block added; durations share one token (applied) |
| 4 | Radio cards had no hover state, and the keyboard focus ring sat only on the tiny radio | admin.css | Cards look clickable but did not respond; focus hard to see | Hover border plus `:has(input:focus-visible)` outline (applied) |
| 5 | "Done" log badge used the informational blue | admin.css | Success looked the same as plain information | Success green (applied) |
| 6 | Stat numbers shift width while a batch updates them | admin.css | Jitter during progress | `font-variant-numeric: tabular-nums` (applied) |

## Nice-to-Haves
| # | Suggestion | Rationale |
|---|------------|-----------|
| 1 | Add an icon beside the Test Connection result | Success/failure is shown by colour and wording; an icon would help scanning |
| 2 | Paginate the activity log beyond 25 rows | Long histories push the page down; 25 is a reasonable cap for now |

## Design System Compliance
All colours, radii and transition timings come from one token block on
`.cmo-wrap` (shared with `.cmo-badge` so Media Library badges match). Buttons,
inputs, notices and the log table use WordPress core classes (`button`,
`button-primary`, `regular-text`, `notice`, `widefat striped`), so the screen
inherits core styling and colour schemes. Radii follow two steps: 8px for
cards and panels, 6px for inner rows. No inline styles remain.

## Visual State Coverage
| Component/Element | Hover | Focus | Active | Disabled | Loading | Empty | Error | Colour schemes |
|-------------------|-------|-------|--------|----------|---------|-------|-------|-----------|
| Provider overview cards | Yes | Yes (outline) | Yes (`is-active`) | n/a | n/a | n/a | "Selected, not connected" state | Yes |
| Tabs | Yes | Yes (outline) | Yes (`aria-current`) | n/a | n/a | n/a | n/a | Yes |
| Provider radio cards | Yes (added) | Yes (added) | Yes (checked) | n/a | n/a | n/a | Connection badge | Yes |
| Save / Test buttons | Core | Core | Core | Yes | "Testing..." + `aria-busy` | n/a | Red result text | Core |
| Task buttons | Core | Core | Core | Yes (no provider / nothing offloaded) | Progress panel | n/a | Message list | Core |
| Progress panel | n/a | n/a | n/a | Stop disabled when finished | Bar + live text | Hidden until used | Red messages | Yes |
| Activity log | Link hover (core) | Core | n/a | n/a | n/a | "Nothing has happened yet" | Error badge | Yes |
| Storage badges | n/a | n/a | n/a | n/a | n/a | "Local" | "Needs repair", "Local - retry pending" | Yes |

## Verdict Details
- Design Token Fidelity: PASS (after fixes 1 and 2)
- Visual State Coverage: PASS (after fix 4)
- Dark Mode Parity: N/A. The WordPress admin has no dark mode; admin colour schemes are now followed (fix 1)
- Animation Quality: PASS. 150ms colour/border transitions only, reduced-motion respected
- Visual Consistency: PASS
