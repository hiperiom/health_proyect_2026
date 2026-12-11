# Referencia `clinic-ui` — Bootstrap 5.3.8 (`--bs-*` y `data-bs-theme`)

Usa esta referencia únicamente en vistas o proyectos que ejecuten **Bootstrap 5.3.8** de forma nativa (con `data-bs-theme="light"` / `"dark"`). Importa [custom-bs5.css](../resources/custom-bs5.css) inmediatamente después de `bootstrap.min.css`.

---

## 1. Layout, Grilla y Jerarquía Espacial

### Patrón Maestro-Detalle sin modales intrusivos
```html
<div class="container-fluid px-0">
    <div class="row g-0">
        <!-- Área de exploración -->
        <main class="col-lg-7 col-xl-8 clinic-scroll-pane p-3 p-lg-4">
            <!-- Listado, agenda o timeline -->
        </main>

        <!-- Panel inspector fijo -->
        <aside
            class="col-lg-5 col-xl-4 bg-body-tertiary border-start border-secondary-subtle"
        >
            <div class="sticky-lg-top p-3 p-lg-4" style="top: var(--clinic-header-height, 0px);">
                <!-- Detalle, pre-checklist y CTA -->
            </div>
        </aside>
    </div>
</div>
```

- **Por qué `.clinic-scroll-pane` en lugar de `vh-100` rígido:** descuenta la altura de la barra superior (`calc(100dvh - var(--clinic-header-height, 0px))`) y solo fija scroll interno en `lg+`, evitando doble scrollbar y recortes en móvil.
- Reserva `.modal` únicamente para confirmaciones destructivas o interrupciones críticas.

### Diferenciación de superficies con tokens nativos
- Evita `.shadow-lg` y fondos saturados.
- Separa jerarquía con `var(--bs-body-bg)`, `var(--bs-tertiary-bg)`, `.bg-body-secondary` y bordes finos con `.border` (`var(--bs-border-color)`) o `.border-secondary-subtle` (que adapta contraste en ambos temas `light` y `dark`).

### Proporcionalidad estricta en grillas y escalas
- Calcula alturas/anchuras de slots mediante CSS Grid (`grid-template-rows`) o variables CSS dinámicas (`style="--slot-duration: 45;"`, `grid-row: span calc(var(--slot-duration) / 15)`). Nunca uses alturas fijas idénticas para duraciones distintas.

---

## 2. Prevención de Errores y Recuperación Guiada

### Estados de conflicto accionables (`.alert` + `<button>`)
1. Bloquea el botón primario con `disabled` (y muestra la causa visible arriba/abajo con `aria-describedby` si corresponde).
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

## 3. Estados del Sistema, Contraste y Accesibilidad

- **Cobertura completa:** contempla `:hover`, `:focus-visible` (respetando `--bs-focus-ring-color`), `:active`, `:disabled`, estado vacío (`.text-center.py-5.text-body-secondary`) y carga.
- **Legibilidad en deshabilitados:** [custom-bs5.css](../resources/custom-bs5.css) ajusta `.btn:disabled` usando `--bs-secondary-bg` + `--bs-secondary-color` y opacidad `1` para evitar etiquetas ilegibles en pantallas brillantes.
- **Modo oscuro nativo (`data-bs-theme`):** prohibido escribir colores hexadecimales fijos (`#ffffff`, `#f8f9fa`, `#000000`). Usa exclusivamente `var(--bs-body-color)`, `var(--bs-secondary-bg)`, `var(--bs-border-color)` y clases `-subtle` / `-emphasis`.

---

## 4. Coreografía de Movimiento y Microinteracciones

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
    <div class="p-3 border-top bg-body-tertiary d-flex justify-content-end gap-2">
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

### Tiempos de transición calibrados
- Definidos en [custom-bs5.css](../resources/custom-bs5.css) con propiedades explícitas (sin `transition: all`):
  - Controles interactivos: `150ms cubic-bezier(0.16, 1, 0.3, 1)`.
  - `.offcanvas`, `.collapse`, `.modal`: `250ms cubic-bezier(0.16, 1, 0.3, 1)`.
  - Stagger máximo acumulado: `350ms`.
  - `@media (prefers-reduced-motion: reduce)` incluido por defecto.
