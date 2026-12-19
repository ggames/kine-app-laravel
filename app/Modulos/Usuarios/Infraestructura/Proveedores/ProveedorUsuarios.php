<?php

namespace App\Modulos\Usuarios\Infraestructura\Proveedores;

use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Infraestructura\Persistencia\RepositorioUsuariosBaseDatos;
use Illuminate\Support\ServiceProvider;

/** Enlaza el puerto de usuarios con su adaptador de base de datos. */
class ProveedorUsuarios extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RepositorioUsuarios::class, RepositorioUsuariosBaseDatos::class);
    }
}
