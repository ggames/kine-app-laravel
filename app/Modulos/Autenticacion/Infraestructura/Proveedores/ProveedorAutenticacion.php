<?php

namespace App\Modulos\Autenticacion\Infraestructura\Proveedores;

use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioIntentosLogin;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioListaNegraTokens;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensReseteo;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensRefresco;
use App\Modulos\Autenticacion\Infraestructura\Persistencia\RepositorioIntentosLoginBaseDatos;
use App\Modulos\Autenticacion\Infraestructura\Persistencia\RepositorioListaNegraTokensBaseDatos;
use App\Modulos\Autenticacion\Infraestructura\Persistencia\RepositorioTokensReseteoBaseDatos;
use App\Modulos\Autenticacion\Infraestructura\Consola\ComandoLimpiarTokens;
use App\Modulos\Autenticacion\Infraestructura\Persistencia\RepositorioTokensRefrescoBaseDatos;
use Illuminate\Support\ServiceProvider;

/** Enlaza los puertos de autenticación con sus adaptadores. */
class ProveedorAutenticacion extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RepositorioTokensRefresco::class, RepositorioTokensRefrescoBaseDatos::class);
        $this->app->bind(RepositorioIntentosLogin::class, RepositorioIntentosLoginBaseDatos::class);
        $this->app->bind(RepositorioTokensReseteo::class, RepositorioTokensReseteoBaseDatos::class);
        $this->app->bind(RepositorioListaNegraTokens::class, RepositorioListaNegraTokensBaseDatos::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComandoLimpiarTokens::class]);
        }
    }
}
