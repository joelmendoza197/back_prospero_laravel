<?php
namespace App\Http\Controllers;

use App\Http\Requests\AhorroRequest;
use App\Models\Ahorro;
use App\Models\Ingreso;
use App\Models\Meta;
use App\Models\PresupuestoItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\CierreMes;
use App\Support\Meses;

/**
 * Ahorros.
 * - Depósito: se descuenta del saldo de una categoría fija "Ahorros" y puede asignarse a una meta.
 * - Retiro: sale de una meta (o del ahorro general) y se registra como ingreso tipo retiro_ahorro,
 *   que suma al disponible para presupuestar pero no cuenta como ingreso real.
 */
class AhorroController extends Controller
{
    // GET /api/ahorros
    public function index(Request $request)
    {
        $userId = $request->user()->id;

        // Depósitos que vienen de un cierre de mes: id del ahorro => mes cerrado
        $deCierre = CierreMes::where('user_id', $userId)->whereNotNull('ahorro_id')->pluck('mes', 'ahorro_id');
        $cerrados = CierreMes::where('user_id', $userId)->pluck('mes')->all();

        $movimientos = Ahorro::where('user_id', $userId)
            ->with(['item:id,presupuesto_id,monto_presupuestado', 'item.presupuesto:id,nombre,mes', 'meta:id,nombre'])
            ->orderByDesc('fecha')->orderByDesc('id')
            ->get()
            ->map(fn (Ahorro $a) => [
                'id'                  => $a->id,
                // Sobrante de un mes cerrado: se gestiona reabriendo ese mes
                'cierre_mes'          => $deCierre[$a->id] ?? null,
                'bloqueado'           => isset($deCierre[$a->id]) || ($a->item && in_array($a->item->presupuesto->mes, $cerrados, true)),
                'tipo'                => $a->tipo,
                'fecha'               => $a->fecha->format('Y-m-d'),
                'monto'               => $a->monto,
                'presupuesto_item_id' => $a->presupuesto_item_id,
                'meta_id'             => $a->meta_id,
                'meta'                => $a->meta->nombre ?? null,
                // Lo planificado en la categoría Ahorros de la que salió el depósito
                'planificado'         => $a->item ? round((float) $a->item->monto_presupuestado, 2) : null,
            ]);

        // Categorías Ahorros de todos los planes, con su saldo
        $categorias = PresupuestoItem::where('es_ahorro', true)
            ->whereHas('presupuesto', fn ($q) => $q->where('user_id', $userId))
            ->with('presupuesto:id,nombre,mes')
            ->withGastado()
            ->get()
            ->sortByDesc(fn ($i) => $i->presupuesto->mes . sprintf('%06d', $i->id))
            ->values()
            ->map(fn ($i) => [
                'id'            => $i->id,
                'plan'          => $i->presupuesto->nombre,
                'nombre'        => $i->nombre,
                'es_fija'       => (bool) $i->es_fija,
                'mes'           => $i->presupuesto->mes,
                'presupuestado' => round((float) $i->monto_presupuestado, 2),
                // En un mes cerrado el saldo ya se liberó en el cierre
                'saldo'         => in_array($i->presupuesto->mes, $cerrados, true) ? 0.0 : $i->saldo,
                'cerrado'       => in_array($i->presupuesto->mes, $cerrados, true),
            ]);

        $metas = Meta::where('user_id', $userId)->orderBy('id')->get(['id', 'nombre'])
            ->map(fn ($m) => ['id' => $m->id, 'nombre' => $m->nombre, 'saldo' => Ahorro::saldo($userId, null, $m->id)]);

        return response()->json([
            'saldo_total'   => Ahorro::saldo($userId),
            'saldo_general' => Ahorro::saldo($userId, null, null), // sin meta asignada
            'movimientos'   => $movimientos,
            'categorias'    => $categorias,
            'metas'         => $metas,
        ]);
    }

    // POST /api/ahorros  (depósito)
    public function store(AhorroRequest $request)
    {
        return $this->guardarDeposito($request, new Ahorro(['user_id' => $request->user()->id, 'tipo' => 'deposito']), 201);
    }

    // PUT /api/ahorros/{ahorro}  (solo depósitos)
    public function update(AhorroRequest $request, Ahorro $ahorro)
    {
        if ($ahorro->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        if ($ahorro->tipo !== 'deposito') {
            return response()->json(['message' => 'Un retiro no se edita: elimínalo y regístralo de nuevo.'], 422);
        }
        return $this->guardarDeposito($request, $ahorro, 200);
    }

    // POST /api/ahorros/retirar
    public function retirar(Request $request)
    {
        $userId = $request->user()->id;
        $datos  = $request->validate([
            'monto'   => 'required|numeric|min:0.01',
            'fecha'   => 'required|date',
            'meta_id' => 'nullable|integer|exists:metas,id',
        ], ['monto.min' => 'El valor debe ser mayor a 0.']);

        Meses::asegurarAbierto($userId, Meses::de($datos['fecha']));

        return DB::transaction(function () use ($datos, $userId) {
            $this->bloquear($userId);

            $meta = null;
            if (!empty($datos['meta_id'])) {
                $meta = Meta::where('user_id', $userId)->find($datos['meta_id']);
                if (!$meta) {
                    return $this->error('meta_id', 'La meta no existe.');
                }
            }

            $disponible = Ahorro::saldo($userId, null, $meta->id ?? null);
            if ($datos['monto'] > $disponible + 0.001) {
                $origen = $meta ? "la meta «{$meta->nombre}»" : 'el ahorro general (sin meta)';
                return $this->error('monto', "Solo hay $" . number_format($disponible, 2) . " en $origen.");
            }

            $ingreso = Ingreso::create([
                'user_id'     => $userId,
                'tipo'        => Ingreso::TIPO_RETIRO,
                'monto'       => $datos['monto'],
                'descripcion' => 'Retiro de ahorro' . ($meta ? " · {$meta->nombre}" : ''),
                'recurrencia' => 'ninguna',
                'fecha'       => $datos['fecha'],
            ]);

            $retiro = Ahorro::create([
                'user_id'    => $userId,
                'tipo'       => 'retiro',
                'meta_id'    => $meta->id ?? null,
                'ingreso_id' => $ingreso->id,
                'monto'      => $datos['monto'],
                'fecha'      => $datos['fecha'],
            ]);

            return response()->json($retiro, 201);
        });
    }

    // DELETE /api/ahorros/{ahorro}
    public function destroy(Request $request, Ahorro $ahorro)
    {
        $userId = $request->user()->id;
        if ($ahorro->user_id !== $userId) {
            return response()->json(['message' => 'No autorizado'], 403);
        }

        return DB::transaction(function () use ($ahorro, $userId) {
            $this->bloquear($userId);

            if (CierreMes::where('ahorro_id', $ahorro->id)->exists()) {
                return response()->json(['message' => 'Este ahorro viene del cierre de un mes. Para quitarlo, reabre ese mes en Presupuestos.'], 422);
            }
            Meses::asegurarAbierto($userId, $ahorro->item ? $ahorro->item->presupuesto->mes : Meses::de($ahorro->fecha));

            if ($ahorro->tipo === 'deposito') {
                // No se puede quitar un depósito cuyo dinero ya se retiró
                if (Ahorro::saldo($userId, null, $ahorro->meta_id) - $ahorro->monto < -0.001) {
                    return response()->json(['message' => 'No se puede eliminar: parte de este ahorro ya fue retirado.'], 422);
                }
                $ahorro->delete();
            } else {
                // Al quitar un retiro desaparece su ingreso: el mes no puede quedar con más presupuestado que ingresos
                $mes = $ahorro->fecha->format('Y-m');
                $ingresos = (float) Ingreso::where('user_id', $userId)
                    ->whereYear('fecha', $ahorro->fecha->year)->whereMonth('fecha', $ahorro->fecha->month)
                    ->sum('monto');
                $asignado = (float) \App\Models\Presupuesto::where('user_id', $userId)->where('mes', $mes)->sum('monto_asignado');
                if ($ingresos - $ahorro->monto < $asignado - 0.001) {
                    return response()->json([
                        'message' => 'No se puede eliminar: ese dinero ya está asignado en los presupuestos de ' . $mes . '.',
                    ], 422);
                }
                $ahorro->ingreso()->delete(); // en cascada borra también este movimiento
                $ahorro->delete();
            }

            return response()->json(['message' => 'Movimiento eliminado']);
        });
    }

    private function guardarDeposito(AhorroRequest $request, Ahorro $ahorro, int $status)
    {
        $userId = $request->user()->id;
        $datos  = $request->validated();

        return DB::transaction(function () use ($datos, $ahorro, $userId, $status) {
            $this->bloquear($userId);

            $item = PresupuestoItem::with('presupuesto:id,user_id,mes')->find($datos['presupuesto_item_id']);
            if (!$item || !$item->es_ahorro || $item->presupuesto->user_id !== $userId) {
                return $this->error('presupuesto_item_id', 'Elige una categoría Ahorros válida.');
            }
            if ($ahorro->exists && !$ahorro->presupuesto_item_id) {
                return $this->error('monto', 'Este ahorro viene del cierre de un mes: se gestiona reabriendo ese mes.');
            }
            $meses = [$item->presupuesto->mes];
            if ($ahorro->exists && $ahorro->item) {
                $meses[] = $ahorro->item->presupuesto->mes;
            }
            Meses::asegurarAbierto($userId, ...$meses);

            $metaId = $datos['meta_id'] ?? null;
            if ($metaId && !Meta::where('user_id', $userId)->whereKey($metaId)->exists()) {
                return $this->error('meta_id', 'La meta no existe.');
            }

            // Saldo de la categoría (si se edita en la misma categoría, su monto anterior vuelve)
            $disponible = $item->saldo;
            if ($ahorro->exists && $ahorro->presupuesto_item_id === $item->id) {
                $disponible += $ahorro->monto;
            }
            if ($datos['monto'] > round($disponible, 2) + 0.001) {
                return $this->error('monto', $disponible <= 0
                    ? 'Esa categoría Ahorros ya no tiene saldo.'
                    : 'El valor supera el saldo planificado ($' . number_format($disponible, 2) . ').');
            }

            // Al editar, la meta de origen no puede quedar negativa (si ya se retiró de ella)
            if ($ahorro->exists) {
                $restante = Ahorro::saldo($userId, null, $ahorro->meta_id) - $ahorro->monto
                    + ($ahorro->meta_id === $metaId ? $datos['monto'] : 0);
                if ($restante < -0.001) {
                    return $this->error('monto', 'No se puede: parte de este ahorro ya fue retirado.');
                }
            }

            $ahorro->fill([
                'presupuesto_item_id' => $item->id,
                'meta_id'             => $metaId,
                'monto'               => $datos['monto'],
                'fecha'               => $datos['fecha'],
            ])->save();

            return response()->json($ahorro, $status);
        });
    }

    /** Serializa las operaciones de ahorro de un usuario. */
    private function bloquear(int $userId): void
    {
        User::whereKey($userId)->lockForUpdate()->first();
    }

    private function error(string $campo, string $msg)
    {
        return response()->json(['message' => $msg, 'errors' => [$campo => [$msg]]], 422);
    }
}
