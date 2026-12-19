<?php

namespace App\Modulos\Auditoria\Infraestructura\Http;

use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Infraestructura\Http\Peticiones\ListarAuditoriaRequest;
use App\Modulos\Usuarios\Dominio\Valores\AlcanceClinica;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/** Controlador HTTP de consulta y exportación de auditoría. */
class ControladorAuditoria extends Controller
{
    public function __construct(private readonly ServicioAuditoria $servicio)
    {
    }

    public function listar(ListarAuditoriaRequest $peticion)
    {
        $usuario = UsuarioActual::obtener($peticion);
        $clinicaId = AlcanceClinica::resolver($usuario, $peticion->header('X-Clinic-Id'));

        return response()->json($this->servicio->listar($peticion->validated(), $clinicaId));
    }

    public function exportar(ListarAuditoriaRequest $peticion): Response
    {
        $usuario = UsuarioActual::obtener($peticion);
        $clinicaId = AlcanceClinica::resolver($usuario, $peticion->header('X-Clinic-Id'));
        $csv = $this->servicio->exportarCsv($peticion->validated(), $usuario?->userId, $clinicaId);
        $marca = now()->utc()->format('Y-m-d\TH:i:s.v\Z');
        $marca = str_replace([':', '.'], '-', $marca);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="audit-logs-'.$marca.'.csv"',
        ]);
    }
}
