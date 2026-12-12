---
name: clinic-ui
description: >-
  Clinical and operational UI/UX architecture rules for MedicalApp built
  exclusively on Bootstrap 5.3.8 (--bs-* tokens, data-bs-theme) and 100% native
  CSS (zero Tailwind utilities or @apply), keeping Reka UI strictly headless for
  accessibility/portals. Covers non-intrusive Master-Detail layouts, proportional
  CSS Grid timelines, actionable conflict resolution with 1-click recovery chips,
  non-blocking soft warnings, pre-CTA checklists, full interactive and disabled
  accessibility states, dark-mode parity, native skeleton screens, confirmation
  drawers (Offcanvas/Sheet), and calibrated motion choreography. Use whenever
  designing, building, migrating, or auditing any UI view or component in MedicalApp.
---

# Skill: `clinic-ui` — Arquitectura UI/UX Bootstrap 5.3.8 para MedicalApp

Esta skill gobierna el diseño y la migración de **todas las interfaces de MedicalApp** sobre **Bootstrap 5.3.8 (`--bs-*` + `data-bs-theme`) y CSS 100% nativo** (`resources/css/clinic-bs5.css`).

---

## 0. Regla de Stack Oficial (Obligatoria)

- **Única librería de estilos permitida:** **Bootstrap 5.3.8** + **CSS 100% nativo** (sin clases utilitarias de Tailwind, sin `@apply` y sin dependencias de terceros para estilos).
- **Primitivos interactivos (`resources/js/components/ui/*`):** se conserva **Reka UI** únicamente como capa headless (portales, foco, teclado, `v-model`, slots), estilizada 100% con clases Bootstrap 5.3.8 y clases nativas `.clinic-*` definidas en `resources/css/clinic-bs5.css`.
- **Modo oscuro:** usar exclusivamente `data-bs-theme="light" | "dark"` y tokens `--bs-*` / `--clinic-*`.
- **Referencia completa de marcado y tokens Bootstrap 5.3.8:** [bootstrap-5.3.md](./references/bootstrap-5.3.md) y hoja base [resources/css/clinic-bs5.css](../../../resources/css/clinic-bs5.css).
- *(Durante la migración por fases, Tailwind permanece temporalmente aislado en `resources/css/app.css` solo para módulos pendientes; queda prohibido introducir nuevas clases Tailwind en cualquier archivo nuevo o modificado.)*

---

## 1. Layout, Grilla y Jerarquía Espacial

### 1.1 Patrón Maestro-Detalle sin modales intrusivos
- En vistas operativas o transaccionales (agendas, triaje, colas, evolución, asignación de camas/consultorios), divide el espacio en **dos columnas en escritorio (`lg`+):**
  - **Área de exploración (~58%–66%, `7/5` u `8/4`)**: listado, calendario o línea de tiempo desplazable.
  - **Panel inspector (~33%–42%)**: panel lateral fijo (`sticky`) con borde divisor fino a la izquierda para inspeccionar, editar o confirmar sin perder contexto.
- **Altura segura en shells con barra superior fija:** evita `100vh` rígido dentro de apps con header sticky (crea doble scroll y recorta el pie). Usa `calc(100dvh - var(--app-header-height, 3.5rem))` únicamente en `lg+`, permitiendo apilado vertical natural en móvil. Asegúrate de que ningún ancestro del panel `sticky` tenga `overflow: hidden` o `overflow: auto`.
- **Modales restringidos:** reserva `Dialog` / `.modal` exclusivamente para confirmaciones destructivas irreversibles o interrupciones críticas de seguridad clínica.

### 1.2 Diferenciación de superficies mediante capas tonales
- Evita sombras pesadas (`shadow-lg`) y fondos saturados para separar secciones.
- Jerarquiza las superficies únicamente mediante **contraste tonal sutil** (lienzo base → superficie de tarjeta → superficie secundaria/tinte) y **bordes finos de `1px`** basados en tokens semánticos.

### 1.3 Proporcionalidad estricta en grillas y escalas
- En líneas de tiempo, agendas médicas, turnos o barras comparativas sobre un eje escalado, calcula la altura o anchura proporcionalmente con **CSS Grid (`grid-template-rows`)** o variables CSS dinámicas (`style="--slot-duration: 45; --slot-span: 3;"`).
- **Prohibido** asignar alturas fijas uniformes a bloques que representen duraciones o magnitudes distintas (ej. una consulta de 15 min no puede verse igual que un procedimiento de 60 min).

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
1. `:hover` (cambio tonal o de borde contenido)
2. `:focus-visible` (anillo de foco nítido con token de foco)
3. `:active` (micro-respuesta táctil sutil, ej. `scale(0.98)`)
4. `:disabled` / `aria-disabled="true"`
5. **Estado vacío** (centrado, tipografía atenuada y acción sugerida cuando aplique)
6. **Estado de carga** (skeleton estructural, nunca pantalla en blanco)

### 3.2 Legibilidad en estados deshabilitados
- Si la opacidad por defecto de un botón deshabilitado compromete la lectura en pantallas clínicas muy iluminadas, reemplaza la opacidad baja por un contraste tonal explícito (superficie neutra atenuada + texto de énfasis secundario legible) para que el usuario siempre distinga qué acción está bloqueada.

### 3.3 Modo oscuro nativo sin literales fijos
- **Prohibido** escribir colores hexadecimales fijos (`#ffffff`, `#f8f9fa`, `#000000`) ni clases neutras hardcodeadas (`bg-white`, `bg-slate-*`) en estilos de componentes.
- Usa exclusivamente tokens semánticos del sistema activo (`--bs-body-bg`, `--bs-secondary-bg`, `--bs-tertiary-bg`, `--bs-border-color`, `--clinic-*` y clases `-subtle` / `-emphasis`).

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
- **Fondo SVG clínico (`AppBackground.vue`):** montado a nivel de `AppShell` en `z-index: 0` (`pointer-events: none; aria-hidden="true"`), 100% vectorial (topografía clínica, onda ECG minimalista, cruz médica geométrica y nodos biomédicos) y controlado por variables CSS (`--clinic-bg-*`) para paridad automática entre `light` y `dark`.
- **3 niveles de vidrio calibrado (garantizando WCAG AA ≥ 4.5:1 / AAA ≥ 7:1):**
  - `.clinic-glass-shell`: navegación (`Sidebar`, `.app-header-bar`), opacidad `74%–76%`, `blur(16px)`.
  - `.clinic-glass-surface` (aplicado por defecto a `.card`, `.app-surface-card`, `.crud-table-card`): superficies de lectura y datos, opacidad **`76%–78%`**, `blur(14px)`, borde especular superior `inset 0 1px 0`.
  - `.clinic-glass-overlay`: paneles elevados (`Sheet`/`Offcanvas`, `Dialog`, `DropdownMenu`), opacidad **`90%`**, `blur(20px)`.
  - `.clinic-glass-subtle`: sub-contenedores internos **sin segundo `backdrop-filter`** (prohibido anidar blur sobre blur para proteger rendimiento GPU).
- **Contraste obligatorio sobre vidrio:**
  - Texto secundario reforzado (`#475569` en claro / `#cbd5e1` en oscuro) para evitar textos lavados.
  - Campos de formulario (`.form-control`, `.form-select`) con alta opacidad (`--clinic-input-bg`: `92%` claro / `78%` oscuro).
  - Fallback sólido obligatorio para `@media (prefers-reduced-transparency: reduce)` y `@supports not (backdrop-filter: blur(1px))`.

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

### 4.3 Tiempos de transición calibrados y movimiento reducido
- **Prohibido usar `transition: all`** (genera parpadeos al cambiar de tema y penaliza rendimiento). Anima únicamente propiedades específicas (`color`, `background-color`, `border-color`, `box-shadow`, `transform`, `opacity`).
- **Tiempos de referencia:**
  - Cambios de estado, bordes y botones: `150ms cubic-bezier(0.16, 1, 0.3, 1)`.
  - Apertura/cierre de paneles laterales (`Sheet` / `.offcanvas`), colapsables y diálogos: `250ms cubic-bezier(0.16, 1, 0.3, 1)`.
  - Retrasos escalonados (`animation-delay`): nunca superar **`350ms` acumulados** en flujos repetitivos.
- **Obligatorio:** respeta siempre `@media (prefers-reduced-motion: reduce)` anulando transiciones y animaciones no esenciales.

---

## 5. Checklist de Verificación Rápida

Antes de dar por terminada una pantalla construida con `clinic-ui`, comprueba:
- [ ] ¿Se evitó el modal innecesario usando Maestro-Detalle o panel lateral (`Sheet` / `Offcanvas`)?
- [ ] ¿Las alturas/anchuras de bloques temporales o métricas son proporcionales a su magnitud real?
- [ ] ¿Todo error de conflicto bloquea el CTA, marca el origen con borde discontinuo y ofrece recuperación en 1 clic con `<button type="button">`?
- [ ] ¿Existen los 6 estados (`hover`, `focus-visible`, `active`, `disabled` legible, `empty`, `loading` con skeleton)?
- [ ] ¿Funciona en modo claro y modo oscuro sin un solo color hexadecimal fijo?
- [ ] ¿Se evitó `transition: all` y se respetó `prefers-reduced-motion: reduce`?
