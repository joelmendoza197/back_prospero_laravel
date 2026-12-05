<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PresupuestoItem extends Model
{
    // monto_real ya no es editable: el saldo se calcula a partir de los gastos.
    protected $fillable = [
        'presupuesto_id', 'nombre', 'porcentaje',
        'monto_presupuestado', 'completado', 'orden'
    ];

    protected $casts = ['completado' => 'boolean'];

    // Se envían siempre en el JSON del item
    protected $appends = ['gastado', 'saldo'];

    /**
     * Total gastado en esta categoría.
     * TODO (módulo de gastos): reemplazar por la suma real, p. ej.
     *   return (float) $this->gastos()->sum('monto');
     */
    public function getGastadoAttribute(): float
    {
        return 0.0;
    }

    /**
     * Saldo disponible = presupuestado - gastado.
     */
    public function getSaldoAttribute(): float
    {
        return round((float) $this->monto_presupuestado - $this->gastado, 2);
    }
}
