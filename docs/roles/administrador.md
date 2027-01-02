# Especificación Técnica y Funcional — Rol: Administrador (`administrador`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Catálogo Clínico OMS CIE-11 (`Icd11Code`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `administrador` (`App\Enums\UserRole::Administrador`)  
**Prefijo de Rutas Protegidas:** `/dashboard/administrador/*`  
**Mapa Visual:** [administrador.excalidraw](file:///c:/wamp64/www/app_salud_laravel_13/docs/roles/administrador.excalidraw)

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Administrador** (`administrador`) es el responsable de la **gestión operativa e institucional** de la red de centros de salud en MedicalApp. Su alcance cubre el panel administrativo (`admin-dashboard`), la infraestructura jerárquica completa de sedes (`health-centers` → sucursales → pisos → espacios), el talento humano clínico (`doctors`, `nurses`, `assistance-staff`), las guardias y asistencia de personal (`staff-shifts`, `staff-attendance`), la agenda maestra y días no laborables (`appointment-organizer`, `non-working-days`), los catálogos maestros y el catálogo OMS **CIE-11** (incluyendo importación CSV/TSV), los parámetros operativos del sistema (`system-parameters`), la consulta de auditoría (`audit-logs`) y la supervisión de módulos clínicos y de admisión.

A diferencia de los perfiles operativos por sede única (`doctor`, `enfermeria`, `asistencial`), `HealthCenterPolicy::withinDoctorScope()` permite a `administrador` operar **sobre toda la infraestructura de centros de salud** (sin restricción por perfil médico individual).

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
1. **Gestión institucional y talento humano:** Acceso CRUD a perfiles de médicos, enfermeras y personal asistencial, guardias, dispositivos de asistencia y sedes.
2. **Parámetros operativos y auditoría:** Acceso a lectura/actualización de parámetros operativos (`SystemParameterPolicy::update`) y consulta de registros de auditoría (`AuditLogPolicy::viewAny`).
3. **Importación de catálogos clínicos:** Autorizado explícitamente junto a `superusuario` para importar archivos oficiales CIE-11 (`ImportIcd11Request`, CSV/TSV hasta 20 MB).
4. **Frontera con `superusuario`:** **No** tiene acceso al gobierno RBAC (`roles`, `permissions`, `modules`), ni a branding/feature flags (`SystemParameterPolicy::{updateBranding,updateFeatures}`), ni a la visibilidad global del sidebar (`PATCH /sidebar-visibility`), ni al tema global (`PATCH /settings/theme`), ni a los módulos placeholder HIS.

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

| Módulo / Entidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Condiciones Especiales |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Panel Administrativo** (`admin-dashboard`) | ✅ | ❌ | ❌ | ❌ | ❌ | Ruta `/dashboard/administrador` (`AdminRoleDashboardView.vue`) y `admin-dashboard.index`. |
| **Infraestructura de Sedes** (`health-centers` + `branches` + `floors` + `spaces`) | ✅ | ✅ | ✅ *(Incl. `toggleActive` y `operationalStatus`)* | ✅ | ❌ | Jerarquía de 4 niveles con `scopeBindings()`. Rutas legacy (`consulting-rooms`, `ambulatories`, `hospital-rooms`) redirigen aquí. |
| **Talento Humano Clínico** (`doctors`, `nurses`, `assistance-staff`) | ✅ | ✅ | ✅ *(Incl. `toggleActive`)* | ✅ | ❌ | Lookups en vivo (`check-email`, `check-dni`, `check-license`, `check-code`, `lookup-user`) con `throttle:lookup`. |
| **Guardias y Asistencia** (`staff-shifts`, `staff-attendance`) | ✅ | ✅ | ✅ *(Incl. `status`, `handover`, gestión de dispositivos)* | ✅ | ❌ | Incluye `staff-attendance.manage` (modo tótem, reloj y administración de asistencia). |
| **Agenda y Días No Laborables** (`appointment-organizer`, `non-working-days`) | ✅ | ✅ | ✅ | ✅ | ❌ | Incluye renovación de horarios y consulta de consultorios disponibles. |
| **Catálogos Maestros y CIE-11** (`medical-specialties`, `states`, `municipalities`, `parishes`, `icd11`) | ✅ | ✅ *(Incl. `icd11.import`)* | ✅ *(Incl. `toggleActive`)* | ✅ | ❌ | `ImportIcd11Request` permite `administrador` y `superusuario` (CSV/TSV/TXT ≤ 20 MB). |
| **Parámetros Operativos** (`system-parameters`) | ✅ | ❌ | ✅ *(Solo operativos)* | ❌ | ❌ | `SystemParameterPolicy::updateBranding()` y `updateFeatures()` son **exclusivos de `superusuario`**. |
| **Auditoría** (`audit-logs`) | ✅ | ❌ | ❌ | ❌ | ❌ | Solo lectura (`AuditLogPolicy::viewAny`). Ruta protegida con `throttle:admin`. |
| **Supervisión Clínica y Admisión** (`patient-registration`, `emergency-care`, `medical-records`, `telemedicine`, `home-care`, `nursing-care`, `preconsultation-triage`, `digital-queue`, `waiting-room`, dashboards) | ✅ | ✅ *(Según permiso)* | ✅ *(Según permiso)* | ✅ *(Según permiso)* | ❌ | Sujeto a permisos asignados en `roles_modules_permissions` y políticas específicas (p. ej. `TelemedicineSessionPolicy` sigue restringiendo `manageClinicalData` al médico asignado). |
| **Roles, Permisos y Módulos** (`roles`, `permissions`, `modules`) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro:** `SUPERUSER_ONLY_MODULES` en `EnsureModuleAccess` (`403`). |
| **Visibilidad Sidebar / Preview Roles / Tema Global** | ❌ | ❌ | ❌ | ❌ | ❌ | **Exclusivo `superusuario`:** `UpdateSidebarVisibilityRequest`, `UpdateThemeSettingsRequest`, `ROLE_PREVIEW_ORDER`. |
| **Módulos Placeholder HIS** | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro:** `PlaceholderModuleController::MODULES` (`403`). |
| **Cuenta Propia y Notificaciones** (`settings/*`, `notifications/*`, `facility.*`) | ✅ | ✅ | ✅ | ✅ | ❌ | `security.edit` exige `RequirePassword`. `theme.update` bloqueado para no-superusuario. |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Inicio de Sesión y Panel Administrativo (`/dashboard/administrador`)
1. Autenticación en `/login`, selección de rol `administrador` (si tiene varios roles) y selección de sede/sucursal activa.
2. `DashboardController` renderiza `AdminRoleDashboardView.vue` con KPIs globales del sistema, usuarios recientes y resumen de auditoría reciente.

### Flujo 2: Gestión de Infraestructura en 4 Niveles (`/dashboard/administrador/health-centers`)
1. Administra centros de salud (`store`, `update`, `toggleActive`, `destroy`).
2. Dentro de cada centro gestiona sucursales (`branches.*`), pisos (`floors.*`) y espacios físicos (`spaces.*`, incluyendo `operationalStatus` de consultorios y habitaciones).

### Flujo 3: Gestión de Talento Humano Clínico
1. Registra, edita, activa/desactiva y elimina perfiles de **Doctores**, **Enfermería** y **Personal Asistencial**.
2. Utiliza lookups con `throttle:lookup` para validar correo, DNI, licencia o código y enlazar cuentas de usuario existentes.

### Flujo 4: Guardias y Control de Asistencia
1. Administra horarios, estados y entregas (`handover`) en `staff-shifts`.
2. Opera y administra el control de asistencia en `staff-attendance` (`index`, `totem`, `clock`).

### Flujo 5: Agenda Maestra y Días No Laborables
1. Configura horarios, renovaciones, cupos y consultorios libres en `appointment-organizer`.
2. Gestiona feriados y cierres operativos en `non-working-days`.

### Flujo 6: Catálogos Maestros e Importación CIE-11
1. Mantiene especialidades médicas (`medical-specialties`) y división geográfica (`states`, `municipalities`, `parishes`).
2. Consulta el catálogo **CIE-11** y carga actualizaciones oficiales mediante `POST .../icd11/import` (`ImportIcd11Request`).

### Flujo 7: Parámetros Operativos y Auditoría
1. Ajusta parámetros operativos en `system-parameters` (reglas de citas, cuotas de documentos, penalización `no_show`, etc.).
2. Consulta y filtra trazabilidad completa en `audit-logs`.

### Flujo 8: Supervisión Clínica, Admisión y Cuenta
1. Supervisa módulos operativos (`patient-registration`, `emergency-care`, `medical-records`, `nursing-care`, `preconsultation-triage`, `digital-queue`, `waiting-room`, `telemedicine`, `home-care`, dashboards).
2. Administra su cuenta, seguridad 2FA/Passkeys, idioma, notificaciones/Web Push y cambio de rol (`POST /switch-role`).

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral y Navegación Móvil
- **Sidebar (`buildDefaultHisSidebarGroups`):** `Inicio` fijo más secciones administrativas y clínicas según permisos activos y `sidebar_item_visibilities`. No muestra módulos `stub` (placeholders HIS) ni los módulos `roles`, `permissions` y `modules`.
- **Navegación Inferior Móvil (`mobileBottomNav.ts`):** prioridad `administrador` (máx. 3 atajos visibles): `health-centers`, `doctors`, `system-parameters`, `nurses`, `assistance-staff`, `appointment-organizer`, `audit-logs`.

### 4.2 Acciones Rápidas y Botones en Pantalla

| Vista / Componente | Botón / Acción | Estado y Condición de Habilitación |
| :--- | :--- | :--- |
| **Centros de Salud (`health_centers/*`)** | CRUD en 4 niveles + `Toggle Active` + `Estado Operativo` | Habilitado por `HealthCenterPolicy` (alcance global para `administrador`). |
| **Doctores / Enfermeras / Asistencial** | CRUD + `Validación en vivo` + `Toggle Active` | Rutas `check-*` / `lookup-user` con `throttle:lookup`. |
| **CIE-11 (`icd11/Index.vue`)** | `Buscar`, `Ver Detalle`, `Importar catálogo` | `canImport = true` para `administrador` y `superusuario`. |
| **Parámetros (`system_parameters/Index.vue`)** | `Guardar parámetros operativos` | Secciones **Branding** y **Feature Flags** deshabilitadas/restringidas a `superusuario`. |
| **Auditoría (`audit_logs/Index.vue`)** | `Filtrar y Consultar Logs` | Solo lectura (`throttle:admin`). |
| **Controles exclusivos ocultos** | `Roles/Permisos/Módulos`, `Visibilidad de Sidebar`, `Preview de Roles`, `Tema Global`, `Placeholders HIS` | Exclusivos de `superusuario`. |

---

## 5. Restricciones Críticas y Reglas de Negocio (Lo que NO puede hacer)

1. **Bloqueo duro de gobierno RBAC (`SUPERUSER_ONLY_MODULES`):** No puede acceder a `roles`, `permissions` ni `modules` (`EnsureModuleAccess` → `403`).
2. **Sin edición de Branding ni Feature Flags:** `SystemParameterPolicy::updateBranding()` y `updateFeatures()` devuelven `false` si el rol activo no es `superusuario`.
3. **Sin control global del sidebar ni del tema:** `UpdateSidebarVisibilityRequest` (`PATCH /sidebar-visibility`) y `UpdateThemeSettingsRequest` (`PATCH /settings/theme`) rechazan a `administrador` (`403`).
4. **Sin acceso a módulos placeholder HIS ni preview de roles:** Reservados exclusivamente a `superusuario`.
5. **Aislamiento por URL y rol activo:** `EnsureRoleRouteScope` exige `/dashboard/administrador/*` mientras actúe como `administrador`; no hereda privilegios de otros roles que posea el usuario.
6. **Titularidad clínica en sesiones/consultas:** En `telemedicine` y `medical-consultation`, el bypass de médico asignado aplica únicamente a `superusuario`, no a `administrador`.

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Permisos, Módulos, Gates y Policies Reales

| Módulo / Grupo | Gate / Policy Asociada | Rutas Nombradas (Wayfinder) |
| :--- | :--- | :--- |
| `admin-dashboard` | Gate `viewAdminDashboard` | `role.dashboard`, `admin-dashboard.index` |
| `health-centers` | `HealthCenterPolicy`, `AmbulatoryPolicy`, `BranchFloorPolicy`, `FacilitySpacePolicy` | `health-centers.{index,store,edit,update,toggleActive,destroy}`, `branches.*`, `floors.*`, `spaces.{...,operationalStatus}` |
| `doctors`, `nurses`, `assistance-staff` | Policies respectivas | `{doctors,nurses,assistance-staff}.{index,store,edit,update,toggleActive,destroy,check-*,lookup-user}` |
| `staff-shifts`, `staff-attendance` | Policy de `StaffShift`, Gates `viewStaffAttendance` / `manageStaffAttendance` | `staff-shifts.*`, `staff-attendance.{index,totem,clock}` |
| `appointment-organizer`, `non-working-days` | Policies de `AppointmentSchedule`, `NonWorkingDayPolicy` | `appointment-organizer.*`, `non-working-days.*` |
| `medical-specialties`, `states`, `municipalities`, `parishes` | Policies respectivas | `{medical-specialties,states,municipalities,parishes}.*` |
| `icd11` | Gate `viewIcd11`, `useIcd11Suggest`, `ImportIcd11Request` | `icd11.{index,suggest,show,import}` |
| `system-parameters` | `SystemParameterPolicy` (`viewAny`, `update`) | `system-parameters.{index,update}` *(sin branding/features)* |
| `audit-logs` | `AuditLogPolicy` | `audit-logs.index` |
| *(Globales autenticadas)* | `FacilitySelectionController`, Ownership | `facility.*`, `branch.*`, `switch-role`, `locale.update`, `notifications.*`, `profile.*`, `security.edit`, `user-password.update`, `appearance.edit` |

### 6.2 Cadena de Middleware y Auditoría
- **Backend:** `['auth', 'verified', EnsureRoleSelection::class, EnsureRoleRouteScope::class]` + `EnsureModuleAccess::class` + `throttle:admin` / `throttle:lookup` según módulo.
- **Frontend:** `usePage()` (`auth.activeRole.slug === 'administrador'`, `auth.accessibleModules`, `availableFacilities`) y rutas Wayfinder por módulo.
- **Auditoría:** `AuditLogMiddleware` → `WriteAuditLogJob` → `audit_logs` con redacción de campos sensibles; respuestas `401`/`403`/`429` y vistas HCE (`phi.medical_record_viewed`) en `Log::channel('security')`.
