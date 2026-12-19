<?php

namespace App\Modulos\Auditoria\Infraestructura\Proveedores;

use App\Modulos\Auditoria\Dominio\Contratos\RepositorioAuditoria;
use App\Modulos\Auditoria\Infraestructura\Consola\ComandoRetencionAuditoria;
use App\Modulos\Auditoria\Infraestructura\Persistencia\RepositorioAuditoriaBaseDatos;
use Illuminate\Support\ServiceProvider;

/** Enlaza el puerto de auditoría con su adaptador de base de datos. */
class ProveedorAuditoria extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RepositorioAuditoria::class, RepositorioAuditoriaBaseDatos::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoRetencionAuditoria::class]);
        }
    }
}
