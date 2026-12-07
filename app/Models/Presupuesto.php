<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Presupuesto extends Model
{
    protected $fillable = [
        'user_id',
        'nombre', 
        'mes',
        'monto_asignado', 
        'sobrante_real'
    ];

    // Todo plan nace con su categoría fija "Ahorros"
    protected static function booted()
    {
        static::created(function (Presupuesto $p) {
            $p->items()->create([
                'nombre'              => 'Ahorros',
                'es_ahorro'           => true,
                'es_fija'             => true,
                'porcentaje'          => 0,
                'monto_presupuestado' => 0,
                'orden'               => 0,
            ]);
        });
    }

    public function items()
    {
        return $this->hasMany(PresupuestoItem::class)->orderBy('orden');
    }
}