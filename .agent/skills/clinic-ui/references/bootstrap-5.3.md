# Referencia `clinic-ui` — Bootstrap 5.3.8 (`--bs-*` y `data-bs-theme`)

En **MedicalApp**, la hoja oficial cargada por la aplicación es `resources/css/clinic-bs5.css`. Usa [custom-bs5.css](../resources/custom-bs5.css) como referencia compacta de tokens de movimiento, glassmorphism y transiciones Vue sobre **Bootstrap 5.3.8** (`data-bs-theme="light" | "dark"`).

---

## 1. Layout, Responsividad Mobile-First y Jerarquía Espacial

### Patrón Maestro-Detalle responsivo (sin doble scroll ni ruptura de `sticky`)
```html
<div class="container-fluid px-0 clinic-stage-clip">
    <div class="row g-0">
        <!-- Área de exploración -->
        <main class="col-lg-7 col-xl-8 clinic-scroll-pane p-3 p-lg-4 min-w-0">
            <!-- Listado, agenda o timeline -->
        </main>

        <!-- Panel inspector fijo -->
        <aside
            class="col-lg-5 col-xl-4 bg-body-tertiary border-start border-secondary-subtle min-w-0"
        >
            <div class="sticky-lg-top p-3 p-lg-4" style="top: var(--clinic-header-height, 0px);">
                <!-- Detalle, pre-checklist y CTA -->
            </div>
        </aside>
    </div>
</div>
```

- **Por qué `.clinic-scroll-pane` en lugar de `vh-100` rígido:** descuenta la altura de la barra superior (`calc(100dvh - var(--clinic-header-height, 0px))`) y solo fija scroll interno en `lg+`, evitando doble scrollbar y recortes en móvil.
- **Anti-desbordamiento compatible con `sticky`:** usa `overflow-x: clip` en contenedores con descendientes `position: sticky` (reserva `overflow-x: hidden` para vistas sin `sticky`) y `min-width: 0` en hijos Grid/Flex.
- **Breakpoints progresivos y áreas táctiles:**
  - Móvil base (`< 640px`): columna única, espaciados con `clamp(...)`, inputs/botones con `min-height: 2.75rem–2.875rem` y botones de icono `>= 2.75rem × 2.75rem`.
  - Tablet (`640px–991px`): mayor holgura lateral y contenedores equilibrados sin botones aplastados.
  - Escritorio (`>= 992px` / `lg+`): Maestro-Detalle (`7/5`–`8/4`) o split asimétrico (`5fr / 7fr`).
- Reserva `.modal` únicamente para confirmaciones destructivas o interrupciones críticas.

### Tipografía fluida (`resources/css/clinic-bs5.css`)
- `--clinic-text-xs` (`12.5px` → `14px`) — badges, encabezados `<th>`, metadatos.
- `--clinic-text-sm` / `.small` (`14px` → `16.2px`) — descripciones, celdas, botones.
- `--clinic-text-base` / `--bs-body-font-size` (`15px` → `17.8px`) — cuerpo e inputs.
- `--clinic-text-title` (`16px` → `19.5px`) — títulos de tarjeta.
- `--clinic-text-section` (`18px` → `23px`) — secciones (`<h2>`).
- `--clinic-text-page` (`21px` → `29px`) — título de módulo.
- `--clinic-text-hero` (`25px` → `38px`) — cabeceras hero.

### Proporcionalidad estricta en grillas y escalas
- Calcula alturas/anchuras de slots mediante CSS Grid (`grid-template-rows`) o variables CSS dinámicas (`style="--slot-duration: 45;"`, `grid-row: span calc(var(--slot-duration) / 15)`). Nunca uses alturas fijas idénticas para duraciones distintas.

---

## 2. Clinical Frosted Glassmorphism (Capa Única)

- **Niveles definidos en `resources/css/clinic-bs5.css`:**
  - `.clinic-glass-shell`: navegación (`Sidebar`, `.app-header-bar`), opacidad `74%–76%`, `blur(16px)`.
  - `.clinic-glass-surface`: tarjetas/contenedores principales, opacidad `76%–78%`, `blur(14px–16px)`, borde especular superior `inset 0 1px 0`.
  - `.clinic-glass-overlay`: `Sheet`/`Offcanvas`, `Dialog`, `DropdownMenu`, opacidad `90%`, `blur(20px)`.
  - `.clinic-glass-subtle`: sub-contenedores internos **sin segundo `backdrop-filter`** (prohibido anidar blur).
- **Bordes y degradados semánticos sin hexadecimales fijos:**

```css
.clinic-panel {
    background: var(--clinic-glass-surface-bg);
    border: 1px solid var(--clinic-glass-surface-border);
    box-shadow:
        var(--clinic-shadow-glass),
        inset 0 1px 0 var(--clinic-glass-specular);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    backdrop-filter: blur(16px) saturate(140%);
}

.clinic-panel-accent {
    background: linear-gradient(
        155deg,
        color-mix(in srgb, var(--clinic-banner-start) 95%, transparent) 0%,
        color-mix(in srgb, var(--clinic-banner-end) 94%, transparent) 100%
    );
    border-right: 1px solid rgba(var(--bs-white-rgb), 0.16);
}

@supports not (backdrop-filter: blur(1px)) {
    .clinic-panel {
        background: var(--clinic-glass-overlay-bg);
    }
}

@media (prefers-reduced-transparency: reduce) {
    .clinic-panel {
        background: var(--clinic-glass-overlay-bg);
        -webkit-backdrop-filter: none;
        backdrop-filter: none;
    }
}
```

---

## 3. Prevención de Errores y Recuperación Guiada

### Estados de conflicto accionables (`.alert` + `<button>`)
1. Bloquea el botón primario con `disabled` (y muestra la causa visible con `aria-describedby` si corresponde).
2. Marca el bloque en conflicto en contexto:
   `class="border border-2 border-danger bg-danger-subtle text-danger-emphasis rounded-3 p-3 clinic-border-dashed"`
3. Renderiza una alerta contextual con chips de resolución en 1 clic usando **siempre `<button type="button">`** (nunca `<span>` con `role="button"`):

```html
<div class="alert alert-danger border-danger-subtle mb-3" role="alert">
    <div class="fw-semibold small mb-2">
        Conflicto horario con otro turno asignado (09:30 – 10:00).
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary rounded-pill"
        >
            Mover a 10:30
        </button>
        <button
            type="button"
            class="btn btn-sm btn-outline-secondary rounded-pill"
        >
            Cambiar a Box 2
        </button>
    </div>
</div>
```

### Validación de restricciones cruzadas (Soft Warnings)
```html
<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">
    Fuera de preferencia del paciente
</span>
```

### Pre-checklists antes del CTA
```html
<ul class="list-group list-group-flush border rounded-3 mb-3 small">
    <li class="list-group-item d-flex align-items-center justify-content-between bg-transparent">
        <span>Historia clínica verificada</span>
        <span class="text-success fw-semibold">Listo</span>
    </li>
    <li class="list-group-item bg-transparent">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="checkConsent" />
            <label class="form-check-label" for="checkConsent">
                Consentimiento informado confirmado
            </label>
        </div>
    </li>
</ul>
```

---

## 4. Estados del Sistema, Contraste y Accesibilidad

- **Cobertura completa:** contempla `:hover`, `:focus-visible` (respetando `--bs-focus-ring-color`), `:active`, `:disabled`, estado vacío (`.text-center.py-5.text-body-secondary`) y carga.
- **Legibilidad en deshabilitados:** [custom-bs5.css](../resources/custom-bs5.css) ajusta `.btn:disabled` usando `--bs-secondary-bg` + `--bs-secondary-color` y opacidad `1` para evitar etiquetas ilegibles en pantallas brillantes.
- **Modo oscuro nativo (`data-bs-theme`):** prohibido escribir colores hexadecimales fijos (`#ffffff`, `#f8f9fa`, `#000000`). Usa exclusivamente `var(--bs-body-color)`, `var(--bs-secondary-bg)`, `var(--bs-border-color)`, `rgba(var(--bs-*-rgb), ...)` y clases `-subtle` / `-emphasis`.

---

## 5. Coreografía de Movimiento GPU y Transiciones Vue

### Skeleton Screens nativos
```html
<div class="placeholder-glow" aria-busy="true" aria-label="Cargando panel">
    <span class="placeholder col-5 rounded mb-2"></span>
    <span class="placeholder col-12 rounded mb-2" style="height: 3.25rem;"></span>
    <span class="placeholder col-8 rounded"></span>
</div>
```

### Confirmaciones de flujo en `.offcanvas.offcanvas-end`
```html
<div
    class="offcanvas offcanvas-end"
    tabindex="-1"
    id="bookingConfirmationCanvas"
    aria-labelledby="bookingConfirmationLabel"
>
    <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title fs-5" id="bookingConfirmationLabel">
            Cita confirmada
        </h2>
        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="offcanvas"
            aria-label="Cerrar"
        ></button>
    </div>
    <div class="offcanvas-body">
        <!-- Resumen del registro creado -->
    </div>
    <div class="p-3 border-top bg-body-tertiary d-flex flex-wrap justify-content-end gap-2">
        <button
            type="button"
            class="btn btn-outline-secondary"
            data-bs-dismiss="offcanvas"
        >
            Cerrar
        </button>
        <button type="button" class="btn btn-primary">
            Agendar otra cita
        </button>
    </div>
</div>
```

### Transiciones nativas de Vue (`<Transition>` y `<TransitionGroup>`)
```vue
<Transition name="clinic-fade-slide">
    <InputError v-if="errors.email" :message="errors.email" />
</Transition>

<TransitionGroup name="clinic-fade-slide" tag="ul" class="list-unstyled d-grid gap-2">
    <li v-for="item in items" :key="item.id">
        {{ item.label }}
    </li>
</TransitionGroup>
```

### Curvas, propiedades GPU y tiempos calibrados
- Definidos en [custom-bs5.css](../resources/custom-bs5.css) sin `transition: all` y sin animar layout (`width`, `height`, `top`, `left`, `margin`, `padding`):
  - Interacciones directas (`color`, `background-color`, `border-color`, `box-shadow`, `transform`, `opacity`): `150ms–200ms`.
  - Curvas: `--clinic-ease-out: cubic-bezier(0.16, 1, 0.3, 1)`, `--clinic-ease-spring: cubic-bezier(0.22, 1, 0.36, 1)` y `--clinic-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1)`.
  - `.offcanvas` y `.modal.fade .modal-dialog`: `250ms var(--clinic-ease-out)`.
  - Stagger máximo acumulado: `350ms`.
  - `@media (prefers-reduced-motion: reduce)` incluido para controles, modales y clases de `<Transition>` / `<TransitionGroup>`.
