<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ingreso extends Model
{
    protected $fillable = ['user_id', 'tipo', 'monto', 'descripcion', 'recurrencia', 'fecha'];

    public const TIPO_INGRESO = 'ingreso';
    public const TIPO_RETIRO  = 'retiro_ahorro';
    public const TIPO_SALDO   = 'saldo_anterior'; // sobrante del mes anterior (cierre de mes)

    /** Solo ingresos reales (excluye retiros de ahorro). */
    public function scopeReales($q)
    {
        return $q->where('tipo', self::TIPO_INGRESO);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
