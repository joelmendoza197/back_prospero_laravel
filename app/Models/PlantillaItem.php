<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantillaItem extends Model
{
    protected $fillable = ['plantilla_id', 'nombre', 'porcentaje', 'monto', 'es_ahorro', 'es_fija', 'deuda_id', 'orden'];

    protected $casts = ['porcentaje' => 'float', 'monto' => 'float', 'es_ahorro' => 'boolean', 'es_fija' => 'boolean'];
}
