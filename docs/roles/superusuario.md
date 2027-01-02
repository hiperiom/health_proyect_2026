# Especificación Técnica y Funcional — Rol: Superusuario / Superadministrador (`superusuario`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Catálogo Clínico OMS CIE-11 (`Icd11Code`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `superusuario` (`Role::SUPERUSER_SLUG`, `App\Enums\UserRole::Superusuario`)  
**Prefijo de Rutas Protegidas:** `/dashboard/superusuario/*`  
**Mapa Visual:** [superusuario.excalidraw](file:///c:/wamp64/www/app_salud_laravel_13/docs/roles/superusuario.excalidraw)

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Superusuario (Superadministrador)** (`superusuario`) es la autoridad técnica y funcional máxima de MedicalApp. Mientras el usuario actúa **activamente** bajo el rol `superusuario`, dispone de acceso total a todos los módulos registrados, bypass explícito de restricciones de asignación en `EnsureModuleAccess`, gobierno exclusivo de RBAC (`roles`, `permissions`, `modules`), control de configuración visual/global de la plataforma (`sidebar-visibility`, `theme.update`, `branding`, `feature flags`, preview de menús por rol) y acceso a todos los módulos placeholder HIS en desarrollo.

`DatabaseSeeder::seedSuperuserAssociations()` vincula automáticamente cada módulo y cada permiso existente al rol `superusuario` en cada `migrate:fresh --seed`.

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
1. **Acceso global multisede:** Puede cambiar libremente entre cualquier centro de salud y sucursal activa (incluyendo `AssistanceDirectoryService::resolveActorBranchContext()` con `canSwitchBranch = true`).
2. **Bypass controlado por rol activo:** En `EnsureModuleAccess`, `UserPolicy::before`, `AuditLogPolicy`, `TelemedicineSessionPolicy` y `MedicalConsultationController`, el bypass solo se otorga si `$user->activeRole?->slug === Role::SUPERUSER_SLUG`.
3. **Trazabilidad íntegra:** Todas sus acciones siguen pasando por `AuditLogMiddleware` (`audit_logs`) y los registros de seguridad (`phi.medical_record_viewed`, `Log::channel('security')`).

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

| Módulo / Capacidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Exclusividad / Condición Especial |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Gobierno RBAC: Roles, Permisos y Módulos** (`roles`, `permissions`, `modules`) | ✅ | ✅ | ✅ *(Incl. `assignModules`, `assignPermissions`, `assignModulePermissions`)* | ✅ | ❌ | **Exclusivo `superusuario`:** `SUPERUSER_ONLY_MODULES` en `EnsureModuleAccess`. |
| **Gestión de Usuarios** (`users`) | ✅ | ✅ | ✅ *(Incl. `assignRoles`, `assignPermissions`, `resetPassword`, foto)* | ✅ | ❌ | `UserPolicy::before()` otorga acceso total al rol activo `superusuario`. |
| **Visibilidad Global del Sidebar** (`sidebar-visibility.update`) | ✅ | ❌ | ✅ | ❌ | ❌ | **Exclusivo `superusuario`:** `UpdateSidebarVisibilityRequest`. |
| **Preview de Menús por Rol** (`ROLE_PREVIEW_ORDER`) | ✅ | ❌ | ❌ | ❌ | ❌ | **Exclusivo `superusuario`:** compartido vía `HandleInertiaRequests` para `administrador`, `doctor`, `enfermeria`, `asistencial`, `paciente`. |
| **Tema / Paleta Global** (`theme.update`) | ✅ | ❌ | ✅ | ❌ | ❌ | **Exclusivo `superusuario`:** `UpdateThemeSettingsRequest` (`PATCH /settings/theme`). |
| **Parámetros del Sistema (Operativos + Branding + Feature Flags)** (`system-parameters`) | ✅ | ❌ | ✅ | ❌ | ❌ | `updateBranding()` y `updateFeatures()` son **exclusivos de `superusuario`**. |
| **Promociones de Pacientes** (`patient-promotions`) | ✅ | ✅ | ✅ *(Incl. `toggleActive`)* | ✅ | ❌ | `throttle:admin`. |
| **Módulos Placeholder HIS** (`PlaceholderModuleController::MODULES`) | ✅ | ❌ | ❌ | ❌ | ❌ | **Exclusivo `superusuario`:** Finanzas, Farmacia, Laboratorio, Imagenología, Quirófano, UCI, Reportes, etc. |
| **Auditoría Global** (`audit-logs`) | ✅ | ❌ | ❌ | ❌ | ❌ | Solo lectura (`AuditLogPolicy::viewAny`). |
| **Infraestructura Multisede** (`health-centers`, `branches`, `floors`, `spaces`) | ✅ | ✅ | ✅ | ✅ | ❌ | Sin restricción de sede; cambio libre de centro/sucursal. |
| **Talento Humano, Guardias y Asistencia** (`doctors`, `nurses`, `assistance-staff`, `staff-shifts`, `staff-attendance`) | ✅ | ✅ | ✅ | ✅ | ❌ | Acceso completo incluyendo gestión de dispositivos, tótem y reloj. |
| **Catálogos Maestros, CIE-11 y Agenda** (`medical-specialties`, `states`, `municipalities`, `parishes`, `icd11`, `appointment-organizer`, `non-working-days`) | ✅ | ✅ *(Incl. `icd11.import`)* | ✅ | ✅ | ❌ | Importación oficial OMS CIE-11 (≤ 20 MB). |
| **Supervisión Clínica Integral** (`medical-records`, `telemedicine`, `medical-consultation`, `nursing-care`, `preconsultation-triage`, `home-care`, `emergency-care`, `patient-registration`, `digital-queue`, `waiting-room`, `new-appointment`, `doctor-directory`, `assistance-directory`, dashboards) | ✅ | ✅ | ✅ | ✅ | ❌ | Bypass de titularidad en `telemedicine` y `medical-consultation` cuando actúa como `superusuario`. |
| **Módulos Experimentales** (`interactive-anatomy`, `document-scanner`, `health-scanner`, `patient-evolution`, `patient-tracking`, `general-search`, `veterinary-dashboard`, `dental-dashboard`) | ✅ | ❌ | ❌ | ❌ | ❌ | Visibles en sección `EXPERIMENTALES` y `Dashboard` del sidebar. |
| **Cuenta Propia y Cambio de Rol** (`settings/*`, `notifications/*`, `switch-role`) | ✅ | ✅ | ✅ | ✅ | ❌ | `security.edit` exige `RequirePassword`. |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Gobierno RBAC (Roles, Permisos, Módulos y Usuarios)
1. En `roles`, `permissions` y `modules`, define la estructura de módulos y permisos del sistema.
2. Asigna módulos (`PATCH .../modules`) y permisos granulares por módulo (`PATCH .../modules/permissions`) a cada rol.
3. En `users`, crea/edita usuarios, resetea contraseñas, gestiona fotos y asigna roles o permisos directos.

### Flujo 2: Control Visual y Funcional de la Plataforma
1. Configura qué secciones y módulos se muestran u ocultan globalmente en el sidebar (`PATCH /sidebar-visibility`).
2. Previsualiza en vivo el menú exacto de cualquier otro rol (`ROLE_PREVIEW_ORDER`).
3. Personaliza presets de tema y colores globales (`PATCH /settings/theme`).
4. Ajusta parámetros operativos, branding y feature flags desde `system-parameters`.

### Flujo 3: Gestión de Promociones y Auditoría Global
1. Crea, edita, activa/desactiva y elimina campañas promocionales del portal de pacientes en `patient-promotions`.
2. Revisa y filtra el historial global de acciones y eventos en `audit-logs` y el dashboard `/dashboard/superusuario`.

### Flujo 4: Operación Multisede, Talento Humano y Catálogos
1. Administra centros, sucursales, pisos y espacios físicos en `health-centers`.
2. Gestiona `doctors`, `nurses`, `assistance-staff`, `staff-shifts` y `staff-attendance`.
3. Mantiene `medical-specialties`, geografía (`states`, `municipalities`, `parishes`), `non-working-days`, `appointment-organizer` y el catálogo OMS **CIE-11** (incluyendo `icd11.import`).

### Flujo 5: Supervisión Clínica y Módulos Experimentales / Planificados
1. Accede a cualquier dashboard de rol o especialidad (`admin`, `doctor`, `enfermeria`, `asistencial`, `paciente`, `veterinary`, `dental`).
2. Interviene con bypass controlado en `telemedicine` y `medical-consultation`, y supervisa `medical-records`, `nursing-care`, `emergency-care` y `patient-registration`.
3. Explora módulos en `EXPERIMENTALES` (`interactive-anatomy`, `document-scanner`, `health-scanner`, `patient-evolution`, `patient-tracking`, `general-search`) y placeholders HIS en desarrollo.

### Flujo 6: Cambio de Rol Activo con Aislamiento
1. Usa `POST /switch-role` para cambiar a otro rol asignado (p. ej. `paciente` o `doctor`) para probar experiencia de usuario o cumplir otra función.
2. Mientras actúa bajo otro rol, el sistema **desactiva** el bypass de `superusuario` hasta volver a seleccionar `superusuario`.

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral y Navegación Móvil
- **Sidebar (`buildDefaultHisSidebarGroups`):** único rol que visualiza:
  - Todos los módulos registrados (incluyendo `roles`, `permissions`, `modules` y `doctor-directory` dentro de la taxonomía completa).
  - Todos los módulos `stub` (placeholders HIS).
  - La sección `EXPERIMENTALES` completa.
  - Controles de edición de visibilidad del sidebar (`sidebar-visibility.update`) y preview de roles (`ROLE_PREVIEW_ORDER`).
- **Navegación Inferior Móvil (`mobileBottomNav.ts`):** prioridad `superusuario` (máx. 3 atajos visibles): `users`, `roles`, `modules`, `permissions`, `system-parameters`, `health-centers`.

### 4.2 Diferencias Clave: `Superusuario` vs. `Administrador`

| Capacidad | `administrador` | `superusuario` |
| :--- | :---: | :---: |
| `roles`, `permissions`, `modules` (`SUPERUSER_ONLY_MODULES`) | ❌ (`403`) | ✅ |
| `PATCH /sidebar-visibility` (ocultar/mostrar ítems) | ❌ (`403`) | ✅ |
| `PATCH /settings/theme` (tema/paleta global) | ❌ (`403`) | ✅ |
| `system-parameters` → Branding & Feature Flags | ❌ (`403`) | ✅ |
| Módulos placeholder HIS (`PlaceholderModuleController::MODULES`) | ❌ (`403`) | ✅ |
| Preview de menú de otros roles (`ROLE_PREVIEW_ORDER`) | ❌ | ✅ |
| Cambio libre de sucursal en `assistance-directory` (`canSwitchBranch`) | ❌ | ✅ |
| Bypass de médico titular en `telemedicine` / `medical-consultation` | ❌ (`403`) | ✅ |
| `system-parameters` (operativos), `icd11.import`, `audit-logs`, `health-centers`, Talento Humano | ✅ | ✅ |

---

## 5. Restricciones Críticas y Reglas de Negocio

1. **Aislamiento estricto por rol activo (sin bypass en segundo plano):** Poseer el rol `superusuario` en `users_roles` **no** otorga privilegios mientras el usuario esté actuando como `paciente`, `doctor`, `enfermeria`, `asistencial` o `administrador`. `EnsureModuleAccess` y `EnsureRoleRouteScope` evalúan exclusivamente `$user->activeRole`.
2. **Aislamiento por URL (`EnsureRoleRouteScope`):** Actuando como `superusuario`, el prefijo activo es `/dashboard/superusuario/*`.
3. **Controles de seguridad activos:** `security.edit` exige confirmación de contraseña (`RequirePassword`), las rutas administrativas aplican `throttle:admin`, los lookups aplican `throttle:lookup`, y todas las acciones sensibles siguen auditadas.
4. **Redacción de PHI/PII en logs:** `AuditLogMiddleware` mantiene el enmascaramiento `[REDACTED]` para credenciales, tokens y datos clínicos/personales sensibles incluso para acciones del superusuario.

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Puntos Clave de Autorización Exclusiva en Backend

| Mecanismo Exclusivo | Ubicación Real en Código |
| :--- | :--- |
| Bypass de módulos y `SUPERUSER_ONLY_MODULES` (`roles`, `permissions`, `modules`) | `app/Http/Middleware/EnsureModuleAccess.php` |
| Acceso a módulos placeholder HIS (`PlaceholderModuleController::MODULES`) | `app/Http/Middleware/EnsureModuleAccess.php` |
| Edición de visibilidad del sidebar (`hidden_items`) | `app/Http/Requests/Sidebar/UpdateSidebarVisibilityRequest.php` |
| Preview de menús por rol (`ROLE_PREVIEW_ORDER`) | `app/Http/Middleware/HandleInertiaRequests.php` |
| Tema / paleta global (`preset`, `custom.*`) | `app/Http/Requests/Settings/UpdateThemeSettingsRequest.php` |
| Branding y Feature Flags en parámetros | `app/Policies/SystemParameterPolicy.php` (`updateBranding`, `updateFeatures`) |
| Bypass en gestión de usuarios | `app/Policies/UserPolicy.php` (`before()`) |
| Bypass en auditoría | `app/Policies/AuditLogPolicy.php` (`viewAny()`) |
| Bypass en telemedicina y consulta médica | `app/Policies/TelemedicineSessionPolicy.php`, `app/Http/Controllers/MedicalConsultation/MedicalConsultationController.php` |
| Cambio multi-sucursal en Directorio Asistencial | `app/Services/AssistanceDirectory/AssistanceDirectoryService.php` (`resolveActorBranchContext`) |
| Siembra automática de todos los módulos y permisos | `database/seeders/DatabaseSeeder.php` (`seedSuperuserAssociations()`) |

### 6.2 Cadena de Middleware, Frontend y Auditoría
- **Backend:** `['auth', 'verified', EnsureRoleSelection::class, EnsureRoleRouteScope::class]` + `EnsureModuleAccess::class` + Policies/FormRequests + `throttle:admin` / `throttle:lookup`.
- **Frontend:** `auth.isSuperuser === true` en `usePage().props`, `ROLE_PREVIEW_ORDER`, `sidebarMenus.ts` (`buildDefaultHisSidebarGroups`) y rutas Wayfinder de todos los módulos.
- **Auditoría:** `AuditLogMiddleware` → `WriteAuditLogJob` → `audit_logs`, eventos de seguridad en `Log::channel('security')` (`401`/`403`/`429`, `phi.medical_record_viewed`, `auth.login_failed`, `auth.login_lockout`) y `AppointmentBookingObserver`.
