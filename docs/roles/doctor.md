# Especificación Técnica y Funcional — Rol: Doctor (`doctor`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Catálogo Clínico OMS CIE-11 (`Icd11Code`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `doctor` (`App\Enums\UserRole::Doctor`)  
**Prefijo de Rutas Protegidas:** `/dashboard/doctor/*`  
**Mapa Visual:** [doctor.excalidraw](file:///c:/wamp64/www/app_salud_laravel_13/docs/roles/doctor.excalidraw)

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Doctor** (`doctor`) representa al profesional médico titular encargado del ciclo completo de atención clínica dentro de MedicalApp. Su alcance operativo cubre la gestión de su agenda diaria y consultorio (`doctor-dashboard`), las videoconsultas con OpenVidu (`telemedicine`), la consulta médica presencial (`medical-consultation`), el manejo integral de la Historia Clínica Electrónica (`medical-records`), la línea de tiempo clínica (`clinical-timeline`), el catálogo de diagnósticos OMS **CIE-11** (`icd11`), la organización de sus horarios y cupos (`appointment-organizer`), la mensajería de seguimiento domiciliario (`home-care`), la atención de eventos de emergencia (`emergency-care`) y la consulta del **Directorio Médico** (`doctor-directory`).

Al igual que el personal de apoyo (`enfermeria` y `asistencial`), y a diferencia de `paciente`:
- **Requiere selección obligatoria de centro de salud y sucursal activa** al iniciar sesión (`/facility-selection` → `/branch-selection`).
- La lista de centros y sucursales disponibles está **estrictamente filtrada** a las sedes activas asignadas al perfil `Doctor` (`Doctor::isAssignedToFacility()` en `FacilitySelectionController`). Si el médico no posee sedes asignadas, la pantalla muestra el estado `missing_doctor_facility_assignment`.

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
El rol posee **acceso clínico amplio con controles estrictos de titularidad (anti-IDOR) y trazabilidad PHI**:

1. **Consultorio Médico y Citas propias:** `DoctorDashboardService` acota las citas mostradas y operadas al perfil `Doctor` del usuario autenticado (salvo cuando el usuario actúa como `superusuario`).
2. **Consulta Médica presencial:** `MedicalConsultationController::index()` valida que el médico asignado en la cita coincida con `$request->user()->id` (`$booking->doctor->user_id === $user->id`); de lo contrario aborta con HTTP `403`.
3. **Telemedicina (Videoconsultas):** `TelemedicineSessionPolicy` permite unirse únicamente a participantes de la sesión (`join`) y restringe la edición de notas clínicas, récipes, órdenes de laboratorio, constancias y cierre/reapertura exclusivamente al médico asignado (`manageClinicalData` → `$session->isAssignedDoctor($user)`).
4. **Historia Clínica Electrónica (HCE):** `MedicalRecordPolicy` habilita acceso a roles no-paciente con los permisos `medical-records.{read,create,update,delete}` (`isNonPatientRole()`). Cada visualización de expediente en `MedicalRecordsController::show()` registra un evento explícito `phi.medical_record_viewed` en `Log::channel('security')`.
5. **Atención Domiciliaria:** `HomeCareConversationPolicy` autoriza únicamente al paciente titular o al médico propietario de la conversación (`$conversation->doctor?->user_id === $user->id`).

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

> **Nota arquitectónica:** Esta especificación cubre el **flujo clínico completo del médico** (`doctor-dashboard`, `telemedicine`, `medical-consultation`, `medical-records`, `clinical-timeline`, `icd11`, `appointment-organizer`, `home-care`, `emergency-care` y `doctor-directory`, además de selección de sede/sucursal, notificaciones y configuración de cuenta).  
> En `database/seeders/data/sidebar_visibility.php`, varios de estos módulos vienen ocultos por defecto según la configuración de visibilidad global del sidebar que administra `superusuario`. Además, migraciones históricas también asignaron módulos secundarios/experimentales al rol `doctor` (p. ej. `staff-attendance`, `staff-shifts`, `nursing-care`, `preconsultation-triage`, `waiting-room`, `digital-queue`, `patient-tracking`, `patient-evolution`, `interactive-anatomy`, `document-scanner`, `health-scanner`, `general-search`), que no forman parte del núcleo clínico principal descrito aquí.

| Módulo / Entidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Condiciones Especiales |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Consultorio Médico (Inicio / Dashboard)** (`doctor-dashboard`) | ✅ | ❌ | ✅ *(Estado de cita y apertura de atención)* | ❌ | ❌ | Ruta `/dashboard/doctor` (fecha fija del día) y `/dashboard/doctor/doctor-dashboard` (con selector de fecha). Solo asigna 4 estados: `confirmed`, `preconsultation`, `in_consultation`, `completed`. Mutaciones con `throttle:60,1`. |
| **Telemedicina / Videoconsulta** (`telemedicine`) | ✅ | ✅ *(Notas, récipes, órdenes, constancias)* | ✅ *(Notas, finalizar / reabrir)* | ✅ *(Eliminar récipes, órdenes, constancias)* | ❌ | Protegido por `TelemedicineSessionPolicy`. `join` exige ser participante; `manageClinicalData` exige ser médico asignado y tener `telemedicine.create`. Usa tokens OpenVidu. |
| **Consulta Médica** (`medical-consultation`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewMedicalConsultation`. Anti-IDOR en controlador: si la cita pertenece a otro médico responde `403`. |
| **Historias Médicas (HCE)** (`medical-records`) | ✅ | ✅ *(HCE, episodios, actividades, referencias)* | ✅ *(HCE y estado de episodios)* | ✅ *(Archivar / eliminar)* | ❌ | `MedicalRecordPolicy` (`isNonPatientRole`). `lookup-patient` con `throttle:lookup`. Log explícito `phi.medical_record_viewed` en canal `security`. |
| **Línea de Tiempo Clínica** (`clinical-timeline`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewClinicalTimeline`. Consulta cronológica de eventos clínicos del paciente. |
| **Diagnósticos OMS CIE-11** (`icd11`) | ✅ | ❌ *(No importa catálogo)* | ❌ | ❌ | ❌ | Gates `viewIcd11` y `useIcd11Suggest` (habilitado también con `medical-records.{create,update}`). `canImport` reservado a `superusuario` y `administrador`. |
| **Organizador de Citas** (`appointment-organizer`) | ✅ | ✅ *(Horarios y cupos)* | ✅ *(Renovar horarios, editar/mover slots)* | ✅ *(Eliminar horarios y cupos)* | ❌ | Autorizado mediante policy sobre `AppointmentSchedule` (`viewAny`, `update`, `delete`). Incluye consulta de consultorios disponibles (`availableConsultingRooms`). |
| **Atención Domiciliaria (Chat)** (`home-care`) | ✅ | ✅ *(Mensajes en chat activo)* | ❌ | ❌ | ❌ | Gate `viewHomeCare` + `HomeCareConversationPolicy`. Solo visible y operable sobre conversaciones del médico asignado. |
| **Atención de Emergencia** (`emergency-care`) | ✅ | ✅ | ✅ *(Editar y vincular paciente NN)* | ✅ *(Archivar / eliminar)* | ❌ | Protegido por `EmergencyCarePolicy`. Rutas con `throttle:admin`; `lookup-patients` con `throttle:lookup`. |
| **Directorio Médico** (`doctor-directory`) | ✅ | ❌ | ❌ | ❌ | ❌ | Gate `viewDoctorDirectory`. Enlace fijo debajo de `Inicio` en sidebar exclusivo para `isDoctorRole` cuando el módulo está visible. |
| **Selección de Sede y Sucursal** (`facility.selection`, `branch.selection`) | ✅ | ✅ *(Guardar selección)* | ✅ *(Cambiar sucursal)* | ❌ | ❌ | Filtrado estrictamente por `Doctor::isAssignedToFacility()`. |
| **Notificaciones y Web Push** (`notifications.*`) | ✅ | ✅ *(Suscripción Push)* | ✅ *(Marcar leída / todas)* | ✅ *(Revocar suscripción Push)* | ❌ | Exclusivamente sobre notificaciones propias (`throttle:60,1`). |
| **Perfil, Seguridad (2FA / Passkeys) y Apariencia** (`settings/*`) | ✅ | ✅ *(Foto / Passkeys / 2FA)* | ✅ | ✅ *(Eliminar foto / cuenta propia)* | ❌ | `security.edit` exige `RequirePassword`. Cambio de clave con `throttle:6/min`. |
| **Roles, Permisos y Módulos** (`roles`, `permissions`, `modules`) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro en código:** `SUPERUSER_ONLY_MODULES` en `EnsureModuleAccess` (`403`). |
| **Módulos Placeholder HIS** | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro en código:** `PlaceholderModuleController::MODULES` exclusivo de `superusuario` (`403`). |
| **Administración, Auditoría, Parámetros y Promociones** (`users`, `audit-logs`, `system-parameters`, `health-centers`, `patient-promotions`) | ❌ | ❌ | ❌ | ❌ | ❌ | Fuera del alcance clínico del rol `doctor`. |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Inicio de Sesión, Selección de Rol y Sede / Sucursal Asignada
1. El médico se autentica en `/login` (Fortify) o recupera su acceso vía `/forgot-password` (OTP con rate limiting).
2. Si tiene múltiples roles, `EnsureRoleSelection` lo lleva a `/role-selection` para activar `doctor`.
3. `FacilitySelectionController::index()` carga únicamente los centros y sucursales activos donde el `Doctor` está asignado (`healthCenters()` y `ambulatories()`).
4. Si existe una única combinación válida, fija la sede automáticamente; si no tiene ninguna sede asignada, informa `missing_doctor_facility_assignment`.
5. Al confirmar (`POST /facility-selection` o `POST /branch-selection`), redirige a `/dashboard/doctor`.

### Flujo 2: Consultorio Médico (`/dashboard/doctor` y `/dashboard/doctor/doctor-dashboard`)
1. `DashboardController` renderiza `resources/js/pages/doctor/Dashboard.vue` (que monta `DoctorLayeredWorkspace.vue` con `allow-date-picker="false"` para el día actual), mientras que `DoctorDashboardController::index()` renderiza `doctor_dashboard/Index` permitiendo navegar por fecha.
2. Muestra KPIs del día (`todayTotal`, `inPersonToday`, `videoToday`, `inConsultationCount`, `readyForConsultationCount`, `pendingManagementCount`, `pendingConfirmationCount`, `preconsultationCount`, `completedToday`).
3. Organiza las citas en 3 pestañas: **En Consulta** (`consultationBookings`), **Gestión** (`managementBookings`) e **Historial** (`historyBookings`), con filtros por modalidad, estado, búsqueda y vista **Cuadrícula / Lista**.
4. Acciones operativas (`throttle:60,1`):
   - **Actualizar estado:** `POST .../bookings/{booking}/status` (`confirmed`, `preconsultation`, `in_consultation`, `completed`) con notas opcionales.
   - **Abrir consulta presencial:** `POST .../bookings/{booking}/open-consultation` → redirige a `medical-consultation.index?booking={id}`.
   - **Abrir sala de videoconsulta:** `POST .../bookings/{booking}/open-video` → redirige a `telemedicine.index?session={id}`.
   - **Ver detalle y auditoría:** `GET .../bookings/{booking}/details` en `BookingDetailSheet`.

### Flujo 3: Telemedicina / Videoconsulta (`/dashboard/doctor/telemedicine`)
1. Lista las sesiones accesibles del médico (`TelemedicineService::listAccessibleSessions()`).
2. Al unirse (`POST .../telemedicine/{telemedicineSession}/token`), `OpenViduService` emite el token de conexión con rol `doctor` y promueve la sesión de `scheduled` a `active`.
3. Durante la sesión (solo si `TelemedicineSessionPolicy::manageClinicalData` autoriza):
   - Guarda notas clínicas (`PATCH .../notes`).
   - Emite o elimina récipes/prescripciones (`POST/DELETE .../prescriptions`).
   - Emite o elimina órdenes de laboratorio (`POST/DELETE .../lab-orders`).
   - Emite o elimina constancias médicas (`POST/DELETE .../certificates`).
   - Finaliza (`POST .../end`) o reabre (`POST .../reopen`) la videoconsulta asignada.

### Flujo 4: Consulta Médica Presencial (`/dashboard/doctor/medical-consultation`)
1. El médico accede desde el Consultorio o vía enlace con `?booking={id}`.
2. `MedicalConsultationController::index()` carga paciente, documento, edad calculada, género, especialidad, modalidad, motivo, fecha/hora y consultorio asignado.
3. Si la cita no pertenece al médico autenticado (y no actúa como `superusuario`), aborta con HTTP `403`.

### Flujo 5: Historias Médicas (HCE), Línea de Tiempo y CIE-11
1. En `/dashboard/doctor/medical-records`, el médico busca pacientes (`GET .../lookup-patient` con `throttle:lookup`), crea historias con `MRN` único (`POST .../medical-records`), consulta expedientes (`GET .../{medicalRecord}` auditado en `security`), edita (`PATCH`) o archiva/elimina (`DELETE`).
2. Dentro del expediente registra episodios clínicos (`POST .../episodes`), actualiza su estado (`PATCH .../episodes/{episode}/status`), agrega actividades y notas SOAP (`POST .../activities`) y emite referencias a especialistas (`POST .../episodes/{episode}/specialist-referral`).
3. Complementa el diagnóstico con `/dashboard/doctor/clinical-timeline` y con el catálogo OMS **CIE-11** (`/dashboard/doctor/icd11`, detalle `GET .../icd11/{code}` y autocompletado `GET .../icd11/suggest`).

### Flujo 6: Organizador de Citas y Cupos (`/dashboard/doctor/appointment-organizer`)
1. Permite visualizar la agenda en 8 vistas (`daily`, `weekly`, `biweekly`, `monthly`, `bimonthly`, `quarterly`, `semiannual`, `annual`) y consultar consultorios libres (`GET .../available-consulting-rooms`).
2. Crea (`POST .../schedules`), consulta renovables (`GET .../schedules/renewable`), renueva (`PATCH .../schedules/{schedule}/renew`) y elimina (`DELETE .../schedules/{schedule}`) horarios de atención.
3. Administra cupos individuales (`POST .../slots`, `PATCH .../slots/{slot}`, `DELETE .../slots/{slot}`) por modalidad, visibilidad y sede.

### Flujo 7: Atención Domiciliaria y Emergencias
1. **Atención Domiciliaria (`/dashboard/doctor/home-care`):** lista los episodios domiciliarios del médico, abre conversaciones asignadas (`GET .../conversations/{conversation}`) y envía mensajes de seguimiento (`POST .../conversations/{conversation}/messages`).
2. **Atención de Emergencia (`/dashboard/doctor/emergency-care`):** lista y filtra emergencias (triaje, estado, tipo, casos `NN`), busca pacientes existentes (`lookup-patients`), registra eventos identificados o `NN`, actualiza evaluación/triaje, vincula pacientes a casos `NN` (creando el episodio clínico asociado) y archiva/elimina registros.

### Flujo 8: Directorio Médico, Notificaciones y Cuenta
1. En `/dashboard/doctor/doctor-directory`, navega la jerarquía Centro → Sucursal → Especialidad → Médicos, filtrando por disponibilidad, turno, modalidad y calificación.
2. Administra notificaciones propias (`notifications.*`), suscripciones Web Push, perfil/foto (`settings/profile`), seguridad 2FA/Passkeys (`settings/security`), apariencia/tema (`settings/appearance`), idioma (`PATCH /locale`) y cambio de rol activo (`POST /switch-role`).

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral (`resources/js/config/sidebarMenus.ts` → `buildDefaultHisSidebarGroups()`)
El rol `doctor` utiliza el constructor estándar HIS con personalización específica:

- **Grupo raíz (`home`):**
  - `Inicio` → `/dashboard/doctor` (`id: sidebar-home-link`, siempre visible).
  - `Directorio Médico` → `/dashboard/doctor/doctor-directory` (`id: doctor-directory-link`, enlace fijo exclusivo cuando `isDoctorRole` y `doctor-directory` está visible).
- **Grupo `Plataforma`:** secciones colapsables según módulos visibles del rol activo y `sidebar_item_visibilities` (`Dashboard`, `Admisión y Recepción`, `Área Clínica (Asistencial)`, `Configuración y Seguridad`, y excepción `staff-attendance` en `EXPERIMENTALES`).
- **Pie de Sidebar (`NavUser`):** selector de cambio de rol (`POST /switch-role` si `hasMultipleRoles === true`), Perfil, Seguridad, Apariencia y Cerrar sesión.
- **Navegación Inferior Móvil (`resources/js/config/mobileBottomNav.ts`):** prioridad configurada para `doctor` (máx. 3 atajos visibles): `medical-consultation`, `medical-records`, `appointment-organizer`, `patient-tracking`, `emergency-care`, `telemedicine`, `general-search`.

### 4.2 Acciones Rápidas y Botones en Pantalla

| Vista / Componente | Botón / Acción | Estado y Condición de Habilitación |
| :--- | :--- | :--- |
| **Consultorio Médico (`DoctorLayeredWorkspace.vue`)** | Pestañas `En Consulta`, `Gestión`, `Historial` y vista `Cuadrícula / Lista` | Siempre habilitadas; filtran localmente por modalidad, estado y búsqueda. |
| **Consultorio Médico** | `Actualizar Estado`, `Abrir Consulta`, `Abrir Videoconsulta`, `Ver Detalle / Auditoría` | Protegidos por `viewDoctorDashboard` y `throttle:60,1`. `Abrir Consulta` / `Abrir Videoconsulta` dependen de `accessibleModules` (`medical-consultation` / `telemedicine`). |
| **Telemedicina (`telemedicine/Index.vue`)** | `Unirse a Video`, `Guardar Notas`, `Agregar / Eliminar Récipe, Orden o Constancia`, `Finalizar / Reabrir` | Mutaciones clínicas restringidas al médico asignado (`manageClinicalData`). |
| **Historias Médicas (`medical_records/*`)** | `Nueva Historia`, `Buscar Paciente`, `Crear Episodio`, `Registrar Actividad SOAP`, `Referir a Especialista`, `Archivar` | Condicionados a `MedicalRecordPolicy` y permisos `medical-records.*`. |
| **CIE-11 (`icd11/Index.vue`)** | `Buscar`, `Filtrar por Capítulo / Frecuentes`, `Ver Detalle` | `Importar catálogo` permanece **oculto / bloqueado** (`canImport = false` para `doctor`). |
| **Organizador de Citas** | `Nuevo Horario`, `Renovar`, `Eliminar Horario`, `Crear / Mover / Eliminar Slot` | Protegidos por policy de `AppointmentSchedule`. |
| **Atención de Emergencia** | `Nueva Emergencia`, `Editar`, `Vincular Paciente NN`, `Archivar` | Condicionados a `EmergencyCarePolicy` (`emergency-care.*`). |
| **Controles exclusivos ocultos** | `Importar CIE-11`, `Edición de visibilidad de Sidebar`, `Preview de Roles`, módulos `SUPERUSER_ONLY_MODULES` y placeholders HIS | **Nunca renderizados** para el rol `doctor`. |

### 4.3 Dashboards y Componentes Principales
1. **Consultorio Médico (`DoctorLayeredWorkspace.vue` y `DoctorLayeredPatientCard.vue`):** workspace por capas reutilizado entre `/dashboard/doctor` (jornada fija) y `/dashboard/doctor/doctor-dashboard` (con navegación por fecha).
2. **Detalle de Cita (`BookingDetailSheet.vue`):** panel lateral compartido con pestañas de detalles y auditoría consultando `doctor-dashboard.bookings.details`.
3. **Módulos clínicos:** `telemedicine/Index.vue`, `medical_consultation/Index.vue`, `medical_records/{Index,Show}.vue`, `icd11/Index.vue`, `appointment_organizer/Index.vue`, `home_care/Conversation.vue`, `emergency_care/Index.vue` y `doctor_directory/Index.vue`.

---

## 5. Restricciones Críticas y Reglas de Negocio (Lo que NO puede hacer)

1. **Prohibición de escalada por URL (`EnsureRoleRouteScope`):** Mientras actúe como `doctor`, no puede acceder a `/dashboard/asistencial/*`, `/dashboard/enfermeria/*`, `/dashboard/administrador/*`, `/dashboard/superusuario/*` ni `/dashboard/paciente/*` (`403`).
2. **Aislamiento por rol activo (`EnsureModuleAccess`):** Si un usuario posee varios roles, solo aplican los módulos y permisos del rol activo `doctor`.
3. **Bloqueo duro de administración de sistema y placeholders HIS:** `roles`, `permissions`, `modules` (`SUPERUSER_ONLY_MODULES`) y todos los módulos en `PlaceholderModuleController::MODULES` devuelven `403`.
4. **Alcance estricto por sedes asignadas:** `FacilitySelectionController` no permite operar en centros o sucursales fuera de la asignación del `Doctor`.
5. **Anti-IDOR en atención clínica:**
   - No puede abrir una consulta médica (`medical-consultation`) de una cita asignada a otro médico (`403`).
   - No puede unirse, redactar notas, emitir récipes/órdenes/constancias ni cerrar/reabrir una sesión de telemedicina ajena (`TelemedicineSessionPolicy`).
   - No puede leer ni responder conversaciones domiciliarias de otros médicos (`HomeCareConversationPolicy`).
6. **Estados acotados en Dashboard Doctores:** `DoctorDashboardService` solo permite asignar directamente `confirmed`, `preconsultation`, `in_consultation` y `completed` (la cancelación/reprogramación operativa pertenece al flujo de `asistencial` o `paciente`).
7. **Sin importación del catálogo CIE-11:** `Icd11Controller` restringe `canImport` a `superusuario` y `administrador`.
8. **Sin acceso a administración global:** No administra usuarios, roles, permisos, módulos, centros de salud, auditoría global, parámetros del sistema ni promociones.

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Permisos, Módulos, Gates y Policies Reales

| Módulo (`modules.name`) | Slug(s) de Permiso | Gate / Policy Asociada | Rutas Nombradas (Wayfinder) |
| :--- | :--- | :--- | :--- |
| `doctor-dashboard` | `doctor-dashboard.read` | Gate `viewDoctorDashboard` | `role.dashboard`, `doctor-dashboard.index`<br>`doctor-dashboard.bookings.{details,status,open-video,open-consultation}` |
| `telemedicine` | `telemedicine.read`<br>`telemedicine.create` | `TelemedicineSessionPolicy` (`viewAny`, `join`, `manageClinicalData`) | `telemedicine.{index,token,notes.update,end,reopen}`<br>`telemedicine.{prescriptions,lab-orders,certificates}.{store,destroy}` |
| `medical-consultation` | `medical-consultation.read` | Gate `viewMedicalConsultation` + titularidad en controlador | `medical-consultation.index` |
| `medical-records` | `medical-records.{read,create,update,delete}` | `MedicalRecordPolicy` (`isNonPatientRole`) | `medical-records.{index,lookup-patient,store,show,update,destroy}`<br>`medical-records.episodes.{store,status,specialist-referral}`<br>`medical-records.activities.store` |
| `clinical-timeline` | `clinical-timeline.read` | Gate `viewClinicalTimeline` | `clinical-timeline.index` |
| `icd11` | `icd11.read` | Gate `viewIcd11`, Gate `useIcd11Suggest` | `icd11.{index,suggest,show}` *(sin `icd11.import`)* |
| `appointment-organizer` | `appointment-organizer.{read,create,update,delete}` | Policy de `AppointmentSchedule` | `appointment-organizer.{index,available-consulting-rooms}`<br>`appointment-organizer.schedules.{renewable,store,renew,destroy}`<br>`appointment-organizer.slots.{store,update,destroy}` |
| `home-care` | `home-care.read` | Gate `viewHomeCare` + `HomeCareConversationPolicy` | `home-care.index`, `home-care.conversations.{show,messages.store}` |
| `emergency-care` | `emergency-care.{read,create,update,delete}` | `EmergencyCarePolicy` | `emergency-care.{index,lookup-patients,store,update,link-patient,destroy}` |
| `doctor-directory` | `doctor-directory.read` | Gate `viewDoctorDirectory` | `doctor-directory.index` |
| *(Globales autenticadas)* | N/A *(Solo `auth` + `verified`)* | `FacilitySelectionController` + `Doctor::isAssignedToFacility()` / Ownership (`$request->user()`) | `facility.{selection,selection.store}`, `branch.{selection,selection.store}`<br>`switch-role`, `locale.update`<br>`notifications.{index,read,read-all,push.store,push.destroy}`<br>`profile.{edit,update,destroy,photo.store,photo.destroy,check-email,check-dni}`<br>`security.edit`, `user-password.update`, `appearance.edit`, `theme.update` |

### 6.2 Cadena de Middleware y Protección en Frontend (Vue 3 + Inertia v3 + Wayfinder)

**Backend (`routes/web.php`):**
```php
Route::middleware([
    'auth',
    'verified',
    EnsureRoleSelection::class,    // Exige rol activo y selección de sede/sucursal
    EnsureRoleRouteScope::class,   // Exige /dashboard/doctor/* === activeRole->slug
])
    ->prefix('dashboard/{role}')
    ->group(function () {
        // Cada grupo añade además EnsureModuleAccess::class
        // + Gate::authorize(...) / Policy en controlador y FormRequests
    });
```

**Frontend (Vue 3 + Inertia v3 — sin Pinia; estado compartido vía `usePage()` + composables):**
- **Props compartidas (`HandleInertiaRequests::share`):**
  - `auth.activeRole` (`slug: 'doctor'`), `auth.user.permissions`, `auth.accessibleModules`, `auth.homeUrl` (`/dashboard/doctor`).
  - `availableFacilities`: centros y sucursales activos asignados al `Doctor`.
- **Rutas tipadas con Wayfinder (sin URLs hardcodeadas):**
  - `@/routes/doctor-dashboard/bookings`
  - `@/routes/telemedicine`
  - `@/routes/medical-records`
  - `@/routes/appointment-organizer`
  - `@/routes/home-care`
  - `@/routes/emergency-care`
  - `@/routes/doctor-directory`
  - `@/routes/icd11`
  - `@/routes/notifications`

### 6.3 Eventos de Auditoría, Observers y Monitoreo de Seguridad

1. **Auditoría HTTP Global con Redacción de PHI/PII (`AuditLogMiddleware` → `WriteAuditLogJob` → tabla `audit_logs`):**
   - Registra `user_id`, `action`, `target_resource`, `target_id`, `payload` redactado, `ip_address` y `performed_at`.
   - Toda respuesta `401`, `403` o `429` queda registrada en `Log::channel('security')`.
2. **Auditoría de Dominio de Citas (`AppointmentBookingObserver` + `AppointmentBookingAuditService`):**
   - Registra cambios de estado, aperturas de consulta/videoconsulta e intentos denegados (`DoctorDashboardController::authorizeOrAuditDenied()` → `recordDeniedAccess()`).
3. **Auditoría Explícita de Acceso a Historia Clínica (PHI):**
   - `MedicalRecordsController::show()` registra `phi.medical_record_viewed` en `Log::channel('security')` con `actor_id`, `actor_role`, `medical_record_id`, `patient_user_id` e `ip`.
