<?php
namespace App\Http\Controllers;

use App\Http\Requests\GastoRequest;
use App\Models\Gasto;
use App\Models\PresupuestoItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\Meses;

/**
 * Gastos. Cada gasto se descuenta del saldo de una categoría (presupuesto_item).
 * El mes de un gasto es el mes del presupuesto al que pertenece su categoría.
 */
class GastoController extends Controller
{
    // GET /api/gastos?mes=2026-12
    public function index(Request $request)
    {
        $request->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $userId = $request->user()->id;
        $mes    = $request->mes ?? now()->format('Y-m');

        // Categorías de todos los presupuestos del mes, con su saldo
        $categorias = PresupuestoItem::query()
            ->whereHas('presupuesto', fn ($q) => $q->where('user_id', $userId)->where('mes', $mes))
            ->where('es_ahorro', false) // la categoría Ahorros se usa desde el módulo de Ahorros
            ->with(['presupuesto:id,nombre', 'deuda.pagos'])
            ->withGastado()
            ->orderBy('presupuesto_id')->orderBy('orden')
            ->get()
            ->map(fn ($i) => [
                'id'           => $i->id,
                'nombre'       => $i->nombre,
                'presupuesto'  => $i->presupuesto->nombre,
                'presupuestado'=> round((float) $i->monto_presupuestado, 2),
                'gastado'      => $i->gastado,
                'saldo'        => $i->saldo,
                // Categoría de pago de deuda: próxima cuota y su valor sugerido
                'deuda'        => $i->deuda ? [
                    'id'             => $i->deuda->id,
                    'nombre'         => $i->deuda->nombre,
                    'meses'          => (int) $i->deuda->meses,
                    'cuotas_pagadas' => $i->deuda->pagos->count(),
                    'pendiente'      => $i->deuda->pendiente,
                    'pagada'         => $i->deuda->pagada,
                    // Pagada: no hay próxima cuota. La sugerencia nunca supera lo pendiente
                    'proxima_cuota'  => $n = ($i->deuda->pagada ? null : $i->deuda->proximaCuota()),
                    'cuota_sugerida' => $n ? min($i->deuda->cuota($n), $i->deuda->pendiente) : null,
                ] : null,
            ]);

        $gastos = Gasto::where('user_id', $userId)
            ->whereIn('presupuesto_item_id', $categorias->pluck('id'))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->with('pago:id,gasto_id,numero_cuota')
            ->get(['id', 'presupuesto_item_id', 'descripcion', 'monto', 'fecha'])
            ->map(fn ($g) => collect($g->toArray())->except('pago')->put('numero_cuota', $g->pago->numero_cuota ?? null));

        return response()->json([
            'mes'                => $mes,
            'cerrado'            => Meses::cerrado($userId, $mes),
            'categorias'         => $categorias,
            'gastos'             => $gastos,
            'total_presupuestado'=> round($categorias->sum('presupuestado'), 2),
            'total_gastado'      => round($gastos->sum('monto'), 2),
            'saldo_disponible'   => round($categorias->sum('saldo'), 2),
        ]);
    }

    // POST /api/gastos
    public function store(GastoRequest $request)
    {
        return $this->guardar($request, new Gasto(['user_id' => $request->user()->id]), 201);
    }

    // PUT /api/gastos/{gasto}
    public function update(GastoRequest $request, Gasto $gasto)
    {
        if ($gasto->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        return $this->guardar($request, $gasto, 200);
    }

    // DELETE /api/gastos/{gasto}
    public function destroy(Request $request, Gasto $gasto)
    {
        if ($gasto->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        Meses::asegurarAbierto($request->user()->id, $gasto->item->presupuesto->mes);
        $gasto->delete();
        return response()->json(['message' => 'Gasto eliminado']);
    }

    /**
     * Crea o actualiza validando que el monto no exceda el saldo de la categoría.
     * El lockForUpdate evita que dos gastos simultáneos dejen la categoría en negativo.
     */
    private function guardar(GastoRequest $request, Gasto $gasto, int $status)
    {
        $datos = $request->validated();

        return DB::transaction(function () use ($datos, $gasto, $request, $status) {
            $item = PresupuestoItem::with('presupuesto:id,user_id,mes')
                ->lockForUpdate()
                ->find($datos['presupuesto_item_id']);

            if (!$item || $item->presupuesto->user_id !== $request->user()->id || $item->es_ahorro) {
                return response()->json([
                    'message' => 'La categoría no existe.',
                    'errors'  => ['presupuesto_item_id' => ['La categoría no existe.']],
                ], 422);
            }

            // Ni el mes de la categoría nueva ni el de la anterior pueden estar cerrados
            $meses = [$item->presupuesto->mes];
            if ($gasto->exists) {
                $meses[] = $gasto->item->presupuesto->mes;
            }
            Meses::asegurarAbierto($request->user()->id, ...$meses);

            // Si se edita un gasto de la misma categoría, su monto anterior vuelve al saldo
            $disponible = $item->saldo;
            if ($gasto->exists && $gasto->presupuesto_item_id === $item->id) {
                $disponible += (float) $gasto->monto;
            }

            if ((float) $datos['monto'] > round($disponible, 2) + 0.001) {
                $msg = $disponible <= 0
                    ? "La categoría «{$item->nombre}» ya no tiene saldo."
                    : 'El valor supera el saldo de «' . $item->nombre . '» ($' . number_format($disponible, 2) . ').';
                return response()->json([
                    'message'    => $msg,
                    'disponible' => round($disponible, 2),
                    'errors'     => ['monto' => [$msg]],
                ], 422);
            }

            // Pago de deuda: el gasto paga una cuota (la indicada o la próxima pendiente)
            $cuota = null;
            if ($item->deuda_id) {
                $deuda = $item->deuda;
                $actual = $gasto->exists ? $gasto->pago : null;

                // Deuda pagada o pago mayor a lo pendiente (al editar, el monto anterior vuelve a contar)
                $maximo = $deuda->maximoPago($actual && $actual->deuda_id === $deuda->id ? (float) $actual->monto_pagado : 0);
                if ($maximo <= 0.009) {
                    return $this->error('presupuesto_item_id', "«{$deuda->nombre}» ya está pagada por completo. No se pueden registrar más pagos.");
                }
                if ((float) $datos['monto'] > $maximo + 0.001) {
                    return $this->error('monto', "El pago supera lo pendiente de «{$deuda->nombre}» ($" . number_format($maximo, 2) . ').');
                }
                $cuota = $datos['numero_cuota'] ?? ($actual && $actual->deuda_id === $deuda->id ? $actual->numero_cuota : $deuda->proximaCuota($gasto->id));
                if (!$cuota) {
                    return $this->error('presupuesto_item_id', "«{$deuda->nombre}» ya tiene todas sus cuotas pagadas.");
                }
                if ($cuota > $deuda->meses) {
                    return $this->error('numero_cuota', "La deuda solo tiene {$deuda->meses} cuotas.");
                }
                $ocupada = $deuda->pagos()->where('numero_cuota', $cuota)
                    ->where(fn ($q) => $q->whereNull('gasto_id')->orWhere('gasto_id', '!=', $gasto->id ?? 0))->exists();
                if ($ocupada) {
                    return $this->error('numero_cuota', "La cuota {$cuota} de «{$deuda->nombre}» ya está pagada.");
                }
                if ($datos['fecha'] < \Carbon\Carbon::parse($deuda->fecha_inicio)->toDateString()) {
                    return $this->error('fecha', 'La fecha no puede ser anterior al inicio de la deuda.');
                }
            }

            $gasto->fill(collect($datos)->except('numero_cuota')->all())->save();

            if ($cuota) {
                \App\Models\DeudaPago::updateOrCreate(
                    ['gasto_id' => $gasto->id],
                    ['deuda_id' => $item->deuda_id, 'numero_cuota' => $cuota, 'monto_pagado' => $gasto->monto, 'fecha_pago' => $gasto->fecha]
                );
            } else {
                // Pasó a una categoría que no es de deuda: deja de ser un pago
                \App\Models\DeudaPago::where('gasto_id', $gasto->id)->delete();
            }

            return response()->json(
                collect($gasto->toArray())->only(['id', 'presupuesto_item_id', 'descripcion', 'monto', 'fecha'])->put('numero_cuota', $cuota),
                $status
            );
        });
    }

    private function error(string $campo, string $msg)
    {
        return response()->json(['message' => $msg, 'errors' => [$campo => [$msg]]], 422);
    }
}
