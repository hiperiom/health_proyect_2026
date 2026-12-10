# MedicalApp — Interface Design System ("La Estación Clínica")

## Direction & Intent
MedicalApp is a Spanish-language clinical and healthcare administration platform built on Laravel 13, Inertia v3, Vue 3, Reka UI, and Tailwind CSS v4.
Its visual tone is **calm clinical precision** (*La Estación Clínica*): cool slate neutrals paired with a single disciplined clinical-teal accent (`--primary`), crisp typographic hierarchy, and restrained operational surfaces that let high-density clinical data breathe.

## Color & Surface Architecture
- **Single brand accent (One Voice Rule)**: Clinical teal (`--primary`: `hsl(173 58% 39%)` light / `hsl(173 60% 48%)` dark), reserved for primary CTAs, active navigation, active tabs, switches, and focus rings (≤ 10% of viewport). Never mix competing emerald (`bg-emerald-600`) for brand actions.
- **Dark-mode-safe clinical banners**: Use `.clinical-banner-surface` (`--clinical-banner-start` → `--clinical-banner-end`) whenever white text sits on a colored clinical banner or kiosk panel—guaranteeing WCAG AAA contrast in both light and dark modes instead of pairing `bg-primary` with hardcoded `text-white`.
- **Anatomical SVG tokens**: `--anatomy-outline`, `--anatomy-fill`, and `--anatomy-stroke` provide automatic light/dark parity on interactive vector anatomy stages with zero hardcoded hex values.
- **Neutral canvas & elevation**:
  - Light: cool slate canvas `--background: hsl(210 33% 97%)`, crisp card surfaces `--card: hsl(0 0% 100%)`, quiet borders `--border: hsl(214 28% 89%)`.
  - Dark: deep slate `--background: hsl(222 47% 11%)`, elevated cards `--card: hsl(217 33% 16%)`, high-contrast teal active tint `--sidebar-accent: hsl(173 42% 19%)` / `--sidebar-accent-foreground: hsl(173 65% 74%)`.
- **Browser surfaces**: `::selection` is tinted from `--primary` (`22%` alpha) and `caret-color: var(--primary)` applies globally.
- **Strict Bans**:
  - Never hardcode `bg-white`, `bg-slate-*`, `bg-neutral-*`, `bg-teal-*`, or hex colors in feature pages.
  - No decorative translucent circle blobs (`::before`/`::after`) on operational panels or banners.
  - No one-sided thick accent bars (`border-l-4` / `border-l-[3px]`) on rounded cards or toasts—use full borders, subtle tints, or leading icon badges.
  - No Unicode glyphs (`♂`/`♀`) or emojis standing in for icons.

## Typography
- **Font**: `Instrument Sans` with antialiased rendering on `body` and `text-wrap: balance` on `h1, h2, h3`.
- **Hierarchy**:
  - Page title (`<h1>` via `<Heading variant="page">`): `text-2xl font-semibold tracking-tight text-foreground`
  - Section / Modal title (`<h2>`): `text-base font-semibold tracking-tight text-foreground`
  - Body & Table cells: `text-sm text-foreground`
  - Metadata & Labels: `text-xs text-muted-foreground`
  - Dynamic numbers, vitals, clocks, and counters: always `tabular-nums`.

## Layout, Shapes & Spacing Rhythm
- **Radii**: Operational cards use `.app-surface-card` (`rounded-xl`, `12px`) + `shadow-2xs`; data tables use `rounded-lg` (`8px`); controls/inputs use `rounded-md` (`6px`); reserve `rounded-2xl` exclusively for welcome/auth cards (`/role-selection`).
- **Grid Alignment**: Always set `items-start` on unequal multi-column grids (`Dashboard`, `patient_dashboard`, `preconsultation_triage`, `interactive_anatomy`) to prevent stretched card voids, and align banners with the column width of their content below (`patient_evolution`).
- **Header**: Minimal `.app-header-bar` with `SidebarTrigger` (`size-9` touch target), contextual `Breadcrumbs`, active role pill, and appearance toggle.

## Controls, Accessibility & Motion
- **Primitives**: Always use Reka UI / shadcn-vue `<Select>`, `<Input>`, `<Button>`, `<Dialog>`, `<Sheet>`, `<DropdownMenu>`, and `.crud-textarea`—never hand-rolled `<select>` or `border-2` inputs.
- **Form Hygiene**: Every input/select carries explicit `id` and `name` attributes; every icon-only button carries an explicit Spanish `aria-label`.
- **Motion**: Animate explicit properties only (`color`, `background-color`, `border-color`, `transform`, `opacity`) under `220ms` with ease-out curves—never `transition-all`. Every custom animation/transition respects `@media (prefers-reduced-motion: reduce)`.
