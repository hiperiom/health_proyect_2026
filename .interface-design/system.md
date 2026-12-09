# HealthAgent — Interface Design System

## Direction & Intent
HealthAgent is a Spanish-language clinical and healthcare administration platform.
Its visual tone is **calm clinical precision**: cool slate neutrals paired with a single disciplined medical-teal accent (`--primary`), clear typographic hierarchy, and restrained surfaces that let dense administrative data breathe.

## Color & Surface Architecture
- **Single brand accent**: Medical teal (`--primary`: `hsl(173 58% 39%)` light / `hsl(173 60% 48%)` dark), reserved for primary CTAs, active navigation, switches, and focus rings (~10% of viewport).
- **Neutral canvas & elevation**:
  - Light: subtle cool canvas `--background: hsl(210 33% 97%)`, crisp white cards/tables `--card: hsl(0 0% 100%)`, whisper-quiet borders `--border: hsl(214 28% 89%)`.
  - Dark: deep slate `--background: hsl(222 47% 11%)`, elevated card/sidebar `--card: hsl(217 33% 16%)`, high-contrast teal active tint `--sidebar-accent: hsl(173 40% 18%)` / `--sidebar-accent-foreground: hsl(173 65% 74%)`.
- **Rule**: Never hardcode `bg-white`, `bg-slate-*`, `bg-neutral-*`, `bg-teal-*`, or `border-gray-*` in feature pages or shell components — always use semantic tokens.

## Typography
- **Font**: `Instrument Sans` with antialiased rendering on `body` and `text-wrap: balance` on `h1, h2, h3`.
- **Hierarchy**:
  - Page title (`<h1>`): `text-2xl font-semibold tracking-tight text-foreground`
  - Section / Modal title (`<h2>`): `text-base font-semibold tracking-tight text-foreground`
  - Body & Table cells: `text-sm text-foreground`
  - Metadata & Labels: `text-xs text-muted-foreground`
  - Numeric counters & percentages: always `tabular-nums`.

## Layout & Spacing Rhythm
- **Header**: Minimal top bar containing `SidebarTrigger` (always available on mobile & desktop), contextual `Breadcrumbs`, and compact quick utilities — never a hardcoded page title competing with module `<h1>`.
- **Module pages**: Consistent horizontal padding (`px-4 sm:px-6`), top breathing room (`pt-6`), card-contained tables (`bg-card rounded-lg border`), aligned sticky pagination bar without negative margin hacks.
- **Sheets & Dialogs**: All form selects use `w-full`; footers stay horizontal (`flex-row justify-end gap-2`) and sticky at bottom when scrolling.

## States, Accessibility & Motion
- Use Reka UI / shadcn-vue primitives (`Tooltip`, `DropdownMenu`, `Dialog`, `Sheet`, `Checkbox`) — never hand-rolled hover divs with `pointer-events-none` scrollbars.
- Transitions animate specific properties only (`color`, `background-color`, `border-color`, `transform`, `opacity`) under 200ms with `ease-out`; never `transition-all`.
- Every icon-only control carries an explicit Spanish `aria-label`.
