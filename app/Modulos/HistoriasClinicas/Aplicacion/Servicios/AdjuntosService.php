<?php

namespace App\Modulos\HistoriasClinicas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\HistoriasClinicas\Dominio\Entidades\AdjuntoClinico;
use App\Modulos\HistoriasClinicas\Dominio\Valores\TipoMimeAdjunto;
use App\Modulos\HistoriasClinicas\Infraestructura\Almacenamiento\AlmacenAdjuntosLocal;
use App\Modulos\HistoriasClinicas\Infraestructura\Persistencia\RepositorioAdjuntosBaseDatos;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de aplicación para adjuntos clínicos (réplica de AttachmentsService). */
class AdjuntosService
{
    public function __construct(
        private readonly RepositorioAdjuntosBaseDatos $repositorio,
        private readonly AlmacenAdjuntosLocal $almacen,
        private readonly AutorizacionRegistroClinico $autorizacion,
    ) {
    }

    /**
     * Alta legacy con contenido base64.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario): array
    {
        $mimeType = (string) ($datos['mimeType'] ?? '');
        $this->validarMime($mimeType);

        $contenido = base64_decode((string) ($datos['contentBase64'] ?? ''), true);
        if ($contenido === false) {
            throw new ExcepcionReglaDeNegocio('El contenido del archivo no es base64 válido');
        }

        return $this->guardar(
            contenido: $contenido,
            fileName: (string) ($datos['fileName'] ?? ''),
            mimeType: $mimeType,
            patientId: (string) ($datos['patientId'] ?? ''),
            appointmentId: $datos['appointmentId'] ?? null,
            treatmentId: $datos['treatmentId'] ?? null,
            usuario: $usuario,
        );
    }

    /**
     * Alta multipart (archivo subido).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crearDesdeSubida(array $datos, ?UploadedFile $archivo, UsuarioAutenticado $usuario): array
    {
        if (! $archivo) {
            throw new ExcepcionReglaDeNegocio('No se proporcionó ningún archivo');
        }

        $mimeType = $archivo->getClientMimeType() ?: (string) $archivo->getMimeType();
        $this->validarMime($mimeType);

        $contenido = @file_get_contents($archivo->getPathname());
        if ($contenido === false) {
            throw new ExcepcionReglaDeNegocio('No se pudo leer el archivo proporcionado');
        }

        return $this->guardar(
            contenido: $contenido,
            fileName: $archivo->getClientOriginalName(),
            mimeType: $mimeType,
            patientId: (string) ($datos['patientId'] ?? ''),
            appointmentId: $datos['appointmentId'] ?? null,
            treatmentId: $datos['treatmentId'] ?? null,
            usuario: $usuario,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listar(string $patientId, UsuarioAutenticado $usuario): array
    {
        $this->autorizacion->asegurarLectura($usuario, $patientId);

        return $this->repositorio->listarPorPaciente($patientId);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $adjunto = $this->buscarAutorizado($id, $usuario);

        return $adjunto->aArreglo();
    }

    /**
     * @return array{fileName: string, mimeType: string, contentBase64: string}
     */
    public function descargar(string $id, UsuarioAutenticado $usuario): array
    {
        $adjunto = $this->buscarAutorizado($id, $usuario);
        $contenido = $this->almacen->leer($adjunto->storageKey ?? $adjunto->storagePath);

        return [
            'fileName' => $adjunto->fileName,
            'mimeType' => $adjunto->mimeType,
            'contentBase64' => base64_encode($contenido),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(string $id, UsuarioAutenticado $usuario): array
    {
        $adjunto = $this->buscarAutorizado($id, $usuario);

        if ($adjunto->estaArchivado()) {
            throw new ExcepcionReglaDeNegocio("Adjunto {$id} ya está archivado");
        }

        $fecha = now()->format('Y-m-d H:i:s.u');
        $this->repositorio->archivar($id, $fecha);

        return AdjuntoClinico::desdeFila(
            array_merge($adjunto->aArreglo(), ['deletedAt' => $fecha]),
        )->aArreglo();
    }

    /**
     * @return array<string, mixed>
     */
    public function restaurar(string $id, UsuarioAutenticado $usuario): array
    {
        $adjunto = $this->buscarAutorizado($id, $usuario);

        if (! $adjunto->estaArchivado()) {
            throw new ExcepcionReglaDeNegocio("Adjunto {$id} no está archivado");
        }

        $this->repositorio->restaurar($id);

        return AdjuntoClinico::desdeFila(
            array_merge($adjunto->aArreglo(), ['deletedAt' => null]),
        )->aArreglo();
    }

    /**
     * @return array<string, mixed>
     */
    private function guardar(
        string $contenido,
        string $fileName,
        string $mimeType,
        string $patientId,
        ?string $appointmentId,
        ?string $treatmentId,
        UsuarioAutenticado $usuario,
    ): array {
        $this->validarMime($mimeType);

        $tamano = strlen($contenido);
        if ($tamano > TipoMimeAdjunto::MAX_BYTES) {
            throw new ExcepcionReglaDeNegocio(sprintf(
                'Archivo demasiado grande: %d bytes. Máximo: %d bytes (10 MB).',
                $tamano,
                TipoMimeAdjunto::MAX_BYTES,
            ));
        }

        $this->autorizacion->asegurarLectura($usuario, $patientId);
        $clinicId = $this->resolverClinica($patientId, $usuario);

        $checksum = hash('sha256', $contenido);
        $id = (string) Str::uuid();

        $nombreSeguro = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($fileName));
        if (! is_string($nombreSeguro) || $nombreSeguro === '') {
            $nombreSeguro = 'archivo';
        }

        $storageKey = $id.'-'.$nombreSeguro;
        $storagePath = $this->almacen->guardar($storageKey, $contenido);

        $fila = [
            'id' => $id,
            'patientId' => $patientId,
            'clinicId' => $clinicId,
            'appointmentId' => $this->opcional($appointmentId),
            'treatmentId' => $this->opcional($treatmentId),
            'fileName' => $fileName,
            'mimeType' => $mimeType,
            'sizeBytes' => $tamano,
            'checksum' => $checksum,
            'storageKey' => $storageKey,
            'storagePath' => $storagePath,
            'uploadedByUserId' => $usuario->userId,
            'createdAt' => now()->format('Y-m-d H:i:s.u'),
            'deletedAt' => null,
        ];

        $this->repositorio->insertar($fila);

        return AdjuntoClinico::desdeFila($fila)->aArreglo();
    }

    private function buscarAutorizado(string $id, UsuarioAutenticado $usuario): AdjuntoClinico
    {
        $adjunto = $this->repositorio->buscarPorId($id);

        if (! $adjunto) {
            throw new ExcepcionNoEncontrada("Adjunto {$id} no encontrado");
        }

        $this->autorizacion->asegurarLectura($usuario, $adjunto->patientId);

        return $adjunto;
    }

    private function validarMime(string $mimeType): void
    {
        if (! TipoMimeAdjunto::esPermitido($mimeType)) {
            throw new ExcepcionReglaDeNegocio(sprintf(
                'Tipo MIME no permitido: %s. Tipos permitidos: %s',
                $mimeType,
                TipoMimeAdjunto::listaPermitidos(),
            ));
        }
    }

    private function resolverClinica(string $patientId, UsuarioAutenticado $usuario): string
    {
        $clinicaPaciente = DB::table('patients')->where('id', $patientId)->value('clinicId');
        if (is_string($clinicaPaciente) && $clinicaPaciente !== '') {
            return $clinicaPaciente;
        }

        if ($usuario->clinicId !== null && $usuario->clinicId !== '') {
            return $usuario->clinicId;
        }

        $primera = DB::table('clinics')->orderBy('name')->value('id');
        if (is_string($primera) && $primera !== '') {
            return $primera;
        }

        $id = (string) Str::uuid();
        DB::table('clinics')->insert(['id' => $id, 'name' => 'Clínica Principal']);

        return $id;
    }

    private function opcional(?string $valor): ?string
    {
        return $valor === null || trim($valor) === '' ? null : $valor;
    }
}
