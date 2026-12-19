<?php

use App\Modulos\Auditoria\Infraestructura\Consola\ComandoRetencionAuditoria;
use App\Modulos\Autenticacion\Infraestructura\Consola\ComandoLimpiarTokens;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tareas programadas equivalentes a los @Cron del proyecto NestJS.
Schedule::command(ComandoLimpiarTokens::class)->dailyAt('03:00');
Schedule::command(ComandoRetencionAuditoria::class)->dailyAt('04:00');
Schedule::command(\App\Compartido\Infraestructura\Consola\ComandoProcesarOutboxCorreos::class)->everyMinute()->withoutOverlapping();
