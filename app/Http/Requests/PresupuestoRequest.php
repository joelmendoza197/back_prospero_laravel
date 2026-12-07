<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PresupuestoRequest extends FormRequest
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
            'nombre' => 'required|string|max:255',
            'mes'    => 'required|date_format:Y-m',
            'monto_asignado'  => 'required|numeric|gt:0|max:99999999',
            'sobrante_real'  => 'nullable|numeric',
            'plantilla_id'   => 'nullable|integer|exists:plantillas,id',
        ];
    }
}
