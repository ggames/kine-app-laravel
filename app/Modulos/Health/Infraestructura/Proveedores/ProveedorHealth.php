<?php

namespace App\Modulos\Health\Infraestructura\Proveedores;

use App\Modulos\Health\Infraestructura\Http\Controladores\HealthController;
use Illuminate\Support\ServiceProvider;

/** Enlaza el módulo de health con sus servicios. */
class ProveedorHealth extends ServiceProvider
{
    public function register(): void
    {
        // Binding de servicios si es necesario
    }
}