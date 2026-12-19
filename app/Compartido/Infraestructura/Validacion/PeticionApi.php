<?php

namespace App\Compartido\Infraestructura\Validacion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Base para peticiones HTTP con el mismo comportamiento del ValidationPipe
 * global del proyecto original: valida los campos declarados y rechaza
 * propiedades desconocidas (forbidNonWhitelisted).
 */
abstract class PeticionApi extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $v): void {
            $permitidos = [];
            foreach (array_keys($this->rules()) as $clave) {
                $raiz = explode('.', (string) $clave)[0];
                $permitidos[$raiz] = true;
            }

            foreach (array_keys($this->all()) as $campo) {
                if (! isset($permitidos[$campo])) {
                    $v->errors()->add($campo, "property {$campo} should not exist");
                }
            }
        });
    }
}
