# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Administradores y Superusuarios**: Configuran la plataforma, gestionan cuentas de usuarios y perfiles, asignan roles/permisos por módulo y supervisan la operación general de la clínica.
- **Doctores**: Gestionan pacientes, consultan historiales clínicos y prescriben tratamientos.
- **Personal de Enfermería**: Registran signos vitales, administran medicamentos y documentan cuidados.
- **Personal Asistencial**: Coordinan servicios, gestionan admisiones y apoyan la logística clínica.
- **Pacientes**: Acceden a su historial médico, agendan citas y consultan resultados de exámenes.

## Product Purpose

**MedicalApp** es una plataforma web integral de gestión clínica y administrativa diseñada para clínicas y centros médicos multidisciplinarios. Centraliza la administración de usuarios, perfiles, roles, permisos granulares y catálogos base, con el objetivo de evolucionar hacia el ciclo clínico completo (citas, historias clínicas y seguimiento asistencial) bajo un mismo entorno seguro.

El éxito del producto se mide por permitir que cada perfil (administrativo, clínico y paciente) ejecute sus tareas diarias con trazabilidad completa, control de acceso estricto por rol activo y mínima fricción operativa.

## Positioning

A diferencia de sistemas administrativos genéricos o portales aislados para pacientes, MedicalApp unifica la operación multi-rol en un solo sistema donde una misma persona puede tener múltiples roles (y el Superusuario puede entrar y operar bajo cualquier rol del sistema), adaptando módulos y permisos estrictamente al rol activo elegido en sesión y manteniendo auditoría automática de cada acción.

## Operating Context

- **Entorno institucional**: Clínica o centro médico multidisciplinario operando principalmente en Venezuela (catálogo de estados y municipios, nacionalidad `V`/`E` y documento de identidad numérico).
- **Flujo de acceso**: Autenticación con correo/contraseña, passkeys o 2FA (Laravel Fortify); los usuarios con múltiples roles y el Superusuario seleccionan el rol activo en `/role-selection` al iniciar sesión y pueden cambiar de rol durante la sesión desde el selector lateral.
- **Módulos activos actuales**: Panel Principal (`/dashboard`), Usuarios (`/users`), Roles (`/roles`), Permisos (`/permissions`), Módulos (`/modules`), Estados (`/states`), Municipios (`/municipalities`) y Configuración de cuenta (`/settings/*`).
- **Expansión modular**: El equipo genera nuevos módulos CRUD estandarizados mediante `php artisan make:crud` (con registro automático en tablas `modules` y `permissions`).

## Capabilities and Constraints

- **Capacidades confirmadas**:
  - Gestión completa de usuarios y perfiles (`users` + `users_profiles`) con validación en vivo de correo/DNI, contraseña temporal, fotografía de perfil con recorte y guardas de protección sobre cuentas de superusuario.
  - Control de acceso por módulo (`EnsureModuleAccess`) basado estrictamente en el rol activo de sesión, no en la unión de todos los roles asignados.
  - Auditoría automática de solicitudes (`AuditLogMiddleware` + `audit_logs`).
  - Seguridad avanzada de cuenta: verificación de correo, actualización forzada de contraseña temporal, autenticación en dos pasos (2FA) y passkeys.
- **Restricciones técnicas y de negocio**:
  - Idioma principal español (`es`) con soporte multi-idioma (`es` / `en`) vía `HandleInertiaRequests` y `LocaleController`.
  - Validación de documentos y geolocalización adaptada a Venezuela (24 estados y 343 municipios sembrados).
  - Auditoría obligatoria de operaciones sobre recursos del sistema.
- **Alcance aún por implementar (no fabricar como activo)**: Módulos clínicos específicos de citas, resultados de laboratorio, historias clínicas y prescripciones aún no están activos en `main` (el trabajo actual cubre la base administrativa, de autenticación, roles y catálogos).

## Brand Commitments

- **Nombre oficial del producto**: **MedicalApp** *(nota: actualmente `.env` tiene `APP_NAME=HealthAgent` y varias vistas muestran `HealthAgent`; futuras actualizaciones deben alinear el nombre oficial a `MedicalApp`)*.
- **Idioma y tono**: Español claro, directo y profesional orientado a personal clínico, administrativo y pacientes.
- **Compromiso de seguridad y veracidad**: Nunca mostrar datos clínicos ficticios ni métricas inventadas en interfaces productivas.

## Evidence on Hand

- Base de datos sembrada real (`DatabaseSeeder`) con 6 usuarios de prueba por rol (`superusuario@test.com`, `admin@test.com`, `doctor@test.com`, `paciente@test.com`, `enfermeria@test.com`, `asistencial@test.com`), 30 pacientes de muestra, 6 roles, 6 módulos, 24 estados y 343 municipios.
- Suite automatizada de pruebas Pest (`tests/Feature/**`, `tests/Unit/MakeCrudCommandTest.php`).
- Referencia visual de pantalla de selección de rol ya implementada en `resources/js/pages/auth/RoleSelect.vue`.
- **Ausencias que no deben fabricarse**: No existen aún testimonios de clientes, métricas reales de especialistas activos ("500 especialistas"), ni datos reales de laboratorio/citas.

## Product Principles

1. **Seguridad y acceso fiel al rol activo**: Cada pantalla y acción visible debe corresponder estrictamente a los módulos y permisos del rol con el que el usuario eligió entrar.
2. **Verdad operativa sobre relleno**: Mostrar solo métricas, estados y acciones reales respaldados por el sistema; nunca botones muertos ni alertas médicas ficticias.
3. **Estandarización modular**: Todo nuevo módulo CRUD debe compartir la misma estructura, patrones de interacción y calidad que los módulos ya activos.
4. **Eficiencia diaria en español**: Reducir clics, evitar pérdidas de datos en formularios y entregar retroalimentación inmediata y comprensible en español.
