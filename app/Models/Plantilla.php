<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plantilla extends Model
{
    protected $fillable = ['user_id', 'nombre', 'modo'];

    public const MODO_PORCENTAJE = 'porcentaje';
    public const MODO_MONTO      = 'monto';

    public function items()
    {
        return $this->hasMany(PlantillaItem::class)->orderBy('orden');
    }
}
