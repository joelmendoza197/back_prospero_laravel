<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificacionCorreo extends Model
{
    protected $table = 'verificaciones_correo';

    protected $fillable = ['user_id', 'email', 'tipo', 'token_hash', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    public const REGISTRO = 'registro';
    public const CAMBIO   = 'cambio';

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
