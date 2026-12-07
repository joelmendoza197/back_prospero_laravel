<?php
namespace App\Http\Controllers;

use App\Models\Ahorro;
use App\Models\CierreMes;
use App\Models\Ingreso;
use App\Models\Meta;
use App\Models\Presupuesto;
use App\Models\User;
use App\Support\Meses;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cierre de mes: reutilizar lo que sobró en un mes pasado.
 *
 * Sobrante = lo que no se presupuestó
 *          + lo presupuestado que no se gastó (saldo de categorías y parte del plan sin categoría)
 *          + lo planificado en Ahorros que no se depositó.
 *
 * Al cerrar, el sobrante se reparte entre:
 *  - el mes siguiente: ingreso tipo "saldo_anterior" (suma al disponible para presupuestar, no es ingreso real)
 *  - ahorros: depósito sin categoría (opcionalmente asignado a una meta)
 * y el mes queda bloqueado para que sus números no cambien.
 */
class CierreController extends Controller
{
    // GET /api/cierres — meses cerrados del usuario
    public function index(Request $request)
    {
        return response()->json(
            CierreMes::where('user_id', $request->user()->id)->orderByDesc('mes')->get()
        );
    }

    // GET /api/cierres/{mes} — resumen del mes (cerrado o por cerrar)
    public function show(Request $request, string $mes)
    {
        $this->validarMes($mes);
        $userId = $request->user()->id;

        $cierre = CierreMes::where('user_id', $userId)->where('mes', $mes)->first();
        if ($cierre) {
            return response()->json(['cerrado' => true, 'cierre' => $cierre, 'siguiente' => Meses::siguiente($mes)]
                + $this->puedeReabrir($userId, $cierre));
        }

        return response()->json(['cerrado' => false, 'siguiente' => Meses::siguiente($mes)]
            + $this->calcular($userId, $mes) + $this->puedeCerrar($userId, $mes));
    }

    // POST /api/cierres  { mes, a_ahorros, meta_id? }
    public function store(Request $request)
    {
        $userId = $request->user()->id;
        $datos  = $request->validate([
            'mes'       => 'required|date_format:Y-m',
            'a_ahorros' => 'required|numeric|min:0',
            'meta_id'   => 'nullable|integer|exists:metas,id',
        ]);
        $mes = $datos['mes'];

        return DB::transaction(function () use ($userId, $mes, $datos) {
            User::whereKey($userId)->lockForUpdate()->first(); // serializa operaciones del usuario

            $estado = $this->puedeCerrar($userId, $mes);
            if (!$estado['puede_cerrar']) {
                return response()->json(['message' => $estado['motivo']], 422);
            }

            $c = $this->calcular($userId, $mes);
            $aAhorros = round((float) $datos['a_ahorros'], 2);
            if ($aAhorros > $c['total'] + 0.001) {
                return response()->json([
                    'message' => 'A ahorros no puede ir más que el sobrante ($' . number_format($c['total'], 2) . ').',
                    'errors'  => ['a_ahorros' => ['Supera el sobrante del mes.']],
                ], 422);
            }
            $metaId = $datos['meta_id'] ?? null;
            if ($metaId && !Meta::where('user_id', $userId)->whereKey($metaId)->exists()) {
                return response()->json(['message' => 'La meta no existe.'], 422);
            }
            $aSiguiente = round($c['total'] - $aAhorros, 2);
            $siguiente  = Meses::siguiente($mes);

            $ingreso = $aSiguiente > 0 ? Ingreso::create([
                'user_id'     => $userId,
                'tipo'        => Ingreso::TIPO_SALDO,
                'monto'       => $aSiguiente,
                'descripcion' => 'Saldo de ' . Meses::nombre($mes),
                'recurrencia' => 'ninguna',
                'fecha'       => "$siguiente-01",
            ]) : null;

            $ahorro = $aAhorros > 0 ? Ahorro::create([
                'user_id' => $userId,
                'tipo'    => 'deposito',
                'meta_id' => $metaId,
                'monto'   => $aAhorros,
                'fecha'   => Carbon::parse("$mes-01")->endOfMonth()->toDateString(),
            ]) : null;

            $cierre = CierreMes::create([
                'user_id'          => $userId,
                'mes'              => $mes,
                'sin_presupuestar' => $c['sin_presupuestar'],
                'sin_gastar'       => $c['sin_gastar'],
                'ahorro_pendiente' => $c['ahorro_pendiente'],
                'total'            => $c['total'],
                'a_siguiente'      => $aSiguiente,
                'a_ahorros'        => $aAhorros,
                'ingreso_id'       => $ingreso->id ?? null,
                'ahorro_id'        => $ahorro->id ?? null,
            ]);

            return response()->json($cierre, 201);
        });
    }

    // DELETE /api/cierres/{mes} — reabrir el mes
    public function destroy(Request $request, string $mes)
    {
        $this->validarMes($mes);
        $userId = $request->user()->id;

        return DB::transaction(function () use ($userId, $mes) {
            User::whereKey($userId)->lockForUpdate()->first();

            $cierre = CierreMes::where('user_id', $userId)->where('mes', $mes)->first();
            if (!$cierre) {
                return response()->json(['message' => 'Ese mes no está cerrado.'], 422);
            }
            $estado = $this->puedeReabrir($userId, $cierre);
            if (!$estado['puede_reabrir']) {
                return response()->json(['message' => $estado['motivo']], 422);
            }

            if ($cierre->ingreso_id) {
                Ingreso::whereKey($cierre->ingreso_id)->delete();
            }
            if ($cierre->ahorro_id) {
                Ahorro::whereKey($cierre->ahorro_id)->delete();
            }
            $cierre->delete();

            return response()->json(['message' => Meses::nombre($mes) . ' quedó abierto otra vez.']);
        });
    }

    /** Componentes del sobrante de un mes. */
    private function calcular(int $userId, string $mes): array
    {
        $presupuestos = Presupuesto::where('user_id', $userId)->where('mes', $mes)
            ->with(['items' => fn ($q) => $q->withGastado()])->get();

        $sinGastar = 0.0;
        $ahorroPendiente = 0.0;
        foreach ($presupuestos as $p) {
            foreach ($p->items as $i) {
                $saldo = max(0, $i->saldo);
                $i->es_ahorro ? $ahorroPendiente += $saldo : $sinGastar += $saldo;
            }
            // Parte del plan que nunca se repartió en categorías
            $sinGastar += max(0, (float) $p->monto_asignado - (float) $p->items->sum('monto_presupuestado'));
        }

        $sinPresupuestar = max(0, Meses::disponible($userId, $mes));

        return [
            'sin_presupuestar' => round($sinPresupuestar, 2),
            'sin_gastar'       => round($sinGastar, 2),
            'ahorro_pendiente' => round($ahorroPendiente, 2),
            'total'            => round($sinPresupuestar + $sinGastar + $ahorroPendiente, 2),
        ];
    }

    private function puedeCerrar(int $userId, string $mes): array
    {
        $motivo = null;
        if ($mes >= now()->format('Y-m')) {
            $motivo = 'Solo se pueden cerrar meses que ya terminaron.';
        } elseif (Meses::cerrado($userId, $mes)) {
            $motivo = 'Ese mes ya está cerrado.';
        } elseif (Meses::cerrado($userId, Meses::siguiente($mes))) {
            $motivo = Meses::nombre(Meses::siguiente($mes)) . ' ya está cerrado: reábrelo primero para poder pasarle el saldo.';
        }
        return ['puede_cerrar' => $motivo === null, 'motivo' => $motivo];
    }

    private function puedeReabrir(int $userId, CierreMes $cierre): array
    {
        $siguiente = Meses::siguiente($cierre->mes);
        $motivo = null;

        if (Meses::cerrado($userId, $siguiente)) {
            $motivo = Meses::nombre($siguiente) . ' también está cerrado: reábrelo primero.';
        } elseif ($cierre->a_siguiente > 0 && Meses::disponible($userId, $siguiente) - $cierre->a_siguiente < -0.001) {
            $motivo = 'No se puede reabrir: el saldo que pasó a ' . Meses::nombre($siguiente) . ' ya está presupuestado.';
        } elseif ($cierre->ahorro_id) {
            $ahorro = Ahorro::find($cierre->ahorro_id);
            if ($ahorro && Ahorro::saldo($userId, null, $ahorro->meta_id) - $ahorro->monto < -0.001) {
                $motivo = 'No se puede reabrir: parte de lo que pasó a ahorros ya fue retirado.';
            }
        }
        return ['puede_reabrir' => $motivo === null, 'motivo' => $motivo];
    }

    private function validarMes(string $mes): void
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes), 422, 'Mes inválido.');
    }
}
