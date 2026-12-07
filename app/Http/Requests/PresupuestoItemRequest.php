<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PresupuestoItemRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool { return true; }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'nombre'              => 'required|string|max:255',
            'porcentaje'          => 'nullable|numeric|min:0|max:100',
            'monto_presupuestado' => 'required|numeric|min:0|max:99999999',
            'completado'          => 'boolean',
            'orden'               => 'integer|min:0',
            // Solo al crear: tipo de categoría
            'tipo'                => 'nullable|in:normal,ahorro,deuda',
            'deuda_id'            => 'nullable|required_if:tipo,deuda|integer|exists:deudas,id',
        ];
    }
}
