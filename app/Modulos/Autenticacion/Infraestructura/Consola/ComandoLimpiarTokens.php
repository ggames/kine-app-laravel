<?php

namespace App\Modulos\Autenticacion\Infraestructura\Consola;

use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioIntentosLogin;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioTokensRefresco;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioListaNegraTokens;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;

/** Limpieza diaria de refresh tokens, intentos de login y blacklist expirados. */
class ComandoLimpiarTokens extends Command
{
    protected $signature = 'auth:limpiar-tokens';

    protected $description = 'Elimina refresh tokens expirados, intentos de login antiguos y tokens en lista negra vencidos';

    public function handle(
        ServicioTokensRefresco $tokensRefresco,
        ServicioIntentosLogin $intentos,
        RepositorioListaNegraTokens $listaNegra,
    ): int {
        $refresh = $tokensRefresco->limpiarExpirados();
        $logins = $intentos->limpiarAntiguos();
        $blacklist = $listaNegra->eliminarExpirados(
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );

        $this->info(
            "Limpieza auth: refresh_tokens={$refresh}, login_attempts={$logins}, token_blacklist={$blacklist}",
        );

        return self::SUCCESS;
    }
}
