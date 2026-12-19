<?php

namespace App\Compartido\Infraestructura\Consola;

use App\Compartido\Infraestructura\Correo\ProcesadorOutboxCorreos;
use Illuminate\Console\Command;

class ComandoProcesarOutboxCorreos extends Command
{
    protected $signature = 'sistema:procesar-outbox-correos {--limit=10 : Cantidad máxima de correos a procesar}';

    protected $description = 'Procesa correos pendientes del outbox (envío SMTP, reintentos y preferencias).';

    public function handle(ProcesadorOutboxCorreos $procesador): int
    {
        $resultado = $procesador->procesar((int) $this->option('limit'));
        $this->info(sprintf(
            'Outbox procesado: claimed=%d sent=%d failed=%d skipped=%d',
            $resultado['claimed'],
            $resultado['sent'],
            $resultado['failed'],
            $resultado['skipped'],
        ));

        return self::SUCCESS;
    }
}
