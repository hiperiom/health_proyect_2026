---
name: MedicalApp
description: Precisión clínica serena sobre superficies pizarra frías y un único acento verde azulado.
colors:
  clinical-teal: "hsl(173 58% 39%)"
  clinical-teal-dark: "hsl(173 60% 48%)"
  clinical-teal-ink: "hsl(0 0% 100%)"
  active-mint-wash: "hsl(168 65% 94%)"
  active-teal-deep: "hsl(173 62% 28%)"
  cool-canvas: "hsl(210 33% 97%)"
  crisp-surface: "hsl(0 0% 100%)"
  soft-slate-tint: "hsl(210 30% 94%)"
  deep-slate-ink: "hsl(222 47% 11%)"
  muted-slate-ink: "hsl(215 16% 45%)"
  hairline-slate: "hsl(214 28% 89%)"
  input-stroke: "hsl(214 26% 84%)"
  clinical-crimson: "hsl(0 78% 54%)"
  dark-canvas: "hsl(222 47% 11%)"
  dark-surface: "hsl(217 33% 16%)"
  dark-border: "hsl(217 28% 24%)"
  dark-active-wash: "hsl(173 42% 19%)"
  dark-active-ink: "hsl(173 65% 74%)"
  role-select-canvas: "#f6fbfb"
  role-select-accent: "#14b8a6"
typography:
  display:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.875rem"
    fontWeight: 600
    lineHeight: 1.15
    letterSpacing: "-0.025em"
    fontFeature: "tnum"
  headline:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.4
    letterSpacing: "-0.015em"
  body:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.5
    letterSpacing: "0em"
  label:
    fontFamily: "Instrument Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.33
    letterSpacing: "0.025em"
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  xl: "12px"
  2xl: "16px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.clinical-teal}"
    textColor: "{colors.clinical-teal-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  button-outline:
    backgroundColor: "{colors.crisp-surface}"
    textColor: "{colors.deep-slate-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  button-destructive:
    backgroundColor: "{colors.clinical-crimson}"
    textColor: "{colors.clinical-teal-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "36px"
  input-default:
    backgroundColor: "{colors.crisp-surface}"
    textColor: "{colors.deep-slate-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "4px 12px"
    height: "36px"
  card-surface:
    backgroundColor: "{colors.crisp-surface}"
    textColor: "{colors.deep-slate-ink}"
    rounded: "{rounded.xl}"
    padding: "20px"
  chip-role:
    backgroundColor: "{colors.soft-slate-tint}"
    textColor: "{colors.deep-slate-ink}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 10px"
  nav-item-active:
    backgroundColor: "{colors.active-mint-wash}"
    textColor: "{colors.active-teal-deep}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 10px"
---

# Design System: MedicalApp

## Overview

**Creative North Star: "La Estación Clínica"**

MedicalApp adopta la estética de una estación de trabajo asistencial moderna: precisión serena, legibilidad inmediata y orden operativo sin ruido decorativo. Cada pantalla prioriza el escaneo veloz de datos clínicos y administrativos —usuarios, perfiles, roles, permisos y catálogos— sobre superficies blancas contenidas que descansan en un lienzo pizarra frío con bordes finos.

El color cumple exclusivamente una función de señalización. Un único acento verde azulado médico dirige la vista hacia la acción primaria, la ruta activa y los controles con foco, mientras el resto de la interfaz retrocede a una gama neutra fría coherente tanto en modo claro como en modo oscuro. Se rechazan explícitamente los rellenos decorativos (manchas difuminadas de fondo, gradientes arcoíris en métricas, alertas o notificaciones simuladas y botones sin función).

**Key Characteristics:**
- Un solo acento verde azulado clínico disciplinado (~10% del área visible) sobre neutros pizarra fríos.
- Capas tonales silenciosas y bordes finos en reposo; sombras mínimas reservadas a estados interactivos, menús y diálogos.
- Controles precisos y contenidos con foco nítido, micro-respuesta sutil al pulsar y transiciones de página suaves de 220 ms.
- Estructura CRUD centralizada en `resources/css/app.css` para que todos los módulos compartan ritmo, densidad y alineación.

## Colors

Una paleta médica contenida construida alrededor de un único acento verde azulado sobre una escala neutra pizarra fría con paridad de contraste en modo claro y modo oscuro.

### Primary
- **Clinical Teal** (`clinical-teal` en modo claro, `clinical-teal-dark` en modo oscuro): Reservado para acciones primarias (`Nuevo usuario`, `Guardar`, `Iniciar sesión`), interruptores activos (`status-switch`), indicadores de progreso medio y anillos de foco (`--ring`).
- **Active Mint Wash / Active Teal Deep** (`active-mint-wash` + `active-teal-deep` en claro; `dark-active-wash` + `dark-active-ink` en oscuro): Destaca exclusivamente el ítem de navegación activo en el sidebar y el submenú de Configuración.
- **Role Select Accent** (`role-select-accent` sobre `role-select-canvas`): Variante luminosa dedicada al flujo de bienvenida y selección de rol (`/role-selection`), preservando la identidad visual ligera de esa pantalla.

### Neutral
- **Cool Canvas** (`cool-canvas` en claro, `dark-canvas` en oscuro): Fondo principal de la aplicación (`--background`) sobre el que reposan las superficies de contenido.
- **Crisp Surface** (`crisp-surface` en claro, `dark-surface` en oscuro): Superficie de tablas CRUD, tarjetas KPI, paneles de autenticación y popovers (`--card`, `--popover`).
- **Soft Slate Tint** (`soft-slate-tint`): Fondo de cabeceras de tabla al 40% de opacidad, pistas de progreso, estados hover de fila y contenedores de pestañas segmentadas.
- **Deep Slate Ink** (`deep-slate-ink`): Títulos principales, celdas de nombre y texto primario de alta legibilidad.
- **Muted Slate Ink** (`muted-slate-ink`): Descripciones, subtítulos, metadatos, encabezados de tabla en mayúsculas y contadores de paginación.
- **Hairline Slate / Input Stroke** (`hairline-slate`, `input-stroke`, `dark-border`): Bordes de tarjetas, divisores de tabla y trazos de campos de formulario; lo suficientemente visibles para estructurar sin endurecer el lienzo.
- **Clinical Crimson** (`clinical-crimson`): Reservado únicamente para acciones destructivas (`Eliminar`), errores de validación y alertas de rechazo.

### Named Rules
- **The One Voice Rule.** El verde azulado clínico ocupa como máximo el ~10% de cualquier pantalla. Nunca se introducen verdes neón ni acentos secundarios competidores (como interruptores verdes junto a botones teal).
- **The Semantic Token Rule.** Ningún módulo de aplicación ni componente de shell puede escribir literales `bg-white`, `bg-slate-*`, `bg-neutral-*` o `bg-teal-*` fuera de excepciones documentadas (como el lienzo fijo de `/role-selection`); todo debe pasar por los tokens CSS de `resources/css/app.css`.
- **The Dark-Mode Parity Rule.** Todo badge o píldora con color de fondo almacenado en base de datos (como los roles) debe resolverse mediante `resolveRoleBadgeClasses()` para garantizar fondo translúcido oscuro y texto claro en modo oscuro; nunca pastillas blancas brillantes sobre superficies oscuras.

## Typography

**Display Font:** Instrument Sans (`ui-sans-serif, system-ui, sans-serif`)
**Body Font:** Instrument Sans (`ui-sans-serif, system-ui, sans-serif`)

**Character:** Sans-serif geométrica-humanista de alta claridad en pantallas densas, con renderizado suavizado (`antialiased`) en el documento y ajuste equilibrado de saltos de línea (`text-wrap: balance`) en encabezados `h1`, `h2` y `h3`.

### Hierarchy
- **Display** (SemiBold 600, `1.875rem` / 30px, interlineado `1.15`, tracking `-0.025em`, `tabular-nums`): Cifras KPI principales en las tarjetas del Panel Principal.
- **Headline** (SemiBold 600, `1.5rem` / 24px, interlineado `1.25`, tracking `-0.025em`): Único `<h1>` por vista en cada módulo (`Heading` variante `page`).
- **Title** (SemiBold 600, `1rem` / 16px, interlineado `1.4`, tracking `-0.015em`): Títulos de secciones internas, tarjetas del Dashboard, encabezados de `Sheet` y `Dialog`.
- **Body** (Regular 400 / Medium 500 para énfasis, `0.875rem` / 14px, interlineado `1.5`): Celdas de tabla, controles de formulario, botones y texto descriptivo principal.
- **Label** (Medium 500, `0.75rem` / 12px, interlineado `1.33`, tracking `+0.025em`, mayúsculas en cabeceras de tabla): Encabezados `<th>` de tablas CRUD, metadatos, pills de rol y texto auxiliar.

### Named Rules
- **The Single H1 Rule.** El encabezado superior (`Header.vue`) nunca renderiza un título estático `<h1>` que compita con el módulo; muestra `SidebarTrigger` y breadcrumbs reales, cediendo la jerarquía `<h1>` exclusivamente al título de la página activa.
- **The Tabular Figures Rule.** Todo número dinámico, contador de resultados, porcentaje de completitud de perfil o cifra KPI debe llevar `tabular-nums` para evitar saltos horizontales al actualizarse.

## Layout

La aplicación opera bajo un shell persistente de barra lateral colapsable (`AppSidebar`, variante `inset`) y barra superior fija de `56px` (`3.5rem`, `.app-header-bar`) con `backdrop-blur`.

- **Ritmo de página CRUD (`.crud-page`)**: Padding horizontal consistente de `16px` en móvil (`px-4`) y `24px` desde `640px` (`sm:px-6`), con respiro superior de `24px` (`pt-6`) y separación vertical uniforme de `24px` (`gap-6`) entre cabecera, tabla y pie de paginación. Sin márgenes negativos compensatorios en tablas o barras de paginación.
- **Composición asimétrica del Dashboard**: Franja superior de 4 tarjetas KPI (`sm:grid-cols-2 xl:grid-cols-4`, `gap-4`) seguida por una proporción 8/4 (`lg:grid-cols-12`, `gap-6`) donde la lista de actividad/usuarios recientes lidera (2/3) y los accesos rápidos acompañan a la derecha (1/3).
- **Comportamiento responsivo**: Por debajo de `1024px` (`lg`), las cabeceras CRUD apilan título y toolbar; en móvil (`390px`), el buscador ocupa la primera fila al 100% y los controles secundarios (`filtro`, `Recargar`, `Guía`, `Nuevo`) se agrupan en una única fila horizontal compacta, mientras `SidebarTrigger` abre la navegación en drawer.
- **Transición de entrada de páginas (`.page-enter`)**: Cada cambio de vista (`PageTransition.vue` vinculado a `page.component`) entra con desplazamiento sutil de `8px` y fundido en `220ms cubic-bezier(0.22, 1, 0.36, 1) backwards`, liberando `transform: none` al terminar y desactivándose automáticamente con `prefers-reduced-motion: reduce`.

## Elevation & Depth

El sistema utiliza una **estrategia híbrida de capas tonales + bordes finos**, apoyándose en sombras mínimas únicamente para despegar superficies elevadas, menús flotantes y modales.

### Shadow Vocabulary
- **Micro Surface Lift (`shadow-2xs`)** (`0 1px 2px rgba(15, 23, 42, 0.04)`): Contorno imperceptible en tarjetas KPI y contenedores de tablas CRUD (`.app-surface-card`, `.crud-table-card`).
- **Control Tactile (`shadow-xs`)** (`0 1px 2px rgba(15, 23, 42, 0.05)`): Campos de entrada, checkboxes y botones outline.
- **Floating Overlay (`shadow-md` / `shadow-lg`)** (`0 10px 25px rgba(15, 23, 42, 0.08)`): Menús desplegables, tooltips con Portal, diálogos de confirmación y tarjeta dividida de autenticación.
- **Role Card Lift (`RoleSelect`)** (`0 12px 32px rgba(20, 184, 166, 0.12)`): Elevación exclusiva al seleccionar una tarjeta de rol en `/role-selection`.

### Named Rules
- **The Quiet Canvas Rule.** Las superficies descansan planas por defecto mediante contraste tonal (`cool-canvas` → `crisp-surface`) y bordes de `1px` (`hairline-slate`). Las sombras nunca sustituyen a la jerarquía de espacio ni se acumulan entre tarjetas anidadas.

## Shapes

El lenguaje formal favorece **esquinas suavemente redondeadas y coherentes por escala de contenedor**, comunicando claridad clínica sin rigidez ni aspecto caricaturesco:

- **Micro-controles (`4px`, `--radius-sm`)**: Checkboxes y pequeños indicadores internos.
- **Controles interactivos (`6px`, `--radius-md`)**: Botones, inputs, triggers de select e ítems de menú.
- **Contenedores de datos (`8px`, `--radius-lg`)**: Tablas CRUD (`.crud-table-card`) y alertas inline.
- **Tarjetas de sección y modales (`12px`, `xl`)**: Tarjetas KPI del Dashboard, secciones de panel y diálogos.
- **Superficies de bienvenida (`16px`, `2xl`)**: Tarjeta dividida de login y tarjetas de selección de rol.
- **Píldoras de estado (`9999px`, `full`)**: Badges de rol, estatus de usuario, interruptores (`status-switch`) y botón toggle de tema.

## Components

Los componentes priorizan claridad de estado, respuesta táctil contenida (`active:scale-[0.98]` en botones, `150ms ease-out`) y accesibilidad nativa mediante primitivos Reka UI.

### Buttons
- **Shape:** Esquinas suavemente redondeadas (`6px`), altura estándar `36px` (`h-9`, `32px` en `sm` y `36×36px` en botones de ícono).
- **Primary:** Relleno `clinical-teal` con texto blanco puro, padding `8px 16px`, hover al 90% de opacidad.
- **Hover / Focus:** Transición específica de color, borde, sombra y escala (`150ms ease-out`, nunca `transition-all`); anillo de foco de `3px` en `--ring/50`.
- **Outline / Ghost / Destructive:** `outline` sobre superficie blanca con borde fino para acciones secundarias y paginación; `ghost` transparente con relleno `accent` al hover para menús de fila (`size-9`, `aria-label="Acciones"`); `destructive` en `clinical-crimson` solo para confirmaciones irreversibles.

### Chips
- **Style:** Píldora completa (`9999px`), padding `2px 10px`, tipografía `12px` SemiBold, borde `border-current/15` (`.role-badge`).
- **State:** Colores semánticos por rol adaptados automáticamente a modo oscuro vía `resolveRoleBadgeClasses()`, con íconos SVG escalados uniformemente a `14×14px` (`.role-badge-icon`).

### Cards / Containers
- **Corner Style:** `12px` en tarjetas de panel (`.app-surface-card`) y `8px` en contenedores de tabla (`.crud-table-card`).
- **Background:** `crisp-surface` en claro, `dark-surface` en oscuro.
- **Shadow Strategy:** `shadow-2xs` en reposo + borde `1px` `hairline-slate`.
- **Internal Padding:** `20px` en tarjetas KPI; `16px 12px` por celda en tablas CRUD con hover sutil de fila (`bg-muted/40`).

### Inputs / Fields
- **Style:** Altura `36px`, radio `6px`, trazo `1px` `input-stroke`, padding `4px 12px`, texto `14px` en escritorio (`16px` en móvil para evitar zoom automático). Áreas multilínea estandarizadas en `.crud-textarea` (`min-h-[88px]`).
- **Focus:** Cambio de borde a `--ring` con halo externo de `3px` (`--ring/50`).
- **Error / Disabled:** Borde y halo en `clinical-crimson` (`aria-invalid`), mensaje inline inmediato con `InputError`; opacidad `50%` en estado deshabilitado. Checkboxes en reposo usan borde `muted-foreground/45` para visibilidad clara.

### Navigation
- **Sidebar (`AppSidebar`):** Ancho persistente colapsable a iconos en escritorio y drawer en móvil vía `SidebarTrigger`. Marca clínica en cabecera, íconos específicos por módulo (`Users`, `Shield`, `KeyRound`, `Blocks`, `Map`), ítem activo en `active-mint-wash` / `active-teal-deep` (alto contraste en modo oscuro), y pie con `RoleSwitcher` + `NavUser`.
- **Header (`.app-header-bar`):** Altura `56px` sticky con blur, `SidebarTrigger`, `Breadcrumbs` dinámicos, píldora de rol activo y botón toggle Claro/Oscuro.

### Signature Component: Patrón CRUD y Panel Lateral (`Sheet`)
Todos los módulos de gestión comparten las clases centralizadas `.crud-page`, `.crud-header`, `.crud-toolbar`, `.crud-table-card`, `.crud-pagination` y `.crud-sheet-footer`. Los `SelectTrigger` dentro de formularios ocupan siempre el `100%` de su columna (`w-full`) y los pies de `Sheet` se mantienen horizontales (`Cancelar` outline a la izquierda, acción primaria a la derecha) fijados al borde inferior con `backdrop-blur`. En la tabla de Usuarios, la completitud del perfil usa color semántico por umbral (`<40%` ámbar, `40–89%` teal primario, `100%` esmeralda) y un `Tooltip` accesible con Portal (`side="top"`).

## Do's and Don'ts

### Do:
- **Do** reutilizar las clases centralizadas `.crud-*`, `.app-surface-card`, `.app-header-bar`, `.role-badge` y `.status-switch` de `resources/css/app.css` en todos los módulos actuales y en los generados por `make:crud`.
- **Do** mantener un único `<h1>` por pantalla usando `<Heading variant="page">` y delegar la ubicación en el shell a los breadcrumbs del `Header`.
- **Do** aplicar `tabular-nums` en todas las cifras, porcentajes y contadores de paginación, y validar `w-full` en todos los `SelectTrigger` dentro de formularios.
- **Do** incluir `aria-label` en español en todo botón de solo ícono y `id`/`name` en todos los campos de búsqueda y formulario.
- **Do** usar primitivos accesibles con Portal (`Tooltip`, `Dialog`, `Sheet`, `DropdownMenu`) en lugar de capas posicionadas manualmente dentro de contenedores `overflow-auto`.

### Don't:
- **Don't** usar `transition-all` en controles interactivos; animar únicamente propiedades específicas (`color`, `background-color`, `border-color`, `box-shadow`, `transform`, `opacity`) por debajo de `250ms` con `ease-out`.
- **Don't** introducir gradientes arcoíris en barras de progreso, blobs difuminados decorativos en pantallas operativas ni literales `bg-white`/`bg-slate-*`/`bg-neutral-*` que rompan la paridad de modo oscuro.
- **Don't** usar márgenes negativos compensatorios (`-mx-1`, `mx-2`) para alinear tablas o paginación ni estilos inline como `style="color:red"`.
- **Don't** mostrar notificaciones médicas ficticias, botones OAuth sin ruta funcional ni métricas inventadas en interfaces activas.
