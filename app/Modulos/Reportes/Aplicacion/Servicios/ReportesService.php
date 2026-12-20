<?php

namespace App\Modulos\Reportes\Aplicacion\Servicios;

use Illuminate\Support\Facades\DB;

/** Servicio de reportes (réplica de ReportsService de NestJS). */
class ReportesService
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return array<int, array<string, mixed>>
     */
    public function obtenerAusentismoYAbandono(array $filtros, ?string $clinicId): array
    {
        $fechaInicio = $this->texto($filtros, 'fechaInicio');
        $fechaFin = $this->texto($filtros, 'fechaFin');
        $professionalId = $this->texto($filtros, 'professionalId');
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 50)));
        $offset = ($pagina - 1) * $limite;

        $resultadoAusencias = $this->consultarAusencias($fechaInicio, $fechaFin, $professionalId, $clinicId, $offset, $limite);
        $ausencias = $resultadoAusencias['items'];
        $restantes = $limite - count($ausencias);

        if ($restantes <= 0) {
            return $ausencias;
        }

        $offsetAbandonos = max(0, $offset - $resultadoAusencias['total']);
        $abandonos = $this->consultarAbandonos($fechaInicio, $fechaFin, $professionalId, $clinicId, $offsetAbandonos, $restantes);

        return array_merge($ausencias, $abandonos);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function obtenerOcupacionAgenda(array $filtros, ?string $clinicId): array
    {
        $fechaInicio = $this->texto($filtros, 'fechaInicio');
        $fechaFin = $this->texto($filtros, 'fechaFin');
        $professionalId = $this->texto($filtros, 'professionalId');

        $capacidades = $this->consultarCapacidades($fechaInicio, $fechaFin, $professionalId, $clinicId);
        $turnos = $this->consultarTurnos($fechaInicio, $fechaFin, $professionalId, $clinicId);

        $porProfesional = [];

        foreach ($capacidades as $fila) {
            $id = (string) $fila->kinesiologoId;
            $porProfesional[$id] = [
                'kinesiologoId' => $id,
                'nombreCompleto' => (string) $fila->nombreCompleto,
                'especialidad' => (string) $fila->especialidad,
                'turnosAsignados' => 0,
                'turnosCompletados' => 0,
                'turnosOciosos' => 0,
                'capacidadTotal' => (int) $fila->capacidadTotal,
                'porcentajeOcupacion' => 0.0,
            ];
        }

        foreach ($turnos as $fila) {
            $id = (string) $fila->kinesiologoId;
            if (! isset($porProfesional[$id])) {
                $porProfesional[$id] = [
                    'kinesiologoId' => $id,
                    'nombreCompleto' => (string) $fila->nombreCompleto,
                    'especialidad' => (string) $fila->especialidad,
                    'turnosAsignados' => 0,
                    'turnosCompletados' => 0,
                    'turnosOciosos' => 0,
                    'capacidadTotal' => 0,
                    'porcentajeOcupacion' => 0.0,
                ];
            }

            $porProfesional[$id]['turnosAsignados'] = (int) $fila->turnosAsignados;
            $porProfesional[$id]['turnosCompletados'] = (int) $fila->turnosCompletados;
        }

        $desglose = [];
        foreach (array_values($porProfesional) as $item) {
            $turnosOciosos = max(0, $item['capacidadTotal'] - $item['turnosAsignados']);
            $porcentajeOcupacion = $item['capacidadTotal'] > 0
                ? round(($item['turnosAsignados'] / $item['capacidadTotal']) * 100, 2)
                : 0.0;

            $item['turnosOciosos'] = $turnosOciosos;
            $item['porcentajeOcupacion'] = $porcentajeOcupacion;
            $desglose[] = $item;
        }

        $totalCuposOfrecidos = 0;
        $cuposReservados = 0;
        foreach ($desglose as $item) {
            $totalCuposOfrecidos += $item['capacidadTotal'];
            $cuposReservados += $item['turnosAsignados'];
        }
        $cuposOciosos = max(0, $totalCuposOfrecidos - $cuposReservados);

        return [
            'totalCuposOfrecidos' => $totalCuposOfrecidos,
            'cuposReservados' => $cuposReservados,
            'cuposOciosos' => $cuposOciosos,
            'porcentajeOcupacion' => $totalCuposOfrecidos > 0
                ? round(($cuposReservados / $totalCuposOfrecidos) * 100, 2)
                : 0.0,
            'porcentajeOciosidad' => $totalCuposOfrecidos > 0
                ? round(($cuposOciosos / $totalCuposOfrecidos) * 100, 2)
                : 0.0,
            'desglosePorKinesiologo' => $desglose,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<int, array<string, mixed>>
     */
    public function obtenerResumenTratamientos(array $filtros, ?string $clinicId): array
    {
        $fechaInicio = $this->texto($filtros, 'fechaInicio');
        $fechaFin = $this->texto($filtros, 'fechaFin');
        $professionalId = $this->texto($filtros, 'professionalId');

        $query = DB::table('treatments as t')
            ->select('t.status', DB::raw('COUNT(*) as total'));

        $this->aplicarFiltroOpcional($query, 't.startDate', '>=', $fechaInicio);
        $this->aplicarFiltroOpcional($query, 't.startDate', '<=', $fechaFin);
        $this->aplicarFiltroOpcional($query, 't.prescribingProfessionalId', '=', $professionalId);
        $this->aplicarFiltroOpcional($query, 't.clinicId', '=', $clinicId);

        $filas = $query
            ->groupBy('t.status')
            ->orderBy('t.status')
            ->get();

        $totalGeneral = 0;
        foreach ($filas as $fila) {
            $totalGeneral += (int) $fila->total;
        }

        return $filas->map(function (object $fila) use ($totalGeneral): array {
            $total = (int) $fila->total;

            return [
                'status' => (string) $fila->status,
                'total' => $total,
                'porcentaje' => $totalGeneral > 0
                    ? round(($total / $totalGeneral) * 100, 2)
                    : 0.0,
            ];
        })->all();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    private function consultarAusencias(
        ?string $fechaInicio,
        ?string $fechaFin,
        ?string $professionalId,
        ?string $clinicId,
        int $offset = 0,
        int $limite = 50,
    ): array {
        $query = DB::table('appointments as a')
            ->join('time_slots as ts', 'ts.id', '=', 'a.timeSlotId')
            ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->join('patients as pa', 'pa.id', '=', 'a.patientId')
            ->join('persons as pp', 'pp.id', '=', 'pa.personId')
            ->join('professionals as pr', 'pr.id', '=', 'a.professionalId')
            ->join('persons as prp', 'prp.id', '=', 'pr.personId')
            ->leftJoin('treatments as t', 't.id', '=', 'a.treatmentId')
            ->where('a.status', 'NO_SHOW')
            ->select([
                'a.patientId as pacienteId',
                DB::raw("TRIM(COALESCE(pp.\"firstName\", '') || ' ' || COALESCE(pp.\"lastName\", '')) as \"nombrePaciente\""),
                DB::raw("COALESCE(pp.\"documentId\", 'S/D') as dni"),
                DB::raw("COALESCE(pp.phone, 'N/A') as telefono"),
                DB::raw("'AUSENTE_SIN_AVISO' as \"tipoInasistencia\""),
                DB::raw("COUNT(*) as cantidadAusencias"),
                DB::raw("MAX(COALESCE(da.date, ts.date)) as \"ultimaSesionFecha\""),
                't.totalSessions as totalSesionesProgramadas',
                DB::raw("COALESCE('Lic. ' || TRIM(COALESCE(prp.\"firstName\", '') || ' ' || COALESCE(prp.\"lastName\", '')), 'Profesional Kinesiólogo') as \"profesionalAsignado\""),
                DB::raw("COALESCE(t.description, 'Rehabilitación Kinesiológica') as \"tratamientoNombre\""),
                'a.treatmentId as treatmentId',
            ])
            ->groupBy([
                'a.patientId',
                'pp.firstName',
                'pp.lastName',
                'pp.documentId',
                'pp.phone',
                'a.treatmentId',
                'a.professionalId',
                't.totalSessions',
                't.description',
                'prp.firstName',
                'prp.lastName',
            ]);

        $this->aplicarFiltroFechaSlot($query, '>=', $fechaInicio);
        $this->aplicarFiltroFechaSlot($query, '<=', $fechaFin);
        $this->aplicarFiltroOpcional($query, 'a.professionalId', '=', $professionalId);
        $this->aplicarFiltroOpcional($query, 'a.clinicId', '=', $clinicId);

        $total = (int) DB::query()->fromSub(clone $query, 'ausencias_agrupadas')->count();

        $filas = $query->orderByDesc(DB::raw('MAX(COALESCE(da.date, ts.date))'))
            ->offset($offset)
            ->limit($limite)
            ->get();

        $items = $filas->map(function (object $fila): array {
            $cantidad = (int) $fila->cantidadAusencias;
            $sesionesRealizadas = $this->contarSesionesCompletadas($fila->treatmentId);

            return [
                'pacienteId' => (string) $fila->pacienteId,
                'nombrePaciente' => (string) $fila->nombrePaciente,
                'dni' => (string) $fila->dni,
                'telefono' => (string) $fila->telefono,
                'tipoInasistencia' => 'AUSENTE_SIN_AVISO',
                'motivoODetalle' => "Registra {$cantidad} ausencia(s) sin aviso previo.",
                'ultimaSesionFecha' => $this->formatearFecha($fila->ultimaSesionFecha),
                'sesionesRealizadas' => $sesionesRealizadas,
                'totalSesionesProgramadas' => (int) ($fila->totalSesionesProgramadas ?? 0),
                'profesionalAsignado' => (string) $fila->profesionalAsignado,
                'tratamientoNombre' => (string) $fila->tratamientoNombre,
            ];
        })->all();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function consultarAbandonos(
        ?string $fechaInicio,
        ?string $fechaFin,
        ?string $professionalId,
        ?string $clinicId,
        int $offset = 0,
        int $limite = 50,
    ): array {
        $hoy = now()->toDateString();

        $query = DB::table('treatments as t')
            ->join('patients as pa', 'pa.id', '=', 't.patientId')
            ->join('persons as pp', 'pp.id', '=', 'pa.personId')
            ->join('professionals as pr', 'pr.id', '=', 't.prescribingProfessionalId')
            ->join('persons as prp', 'prp.id', '=', 'pr.personId')
            ->leftJoin('treatment_sessions as s', function ($join): void {
                $join->on('s.treatmentId', '=', 't.id')
                    ->where('s.status', '=', 'COMPLETED');
            })
            ->where('t.status', 'ACTIVE')
            ->whereNotExists(function ($sub) use ($hoy): void {
                $sub->select(DB::raw('1'))
                    ->from('appointments as a')
                    ->join('time_slots as ts', 'ts.id', '=', 'a.timeSlotId')
                    ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
                    ->whereColumn('a.treatmentId', 't.id')
                    ->whereIn('a.status', ['SCHEDULED', 'CONFIRMED'])
                    ->whereRaw('COALESCE(da.date, ts.date) >= ?', [$hoy]);
            })
            ->select([
                't.id as treatmentId',
                't.patientId as pacienteId',
                DB::raw("TRIM(COALESCE(pp.\"firstName\", '') || ' ' || COALESCE(pp.\"lastName\", '')) as \"nombrePaciente\""),
                DB::raw("COALESCE(pp.\"documentId\", 'S/D') as dni"),
                DB::raw("COALESCE(pp.phone, 'N/A') as telefono"),
                DB::raw("COUNT(s.id) as \"sesionesRealizadas\""),
                DB::raw("MAX(s.\"completedAt\") as \"ultimaSesionCompletada\""),
                't.startDate as startDate',
                't.totalSessions as totalSesionesProgramadas',
                DB::raw("'Lic. ' || TRIM(COALESCE(prp.\"firstName\", '') || ' ' || COALESCE(prp.\"lastName\", '')) as \"profesionalAsignado\""),
                't.description as tratamientoNombre',
            ])
            ->groupBy([
                't.id',
                't.patientId',
                'pp.firstName',
                'pp.lastName',
                'pp.documentId',
                'pp.phone',
                't.totalSessions',
                't.description',
                't.startDate',
                'prp.firstName',
                'prp.lastName',
            ])
            ->havingRaw('COUNT(s.id) > 0')
            ->havingRaw('COUNT(s.id) < t."totalSessions"');

        $this->aplicarFiltroOpcional($query, 't.startDate', '>=', $fechaInicio);
        $this->aplicarFiltroOpcional($query, 't.startDate', '<=', $fechaFin);
        $this->aplicarFiltroOpcional($query, 't.prescribingProfessionalId', '=', $professionalId);
        $this->aplicarFiltroOpcional($query, 't.clinicId', '=', $clinicId);

        $filas = $query->orderByRaw('MAX(s."completedAt") asc')
            ->offset($offset)
            ->limit($limite)
            ->get();

        return $filas->map(function (object $fila): array {
            $hechas = (int) $fila->sesionesRealizadas;
            $total = (int) $fila->totalSesionesProgramadas;
            $ultima = $this->formatearFecha($fila->ultimaSesionCompletada);
            if ($ultima === '') {
                $ultima = $this->formatearFecha($fila->startDate);
            }

            return [
                'pacienteId' => (string) $fila->pacienteId,
                'nombrePaciente' => (string) $fila->nombrePaciente,
                'dni' => (string) $fila->dni,
                'telefono' => (string) $fila->telefono,
                'tipoInasistencia' => 'ABANDONO_TRATAMIENTO',
                'motivoODetalle' => "Abandono prematuro: {$hechas} de {$total} sesiones realizadas sin alta médica.",
                'ultimaSesionFecha' => $ultima,
                'sesionesRealizadas' => $hechas,
                'totalSesionesProgramadas' => $total,
                'profesionalAsignado' => (string) $fila->profesionalAsignado,
                'tratamientoNombre' => (string) $fila->tratamientoNombre,
            ];
        })->all();
    }

    /**
     * @return array<int, object>
     */
    private function consultarCapacidades(
        ?string $fechaInicio,
        ?string $fechaFin,
        ?string $professionalId,
        ?string $clinicId,
    ): array {
        $query = DB::table('time_slots as ts')
            ->join('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->join('professionals as pr', 'pr.id', '=', 'da.professionalId')
            ->join('persons as pp', 'pp.id', '=', 'pr.personId')
            ->select([
                'da.professionalId as kinesiologoId',
                DB::raw("TRIM(COALESCE(pp.\"firstName\", '') || ' ' || COALESCE(pp.\"lastName\", '')) as \"nombreCompleto\""),
                DB::raw("COALESCE(pr.specialty, 'Kinesiología General') as especialidad"),
                DB::raw('COALESCE(SUM(ts.capacity), 0) as "capacidadTotal"'),
            ])
            ->groupBy(['da.professionalId', 'pp.firstName', 'pp.lastName', 'pr.specialty']);

        $this->aplicarFiltroOpcional($query, 'da.date', '>=', $fechaInicio);
        $this->aplicarFiltroOpcional($query, 'da.date', '<=', $fechaFin);
        $this->aplicarFiltroOpcional($query, 'da.professionalId', '=', $professionalId);
        if ($clinicId !== null && $clinicId !== '') {
            $query->where(function ($q) use ($clinicId): void {
                $q->where('da.clinicId', $clinicId)
                    ->orWhere('ts.clinic_id', $clinicId);
            });
        }

        return $query->get()->all();
    }

    /**
     * @return array<int, object>
     */
    private function consultarTurnos(
        ?string $fechaInicio,
        ?string $fechaFin,
        ?string $professionalId,
        ?string $clinicId,
    ): array {
        $query = DB::table('appointments as a')
            ->join('time_slots as ts', 'ts.id', '=', 'a.timeSlotId')
            ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->join('professionals as pr', 'pr.id', '=', 'a.professionalId')
            ->join('persons as pp', 'pp.id', '=', 'pr.personId')
            ->where('a.status', '<>', 'CANCELLED')
            ->select([
                'a.professionalId as kinesiologoId',
                DB::raw("TRIM(COALESCE(pp.\"firstName\", '') || ' ' || COALESCE(pp.\"lastName\", '')) as \"nombreCompleto\""),
                DB::raw("COALESCE(pr.specialty, 'Kinesiología General') as especialidad"),
                DB::raw('COUNT(*) as "turnosAsignados"'),
                DB::raw("SUM(CASE WHEN a.status = 'COMPLETED' THEN 1 ELSE 0 END) as \"turnosCompletados\""),
            ])
            ->groupBy(['a.professionalId', 'pp.firstName', 'pp.lastName', 'pr.specialty']);

        $this->aplicarFiltroFechaSlot($query, '>=', $fechaInicio);
        $this->aplicarFiltroFechaSlot($query, '<=', $fechaFin);
        $this->aplicarFiltroOpcional($query, 'a.professionalId', '=', $professionalId);
        $this->aplicarFiltroOpcional($query, 'a.clinicId', '=', $clinicId);

        return $query->get()->all();
    }

    private function contarSesionesCompletadas(mixed $treatmentId): int
    {
        if (! is_string($treatmentId) || $treatmentId === '') {
            return 0;
        }

        return (int) DB::table('treatment_sessions')
            ->where('treatmentId', $treatmentId)
            ->where('status', 'COMPLETED')
            ->count();
    }

    private function aplicarFiltroFechaSlot($query, string $operador, ?string $fecha): void
    {
        if ($fecha === null || $fecha === '') {
            return;
        }

        $query->whereRaw("COALESCE(da.date, ts.date) {$operador} ?", [$fecha]);
    }

    private function aplicarFiltroOpcional($query, string $columna, string $operador, ?string $valor): void
    {
        if ($valor === null || $valor === '') {
            return;
        }

        $query->where($columna, $operador, $valor);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function texto(array $filtros, string $clave): ?string
    {
        $valor = $filtros[$clave] ?? null;
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        return trim($valor);
    }

    private function formatearFecha(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        $texto = (string) $valor;
        if (strlen($texto) >= 10) {
            return substr($texto, 0, 10);
        }

        return $texto;
    }
}
