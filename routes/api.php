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

// Personas module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('personas')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'index']);
        Route::post('/', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'update']);
        Route::patch('/{id}/archive', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'archive']);
        Route::patch('/{id}/restore', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'restore']);
        Route::delete('/{id}', [\App\Modulos\Personas\Infraestructura\Http\Controladores\PersonasController::class, 'remove']);
    });

// Profesionales module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('profesionales')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class, 'index']);
        Route::post('/', [\App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class, 'actualizar']);
        Route::patch('/{id}/status', [\App\Modulos\Profesionales\Infraestructura\Http\Controladores\ProfesionalesController::class, 'updateStatus']);
    });

// Obras Sociales module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('obras-sociales')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\ObrasSociales\Infraestructura\Http\Controladores\ObraSocialesController::class, 'index']);
        Route::post('/', [\App\Modulos\ObrasSociales\Infraestructura\Http\Controladores\ObraSocialesController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\ObrasSociales\Infraestructura\Http\Controladores\ObraSocialesController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\ObrasSociales\Infraestructura\Http\Controladores\ObraSocialesController::class, 'actualizar']);
    });

// Recursos module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('recursos')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Recursos\Infraestructura\Http\Controladores\RecursosController::class, 'index']);
        Route::post('/', [\App\Modulos\Recursos\Infraestructura\Http\Controladores\RecursosController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\Recursos\Infraestructura\Http\Controladores\RecursosController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\Recursos\Infraestructura\Http\Controladores\RecursosController::class, 'actualizar']);
    });

// Tratamientos module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('tratamientos')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Tratamientos\Infraestructura\Http\Controladores\TratamientosController::class, 'index']);
        Route::post('/', [\App\Modulos\Tratamientos\Infraestructura\Http\Controladores\TratamientosController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\Tratamientos\Infraestructura\Http\Controladores\TratamientosController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\Tratamientos\Infraestructura\Http\Controladores\TratamientosController::class, 'actualizar']);
    });

// Historias Clínicas module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('historias-clinicas')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\HistoriasClinicasController::class, 'index']);
        Route::post('/', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\HistoriasClinicasController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\HistoriasClinicasController::class, 'show']);
        Route::patch('/{id}', [\App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores\HistoriasClinicasController::class, 'actualizar']);
    });

// Notificaciones module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('notificaciones')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Notificaciones\Infraestructura\Http\Controladores\NotificacionesController::class, 'index']);
        Route::post('/', [\App\Modulos\Notificaciones\Infraestructura\Http\Controladores\NotificacionesController::class, 'store']);
        Route::get('/{id}', [\App\Modulos\Notificaciones\Infraestructura\Http\Controladores\NotificacionesController::class, 'show']);
    });

// Privacidad module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('privacidad')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Privacidad\Infraestructura\Http\Controladores\PrivacidadController::class, 'index']);
        Route::post('/{patientId}/anonymize', [\App\Modulos\Privacidad\Infraestructura\Http\Controladores\PrivacidadController::class, 'anonymize']);
    });

// Reportes module routes
Route::middleware(['autenticar.jwt'])
    ->prefix('reportes')
    ->group(function (): void {
        Route::get('/', [\App\Modulos\Reportes\Infraestructura\Http\Controladores\ReportesController::class, 'index']);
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
