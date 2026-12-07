<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CierreMes extends Model
{
    protected $table = 'cierres_mes';

    protected $fillable = ['user_id', 'mes', 'sin_presupuestar', 'sin_gastar', 'ahorro_pendiente', 'total',
        'a_siguiente', 'a_ahorros', 'ingreso_id', 'ahorro_id'];

    protected $casts = [
        'sin_presupuestar' => 'float', 'sin_gastar' => 'float', 'ahorro_pendiente' => 'float',
        'total' => 'float', 'a_siguiente' => 'float', 'a_ahorros' => 'float',
    ];
}
