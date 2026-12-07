<?php
namespace App\Http\Controllers;

use App\Models\Plantilla;
use App\Models\Presupuesto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Plantillas de presupuesto: guardan las categorías de un plan con su % y su monto.
 * Modo "porcentaje": al crear un plan cada categoría recibe % × monto asignado.
 * Modo "monto": cada categoría recibe su monto fijo.
 */
class PlantillaController extends Controller
{
    // GET /api/plantillas
    public function index(Request $request)
    {
        return response()->json(
            Plantilla::where('user_id', $request->user()->id)->with('items')->orderBy('nombre')->get()
        );
    }

    // POST /api/presupuestos/{presupuesto}/plantilla   { nombre, modo }
    public function storeDesdePresupuesto(Request $request, Presupuesto $presupuesto)
    {
        $userId = $request->user()->id;
        if ($presupuesto->user_id !== $userId) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        $datos = $request->validate(
            ['nombre' => 'required|string|max:255', 'modo' => 'nullable|in:porcentaje,monto'],
            ['nombre.required' => 'Ponle un nombre a la plantilla.']
        );
        $datos['modo'] = $datos['modo'] ?? Plantilla::MODO_PORCENTAJE;

        if (Plantilla::where('user_id', $userId)->where('nombre', $datos['nombre'])->exists()) {
            return response()->json([
                'message' => 'Ya tienes una plantilla con ese nombre.',
                'errors'  => ['nombre' => ['Ya tienes una plantilla con ese nombre.']],
            ], 422);
        }

        $asignado = (float) $presupuesto->monto_asignado;

        $plantilla = DB::transaction(function () use ($presupuesto, $datos, $userId, $asignado) {
            $plantilla = Plantilla::create(['user_id' => $userId, 'nombre' => $datos['nombre'], 'modo' => $datos['modo']]);
            foreach ($presupuesto->items as $i => $item) {
                // Se guarda el %; si no estaba, se calcula a partir del monto
                $pct = $item->porcentaje !== null
                    ? (float) $item->porcentaje
                    : ($asignado > 0 ? (float) $item->monto_presupuestado / $asignado * 100 : 0);
                $plantilla->items()->create([
                    'nombre'     => $item->nombre,
                    'porcentaje' => round($pct, 2),
                    'monto'      => round((float) $item->monto_presupuestado, 2),
                    'es_ahorro'  => (bool) $item->es_ahorro,
                    'es_fija'    => (bool) $item->es_fija,
                    'deuda_id'   => $item->deuda_id,
                    'orden'      => $i,
                ]);
            }
            return $plantilla;
        });

        return response()->json($plantilla->load('items'), 201);
    }

    // DELETE /api/plantillas/{plantilla}
    public function destroy(Request $request, Plantilla $plantilla)
    {
        if ($plantilla->user_id !== $request->user()->id) {
            return response()->json(['message' => 'No autorizado'], 403);
        }
        $plantilla->delete();
        return response()->json(['message' => 'Plantilla eliminada']);
    }
}
