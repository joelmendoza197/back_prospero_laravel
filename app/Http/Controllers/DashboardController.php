<?php
namespace App\Http\Controllers;

use App\Models\Deuda;
use App\Models\Ingreso;
use App\Models\Presupuesto;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Datos del módulo de Inicio.
 *
 * GET /api/dashboard?mes=YYYY-MM
 *
 * Las secciones de gastos, ahorros y metas devuelven datos de ejemplo
 * (con "ejemplo": true) hasta que existan sus módulos. Al construirlos,
 * solo hay que reemplazar los métodos marcados con TODO.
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
            ->with('items')
            ->get();
        $totalAsignado = (float) $presupuestos->sum('monto_asignado');
        $totalGastado  = (float) $presupuestos->sum(fn ($p) => $p->items->sum('gastado'));

        // --- Gastos / Ahorros / Metas (ejemplo) -------------------------
        $gastos  = $this->gastosEjemplo($mes);
        $ahorros = $this->ahorrosEjemplo($mes, 12);
        $ahorroMes      = end($ahorros)['total'];
        $ahorroAnterior = $ahorros[count($ahorros) - 2]['total'];

        return response()->json([
            'mes' => $mes->format('Y-m'),

            'tarjetas' => [
                'ingresos' => $this->comparativa($ingresosMes, $ingresosAnterior),
                'gastos'   => $this->comparativa($gastos['actual'], $gastos['anterior']) + ['ejemplo' => true],
                'deudas'   => $this->comparativa($deudasMes, $deudasAnterior) + [
                    'activas' => $deudas->filter(fn ($d) => $this->pendienteDeuda($d, $mes) > 0)->count(),
                ],
                'ahorros'  => $this->comparativa($ahorroMes, $ahorroAnterior) + ['ejemplo' => true],
                'metas'    => $this->metasEjemplo(),
                'saldos'   => [
                    // Ingresos del mes que aún no se asignan a ningún presupuesto
                    'por_presupuestar' => round($ingresosMes - $totalAsignado, 2),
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

                // Reparto de los ingresos del mes entre presupuestos
                'presupuestos' => [
                    'total_ingresos' => $ingresosMes,
                    'items' => $presupuestos->map(fn ($p) => [
                        'nombre' => $p->nombre,
                        'monto'  => (float) $p->monto_asignado,
                    ])->values(),
                    'sin_asignar' => max(0, round($ingresosMes - $totalAsignado, 2)),
                ],

                // 12 meses que terminan en el mes buscado
                'ahorros' => ['ejemplo' => true, 'serie' => $ahorros],

                // 6 meses que terminan en el mes buscado
                'deudas' => collect(range(-5, 0))->map(function ($offset) use ($deudas, $mes) {
                    $m = $mes->copy()->addMonths($offset);
                    return ['mes' => $m->format('Y-m'), 'total' => $this->deudaPendiente($deudas, $m)];
                })->values(),
            ],
        ]);
    }

    /**
     * Misma regla que el módulo de Presupuestos: suma de ingresos con fecha dentro del mes.
     */
    private function totalIngresos(int $userId, Carbon $mes): float
    {
        return round((float) Ingreso::where('user_id', $userId)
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

        return max(0, (float) $deuda->valor_total - (float) $pagado);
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

    // ------------------------------------------------------------------
    // Datos de ejemplo. Son deterministas (no aleatorios) para que no
    // cambien en cada recarga.
    // ------------------------------------------------------------------

    /** TODO (módulo de gastos): sumar los gastos reales del mes y del anterior. */
    private function gastosEjemplo(Carbon $mes): array
    {
        $base = fn (Carbon $m) => 1800 + (($m->month * 37) % 9) * 45;
        return ['actual' => $base($mes), 'anterior' => $base($mes->copy()->subMonth())];
    }

    /** TODO (módulo de ahorros): saldo de ahorro real al cierre de cada mes. */
    private function ahorrosEjemplo(Carbon $mes, int $meses): array
    {
        $serie = [];
        for ($i = $meses - 1; $i >= 0; $i--) {
            $m = $mes->copy()->subMonths($i);
            $n = $m->year * 12 + $m->month;
            $serie[] = [
                'mes'   => $m->format('Y-m'),
                'total' => round(3000 + ($n % 120) * 85 + sin($n) * 260, 2),
            ];
        }
        return $serie;
    }

    /** TODO (módulo de metas): avance acumulado de todas las metas / suma de sus objetivos. */
    private function metasEjemplo(): array
    {
        return ['ejemplo' => true, 'porcentaje' => 65.0, 'acumulado' => 6500.0, 'objetivo' => 10000.0];
    }
}
