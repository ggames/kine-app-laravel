<?php

namespace App\Modulos\HistoriasClinicas\Dominio\Entidades;

/** Adjunto clínico asociado a un paciente (documento/imagen del legajo). */
final class AdjuntoClinico
{
    public function __construct(
        public readonly string $id,
        public readonly string $patientId,
        public readonly string $clinicId,
        public readonly ?string $appointmentId,
        public readonly ?string $treatmentId,
        public readonly string $fileName,
        public readonly string $mimeType,
        public readonly int $sizeBytes,
        public readonly ?string $checksum,
        public readonly ?string $storageKey,
        public readonly string $storagePath,
        public readonly ?string $uploadedByUserId,
        public readonly string $createdAt,
        public readonly ?string $deletedAt = null,
    ) {
    }

    /**
     * @param  object|array<string, mixed>  $fila
     */
    public static function desdeFila(object|array $fila): self
    {
        $datos = (array) $fila;

        return new self(
            id: (string) $datos['id'],
            patientId: (string) $datos['patientId'],
            clinicId: (string) $datos['clinicId'],
            appointmentId: isset($datos['appointmentId']) ? (string) $datos['appointmentId'] : null,
            treatmentId: isset($datos['treatmentId']) ? (string) $datos['treatmentId'] : null,
            fileName: (string) $datos['fileName'],
            mimeType: (string) $datos['mimeType'],
            sizeBytes: (int) $datos['sizeBytes'],
            checksum: isset($datos['checksum']) ? (string) $datos['checksum'] : null,
            storageKey: isset($datos['storageKey']) ? (string) $datos['storageKey'] : null,
            storagePath: (string) $datos['storagePath'],
            uploadedByUserId: isset($datos['uploadedByUserId']) ? (string) $datos['uploadedByUserId'] : null,
            createdAt: (string) $datos['createdAt'],
            deletedAt: isset($datos['deletedAt']) ? (string) $datos['deletedAt'] : null,
        );
    }

    public function estaArchivado(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function aArreglo(): array
    {
        return [
            'id' => $this->id,
            'patientId' => $this->patientId,
            'clinicId' => $this->clinicId,
            'appointmentId' => $this->appointmentId,
            'treatmentId' => $this->treatmentId,
            'fileName' => $this->fileName,
            'mimeType' => $this->mimeType,
            'sizeBytes' => $this->sizeBytes,
            'checksum' => $this->checksum,
            'storageKey' => $this->storageKey,
            'storagePath' => $this->storagePath,
            'uploadedByUserId' => $this->uploadedByUserId,
            'createdAt' => $this->createdAt,
            'deletedAt' => $this->deletedAt,
        ];
    }
}
