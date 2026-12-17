# Checklist Obligatorio de Seguridad (`Security-by-Default`) — `nuevo-modulo`

Todo módulo creado en **MedicalApp** (ya sea Web/Inertia o API) debe cumplir estas reglas desde su diseño inicial, alineadas con las defensas activas del sistema.

---

## 1. Autenticación, Control de Acceso y Prevención de IDOR

- **Prohibido autenticar sin autorizar:** nunca devuelvas `return $this->user() !== null;` o `return true;` en un `FormRequest::authorize()` cuando el endpoint exponga datos clínicos, operativos o administrativos.
  - Verifica siempre el permiso efectivo del rol activo (`Gate::authorize(...)` / `Policy` contra `$user->permissionSlugs()`).
- **Rutas API (`routes/api.php`):**
  - El middleware `['web', 'auth', 'verified']` **no** ejecuta `EnsureModuleAccess`. Por tanto, todo controlador y `FormRequest` en `routes/api.php` **debe** invocar explícitamente `Gate::authorize(...)` o `$user->can(...)`.
- **Propiedad y alcance de registros (Anti-IDOR):**
  - En módulos de pacientes (`patient-*`) o expedientes compartidos, la `Policy` o el `Service` debe comprobar la pertenencia (`$record->user_id === $user->id` o `$record->patient_user_id === $user->id`), **además** del permiso de módulo.
  - En módulos por sucursal/médico, restringir siempre al ámbito autorizado del usuario activo.

---

## 2. Blindaje de Rutas, Parametrización y Rate Limiting

- **Rutas administrativas / configuración:** usar `['auth', 'verified', 'throttle:admin', EnsureRoleSelection::class, EnsureModuleAccess::class]` (salvo módulos de acceso directo de `superusuario` sin selección previa de rol, que mantienen `['auth', 'verified', 'throttle:admin', EnsureModuleAccess::class]`).
- **Rate Limiting obligatorio:**
  - Consultas de disponibilidad / búsquedas (`check-email`, `check-dni`, `lookup-*`): añadir `->middleware('throttle:lookup')` (`30/min`).
  - Rutas API costosas o sensibles: asignar limitadores dedicados definidos en `AppServiceProvider::configureSecurityHardening()` (`throttle:ocr`, `throttle:scanner`, `throttle:attendance`, `throttle:attendance-clock`, o uno específico).
  - Rutas públicas o tokens invitados: aplicar `throttle` explícito.
- **Parametrización estricta de rutas:**
  - Todos los parámetros numéricos nuevos (distintos a los 23 ya registrados en `AppServiceProvider::configureSecurityHardening()`) deben registrarse en `Route::pattern('{param}', '[0-9]+')` o usar `->whereNumber('{param}')` en `routes/web.php` / `routes/api.php`.
  - Parámetros string (códigos, slugs, tokens) deben restringirse con `->where(...)` (ej. `->where('inviteToken', '[A-Za-z0-9\-_]{20,128}')` o `->where('code', '[A-Za-z0-9.\-]+')`).

---

## 3. Validación en Servidor, Hash de Contraseñas y Base de Datos

- **Validación estricta:** usar siempre `FormRequest` tipado (`$request->validated()`). **Prohibido** usar `$request->all()` o `$request->except(...)` para persistir modelos.
- **Modelos protegidos:** usar `#[Fillable([...])]` explícito en cada modelo Eloquent; nunca usar `$guarded = []`.
- **Anti-SQL Injection:**
  - Prohibido interpolar variables PHP (`$var`) dentro de `DB::raw`, `whereRaw`, `selectRaw`, `orderByRaw`, `havingRaw`, `DB::select`, `DB::statement` o `DB::unprepared`.
  - Si una consulta requiere SQL crudo con entrada variable (ej. `LOWER(...) LIKE ?`), pasar **siempre** bindings `?` parametrizados.
- **Contraseñas:** usar el cast `'password' => 'hashed'` (Laravel aplica `BCRYPT_ROUNDS=12`) y validar contraseñas ingresadas por usuarios con `Password::defaults()` (en producción exige 12+ caracteres, mayúsculas/minúsculas, números, símbolos y `uncompromised()`).
- **Integridad de BD en desarrollo:** nunca ejecutar `migrate:fresh` contra `medicalapp`; usar `php artisan migrate --force` (aditivo) y aislar siempre Pest en `medicalapp_testing`.

---

## 4. Protección XSS y Subida Segura de Archivos

- **Cero `v-html` o `{!! !!}` con datos dinámicos:**
  - Nunca renderizar texto de usuario, HTML externo o etiquetas de paginación con `v-html` (usar interpolación `{{ ... }}` o formateadores seguros de texto plano).
  - Si un módulo permite almacenar SVGs (iconos/ilustraciones), validarlos en el `FormRequest` con `App\Support\SvgSanitizer::isSafeOrEmpty($value)` (`max:4096`) y sanearlos antes de guardar en el Service/Controller con `SvgSanitizer::sanitize($value)`.
- **Archivos privados (PDF, imágenes clínicas, documentos):**
  - Almacenar fuera de `public/` usando el disco privado (`local`) y nombres aleatorios (`Str::uuid()` / `hashName()`).
  - Validar MIME real + extensión + tamaño máximo (`SystemParameter` o límite explícito).
  - Servir únicamente mediante controlador con `Gate::authorize(...)`, cabeceras `X-Content-Type-Options: nosniff` y `Cache-Control: private, no-store`.

---

## 5. Claves API, Variables de Entorno y Auditoría/Vigilancia

- **Secretos y variables de entorno:**
  - Prohibido llamar a `env()` fuera de `config/*.php`. Toda credencial nueva debe declararse en `config/services.php` (o `config/*.php`) y documentarse en `.env.example` con valor vacío.
  - Prohibido prefijar secretos con `VITE_` (todo `VITE_*` se compila en el bundle público del navegador).
- **Auditoría sin fuga de secretos (`AuditLogMiddleware`):**
  - `AuditLogMiddleware` redacta recursivamente en `body` y `query` las claves que coinciden con `SENSITIVE_KEY_FRAGMENTS` (`password`, `passwd`, `pass`, `pin`, `otp`, `token`, `secret`, `signature`, `private_key`, `public_key`, `recovery_code`, `nonce`, `authorization`, `api_key`, `cookie`).
  - Si tu módulo introduce campos sensibles con otro nombre (ej. `biometric_hash`, `cert_pem`, `passphrase`), agrégalos a `AuditLogMiddleware::SENSITIVE_KEY_FRAGMENTS`.
- **Vigilancia activa (`security` log channel):**
  - `AuditLogMiddleware` registra automáticamente respuestas `401`, `403` y `429` en `Log::channel('security')` (rotación diaria de 90 días en `storage/logs/security.log`).
  - Para acciones críticas de seguridad propias del módulo (cambio de llaves, desbloqueos, descargas masivas), emitir `Log::channel('security')->info(...)` sin incluir secretos ni PII completa en texto claro.

---

## 6. Red, HTTPS, CORS, Cabeceras y Limpieza

- **HTTPS y Proxy inverso:** `AppServiceProvider` fuerza HTTPS en producción / `FORCE_HTTPS=true`, `config/session.php` habilita `secure` en producción y `bootstrap/app.php` lee `TRUSTED_PROXIES`. Generar todas las URLs mediante `route()` / Wayfinder (nunca hardcodear `http://`).
- **CORS:** gestionado en `config/cors.php` con lista explícita (`CORS_ALLOWED_ORIGINS` / `APP_URL`) y `supports_credentials => true`. Si el módulo añade rutas API fuera de `/api/*`, evaluar su inclusión en `paths`.
- **Cabeceras:** `SecurityHeadersMiddleware` y `docker/nginx/default.conf` aplican `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `HSTS` (en HTTPS), `CSP` (fuera de `local`/testing) y ocultan versiones (`expose_php = Off`, `server_tokens off`).
- **Paquetes y Git:** no instalar dependencias Composer/NPM sin uso real ni commitear archivos de prueba en `storage/framework/testing/`, `.env`, claves (`*.key`, `*.pem`) o dumps en `public/`.

---

## 7. Casos de Prueba de Seguridad Obligatorios por Módulo

Además de los tests funcionales del `ModuleType`, todo módulo nuevo debe verificar en `tests/Feature/{Plural}/{Singular}ManagementTest.php`:

1. **Invitado bloqueado:** redirección a `/login` (o `401` si es endpoint JSON API).
2. **Control de acceso e IDOR:** `403` para rol sin permiso de módulo **y** `403` si otro usuario intenta acceder/modificar/eliminar un recurso ajeno (cuando aplique propiedad).
3. **Parametrización de rutas:** `404` cuando se envía un ID no numérico (`/{kebab}/no-es-id/edit`).
4. **Validación / XSS / SQLi:** `422` o sanitización ante payloads inválidos, campos faltantes o intentos de etiquetas/atributos peligrosos.
5. **Rate limiting (si expone `throttle` propio o `lookup`):** verificación de respuesta `429` al superar el umbral.
