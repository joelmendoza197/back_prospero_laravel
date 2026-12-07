<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Movimiento de ahorro: depósito (sale de una categoría Ahorros) o retiro (vuelve como ingreso tipo retiro_ahorro).
 */
class Ahorro extends Model
{
    protected $table = 'ahorros';

    protected $fillable = ['user_id', 'tipo', 'presupuesto_item_id', 'meta_id', 'ingreso_id', 'monto', 'fecha'];

    protected $casts = [
        'monto' => 'float',
        'fecha' => 'date:Y-m-d',
    ];

    public function item()
    {
        return $this->belongsTo(PresupuestoItem::class, 'presupuesto_item_id');
    }

    public function meta()
    {
        return $this->belongsTo(Meta::class);
    }

    public function ingreso()
    {
        return $this->belongsTo(Ingreso::class);
    }

    /** Saldo (depósitos - retiros) de un usuario, opcionalmente hasta una fecha y/o de una meta. */
    public static function saldo(int $userId, ?string $hasta = null, $metaId = 'todas'): float
    {
        $q = static::where('user_id', $userId);
        if ($hasta) {
            $q->where('fecha', '<=', $hasta);
        }
        if ($metaId !== 'todas') {
            $metaId === null ? $q->whereNull('meta_id') : $q->where('meta_id', $metaId);
        }
        $r = $q->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'deposito' THEN monto ELSE -monto END), 0) AS s")->value('s');
        return round((float) $r, 2);
    }
}
