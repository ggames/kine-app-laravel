<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (without /api prefix, compatible with NestJS project)
|--------------------------------------------------------------------------
*/

Route::middleware('limite.tasa:5,60')->group(function (): void {
    Route::post('/auth/login', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'login']);
    Route::post('/auth/register-patient', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'registrarPaciente']);
    Route::post('/auth/register', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'registrar']);
    Route::post('/auth/activate-account', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'activarCuenta']);
    Route::post('/auth/forgot-password', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'olvidarContrasena']);
});

Route::middleware('limite.tasa:10,60')->group(function (): void {
    Route::post('/auth/refresh', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'refrescar']);
    Route::post('/auth/refresh-token', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'refrescarAlias']);
    Route::post('/auth/reset-password', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'restablecerContrasena']);
    Route::post('/auth/register-professional', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'registrarProfesional'])
        ->middleware(['autenticar.jwt', 'verificar.rol:ADMIN']);
});

Route::middleware('autenticar.jwt')->group(function (): void {
    Route::post('/auth/logout', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'logout']);
    Route::post('/auth/logout-all', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'logoutAll'])
        ->middleware('limite.tasa:5,60');
    Route::get('/auth/profile', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'obtenerPerfil']);
    Route::patch('/auth/profile', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'actualizarPerfil']);
    Route::post('/auth/change-password', [\App\Modulos\Autenticacion\Infraestructura\Http\ControladorAutenticacion::class, 'cambiarContrasena']);
});

Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN'])->group(function (): void {
    Route::get('/users', [\App\Modulos\Usuarios\Infraestructura\Http\ControladorUsuarios::class, 'index']);
    Route::post('/users', [\App\Modulos\Usuarios\Infraestructura\Http\ControladorUsuarios::class, 'store']);
    Route::get('/users/{id}', [\App\Modulos\Usuarios\Infraestructura\Http\ControladorUsuarios::class, 'show']);
    Route::patch('/users/{id}', [\App\Modulos\Usuarios\Infraestructura\Http\ControladorUsuarios::class, 'update']);
    Route::post('/users/{id}/revoke-sessions', [\App\Modulos\Usuarios\Infraestructura\Http\ControladorUsuarios::class, 'revokeSessions']);
});

Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN'])->group(function (): void {
    Route::get('/audit-logs', [\App\Modulos\Auditoria\Infraestructura\Http\ControladorAuditoria::class, 'listar']);
    Route::get('/audit-logs/export', [\App\Modulos\Auditoria\Infraestructura\Http\ControladorAuditoria::class, 'exportar']);
});

// Health module routes
Route::get('/health/check', [\App\Modulos\Health\Infraestructura\Http\Controladores\HealthController::class, 'check']);

// Metrics module routes (public, validan token en encabezado)
Route::get('/metrics', [\App\Modulos\Metrics\Infraestructura\Http\Controladores\MetricsController::class, 'render']);

// Personas module routes (canónicas /persons + alias deprecado /personas)
Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
    ->group(function (): void {
        foreach (['persons', 'personas'] as $prefijo) {
            Route::prefix($prefijo)->group(function (): void {
                $controlador = \App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class;
                Route::get('/', [$controlador, 'index']);
                Route::post('/', [$controlador, 'store']);
                Route::get('/{id}', [$controlador, 'show']);
                Route::match(['put', 'patch'], '/{id}', [$controlador, 'update']);
                Route::patch('/{id}/archive', [$controlador, 'archive']);
                Route::patch('/{id}/restore', [$controlador, 'restore']);
                Route::delete('/{id}', [$controlador, 'remove']);
            });
        }
    });

// Profesionales module routes (canónicas /professionals + alias deprecado /profesionales)
$controladorProfesionales = \App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class;
foreach (['professionals', 'profesionales'] as $prefijo) {
    Route::get('/'.$prefijo, [$controladorProfesionales, 'index']);
    Route::get('/'.$prefijo.'/{id}', [$controladorProfesionales, 'show'])->where('id', '[0-9a-fA-F-]{36}');
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorProfesionales): void {
            Route::get('/admin', [$controladorProfesionales, 'adminIndex']);
            Route::get('/admin/{id}', [$controladorProfesionales, 'adminShow']);
            Route::post('/', [$controladorProfesionales, 'store']);
            Route::patch('/{id}', [$controladorProfesionales, 'actualizar']);
            Route::patch('/{id}/deactivate', [$controladorProfesionales, 'desactivar']);
            Route::patch('/{id}/reactivate', [$controladorProfesionales, 'reactivar']);
        });
}

// Obras Sociales / Health Insurances module routes
$controladorObrasSociales = \App\Modulos\ObrasSociales\Infraestructura\Http\Controladores\ObraSocialesController::class;
foreach (['health-insurances', 'obras-sociales'] as $prefijo) {
    Route::get('/'.$prefijo, [$controladorObrasSociales, 'index']);
    Route::get('/'.$prefijo.'/{id}', [$controladorObrasSociales, 'show'])->where('id', '[0-9a-fA-F-]{36}');
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorObrasSociales): void {
            Route::post('/', [$controladorObrasSociales, 'store']);
            Route::patch('/{id}', [$controladorObrasSociales, 'actualizar']);
            Route::delete('/{id}', [$controladorObrasSociales, 'destroy']);
        });
}

// Recursos module routes (canónicas /resources + alias deprecado /recursos)
$controladorRecursos = \App\Modulos\Recursos\Infraestructura\Http\Controladores\RecursosController::class;
foreach (['resources', 'recursos'] as $prefijo) {
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorRecursos): void {
            Route::get('/', [$controladorRecursos, 'index']);
            Route::post('/', [$controladorRecursos, 'store']);
            Route::get('/{id}', [$controladorRecursos, 'show']);
            Route::patch('/{id}', [$controladorRecursos, 'actualizar']);
            Route::delete('/{id}', [$controladorRecursos, 'destroy']);
        });
}

// Tratamientos module routes (canónicas /treatments + alias deprecado /tratamientos)
$controladorTratamientos = \App\Modulos\Tratamientos\Infraestructura\Http\Controladores\TratamientosController::class;
foreach (['treatments', 'tratamientos'] as $prefijo) {
    Route::middleware('autenticar.jwt')
        ->prefix($prefijo)
        ->group(function () use ($controladorTratamientos): void {
            Route::get('/', [$controladorTratamientos, 'index']);
            Route::get('/my', [$controladorTratamientos, 'mine']);
            Route::get('/{id}', [$controladorTratamientos, 'show']);
            Route::get('/{id}/sessions', [$controladorTratamientos, 'sessions']);
        });
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorTratamientos): void {
            Route::post('/', [$controladorTratamientos, 'store']);
        });
}

// Historias clínicas y Notas clínicas module routes (canónicas + alias deprecados)
$controladorHistorias = \App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\HistoriasClinicasController::class;
$controladorNotas = \App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\NotasClinicasController::class;

foreach (['medical-histories', 'historias-clinicas'] as $prefijo) {
    Route::middleware(['autenticar.jwt'])
        ->prefix($prefijo)
        ->group(function () use ($controladorHistorias): void {
            Route::get('/my', [$controladorHistorias, 'mine']);
            Route::get('/patient/{patientId}', [$controladorHistorias, 'byPatient']);
            Route::get('/{id}', [$controladorHistorias, 'show']);
        });

    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorHistorias): void {
            Route::get('/', [$controladorHistorias, 'index']);
            Route::post('/', [$controladorHistorias, 'store']);
            Route::put('/{id}', [$controladorHistorias, 'update']);
            Route::delete('/{id}', [$controladorHistorias, 'destroy']);
        });
}

foreach (['clinical-notes', 'notas-clinicas'] as $prefijo) {
    Route::middleware(['autenticar.jwt'])
        ->prefix($prefijo)
        ->group(function () use ($controladorNotas): void {
            Route::get('/my', [$controladorNotas, 'mine']);
            Route::get('/', [$controladorNotas, 'index']);
            Route::get('/{id}', [$controladorNotas, 'show']);
        });

    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorNotas): void {
            Route::post('/', [$controladorNotas, 'store']);
            Route::patch('/{id}', [$controladorNotas, 'update']);
            Route::post('/{id}/sign', [$controladorNotas, 'sign']);
        });
}

// Notificaciones module routes (canónicas /notifications + alias deprecado /notificaciones)
$controladorNotificaciones = \App\Modulos\Notificaciones\Infraestructura\Http\Controladores\NotificacionesController::class;
foreach (['notifications', 'notificaciones'] as $prefijo) {
    Route::middleware('autenticar.jwt')
        ->prefix($prefijo)
        ->group(function () use ($controladorNotificaciones): void {
            Route::get('/mine', [$controladorNotificaciones, 'mine']);
            Route::get('/preferences', [$controladorNotificaciones, 'preferences']);
            Route::patch('/preferences', [$controladorNotificaciones, 'updatePreferences']);
        });

    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN'])
        ->prefix($prefijo.'/outbox')
        ->group(function () use ($controladorNotificaciones): void {
            Route::get('/', [$controladorNotificaciones, 'outbox']);
            Route::post('/retry-failed', [$controladorNotificaciones, 'retryFailed']);
            Route::post('/{id}/retry', [$controladorNotificaciones, 'retry']);
        });
}

// Privacidad module routes (canónicas /privacy + alias deprecado /privacidad)
$controladorPrivacidad = \App\Modulos\Privacidad\Infraestructura\Http\Controladores\PrivacidadController::class;
foreach (['privacy', 'privacidad'] as $prefijo) {
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN'])
        ->prefix($prefijo.'/patients')
        ->group(function () use ($controladorPrivacidad): void {
            Route::get('/{patientId}/export', [$controladorPrivacidad, 'export']);
            Route::post('/{patientId}/anonymize', [$controladorPrivacidad, 'anonymize']);
        });
}

// Reportes module routes (canónicas /reports + alias deprecado /reportes)
$controladorReportes = \App\Modulos\Reportes\Infraestructura\Http\Controladores\ReportesController::class;
foreach (['reports', 'reportes'] as $prefijo) {
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])
        ->prefix($prefijo)
        ->group(function () use ($controladorReportes): void {
            Route::get('/absenteeism-abandonment', [$controladorReportes, 'absenteeismAbandonment']);
            Route::get('/agenda-occupancy', [$controladorReportes, 'agendaOccupancy']);
            Route::get('/treatment-status-summary', [$controladorReportes, 'treatmentStatusSummary']);
        });
}


// Pacientes module routes (canónicas /patients + alias /pacientes)
$controladorPacientes = \App\Modulos\Pacientes\Infraestructura\Http\Controladores\PacientesController::class;
foreach (['patients', 'pacientes'] as $prefijo) {
    Route::middleware(['autenticar.jwt'])->prefix($prefijo)->group(function () use ($controladorPacientes): void {
        Route::get('/me', [$controladorPacientes, 'me']);

        Route::middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF')->group(function () use ($controladorPacientes): void {
            Route::post('/', [$controladorPacientes, 'store']);
            Route::get('/', [$controladorPacientes, 'index']);
            Route::get('/{id}/archived', [$controladorPacientes, 'archived']);
            Route::get('/{id}', [$controladorPacientes, 'show']);
            Route::patch('/{id}/archive', [$controladorPacientes, 'archive']);
            Route::patch('/{id}/restore', [$controladorPacientes, 'restore']);
            Route::patch('/{id}', [$controladorPacientes, 'update']);
        });
    });
}

// Residual agenda routes (NestJS parity): daily-agenda, holiday, time-slot, weekly-schedule
$dailyAgendaController = \App\Modulos\Agenda\Infraestructura\Http\Controladores\DailyAgendaController::class;
Route::middleware(['autenticar.jwt'])->prefix('daily-agenda')->group(function () use ($dailyAgendaController): void {
    Route::get('/', [$dailyAgendaController, 'index']);
    Route::get('/{id}', [$dailyAgendaController, 'show']);
    Route::delete('/{id}', [$dailyAgendaController, 'destroy'])->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
});

$holidayController = \App\Modulos\Agenda\Infraestructura\Http\Controladores\HolidayController::class;
Route::prefix('holiday')->group(function () use ($holidayController): void {
    Route::get('/', [$holidayController, 'index']);
    Route::get('/{id}', [$holidayController, 'show']);
    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])->group(function () use ($holidayController): void {
        Route::post('/', [$holidayController, 'store']);
        Route::put('/{id}', [$holidayController, 'update']);
        Route::delete('/{id}', [$holidayController, 'destroy']);
    });
});

$timeSlotController = \App\Modulos\Agenda\Infraestructura\Http\Controladores\TimeSlotController::class;
Route::prefix('time-slot')->group(function () use ($timeSlotController): void {
    Route::get('/', [$timeSlotController, 'index']);
    Route::get('/by-date', [$timeSlotController, 'byDate']);
    Route::get('/slots', [$timeSlotController, 'byDate']);
    Route::get('/api/slots', [$timeSlotController, 'byDate']);

    Route::middleware(['autenticar.jwt', 'verificar.rol:ADMIN,CLINIC_ADMIN,STAFF'])->group(function () use ($timeSlotController): void {
        Route::match(['patch', 'put'], '/capacity/global', [$timeSlotController, 'updateGlobalCapacity']);
        Route::match(['patch', 'put'], '/agenda/{agendaId}/capacity', [$timeSlotController, 'updateAgendaCapacity']);
        Route::match(['patch', 'put'], '/{id}/capacity', [$timeSlotController, 'updateCapacity']);
        Route::post('/', [$timeSlotController, 'store']);
        Route::match(['put', 'patch'], '/{id}', [$timeSlotController, 'update']);
        Route::delete('/{id}', [$timeSlotController, 'destroy']);
    });

    Route::get('/{id}', [$timeSlotController, 'show']);
});

$weeklyScheduleController = \App\Modulos\Agenda\Infraestructura\Http\Controladores\WeeklyScheduleController::class;
Route::middleware(['autenticar.jwt'])->prefix('weekly-schedule')->group(function () use ($weeklyScheduleController): void {
    Route::get('/', [$weeklyScheduleController, 'index']);
    Route::get('/{id}', [$weeklyScheduleController, 'show']);
    Route::middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF')->group(function () use ($weeklyScheduleController): void {
        Route::post('/', [$weeklyScheduleController, 'store']);
        Route::put('/{id}', [$weeklyScheduleController, 'update']);
        Route::delete('/{id}', [$weeklyScheduleController, 'destroy']);
    });
});
// Agenda module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('agenda')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'index']);
        Route::post('/', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'store'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::get('verificar', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'verificarDisponibilidad']);
        Route::get('{agendaId}/slots', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'slots']);
        Route::post('generate-rolling-window', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'generateRollingWindow'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::post('professionals/{professionalId}/generate', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'generateForProfessional'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::match(['patch', 'put'], 'capacity/global', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'updateGlobalCapacity'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::match(['patch', 'put'], '{agendaId}/capacity', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'updateAgendaCapacity'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::match(['patch', 'put'], 'slots/{slotId}/capacity', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\AgendaController::class, 'updateSlotCapacity'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    });

// Clinics module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('clinic')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\ClinicasController::class, 'index']);
        Route::get('/{id}', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\ClinicasController::class, 'show']);
        Route::post('/', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\ClinicasController::class, 'store'])
            ->middleware('verificar.rol:ADMIN');
        Route::match(['patch', 'put'], '/{id}', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\ClinicasController::class, 'update'])
            ->middleware('verificar.rol:ADMIN');
        Route::delete('/{id}', [\App\Modulos\Agenda\Infraestructura\Http\Controladores\ClinicasController::class, 'destroy'])
            ->middleware('verificar.rol:ADMIN');
    });

// Patients module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('pacientes')
    ->group(function (): void {
        Route::get('me', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'me']);

        Route::middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF')->group(function (): void {
            Route::get('/', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'index']);
            Route::post('/', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'store']);
            Route::get('{id}/archived', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'showArchived']);
            Route::get('{id}', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'show']);
            Route::match(['patch', 'put'], '{id}', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'actualizar']);
            Route::match(['post', 'patch'], '{id}/archive', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'archive']);
            Route::match(['post', 'patch'], '{id}/restore', [\App\Modulos\Usuarios\Infraestructura\Http\Controladores\PacientesController::class, 'restore']);
        });
    });

// Attachments (adjuntos clínicos) module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('attachments')
    ->group(function (): void {
        Route::post('/', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'store']);
        Route::post('/multipart', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'storeMultipart']);
        Route::get('/', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'index']);
        Route::get('/{id}', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'show']);
        Route::get('/{id}/download', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'download']);
        Route::post('/{id}/archive', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'archive']);
        Route::post('/{id}/restore', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\AdjuntosController::class, 'restore']);
    });

// Citas (appointments) module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('appointments')
    ->group(function (): void {
        Route::get('my', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'misCitas']);
        Route::get('my-appointments', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'misCitas']);
        Route::post('/', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'store']);
        Route::get('/', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'index'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::get('/{id}', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'show']);
        Route::patch('/{id}/confirm', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'confirmar'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::patch('/{id}/complete', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'completar'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::patch('/{id}/no-show', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'marcarAusencia'])
            ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
        Route::patch('/{id}/cancel', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'cancelar']);
        Route::patch('/{id}/reschedule', [\App\Modulos\Citas\Infraestructura\Http\Controladores\CitasController::class, 'reprogramar']);
    });

// Facturación module routes
$controladorFacturas = \App\Modulos\Facturacion\Infraestructura\Http\Controladores\InvoicesController::class;
$controladorBilling = \App\Modulos\Facturacion\Infraestructura\Http\Controladores\BillingConfigController::class;

Route::middleware(['autenticar.jwt'])->prefix('invoices')->group(function () use ($controladorFacturas, $controladorBilling): void {
    Route::get('/config/status', [$controladorFacturas, 'configStatus'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::patch('/config/status', [$controladorFacturas, 'setConfigStatus'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN');

    Route::get('/billing-config', [$controladorBilling, 'show'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN');
    Route::post('/billing-config', [$controladorBilling, 'store'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN');
    Route::put('/billing-config/{clinicId}', [$controladorBilling, 'update'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN');
    Route::get('/billing-config/{clinicId}', [$controladorBilling, 'showByClinic'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN');
    Route::delete('/billing-config/{clinicId}', [$controladorBilling, 'destroy'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');

    Route::get('/', [$controladorFacturas, 'index'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::post('/', [$controladorFacturas, 'store'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::get('/{id}', [$controladorFacturas, 'show'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::patch('/{id}/cancel', [$controladorFacturas, 'cancel'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::post('/{id}/payment', [$controladorFacturas, 'recordPayment'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
    Route::post('/{id}/pay', [$controladorFacturas, 'pay'])
        ->middleware('verificar.rol:ADMIN,CLINIC_ADMIN,STAFF');
});
