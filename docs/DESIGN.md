# HelpAI UI design reference

The **only** official design system is **Moodle Boost / Bootstrap**. Use native Boost classes (`nav-tabs`, `form-control`, `btn`, `nav-link`) and the tokens below. Arbitrary ad-hoc colours, spacing, radii, type sizes, or breakpoints are forbidden.

`styles.css` already follows this rule: `--bs-*` tokens with light-mode fallbacks so Moodle 4.5 Boost (no `--bs-*` variables) stays unchanged. Optional `--mds-*` surface tokens may wrap a `--bs-*` fallback. Do **not** key colours off `prefers-color-scheme`; Moodle’s explicit light/dark choice (`data-bs-theme` on 5.3+) must win.

## Design tokens (closed set)

Use only these values. Light fallbacks are the second argument of `var()`.

### Spacing

Allowed lengths: `0.25rem`, `0.375rem`, `0.5rem`, `0.625rem`, `0.75rem`, `1rem`, `1.25rem`, `1.5rem`.

| Value | Use in this plugin |
|---|---|
| `0.25rem` | Tight gaps, list padding, schema heading underline offset |
| `0.375rem` | Chip / compact gaps, PDF link padding |
| `0.5rem` | Default gap, message padding |
| `0.625rem` | Code block padding |
| `0.75rem` | Panel padding, section margin |
| `1rem` | Schema heading size |
| `1.25rem` | List indent, empty-state / loading padding |
| `1.5rem` | Schema list indent, empty-state padding |

### Radii

| Token | Light fallback |
|---|---|
| `var(--bs-border-radius, 0.375rem)` | `0.375rem` (existing rules may use `0.25rem`) |
| `var(--bs-border-radius-sm, 0.2rem)` | `0.2rem` |
| Tabs | `0` — Boost tab underline, not a custom pill |

### Typography

| Role | Value |
|---|---|
| Body | inherit Boost / `--bs-body-color` |
| Small / filename / date | `0.75rem` |
| Compact label | `0.8125rem` |
| Schema h5 | `0.875rem` |
| Schema title | `1rem` |
| Schema h3 | `1.125rem` |
| Code | `0.9em` |
| Weight emphasis | `600` or `bold` |
| Assistant / schema line height | `1.6` |

### Colour (semantic)

| Role | Token | Light fallback |
|---|---|---|
| Body text | `--bs-body-color` | `#212529` / `#333` |
| Secondary text | `--bs-secondary-color` | `#6c757d` / `#666` |
| Emphasis | `--bs-emphasis-color` | `#000` |
| Primary | `--bs-primary` | `#007bff` |
| Link | `--bs-link-color` | `#007bff` |
| Surface | `--mds-bg-surface-default`, `--bs-body-bg` | `#fff` |
| Subtle surface | `--mds-bg-surface-subtle`, `--bs-tertiary-bg` | `#f9f9f9` / `#f8f9fa` |
| Secondary fill | `--bs-secondary-bg` | `#e9ecef` |
| Border | `--bs-border-color` | `#ddd` / `#dee2e6` |
| Primary subtle bg / border / text | `--bs-primary-bg-subtle`, `--bs-primary-border-subtle`, `--bs-primary-text-emphasis` | `#f0f8ff` / `#e7f3ff` / `#d0e8ff` / `#0056b3` |
| Danger subtle | `--bs-danger-bg-subtle`, `--bs-danger-border-subtle`, `--bs-danger-text-emphasis` | `#f8d7da` / `#f5c6cb` / `#721c24` |
| Warning subtle | `--bs-warning-bg-subtle`, `--bs-warning-border-subtle`, `--bs-warning-text-emphasis` | `#fff3cd` / `#ffc107` / `#856404` |
| User bubble label | `#fff` on `--bs-primary` | saturated fill keeps its own label colour |
| Card shadow | `--bs-box-shadow-sm` | `0 0.125rem 0.25rem rgba(0, 0, 0, 0.075)` |

Dark mode uses the same tokens; Boost supplies the dark values. Fallbacks are light-only.

### Grid and layout

| Rule | Value |
|---|---|
| Block layout | column flex; messages/schemas `flex: 1 1 auto; min-height: 0` |
| Container height | `min-height: 16rem`; `max-height: min(36rem, 75dvh)` |
| Messages min height | `8rem` (mobile `10rem`) |
| Message max width | `90%` |
| Composer field | `flex: 1 1 10rem`; `min-width: 0` |
| Focus ring | `outline: 0.125rem solid var(--bs-primary, #007bff)`; `outline-offset: 0.125rem` |

### Breakpoints

| Name | Query | Behaviour |
|---|---|---|
| Boost `sm` | `@media (max-width: 575.98px)` | Drop the container max-height; transcript `max-height: 50dvh`; Send full width |

Do not invent other breakpoints.

## UI change rule

After **any** UI change, verify **rendered desktop and mobile screenshots** (Boost course page, chat and schemas, light and dark if the site supports colour modes). Check keyboard focus, empty/error states, and the teacher Question log link. Do not ship a UI change on CSS inspection alone.
