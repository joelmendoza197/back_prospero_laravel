<?php
namespace App\Http\Controllers;

use App\Models\Presupuesto;
use App\Models\PresupuestoItem;
use App\Models\Ingreso;
use App\Models\Plantilla;
use App\Support\Meses;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\PresupuestoRequest;
use App\Http\Requests\PresupuestoItemRequest;
use Illuminate\Http\Request;

class PresupuestoController extends Controller
{
    // GET /api/presupuestos?mes=2026-05
    public function index(Request $request)
    {
        $mes = $request->mes ?? now()->format('Y-m');

        $presupuestos = Presupuesto::where('user_id', $request->user()->id)
            ->where('mes', $mes)
            ->with(['items' => fn ($q) => $q->withGastado()])
            ->latest()
            ->get();

        $ingresosReales  = $this->calcularTotalIngresos($request->user()->id, $mes, true);
        $retiros         = $this->calcularTotalIngresos($request->user()->id, $mes) - $ingresosReales;
        $saldoAnterior   = (float) Ingreso::where('user_id', $request->user()->id)->where('tipo', Ingreso::TIPO_SALDO)
            ->whereYear('fecha', substr($mes, 0, 4))->whereMonth('fecha', substr($mes, 5, 2))->sum('monto');
        $totalAsignado   = $presupuestos->sum('monto_asignado');
        $disponible      = $ingresosReales + $retiros - $totalAsignado;

        return response()->json([
            'presupuestos'   => $presupuestos,
            'total_ingresos' => $ingresosReales,
            'retiros_ahorro' => round($retiros - $saldoAnterior, 2), // dinero que volvió de los ahorros
            'saldo_anterior' => round($saldoAnterior, 2),           // sobrante del mes anterior (cierre)
            'cerrado'        => Meses::cerrado($request->user()->id, $mes),
            'total_asignado' => $totalAsignado,
            'disponible'     => round($disponible, 2),
        ]);
    }

    /**
     * Ingresos del mes. Por defecto incluye los retiros de ahorro (son saldo para presupuestar);
     * con $soloReales = true los excluye.
     */
    private function calcularTotalIngresos($userId, $mes, bool $soloReales = false)
    {
        [$anio, $mesNum] = explode('-', $mes);
        return Ingreso::where('user_id', $userId)
            ->when($soloReales, fn ($q) => $q->reales())
            ->whereYear('fecha', $anio)
            ->whereMonth('fecha', $mesNum)
            ->sum('monto');
    }

    // POST /api/presupuestos
    public function store(PresupuestoRequest $request)
    {
        $mes           = $request->mes;
        Meses::asegurarAbierto($request->user()->id, $mes);
        $totalIngresos = $this->calcularTotalIngresos($request->user()->id, $mes);
        $totalAsignado = Presupuesto::where('user_id', $request->user()->id)
            ->where('mes', $mes)
            ->sum('monto_asignado');
        $disponible = $totalIngresos - $totalAsignado;

        if ($disponible <= 0) {
            return response()->json([
                'message'    => 'No hay saldo para presupuestar. Registra primero un ingreso o retira parte de tus ahorros.',
                'disponible' => round($disponible, 2),
            ], 422);
        }

        if ($request->monto_asignado > $disponible + 0.01) {
            return response()->json([
                'message'    => 'El monto asignado excede el disponible.',
                'disponible' => $disponible,
            ], 422);
        }

        $plantilla = null;
        if ($request->plantilla_id) {
            $plantilla = Plantilla::where('user_id', $request->user()->id)->with('items')->find($request->plantilla_id);
            if (!$plantilla) {
                return response()->json(['message' => 'La plantilla no existe.'], 422);
            }
            // Con montos fijos, el plan tiene que alcanzar para todas las categorías
            $totalPlantilla = round($plantilla->items->sum('monto'), 2);
            if ($plantilla->modo === Plantilla::MODO_MONTO && $request->monto_asignado + 0.001 < $totalPlantilla) {
                return response()->json([
                    'message' => 'La plantilla «' . $plantilla->nombre . '» suma $' . number_format($totalPlantilla, 2)
                        . ' en montos fijos. Asigna al menos ese monto al plan.',
                ], 422);
            }
        }

        $presupuesto = DB::transaction(function () use ($request, $plantilla) {
            $datos = collect($request->validated())->except('plantilla_id')->all();
            $presupuesto = Presupuesto::create($datos + ['user_id' => $request->user()->id]);

            // Desde plantilla: % del monto asignado, o monto fijo (y su % se recalcula)
            if ($plantilla) {
                $asignado = (float) $presupuesto->monto_asignado;
                foreach ($plantilla->items as $i => $pi) {
                    $valores = $plantilla->modo === Plantilla::MODO_MONTO
                        ? [
                            'monto_presupuestado' => $pi->monto,
                            'porcentaje'          => $asignado > 0 ? round($pi->monto / $asignado * 100, 2) : 0,
                        ]
                        : [
                            'porcentaje'          => $pi->porcentaje,
                            'monto_presupuestado' => round($pi->porcentaje / 100 * $asignado, 2),
                        ];
                    if ($pi->es_fija) {
                        // La categoría fija Ahorros ya la creó el modelo: solo se le aplica su %
                        $presupuesto->items()->where('es_fija', true)->update($valores);
                    } else {
                        // Ahorros adicionales y pagos de deuda conservan su tipo (si la deuda se borró, queda normal)
                        $deudaId = $pi->deuda_id && \App\Models\Deuda::where('user_id', $presupuesto->user_id)->whereKey($pi->deuda_id)->exists()
                            ? $pi->deuda_id : null;
                        $presupuesto->items()->create($valores + [
                            'nombre' => $pi->nombre, 'orden' => $i + 1, 'es_ahorro' => $pi->es_ahorro, 'deuda_id' => $deudaId,
                        ]);
                    }
                }

                // Los % se guardan con 2 decimales: si la plantilla reparte ~100 %, los centavos que se pierden
                // al redondear van a la categoría más grande para que el plan quede repartido completo
                $totalPct = (float) $plantilla->items->sum('porcentaje');
                if ($plantilla->modo !== Plantilla::MODO_MONTO && abs($totalPct - 100) <= 0.1) {
                    $diferencia = round($asignado - (float) $presupuesto->items()->sum('monto_presupuestado'), 2);
                    if ($diferencia != 0 && abs($diferencia) <= 1) {
                        $mayor = $presupuesto->items()->orderByDesc('monto_presupuestado')->first();
                        $mayor->update(['monto_presupuestado' => round((float) $mayor->monto_presupuestado + $diferencia, 2)]);
                    }
                }
            }
            return $presupuesto;
        });

        return response()->json($presupuesto->load('items'), 201);
    }   

    // PUT /api/presupuestos/{presupuesto}
    public function update(PresupuestoRequest $request, Presupuesto $presupuesto)
    {
        if ($presupuesto->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        // Validar que el nuevo monto no exceda disponible (excluye el propio plan)
        $mes           = $request->mes ?? $presupuesto->mes;
        Meses::asegurarAbierto($request->user()->id, $presupuesto->mes, $mes);

        // Con gastos o ahorros registrados el plan no puede cambiar de mes
        $movimientos = $presupuesto->items()->where(fn ($q) => $q->has('gastos')->orHas('ahorros'))->exists();
        if ($mes !== $presupuesto->mes && $movimientos) {
            return response()->json(['message' => 'No se puede mover el plan a otro mes: ya tiene gastos o ahorros registrados.'], 422);
        }

        // El plan no puede quedar con menos de lo que ya repartió en categorías
        $repartido = round((float) $presupuesto->items()->sum('monto_presupuestado'), 2);
        if ($request->monto_asignado + 0.001 < $repartido) {
            return response()->json([
                'message' => 'Las categorías de este plan ya suman $' . number_format($repartido, 2) . '. Redúcelas antes de bajar el monto del plan.',
            ], 422);
        }
        $totalIngresos = $this->calcularTotalIngresos($request->user()->id, $mes);
        $totalAsignado = Presupuesto::where('user_id', $request->user()->id)
            ->where('mes', $mes)
            ->where('id', '!=', $presupuesto->id)
            ->sum('monto_asignado');
        $disponible = $totalIngresos - $totalAsignado;

        if ($request->monto_asignado > $disponible + 0.01) {
            return response()->json([
                'message'    => 'El monto asignado excede el disponible.',
                'disponible' => $disponible,
            ], 422);
        }

        $presupuesto->update($request->validated());
        return response()->json($presupuesto->load('items'));
    }

    // DELETE /api/presupuestos/{presupuesto}
    public function destroy(Request $request, Presupuesto $presupuesto)
    {
        if ($presupuesto->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        Meses::asegurarAbierto($request->user()->id, $presupuesto->mes);

        $conGastos = $presupuesto->items()->has('gastos')->exists();
        if ($conGastos) {
            return response()->json([
                'message' => 'No se puede eliminar: este presupuesto tiene gastos registrados. Elimina primero esos gastos.',
            ], 422);
        }
        if ($presupuesto->items()->has('ahorros')->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar: su categoría Ahorros tiene depósitos registrados. Elimínalos primero en Ahorros.',
            ], 422);
        }

        $presupuesto->delete();
        return response()->json(['message' => 'Presupuesto eliminado']);
    }

    // POST /api/presupuestos/{presupuesto}/items
    public function storeItem(PresupuestoItemRequest $request, Presupuesto $presupuesto)
    {
        if ($presupuesto->user_id !== $request->user()->id)
            return response()->json(['message' => 'No autorizado'], 403);

        Meses::asegurarAbierto($request->user()->id, $presupuesto->mes);
        if ($r = $this->verificarReparto($presupuesto, (float) $request->monto_presupuestado)) {
            return $r;
        }

        $datos = $request->validated();
        $tipo  = $datos['tipo'] ?? 'normal';
        $deudaId = null;
        if ($tipo === 'deuda') {
            $deuda = \App\Models\Deuda::where('user_id', $request->user()->id)->find($datos['deuda_id']);
            if (!$deuda) {
                return response()->json(['message' => 'La deuda no existe.'], 422);
            }
            if ($presupuesto->items()->where('deuda_id', $deuda->id)->exists()) {
                return response()->json(['message' => "Este plan ya tiene una categoría de pago para «{$deuda->nombre}»."], 422);
            }
            $deudaId = $deuda->id;
        }

        $orden = $presupuesto->items()->max('orden') + 1;
        $item = $presupuesto->items()->create(array_merge(
            collect($datos)->except(['tipo', 'deuda_id'])->all(),
            ['orden' => $orden, 'es_ahorro' => $tipo === 'ahorro', 'es_fija' => false, 'deuda_id' => $deudaId]
        ));
        return response()->json($item, 201);
    }

    // PUT /api/presupuestos/{presupuesto}/items/{item}
    public function updateItem(PresupuestoItemRequest $request, Presupuesto $presupuesto, PresupuestoItem $item)
    {
        if ($presupuesto->user_id !== $request->user()->id || $item->presupuesto_id !== $presupuesto->id)
            return response()->json(['message' => 'No autorizado'], 403);

        Meses::asegurarAbierto($request->user()->id, $presupuesto->mes);
        if ($r = $this->verificarReparto($presupuesto, (float) $request->monto_presupuestado, $item->id)) {
            return $r;
        }

        // No se puede presupuestar menos de lo que ya se gastó en la categoría
        $gastado = $item->gastado;
        if ((float) $request->monto_presupuestado + 0.001 < $gastado) {
            $msg = "«{$item->nombre}» ya tiene gastos por $" . number_format($gastado, 2) . '. El monto presupuestado no puede ser menor.';
            return response()->json([
                'message' => $msg,
                'gastado' => $gastado,
                'errors'  => ['monto_presupuestado' => [$msg]],
            ], 422);
        }

        $datos = collect($request->validated())->except(['tipo', 'deuda_id', 'es_ahorro', 'es_fija'])->all();
        if ($item->es_fija) {
            $datos['nombre'] = 'Ahorros'; // categoría fija: solo % y monto son editables
        }

        $item->update($datos);
        return response()->json($item);
    }

    // DELETE /api/presupuestos/{presupuesto}/items/{item}
    public function destroyItem(Request $request, Presupuesto $presupuesto, PresupuestoItem $item)
    {
        if ($presupuesto->user_id !== $request->user()->id || $item->presupuesto_id !== $presupuesto->id)
            return response()->json(['message' => 'No autorizado'], 403);

        Meses::asegurarAbierto($request->user()->id, $presupuesto->mes);

        if ($item->es_fija) {
            return response()->json(['message' => 'La categoría Ahorros es fija y no se puede eliminar.'], 422);
        }
        if ($item->ahorros()->exists()) {
            return response()->json(['message' => "No se puede eliminar «{$item->nombre}»: tiene ahorros registrados."], 422);
        }

        if ($item->gastos()->exists()) {
            return response()->json([
                'message' => "No se puede eliminar «{$item->nombre}»: tiene gastos registrados.",
            ], 422);
        }

        $item->delete();
        return response()->json(['message' => 'Item eliminado']);
    }

    /** La suma de las categorías no puede superar el monto asignado al plan. */
    private function verificarReparto(Presupuesto $presupuesto, float $nuevoMonto, ?int $excluirItem = null)
    {
        $otros = (float) $presupuesto->items()
            ->when($excluirItem, fn ($q) => $q->where('id', '!=', $excluirItem))
            ->sum('monto_presupuestado');
        $libre = round((float) $presupuesto->monto_asignado - $otros, 2);
        if ($nuevoMonto > $libre + 0.001) {
            return response()->json([
                'message' => 'Supera el monto del plan. Solo quedan $' . number_format(max(0, $libre), 2)
                    . ' por repartir en «' . $presupuesto->nombre . '».',
                'errors'  => ['monto_presupuestado' => ['Supera el monto del plan.']],
            ], 422);
        }
        return null;
    }
}
