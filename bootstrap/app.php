<?php

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Compartido\Infraestructura\Http\Middleware\AsignarIdPeticion;
use App\Compartido\Infraestructura\Http\Middleware\ConvertirCadenasVaciasANull;
use App\Compartido\Infraestructura\Http\Middleware\LimitarSolicitudes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withCommands([
        \App\Compartido\Infraestructura\Consola\ComandoProcesarOutboxCorreos::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // No recortar strings (las contraseñas pueden tener espacios).
        // Convertir cadenas vacías a null (evita errores UUID/date en DB), pero
        // preservando campos de contraseña.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $middleware->append(ConvertirCadenasVaciasANull::class);

        // Cabeceras X-Request-Id y X-API-Version en todas las respuestas.
        $middleware->prepend(AsignarIdPeticion::class);

        // Límite de tasa global y específico por ruta (parámetros: límite, segundos).
        $middleware->api(prepend: [LimitarSolicitudes::class]);
        $middleware->alias([
            'limite.tasa' => LimitarSolicitudes::class,
            'autenticar.jwt' => \App\Modulos\Autenticacion\Infraestructura\Http\Middleware\AutenticarJwt::class,
            'verificar.rol' => \App\Modulos\Autenticacion\Infraestructura\Http\Middleware\VerificarRol::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            return app(ManejadorExcepcionesApi::class)->renderizar($e, $request);
        });
    })->create();
