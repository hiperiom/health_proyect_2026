# Referencia Frontend para Módulos Tipo `Directorio` (`ModuleType::Directory`)

Cuando se cree un módulo con `type = 'directorio'` (`App\Enums\ModuleType::Directory`), la interfaz principal **NO debe usar una tabla HTML tradicional**, sino una **grilla responsiva de tarjetas de directorio** acompañada de una barra de búsqueda y filtros en fila horizontal, skeleton de tarjetas durante el fetch y un panel lateral de detalle de solo lectura (`DetailSheet`).

---

## 1. Estructura de Archivos Frontend

Dividir siempre los módulos tipo `directorio` en 3 piezas limpias:

- `resources/js/pages/{table}/Index.vue` — orquestador: `<Heading variant="page">`, barra de búsqueda y filtros, grilla responsiva (`grid-cols-1 sm:grid-cols-2 xl:grid-cols-3`), skeleton de carga, estado vacío, paginación y `{Singular}DetailSheet`.
- `resources/js/components/{table}/{Singular}Card.vue` — tarjeta individual del directorio siguiendo la anatomía oficial de MedicalApp.
- `resources/js/components/{table}/{Singular}DetailSheet.vue` — panel lateral de solo lectura (`Solo lectura`) abierto al pulsar **Ver Perfil** / **Ver detalles** en la tarjeta.

---

## 2. Barra de Búsqueda y Filtros (Horizontal Filter Bar)

Debajo del `<Heading variant="page" title="..." description="..." />`, renderizar una barra horizontal con controles `bg-card` y botón primario de búsqueda al extremo derecho:

- **Input principal de búsqueda** (`flex-1 min-w-[220px]`): ícono `Search` a la izquierda + `<Input type="search" class="bg-card pl-8" />`.
- **2 a 3 selectores de facetas** (`Select` con `<SelectTrigger class="w-full sm:w-44 bg-card">`): incluir ícono Lucide sutil dentro o junto al placeholder (ej. `Filter` para Especialidad/Categoría, `Calendar` para Disponibilidad/Turno, `Star` o `MapPin` para Valoración/Ubicación).
- **Botón primario `Buscar`** (`<Button type="button" @click="applyFilters">`) con ícono `Search` a la derecha de los filtros (además de disparar al presionar `Enter` o cambiar selectores).
- Si hay filtros activos, ofrecer botón sutil `Limpiar` para restablecerlos.

```vue
<div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-center">
    <div class="relative min-w-[220px] flex-1">
        <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
            id="{kebab}-search"
            name="search"
            v-model="search"
            type="search"
            placeholder="Buscar..."
            class="bg-background pl-8"
            @keydown.enter.prevent="applyFilters"
        />
    </div>

    <!-- Selectores de facetas (ej. categoría, disponibilidad, orden/valoración) -->
    <Select v-model="categoryFilter">
        <SelectTrigger class="w-full bg-background sm:w-44" aria-label="Filtrar por categoría">
            <SelectValue placeholder="Categoría" />
        </SelectTrigger>
        <SelectContent>
            <SelectItem value="all">Todas</SelectItem>
            <!-- opciones reales del backend -->
        </SelectContent>
    </Select>

    <Button type="button" class="shrink-0" :disabled="isNavigating" @click="applyFilters">
        <Search class="size-4" />
        Buscar
    </Button>
</div>
```

---

## 3. Grilla Responsiva y Anatomía de la Tarjeta (`{Singular}Card.vue`)

### 3.1 Contenedor de grilla
- Usar siempre **3 columnas en escritorio, 2 en tablet y 1 en móvil**:
  ```html
  <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3" :aria-busy="isNavigating">
  ```
- **Paginación en múltiplos de 3:** usar `per_page` en `[9, 12, 24, 48]` (por defecto `9` o `12`) tanto en el `Service` backend como en el selector `Por página`, para evitar filas incompletas en el layout de 3 columnas.

### 3.2 Anatomía exacta de cada tarjeta
Cada tarjeta sigue un ritmo visual limpio, con tokens semánticos de `DESIGN.md` (100% compatible con modo claro y oscuro; **cero** `bg-white`, `bg-slate-*`, `bg-teal-*` o `transition-all`):

1. **Contenedor:** `relative flex flex-col rounded-xl border border-border bg-card p-5 shadow-xs transition-colors hover:border-primary/40`
2. **Badge de estado / disponibilidad (esquina superior derecha):**
   - Posicionado en `absolute top-4 right-4`.
   - Pill compacta con punto indicador (`size-1.5 rounded-full`):
     - Disponible / Activo: `bg-emerald-500/15 text-emerald-700 dark:text-emerald-400` con punto `bg-emerald-500`
     - No disponible / Inactivo: `bg-muted text-muted-foreground` con punto `bg-muted-foreground`
3. **Avatar circular grande y centrado:**
   - `Avatar` centrado (`mx-auto mt-2 mb-4 size-24 border-2 border-border bg-muted/30`).
   - Soporta fotografía subida (`photoUrl`), avatar SVG de `App\Support\AvatarCatalog` o iniciales en `AvatarFallback` (`bg-primary/10 text-xl font-semibold text-primary`).
4. **Identidad y categoría (alineación izquierda debajo del avatar):**
   - **Nombre / Título principal:** `text-base font-semibold tracking-tight text-foreground truncate`
   - **Badge(s) de categoría / especialidad / área:** `inline-flex items-center rounded-md bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary` (mostrar hasta 2–3 badges + `+N` si excede).
   - **Valoración (condicional):** solo renderizar estrellas (`Star` en `text-amber-500 fill-amber-500`) + promedio `font-semibold tabular-nums` + `(N opiniones)` si el modelo realmente almacena calificaciones en BD. **Nunca inventar ratings o conteos ficticios.**
5. **Bloque de metadatos operativos (2 a 3 líneas con íconos `size-4 shrink-0 text-muted-foreground`):**
   - Ejemplos reales según dominio:
     - `CalendarDays`: días de atención / fecha de ingreso / disponibilidad
     - `Clock`: turno / horario de atención
     - `MapPin`: ubicación (parroquia, municipio, estado) o área clínica
6. **Pie de acciones (`mt-auto pt-4`):**
   - Si existe una acción primaria contextual del dominio (ej. **Agendar Cita**, **Solicitar Interconsulta**, **Contactar**):
     - `grid grid-cols-2 gap-2.5`: botón izquierdo `variant="outline"` (**Ver Perfil** / **Ver detalles**) + botón derecho primario (`Agendar Cita` u otra acción real).
   - Si el directorio es solo consulta (sin flujo de agendamiento/acción secundaria aún):
     - Un solo botón `variant="outline"` de ancho completo (`w-full`) **Ver Perfil** que abre `{Singular}DetailSheet.vue` (nunca poner un botón primario muerto o sin funcionalidad real).

### Plantilla de `{Singular}Card.vue`
```vue
<article
    class="relative flex flex-col rounded-xl border border-border bg-card p-5 shadow-xs transition-colors hover:border-primary/40"
>
    <!-- Pill de disponibilidad / estado -->
    <span
        class="absolute top-4 right-4 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="
            item.isActive
                ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                : 'bg-muted text-muted-foreground'
        "
    >
        <span
            class="size-1.5 rounded-full"
            :class="item.isActive ? 'bg-emerald-500' : 'bg-muted-foreground'"
        />
        {{ item.isActive ? 'Disponible' : 'No disponible' }}
    </span>

    <!-- Avatar circular grande centrado -->
    <Avatar class="mx-auto mt-2 mb-4 size-24 border-2 border-border bg-muted/30">
        <AvatarImage v-if="item.photoUrl" :src="item.photoUrl" :alt="item.name" />
        <AvatarFallback class="bg-primary/10 text-xl font-semibold text-primary">
            {{ initials(item.name) }}
        </AvatarFallback>
    </Avatar>

    <!-- Nombre y categoría -->
    <h3 class="truncate text-base font-semibold tracking-tight text-foreground">
        {{ item.name }}
    </h3>

    <div class="mt-1.5 flex flex-wrap gap-1.5">
        <span
            v-for="tag in item.tags.slice(0, 2)"
            :key="tag"
            class="inline-flex items-center rounded-md bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
        >
            {{ tag }}
        </span>
    </div>

    <!-- Metadatos operativos -->
    <div class="mt-4 space-y-1.5 border-t border-border/70 pt-3 text-xs text-muted-foreground">
        <p class="flex items-center gap-2">
            <CalendarDays class="size-3.5 shrink-0" />
            <span class="truncate">{{ item.scheduleSummary }}</span>
        </p>
        <p class="flex items-center gap-2">
            <Clock class="size-3.5 shrink-0" />
            <span class="truncate">{{ item.shiftSummary }}</span>
        </p>
    </div>

    <!-- Botones de acción -->
    <div class="mt-auto grid gap-2.5 pt-4" :class="hasPrimaryAction ? 'grid-cols-2' : 'grid-cols-1'">
        <Button type="button" variant="outline" class="w-full" @click="emit('view', item)">
            Ver Perfil
        </Button>
        <Button v-if="hasPrimaryAction" type="button" class="w-full" @click="emit('primaryAction', item)">
            {{ primaryActionLabel }}
        </Button>
    </div>
</article>
```

---

## 4. Skeleton de Carga y Estado Vacío

- **Durante el fetch (`isNavigating === true`):** renderizar 6 (o `items.data.length || 6`) tarjetas placeholder en el mismo grid `grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3`, con círculo `size-24 rounded-full bg-muted animate-pulse` centrado, líneas de título/badge/metadatos y botones skeleton en el pie (con `role="status"` y `aria-label="Cargando directorio..."`).
- **Estado vacío (`!isNavigating && items.data.length === 0`):** contenedor centrado (`rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center`) indicando que no se encontraron coincidencias y ofreciendo botón **Limpiar filtros** si hay filtros activos.

---

## 5. Regla de Datos Reales vs. Acciones Opcionales

1. **Nunca hardcodear ratings, opiniones ni horarios ficticios:** mostrar únicamente los campos respaldados por base de datos. Si el usuario pide explícitamente valoraciones, horarios o botón **Agendar Cita**, modelar las columnas/relaciones reales o conectar el botón a la ruta existente correspondiente.
2. **Solo lectura por defecto:** un módulo `directorio` usa permiso `{kebab}.read` y muestra `Ver Perfil` → `{Singular}DetailSheet.vue` (`Solo lectura`). Solo agregar creación/edición/eliminación si el usuario lo solicita explícitamente.
