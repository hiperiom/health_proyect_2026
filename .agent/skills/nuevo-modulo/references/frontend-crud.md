# Referencia Frontend y Testing — `nuevo-modulo`

Guía de implementación Inertia v3 + Vue 3 + `DESIGN.md` + Pest v4 para módulos CRUD en MedicalApp.

---

## 1. Tipo TypeScript (`resources/js/types/{table}.ts`)

```ts
export type {Singular} = {
    id: number;
    name: string;
    description: string | null;
    createdAt: string | null;
    updatedAt: string | null;
};
```

Exportar en `resources/js/types/index.ts`:
```ts
export * from './{table}';
```

---

## 2. Reglas Obligatorias para `resources/js/pages/{table}/Index.vue`

1. **Raíz única en `<template>`:** `<Head title="{modelTitle}" />` va **dentro** del `<div class="crud-page">`.
2. **Breadcrumbs de layout:** Declarar siempre:
   ```ts
   import { dashboard } from '@/routes';
   import { destroy, index, store, update } from '@/routes/{kebab}';

   defineOptions({
       layout: () => ({
           breadcrumbs: [
               { title: 'Panel Principal', href: dashboard().url },
               { title: '{modelTitle}', href: index().url },
           ],
       }),
   });
   ```
3. **Un único `<h1>` (`DESIGN.md` — Single H1 Rule):** Usar `<Heading variant="page" title="{modelTitle}" description="..." />`.
4. **Clases centralizadas de `resources/css/app.css`:**
   - Contenedor raíz: `.crud-page`
   - Cabecera: `.crud-header` + `.crud-toolbar` + `.crud-search-input`
   - Tabla: `.crud-table-card`, `.crud-table`, `.crud-table-head`, `.crud-table-th`, `.crud-table-body`, `.crud-table-row`, `.crud-table-cell`, `.crud-table-empty`
   - Paginación: `.crud-pagination` + `.crud-pagination-controls`
   - Pie de `Sheet`: `.crud-sheet-footer` (Cancelar `variant="outline"` a la izquierda, Submit primario a la derecha)
   - Áreas multilínea: `.crud-textarea`
5. **Tokens semánticos (`DESIGN.md` — Semantic Token Rule):**
   - Prohibido `bg-white`, `bg-slate-*`, `bg-neutral-*`, `bg-teal-*`, `transition-all` o estilos inline.
   - Campos de toolbar y paginación usan `bg-card`; texto primario `text-foreground`; secundario `text-muted-foreground`.
6. **Accesibilidad y UX:**
   - Todo botón de solo ícono lleva `aria-label` en español (ej. `aria-label="Recargar listado"`, `aria-label="Guía del módulo"`, `aria-label="Acciones"`).
   - Todo `<Input>` y `<textarea>` tiene `id` y `name`; todo `<SelectTrigger>` dentro de formularios usa `w-full`.
   - Todas las cifras y contadores de paginación llevan `tabular-nums`.
   - **Estado de carga (Skeleton en tablas):** Toda tabla debe importar `@/components/TableSkeletonRows.vue`, activar `isNavigating`/`isLoading` en `onStart`/`onFinish` de búsquedas, filtros, cambios de `perPage`, recargas y paginación, marcar `:aria-busy="isNavigating"` en `.crud-table-card`, y renderizar `<TableSkeletonRows v-if="isNavigating" :columns="skeletonColumns" :rows="items?.data?.length || 6" />` reemplazando el `<tbody>` de datos durante el fetch (deshabilitando también botones de paginación/recarga mientras carga).
   - **Vista de detalles de solo lectura:** En módulos `consulta`, `busqueda`, `directorio` y en módulos `crud` con ficha rica (como `doctors` y `nurses`), agregar la acción **Ver detalles** (`Eye`) como primera opción del `DropdownMenu` abriendo un `{Singular}DetailSheet.vue` con insignia `Solo lectura`, secciones organizadas y pie fijo (`Cerrar` + botón `Editar` solo si el `ModuleType` admite edición).
   - La acción `Eliminar` en `DropdownMenuItem` lleva `class="text-destructive focus:text-destructive"` y el `Dialog` usa `Button variant="outline"` para Cancelar y `variant="destructive"` para Eliminar.
   - El estado de edición se limpia al cerrar el `Sheet` (`watch(open, (isOpen) => { if (!isOpen) editingItem.value = null; })`) y al pulsar `Nuevo`.
   - Incluir tour guiado opcional con `driver.js` (pasos: búsqueda, botón nuevo, formulario, footer del sheet, tabla, acciones, paginación).

---

## 3. Integración en Navegación y Dashboard

1. **`resources/js/components/AppSidebar.vue`**:
   - Importar un ícono semántico de `@lucide/vue` (ej. `Stethoscope`, `CalendarDays`, `ClipboardList`, `Building2`).
   - Agregar entrada en `MODULE_ICON_MAP`:
     ```ts
     '{kebab}': Stethoscope,
     ```
2. **`resources/js/pages/Dashboard.vue`**:
   - Agregar el mismo ícono en `MODULE_ICONS` y una descripción breve en `MODULE_DESCRIPTIONS`.

---

## 4. Plantilla Mínima de Tests Pest (`tests/Feature/{Plural}/{Singular}ManagementTest.php`)

```php
<?php

use App\Models\{Singular};
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createAuthorized{Singular}User(): User
{
    $module = Module::query()->firstOrCreate(
        ['name' => '{kebab}'],
        ['display_name' => '{modelTitle}', 'type' => '{moduleType}', 'description' => 'Gestión de {modelTitle}.']
    );

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from {kebab}', function (): void {
    $this->get('/{kebab}')->assertRedirect('/login');
});

it('forbids users whose active role lacks module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => '{kebab}'],
        ['display_name' => '{modelTitle}']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/{kebab}')
        ->assertForbidden();
});

it('lists, searches, creates, updates, and deletes {kebab}', function (): void {
    $user = createAuthorized{Singular}User();

    $existing = {Singular}::factory()->create(['name' => 'Cardiología']);

    $this->actingAs($user)
        ->get('/{kebab}?search=Cardio')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('{table}/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Cardiología')
        );

    $this->actingAs($user)
        ->post('/{kebab}', ['name' => 'Pediatría', 'description' => 'Atención infantil'])
        ->assertRedirect('/{kebab}');

    $created = {Singular}::query()->where('name', 'Pediatría')->firstOrFail();

    $this->actingAs($user)
        ->patch("/{kebab}/{$created->id}", ['name' => 'Pediatría General'])
        ->assertRedirect('/{kebab}');

    expect($created->fresh()->name)->toBe('Pediatría General');

    $this->actingAs($user)
        ->delete("/{kebab}/{$existing->id}")
        ->assertRedirect('/{kebab}');

    $this->assertDatabaseMissing('{table}', ['id' => $existing->id]);
});
```
