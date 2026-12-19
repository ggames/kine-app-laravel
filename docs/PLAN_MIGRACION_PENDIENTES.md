# Plan de migración — módulos pendientes (NestJS → Laravel 12)

> Estado de partida: suite actual en verde (131 tests, 847 aserciones) y
> Fase 4 cerrada (Adjuntos, Citas, Agenda/Clinics, Pacientes).
> Este documento planifica los módulos restantes **sin implementarlos aún**.

---

## 1. Inventario y diagnóstico

### 1.1 Módulos pendientes

| Módulo Laravel | Equivalente NestJS | Estado Laravel |
|---|---|---|
| `App\Modulos\Personas` | `src/modules/persons` | `PersonasService` es **stub** (devuelve datos falsos) |
| `App\Modulos\Profesionales` | `src/modules/professionals` | Solo controller + request + valores; **falta servicio** |
| `App\Modulos\ObrasSociales` | `src/modules/health-insurances` | Valores + controller + request; **falta servicio** |
| `App\Modulos\Recursos` | `src/modules/resources` | Valores + controller + request; **falta servicio y tabla** |
| `App\Modulos\Tratamientos` | `src/modules/treatments` | Valores + controller + request + casos de uso parciales; **falta servicio** |
| `App\Modulos\HistoriasClinicas` | `src/modules/medical-histories` | Adjuntos completos; **falta historia clínica, notas clínicas y tabla `medical_histories`** |
| `App\Modulos\Notificaciones` | `src/modules/notifications` | Valores + controller genérico; **falta servicio**; el contrato real es outbox/preferencias |
| `App\Modulos\Privacidad` | `src/modules/privacy` | Valores + controller + request; **falta servicio** |
| `App\Modulos\Reportes` | `src/modules/reports` | Valores + controller + request; **falta servicio y 3 endpoints** |
| `App\Modulos\Facturacion` | `src/modules/invoices` | Valores + controllers + requests; **faltan 2 servicios, 3 tablas y config** |

### 1.2 Deuda que bloquea `php artisan route:list`

`php artisan route:list` falla con:

```
Target class [App\Modulos\Profesionales\Aplicacion\Servicios\ProfesionalesService] does not exist.
```

Clases referenciadas por controladores/rutas que aún no existen:

- `Profesionales\Aplicacion\Servicios\ProfesionalesService`
- `ObrasSociales\Aplicacion\Servicios\ObraSocialesService`
- `Recursos\Aplicacion\Servicios\RecursosService`
- `Tratamientos\Aplicacion\Servicios\TratamientosService`
- `HistoriasClinicas\Aplicacion\Servicios\HistoriasClinicasService`
- `Notificaciones\Aplicacion\Servicios\NotificacionesService`
- `Privacidad\Aplicacion\Servicios\PrivacidadService`
- `Reportes\Aplicacion\Servicios\ReportesService`
- `Facturacion\Aplicacion\Servicios\InvoicesService`
- `Facturacion\Aplicacion\Servicios\BillingConfigService`

Además:

- `PersonasService` existe pero devuelve `[]`/`'temp'`/`'Test'`; no puede considerarse migrado.
- Varios controladores pendientes reciben `Illuminate\Http\Request` y llaman `$request->validated()` (p. ej. `PersonasController`, `ProfesionalesController`, `ObraSocialesController`, etc.). En Laravel eso lanza excepción porque `validated()` sólo existe en `FormRequest`. Deben tipar `PeticionApi` o validar explícitamente.
- Regla a respetar en cada fase: **no usar `route:list` como gate parcial**; recién queda verde cuando todos los servicios enlazados por rutas existan. Mientras tanto, el gate es `php vendor/bin/phpunit --no-coverage`.

### 1.3 Brechas de esquema detectadas

| Tabla | Situación | Acción |
|---|---|---|
| `persons` | Existe completa (incluye contacto de emergencia, `userId`, archivado) | Sin cambios |
| `professionals` | Existe (`personId` único, `licenseNumber` único, `isActive`, `deactivatedAt`) | Sin cambios |
| `health_insurances` | Existe (`id`, `name`, `coverageDetails`, `createdAt`) | Sin cambios |
| `resources` | **No existe** | Nueva migración |
| `treatments` / `treatment_sessions` | Existen | Sin cambios (verificar consistencia de sesiones) |
| `medical_histories` | **No existe** | Nueva migración |
| `clinical_notes` | Existe, pero **falta `clinicId`**, índice y check de contenido no vacío | Nueva migración (`add column clinicId`, índice, check compatible SQLite/PostgreSQL) |
| `notification_preferences` | Existe completa | Sin cambios |
| `email_outbox` | Existe completa (`status`, `attempts`, `nextAttemptAt`, `lastError`, etc.) | Sin cambios |
| `clinic_billing_configs` | Existe completa | Sin cambios |
| `invoices`, `invoice_items`, `payments` | **No existen** | Nueva migración |
| `clinics` | Existe con `address`, `phone`, `email` | Sin cambios |

### 1.4 Brechas de contratos/rutas frente a NestJS

Las rutas Laravel actuales no reflejan los contratos del proyecto original:

| Laravel actual | NestJS (contrato canónico) |
|---|---|
| `/personas` | `/persons` (incluye `PUT /:id`) |
| `/profesionales` (CRUD reducido) | `/professionals` (+ `admin`, `admin/:id`, `deactivate`, `reactivate`, `GET /:id` público) |
| `/obras-sociales` | `/health-insurances` (público GET; `DELETE` staff) |
| `/recursos` (sin `DELETE`) | `/resources` (CRUD completo staff) |
| `/tratamientos` (con `PATCH` inexistente en NestJS) | `/treatments` (+ `my`, `:id/sessions`; sin `PATCH`) |
| `/historias-clinicas` | `/medical-histories` y `/clinical-notes` (controladores separados) |
| `/notificaciones` CRUD inventado | `/notifications/mine`, `/notifications/preferences`, `/notifications/outbox`, `/notifications/outbox/retry-failed`, `/notifications/outbox/:id/retry` |
| `/privacidad` listado + anonymize | `/privacy/patients/:patientId/export` y `.../anonymize` (solo ADMIN) |
| `/reportes` listado genérico | `/reports/absenteeism-abandonment`, `/agenda-occupancy`, `/treatment-status-summary` |
| (sin rutas) | `/invoices`, `/invoices/billing-config`, `/invoices/config/status`, `/:id/cancel`, `/:id/payment`, `/:id/pay` |

**Decisión propuesta:** exponer primero las rutas canónicas NestJS. Si algún
cliente ya consume las rutas en español, mantenerlas como alias deprecados
apuntando a los mismos controladores/servicios durante la transición, y
eliminarlas al cierre.

### 1.5 Fuera del listado inicial (detectado al contrastar rutas NestJS)

Los siguientes controladores NestJS de agenda **no** tienen ruta equivalente
en Laravel (Agenda se migró sólo como `/agenda` y `/clinic`):

- `/daily-agenda`, `/holiday`, `/time-slot`, `/weekly-schedule`
- `POST /agenda/clinics/:clinicId/weekly-schedule/bulk` y rutas de plantillas
  de horario (`doctor_schedule_template` no existe en el esquema Laravel).

También `GET /professionals` público en NestJS filtra por `clinicId` usando
`DoctorScheduleTemplate`. Decisión a tomar al migrar Profesionales:
(a) usar `daily_agendas`/`time_slots.clinic_id` como equivalente funcional, o
(b) incorporar la tabla de plantillas horarias en una fase posterior. No
bloquea la migración de Profesionales si se documenta el criterio.

---

## 2. Convenciones transversales

1. **Arquitectura**: módulos con `Dominio` (valores/entidades/reglas puras),
   `Aplicacion/Servicios` (casos de uso, transacciones, autorización, auditoría)
   y `Infraestructura/Http` (controladores + `PeticionApi`). Consultas con
   Query Builder/DB para mantener compatibilidad PostgreSQL/SQLite.
2. **Validación**: cada endpoint con `FormRequest` que extienda `PeticionApi`
   (rechaza propiedades desconocidas, igual que `ValidationPipe` de NestJS),
   con reglas espejo de los DTO originales. Revisar y corregir los requests
   existentes (varios no coinciden con el DTO NestJS).
3. **Errores**: usar `ExcepcionNoEncontrada` (404), `ExcepcionConflicto` (409),
   `ExcepcionReglaDeNegocio` (400), `ExcepcionProhibida` (403),
   `ExcepcionNoAutorizada` (401). El envelope lo arma `ManejadorExcepcionesApi`;
   no crear respuestas de error manuales.
4. **Scope de clínica**: `AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'))`.
   ADMIN global; no-admin limitado a su clínica; pedir otra lanza 403
   `No tiene acceso a la clínica solicitada`. Respetar además el fail-closed
   por recurso (si el recurso es de otra clínica → 404 cuando el contrato
   NestJS usa `NotFoundException`).
5. **Autorización clínica**: extender `AutorizacionRegistroClinico` con:
   `asegurarEscritura`, `asegurarAccesoPaciente`, `profesionalDeUsuario`,
   `pacienteDeUsuario`, `pacientesLegibles`, `clinicaDePaciente`,
   `clinicaPorDefecto` (réplica de `AuthorizationService`). Mantener la
   semántica: ADMIN total; profesional sólo sus pacientes tratantes; staff de
   la clínica del paciente; paciente dueño; fuera de alcance → 404.
6. **Auditoría**: usar `ServicioAuditoria::registrar(EventoAuditoria::CASE,
   actorUserId, metadata: [...])`. Los casos ya están definidos en
   `EventoAuditoria` (`TREATMENT_CREATED`, `MEDICAL_HISTORY_*`,
   `CLINICAL_NOTE_*`, `DATA_EXPORTED`, `DATA_ANONYMIZED`,
   `NOTIFICATION_RETRIED`). Registrar después del commit cuando aplique.
7. **Paginación**: respuesta `{ data, meta }` con `meta =
   {page, limit, total, pageCount, hasNext, hasPrevious}` (misma forma que
   `PacientesService` y `ServicioAuditoria`). En endpoints NestJS que devuelven
   array plano (p. ej. treatments sin `page/limit`, invoices), respetar el
   contrato original.
8. **Timestamps**: en tablas nuevas usar el estilo del esquema Laravel
   (`timestamp`, como `phase3_clinical_core`), verificando que el mapeo a
   columnas camelCase coincida con el contrato de respuesta NestJS.
9. **Tests**: `RefreshDatabase` + helpers `crearClinica`, `crearUsuario`,
   `iniciarSesion` de `tests/TestCase.php`; crear helpers adicionales para
   personas/pacientes/profesionales/slots si se repiten.
10. **Gate de cada fase**: suite completa verde y, al cerrar la última fase,
    `php artisan route:list` exitoso + inventario de rutas contra NestJS.

---

## 3. Orden de migración propuesto

Dependencias principales:

```
Personas ──> Profesionales ──> Tratamientos ──> Reportes
   │              │                 │
   │              └──> Historias clínicas + Notas clínicas ──> Privacidad (export)
   │
Obras sociales (independiente, referencia patients.healthInsuranceId)
Recursos (independiente)
Notificaciones (independiente; usa email_outbox y users.email)
Facturación (independiente; usa patients, clinics, config)
```

Orden recomendado:

| Fase | Módulo(s) | Motivo |
|---|---|---|
| **1** | Personas (servicio real) + saneamiento de requests transversales | Base para Profesionales; elimina el stub |
| **2** | Profesionales + Obras Sociales/Health Insurances + Recursos | Maestros; desbloquea Tratamientos |
| **3** | Tratamientos | Depende de pacientes/profesionales; base para reportes |
| **4** | Historias clínicas + Notas clínicas | Depende de pacientes/profesionales; base para Privacidad/Reportes |
| **5** | Notificaciones | Outbox/preferencias ya tienen tablas |
| **6** | Privacidad | Depende de datos de historia clínica y notas |
| **7** | Reportes | Depende de tratamientos, citas, slots/agendas |
| **8** | Facturación | Mayor volumen: 2 configs + 3 tablas + transacciones |
| **9** | Cierre e inventario de rutas | `route:list` verde, alias/español, documentación |

---

## 4. Detalle por fase

### Fase 1 — Personas

**Base NestJS:** `src/modules/persons`.

**Endpoints canónicos** (prefijo `/persons`, roles `ADMIN, CLINIC_ADMIN, STAFF`):

| Método | Ruta | Comportamiento |
|---|---|---|
| POST | `/persons` | Crea persona. 409 si `documentId` existe (`Person with document ID '...' already exists`). 201 con entidad. |
| GET | `/persons` | Paginado `page`, `limit`, `search` (ILIKE sobre `firstName`, `lastName`, `documentId`, `email`), sólo `archivedAt IS NULL`, orden `lastName ASC, firstName ASC`, relaciones `patient`, `professional`. |
| GET | `/persons/{id}` | 404 si no existe. Devuelve relaciones `patient`, `professional`, `user`. |
| PUT | `/persons/{id}` | Actualiza campos; valida `documentId` duplicado (409); sólo personas activas (404 si archivada). |
| PATCH | `/persons/{id}/archive` | Soft-delete: `archivedAt = now`, `archivedByUserId = actor`. |
| PATCH | `/persons/{id}/restore` | Sólo si está archivada; si no, 400 `Person {id} is not archived`. |
| DELETE | `/persons/{id}` | Alias de archivar. |

**Validación (`PeticionApi` nueva):** `firstName` req, `lastName` req,
`documentId` req, `birthDate` date opcional, `gender` enum
`MALE|FEMALE|OTHER|NOT_SPECIFIED`, `phone`, `email` email, `address`,
`emergencyContactName`, `emergencyContactPhone`; update parcial.

**Servicio (`PersonasService` real):**
- Reemplazar el stub por consultas reales; `listar`, `crear`, `obtener`,
  `actualizar`, `archivar`, `restaurar`, `eliminar` (alias archivar).
- `obtenerArchivado`/`existsArchived` no está en NestJS: no crear endpoints
  extra no previstos.
- La persona archivada no aparece en listados; `findOne` de NestJS sí la
  devuelve (no filtra `archivedAt`). Respetar contrato: `GET /:id` busca por id.
- `users.role` no se toca aquí; `PersonasService` de NestJS no tiene scope de
  clínica ni auditoría, por lo que el contrato sólo exige rol staff.
- Nota: el `PersonasService` de Laravel recibe `$usuario`/`clinicId` en el
  controlador actual; **cambiar la firma** para recibir `UsuarioAutenticado`
  sólo si se necesita, y ajustar controlador a `PeticionApi`.

**Esquema:** sin migraciones.

**Tests:** `tests/Feature/Personas/PersonasTest.php`
- CRUD feliz, paginación/meta y búsqueda.
- Duplicado por `documentId` en create y update → 409.
- Archive/restore y regla 400 al restaurar no archivada.
- Exclusion de archivadas en listado.
- Rol `PATIENT` → 403; sin JWT → 401; campo desconocido → 422 envelope.

---

### Fase 2 — Profesionales, Obras Sociales y Recursos

#### 2A. Profesionales (`/professionals`)

**Endpoints** (respetar orden: `admin` antes de `:id`):

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/professionals` | ADMIN, CLINIC_ADMIN, STAFF | `ClinicScope`; admin puede crear persona nueva; no-admin requiere clínica y persona de su clínica. |
| GET | `/professionals` | Público | Query `page`, `limit`, `search`, `clinicId`, `includeInactive`. Devuelve `{id, firstName, lastName, specialty}`. |
| GET | `/professionals/admin` | ADMIN, CLINIC_ADMIN, STAFF | Listado completo; no-admin exige scope → si falta, 404 `Resource not found`. |
| GET | `/professionals/admin/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Completo; no-admin valida clínica de `person.user.clinicId` → si no coincide, 404 `Professional not found`. |
| GET | `/professionals/{id}` | Público | Sólo perfil público; 404. |
| PATCH | `/professionals/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Parcial; valida persona/clínica; conflicto `documentId` → 409. |
| PATCH | `/professionals/{id}/deactivate` | ADMIN, CLINIC_ADMIN, STAFF | `isActive=false`, `deactivatedAt=now` si estaba null. |
| PATCH | `/professionals/{id}/reactivate` | ADMIN, CLINIC_ADMIN, STAFF | `isActive=true`, `deactivatedAt=null`. |

**DTO/validación (corregir `ProfesionalRequest`):**
- Crear: `personId?` uuid exists:persons; `firstName` req; `lastName` req;
  `documentId` req (el DTO NestJS lo marca requerido); `specialty` req string;
  `licenseNumber?`; `email?` email; `phone?`.
  - Ojo: si `personId` viene con persona existente, `firstName`/`lastName`/
    `documentId` igual son requeridos por el DTO de NestJS; replicar contrato o
    documentar si se relaja.
- Actualizar: todos opcionales; `isActive?` boolean (en NestJS el update general
  también acepta `isActive` y ajusta `deactivatedAt`).

**Reglas de negocio:**
- Crear con `personId`: debe existir (404); su `user.clinicId` debe coincidir
  con el scope si no es ADMIN (404 `Resource not found`).
- Crear sin `personId`: buscar por `documentId`; si no existe persona:
  - no-admin → 404 `Resource not found`;
  - admin sin `documentId` → 400 `documentId is required when creating a new professional without an existing Person record`;
  - admin crea `persons` con `firstName/lastName/documentId/email/phone`.
- Guardar `professionals` con `personId`, `specialty`, `licenseNumber`.
- `findAllAdmin`: admin usa `clinicId` del query/scope; no-admin siempre su scope.
- `findAll` admin: filtro `professional.isActive=true` salvo `includeInactive=true`;
  búsqueda por nombre/documento/especialidad; orden por apellido/nombre.
- `findAllPublic`: sin datos sensibles (no `documentId`/email/teléfono);
  `includeInactive` opcional; filtro `clinicId`: definir si se usa
  `daily_agendas.clinicId`/`time_slots.clinic_id` o `person.user.clinicId`
  (ver §1.5) y cubrir con test.
- Unicidad: `personId` y `licenseNumber` ya son únicos en tabla; mapear
  violación de unicidad a 409 (o prevalidar para SQLite).
- No se registra auditoría en NestJS para este módulo.

**Esquema:** sin cambios.

#### 2B. Obras Sociales / Health Insurances (`/health-insurances`)

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/health-insurances` | ADMIN, CLINIC_ADMIN, STAFF | `{name req, coverageDetails?}` → 201 |
| GET | `/health-insurances` | Público | `page`, `limit`, `search` por `name`; orden `name ASC`; `{data, meta}` |
| GET | `/health-insurances/{id}` | Público | 404 `HealthInsurance #{id} not found` |
| PATCH | `/health-insurances/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Parcial |
| DELETE | `/health-insurances/{id}` | ADMIN, CLINIC_ADMIN, STAFF | 409 `Health insurance is in use and cannot be deleted` si hay pacientes que la referencian |

**Validación (corregir `ObraSocialRequest`):** crear `name`
req string; `coverageDetails?` string. **Quitar** `type`/`clinicId` (no están
en el DTO NestJS). Update: ambos opcionales.

**Servicio:** `ObrasSocialesService` (nombre Laravel) replicando
`HealthInsurancesService`; `remove` puede prevalidar referencias en `patients`
(`healthInsuranceId`, `obraSocialId`, `prepagaId`) para dar 409 portable en
SQLite, además de capturar error de FK.

**Esquema:** reutiliza `health_insurances` (sin `updatedAt` en el contrato;
no agregarlo si se quiere respuesta idéntica).

#### 2C. Recursos (`/resources`)

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/resources` | ADMIN, CLINIC_ADMIN, STAFF | `{name, type, isAvailable?}`; default `isAvailable=true` |
| GET | `/resources` | ADMIN, CLINIC_ADMIN, STAFF | `page`, `limit`, `search` por `name` o `type`; orden `name ASC`; `{data, meta}` |
| GET | `/resources/{id}` | ADMIN, CLINIC_ADMIN, STAFF | 404 `Resource #{id} not found` |
| PATCH | `/resources/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Parcial |
| DELETE | `/resources/{id}` | ADMIN, CLINIC_ADMIN, STAFF | 409 si está en uso (FK `appointments.resourceId` en NestJS; en Laravel `appointments.resourceId` existe sin FK, validar citas que lo referencien) |

**Validación (corregir `RecursoRequest`):** `name` req string, `type` req
string (libre, no enum), `isAvailable?` boolean. Quitar `clinicId` ajeno al
DTO. Update: todos opcionales.

**Esquema:** migración `resources`:
`id uuid PK`, `name string`, `type string`, `isAvailable boolean default true`.
(La entidad NestJS no tiene timestamps; no hace falta agregarlos.)

**Tests Fase 2:**
- `ProfesionalesTest`: públicos vs admin (no filtra datos sensibles), paginación,
  búsqueda, `clinicId`/scope, create con persona existente y nueva, permisos
  no-admin, 404 cross-clinic, 409 documento/matrícula duplicada,
  deactivate/reactivate y `deactivatedAt`, validación.
- `ObrasSocialesTest`: CRUD, listado público, búsqueda, 409 delete en uso,
  roles en mutaciones y 401 sin token.
- `RecursosTest`: CRUD, default `isAvailable`, búsqueda por nombre/tipo,
  validación de campos desconocidos.

---

### Fase 3 — Tratamientos (`/treatments`)

**Endpoints canónicos** (auth JWT; sin `PATCH` porque NestJS no lo expone):

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/treatments` | ADMIN, CLINIC_ADMIN, STAFF | Crea plan; 201. |
| GET | `/treatments` | autenticado | Filtrado por rol/ownership y `ClinicScope`; paginado sólo si llegan `page`/`limit`, si no array. |
| GET | `/treatments/my` | autenticado | Alias de listado con filtro de paciente (mismo servicio). |
| GET | `/treatments/{id}` | autenticado | 404 `Tratamiento {id} no encontrado` si no existe o sin acceso al paciente. |
| GET | `/treatments/{id}/sessions` | autenticado | Sesiones por `treatmentId`, orden `sessionNumber ASC`. |

**Validación (corregir `TratamientoRequest`):** crear: `patientId` req uuid
exists, `professionalId` req uuid exists, `description` req string,
`totalSessions` req integer min 1, `startDate?` date, `clinicId?` uuid exists.
No exigir `status`/`endDate`. No hay endpoint update.

**Reglas de negocio:**
- `assertCanWriteClinicalRecord(usuario, patientId)`.
- Si el usuario es profesional y `professionalId` no es el suyo (y no es
  ADMIN) → 400 `No se puede crear un tratamiento a nombre de otro profesional`.
- Crear con `status=ACTIVE`, `startDate` = dto o fecha actual (`Y-m-d`).
- `clinicId = dto.clinicId ?? paciente.clinicId ?? clínica por defecto`.
- Auditoría `TREATMENT_CREATED` con `{treatmentId, patientId, totalSessions}`.
- Listado:
  - ADMIN: opcional filtro por `clinicId` del scope.
  - Profesional: sólo `prescribingProfessionalId = propio` (+ clinic scope).
  - STAFF no profesional: por clínica del scope.
  - Paciente: sólo `patientId = propio`; si no tiene paciente y pidió
    paginación → `{data: [], meta}` con total 0; si no paginación → `[]`.
- `findOne`: `assertCanAccessPatient(usuario, patient.id)`.
- Respuesta con relaciones `patient.person` y `prescribingProfessional.person`.
- `GET /:id/sessions` valida acceso con `findOne`.
- Integración con citas: `CitasService::registrarSesionTratamiento()` ya inserta
  `treatment_sessions` y marca `COMPLETED` al alcanzar `totalSessions`.
  Alinear con `recordCompletedSession` de NestJS: contar sólo sesiones
  `COMPLETED`, impedir sesiones sobre tratamiento no activo y respetar máximo;
  agregar tests de regresión en `CitasTest`/`TratamientosTest`.

**Esquema:** `treatments` y `treatment_sessions` ya existen.

**Tests:** `tests/Feature/Tratamientos/TratamientosTest.php`
- Crear como profesional propio / intento a nombre de otro (400) / admin.
- Clínica tomada del paciente o del body; scope no-admin.
- Listado por rol (admin, clinic admin, staff, profesional no tratante,
  paciente propio/ajeno), con y sin paginación.
- Detalle 404 por paciente ajeno; sesiones ordenadas y control de acceso.
- Auditoría `TREATMENT_CREATED` (verificar `audit_logs`).

---

### Fase 4 — Historias clínicas y Notas clínicas

Dos controladores/rutas separados, como en NestJS.

#### 4A. Historias clínicas (`/medical-histories`)

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/medical-histories` | ADMIN, CLINIC_ADMIN, STAFF | 409 si el paciente ya tiene historia activa (`El paciente {id} ya tiene una historia clínica activa`). |
| GET | `/medical-histories` | ADMIN, CLINIC_ADMIN, STAFF | Sólo activas (`archivedAt IS NULL`), orden `createdAt DESC`; filtra por pacientes legibles; incluye `patient.person`. |
| GET | `/medical-histories/my` | autenticado | Misma lógica de listado para paciente autenticado. |
| GET | `/medical-histories/{id}` | autenticado | 404; autorización de lectura; auditoría `MEDICAL_HISTORY_VIEWED`. |
| GET | `/medical-histories/patient/{patientId}` | autenticado | Busca activa por paciente; autorización; 404 `Medical history for patient {id} not found`. |
| PUT | `/medical-histories/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Actualiza campos mutables; auditoría `MEDICAL_HISTORY_UPDATED`. |
| DELETE | `/medical-histories/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Soft archive (`archivedAt`, `archivedByUserId`), 200/204 según envelope; auditoría `MEDICAL_HISTORY_ARCHIVED`. |

**Orden de rutas:** `/my` y `/patient/{patientId}` antes de `/{id}`.

**Validación (corregir `HistoriaClinicaRequest`):** crear: `patientId` req uuid
exists; `medicalRecordNumber?` max 50; `diagnosis?` string; `referringDoctor?`
max 200; `medicalReferralDocument?` max 255; `medicalHistory?` string.
**Quitar** `professionalId`, `status`, `clinicId` (no están en el DTO NestJS).
Update: mismos campos opcionales (el DTO `PartialType`, incluido `patientId`
opcional pero el servicio no lo reasigna; validar y documentar).

**Reglas:** `assertCanWriteClinicalRecord` / `assertCanReadClinicalRecord`;
listado filtra con `pacientesLegibles` (null para ADMIN); auditorías descritas.

**Esquema:** migración `medical_histories`:
`id uuid PK`, `medicalRecordNumber varchar(50) null`,
`diagnosis text null`, `referringDoctor varchar(200) null`,
`medicalReferralDocument varchar(255) null`, `medicalHistory text null`,
`patientId uuid` (FK patients cascade), `archivedAt timestamp null`,
`archivedByUserId uuid null`, `createdAt`, `updatedAt`.
Índices: `patientId`, `archivedAt`.

#### 4B. Notas clínicas (`/clinical-notes`)

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| POST | `/clinical-notes` | ADMIN, CLINIC_ADMIN, STAFF | Crea borrador (`signedAt=null`); 201. |
| GET | `/clinical-notes` | autenticado | Query `patientId?`; staff ve todas las de pacientes legibles; paciente sólo propias y firmadas. |
| GET | `/clinical-notes/my` | autenticado | Notas firmadas del paciente autenticado. |
| GET | `/clinical-notes/{id}` | autenticado | 404 si no existe/no legible; paciente no ve borradores (404); auditoría `CLINICAL_NOTE_VIEWED`. |
| PATCH | `/clinical-notes/{id}` | ADMIN, CLINIC_ADMIN, STAFF | Sólo si no está firmada; si firmada → 409 `La nota clínica ya está firmada y no puede modificarse`. |
| POST | `/clinical-notes/{id}/sign` | ADMIN, CLINIC_ADMIN, STAFF | 200; idempotente si ya firmada; setea `signedAt` y `signedByProfessionalId`; auditoría `CLINICAL_NOTE_SIGNED`. |

**Orden de rutas:** `/my` antes de `/{id}`.

**Validación (nueva `NotaClinicaRequest`):** crear: `patientId` req uuid
exists; `professionalId?` uuid exists; `appointmentId?` uuid exists;
`treatmentId?` uuid exists; `content` req string max 10000. Update: `content`
req string max 10000. El servicio además hace `trim` y rechaza vacío con 400
`El contenido de la nota no puede estar vacío`.

**Reglas de negocio:**
- `assertCanWriteClinicalRecord(usuario, patientId)`.
- Resolver `professionalId`: propio profesional del usuario o `dto.professionalId`;
  si no hay → 400 `Se requiere un profesional para crear la nota clínica`.
- Si el usuario es profesional y manda otro `professionalId` y no es ADMIN →
  400 `No se puede crear una nota a nombre de otro profesional`.
- `clinicId = clínica del paciente ?? clínica por defecto`.
- Listado:
  - `patientId` presente → `assertCanReadClinicalRecord`.
  - Staff: filtra por `pacienteId` y por `clinicId` del scope si existe;
    no-admin además restringe a `pacientesLegibles`.
  - No staff (paciente): fuerza `patientId = propio` y `signedAt IS NOT NULL`;
    si no tiene paciente → `[]`.
- `findOne`: autorización de lectura; si no es staff y no está firmada → 404.
- `update`: 409 si firmada; luego `assertCanWriteClinicalRecord`.
- `sign`: si ya firmada devuelve la misma; si no, `assertCanWriteClinicalRecord`;
  `signedByProfessionalId = profesional del usuario ?? null`; auditoría.
- Auditoría en create/update/sign/view.

**Esquema:** migración sobre `clinical_notes`: agregar `clinicId uuid null`
(para filas existentes; nuevo servicio siempre la completa), índice
`IDX_clinical_notes_clinicId`, y check de contenido no vacío compatible
SQLite/PostgreSQL (si se agrega vía `CHECK (length(trim(content)) > 0)`).

**Tests Fase 4:** `tests/Feature/HistoriasClinicas/HistoriasClinicasTest.php`
- Historia: alta, segunda activa 409, listado por roles/scope, `my`,
  `patient/{id}`, update, archive (excluida de listados), 404 sin acceso,
  auditorías.
- Notas: crear sin profesional 400, contenido vacío 400, paciente no ve
  borradores en detalle ni listado, firma setea campos y es idempotente,
  update de firmada 409, filtro por `patientId`, scope de clínica, auditorías.
- Mantener verdes los tests actuales de adjuntos.

---

### Fase 5 — Notificaciones (outbox y preferencias)

**Contrato NestJS** (reemplaza el CRUD actual `/notificaciones`):

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| GET | `/notifications/mine` | autenticado | Outbox donde `to = email del usuario`; `page`, `limit`; `{data, meta}`. |
| GET | `/notifications/preferences` | autenticado | Devuelve preferencia del usuario; si no existe, la crea con defaults `true/true/true`. |
| PATCH | `/notifications/preferences` | autenticado | Actualiza `emailEnabled?`, `appointmentReminders?`, `appointmentChanges?` (booleanos). |
| GET | `/notifications/outbox` | ADMIN, CLINIC_ADMIN | `page`, `limit`, `status?` (`PENDING/SENT/FAILED`), `search?` (ILIKE en `to`/`template`), scope `clinicId`; orden `createdAt DESC`; `{data, meta}`. |
| POST | `/notifications/outbox/retry-failed` | ADMIN, CLINIC_ADMIN | Reencola hasta 100 `FAILED` de la clínica del scope → `{retried}`; auditoría `NOTIFICATION_RETRIED` metadata `{scope: 'failed', retried}`. |
| POST | `/notifications/outbox/{id}/retry` | ADMIN, CLINIC_ADMIN | 404 `Outbox email {id} not found` si no existe o fuera de clínica; 400 si `SENT` (`Outbox email {id} was already sent and cannot be retried`); resetea `status=PENDING, attempts=0, nextAttemptAt=now, lastError=null`; auditoría `NOTIFICATION_RETRIED` metadata `{outboxId, template}`. |

**Validación:** nueva `OutboxQueryRequest` (status enum + paginación) y
`ActualizarPreferenciasRequest` (booleanos opcionales). Eliminar/archivar
`NotificacionRequest` y el `NotificacionesController` genérico si nada más lo
usa.

**Servicio:** `NotificacionesService` o extender `ServicioCorreoSaliente` con:
`listarMias(usuario, filtros)`, `obtenerOCrearPreferencias(userId)`,
`actualizarPreferencias(userId, datos)`, `listarOutbox(filtros, clinicId)`,
`reintentarOutbox(id, clinicId)`, `reintentarFallidos(limit, clinicId)`.
Reusar `email_outbox` y `notification_preferences` (ya existen).

**Pendiente opcional (fuera del contrato HTTP):** procesador de outbox
(equivalente a `outbox.processor` / `MailService` de NestJS) para pasar de
`PENDING` a `SENT`/`FAILED` con reintentos y comando artisan + cron. El
proyecto Laravel hoy sólo encola; incluir en la planificación de worker/cron
como subfase 5B si se requiere envío real.

**Escapes del contrato:** en NestJS `findOutbox` usa `search` con ILIKE para
`mine` pasando el email; en Laravel conviene `whereRaw('LOWER("to") = ?')`
para no matchear plantillas/parciales. Documentar la diferencia (mejora de
seguridad) y cubrir con test.

**Tests:** `tests/Feature/Notificaciones/NotificacionesTest.php`
- `mine` sólo propias y paginación.
- Preferencias get-or-create y patch parcial.
- Outbox: sólo ADMIN/CLINIC_ADMIN, filtros status/search, scope de clínica.
- Retry individual: 404/400, reseteo de campos, auditoría.
- Retry-failed: sólo FAILED, máximo 100, scope de clínica, `{retried}`.

---

### Fase 6 — Privacidad (`/privacy`)

Solo `ADMIN` (`verificar.rol:ADMIN`).

| Método | Ruta | Notas |
|---|---|---|
| GET | `/privacy/patients/{patientId}/export` | Export JSON completo; 404 `Paciente {id} no encontrado`; auditoría `DATA_EXPORTED` `{patientId, scope: 'patient'}`. |
| POST | `/privacy/patients/{patientId}/anonymize` | Body `{confirm: true}` obligatorio; si no, 422 con mensaje `confirm debe ser true para anonimizar`. Devuelve `{anonymized: true, patientId}`. |

**Export:** recolectar por `patientId`:
- `patient` (fila `patients`), `person` (`persons` por `patient.personId`),
- `appointments` (`patientId`, orden `createdAt DESC`),
- `treatments` (`patientId`, orden `createdAt DESC`),
- `treatmentSessions` (join `treatments` por `patientId`),
- `clinicalNotes` (`patientId`, orden `createdAt DESC`),
- `medicalHistories` (`patientId`, orden `createdAt DESC`).
Respuesta: `{exportedAt, patient, person, appointments, treatments,
treatmentSessions, clinicalNotes, medicalHistories}`.

**Anonymize (transacción):**
1. Buscar `patients` por id; si no existe → 404.
2. `personId`, `userId` de la persona.
3. Si hay `userId`:
   - `users`: `email = anon-{uuid}@anon.invalid`, `passwordHash=''`,
     `status='INACTIVE'`, `role='PATIENT'`, `roles='PATIENT'`,
     `tokenVersion = tokenVersion + 1`, `activationTokenHash/ExpiresAt = null`.
   - `refresh_tokens`: `revokedAt = now()` para tokens activos del usuario.
4. `persons`: `firstName='ANONIMIZADO'`, `lastName='ANONIMIZADO'`,
   `documentId='ANON-{uuid}'`, `birthDate=null`, `gender='NOT_SPECIFIED'`,
   `phone/email/address/emergencyContactName/emergencyContactPhone=null`,
   `archivedAt=now()`, `archivedByUserId=actor`.
5. `patients`: `archivedAt=now()`, `archivedByUserId=actor`.
6. Auditoría `DATA_ANONYMIZED` `{patientId, personId}` **después** del commit.

**Validación:** nueva `AnonimizacionRequest` con `confirm` req boolean +
regla `accepted`/`equals true` (mensaje exacto). El request actual con
`patientId`/`nivel`/`datosAAnonimizar` no corresponde al contrato.

**Rutas actuales:** eliminar `/privacidad` GET y `/privacidad/{id}/anonymize`;
si se requiere compatibilidad, alias a las canónicas.

**Tests:** `tests/Feature/Privacidad/PrivacidadTest.php`
- Export `ADMIN` con estructura esperada y 404.
- `CLINIC_ADMIN`/`STAFF`/`PATIENT` → 403.
- Anonymize exige `confirm: true` (422 si falta/false/tipo inválido).
- Verifica cambios en `users`, `persons`, `patients`, revocación de refresh
  tokens, `tokenVersion`, `archivedAt`.
- Auditorías `DATA_EXPORTED` y `DATA_ANONYMIZED`.

---

### Fase 7 — Reportes (`/reports`)

Roles `ADMIN, CLINIC_ADMIN, STAFF`; `AlcanceClinica` para `clinicId`.

| Método | Ruta | Query | Respuesta |
|---|---|---|---|
| GET | `/reports/absenteeism-abandonment` | `fechaInicio?`, `fechaFin?`, `professionalId?` | Array de ítems (ver abajo). |
| GET | `/reports/agenda-occupancy` | idem | `ReporteOcupacionAgenda`: `{totalCuposOfrecidos, cuposReservados, cuposOciosos, porcentajeOcupacion, porcentajeOciosidad, desglosePorKinesiologo:[{kinesiologoId, nombreCompleto, especialidad, turnosAsignados, turnosCompletados, turnosOciosos, capacidadTotal, porcentajeOcupacion}]}` |
| GET | `/reports/treatment-status-summary` | idem | `[{status, total, porcentaje}]` |

**Validación (corregir `ReporteRequest`):** sólo `fechaInicio?` date,
`fechaFin?` date, `professionalId?` uuid exists. **Quitar** `type` requerido,
`clinicId`, `patientId`.

**Item de ausentismo/abandono:**
`{pacienteId, nombrePaciente, dni, telefono, tipoInasistencia:
'AUSENTE_SIN_AVISO'|'ABANDONO_TRATAMIENTO', motivoODetalle,
ultimaSesionFecha (YYYY-MM-DD), sesionesRealizadas,
totalSesionesProgramadas, profesionalAsignado, tratamientoNombre}`.

**Reglas SQL (portables SQLite/PostgreSQL):**
- `AUSENTE_SIN_AVISO`: citas `status='NO_SHOW'`; rango por fecha del slot
  (`time_slots.date`, vía `time_slots` → `daily_agendas` si hubiera);
  filtros por `professionalId` y `appointments.clinicId`. Agrupar por
  paciente/tratamiento/profesional; `motivoODetalle` = `Registra {n} ausencia(s)
  sin aviso previo.` (con `COUNT` por grupo); `ultimaSesionFecha` = máxima fecha
  de agenda del grupo; `sesionesRealizadas` = count distinto de sesiones
  `COMPLETED` del tratamiento; total desde `treatments.totalSessions` (0 si null).
- `ABANDONO_TRATAMIENTO`: `treatments.status='ACTIVE'`, con al menos una sesión
  `COMPLETED` y menos que `totalSessions`; sin citas futuras activas
  (`status IN ('SCHEDULED','CONFIRMED')` con fecha >= hoy); filtros de fecha
  por `treatments.startDate`, profesional por `prescribingProfessionalId`,
  clínica por `treatments.clinicId`. `motivoODetalle` = `Abandono prematuro:
  {hechas} de {total} sesiones realizadas sin alta médica.`;
  `ultimaSesionFecha` = max `completedAt` o `startDate`.
- `agenda-occupancy`: capacidad = suma de `time_slots.maxCapacity` (revisar
  esquema Laravel: columna actual `capacity`; §1.3/§4 nota: en Laravel
  `time_slots` tiene `capacity`, no `maxCapacity`; usar `capacity` o agregar
  alias) por profesional en el rango con `daily_agendas`/`time_slots` y scope de
  clínica. Turnos: citas `status <> 'CANCELLED'` agrupadas por profesional,
  `turnosAsignados`, `turnosCompletados` (`status='COMPLETED'`). Cálculo de
  porcentajes con redondeo a 2 decimales; `cuposOciosos = max(0, capacidad -
  turnosAsignados)`.
- `treatment-status-summary`: agrupar `treatments` por `status` con filtros de
  `startDate`, profesional y clínica; `porcentaje` = total/totalGeneral * 100
  redondeado 2 decimales; 0 si totalGeneral=0.

**Importante:** validar nombres de columnas reales del esquema Laravel antes de
escribir SQL (p. ej. `time_slots.capacity` vs `maxCapacity` de NestJS;
`appointments.clinicId` existe; `daily_agendas.clinicId` existe). Implementar
con Query Builder y `CASE WHEN`/agregaciones portables, evitando
`::date`, `::uuid` y `FILTER` para que los tests en SQLite sean válidos.

**Tests:** `tests/Feature/Reportes/ReportesTest.php`
- Fixtures con clínicas A/B, profesionales, pacientes, slots, agendas, citas
  (`NO_SHOW`, `COMPLETED`, `CANCELLED`, futuras) y tratamientos/sesiones.
- Ausentismo y abandono: ítems esperados, filtros de fecha/profesional,
  aislamiento por clínica (no-admin no ve otra clínica).
- Ocupación: capacidad, reservados, ociosos, porcentajes y desglose.
- Resumen de tratamientos: totales y porcentajes.
- Validación de query y roles; 403/401.

---

### Fase 8 — Facturación (`/invoices` y `/invoices/billing-config`)

**Config a agregar:** `config/kinesiology.php` → `facturacion.enabled` leyendo
`ENABLE_INVOICING` (`filter_var(..., FILTER_VALIDATE_BOOLEAN)`). En NestJS
`setInvoicingEnabled` mantiene override en memoria; en Laravel definir si el
PATCH persiste en config/cache o mantiene override de proceso (documentar;
para paridad de tests, override en propiedad del servicio es aceptable, pero
persistencia en DB/cache es preferible en producción).

#### 8A. Billing Config (`/invoices/billing-config`)

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| GET | `/invoices/billing-config` | ADMIN, CLINIC_ADMIN | Get-or-create de la clínica del scope (o `X-Clinic-Id` para ADMIN). Si no hay `clinicId` → 400 `Se requiere clinicId`. Crea defaults: `condicionIva='MONOTRIBUTO'`, `puntoVenta=1`, `tipoComprobanteDefault='FACTURA_C'`, `conceptoDefault='Sesión de Kinesiología y Fisioterapia'`, `precioDefault=0`, `alicuotaIvaDefault=0`, `facturacionElectronicaHabilitada=true`, `modoAfip='HOMOLOGACION'`, `proximoNumeroFactura=1`, `mostrarDatosBancariosEnComprobante=true`, `razonSocial=''`, `cuit=''`. |
| POST | `/invoices/billing-config` | ADMIN, CLINIC_ADMIN | Body DTO completo (`clinicId` req + `razonSocial` req + `cuit` req + `condicionIva` req); 409 `Ya existe una configuración de facturación para la clínica {clinicId}. Use PUT para actualizar.` si ya existe. |
| PUT | `/invoices/billing-config/{clinicId}` | ADMIN, CLINIC_ADMIN | Update; si no existe, inserta (upsert) con `clinicId`; devuelve 200. |
| GET | `/invoices/billing-config/{clinicId}` | ADMIN, CLINIC_ADMIN | Devuelve config o `null`. |
| DELETE | `/invoices/billing-config/{clinicId}` | ADMIN, CLINIC_ADMIN, STAFF | 404 `Configuración de facturación no encontrada para la clínica {clinicId}` si no existe. |

**Validación:** corregir `BillingConfigRequest` para incluir `clinicId`
(create), `condicionIva` req, `condicionIva` enum, `puntoVenta` 1..9999,
`alicuotaIvaDefault` numérico, y campos bancarios/leyenda (`banco`,
`tipoCuenta`, `titularCuenta`, `cbu`, `aliasCbu`, `leyendaPie`,
`mostrarDatosBancariosEnComprobante`). Update: PartialType (todos opcionales,
incluido `clinicId` pero el servicio fuerza el target).
Respuesta con `fechaInicioActividades` formateada `YYYY-MM-DD` o null y todos
los campos camelCase listados en `BillingConfigResponseDto`.

**Reglas:** todas las operaciones validan acceso a la clínica
(`AlcanceClinica`/`assertClinicAccess`). Para no-admin el scope siempre es su
clínica; para ADMIN puede venir por `X-Clinic-Id` o por path/body.

#### 8B. Invoices y pagos

| Método | Ruta | Roles | Notas |
|---|---|---|---|
| GET | `/invoices/config/status` | ADMIN, CLINIC_ADMIN, STAFF | `{enabled: bool}`. |
| PATCH | `/invoices/config/status` | ADMIN, CLINIC_ADMIN | Body `{enabled: bool}` → `{enabled}`. |
| POST | `/invoices` | ADMIN, CLINIC_ADMIN, STAFF | Crear factura; requiere `ENABLE_INVOICING=true`. 201 con relaciones `patient.person`, `items`, `payments`. |
| GET | `/invoices` | ADMIN, CLINIC_ADMIN, STAFF | Query `from?`, `to?`, `page?`, `limit?`; filtro por clínica del scope; orden `createdAt DESC`; devuelve array (no meta). |
| GET | `/invoices/{id}` | ADMIN, CLINIC_ADMIN, STAFF | 404 `Factura {id} no encontrada`; filtra por clínica del usuario y valida acceso. |
| PATCH | `/invoices/{id}/cancel` | ADMIN, CLINIC_ADMIN, STAFF | Cancela; 400 si `CANCELLED` (`Factura {id} ya está cancelada`) o `PAID` (`No se puede cancelar una factura ya pagada`). |
| POST | `/invoices/{id}/payment` | ADMIN, CLINIC_ADMIN, STAFF | Registra pago; body `method|paymentMethod` (CASH/CARD/TRANSFER/INSURANCE), `amount`, `reference|referenceNumber`. |
| POST | `/invoices/{id}/pay` | ADMIN, CLINIC_ADMIN, STAFF | Alias de `/payment`. |

**Orden de rutas:** `config/status` y `billing-config` antes de `/{id}`.

**Validación:**
- `InvoiceRequest` (corregir): `patientId` req uuid exists; `clinicId?` uuid
  exists; `items` req array min 1 con `items.*.description` req string,
  `items.*.quantity` required numeric min 1, `items.*.unitPrice` required
  numeric min 0; `paymentMethod?` string.
  Quitar `status`, `isElectronic` (los setea el servicio). Validar mensajes
  propios si items vacío/cantidad/precio inválidos.
- `RecordPaymentRequest` (nueva): `method?`/`paymentMethod?` enum; `amount`
  req numeric min 0.01; `reference?`/`referenceNumber?` string. Alias en
  controlador: `method ?? paymentMethod ?? 'CASH'`, `reference ?? referenceNumber`.
- `SetInvoicingStatusRequest`: `enabled` req boolean.

**Reglas de negocio de creación:**
- Si `!enabled` → 400 `Facturación deshabilitada. Active ENABLE_INVOICING para usar este módulo.`
- Ítems no vacío; cada `quantity > 0` (400 `La cantidad de cada ítem debe ser mayor a cero`), `unitPrice >= 0` (400 `El precio unitario de cada ítem no puede ser negativo`).
- `patientClinicId = clinicaDePaciente`; `clinicId = scope ?? dto.clinicId ?? user.clinicId ?? patientClinicId`.
- `assertClinicAccess(usuario, clinicId)`.
- Si `patientClinicId` y `clinicId` y difieren → 400 `El paciente no pertenece a la clínica indicada`.
- Transacción: `subtotal = sum(quantity*unitPrice)`, `taxAmount=0`,
  `total=subtotal+taxAmount`, `status='ISSUED'`, `isElectronic=false`;
  insertar items; si `paymentMethod` presente y `!== 'CASH'`, crear pago
  `PENDING` por `total`; devolver factura con relaciones.

**Listado:** filtro de clínica (scope o `user.clinicId`; si no hay, sin filtro
para ADMIN), rango de fechas sobre `createdAt` con zona `-03:00`:
`from` → `>= from T00:00:00-03:00`, `to` → `<= to T23:59:59.999-03:00`,
ambos → BETWEEN. `limit` y `page` opcionales; orden `createdAt DESC`.

**Detalle:** 404 si no existe; si el usuario tiene `clinicId`, restringe a esa
clínica; luego `assertClinicAccess`.

**Cancelar:** transacción con lock pesimista; 404; acceso; reglas de estado;
setea `CANCELLED`; devuelve factura.

**Registrar pago:** transacción con lock de factura; 404; `assertClinicAccess`;
400 si `CANCELLED` o `PAID`; `amount > 0`; sumar pagos `COMPLETED` existentes;
`remaining = max(0, total - alreadyPaid)`; si `amount > remaining` → 400
`El monto ({amount}) excede el saldo pendiente de la factura ({remaining})`;
insertar pago `COMPLETED`; si `alreadyPaid + amount >= total` →
factura `PAID`; devolver pago.

**Esquema:** migración nueva:
- `invoices`: `id uuid PK`, `clinicId uuid null` FK clinics, `patientId uuid`
  FK patients, `status varchar(20) default 'ISSUED'`, `subtotal decimal(10,2)
  default 0`, `taxAmount decimal(10,2) default 0`, `total decimal(10,2)
  default 0`, `cae varchar(100) null`, `caeExpirationAt timestamp null`,
  `isElectronic boolean default false`, `createdAt`, `updatedAt`.
  Índices: `clinicId`, `patientId`, `status`.
- `invoice_items`: `id uuid PK`, `invoiceId uuid` FK invoices cascade,
  `description varchar(255)`, `quantity integer`, `unitPrice decimal(10,2)`,
  `total decimal(10,2)`, `createdAt`. Índice `invoiceId`.
- `payments`: `id uuid PK`, `invoiceId uuid` FK invoices cascade,
  `method varchar(32)`, `amount decimal(10,2)`, `status varchar(32) default
  'PENDING'`, `reference varchar(100) null`, `createdAt`. Índices `invoiceId`,
  `status`.
- En SQLite `decimal` se almacena como numérico; castear a float en respuestas
  como hace TypeORM. Precisión: usar strings/BCMath o redondeo consistente.

**Tests:** `tests/Feature/Facturacion/FacturacionTest.php`
- Billing config: get-or-create defaults, create 201/409, PUT upsert/update,
  GET por clínica/null, DELETE/404; roles y acceso entre clínicas; `clinicId`
  faltante → 400; validación.
- Config status: GET con `ENABLE_INVOICING` false/true; PATCH roles y efecto.
- Facturas: crear con/sin `ENABLE_INVOICING`; validaciones de items; cálculo
  de subtotal/total; pago pendiente para método no CASH y ausencia para CASH;
  paciente de otra clínica → 400; scope de clínica; listado con `from`/`to`/
  paginación y orden; detalle 404/cross-clinic.
- Cancelación: estados y reglas.
- Pagos: parcial (queda ISSUED), total (pasa a PAID), excedente → 400, factura
  cancelada/pagada → 400, monto <= 0 → 400, alias `/pay`, `reference`.
- Sin auditoría en NestJS para facturación (no exigirla; opcional documentar).

---

## 5. Migraciones a crear (resumen)

1. `2026_12_17_000005_crear_resources.php` — tabla `resources`.
2. `2026_12_17_000006_crear_medical_histories.php` — tabla `medical_histories`.
3. `2026_12_17_000007_notas_clinicas_clinica.php` — `clinical_notes.clinicId` +
   índice + check `length(trim(content)) > 0`.
4. `2026_12_17_000008_crear_facturacion.php` — tablas `invoices`,
   `invoice_items`, `payments`.
5. `config/kinesiology.php` — bloque `facturacion.enabled` con `ENABLE_INVOICING`.

Todas deben ser compatibles con PostgreSQL y con SQLite en memoria
(`RefreshDatabase`), evitando SQL específico de motor en migraciones.

---

## 6. Criterios de aceptación por fase

- `php vendor/bin/phpunit --no-coverage` en verde (nuevos tests incluidos,
  sin romper los 131 existentes).
- Cada endpoint nuevo valida con `PeticionApi` (campos desconocidos → 422) y
  respeta el envelope de errores existente.
- Roles y scope de clínica cubiertos por tests (incluyendo 401/403/404).
- Auditoría registrada donde el contrato NestJS la define.
- Al finalizar la Fase 8 y la Fase 9:
  - `php artisan route:list` exitoso (sin clases inexistentes).
  - Inventario de rutas Laravel vs controladores NestJS sin endpoints
    faltantes del alcance acordado (documentar explícitamente los residuales
    de agenda: `daily-agenda`, `holiday`, `time-slot`, `weekly-schedule`).
  - Stubs eliminados (`PersonasService`, controladores genéricos de
    notificaciones/privacidad/reportes).

---

## 7. Riesgos y decisiones a confirmar antes de implementar

1. **Rutas en español vs inglés**: confirmar si se eliminan `/personas`,
   `/profesionales`, `/obras-sociales`, `/recursos`, `/tratamientos`,
   `/historias-clinicas`, `/notificaciones`, `/privacidad`, `/reportes` o se
   mantienen como alias deprecados.
2. **Obras sociales**: confirmar uso definitivo de `/health-insurances` y
   tabla `health_insurances` (el módulo Laravel se llama `ObrasSociales`).
3. **Profesionales públicos por clínica**: definir equivalente de
   `DoctorScheduleTemplate` (`daily_agendas`/`time_slots` vs
   `person.user.clinicId`).
4. **Notificaciones reales**: confirmar si el alcance incluye el procesador de
   `email_outbox` (worker/cron) o sólo la API de consulta/reintento/preferencias.
5. **Facturación**: confirmar persistencia del toggle `ENABLE_INVOICING`
   (config/env vs DB/cache) y si se requiere integración AFIP real o sólo
   modelo/estado (NestJS hoy no emite comprobante electrónico).
6. **Reportes**: confirmar columnas reales de capacidad en Laravel
   (`time_slots.capacity` vs `maxCapacity`) y el criterio de "abandono" con
   `treatment_sessions` ya existentes.
