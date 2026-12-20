---
name: clinic-ui
description: >-
  Clinical and operational UI/UX architecture rules for MedicalApp built
  exclusively on Bootstrap 5.3.8 (--bs-* tokens, data-bs-theme) and 100% native
  CSS (zero Tailwind utilities or @apply), keeping Reka UI strictly headless for
  accessibility/portals. Covers non-destructive visual refactors, mobile-first
  adaptive responsiveness with touch ergonomics, single-layer clinical frosted
  glassmorphism, GPU-accelerated microinteractions, Vue Transition and
  TransitionGroup choreography, Master-Detail layouts, proportional CSS Grid
  timelines, actionable conflicts, dark-mode parity, native skeleton screens,
  and confirmation drawers (Offcanvas/Sheet). Use whenever designing, building,
  migrating, polishing, or auditing any UI view or component in MedicalApp.
---

# Skill: `clinic-ui` — Arquitectura UI/UX Bootstrap 5.3.8 para MedicalApp

Esta skill gobierna el diseño, el pulido visual y la migración de **todas las interfaces de MedicalApp** sobre **Bootstrap 5.3.8 (`--bs-*` + `data-bs-theme`) y CSS 100% nativo** (`resources/css/clinic-bs5.css`).

---

## 0. Regla de Stack Oficial y Preservación Funcional (Obligatoria)

- **Única librería de estilos permitida:** **Bootstrap 5.3.8** + **CSS 100% nativo** (sin clases utilitarias de Tailwind, sin `@apply` y sin dependencias de terceros para estilos).
- **Primitivos interactivos (`resources/js/components/ui/*`):** se conserva **Reka UI** únicamente como capa headless (portales, foco, teclado, `v-model`, slots), estilizada 100% con clases Bootstrap 5.3.8 y clases nativas `.clinic-*` definidas en `resources/css/clinic-bs5.css`.
- **Modo oscuro:** usar exclusivamente `data-bs-theme="light" | "dark"` y tokens `--bs-*` / `--clinic-*`.
- **Referencia completa de marcado y tokens Bootstrap 5.3.8:** [bootstrap-5.3.md](./references/bootstrap-5.3.md), hoja de referencia compacta [custom-bs5.css](./resources/custom-bs5.css) y hoja base de la aplicación [resources/css/clinic-bs5.css](../../../resources/css/clinic-bs5.css).
- *(Durante la migración por fases, Tailwind permanece temporalmente aislado en `resources/css/app.css` solo para módulos pendientes; queda prohibido introducir nuevas clases Tailwind en cualquier archivo nuevo o modificado.)*

### 0.1 Preservación Funcional en Refactors Visuales
Cuando la tarea sea mejorar exclusivamente UI/UX, responsividad, glassmorphism o animaciones de una vista/componente existente:
- **Cero alteración funcional:** mantén intactos todos los `v-if`, `v-for`, `v-model`, `computed`, `watch`, `emit`, `props`, llamadas a servicios/APIs, manejadores de eventos, reglas de validación y atributos de accesibilidad (`aria-*`, `for`, `id`, `name`, `autocomplete`, `tabindex`, `data-test`).
- **Wrappers seguros:** si necesitas envolver elementos para layout responsivo o animaciones (`<Transition>` / `<TransitionGroup>`), asegúrate de no romper el flujo reactivo, la asociación `label`–`input` ni la navegación por teclado.
- **Respeto total al fondo existente:** conserva el fondo actual de la vista/componente (`AppBackground.vue` o el lienzo vigente) e integra las superficies de forma armónica encima, sin reemplazarlo por fondos opacos que rompan el contexto visual.

---

## 1. Layout, Grilla, Responsividad y Jerarquía Espacial

### 1.1 Patrón Maestro-Detalle sin modales intrusivos
- En vistas operativas o transaccionales (agendas, triaje, colas, evolución, asignación de camas/consultorios), divide el espacio en **dos columnas en escritorio (`lg`+):**
  - **Área de exploración (~58%–66%, `7/5` u `8/4`)**: listado, calendario o línea de tiempo desplazable.
  - **Panel inspector (~33%–42%)**: panel lateral fijo (`sticky`) con borde divisor fino a la izquierda para inspeccionar, editar o confirmar sin perder contexto.
- **Altura segura en shells con barra superior fija:** evita `100vh` rígido dentro de apps con header sticky (crea doble scroll y recorta el pie). Usa `calc(100dvh - var(--clinic-header-height, 3.5rem))` únicamente en `lg+`, permitiendo apilado vertical natural en móvil. Asegúrate de que ningún ancestro del panel `sticky` tenga `overflow: hidden` o `overflow: auto` (si necesitas contener desbordamiento horizontal, usa `overflow-x: clip`).
- **Modales restringidos:** reserva `Dialog` / `.modal` exclusivamente para confirmaciones destructivas irreversibles o interrupciones críticas de seguridad clínica.

### 1.2 Diferenciación de superficies mediante capas tonales
- Evita sombras pesadas (`shadow-lg`) y fondos saturados para separar secciones.
- Jerarquiza las superficies únicamente mediante **contraste tonal sutil** (lienzo base → superficie de tarjeta → superficie secundaria/tinte) y **bordes finos de `1px`** basados en tokens semánticos.

### 1.3 Proporcionalidad estricta en grillas y escalas
- En líneas de tiempo, agendas médicas, turnos o barras comparativas sobre un eje escalado, calcula la altura o anchura proporcionalmente con **CSS Grid (`grid-template-rows`)** o variables CSS dinámicas (`style="--slot-duration: 45; --slot-span: 3;"`).
- **Prohibido** asignar alturas fijas uniformes a bloques que representen duraciones o magnitudes distintas (ej. una consulta de 15 min no puede verse igual que un procedimiento de 60 min).

### 1.4 Responsividad Adaptativa Mobile-First y Ergonomía Táctil
- **Breakpoints progresivos claros (CSS Grid / Flexbox):**
  - **Móvil base (`< 640px`):** columna única (`minmax(0, 1fr)`), espaciados fluidos con `clamp(...)` y acciones apiladas o en fila con `flex-wrap`.
  - **Tablet (`640px–991px`):** contenedor balanceado con mayor aire lateral y grillas de 2 columnas cuando el contenido lo permita sin comprimir controles.
  - **Escritorio (`>= 992px` / `lg+`):** layouts Maestro-Detalle (`7/5`–`8/4`) o paneles divididos asimétricos (`5fr / 7fr`) con ancho máximo legible.
- **Anti-desbordamiento y legibilidad:**
  - Aplica `overflow-x: hidden` en contenedores raíz sin `position: sticky` (o `overflow-x: clip` cuando existan descendientes `sticky`).
  - Declara `min-width: 0` en hijos de Grid/Flex que contengan textos largos, tablas o inputs.
  - Evita truncamientos que oculten información clínica crítica y nunca permitas botones aplastados o recortados en pantallas estrechas (`<= 380px`).
- **Áreas táctiles cómodas en móvil:**
  - Controles interactivos principales (inputs, selects, botones): `min-height: 2.75rem–2.875rem` (`44px–46px`).
  - Botones de solo icono (ej. mostrar/ocultar contraseña, cerrar, acciones rápidas): `min-width: 2.75rem; min-height: 2.75rem`.
  - En campos con iconos internos (inicial o final), reserva `padding-inline-start` / `padding-inline-end` suficiente para que el texto nunca colisione con el icono.

---

## 2. Prevención de Errores y Recuperación Guiada

### 2.1 Estados de conflicto accionables (nunca errores sin salida)
Ante una colisión (solapamiento horario, alergia/interacción, cupo excedido, regla de negocio incumplida):
1. **Bloquea el envío primario** (`disabled` o `aria-disabled="true"` con prevención de envío) manteniendo legible su etiqueta.
2. **Señaliza el elemento en conflicto directamente en contexto** con borde de peligro discontinuo (`border-2 border-dashed`), fondo translúcido semántico de peligro y texto de alto contraste.
3. **Muestra una alerta contextual** (`role="alert"`) que explique brevemente la causa e incluya **chips de resolución en 1 clic** (ej. *"Mover a 10:30"*, *"Cambiar a Consultorio 2"*).
   - **Regla de accesibilidad:** los chips accionables deben ser siempre elementos `<button type="button">` nativos con estilo píldora; nunca `<span>` o `<div>` con `role="button"`.

### 2.2 Validación de restricciones cruzadas (Soft Warnings)
- Si una acción o resolución automática contradice una preferencia previa del usuario pero no impide completar el flujo, renderiza un **badge de advertencia no bloqueante** junto al control afectado (tono ámbar/warning semántico con borde sutil y contraste garantizado en claro y oscuro).

### 2.3 Pre-checklists antes del CTA
- Inmediatamente encima del botón de envío principal, agrupa los requisitos previos en una lista compacta con icono de estado por ítem (cumplido vs. pendiente) y casillas de verificación reales cuando el requisito exija confirmación manual explícita del operador.

---

## 3. Estados del Sistema, Contraste y Accesibilidad

### 3.1 Cobertura completa de estados
Todo control o vista interactiva debe definir explícitamente los 6 estados:
1. `:hover` (cambio tonal, de borde o elevación sutil contenida)
2. `:focus-visible` (anillo de foco nítido con token de foco `--bs-focus-ring-color`)
3. `:active` (micro-respuesta táctil sutil, ej. `scale(0.985)`)
4. `:disabled` / `aria-disabled="true"`
5. **Estado vacío** (centrado, tipografía atenuada y acción sugerida cuando aplique)
6. **Estado de carga** (skeleton estructural, nunca pantalla en blanco)

### 3.2 Legibilidad en estados deshabilitados
- Si la opacidad por defecto de un botón deshabilitado compromete la lectura en pantallas clínicas muy iluminadas, reemplaza la opacidad baja por un contraste tonal explícito (superficie neutra atenuada + texto de énfasis secundario legible) para que el usuario siempre distinga qué acción está bloqueada.

### 3.3 Modo oscuro nativo sin literales fijos
- **Prohibido** escribir colores hexadecimales fijos (`#ffffff`, `#f8f9fa`, `#000000`) ni clases neutras hardcodeadas (`bg-white`, `bg-slate-*`) en estilos de componentes.
- Usa exclusivamente tokens semánticos del sistema activo (`--bs-body-bg`, `--bs-secondary-bg`, `--bs-tertiary-bg`, `--bs-border-color`, `--bs-white-rgb`, `--clinic-*` y clases `-subtle` / `-emphasis`).

### 3.4 Tipografía fluida adaptable a la resolución (`clamp()` + `rem`)
- **Prohibido** fijar tamaños de fuente pequeños en `px` o `0.6875rem` / `0.75rem` rígidos y prohibido depender de `em` anidados (`.small` en `clinic-bs5.css` usa `var(--clinic-text-sm)` basado en `rem` para evitar reducción recursiva).
- Usa exclusivamente la escala fluida nativa de `resources/css/clinic-bs5.css` (se adapta de forma continua desde móvil `390px` hasta laptops `1280–1440px`, Full HD `1920px` y QHD/4K `2560px+` respetando siempre el zoom del navegador):
  - `.clinic-text-xs` (`12.5px` → `14px`): badges, encabezados `<th>`, metadatos.
  - `.clinic-text-sm` / `.small` (`14px` → `16.2px`): descripciones secundarias, celdas de tabla, botones, navegación lateral.
  - `.clinic-text-base` / `--bs-body-font-size` (`15px` → `17.8px`): texto principal, títulos de ítems accionables, campos de formulario.
  - `.clinic-text-title` (`16px` → `19.5px`): títulos de tarjetas y subtítulos.
  - `.clinic-text-section` (`18px` → `23px`): encabezados de sección (`<h2>`).
  - `.clinic-text-page` (`21px` → `29px`): título principal de módulo (`<Heading variant="page">`).
  - `.clinic-text-hero` (`25px` → `38px`): saludo/cabecera hero de dashboards.

### 3.5 Clinical Frosted Glassmorphism y Fondo SVG de Salud
- **Fondo SVG clínico (`AppBackground.vue`):** montado en `z-index: 0` (`pointer-events: none; aria-hidden="true"`), 100% vectorial (topografía clínica, onda ECG minimalista, cruz médica geométrica y nodos biomédicos) y controlado por variables CSS (`--clinic-bg-*`) para paridad automática entre `light` y `dark`.
- **Capas calibradas de vidrio (garantizando WCAG AA ≥ 4.5:1 / AAA ≥ 7:1):**
  - `.clinic-glass-shell`: navegación (`Sidebar`, `.app-header-bar`), opacidad `74%–76%`, `blur(16px)`.
  - `.clinic-glass-surface` (aplicado por defecto a `.card`, `.app-surface-card`, `.crud-table-card`): superficies de lectura y datos, opacidad **`76%–78%`**, `blur(14px–16px)`, borde especular superior `inset 0 1px 0`.
  - `.clinic-glass-overlay`: paneles elevados (`Sheet`/`Offcanvas`, `Dialog`, `DropdownMenu`), opacidad **`90%`**, `blur(20px)`.
  - `.clinic-glass-subtle`: sub-contenedores internos **sin segundo `backdrop-filter`** (prohibido anidar blur sobre blur para proteger rendimiento GPU en gama media y móvil).
- **Bordes y tintes translúcidos:** construye bordes, reflejos y degradados sutiles usando `rgba(var(--bs-*-rgb), ...)` o `color-mix(in srgb, var(--clinic-*) ..., transparent)` sobre los tokens del tema, sin hexadecimales fijos.
- **Contraste obligatorio sobre vidrio:**
  - Texto secundario reforzado (`#475569` en claro / `#cbd5e1` en oscuro mediante `--bs-secondary-color`) para evitar textos lavados.
  - Campos de formulario (`.form-control`, `.form-select`) con alta opacidad (`--clinic-input-bg`: `92%` claro / `78%` oscuro).
  - Fallback sólido obligatorio para `@supports not (backdrop-filter: blur(1px))` y `@media (prefers-reduced-transparency: reduce)`.

---

## 4. Coreografía de Movimiento y Microinteracciones

### 4.1 Skeleton Screens estructurales
- Para carga inicial o recarga de paneles, usa esqueletos animados que imiten la geometría real del contenido (cabecera, filas, badges, tarjetas).
- **Evita** spinners centrados a pantalla completa que oculten el layout.

### 4.2 Confirmaciones de flujo en paneles laterales (`Sheet` / `.offcanvas`)
- Al completar flujos complejos (agendar cita, registrar evolución, emitir orden), prioriza un panel lateral derecho (`Sheet` en MedicalApp, `.offcanvas.offcanvas-end` en Bootstrap) sobre un modal centrado para mantener visible el contexto actualizado al fondo.
- Incluye siempre **dos acciones claras en el pie**:
  1. Acción secundaria para cerrar/volver al contexto.
  2. Acción primaria para iniciar una nueva iteración del flujo (ej. *"Agendar otra cita"*).

### 4.3 Rendimiento GPU, Curvas Calibradas y Microinteracciones
- **Propiedades permitidas y prohibidas:**
  - Prioriza propiedades aceleradas por GPU (`transform`, `opacity`, `backdrop-filter`) y transiciones cromáticas discretas (`color`, `background-color`, `border-color`, `box-shadow`).
  - **Prohibido** usar `transition: all` (genera parpadeos al cambiar de tema y penaliza rendimiento).
  - **Prohibido** animar propiedades costosas de layout (`width`, `height`, `top`, `left`, `margin`, `padding`) en bucles o estados frecuentes.
- **Curvas y duraciones de referencia (`150ms–320ms` para interacciones directas):**
  - `--clinic-ease-out: cubic-bezier(0.16, 1, 0.3, 1)` / `--clinic-ease-spring: cubic-bezier(0.22, 1, 0.36, 1)` para movimiento físico, entrada y microinteracciones:
    - Elevación sutil en hover de CTAs/enlaces: `translate3d(0, -1px, 0)` (`180ms`).
    - Feedback táctil en `:active`: `scale(0.985)` (`120ms`).
    - Realce de icono en `:focus-within` del campo: `scale(1.06)` + cambio a `--bs-primary` (`180ms–220ms`).
    - Apertura/cierre de paneles laterales (`Sheet` / `.offcanvas`) y diálogos: `250ms`.
    - Entrada inicial de tarjetas/formularios: `260ms–360ms` (retraso escalonado máximo acumulado **`350ms`**).
  - `--clinic-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1)` para cambios de color, borde y sombra (`150ms–200ms`).

### 4.4 Transiciones Nativas de Vue (`<Transition>` y `<TransitionGroup>`)
- Envuelve mensajes de error de validación, banners de estado, alertas contextuales e intercambios condicionales (`v-if`) con `<Transition>` animando únicamente `opacity` y `transform: translate3d(0, -4px, 0)` (`180ms–220ms`).
- Usa `<TransitionGroup>` con clase `*-move` basada en `transform` para listas o chips dinámicos que se reordenan, agregan o eliminan.
- **Accesibilidad obligatoria:** incluye siempre `@media (prefers-reduced-motion: reduce)` anulando animaciones, keyframes y todas las transiciones (incluidas las clases `*-enter-active` y `*-leave-active` de Vue).

---

## 5. Checklist de Verificación Rápida

Antes de dar por terminada o aprobada una pantalla con `clinic-ui`, comprueba:
- [ ] En refactors visuales puros, ¿se conservaron intactos `v-if`, `v-for`, `v-model`, `computed`, `watch`, `emit`, props, APIs, accesibilidad y el fondo existente?
- [ ] ¿El layout es mobile-first con breakpoints progresivos (`< 640px`, `640px–991px`, `>= 992px`), `min-width: 0`, `overflow-x: clip/hidden` (sin romper `sticky`) y áreas táctiles mínimas de `2.75rem`?
- [ ] ¿Se evitó el modal innecesario usando Maestro-Detalle o panel lateral (`Sheet` / `Offcanvas`) y se usaron escalas proporcionales en timelines/métricas?
- [ ] ¿Todo error de conflicto bloquea el CTA, marca el origen con borde discontinuo y ofrece recuperación en 1 clic con `<button type="button">`?
- [ ] ¿El glassmorphism usa una sola capa de `backdrop-filter` (sin blur anidado), bordes `rgba`/`color-mix`, contraste AA/AAA en claro/oscuro y fallbacks `@supports` + `prefers-reduced-transparency`?
- [ ] ¿Se priorizaron propiedades GPU (`transform`, `opacity`), se evitó `transition: all` y animar layout (`width`/`height`/`top`/`left`/`margin`), y se usó `<Transition>`/`<TransitionGroup>` respetando `prefers-reduced-motion: reduce`?
- [ ] ¿Existen los 6 estados (`hover`, `focus-visible`, `active`, `disabled` legible, `empty`, `loading` con skeleton) y paridad claro/oscuro sin colores hexadecimales fijos?
