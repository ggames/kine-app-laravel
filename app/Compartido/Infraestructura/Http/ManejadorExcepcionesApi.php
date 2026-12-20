<?php

namespace App\Compartido\Infraestructura\Http;

use App\Compartido\Dominio\Excepciones\ExcepcionDeDominio;
use App\Compartido\Dominio\Excepciones\ExcepcionDemasiadasSolicitudes;
use App\Compartido\Infraestructura\Persistencia\FormatoFecha;
use App\Compartido\Infraestructura\Seguridad\HashSeguro;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Traduce cualquier excepción al contrato de error del proyecto original:
 * { statusCode, code, message, error, requestId, path, timestamp }.
 */
class ManejadorExcepcionesApi
{
    public function __construct(private readonly ContextoPeticion $contexto)
    {
    }

    public function renderizar(Throwable $excepcion, Request $request): JsonResponse
    {
        $estado = 500;
        $codigo = 'INTERNAL_ERROR';
        $mensaje = 'Error interno del servidor';
        $error = 'Internal Server Error';
        $encabezados = [];

        if ($excepcion instanceof ExcepcionDeDominio) {
            $estado = $excepcion->estadoHttp();
            $codigo = $excepcion->codigoError();
            $mensaje = $excepcion->getMessage();
            $error = $excepcion->textoError();
            if ($excepcion instanceof ExcepcionDemasiadasSolicitudes) {
                $encabezados['Retry-After'] = (string) $excepcion->segundosReintento();
            }
        } elseif ($excepcion instanceof UniqueConstraintViolationException) {
            $estado = 409;
            $codigo = 'CONFLICT';
            $error = 'Conflict';
            $mensaje = 'El recurso ya existe o viola una restricción de unicidad.';
        } elseif ($excepcion instanceof ValidationException) {
            $estado = 400;
            $codigo = 'BAD_REQUEST';
            $error = 'Bad Request';
            $mensajes = [];
            foreach ($excepcion->errors() as $lista) {
                foreach ($lista as $texto) {
                    $mensajes[] = (string) $texto;
                }
            }
            $mensaje = $mensajes;
        } elseif ($excepcion instanceof AuthenticationException) {
            $estado = 401;
            $codigo = 'UNAUTHORIZED';
            $error = 'Unauthorized';
            $mensaje = $excepcion->getMessage() ?: 'Unauthorized';
        } elseif ($excepcion instanceof MethodNotAllowedHttpException) {
            $estado = 405;
            $codigo = 'REQUEST_ERROR';
            $error = 'Method Not Allowed';
            $mensaje = $excepcion->getMessage() ?: 'Method Not Allowed';
        } elseif ($excepcion instanceof NotFoundHttpException) {
            $estado = 404;
            $codigo = 'NOT_FOUND';
            $error = 'Not Found';
            $mensaje = $excepcion->getMessage() ?: 'Not Found';
        } elseif ($excepcion instanceof HttpExceptionInterface) {
            $estado = $excepcion->getStatusCode();
            $codigo = $this->codigoParaEstado($estado);
            $error = $this->errorParaEstado($estado);
            $mensaje = $excepcion->getMessage() ?: $error;
            $encabezados = $excepcion->getHeaders();
        }

        $requestId = $this->contexto->requestId() ?? $request->attributes->get('request_id');

        if ($estado >= 500) {
            logger()->error(
                sprintf(
                    '%s %s -> %d [%s]',
                    $request->method(),
                    $request->getRequestUri(),
                    $estado,
                    $requestId ?? 'sin-request-id',
                ),
                ['excepcion' => $excepcion],
            );
        }

        $respuesta = response()->json([
            'statusCode' => $estado,
            'code' => $codigo,
            'message' => $mensaje,
            'error' => $error,
            'requestId' => $requestId,
            'path' => $request->getRequestUri(),
            'timestamp' => FormatoFecha::ahoraIso(),
        ], $estado, array_merge($encabezados, [
            'X-API-Version' => '1',
        ]));

        if ($requestId !== null) {
            $respuesta->headers->set('X-Request-Id', $requestId);
        }

        return $respuesta;
    }

    private function codigoParaEstado(int $estado): string
    {
        return match ($estado) {
            400 => 'BAD_REQUEST',
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'REQUEST_ERROR',
            409 => 'CONFLICT',
            422 => 'UNPROCESSABLE_ENTITY',
            429 => 'RATE_LIMITED',
            503 => 'SERVICE_UNAVAILABLE',
            default => $estado >= 500 ? 'INTERNAL_ERROR' : 'REQUEST_ERROR',
        };
    }

    private function errorParaEstado(int $estado): string
    {
        return match ($estado) {
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            409 => 'Conflict',
            422 => 'Unprocessable Entity',
            429 => 'Too Many Requests',
            503 => 'Service Unavailable',
            default => $estado >= 500 ? 'Internal Server Error' : 'Request Error',
        };
    }
}
