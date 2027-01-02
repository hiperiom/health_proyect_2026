# Especificación Técnica y Funcional — Rol: Enfermería (`enfermeria`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Catálogo Clínico OMS CIE-11 (`Icd11Code`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `enfermeria` (`App\Enums\UserRole::Enfermeria`)  
**Prefijo de Rutas Protegidas:** `/dashboard/enfermeria/*`  
**Mapa Visual:** [enfermeria.excalidraw](file:///c:/wamp64/www/app_salud_laravel_13/docs/roles/enfermeria.excalidraw)

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Enfermería** (`enfermeria`) gestiona la preparación clínica preconsulta, los cuidados directos de enfermería, el registro de signos vitales y medicamentos, la atención de emergencias, las guardias del personal y el apoyo documental en la Historia Clínica Electrónica (HCE). Su portal inicia en `/dashboard/enfermeria` con el resumen clínico de jornada (`ClinicalRoleDashboardView.vue`).

Al igual que `doctor` y `asistencial`, y a diferencia de `paciente`:
- **Requiere selección obligatoria de centro de salud y sucursal activa** al iniciar sesión (`/facility-selection` → `/branch-selection`).
- La selección queda filtrada a las sedes activas asignadas al perfil `Nurse` (`Nurse::isAssignedToFacility()` en `FacilitySelectionController`).

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
El alcance de datos es **clínico operativo acotado por sede asignada**:

1. **Cuidados de enfermería y triaje:** Acceso a fichas de cuidado, tareas, signos vitales, administración de medicamentos, evolución de enfermería, alertas clínicas y solicitudes de reposición de insumos (`NursingCarePolicy`).
2. **Emergencias:** Lectura, registro, actualización, vinculación de pacientes `NN` y archivado de eventos de emergencia (`EmergencyCarePolicy`).
3. **Historias Médicas (HCE) y CIE-11:** Al ser un rol no-paciente (`MedicalRecordPolicy::isNonPatientRole()`), accede a los módulos clínicos según permisos asignados, con auditoría explícita `phi.medical_record_viewed` en `Log::channel('security')`.
4. **Asistencia y guardias:** Acceso al reloj de marcaje propio (`staff-attendance`) y gestión de guardias/entregas (`staff-shifts`).

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

> **Nota arquitectónica:** Esta especificación recoge las **8 áreas operativas principales** de `enfermeria`. En `database/seeders/data/sidebar_visibility.php` y migraciones históricas existen módulos adicionales que permanecen ocultos o fuera del núcleo de enfermería según la configuración de visibilidad global administrada por `superusuario`.

| Módulo / Entidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Condiciones Especiales |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Panel de Enfermería (Inicio)** (`nurse-dashboard`) | ✅ | ❌ | ❌ | ❌ | ❌ | Ruta `/dashboard/enfermeria` (`ClinicalRoleDashboardView.vue`) y `/dashboard/enfermeria/nurse-dashboard` (Gate `viewNurseDashboard`). |
| **Triaje Preconsulta** (`preconsultation-triage`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewPreconsultationTriage`. Recibe pacientes derivados desde `assistance-dashboard` (`sendToPreconsultation`). |
| **Cuidados de Enfermería** (`nursing-care`) | ✅ | ✅ *(Fichas, medicamentos, evolución, restock)* | ✅ *(Toggle tareas, signos vitales, resolver alertas)* | ✅ | ❌ | Protegido por `NursingCarePolicy` (`nursing-care.{read,create,update,delete}`). |
| **Atención de Emergencia** (`emergency-care`) | ✅ | ✅ | ✅ *(Editar y vincular paciente NN)* | ✅ *(Archivar / eliminar)* | ❌ | Protegido por `EmergencyCarePolicy`. Rutas con `throttle:admin`; `lookup-patients` con `throttle:lookup`. |
| **Guardias y Turnos** (`staff-shifts`) | ✅ | ✅ | ✅ *(Editar, estado, handover)* | ✅ | ❌ | Rutas `store`, `update`, `status`, `handover`, `destroy`. |
| **Historias Médicas (HCE)** (`medical-records`) | ✅ | ✅ | ✅ | ✅ | ❌ | `MedicalRecordPolicy::isNonPatientRole()`. Registro de evento PHI `phi.medical_record_viewed`. |
| **Línea de Tiempo Clínica** (`clinical-timeline`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewClinicalTimeline`. |
| **Catálogo OMS CIE-11** (`icd11`) | ✅ | ❌ *(No importa)* | ❌ | ❌ | ❌ | Gates `viewIcd11` y `useIcd11Suggest`. `canImport` exclusivo de `superusuario` y `administrador`. |
| **Control de Asistencia** (`staff-attendance`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewStaffAttendance` (sin `manageStaffAttendance`). Acceso a `index`, `totem` y `clock`. |
| **Selección de Sede y Sucursal** (`facility.selection`, `branch.selection`) | ✅ | ✅ | ✅ | ❌ | ❌ | Filtrado por `Nurse::isAssignedToFacility()`. |
| **Notificaciones y Web Push** (`notifications.*`) | ✅ | ✅ *(Suscripción)* | ✅ *(Marcar leídas)* | ✅ *(Revocar)* | ❌ | Exclusivamente sobre notificaciones propias (`throttle:60,1`). |
| **Perfil, Seguridad (2FA / Passkeys) y Apariencia** (`settings/*`) | ✅ | ✅ | ✅ | ✅ *(Cuenta / foto)* | ❌ | `security.edit` exige `RequirePassword`. |
| **Roles, Permisos y Módulos** (`roles`, `permissions`, `modules`) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro:** `SUPERUSER_ONLY_MODULES` (`403`). |
| **Módulos Placeholder HIS** | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro:** exclusivo de `superusuario` (`403`). |
| **Administración, Auditoría y Parámetros** (`users`, `audit-logs`, `system-parameters`, `health-centers`, `patient-promotions`) | ❌ | ❌ | ❌ | ❌ | ❌ | Fuera del alcance operativo de `enfermeria`. |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Inicio de Sesión, Selección de Rol y Sede / Sucursal
1. Autenticación en `/login` (Fortify) o recuperación en `/forgot-password`.
2. Selección de rol `enfermeria` en `/role-selection` (si tiene múltiples roles).
3. Selección de centro y sucursal asignados en `/facility-selection` → `/branch-selection` (filtrado por `Nurse::isAssignedToFacility()`).

### Flujo 2: Panel de Enfermería (`/dashboard/enfermeria`)
1. `DashboardController` renderiza `resources/js/pages/enfermeria/Dashboard.vue` con `ClinicalRoleDashboardView.vue`.
2. Muestra métricas clínicas generales y pacientes recientes para monitorear la carga asistencial del turno.

### Flujo 3: Triaje Preconsulta (`/dashboard/enfermeria/preconsultation-triage`)
1. Visualiza los pacientes derivados desde Admisión / Personal Asistencial (`sendToPreconsultation`).
2. Gestiona la evaluación inicial y preparación para su ingreso a consulta médica.

### Flujo 4: Cuidados de Enfermería (`/dashboard/enfermeria/nursing-care`)
1. Crea, lista y elimina fichas de cuidado (`store`, `destroy`).
2. Marca o revierte tareas del checklist (`PATCH .../toggle-task`).
3. Registra signos vitales (`PATCH .../vitals`), administración de medicamentos (`POST .../medications`) y notas de evolución (`POST .../evolution`).
4. Resuelve alertas clínicas (`PATCH .../alerts/{nursingAlert}/resolve`) y solicita reposición de insumos (`POST .../inventory/restock`).

### Flujo 5: Atención de Emergencia (`/dashboard/enfermeria/emergency-care`)
1. Filtra emergencias por búsqueda, estado, nivel de triaje, tipo o casos no identificados (`only_unidentified`).
2. Busca pacientes (`lookup-patients`), registra eventos identificados o `NN`, actualiza estado/triaje, vincula pacientes a casos `NN` y archiva/elimina registros.

### Flujo 6: Guardias y Entrega de Turno (`/dashboard/enfermeria/staff-shifts`)
1. Programa y edita guardias de personal (`store`, `update`).
2. Actualiza estado (`PATCH .../status`), registra entrega de guardia (`POST .../handover`) y elimina registros (`DELETE`).

### Flujo 7: Historias Médicas, Línea de Tiempo y CIE-11
1. Gestiona expedientes, episodios, actividades y referencias en `/dashboard/enfermeria/medical-records`.
2. Consulta la línea de tiempo (`clinical-timeline`) y el buscador/autocompletado de diagnósticos OMS **CIE-11** (`icd11`).

### Flujo 8: Asistencia y Cuenta
1. Marca asistencia desde `/dashboard/enfermeria/staff-attendance/clock` y consulta su historial.
2. Administra notificaciones propias, suscripciones Web Push, perfil, 2FA/Passkeys, apariencia, idioma y cambio de rol activo (`POST /switch-role`).

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral y Navegación Móvil
- **Sidebar (`buildDefaultHisSidebarGroups` en `resources/js/config/sidebarMenus.ts`):** `Inicio` fijo más secciones colapsables filtradas por módulos asignados al rol `enfermeria` y `sidebar_item_visibilities` (incluyendo la excepción `staff-attendance` en `EXPERIMENTALES`).
- **Navegación Inferior Móvil (`resources/js/config/mobileBottomNav.ts`):** prioridad configurada para `enfermeria` (máx. 3 atajos visibles): `preconsultation-triage`, `nursing-care`, `emergency-care`, `patient-tracking`, `medical-records`, `digital-queue`, `general-search`.

### 4.2 Acciones Rápidas y Botones en Pantalla

| Vista / Componente | Botón / Acción | Estado y Condición de Habilitación |
| :--- | :--- | :--- |
| **Cuidados de Enfermería (`nursing_care/Index.vue`)** | `Nueva Ficha`, `Toggle Tarea`, `Signos Vitales`, `Administrar Medicamento`, `Evolución`, `Resolver Alertas`, `Reposición` | Condicionados a `NursingCarePolicy` (`nursing-care.{create,update,delete}`). |
| **Emergencias (`emergency_care/Index.vue`)** | `Registrar`, `Editar`, `Vincular NN`, `Archivar` | Condicionados a `EmergencyCarePolicy`. |
| **Guardias (`staff_shifts/Index.vue`)** | `Nueva Guardia`, `Editar`, `Cambiar Estado`, `Handover`, `Eliminar` | Protegidos por permisos `staff-shifts.*`. |
| **CIE-11 (`icd11/Index.vue`)** | `Buscar`, `Filtrar`, `Ver Detalle` | `Importar catálogo` permanece oculto/bloqueado (`canImport = false`). |
| **Controles exclusivos ocultos** | `Edición de visibilidad de Sidebar`, `Preview de Roles`, `SUPERUSER_ONLY_MODULES` y placeholders HIS | Nunca renderizados para `enfermeria`. |

### 4.3 Dashboards y Vistas Principales
- `pages/enfermeria/Dashboard.vue` (`ClinicalRoleDashboardView.vue`)
- `pages/nursing_care/Index.vue` + `NursingCareActionDialogs.vue`
- `pages/preconsultation_triage/Index.vue`
- `pages/emergency_care/Index.vue`
- `pages/staff_shifts/Index.vue`
- `pages/medical_records/{Index,Show}.vue`, `pages/clinical_timeline/Index.vue`, `pages/icd11/Index.vue`

---

## 5. Restricciones Críticas y Reglas de Negocio (Lo que NO puede hacer)

1. **Aislamiento por URL (`EnsureRoleRouteScope`):** Solo puede acceder a `/dashboard/enfermeria/*` mientras actúe como `enfermeria` (`403` en otros prefijos).
2. **Aislamiento por rol activo (`EnsureModuleAccess`):** No hereda permisos de otros roles que posea el usuario.
3. **Bloqueo duro de administración de sistema y placeholders HIS:** `roles`, `permissions`, `modules` y módulos `PlaceholderModuleController::MODULES` devuelven `403`.
4. **Alcance por sedes asignadas:** `FacilitySelectionController` restringe los centros y sucursales a los asignados en `Nurse`.
5. **Sin importación CIE-11:** `ImportIcd11Request` solo permite `superusuario` y `administrador`.
6. **Sin acceso a administración global:** No administra usuarios, auditoría global, parámetros del sistema, centros de salud, branding, tema global ni promociones.

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Permisos, Módulos, Gates y Policies Reales

| Módulo (`modules.name`) | Slug(s) de Permiso | Gate / Policy Asociada | Rutas Nombradas (Wayfinder) |
| :--- | :--- | :--- | :--- |
| `nurse-dashboard` | `nurse-dashboard.read` | Gate `viewNurseDashboard` | `role.dashboard`, `nurse-dashboard.index` |
| `preconsultation-triage` | `preconsultation-triage.read` | Gate `viewPreconsultationTriage` | `preconsultation-triage.index` |
| `nursing-care` | `nursing-care.{read,create,update,delete}` | `NursingCarePolicy` | `nursing-care.{index,store,toggle-task,vitals,medications,evolution,alerts.resolve,inventory.restock,destroy}` |
| `emergency-care` | `emergency-care.{read,create,update,delete}` | `EmergencyCarePolicy` | `emergency-care.{index,lookup-patients,store,update,link-patient,destroy}` |
| `staff-shifts` | `staff-shifts.{read,create,update,delete}` | Policy de `StaffShift` | `staff-shifts.{index,store,update,status,handover,destroy}` |
| `medical-records` | `medical-records.{read,create,update,delete}` | `MedicalRecordPolicy` | `medical-records.{index,lookup-patient,store,show,update,destroy}`, `episodes.*`, `activities.store` |
| `clinical-timeline` | `clinical-timeline.read` | Gate `viewClinicalTimeline` | `clinical-timeline.index` |
| `icd11` | `icd11.read` | Gate `viewIcd11`, `useIcd11Suggest` | `icd11.{index,suggest,show}` *(sin `icd11.import`)* |
| `staff-attendance` | `staff-attendance.read` | Gate `viewStaffAttendance` | `staff-attendance.{index,totem,clock}` |
| *(Globales autenticadas)* | N/A *(Solo `auth` + `verified`)* | `FacilitySelectionController` + `Nurse::isAssignedToFacility()` | `facility.*`, `branch.*`, `switch-role`, `locale.update`, `notifications.*`, `profile.*`, `security.edit`, `user-password.update`, `appearance.edit` |

### 6.2 Cadena de Middleware y Protección en Frontend
- **Backend:** `['auth', 'verified', EnsureRoleSelection::class, EnsureRoleRouteScope::class]` + `EnsureModuleAccess::class` + Gates/Policies en controladores y FormRequests.
- **Frontend:** `usePage()` con `auth.activeRole` (`slug: 'enfermeria'`), `auth.accessibleModules`, `availableFacilities` (filtrado por `Nurse`) y rutas tipadas Wayfinder (`@/routes/nursing-care`, `@/routes/emergency-care`, `@/routes/staff-shifts`, `@/routes/medical-records`, `@/routes/icd11`, `@/routes/staff-attendance`, `@/routes/notifications`).

### 6.3 Eventos de Auditoría y Seguridad
1. **`AuditLogMiddleware` → `WriteAuditLogJob` → `audit_logs`:** auditoría HTTP global con redacción de PHI/PII.
2. **Canal `security` (`Log::channel('security')`):** registro de respuestas `401`/`403`/`429` y evento explícito `phi.medical_record_viewed` al abrir expedientes HCE.
