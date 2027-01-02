# Especificación Técnica y Funcional — Rol: Personal Asistencial (`asistencial`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `asistencial` (`App\Enums\UserRole::Asistencial`)  
**Prefijo de Rutas Protegidas:** `/dashboard/asistencial/*`  
**Mapa Visual:** [asistencial.excalidraw](file:///c:/wamp64/www/app_salud_laravel_13/docs/roles/asistencial.excalidraw)

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Personal Asistencial** (`asistencial`) representa al equipo operativo de **admisión, recepción y coordinación de atención** dentro de MedicalApp. Su propósito es gestionar el ingreso diario de pacientes en sede, controlar la agenda del día y el flujo de citas en **7 etapas**, asignar y gestionar turnos de llegada, registrar altas rápidas de pacientes, atender el ingreso y seguimiento inicial de eventos de **emergencia** (incluyendo casos anónimos `NN`) y consultar el **Directorio Asistencial** de especialidades, médicos y turnos diarios en su sucursal activa.

A diferencia del rol `paciente`:
- **Sí selecciona centro de salud y sucursal activa al iniciar sesión** (`/facility-selection` → `/branch-selection`).
- Si el usuario tiene ficha de `AssistanceStaff` con sedes asignadas, la selección y operación quedan **estrictamente filtradas** a los centros y sucursales activos donde está asignado (`AssistanceStaff::isAssignedToFacility()`).
- Si existe un único centro y una única sucursal disponible, el controlador resuelve y fija automáticamente la selección antes de redirigir al inicio operativo `/dashboard/asistencial`.

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
El alcance de visibilidad de datos es **operativo por centro de salud y sucursal activa**:

1. **Citas, turnos y pacientes del día:** Acceso operativo a las citas, estados, llegadas, llamados y datos demográficos necesarios para la atención en la sede/sucursal seleccionada (`AssistanceDashboardService::applyFacilityScope()`).
2. **Registro de pacientes y emergencias:** Puede dar de alta fichas de pacientes nuevos (con validación en vivo de DNI y correo electrónico) y registrar/actualizar/vincular eventos de emergencia, incluyendo la vinculación de un paciente identificado a un registro `NN` (lo que genera el episodio clínico asociado cuando corresponde).
3. **Directorio Asistencial acotado a sucursal:** Solo puede consultar especialidades, médicos y turnos diarios de **su sucursal activa asignada** (`AssistanceDirectoryController` responde HTTP `403` si se solicita un `ambulatory_id` distinto).
4. **Aislamiento de administración y funciones clínicas reservadas:** No tiene acceso a administración del sistema (`roles`, `permissions`, `modules`), auditoría global, parámetros del sistema ni módulos placeholder HIS; su menú operativo tampoco expone historia clínica electrónica SOAP ni emisión de recetas/órdenes médicas.

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

> **Nota arquitectónica:** Esta especificación se centra en el **flujo operativo activo** expuesto en el menú lateral exclusivo del rol (`resources/js/config/sidebarMenus.ts` → `buildAssistanceSidebarGroups()`): **`assistance-dashboard`** (Inicio y flujo en 7 etapas), **`patient-registration`**, **`emergency-care`** y **`assistance-directory`** (más las rutas globales de selección de sede/sucursal, notificaciones y configuración de cuenta).  
> Algunas migraciones históricas también asignaron en `roles_modules` módulos secundarios (p. ej. `doctor-directory`, `appointment-organizer`, `waiting-room`, `digital-queue`, `patient-tracking`, `preconsultation-triage`, `patient-evolution`, `interactive-anatomy`, `document-scanner`, `health-scanner`, `medical-consultation`, `general-search`, `home-care`, `medical-records`, `clinical-timeline`, `icd11`, `staff-attendance`), los cuales **no se renderizan** en el sidebar operativo actual de `asistencial` (y varios son exclusivos del flujo médico/enfermería o están pendientes de depuración en base de datos).

| Módulo / Entidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Condiciones Especiales |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Panel de Inicio (Atención)** (`/dashboard/asistencial`) | ✅ | ✅ *(Llegada y turno)* | ✅ *(Confirmar / Reprogramar)* | ✅ *(Cancelar con motivo)* | ❌ | Renderiza `pages/asistencial/Dashboard.vue` con `AssistanceDashboardService::getHomeSummary()`. Agrupa Agenda del Día, Solicitudes Online e Historial con alcance por sede/sucursal activa. |
| **Flujo Médico y Turnos** (`assistance-dashboard`) | ✅ | ✅ *(Registrar llegada / turno)* | ✅ *(Confirmar, check-in, orden, llamar, rezagar, preconsulta, reprogramar)* | ✅ *(Cancelar cita con motivo)* | ❌ | Protegido por `EnsureModuleAccess` + Gate `viewAssistanceDashboard`. Las mutaciones aplican `throttle:60,1` y auditoría de acceso denegado (`recordDeniedAccess`). |
| **Registro de Pacientes** (`patient-registration`) | ✅ | ✅ | ❌ | ❌ | ❌ | Gates `viewPatientRegistration` y `createPatientRegistration`. Rutas protegidas con `throttle:admin`; `check-email` y `check-dni` usan `throttle:lookup`. Envía enlace de configuración de contraseña. |
| **Atención de Emergencia** (`emergency-care`) | ✅ | ✅ | ✅ *(Editar y vincular paciente NN)* | ✅ *(Archivar / eliminar)* | ❌ | Protegido por `EmergencyCarePolicy` (`emergency-care.{read,create,update,delete}`). Rutas con `throttle:admin`; `lookup-patients` usa `throttle:lookup`. |
| **Directorio Asistencial** (`assistance-directory`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewAssistanceDirectory`. Bloqueo estricto a sucursal activa (`403` si solicita otra sucursal). Consulta turnos diarios vía JSON con `throttle:60,1`. |
| **Selección de Sede y Sucursal** (`facility.selection`, `branch.selection`) | ✅ | ✅ *(Guardar selección)* | ✅ *(Cambiar sucursal)* | ❌ | ❌ | Rutas globales autenticadas. Filtradas por `AssistanceStaff::hasAnyAssignedFacilities()` y `isAssignedToFacility()`. |
| **Notificaciones y Web Push** (`notifications.*`) | ✅ | ✅ *(Suscripción Push)* | ✅ *(Marcar leída / todas)* | ✅ *(Revocar suscripción Push)* | ❌ | Exclusivamente sobre notificaciones propias (`$user->notifications()`). Throttling `60,1`. |
| **Perfil, Seguridad (2FA / Passkeys) y Apariencia** (`settings/*`) | ✅ | ✅ *(Foto / Passkeys / 2FA)* | ✅ | ✅ *(Eliminar foto / cuenta propia)* | ❌ | `security.edit` exige `RequirePassword`. Cambio de contraseña con `throttle:6/min`. Cambio de idioma vía `PATCH /locale`. |
| **Roles, Permisos y Módulos** (`roles`, `permissions`, `modules`) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro en código:** `SUPERUSER_ONLY_MODULES` en `EnsureModuleAccess` (`403`). |
| **Módulos Placeholder HIS** (`cashier-pos`, `insurers-agreements`, `operating-room`, `clinical-laboratory`, etc.) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro en código:** `PlaceholderModuleController::MODULES` solo permite acceso al rol activo `superusuario` (`403`). |
| **Administración, Auditoría y Parámetros** (`users`, `audit-logs`, `system-parameters`, `health-centers`, `patient-promotions`) | ❌ | ❌ | ❌ | ❌ | ❌ | Fuera del alcance operativo del rol `asistencial` (sin acceso desde su menú ni asignación operativa). |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Inicio de Sesión, Selección de Rol y Selección de Sede / Sucursal
1. El usuario inicia sesión en `/login` (Fortify) o recupera su acceso en `/forgot-password` con OTP y rate limiting.
2. Si posee múltiples roles, `EnsureRoleSelection` lo dirige a `/role-selection` para activar `asistencial`.
3. `FacilitySelectionController::index()` lista los centros de salud y sucursales activos asignados al `AssistanceStaff` (o todos los activos si no posee restricciones de sede asignadas).
4. Si existe una sola sede con varias sucursales, pasa directo a `/branch-selection`; si existe una sola sede con una única sucursal, la fija automáticamente.
5. Al confirmar (`POST /facility-selection` o `POST /branch-selection`), el sistema actualiza `active_health_center_id` / `active_ambulatory_id` y redirige a `/dashboard/asistencial`.

### Flujo 2: Panel de Inicio Operativo (`/dashboard/asistencial`)
1. `DashboardController` renderiza `resources/js/pages/asistencial/Dashboard.vue` con los datos de `AssistanceDashboardService::getHomeSummary()`.
2. El operador visualiza KPIs del día (`todayTotal`, `confirmedToday`, `pendingArrivalToday`, `onlinePendingCount`, `assignedTurns`, `pendingProfileDataCount`, `attendees`, `completedPatients`) y alterna entre **Cuadrícula** y **Lista**.
3. Dispone de 3 pestañas operativas:
   - **Agenda del Día:** citas del día con filtros de estado (`in_room`, `pending_arrival`, `missing_data`), médico y búsqueda rápida.
   - **Solicitudes Online:** citas pendientes de confirmación con destaque de conflictos por indisponibilidad médica (`conflict`).
   - **Historial:** cambios recientes filtrables por `rescheduled`, `cancelled` y `completed`.
4. Desde las tarjetas puede confirmar citas, registrar llegada y asignar turno (`ConfirmArrivalTurnModal`), reprogramar (`RescheduleAppointmentModal`), cancelar (`CancelAppointmentModal`), inspeccionar el detalle/auditoría (`BookingDetailSheet`) o saltar al menú rápido de **Registro de Pacientes** / **Atención de Emergencia**.

### Flujo 3: Flujo Médico y Gestión de Turnos (`/dashboard/asistencial/assistance-dashboard`)
1. Desde el menú lateral (`ATENCIÓN Y FLUJO MÉDICO`), el operador navega por fecha y cualquiera de las **7 etapas del flujo**:
   - `pending_confirmation` (*Por Confirmar*)
   - `to_check` (*Confirmadas*)
   - `preconsultation` (*En Preconsulta*)
   - `in_consultation` (*En Consulta*)
   - `completed` (*Finalizadas*)
   - `rescheduled` (*Reprogramadas*)
   - `cancelled` (*Canceladas*)
2. Sobre cada cita habilitada puede ejecutar acciones auditadas (`throttle:60,1`):
   - **Confirmar cita:** `POST .../bookings/{booking}/confirm` (registra notificación de confirmación).
   - **Llegada y turno automático:** `POST .../bookings/{booking}/arrive-and-assign`.
   - **Check-in / Revertir chequeo:** `PATCH .../bookings/{booking}/check-in`.
   - **Asignar, reordenar o liberar turno:** `PATCH .../bookings/{booking}/arrival-order` (devuelve el turno al pool si se envía `null`).
   - **Enviar a preconsulta (Enfermería):** `POST .../bookings/{booking}/preconsultation`.
   - **Llamar paciente:** `POST .../bookings/{booking}/call` (incrementa `call_count` para el turno actual).
   - **Rezagar paciente:** `POST .../bookings/{booking}/defer` (mueve al final de la cola y reasigna turno).
   - **Reprogramar:** consulta `GET .../reschedule-options` y `GET .../reschedule-availability`, luego ejecuta `POST .../reschedule` manteniendo el mismo centro de salud y especialidad.
   - **Cancelar:** `POST .../bookings/{booking}/cancel` exigiendo motivo obligatorio y dejando trazabilidad de auditoría.
   - **Inspeccionar detalle y auditoría:** `GET .../bookings/{booking}/details` dentro de `BookingDetailSheet`.

### Flujo 4: Registro Rápido de Pacientes (`/dashboard/asistencial/patient-registration`)
1. El operador ingresa al formulario de alta en `patient-registration.index`, donde además consulta los últimos 5 pacientes registrados por su usuario (`recentPatients`).
2. Mientras completa el formulario, el frontend valida en vivo disponibilidad de correo (`GET .../check-email`) y cédula/DNI (`GET .../check-dni`) con `throttle:lookup`.
3. Al enviar (`POST /dashboard/asistencial/patient-registration`), `PatientRegistrationService::registerPatient()` crea en transacción el usuario con rol `paciente`, el perfil clínico-demográfico (`users_profile`), establece `password_updated = false` y envía automáticamente el enlace `PatientPasswordSetupNotification` para que el paciente configure su contraseña.

### Flujo 5: Atención de Emergencia (`/dashboard/asistencial/emergency-care`)
1. En `emergency-care.index`, el operador lista y filtra eventos por búsqueda, estado, nivel de triaje, tipo de evento o solo pacientes no identificados (`only_unidentified`).
2. Utiliza `GET .../lookup-patients` (`throttle:lookup`) para localizar pacientes existentes en el sistema.
3. Puede **registrar** una emergencia identificada o anónima (`NN`) (`POST .../emergency-care`), **actualizar** datos, nivel de triaje o estado (`PATCH .../emergency-care/{emergencyCare}`), **vincular** un paciente existente a un caso `NN` (`POST .../link-patient`, creando el episodio en historia clínica cuando aplica) o **archivar/eliminar** el registro (`DELETE .../emergency-care/{emergencyCare}`).

### Flujo 6: Directorio Asistencial (`/dashboard/asistencial/assistance-directory`)
1. En el nivel `specialties`, el operador explora las especialidades médicas activas con oferta en su **sucursal activa** para la fecha seleccionada.
2. Al elegir una especialidad, avanza al nivel `doctors` con filtros por búsqueda, fecha y estado de agenda (`agenda_status`).
3. Al abrir un médico (`AssistanceDoctorTurnsSheet`), consulta en línea `GET .../doctors/{doctor}/turns` (`throttle:60,1`) para ver sus turnos diarios, consultorio y disponibilidad de cupos.
4. Si la solicitud intenta pasar un `ambulatory_id` ajeno a la sucursal activa asignada, `AssistanceDirectoryController` aborta con HTTP `403`.

### Flujo 7: Notificaciones y Configuración de Cuenta
1. Desde la campana de notificaciones, consulta alertas propias, marca una o todas como leídas (`PATCH /notifications/{id}/read`, `POST /notifications/read-all`) y administra suscripciones **Web Push** (`POST/DELETE /notifications/push-subscriptions`).
2. Desde `NavUser`, edita su perfil/foto (`/settings/profile`), seguridad con 2FA y Passkeys (`/settings/security`), apariencia/tema (`/settings/appearance`, `PATCH /settings/theme`), idioma (`PATCH /locale`) y cambio de rol activo (`POST /switch-role` si posee múltiples roles).

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral (`resources/js/config/sidebarMenus.ts` → `buildAssistanceSidebarGroups()`)
El menú operativo de `asistencial` reemplaza las secciones administrativas genéricas por una navegación enfocada en recepción y flujo diario:

- **Grupo raíz (`home`):**
  - `Inicio` → `/dashboard/asistencial` (`id: assistance-home-link`, siempre visible).
- **Grupo `ADMISIÓN Y EMERGENCIAS`:** *(renderiza cada ítem solo si el módulo está presente en `visibleModules`)*
  - `Registro de Pacientes` → `/dashboard/asistencial/patient-registration`
  - `Atención de Emergencia` → `/dashboard/asistencial/emergency-care`
  - `Directorio Asistencial` → `/dashboard/asistencial/assistance-directory` *(preserva `?date=YYYY-MM-DD` cuando hay fecha seleccionada)*
- **Grupo `ATENCIÓN Y FLUJO MÉDICO` (badge `Activos`):**
  - `Por Confirmar` → `/dashboard/asistencial/assistance-dashboard?stage=pending_confirmation`
  - `Confirmadas` → `/dashboard/asistencial/assistance-dashboard?stage=to_check`
  - `En Preconsulta` → `/dashboard/asistencial/assistance-dashboard?stage=preconsultation`
  - `En Consulta` → `/dashboard/asistencial/assistance-dashboard?stage=in_consultation`
  - `Finalizadas` → `/dashboard/asistencial/assistance-dashboard?stage=completed`
  - `Reprogramadas` → `/dashboard/asistencial/assistance-dashboard?stage=rescheduled`
  - `Canceladas` → `/dashboard/asistencial/assistance-dashboard?stage=cancelled`
- **Pie de Sidebar (`NavUser`):**
  - Selector de rol (`POST /switch-role` si tiene más de un rol), Perfil, Seguridad, Apariencia y Cerrar sesión.
- **Navegación Inferior Móvil (`resources/js/config/mobileBottomNav.ts`):**
  - Accesos prioritarios para `asistencial` (máx. 3 atajos de módulos visibles): `patient-registration`, `digital-queue`, `appointment-organizer`, `waiting-room`, `emergency-care`, `patient-tracking`, `general-search` (filtrados dinámicamente por los módulos accesibles del rol activo).

### 4.2 Acciones Rápidas y Botones en Pantalla

| Vista / Componente | Botón / Acción | Estado y Condición de Habilitación |
| :--- | :--- | :--- |
| **Inicio Asistencial (`asistencial/Dashboard.vue`)** | Pestañas `Agenda`, `Solicitudes Online`, `Historial` y vista `Cuadrícula / Lista` | Siempre habilitadas; filtran localmente las colecciones de la jornada. |
| **Inicio Asistencial** | Menú rápido `Registrar Paciente` / `Atención de Emergencia` | Visible solo si `accessibleModules` incluye `patient-registration` o `emergency-care`. |
| **Tarjeta de Cita / Flujo (`assistance-dashboard`)** | `Confirmar`, `Registrar Llegada y Turno`, `Check-in / Revertir`, `Actualizar Orden`, `Enviar a Preconsulta`, `Llamar`, `Rezagar`, `Reprogramar`, `Cancelar` | Protegidos por `viewAssistanceDashboard` y `throttle:60,1`. La disponibilidad depende del estado actual de la cita (p. ej. solo citas chequeadas pasan a preconsulta). |
| **Detalle de Cita (`BookingDetailSheet`)** | Pestañas `Detalles` y `Auditoría` | Carga datos vía `GET .../bookings/{booking}/details` auditando accesos denegados. |
| **Registro de Pacientes** | `Validar DNI / Correo` y `Registrar paciente` | `check-email` y `check-dni` con `throttle:lookup`; `store` exige `createPatientRegistration`. |
| **Atención de Emergencia** | `Nueva Emergencia`, `Editar`, `Vincular Paciente (NN)`, `Archivar / Eliminar` | Condicionados dinámicamente a los flags `permissions.{create,update,delete}` evaluados en backend. |
| **Directorio Asistencial** | `Ver Turnos del Día` por médico | Carga JSON `GET .../doctors/{doctor}/turns` (`throttle:60,1`) dentro de `AssistanceDoctorTurnsSheet`, acotado a la sucursal activa. |
| **Controles exclusivos ocultos** | `Edición de visibilidad de Sidebar`, `Preview de Roles`, módulos `SUPERUSER_ONLY_MODULES` y placeholders HIS | **Nunca renderizados** para `asistencial` (exclusivos de `superusuario`). |

### 4.3 Dashboards, Modales y Paneles Principales
1. **Inicio Operativo (`pages/asistencial/Dashboard.vue`):** KPIs de jornada, barra de filtros por médico/estado/búsqueda, tarjetas `AssistanceLayeredPatientCard` y cambio de vista cuadrícula/lista.
2. **Tablero de Flujo (`pages/assistance_dashboard/Index.vue`):** Tarjetas `AssistanceAppointmentCard`, resumen por etapas (`stageCounts`), selector de fecha y accesos por etapa desde el sidebar.
3. **Directorio Asistencial (`pages/assistance_directory/Index.vue`):** Tarjetas `DirectoryEntityCard` (especialidades), `AssistanceDoctorCard` (médicos) y panel lateral `AssistanceDoctorTurnsSheet` (turnos diarios).
4. **Modales y Sheets reutilizables:** `ConfirmArrivalTurnModal`, `ConfirmTurnoModal`, `RescheduleAppointmentModal`, `CancelAppointmentModal` y `BookingDetailSheet`.

---

## 5. Restricciones Críticas y Reglas de Negocio (Lo que NO puede hacer)

1. **Prohibición de escalada por URL (`EnsureRoleRouteScope`):** Mientras actúe como `asistencial`, no puede acceder a `/dashboard/doctor/*`, `/dashboard/enfermeria/*`, `/dashboard/administrador/*`, `/dashboard/superusuario/*` ni `/dashboard/paciente/*` (`403`).
2. **Aislamiento estricto por rol activo (`EnsureModuleAccess`):** Si un usuario posee múltiples roles (p. ej. `administrador` + `asistencial`), mientras actúe como `asistencial` solo aplican los módulos y permisos de `asistencial`.
3. **Bloqueo duro de administración de sistema y placeholders HIS:** `roles`, `permissions` y `modules` (`SUPERUSER_ONLY_MODULES`) y todos los módulos en `PlaceholderModuleController::MODULES` devuelven `403` independientemente de asignaciones en BD.
4. **Alcance obligatorio por centro y sucursal asignada:**
   - `FacilitySelectionController::validateCenterBranch()` impide operar en centros o sucursales fuera de la asignación de `AssistanceStaff`.
   - `AssistanceDirectoryController` bloquea con `403` cualquier intento de consultar un `ambulatory_id` distinto a la sucursal activa (y no permite cambiar libremente de sucursal desde el directorio como sí puede `superusuario`).
5. **Restricción en reprogramación asistencial:** Al reprogramar una cita desde `assistance-dashboard`, el sistema mantiene el mismo **centro de salud** y la misma **especialidad médica** (solo permite ajustar sucursal/médico/fecha/cupo compatibles).
6. **Cancelación obligatoriamente motivada:** `CancelAssistanceBookingRequest` exige motivo de cancelación para preservar trazabilidad en auditoría y notificaciones.
7. **Límite de frecuencia (`throttling`):**
   - Mutaciones de flujo de citas y consulta de turnos del directorio: `60 req/min`.
   - Lookups de DNI, correo y pacientes en emergencia: `throttle:lookup`.
   - Endpoints de `patient-registration` y `emergency-care`: `throttle:admin`.
8. **Sin funciones clínicas reservadas en su flujo operativo:** Desde el portal operativo de `asistencial` no redacta notas SOAP ni emite récipes, órdenes de laboratorio ni constancias médicas (esas funciones pertenecen al flujo médico/telemedicina).

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Permisos, Módulos, Gates y Policies Reales (Flujo Operativo Activo)

| Módulo (`modules.name`) | Slug de Permiso (`permissions.slug`) | Gate / Policy Asociada | Rutas Nombradas (Wayfinder) |
| :--- | :--- | :--- | :--- |
| `assistance-dashboard` | `assistance-dashboard.read` | Gate `viewAssistanceDashboard` | `role.dashboard`<br>`assistance-dashboard.index`<br>`assistance-dashboard.bookings.{details,reschedule-options,reschedule-availability,arrive-and-assign,arrival-order,check-in,confirm,preconsultation,call,defer,cancel,reschedule}` |
| `patient-registration` | `patient-registration.read`<br>`patient-registration.create` | Gate `viewPatientRegistration`<br>Gate `createPatientRegistration` | `patient-registration.{index,store,check-email,check-dni}` |
| `emergency-care` | `emergency-care.read`<br>`emergency-care.create`<br>`emergency-care.update`<br>`emergency-care.delete` | `EmergencyCarePolicy` (`viewAny`, `view`, `create`, `update`, `delete`) | `emergency-care.{index,lookup-patients,store,update,link-patient,destroy}` |
| `assistance-directory` | `assistance-directory.read` | Gate `viewAssistanceDirectory` | `assistance-directory.index`<br>`assistance-directory.doctors.turns` |
| *(Globales autenticadas)* | N/A *(Solo `auth` + `verified`)* | `FacilitySelectionController` + `AssistanceStaff::isAssignedToFacility()` / Ownership (`$request->user()`) | `facility.{selection,selection.store}`<br>`branch.{selection,selection.store}`<br>`switch-role`, `locale.update`<br>`notifications.{index,read,read-all,push.store,push.destroy}`<br>`profile.{edit,update,destroy,photo.store,photo.destroy,check-email,check-dni}`<br>`security.edit`, `user-password.update`, `appearance.edit`, `theme.update` |

### 6.2 Cadena de Middleware y Protección en Frontend (Vue 3 + Inertia v3 + Wayfinder)

**Backend (`routes/web.php`):**
```php
Route::middleware([
    'auth',
    'verified',
    EnsureRoleSelection::class,    // Exige rol activo y selección de sede/sucursal
    EnsureRoleRouteScope::class,   // Exige /dashboard/asistencial/* === activeRole->slug
])
    ->prefix('dashboard/{role}')
    ->group(function () {
        // Cada grupo añade además EnsureModuleAccess::class
        // + Gate::authorize(...) / Policy en controlador y FormRequests
    });
```

**Frontend (Vue 3 + Inertia v3 — sin Pinia; estado compartido vía `usePage()` + props/composables):**
- **Props compartidas (`HandleInertiaRequests::share`):**
  - `auth.activeRole` (`slug: 'asistencial'`), `auth.user.permissions`, `auth.accessibleModules`, `auth.homeUrl` (`/dashboard/asistencial`).
  - `availableFacilities`: centros y sucursales activos filtrados por `AssistanceStaff`.
  - `assistanceNavCounts`: conteos por las 7 etapas del flujo médico.
  - `assistanceSelectedDate`: fecha activa en formato `YYYY-MM-DD` para preservar contexto entre enlaces del sidebar.
- **Rutas tipadas con Wayfinder (sin URLs hardcodeadas):**
  - `@/routes/assistance-dashboard` y `@/routes/assistance-dashboard/bookings`
  - `@/routes/assistance-directory` y `@/routes/assistance-directory/doctors`
  - `@/routes/patient-registration`
  - `@/routes/emergency-care`
  - `@/routes/notifications`

### 6.3 Eventos de Auditoría, Observers y Monitoreo de Seguridad

1. **Auditoría HTTP Global con Redacción de PHI/PII (`AuditLogMiddleware` → `WriteAuditLogJob` → tabla `audit_logs`):**
   - Registra `user_id`, `action`, `target_resource`, `target_id`, `payload` (redactando campos sensibles), `ip_address` y `performed_at`.
   - Toda respuesta `401`, `403` o `429` queda registrada en el canal de seguridad (`Log::channel('security')`).
2. **Auditoría de Dominio de Citas (`AppointmentBookingObserver` + `AppointmentBookingAuditService`):**
   - Registra transiciones de estado, confirmaciones, llegadas, reordenamientos de turno, llamados, rezagos, envíos a preconsulta, reprogramaciones y cancelaciones con motivo, rol (`asistencial`), IP y user-agent.
   - `AssistanceDashboardController::authorizeOrAuditDenied()` invoca `recordDeniedAccess()` cuando un usuario sin `viewAssistanceDashboard` intenta operar una cita.
   - `EnsureModuleAccess::auditDeniedBookingIfPresent()` audita también intentos de acceso a rutas con parámetro `{booking}` cuando el rol activo no posee el módulo.
3. **Trazabilidad de Registro y Emergencias:**
   - `PatientRegistrationService` guarda `created_by_user_id` en `users_profile` y dispara `PatientPasswordSetupNotification`.
   - `EmergencyCareService` gestiona códigos de evento (`event_code`) y vinculación trazable de pacientes `NN` a episodios clínicos.
