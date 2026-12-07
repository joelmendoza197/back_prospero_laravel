<?php

namespace App\Console\Commands;

use App\Http\Controllers\RecuperarContrasenaController;
use App\Models\VerificacionCorreo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Borra datos de seguridad que ya no sirven (minimización de datos):
 * enlaces de verificación vencidos y enlaces de recuperación de contraseña vencidos.
 * Se ejecuta a diario desde el programador (app/Console/Kernel.php).
 */
class LimpiezaSeguridad extends Command
{
    protected $signature = 'seguridad:limpiar';

    protected $description = 'Elimina enlaces de verificación y de recuperación de contraseña vencidos';

    public function handle(): int
    {
        $v = VerificacionCorreo::where('expires_at', '<', now())->delete();
        $r = DB::table('password_resets')
            ->where('created_at', '<', now()->subMinutes(RecuperarContrasenaController::MINUTOS))
            ->delete();
        $this->info("Enlaces de verificación vencidos: {$v} · Enlaces de recuperación vencidos: {$r}");
        return self::SUCCESS;
    }
}
