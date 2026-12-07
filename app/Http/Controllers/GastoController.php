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
            ->with('presupuesto:id,nombre')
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
            ]);

        $gastos = Gasto::where('user_id', $userId)
            ->whereIn('presupuesto_item_id', $categorias->pluck('id'))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->get(['id', 'presupuesto_item_id', 'descripcion', 'monto', 'fecha']);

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

            $gasto->fill($datos)->save();

            return response()->json(
                collect($gasto->toArray())->only(['id', 'presupuesto_item_id', 'descripcion', 'monto', 'fecha']),
                $status
            );
        });
    }
}
