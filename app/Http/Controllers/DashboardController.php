<?php
namespace App\Http\Controllers;

use App\Models\Ahorro;
use App\Models\CierreMes;
use App\Models\Deuda;
use App\Models\Gasto;
use App\Models\Ingreso;
use App\Models\Meta;
use App\Models\Presupuesto;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Datos del módulo de Inicio.
 *
 * GET /api/dashboard?mes=YYYY-MM
 *
 * Los "ingresos" son solo ingresos reales: los retiros de ahorro no cuentan como
 * ingreso, pero sí suman al saldo por presupuestar.
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['mes' => ['nullable', 'date_format:Y-m']]);

        $userId   = $request->user()->id;
        $mes      = Carbon::createFromFormat('Y-m', $request->mes ?? now()->format('Y-m'))->startOfMonth();
        $anterior = $mes->copy()->subMonth();

        // --- Ingresos ---------------------------------------------------
        $ingresosMes      = $this->totalIngresos($userId, $mes);
        $ingresosAnterior = $this->totalIngresos($userId, $anterior);

        // --- Deudas (saldo pendiente al cierre de cada mes) -------------
        $deudas         = Deuda::where('user_id', $userId)->with('pagos')->get();
        $deudasMes      = $this->deudaPendiente($deudas, $mes);
        $deudasAnterior = $this->deudaPendiente($deudas, $anterior);

        // --- Presupuestos del mes ---------------------------------------
        $presupuestos  = Presupuesto::where('user_id', $userId)
            ->where('mes', $mes->format('Y-m'))
            ->with(['items' => fn ($q) => $q->withGastado()])
            ->get();
        $totalAsignado = (float) $presupuestos->sum('monto_asignado');
        $totalGastado  = (float) $presupuestos->sum(fn ($p) => $p->items->sum('gastado'));

        // --- Gastos (mes del presupuesto al que pertenece la categoría) --
        $gastosMes      = $this->totalGastos($userId, $mes);
        $gastosAnterior = $this->totalGastos($userId, $anterior);

        // --- Retiros de ahorro del mes (saldo para presupuestar) ---------
        // Incluye retiros de ahorro y el saldo que pasó del mes anterior
        $retirosMes = round((float) Ingreso::where('user_id', $userId)->where('tipo', '!=', Ingreso::TIPO_INGRESO)
            ->whereBetween('fecha', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()])
            ->sum('monto'), 2);

        // --- Ahorros: saldo al cierre del mes ----------------------------
        $ahorroMes      = Ahorro::saldo($userId, $mes->copy()->endOfMonth()->toDateString());
        $ahorroAnterior = Ahorro::saldo($userId, $anterior->copy()->endOfMonth()->toDateString());

        // --- Metas -------------------------------------------------------
        $metas = Meta::where('user_id', $userId)->get();
        $saldoMetas = $metas->mapWithKeys(fn ($m) => [$m->id => Ahorro::saldo($userId, null, $m->id)]);

        return response()->json([
            'mes' => $mes->format('Y-m'),

            'tarjetas' => [
                'ingresos' => $this->comparativa($ingresosMes, $ingresosAnterior),
                'gastos'   => $this->comparativa($gastosMes, $gastosAnterior),
                'deudas'   => $this->comparativa($deudasMes, $deudasAnterior) + [
                    'activas' => $deudas->filter(fn ($d) => $this->pendienteDeuda($d, $mes) > 0)->count(),
                ],
                'ahorros'  => $this->comparativa($ahorroMes, $ahorroAnterior),
                'metas'    => $this->resumenMetas($metas, $saldoMetas),
                'cierre'   => CierreMes::where('user_id', $userId)->where('mes', $mes->format('Y-m'))->first(),
                'saldos'   => [
                    // Ingresos + retiros de ahorro del mes que aún no se asignan a ningún presupuesto
                    'por_presupuestar' => round($ingresosMes + $retirosMes - $totalAsignado, 2),
                    // Lo asignado en presupuestos menos lo ya gastado
                    'por_gastar'       => round($totalAsignado - $totalGastado, 2),
                ],
            ],

            'graficas' => [
                // 5 meses centrados en el mes buscado (-2 .. +2)
                'ingresos' => collect(range(-2, 2))->map(function ($offset) use ($userId, $mes) {
                    $m = $mes->copy()->addMonths($offset);
                    return ['mes' => $m->format('Y-m'), 'total' => $this->totalIngresos($userId, $m)];
                })->values(),

                // Un plan por vista (con sus categorías) + resumen fijo del mes
                'presupuestos' => [
                    'disponible'       => round($ingresosMes + $retirosMes, 2),
                    // Entradas que no son ingresos reales, separadas por origen
                    'retiros_ahorro'   => round((float) Ingreso::where('user_id', $userId)->where('tipo', Ingreso::TIPO_RETIRO)
                        ->whereBetween('fecha', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()])->sum('monto'), 2),
                    'saldo_anterior'   => round((float) Ingreso::where('user_id', $userId)->where('tipo', Ingreso::TIPO_SALDO)
                        ->whereBetween('fecha', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()])->sum('monto'), 2),
                    'presupuestado'    => round($totalAsignado, 2),
                    'sin_presupuestar' => round($ingresosMes + $retirosMes - $totalAsignado, 2),
                    'planes' => $presupuestos->map(fn ($p) => [
                        'nombre'         => $p->nombre,
                        'monto_asignado' => round((float) $p->monto_asignado, 2),
                        'categorias'     => $p->items->map(fn ($i) => [
                            'nombre'    => $i->nombre,
                            'monto'     => round((float) $i->monto_presupuestado, 2),
                            'es_ahorro' => (bool) $i->es_ahorro,
                        ])->values(),
                        // Parte del plan que no se repartió en categorías
                        'sin_categoria'  => round((float) $p->monto_asignado - $p->items->sum('monto_presupuestado'), 2),
                    ])->values(),
                ],

                // 12 meses que terminan en el mes buscado
                'ahorros' => $this->serieAhorros($userId, $mes, $metas),

                // 6 meses que terminan en el mes buscado
                'deudas' => collect(range(-5, 0))->map(function ($offset) use ($deudas, $mes) {
                    $m = $mes->copy()->addMonths($offset);
                    return ['mes' => $m->format('Y-m'), 'total' => $this->deudaPendiente($deudas, $m)];
                })->values(),
            ],
        ]);
    }

    /**
     * Ingresos reales con fecha dentro del mes (sin retiros de ahorro).
     */
    private function totalIngresos(int $userId, Carbon $mes): float
    {
        return round((float) Ingreso::where('user_id', $userId)->reales()
            ->whereBetween('fecha', [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()])
            ->sum('monto'), 2);
    }

    /**
     * Saldo pendiente de una deuda al cierre del mes: valor total - pagos hechos hasta esa fecha.
     * Si la deuda aún no había empezado, cuenta como 0.
     */
    private function pendienteDeuda(Deuda $deuda, Carbon $mes): float
    {
        $cierre = $mes->copy()->endOfMonth();
        if (Carbon::parse($deuda->fecha_inicio)->gt($cierre)) {
            return 0.0;
        }
        $pagado = $deuda->pagos
            ->filter(fn ($p) => Carbon::parse($p->fecha_pago)->lte($cierre))
            ->sum('monto_pagado');

        // Mismo criterio que el módulo de Deudas: total a pagar (con intereses) - pagado
        return max(0, $deuda->total_a_pagar - (float) $pagado);
    }

    private function deudaPendiente($deudas, Carbon $mes): float
    {
        return round($deudas->sum(fn ($d) => $this->pendienteDeuda($d, $mes)), 2);
    }

    /**
     * Variación porcentual respecto al mes anterior.
     * variacion = null cuando el mes anterior fue 0 y el actual no (no hay base para comparar).
     */
    private function comparativa(float $actual, float $anterior): array
    {
        if ($anterior == 0.0) {
            $variacion = $actual == 0.0 ? 0.0 : null;
        } else {
            $variacion = round((($actual - $anterior) / $anterior) * 100, 1);
        }

        return [
            'total'     => round($actual, 2),
            'anterior'  => round($anterior, 2),
            'variacion' => $variacion,
        ];
    }

    /** Total de gastos cuyas categorías pertenecen a presupuestos del mes. */
    private function totalGastos(int $userId, Carbon $mes): float
    {
        return round((float) Gasto::where('user_id', $userId)
            ->whereHas('item.presupuesto', fn ($q) => $q->where('mes', $mes->format('Y-m')))
            ->sum('monto'), 2);
    }

    /** Avance de metas: promedio de los % de cada meta (cada uno topado en 100%). */
    private function resumenMetas($metas, $saldoMetas): array
    {
        if ($metas->isEmpty()) {
            return ['sin_metas' => true, 'porcentaje' => 0.0, 'acumulado' => 0.0, 'objetivo' => 0.0, 'cantidad' => 0, 'alcanzadas' => 0];
        }
        $pcts = $metas->map(fn ($m) => min(100, max(0, $saldoMetas[$m->id] / $m->monto_objetivo * 100)));
        return [
            'sin_metas'  => false,
            'porcentaje' => round($pcts->avg(), 1),
            'acumulado'  => round($saldoMetas->sum(), 2),
            'objetivo'   => round($metas->sum('monto_objetivo'), 2),
            'cantidad'   => $metas->count(),
            'alcanzadas' => $pcts->filter(fn ($p) => $p >= 100)->count(),
        ];
    }

    /**
     * Por mes: ahorro total, lo ahorrado en metas y lo que el plan de las metas preveía
     * (aporte mensual acumulado desde el inicio de cada meta, sin pasar de su objetivo).
     */
    private function serieAhorros(int $userId, Carbon $mes, $metas): array
    {
        $movs = Ahorro::where('user_id', $userId)->where('fecha', '<=', $mes->copy()->endOfMonth())
            ->get(['tipo', 'monto', 'fecha', 'meta_id']);
        $signo = fn ($a) => $a->tipo === 'deposito' ? $a->monto : -$a->monto;

        $serie = [];
        for ($i = 11; $i >= 0; $i--) {
            $m      = $mes->copy()->subMonths($i);
            $cierre = $m->copy()->endOfMonth();
            $hasta  = $movs->filter(fn ($a) => $a->fecha->lte($cierre));

            $plan = $metas->sum(function ($meta) use ($m) {
                $inicio = Carbon::parse($meta->fecha_inicio)->startOfMonth();
                if ($m->lt($inicio)) {
                    return 0;
                }
                $meses = $inicio->diffInMonths($m) + 1;
                return min($meta->monto_objetivo, $meses * $meta->aporte_mensual);
            });

            $serie[] = [
                'mes'        => $m->format('Y-m'),
                'total'      => round($hasta->sum($signo), 2),
                'metas'      => round($hasta->whereNotNull('meta_id')->sum($signo), 2),
                'metas_plan' => round($plan, 2),
            ];
        }
        return ['hay_metas' => $metas->isNotEmpty(), 'serie' => $serie];
    }
}
