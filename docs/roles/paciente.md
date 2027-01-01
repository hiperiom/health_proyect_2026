# Especificación Técnica y Funcional — Rol: Paciente (`paciente`)

**Sistema:** MedicalApp (HIS / EHR — `app_salud_laravel_13`)  
**Stack Arquitectónico Real:** Laravel 13 (PHP 8.3) · Inertia.js v3 · Vue 3 + TypeScript · Laravel Wayfinder (`@/routes`, `@/actions`) · Laravel Fortify (2FA / Passkeys) · Control de Acceso Dinámico por Rol Activo (`roles_modules` + `roles_modules_permissions`) · Catálogo Clínico OMS CIE-11 (`Icd11Code`) · Bootstrap 5.3.8 + CSS nativo (`clinic-ui`)  
**Slug de Rol:** `paciente` (`App\Enums\UserRole::Paciente`)  
**Prefijo de Rutas Protegidas:** `/dashboard/paciente/*`

---

## 1. Resumen del Rol y Alcance

### 1.1 Descripción Operativa
El rol **Paciente** (`paciente`) representa al usuario final titular del portal de autogestión clínica y administrativa dentro del Sistema de Historias Médicas. Su propósito operativo es permitir que el paciente (y, cuando corresponde, su grupo familiar autorizado) consulte la red de centros de salud y médicos disponibles, agende, reprograme o cancele sus citas médicas (presenciales, videoconsultas y órdenes de laboratorio), gestione su repositorio personal de informes médicos en formato PDF, reciba notificaciones en tiempo real (in-app y Web Push) y mantenga comunicación en episodios de atención domiciliaria o videoconsultas activadas por el personal médico.

A diferencia de los roles asistenciales y administrativos (`doctor`, `enfermeria`, `asistencial`, `administrador`), el rol `paciente`:
- **No selecciona centro de salud ni sucursal fija al iniciar sesión** (`RoleRedirectResolver::ROLES_SKIPPING_FACILITY_SELECTION = ['paciente']`), ya que puede explorar y agendar en cualquier centro/sucursal activa de la red.
- **Requiere completado obligatorio de perfil clínico-demográfico** (`needsPatientProfileCompletion()`) antes de operar en el portal si su cuenta proviene de autorregistro (`EnsureRoleSelection` redirige a `/patient-profile/complete` y bloquea mutaciones con HTTP `403`).

### 1.2 Nivel de Acceso a Datos Sensibles (PHI / PII)
El alcance de visibilidad de datos es **estrictamente individual y de titularidad verificada (anti-IDOR)**:

1. **Datos propios (Titular):** Acceso completo a sus citas, notificaciones, documentos PDF personales (`patient_documents.patient_user_id === $user->id`), perfil demográfico (`users_profile`) y conversaciones de atención domiciliaria donde sea el paciente asignado (`home_care_conversations.patient_user_id === $user->id`).
2. **Datos de beneficiarios familiares autorizados (Alcance Delegado):** Puede listar, agendar, reprogramar y cancelar citas, así como adjuntar o liberar documentos en el flujo de nueva cita, únicamente para familiares vinculados mediante `patient_relatives` que cumplan una de estas dos condiciones verificadas por `PatientRelativeService::canManageBeneficiary()`:
   - **Menor dependiente (`minor_dependent`):** Hijo(a) menor de 18 años registrado por el titular (delegación activa automática, cuenta marcada con `is_dependent_account = true`).
   - **Adulto con gestión delegada activa (`delegated_adult`):** Familiar mayor de edad (`padre`, `madre` o `hijo`) con `delegation_status = 'active'`, motivo justificado (`RelativeDelegationReason`), declaración jurada aceptada (con sello de fecha e IP) y documento de respaldo opcional.
3. **Aislamiento clínico estricto:** El paciente **no tiene acceso directo a la Historia Clínica Electrónica interna (`medical-records`), ni a notas de evolución, ni a fichas de triaje, ni a expedientes de otros pacientes**, ni siquiera a familiares vinculados bajo modo `linked_only` (solo vínculo sin delegación activa).

---

## 2. Matriz de Módulos y Permisos (CRUD Granular)

> **Nota arquitectónica:** Por defecto (migraciones `2026_12_11_014339_enforce_patient_role_dashboard_only` y `2026_12_21_002845_enable_doctor_directory_for_patient_and_rename`), el rol `paciente` tiene habilitados únicamente los módulos **`patient-dashboard`**, **`new-appointment`** y **`doctor-directory`** (más sus rutas globales de perfil/seguridad y notificaciones). Cualquier otro módulo del sistema requiere asignación explícita por un `superusuario` en `/roles`, pero varios módulos clínicos y administrativos poseen **bloqueos duros en código** (Policies / Middleware) que impiden el acceso al rol `paciente` incluso si fuesen asignados en base de datos.

| Módulo / Entidad | Ver (Read) | Crear (Create) | Editar (Update) | Eliminar / Anular (Delete) | Exportar / Imprimir | Condiciones Especiales |
| :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| **Dashboard Pacientes** (`patient-dashboard`) | ✅ | ❌ | ❌ | ❌ | ❌ | Ruta raíz `/dashboard/paciente` y `/dashboard/paciente/patient-dashboard`. Muestra solo citas propias y de beneficiarios autorizados, promociones vigentes y conteos en vivo. |
| **Agenda / Agendar Nueva Cita** (`new-appointment`) | ✅ | ✅ | ❌ | ❌ | ❌ | Requiere `new-appointment.read` y `new-appointment.create`. Solo cupos públicos (`visibility = public`, `slot_type = attention`), días laborables (`non_working_days`), máximo **1 cita activa por especialidad** por beneficiario, y sin penalización vigente por `no_show`. |
| **Gestión de Citas Activas (Reprogramar / Cancelar)** (`patient-dashboard.appointments.*`) | ✅ | ❌ | ✅ *(Solo reprogramar)* | ✅ *(Solo cancelar)* | ❌ | Verificado por `canManageBeneficiary()`. Solo permitido si el estado es `pending_confirmation` o `confirmed` **y** faltan **≥ 24 horas antes de las 00:00 del día de la consulta**. Turno reasignado automáticamente por orden de llegada. |
| **Directorio Médico** (`doctor-directory`) | ✅ | ❌ | ❌ | ❌ | ❌ | Requiere `doctor-directory.read`. Vista filtrada en modo paciente (`availability = available` forzado). Auto-salta niveles jerárquicos (Centro → Sucursal → Especialidad) cuando solo existe 1 opción activa. |
| **Mis Documentos Clínicos (PDF)** (`patient-dashboard.documents.*`) | ✅ | ✅ | ✅ *(Solo metadatos)* | ✅ | ✅ *(Vista previa inline / Descarga PDF)* | Protegido por `PatientDocumentPolicy` (`patient_user_id === $user->id`). Solo PDF (máx. **5 MB** por archivo en carga directa; cuota total configurable vía `SystemParameter`). Headers seguros `nosniff` y `private, no-store`. Permite eliminación masiva de archivos antiguos desde `new-appointment` para liberar cuota. |
| **Familiares y Árbol Familiar** (`patient-dashboard.relatives.*`, `family-tree`) | ✅ | ✅ | ✅ *(Activar / revocar delegación)* | ✅ *(Desvincular)* | ✅ *(Ver respaldo PDF inline)* | Protegido por `PatientRelativePolicy` (`user_id === $user->id`). Solo `padre` (único), `madre` (único) e `hijo` (múltiples). Desvincular borra el vínculo familiar conservando la cuenta/historial del usuario. |
| **Atención Domiciliaria (Chat Paciente)** (`patient-dashboard.home-care.*`) | ✅ | ✅ *(Solo mensajes en chat activo)* | ❌ | ❌ | ❌ | Protegido por `HomeCareConversationPolicy`. Solo visible en sidebar cuando `activeHomeCareCount > 0`. El paciente **no puede crear ni cerrar episodios**; solo escribe mensajes si `status === 'active'`. |
| **Telemedicina / Videoconsulta** (`telemedicine.guest.*` / `telemedicine`) | ⚠️ *(Condicional)* | ❌ | ❌ | ❌ | ❌ | Acceso público/invitado mediante `invite_token` criptográfico (48 chars) en `/telemedicine/join/{inviteToken}` mientras la sesión no haya expirado ni cerrado (`410`/`409`). Si el módulo `telemedicine` se habilita al rol, solo puede ver/unirse a sus sesiones (`TelemedicineSessionPolicy::join`), **nunca** editar notas, récipes, órdenes ni certificados (`manageClinicalData = false`). |
| **Notificaciones y Web Push** (`notifications.*`) | ✅ | ✅ *(Suscripción Push)* | ✅ *(Marcar leída / todas)* | ✅ *(Revocar suscripción Push)* | ❌ | Exclusivamente sobre notificaciones propias (`$user->notifications()`). Throttling de `60 req/min`. |
| **Perfil, Seguridad (2FA / Passkeys) y Apariencia** (`settings/*`) | ✅ | ✅ *(Foto / Passkeys / 2FA)* | ✅ | ✅ *(Eliminar foto / cuenta propia)* | ❌ | Reglas de contraseña robusta (mín. 10–12 chars). `security.edit` exige `RequirePassword`. Cambio de contraseña con throttle `6/min`. |
| **Triaje Preconsulta / Signos Vitales** (`preconsultation-triage`) | ❌ | ❌ | ❌ | ❌ | ❌ | Módulo clínico no asignado al rol `paciente` (bloqueado por `EnsureModuleAccess` → `403`). |
| **Historias Médicas (HCE) y Episodios** (`medical-records`) | ❌ | ❌ | ❌ | ❌ | ❌ | **Bloqueo duro en código:** `MedicalRecordPolicy::isNonPatientRole()` deniega todas las acciones a `paciente` aunque el módulo sea asignado manualmente. |
| **Evolución Médica y Línea de Tiempo Clínica** (`patient-evolution`, `clinical-timeline`, `medical-consultation`) | ❌ | ❌ | ❌ | ❌ | ❌ | Módulos exclusivos de personal asistencial/clínico; bloqueados por `EnsureModuleAccess` y Gates (`403`). |
| **Diagnósticos (Catálogo OMS CIE-11)** (`icd11`) | ❌ | ❌ | ❌ | ❌ | ❌ | Bloqueado por `EnsureModuleAccess` y Gate `viewIcd11` / `useIcd11Suggest`. |
| **Recetas / Prescripciones, Órdenes de Lab/Imagen y Constancias** *(Emitidas en consulta/telemedicina)* | ⚠️ *(Solo lectura en sesión asignada)* | ❌ | ❌ | ❌ | ❌ | El paciente no puede crear, editar ni anular prescripciones, órdenes ni constancias médicas (`TelemedicineSessionPolicy::manageClinicalData` restringido al médico asignado). |
| **Atención de Emergencia / Control de Enfermería / Sala de Espera / Turnero** (`emergency-care`, `nursing-care`, `waiting-room`, `digital-queue`) | ❌ | ❌ | ❌ | ❌ | ❌ | Bloqueados por `EnsureModuleAccess` (`403`). |
| **Facturación / Caja / Seguros / Honorarios / Finanzas** *(Módulos stub HIS)* | ❌ | ❌ | ❌ | ❌ | ❌ | Reservados exclusivamente a `superusuario` mientras sean placeholders (`EnsureModuleAccess` → `403`). |
| **Reportes y Auditoría** (`audit-logs`, reportes HIS) | ❌ | ❌ | ❌ | ❌ | ❌ | Bloqueados por `EnsureModuleAccess` y `AuditLogPolicy` (`403`). |
| **Configuración, Usuarios, Roles, Permisos, Módulos y Sedes** (`users`, `roles`, `permissions`, `modules`, `health-centers`, `system-parameters`, `non-working-days`, `patient-promotions`) | ❌ | ❌ | ❌ | ❌ | ❌ | `roles`, `permissions` y `modules` tienen bloqueo duro `SUPERUSER_ONLY_MODULES` en `EnsureModuleAccess`; el resto bloqueado por falta de asignación al rol. |

---

## 3. Flujos de Trabajo Principales (Casos de Uso)

### Flujo 1: Inicio de Sesión, Enrutamiento por Rol y Onboarding Obligatorio
1. El paciente se autentica en `/login` (Fortify) o recupera acceso en `/forgot-password` mediante código OTP con rate limiting (`password-recovery-send`, `verify`, `reset`).
2. Si el usuario posee múltiples roles, `EnsureRoleSelection` lo dirige a `/role-selection` para seleccionar su rol activo (`paciente`).
3. `RoleRedirectResolver::redirectAfterLogin()` omite la selección de centro/sucursal para el rol `paciente`.
4. Si `needsPatientProfileCompletion()` es verdadero (cuenta nueva incompleta), el usuario pasa por `/register/welcome` y es redirigido obligatoriamente a `/patient-profile/complete` (`CompletePatientProfile.vue`), donde registra nombres, apellidos, nacionalidad, DNI, fecha de nacimiento, género, teléfonos, estado, municipio y dirección.
5. Al guardar (`POST /patient-profile/complete`), se actualiza `users_profile`, se desactiva `requires_profile_completion` y se redirige a `/dashboard/paciente`.

### Flujo 2: Exploración de Red y Agendamiento de Nueva Cita (Titular o Familiar)
1. Desde **Dashboard Pacientes** (banner *«¿Qué cita necesitas hoy?»*) o desde el menú lateral (**Agendar Cita** / **Directorio Médico**), el paciente elige una modalidad (`Presencial`, `Videoconsulta` o `Laboratorio`).
2. Si el titular administra al menos un familiar elegible (`eligibleBeneficiaries.length > 1`), se abre el modal **«¿Para quién es esta cita?»** para elegir entre el titular o un beneficiario autorizado.
3. En `/dashboard/paciente/new-appointment` (`NewAppointmentController::index`):
   - Selecciona Centro de Salud → Sucursal (`Ambulatory`) → Especialidad Médica → Médico disponible.
   - El sistema consulta disponibilidad real vía `GET /dashboard/paciente/new-appointment/availability` excluyendo días no laborables (`non_working_days`), cupos privados/bloqueados y consultorios inactivos.
   - Verifica en tiempo real si el beneficiario tiene penalización activa por inasistencias (`bookingPenalty`) o ya posee una cita activa en esa misma especialidad (`activeSpecialtyBookings`).
   - Selecciona fecha y turno, indica motivo de consulta (catálogo curado por especialidad o texto libre sanitizado) y opcionalmente adjunta exámenes/informes PDF nuevos o reutiliza documentos existentes de **Mis Documentos**.
   - Si la cuota de almacenamiento está llena, puede invocar `DELETE /dashboard/paciente/new-appointment/documents/free-space` desde el asistente para eliminar documentos antiguos y liberar espacio sin perder el formulario.
4. Al confirmar (`POST /dashboard/paciente/new-appointment`), `AppointmentBookingRegistrationService::registerBooking()` ejecuta bloqueo pesimista (`lockForUpdate()`), asigna número de turno (`queue_number`), crea la cita en estado `confirmed` (si `autoConfirmAppointments` está activo) o `pending_confirmation`, dispara `AppointmentLifecycleService::recordInitialCreation()` y redirige a `/dashboard/paciente` con confirmación toast y código de cita.

### Flujo 3: Gestión de Citas Activas (Reprogramación y Cancelación)
1. En **Tus Citas Activas**, cada tarjeta (`PatientAppointmentCard`) muestra modalidad, código, estado en vivo, beneficiario (si aplica), médico, sede/consultorio, fecha/turno, documentos adjuntos y alertas de preparación (ej. ayuno en laboratorio).
2. **Reprogramar:** Al hacer clic en **Reprogramar**, se abre un panel lateral (`Sheet`) que consulta `GET /dashboard/paciente/patient-dashboard/appointments/{booking}/reschedule-options` con los días futuros que poseen cupos libres para ese médico y modalidad. Al confirmar (`POST .../reschedule`), `AppointmentLifecycleService::rescheduleBooking()` valida la ventana `≥ 24h`, libera el cupo anterior, asigna nuevo turno por orden de llegada y registra auditoría + notificación.
3. **Cancelar:** Al hacer clic en **Cancelar**, se solicita confirmación y motivo en diálogo modal (`POST .../cancel`). `AppointmentLifecycleService::cancelBooking()` valida la ventana `≥ 24h`, transiciona la cita a `cancelled`, libera el cupo y registra trazabilidad completa.
4. **Cierre y Evaluación:** Cuando el médico o el área asistencial marca la cita como `completed`, esta pasa a la vista **Consultas Finalizadas**, donde el paciente puede calificar la atención de 1 a 5 estrellas y redactar una opinión.

### Flujo 4: Repositorio Personal «Mis Documentos» (PDF)
1. El paciente ingresa a `/dashboard/paciente/patient-dashboard/documents` (`PatientDocumentsController::index`).
2. Visualiza barra de cuota de almacenamiento (`bg-success` / `bg-warning` ≥ 80% / `bg-danger` ≥ 100%), métricas (total, carga directa vs. adjuntos en citas) y filtros por texto, origen y orden cronológico.
3. Puede subir nuevos informes PDF (hasta 5 MB, `POST .../documents`), editar descripción y fecha (`PATCH .../documents/{document}`), previsualizar inline (`GET .../preview`), descargar (`GET .../download`) o eliminar archivos (`DELETE .../documents/{document}`).

### Flujo 5: Gestión de Grupo Familiar, Delegación y Árbol Familiar
1. En `/dashboard/paciente/patient-dashboard/relatives`, el paciente registra familiares (`POST .../relatives`):
   - **Hijo menor de 18 años:** Se crea como cuenta dependiente (`is_dependent_account = true`, `management_mode = minor_dependent`, `delegation_status = active`) sin envío de contraseña.
   - **Familiar mayor de 18 años (`padre`, `madre`, `hijo`):** Se crea cuenta `paciente` con enlace de configuración de contraseña (`AccountPasswordSetupNotification`). Opcionalmente, el titular puede activar **Gestión Delegada** (`delegated_adult`) seleccionando un `RelativeDelegationReason`, aceptando declaración jurada (almacena timestamp e IP) y adjuntando documento de respaldo.
2. En cualquier momento puede activar o revocar la delegación (`PATCH .../relatives/{relative}/delegation`), consultar el documento de respaldo (`GET .../support-document`), desvincular al familiar (`DELETE .../relatives/{relative}`) o visualizar la jerarquía generacional en `/dashboard/paciente/patient-dashboard/family-tree`.

### Flujo 6: Atención Domiciliaria y Videoconsulta (Telemedicina)
1. **Atención Domiciliaria:** Cuando un médico abre una conversación domiciliaria para el paciente (`status = active`), aparece dinámicamente el enlace **Atención Domiciliaria** en el sidebar. El paciente accede a `/dashboard/paciente/patient-dashboard/home-care`, abre la conversación (`/home-care/{conversation}`) y envía mensajes de seguimiento (`POST .../messages`).
2. **Telemedicina:** Para consultas de modalidad `video`, el paciente accede mediante el enlace de invitación cifrado (`/telemedicine/join/{inviteToken}`) sin colisionar con sesiones clínicas; solicita su token de conexión OpenVidu (`POST /telemedicine/join/{inviteToken}/token`) y participa en la videollamada en tiempo real.

### Flujo 7: Notificaciones y Configuración de Cuenta
1. Desde la campana `PatientNotificationBell` en el encabezado, el paciente consulta eventos de sus citas (`approved`, `cancelled`, `rescheduled`, `completed`, `reminder_48h`, `reminder_24h`), marca notificaciones como leídas (`PATCH /notifications/{id}/read` o `POST /notifications/read-all`) y activa/desactiva alertas **Web Push** (`POST/DELETE /notifications/push-subscriptions`).
2. Desde el menú de usuario (`NavUser`), administra su perfil (`/settings/profile`), foto, contraseña, 2FA y Passkeys (`/settings/security`), idioma (`PATCH /locale`) y apariencia/tema (`/settings/appearance`).

---

## 4. Componentes de Interfaz (UI) y Navegación

### 4.1 Menú Lateral (`AppSidebar.vue` → `buildPatientSidebarGroups()`)
El menú del paciente renderiza grupos siempre abiertos (sin colapsar) con badges de conteo en tiempo real provenientes de `patientNavCounts`:

- **Grupo raíz (Fijo):**
  - `Inicio` → `/dashboard/paciente` (`id: patient-home-link-btn`, siempre visible).
- **Grupo `Atención Médica`:**
  - `Agendar Cita` → `/dashboard/paciente/new-appointment` *(si `new-appointment` está asignado)*.
  - `Directorio Médico` → `/dashboard/paciente/doctor-directory` *(si `doctor-directory` está asignado)*.
  - `Atención Domiciliaria` → `/dashboard/paciente/patient-dashboard/home-care` *(solo visible si `activeHomeCareCount > 0`)*.
- **Grupo `Mi Salud y Familia`:**
  - `Mis Documentos` → `/dashboard/paciente/patient-dashboard/documents` *(con badge `documentsCount`)*.
  - `Familiares` → `/dashboard/paciente/patient-dashboard/relatives` *(con badge `relativesCount`; también marca activo `/family-tree`)*.
- **Grupo `Otros Módulos` *(Dinámico/Opcional)*:**
  - Renderiza únicamente módulos adicionales asignados explícitamente al rol `paciente` por un Superusuario (excluyendo infraestructura consolidada y módulos experimentales).
- **Pie de Sidebar (`NavUser`):**
  - Selector de cambio de rol (`POST /switch-role`, solo si `hasMultipleRoles === true`), Perfil, Seguridad, Apariencia y Cerrar sesión.
- **Navegación Inferior Móvil (`PatientMobileBottomNav.vue`, visible `< md`):**
  - Barra fija inferior de 5 accesos táctiles: `Inicio`, `Familiares`, `Documentos`, `Promociones` (con punto indicador si hay ofertas activas) y `Menú` (abre el drawer lateral).

### 4.2 Acciones Rápidas y Botones en Pantalla

| Vista / Componente | Botón / Acción | Estado y Condición de Habilitación |
| :--- | :--- | :--- |
| **Banner Agendar Cita** | `Presencial`, `Videoconsulta`, `Laboratorio` | Habilitados; abren el selector de beneficiario si hay familiares gestionables, o redirigen directo a `new-appointment` con `appointment_type`. |
| **Encabezado Dashboard / Documentos / Familiares** | `¿Cómo funciona?` (Tour guiado `driver.js`) | Siempre habilitado; lanza recorrido interactivo contextual paso a paso. |
| **Toolbar de Citas** | `Finalizadas (N)` / `Volver a citas activas` | Visible solo cuando `completedAppointments.length > 0`. |
| **Tarjeta de Cita (`video`)** | `Unirse a videollamada` | Habilitado en citas activas de modalidad video (abre detalle/acceso). |
| **Tarjeta de Cita (Activa)** | `Reprogramar` y `Cancelar` | **Habilitados** solo si `canCancelOrReschedule === true` (`pending_confirmation`/`confirmed` y `≥ 24h` antes del día de consulta). **Deshabilitados** con tooltip explicativo si venció la ventana o ya pasó a espera/preconsulta/consulta. |
| **Tarjeta de Cita (Finalizada)** | Estrellas `1–5` y `Evaluar atención` / `Editar evaluación` | Habilitados únicamente cuando `status === 'completed'`. |
| **Mis Documentos** | `Subir informe`, `Previsualizar`, `Descargar`, `Editar`, `Eliminar` | Habilitados sobre documentos propios; carga bloqueada si supera 5 MB o cuota de almacenamiento. |
| **Mis Familiares** | `Registrar familiar`, `Ver Árbol Familiar`, `Activar/Revocar Delegación`, `Ver respaldo`, `Desvincular` | `Padre` y `Madre` se bloquean como opción si ya existen registrados (`uniquePerPatient`). |
| **Campana de Notificaciones** | `Activar/Desactivar Push`, `Marcar todas como leídas` | Botón Push deshabilitado si el contexto no es HTTPS seguro, navegador no soporta Push, VAPID no configurado o permiso fue denegado. |
| **Controles exclusivos ocultos** | `Selector de Sede`, `Edición de visibilidad de Sidebar`, `ThemeCustomizerSheet`, `Preview de Roles` | **Nunca renderizados** para el rol `paciente` (exclusivos de `superusuario` o personal clínico). |

### 4.3 Dashboards y Widgets Principales
La pantalla principal (`/dashboard/paciente`, layout Bootstrap 9/3 en escritorio) integra:
1. **Banner de Agendamiento Rápido (`#tour-patient-booking-banner`):** CTA directo por modalidad (`Presencial`, `Videoconsulta`, `Laboratorio`) con alerta visual si existe penalización activa (`bookingPenalty`).
2. **Grilla de Citas Activas / Finalizadas (`#tour-patient-appointments`):** Tarjetas ordenadas cronológicamente (`PatientAppointmentCard`) con barra de color por modalidad, estado en vivo, etiqueta de beneficiario familiar, número de turno, ubicación/dirección, aviso de preparación para laboratorio y conteo de PDFs adjuntos.
3. **Carril Lateral de Promociones y Destacados (`#tour-patient-promotions`):** Tarjetas de campañas preventivas y ofertas activas (`PatientPromotionCard`), con `Sheet` de detalle y botón directo para agendar en la modalidad de la promoción.
4. **Paneles Laterales (`Sheet`) y Diálogos (`Dialog`) de Confirmación:** Selector de beneficiario, Reprogramación con grilla de días/cupos disponibles, Cancelación con motivo, Detalle de cita, Evaluación de atención y Detalle de promoción.
5. **Widget de Notificaciones (`PatientNotificationBell`):** Contador de no leídas (`99+`), historial interactivo con navegación al recurso y estado de suscripción Web Push.

---

## 5. Restricciones Críticas y Reglas de Negocio (Lo que NO puede hacer)

1. **Prohibición de escalada por URL o cambio de rol ilícito (`EnsureRoleRouteScope`):** No puede acceder a `/dashboard/doctor/*`, `/dashboard/administrador/*`, `/dashboard/superusuario/*` ni a ningún otro prefijo distinto a `/dashboard/paciente/*` (retorna HTTP `403`).
2. **Aislamiento estricto por rol activo (`EnsureModuleAccess`):** Si un usuario posee múltiples roles (ej. `doctor` + `paciente`), mientras actúe como `paciente` **únicamente** aplican los módulos y permisos de `paciente` (nunca la unión de sus roles).
3. **Bloqueo total de Historia Clínica Electrónica interna (`MedicalRecordPolicy`):** No puede ver, crear, editar ni archivar registros en `medical-records` (MRN, resumen IPS, episodios, actividades SOAP, referencias a especialistas) ni consultar diagnósticos CIE-11 o evolución clínica interna.
4. **Límite de 1 cita activa por especialidad:** `AppointmentBookingRegistrationService` bloquea con error de validación (`422`) la creación de una nueva cita si el beneficiario ya posee una cita en estado activo (`pending_confirmation`, `confirmed`, `waiting_attention`, `preconsultation`, `ready_for_consultation`, `in_consultation`) para esa misma especialidad.
5. **Bloqueo de modificación/cancelación dentro de las 24 horas previas:** `AppointmentLifecycleService::canPatientModifyBooking()` prohíbe cancelar o reprogramar a partir de 24 horas antes de las `00:00` del día de la cita, o una vez que la cita avanzó a `waiting_attention`, `preconsultation`, `ready_for_consultation`, `in_consultation` o a cualquier estado terminal (`completed`, `cancelled`, `no_show`, `expired`).
6. **Penalización automática por inasistencias (`NoShow`):** Si `isNoShowPenaltyEnabled()` está activo en `system_parameters`, acumular **3 citas consecutivas en estado `no_show`** bloquea automáticamente al beneficiario para agendar nuevas citas durante **1 mes** (`booking_penalty_until`).
7. **Restricción de cupos y días no laborables:** No puede reservar en días feriados/bloqueados (`NonWorkingDay`), en horarios ya transcurridos del día en curso, en cupos privados (`SlotVisibility::Private`), en bloques de descanso ni cuando se haya alcanzado el tope diario o por modalidad del médico.
8. **Anti-IDOR en documentos, citas, familiares y chat:**
   - No puede ver, editar, previsualizar, descargar ni eliminar documentos de terceros (`PatientDocumentPolicy`: `$document->patient_user_id === $user->id`).
   - No puede agendar, reprogramar ni cancelar citas para usuarios que no sean él mismo o un familiar con delegación activa verificada (`canManageBeneficiary()`).
   - No puede leer ni escribir en conversaciones domiciliarias ajenas ni en conversaciones cerradas (`status !== 'active'`).
9. **Imposibilidad de iniciar atención domiciliaria o modificar datos clínicos en telemedicina:** No puede crear episodios de `home-care`, ni redactar notas clínicas, emitir récipes, órdenes de laboratorio, constancias ni finalizar/reabrir sesiones de telemedicina (`TelemedicineSessionPolicy::manageClinicalData`).
10. **Restricciones de grupo familiar:** No puede registrar más de un `Padre` ni más de una `Madre` (`isUniquePerPatient()`), ni activar delegación sobre un adulto sin indicar motivo y aceptar la declaración jurada.
11. **Prohibición de acceso a infraestructura, catálogos y administración:** No puede ver ni modificar usuarios, roles, permisos, módulos, auditoría, centros de salud, sucursales, pisos, espacios, consultorios, guardias, enfermería, emergencias, promociones ni parámetros del sistema.
12. **Bloqueo previo a completar perfil:** Mientras `requires_profile_completion === true`, cualquier solicitud `POST`/`PATCH`/`DELETE` fuera de onboarding y selección de rol es rechazada con `403`.

---

## 6. Mapeo Técnico Real (Laravel 13 + Inertia v3 + Vue 3 + Wayfinder)

### 6.1 Permisos, Módulos, Gates y Policies Reales

En `app_salud_laravel_13`, los permisos se gestionan mediante las tablas propias `roles`, `modules`, `permissions`, `roles_modules` y `roles_modules_permissions` (evaluados por `$user->permissionSlugs()` sobre el **rol activo**).

#### Permisos asignados por defecto al rol `paciente`
| Módulo (`modules.name`) | Slug de Permiso (`permissions.slug`) | Gate / Policy Asociada | Rutas Nombradas (Wayfinder) |
| :--- | :--- | :--- | :--- |
| `patient-dashboard` | `patient-dashboard.read` | Gate `viewPatientDashboard`<br>`PatientDocumentPolicy`<br>`PatientRelativePolicy`<br>`HomeCareConversationPolicy` | `role.dashboard`<br>`patient-dashboard.index`<br>`patient-dashboard.appointments.{reschedule-options,reschedule,cancel}`<br>`patient-dashboard.documents.{index,store,update,destroy,preview,download}`<br>`patient-dashboard.relatives.{index,store,delegation.update,support-document.show,destroy}`<br>`patient-dashboard.family-tree`<br>`patient-dashboard.home-care.{index,show,messages.store}` |
| `new-appointment` | `new-appointment.read`<br>`new-appointment.create` | `AppointmentBookingPolicy::viewAny`<br>`AppointmentBookingPolicy::create` | `new-appointment.index`<br>`new-appointment.availability`<br>`new-appointment.store`<br>`new-appointment.documents.preview`<br>`new-appointment.documents.free-space` |
| `doctor-directory` | `doctor-directory.read` | Gate `viewDoctorDirectory` | `doctor-directory.index` |
| *(Opcional, solo si Superusuario lo asigna)* `telemedicine` | `telemedicine.read` | `TelemedicineSessionPolicy::viewAny`<br>`TelemedicineSessionPolicy::join` | `telemedicine.index`, `telemedicine.token`<br>*(Invitado sin módulo: `telemedicine.guest.join`, `telemedicine.guest.token`)* |
| *(Globales autenticadas)* | N/A *(Solo `auth` + `verified`)* | Ownership en controlador (`$request->user()`) | `notifications.{index,read,read-all,push.store,push.destroy}`<br>`patient.profile.{complete,complete.store}`<br>`profile.{edit,update,destroy,photo.store,photo.destroy}`<br>`security.edit`, `user-password.update`, `appearance.edit`, `theme.update` |

### 6.2 Cadena de Middleware y Protección en Frontend (Vue 3 + Inertia v3 + Wayfinder)

**Backend (`routes/web.php`):**
```php
Route::middleware([
    'auth',
    'verified',
    EnsureRoleSelection::class,    // Fuerza selección de rol y completado de perfil paciente
    EnsureRoleRouteScope::class,   // Exige /dashboard/paciente/* === activeRole->slug
])
    ->prefix('dashboard/{role}')
    ->group(function () {
        // Cada grupo de módulo añade además:
        // EnsureModuleAccess::class (verifica roles_modules del rol activo)
        // + Gate::authorize(...) / Policy en controlador y FormRequests
    });
```

**Frontend (Vue 3 + Inertia v3 — sin Pinia; estado compartido vía `usePage()` + composables):**
- **Props compartidas (`HandleInertiaRequests::share`):**
  - `auth.activeRole` (`slug: 'paciente'`), `auth.user.permissions` (`string[]`), `auth.accessibleModules` (`string[]`), `auth.homeUrl` (`/dashboard/paciente`).
  - `patientNavCounts`: `{ relativesCount, documentsCount, activeHomeCareCount }`.
  - `patientNotifications`: listado reciente, `unreadCount` y estado Web Push.
- **Composables clave:**
  - `resources/js/composables/usePatientDashboard.ts` (estado reactivo de pestaña móvil, resumen y promociones).
  - `resources/js/composables/usePatientNotifications.ts` (notificaciones in-app + suscripción Service Worker Web Push).
  - `resources/js/composables/useRoleRouting.ts` (`roleHomePath('paciente')`).
- **Rutas tipadas con Wayfinder (sin URLs hardcodeadas):**
  - Importación directa desde `@/routes/patient-dashboard`, `@/routes/patient-dashboard/documents`, `@/routes/patient-dashboard/relatives`, `@/routes/patient-dashboard/home-care`, `@/routes/new-appointment`, `@/routes/doctor-directory` y `@/routes/notifications`.

### 6.3 Eventos de Auditoría, Observers y Monitoreo de Seguridad

El sistema garantiza trazabilidad en **tres capas simultáneas** para las acciones del rol `paciente`:

1. **Auditoría HTTP Global con Redacción de PHI/PII (`AuditLogMiddleware` → `WriteAuditLogJob` → tabla `audit_logs`):**
   - Registra `user_id`, `action` (`SELECT`/`INSERT`/`UPDATE`/`DELETE`), `target_resource` (nombre de ruta), `target_id`, `payload`, `ip_address` y `performed_at` (UTC).
   - **Redacción obligatoria (`[REDACTED]`):** Enmascara automáticamente campos sensibles como `password`, `token`, `auth`, `p256dh`, `dni`, `phone_mobile`, `phone_landline`, `address`, `birth_date`, `clinical_notes`, `diagnosis`, `allergies`, `body`, y omite archivos binarios subidos.
   - **Alertas de seguridad (`Log::channel('security')`):** Toda respuesta `401`, `403` o `429` registra `http.suspicious_response`.

2. **Auditoría de Dominio de Citas (`AppointmentBookingObserver` + `AppointmentBookingAuditService`):**
   - Registra simultáneamente en `appointment_booking_status_histories` (con `old_values`, `new_values`, `from_status`, `to_status`, `changed_by_role = 'paciente'`, `ip_address`, `user_agent`) y en `audit_logs` (`target_resource = 'appointment-booking.{eventType}'`):
     - `created` — Solicitud de nueva cita creada (titular o por representación delegada).
     - `rescheduled` — Cita reprogramada desde el portal del paciente (registrando fecha/turno anterior y nuevo).
     - `cancelled` — Cita cancelada por el paciente o representante (registrando motivo y liberación de cupo).
     - `access_denied` — Intento de acceso a cita o módulo no autorizado (dispara además `Log::channel('security')->warning('appointment_booking.access_denied')`).
     - `action_rejected` — Intento rechazado (`422`), ej. reprogramar/cancelar fuera de la ventana de 24 horas.

3. **Trazabilidad de Autenticación y Delegación Familiar:**
   - **Auth Listeners (`AppServiceProvider`):** `Illuminate\Auth\Events\Failed` (`auth.login_failed`, email enmascarado) y `Illuminate\Auth\Events\Lockout` (`auth.login_lockout`) en el canal `security`.
   - **Declaración Jurada de Delegación (`patient_relatives`):** Al activar gestión delegada sobre un familiar adulto, se persisten `delegation_reason`, `delegation_notes`, `sworn_declaration_accepted_at`, `sworn_declaration_ip` y metadatos del documento de respaldo en disco privado `local`.
