<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MetaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre'             => 'required|string|max:255',
            'monto_objetivo'     => 'required|numeric|gt:0|max:9999999999',
            'fecha_inicio'       => 'required|date',
            'modo'               => 'required|in:monto,porcentaje',
            'aporte_valor'       => 'required|numeric|gt:0' . ($this->modo === 'porcentaje' ? '|max:100' : ''),
            'ingreso_referencia' => 'required_if:modo,porcentaje|nullable|numeric|gt:0',
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required'                => 'Ponle un nombre a la meta.',
            'monto_objetivo.gt'              => 'El objetivo debe ser mayor a 0.',
            'aporte_valor.gt'                => 'El aporte debe ser mayor a 0.',
            'aporte_valor.max'               => 'El porcentaje no puede superar 100%.',
            'ingreso_referencia.required_if' => 'Indica el ingreso mensual sobre el que se calcula el %.',
        ];
    }
}
