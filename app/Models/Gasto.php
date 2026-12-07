<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gasto extends Model
{
    protected $fillable = ['user_id', 'presupuesto_item_id', 'descripcion', 'monto', 'fecha'];

    protected $casts = [
        'monto' => 'float',
        'fecha' => 'date:Y-m-d',
    ];

    // Pago de cuota creado por este gasto (categorías de pago de deuda)
    public function pago()
    {
        return $this->hasOne(DeudaPago::class);
    }

    public function item()
    {
        return $this->belongsTo(PresupuestoItem::class, 'presupuesto_item_id');
    }
}
