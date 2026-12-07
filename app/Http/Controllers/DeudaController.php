<?php
namespace App\Http\Controllers;

use App\Models\Deuda;
use App\Models\DeudaPago;
use App\Http\Requests\DeudaRequest;
use App\Http\Requests\PagoRequest;
use Illuminate\Http\Request;

class DeudaController extends Controller
{
    // GET /api/deudas
    public function index(Request $request)
    {
        $deudas = Deuda::where('user_id', $request->user()->id)
            ->with('pagos')
            ->latest()
            ->get();

        return response()->json($deudas);
    }

    // POST /api/deudas
    public function store(DeudaRequest $request)
    {
        $deuda = Deuda::create(array_merge(
            $request->validated(),
            ['user_id' => $request->user()->id]
        ));

        return response()->json($deuda->load('pagos'), 201);
    }

    // PUT /api/deudas/{deuda}
    public function update(DeudaRequest $request, Deuda $deuda)
    {
        if ($deuda->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        // Con los datos nuevos, el total a pagar no puede quedar por debajo de lo ya pagado
        $simulada = (clone $deuda)->fill($request->validated());
        $simulada->setRelation('pagos', $deuda->pagos()->get());
        if ($simulada->total_a_pagar + 0.01 < $simulada->pagado) {
            return response()->json([
                'message' => 'Ya pagaste $' . number_format($simulada->pagado, 2) . '. Con esos datos la deuda sumaría solo $'
                    . number_format($simulada->total_a_pagar, 2) . '.',
            ], 422);
        }

        // No se puede acortar la deuda por debajo de una cuota ya pagada
        $ultimaPagada = (int) $deuda->pagos()->max('numero_cuota');
        if ($request->meses < $ultimaPagada) {
            return response()->json([
                'message' => "Ya registraste el pago de la cuota {$ultimaPagada}. La deuda no puede tener menos meses.",
                'errors'  => ['meses' => ['Menor que la última cuota pagada.']],
            ], 422);
        }

        $deuda->update($request->validated());
        return response()->json($deuda->load('pagos'));
    }

    // DELETE /api/deudas/{deuda}
    public function destroy(Request $request, Deuda $deuda)
    {
        if ($deuda->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        if ($deuda->pagos()->whereNotNull('gasto_id')->exists()) {
            return response()->json(['message' => 'No se puede eliminar: tiene pagos registrados desde Gastos. Elimina primero esos gastos.'], 422);
        }

        $deuda->delete();
        return response()->json(['message' => 'Deuda eliminada']);
    }

    // POST /api/deudas/{deuda}/pagos — registrar o actualizar pago de una cuota
    public function registrarPago(PagoRequest $request, Deuda $deuda)
    {
        if ($deuda->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        if ($request->numero_cuota > $deuda->meses) {
            return response()->json([
                'message' => "La deuda solo tiene {$deuda->meses} cuotas.",
                'errors'  => ['numero_cuota' => ['Cuota inexistente.']],
            ], 422);
        }
        if ($request->fecha_pago < \Carbon\Carbon::parse($deuda->fecha_inicio)->toDateString()) {
            return response()->json([
                'message' => 'La fecha del pago no puede ser anterior al inicio de la deuda.',
                'errors'  => ['fecha_pago' => ['Anterior al inicio de la deuda.']],
            ], 422);
        }

        if ($this->pagoDesdeGasto($deuda, $request->numero_cuota)) {
            return response()->json(['message' => 'Esta cuota se pagó desde Gastos. Edítala o elimínala desde el módulo de Gastos.'], 422);
        }

        // Deuda pagada: no se aceptan más pagos; y ningún pago puede superar lo pendiente
        $anterior = (float) DeudaPago::where('deuda_id', $deuda->id)->where('numero_cuota', $request->numero_cuota)->value('monto_pagado');
        $maximo = $deuda->maximoPago($anterior);
        if ($maximo <= 0.009) {
            return response()->json(['message' => "«{$deuda->nombre}» ya está pagada por completo. No se pueden registrar más pagos."], 422);
        }
        if ($request->monto_pagado > $maximo + 0.001) {
            return response()->json([
                'message' => 'El pago supera lo pendiente de la deuda ($' . number_format($maximo, 2) . ').',
                'errors'  => ['monto_pagado' => ['Supera lo pendiente.']],
            ], 422);
        }

        $pago = DeudaPago::updateOrCreate(
            ['deuda_id' => $deuda->id, 'numero_cuota' => $request->numero_cuota],
            ['monto_pagado' => $request->monto_pagado, 'fecha_pago' => $request->fecha_pago]
        );

        return response()->json($pago);
    }

    // DELETE /api/deudas/{deuda}/pagos/{cuota} — desmarcar pago
    public function eliminarPago(Request $request, Deuda $deuda, $numeroCuota)
    {
        if ($deuda->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        if ($this->pagoDesdeGasto($deuda, (int) $numeroCuota)) {
            return response()->json(['message' => 'Esta cuota se pagó desde Gastos. Elimínala desde el módulo de Gastos.'], 422);
        }

        DeudaPago::where('deuda_id', $deuda->id)
            ->where('numero_cuota', $numeroCuota)
            ->delete();

        return response()->json(['message' => 'Pago eliminado']);
    }

    private function pagoDesdeGasto(Deuda $deuda, int $cuota): bool
    {
        return $deuda->pagos()->where('numero_cuota', $cuota)->whereNotNull('gasto_id')->exists();
    }
}
