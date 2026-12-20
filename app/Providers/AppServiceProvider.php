<?php

namespace App\Providers;

use App\Modulos\Citas\Dominio\Contratos\RepositorioCitas;
use App\Modulos\Citas\Dominio\Contratos\RepositorioSlots;
use App\Modulos\Citas\Infraestructura\Persistencia\RepositorioCitasBaseDatos;
use App\Modulos\Citas\Infraestructura\Persistencia\RepositorioSlotsBaseDatos;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(RepositorioCitas::class, RepositorioCitasBaseDatos::class);
        $this->app->bind(RepositorioSlots::class, RepositorioSlotsBaseDatos::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
