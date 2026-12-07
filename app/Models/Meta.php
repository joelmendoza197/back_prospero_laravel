<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Meta extends Model
{
    protected $fillable = ['user_id', 'nombre', 'monto_objetivo', 'fecha_inicio', 'modo', 'aporte_valor', 'ingreso_referencia'];

    protected $casts = [
        'monto_objetivo'     => 'float',
        'aporte_valor'       => 'float',
        'ingreso_referencia' => 'float',
        'fecha_inicio'       => 'date:Y-m-d',
    ];

    public function ahorros()
    {
        return $this->hasMany(Ahorro::class);
    }

    /** Aporte mensual planificado en dinero. */
    public function getAporteMensualAttribute(): float
    {
        return $this->modo === 'porcentaje'
            ? round($this->aporte_valor / 100 * (float) $this->ingreso_referencia, 2)
            : round($this->aporte_valor, 2);
    }
}
