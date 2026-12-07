<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AhorroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha'               => 'required|date|after_or_equal:2000-01-01|before_or_equal:2100-12-31',
            'monto'               => 'required|numeric|min:0.01|max:9999999999',
            'presupuesto_item_id' => 'required|integer|exists:presupuesto_items,id',
            'meta_id'             => 'nullable|integer|exists:metas,id',
        ];
    }

    public function messages(): array
    {
        return [
            'monto.required'               => 'Ingresa el valor ahorrado.',
            'monto.min'                    => 'El valor debe ser mayor a 0.',
            'presupuesto_item_id.required' => 'Elige de qué plan sale el ahorro.',
        ];
    }
}
