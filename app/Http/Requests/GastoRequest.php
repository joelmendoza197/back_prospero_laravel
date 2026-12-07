<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GastoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'descripcion'         => 'required|string|max:255',
            'monto'               => 'required|numeric|min:0.01|max:99999999',
            'fecha'               => 'required|date|after_or_equal:2000-01-01|before_or_equal:2100-12-31',
            'presupuesto_item_id' => 'required|integer|exists:presupuesto_items,id',
            // Categorías de pago de deuda: cuota que paga (si no se indica, la próxima pendiente)
            'numero_cuota'        => 'nullable|integer|min:1',
        ];
    }

    public function messages(): array
    {
        return [
            'descripcion.required'         => 'Describe el gasto.',
            'monto.required'               => 'Ingresa el valor.',
            'monto.min'                    => 'El valor debe ser mayor a 0.',
            'presupuesto_item_id.required' => 'Elige una categoría.',
            'presupuesto_item_id.exists'   => 'La categoría no existe.',
        ];
    }
}
