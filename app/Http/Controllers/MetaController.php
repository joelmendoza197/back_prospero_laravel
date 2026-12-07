<?php
namespace App\Http\Controllers;

use App\Http\Requests\MetaRequest;
use App\Models\Ahorro;
use App\Models\Ingreso;
use App\Models\Meta;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Metas de ahorro. La predicción (tabla y gráfica) se calcula en el frontend a partir de
 * objetivo + aporte_mensual; aquí se entrega además lo ahorrado real mes a mes.
 */
class MetaController extends Controller
{
    // GET /api/metas
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $metas  = Meta::where('user_id', $userId)->orderBy('id')->get();

        $movs = Ahorro::where('user_id', $userId)->whereIn('meta_id', $metas->pluck('id'))
            ->orderBy('fecha')->get(['meta_id', 'tipo', 'monto', 'fecha'])
            ->groupBy('meta_id');

        return response()->json([
            // Sugerencia para el modo porcentaje: promedio de ingresos reales de los últimos 3 meses
            'ingreso_promedio' => $this->ingresoPromedio($userId),
            'metas' => $metas->map(fn (Meta $m) => $this->serializar($m, $movs->get($m->id, collect())))->values(),
        ]);
    }

    public function store(MetaRequest $request)
    {
        $meta = Meta::create($this->datos($request) + ['user_id' => $request->user()->id]);
        return response()->json($meta, 201);
    }

    public function update(MetaRequest $request, Meta $meta)
    {
        if ($meta->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        $meta->update($this->datos($request));
        return response()->json($meta);
    }

    public function destroy(Request $request, Meta $meta)
    {
        if ($meta->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        // Sus depósitos quedan como ahorro general (FK set null): el dinero no se pierde
        $meta->delete();
        return response()->json(['message' => 'Meta eliminada. Sus ahorros pasan al ahorro general.']);
    }

    private function datos(MetaRequest $request): array
    {
        $d = $request->validated();
        if ($d['modo'] === 'monto') {
            $d['ingreso_referencia'] = null;
        }
        return $d;
    }

    private function serializar(Meta $m, $movs): array
    {
        $ahorrado = round($movs->sum(fn ($a) => $a->tipo === 'deposito' ? $a->monto : -$a->monto), 2);

        // Ahorrado acumulado al cierre de cada mes, desde el inicio de la meta hasta hoy (máx. 60 meses)
        $serie  = [];
        $cursor = Carbon::parse($m->fecha_inicio)->startOfMonth();
        $fin    = now()->startOfMonth();
        // Lo depositado antes de la fecha de inicio cuenta desde el primer mes
        while ($cursor->lte($fin) && count($serie) < 60) {
            $cierre  = $cursor->copy()->endOfMonth();
            $serie[] = [
                'mes'       => $cursor->format('Y-m'),
                'acumulado' => round($movs->filter(fn ($a) => $a->fecha->lte($cierre))
                    ->sum(fn ($a) => $a->tipo === 'deposito' ? $a->monto : -$a->monto), 2),
            ];
            $cursor->addMonth();
        }

        return [
            'id'                 => $m->id,
            'nombre'             => $m->nombre,
            'monto_objetivo'     => $m->monto_objetivo,
            'fecha_inicio'       => $m->fecha_inicio->format('Y-m-d'),
            'modo'               => $m->modo,
            'aporte_valor'       => $m->aporte_valor,
            'ingreso_referencia' => $m->ingreso_referencia,
            'aporte_mensual'     => $m->aporte_mensual,
            'ahorrado'           => $ahorrado,
            'progreso'           => $m->monto_objetivo > 0 ? round(min(100, max(0, $ahorrado / $m->monto_objetivo * 100)), 1) : 0,
            'serie_real'         => $serie,
        ];
    }

    private function ingresoPromedio(int $userId): float
    {
        $desde = now()->startOfMonth()->subMonths(3);
        $hasta = now()->startOfMonth()->subDay();
        $total = (float) Ingreso::where('user_id', $userId)->reales()
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])->sum('monto');
        return round($total / 3, 2);
    }
}
