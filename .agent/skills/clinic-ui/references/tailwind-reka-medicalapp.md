# Referencia `clinic-ui` — MedicalApp (Tailwind v4 + Vue 3 + Reka UI + `DESIGN.md`)

Usa esta referencia en todas las vistas de **MedicalApp**. Respeta estrictamente los tokens semánticos de `resources/css/app.css` y las reglas de `DESIGN.md`.

---

## 1. Layout Maestro-Detalle y Superficies

### Patrón Maestro-Detalle responsivo (sin doble scroll)
```html
<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
    <!-- Área de exploración (7 u 8 columnas) -->
    <section
        class="lg:col-span-7 xl:col-span-8 lg:max-h-[calc(100dvh-8.5rem)] lg:overflow-y-auto lg:pr-1"
    >
        <!-- Listado, agenda o timeline -->
    </section>

    <!-- Panel inspector fijo (5 o 4 columnas) -->
    <aside
        class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-20 lg:self-start"
    >
        <div class="app-surface-card border-l border-border p-5">
            <!-- Detalle, pre-checklist y CTA -->
        </div>
    </aside>
</div>
```

> **Nota sobre `sticky`:** ningún contenedor ancestro entre el viewport y el `<aside>` debe llevar `overflow-hidden` o `overflow-auto`.

### Jerarquía de superficies con tokens de MedicalApp
- Lienzo principal: `bg-background`
- Superficie de tarjeta/panel: `app-surface-card` (`bg-card border border-border rounded-xl shadow-2xs`)
- Superficie secundaria / agrupación suave: `bg-muted/40 border border-border/70`
- Evitar `shadow-lg` en tarjetas planas; reservar elevación a `Dialog`, `Sheet`, `DropdownMenu` y `Tooltip`.

### Proporcionalidad en agendas / timelines
```html
<!-- Contenedor con 1 fila = 15 minutos -->
<div
    class="grid gap-1"
    style="grid-template-rows: repeat(32, minmax(1.5rem, auto));"
>
    <!-- Bloque de 45 min = span 3 -->
    <article
        class="rounded-lg border border-border bg-card px-3 py-2"
        :style="{ gridRow: `${slot.startRow} / span ${slot.durationSlots}` }"
    >
        ...
    </article>
</div>
```

---

## 2. Prevención de Errores, Conflictos y Pre-Checklists

### Elemento en conflicto + alerta con chips de resolución en 1 clic
```html
<!-- Elemento conflictivo marcado en contexto -->
<div
    class="rounded-lg border-2 border-dashed border-destructive bg-destructive/10 p-3 text-destructive"
>
    <p class="text-xs font-semibold">Solapamiento detectado: 09:30 – 10:00</p>
</div>

<!-- Alerta contextual accionable -->
<div
    role="alert"
    class="rounded-lg border border-destructive/30 bg-destructive/10 p-3.5 text-sm"
>
    <p class="font-medium text-destructive">
        El horario seleccionado coincide con la consulta de Dra. López.
    </p>
    <div class="mt-2.5 flex flex-wrap gap-2">
        <button
            type="button"
            class="inline-flex items-center rounded-full border border-border bg-card px-3 py-1 text-xs font-medium text-foreground transition-[color,background-color,border-color,transform] duration-150 ease-out hover:border-primary/50 hover:text-primary active:scale-[0.98] focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            @click="applySuggestedSlot('10:30')"
        >
            Mover a 10:30
        </button>
    </div>
</div>
```

### Soft Warning (restricción cruzada no bloqueante)
```html
<span
    class="inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/12 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:text-amber-300"
>
    Fuera del horario preferido del paciente
</span>
```

### Pre-checklist inmediatamente encima del CTA
```html
<div class="space-y-2 rounded-lg border border-border/80 bg-muted/35 p-3">
    <ul class="divide-y divide-border/60 text-xs">
        <li class="flex items-center justify-between py-1.5">
            <span class="text-foreground">Paciente identificado</span>
            <CheckCircle2 class="h-4 w-4 text-primary" aria-hidden="true" />
        </li>
        <li class="flex items-center justify-between py-1.5">
            <label class="flex cursor-pointer items-center gap-2 text-foreground">
                <Checkbox v-model:checked="confirmedPreparation" />
                <span>Ayuno de 8 horas confirmado</span>
            </label>
        </li>
    </ul>
</div>
```

---

## 3. Estados Accesibles y Botón Deshabilitado Legible

- Usa `<Button>` de `@/components/ui/button` con `focus-visible:ring-[3px] focus-visible:ring-ring/50`.
- Si un CTA bloqueado requiere máxima legibilidad en pantallas clínicas luminosas, aplica estilos explícitos sobre el estado deshabilitado:
  `disabled:opacity-100 disabled:bg-muted disabled:text-muted-foreground disabled:border disabled:border-border`
- Estado vacío estándar:
```html
<div class="flex flex-col items-center justify-center py-12 text-center text-muted-foreground">
    <CalendarX class="mb-2 h-8 w-8 opacity-60" aria-hidden="true" />
    <p class="text-sm font-medium text-foreground">Sin registros para esta selección</p>
    <p class="mt-1 text-xs text-muted-foreground">Ajusta los filtros o crea un nuevo registro.</p>
</div>
```

---

## 4. Skeletons, Confirmación en `Sheet` y Transiciones

- **Skeletons:** reutiliza `@/components/ui/skeleton` (`<Skeleton class="h-4 w-40" />`) replicando la estructura exacta de filas o tarjetas.
- **Confirmación de flujo:** usa `<Sheet>` (`@/components/ui/sheet`) en `side="right"` con `<SheetFooter>` horizontal que ofrezca un botón `variant="outline"` para cerrar y uno primario para iniciar la siguiente iteración.
- **Transiciones:**
  - Controles interactivos: `transition-[color,background-color,border-color,box-shadow,transform,opacity] duration-150 ease-out` (nunca `transition-all`).
  - Paneles / colapsables: `220ms–250ms cubic-bezier(0.16, 1, 0.3, 1)` + `@media (prefers-reduced-motion: reduce) { transition: none; animation: none; }`.
  - Stagger en listas: máximo `350ms` acumulados (ej. `delay = Math.min(index * 35, 350)`).
