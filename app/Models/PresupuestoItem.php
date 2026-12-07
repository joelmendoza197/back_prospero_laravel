<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PresupuestoItem extends Model
{
    // monto_real ya no es editable: el saldo se calcula a partir de los gastos.
    protected $fillable = [
        'presupuesto_id', 'nombre', 'es_ahorro', 'es_fija', 'deuda_id', 'porcentaje',
        'monto_presupuestado', 'completado', 'orden'
    ];

    protected $casts = ['completado' => 'boolean', 'es_ahorro' => 'boolean', 'es_fija' => 'boolean'];

    // Se envían siempre en el JSON del item
    protected $appends = ['gastado', 'saldo'];

    // gastos_sum_monto lo genera withSum(); no hace falta enviarlo además de "gastado"
    protected $hidden = ['gastos_sum_monto', 'ahorros_sum_monto'];

    public function presupuesto()
    {
        return $this->belongsTo(Presupuesto::class);
    }

    public function gastos()
    {
        return $this->hasMany(Gasto::class);
    }

    // Categoría de pago de deuda: sus gastos registran pagos de cuotas
    public function deuda()
    {
        return $this->belongsTo(Deuda::class);
    }

    // Depósitos de ahorro (solo en la categoría fija Ahorros)
    public function ahorros()
    {
        return $this->hasMany(Ahorro::class);
    }

    /** Carga gastos + depósitos sumados en una sola consulta (evita N+1). */
    public function scopeWithGastado($q)
    {
        return $q->withSum('gastos', 'monto')->withSum('ahorros', 'monto');
    }

    /**
     * Total usado de esta categoría: gastos + depósitos de ahorro.
     * Usa withGastado() si se cargó (evita una consulta por item).
     */
    public function getGastadoAttribute(): float
    {
        if (!$this->exists) {
            return 0.0;
        }
        $gastos = array_key_exists('gastos_sum_monto', $this->attributes)
            ? (float) $this->attributes['gastos_sum_monto']
            : (float) $this->gastos()->sum('monto');
        $ahorros = array_key_exists('ahorros_sum_monto', $this->attributes)
            ? (float) $this->attributes['ahorros_sum_monto']
            : (float) $this->ahorros()->sum('monto');
        return round($gastos + $ahorros, 2);
    }

    /**
     * Saldo disponible = presupuestado - gastado.
     */
    public function getSaldoAttribute(): float
    {
        return round((float) $this->monto_presupuestado - $this->gastado, 2);
    }
}
