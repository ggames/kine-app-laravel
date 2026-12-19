# Fase 9 — Inventario de migración (Laravel)

Fecha: 2026-12-19  
Base: `kinesiology-scheduler` (NestJS) → `kinesiology-scheduler-laravel` (Laravel 12, arquitectura hexagonal)

## Verificación

- `php vendor/bin/phpunit --no-coverage`: **OK (170 tests, 1706 assertions)**
- `php artisan route:list --except-vendor`: **OK (184 rutas)**

## Módulos migrados (alcance del plan)

| Módulo | Estado | Rutas canónicas (alias) | Notas |
|---|---|---|---|
| Auth | Ya migrado | `/auth/*` | Sin cambios de fase 9. |
| Users/Admin | Ya migrado | `/users/*` | Sin cambios de fase 9. |
| Personas | Migrado Fase 1 | `/persons`, `/personas` | Contrato CRUD + paginación/filtros. |
| Profesionales | Migrado Fase 2 | `/professionals`, `/profesionales` | Incluye `/specialties`, `/me`, `/agenda/*`. |
| Obras sociales | Migrado Fase 2 | `/health-insurances`, `/obras-sociales` | Tabla Laravel: `health_insurances`. |
| Recursos | Migrado Fase 2 | `/resources`, `/recursos` | Tabla `resources`. |
| Tratamientos | Migrado Fase 3 | `/treatments`, `/tratamientos` | Integrado con citas/sesiones/auditoría. |
| Historias clínicas | Migrado Fase 4 | `/medical-histories`, `/historias-clinicas` | Auditoría y scope clínico. |
| Notas clínicas | Migrado Fase 4 | `/clinical-notes`, `/notas-clinicas` | Borrador/firmada, privacidad por paciente firmado. |
| Notificaciones | Migrado Fase 5 | `/notifications/*`, `/notificaciones/*` | Mine, preferencias, outbox, retry/retry-failed. |
| Privacidad | Migrado Fase 6 | `/privacy/patients/{id}/*`, `/privacidad/...` | Export + anonymize (ADMIN). |
| Reportes | Migrado Fase 7 | `/reports/*`, `/reportes/*` | Absentismo/abandono, ocupación, resumen tratamientos. |
| Facturación | Migrado Fase 8 | `/invoices/*` | Billing config + facturas + pagos + status. |

## Inventario de paridad (NestJS → Laravel)

### Cubierto

- `auth`: login/refresh/logout/me/register/pending-activations/activate/resend-activation/password-reset (según implementación existente).
- `users` y `admin/users`: endpoints existentes en Laravel.
- `persons`: CRUD paginado.
- `professionals`: listado público/paginado, `me`, CRUD admin/clinic-admin, agenda/slots (`/professionals/me/agenda`, `/professionals/{id}/agenda`, `/professionals/{id}/agenda/slots`) y `specialties`.
- `health-insurances`: CRUD + filtros/paginación.
- `resources`: CRUD + filtros/paginación.
- `treatments`: crear, listar, my, detalle, sesiones.
- `medical-histories`: crear, listar, my, por paciente, detalle, actualizar, archivar.
- `clinical-notes`: crear, listar, my, detalle, actualizar borrador, firmar.
- `notifications`: `mine`, `preferences` GET/PATCH, `outbox` GET, `outbox/retry-failed`, `outbox/{id}/retry`.
- `privacy`: `patients/{patientId}/export`, `patients/{patientId}/anonymize`.
- `reports`: `absenteeism-abandonment`, `agenda-occupancy`, `treatment-status-summary`.
- `invoices`: `config/status` GET/PATCH, `billing-config` CRUD, facturas list/create/detail/cancel, pagos `payment` + alias `pay`.
- `appointments`, `agenda`, `clinic`, `pacientes`, `attachments`: ya presentes en el proyecto Laravel (fuera del delta principal de fases 1-8, se mantuvieron verdes).

### Residuales de agenda (completados)

Se migraron también los endpoints residuales de agenda:

- `/daily-agenda` (listado, detalle, eliminación)
- `/holiday` (listado público paginado, detalle, crear/actualizar/eliminar con roles)
- `/time-slot` (listado, `by-date`, aliases `slots`/`api/slots`, CRUD, actualización de capacidad por slot/agenda/global)
- `/weekly-schedule` (CRUD con scope de clínica)

Notas:
- Se agregó migración `2026_12_17_000009_crear_horarios_semanales_y_feriados.php` para `weekly_schedules`, `holidays` y `time_slots.weeklyScheduleId`.
- La funcionalidad existente de `/agenda/*` se mantiene intacta.

## Limpieza realizada en Fase 9

- Eliminados stubs/valores de dominio no usados:
  - `app/Modulos/Privacidad/Dominio/Valores/AnonimizacionNivel.php`
  - `app/Modulos/Reportes/Dominio/Valores/EstadoCita.php`
  - `app/Modulos/Facturacion/Dominio/Valores/ModoAfip.php`
  - `app/Modulos/Facturacion/Dominio/Valores/TipoComprobante.php`
- Eliminado request obsoleto de notificaciones (Fase 5): `NotificacionRequest.php`.
- Controladores/servicios de Notificaciones, Privacidad, Reportes y Facturación reemplazados por implementaciones reales.

## Residual 3 — Outbox real (completado)

- Comando: `sistema:procesar-outbox-correos --limit=10` (`app/Console/Commands/ComandoProcesarOutboxCorreos.php`).
- Servicio: `app/Compartido/Infraestructura/Correo/ProcesadorOutboxCorreos.php` + `PlantillasCorreo.php`.
- Scheduler: cada minuto (`withoutOverlapping`) en `routes/console.php`.
- Comportamiento: reclama pendientes vencidos (`PENDING`/`SENDING` stale recovery), envía con Laravel Mail cuando `kinesiology.mail.enabled=true`, marca `SENT` (limpia payload), o reintenta/falla con backoff (`max_attempts`, `nextAttemptAt`).
- Preferencias: `activation` y `reset-password` siempre se envían; `welcome` y notificaciones de turno respetan `notification_preferences` (`emailEnabled`, `appointmentReminders`, `appointmentChanges`). Si una preferencia bloquea, se marca `FAILED` con motivo explícito.

## Decisiones / pendientes no bloqueantes

- **Facturación**: `ENABLE_INVOICING` se lee por config; el toggle PATCH usa override en memoria (suficiente para paridad de API/tests). Si se requiere persistencia cross-process, mover a DB/cache.
- **Aliases en español**: se conservaron alias de compatibilidad en módulos migrados (personas/profesionales/obras-sociales/recursos/tratamientos/historias/notas/notificaciones/privacidad/reportes) para transición segura.
- **Reportes**: SQL portable para SQLite/PostgreSQL; se usa `time_slots.capacity` y `COALESCE(daily_agendas.date, time_slots.date)`.
- **Producción**: validar migraciones y smoke tests contra PostgreSQL real; configurar mailer (`MAIL_*` / `kinesiology.mail.enabled`) y ejecutar scheduler (`php artisan schedule:work` o cron del sistema).
