<?php
namespace App\Http\Controllers;

use App\Models\Ingreso;
use App\Support\Meses;
use App\Http\Requests\IngresoRequest;
use Illuminate\Http\Request;

class IngresoController extends Controller
{
    // GET /api/ingresos — solo los del usuario autenticado
    public function index(Request $request)
    {
        $ingresos = Ingreso::where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($ingresos);
    }

    // POST /api/ingresos
    public function store(IngresoRequest $request)
    {
        Meses::asegurarAbierto($request->user()->id, Meses::de($request->fecha));

        $ingreso = Ingreso::create(array_merge(
            $request->validated(),
            ['user_id' => $request->user()->id]
        ));

        return response()->json($ingreso, 201);
    }

    // PUT /api/ingresos/{id}
    public function update(IngresoRequest $request, Ingreso $ingreso)
    {
        // Verificar que el ingreso pertenece al usuario
        if ($ingreso->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }

        if ($r = $this->noEditable($ingreso)) {
            return $r;
        }
        $userId   = $request->user()->id;
        $mesViejo = Meses::de($ingreso->fecha);
        $mesNuevo = Meses::de($request->fecha);
        Meses::asegurarAbierto($userId, $mesViejo, $mesNuevo);

        // El mes de origen no puede quedar con más presupuestado que dinero
        $quita = (float) $ingreso->monto - ($mesViejo === $mesNuevo ? (float) $request->monto : 0);
        if ($r = $this->verificarPresupuestado($userId, $mesViejo, $quita)) {
            return $r;
        }

        $ingreso->update($request->validated());
        return response()->json($ingreso);
    }

    // DELETE /api/ingresos/{id}
    public function destroy(Request $request, Ingreso $ingreso)
    {
        if ($ingreso->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }

        if ($r = $this->noEditable($ingreso)) {
            return $r;
        }
        $mes = Meses::de($ingreso->fecha);
        Meses::asegurarAbierto($request->user()->id, $mes);
        if ($r = $this->verificarPresupuestado($request->user()->id, $mes, (float) $ingreso->monto)) {
            return $r;
        }

        $ingreso->delete();
        return response()->json(['message' => 'Ingreso eliminado']);
    }

    /** Los retiros de ahorro y los saldos de meses anteriores se gestionan en su propio módulo. */
    private function noEditable(Ingreso $ingreso)
    {
        if ($ingreso->tipo === Ingreso::TIPO_RETIRO) {
            return response()->json(['message' => 'Este ingreso es un retiro de ahorro. Gestiónalo desde el módulo de Ahorros.'], 422);
        }
        if ($ingreso->tipo === Ingreso::TIPO_SALDO) {
            return response()->json(['message' => 'Este ingreso es el saldo de un mes cerrado. Para quitarlo, reabre ese mes en Presupuestos.'], 422);
        }
        return null;
    }

    /** Quitar $monto del mes no puede dejar más presupuestado que dinero disponible. */
    private function verificarPresupuestado(int $userId, string $mes, float $monto)
    {
        if ($monto > 0 && Meses::disponible($userId, $mes) - $monto < -0.001) {
            return response()->json([
                'message' => 'No se puede: ese dinero ya está asignado en los presupuestos de ' . Meses::nombre($mes)
                    . '. Reduce primero esos presupuestos.',
            ], 422);
        }
        return null;
    }
}
