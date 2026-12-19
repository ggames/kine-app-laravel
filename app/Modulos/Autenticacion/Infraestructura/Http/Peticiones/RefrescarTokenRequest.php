<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

class RefrescarTokenRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tieneCookie = is_string($this->cookie((string) config(
            'kinesiology.refresh.cookie.nombre',
            'refresh_token',
        ))) && $this->cookie((string) config(
            'kinesiology.refresh.cookie.nombre',
            'refresh_token',
        )) !== '';

        if ($tieneCookie) {
            return [
                'refresh_token' => ['sometimes', 'string', 'min:1'],
            ];
        }

        return [
            'refresh_token' => ['required', 'string', 'min:1'],
        ];
    }
}
