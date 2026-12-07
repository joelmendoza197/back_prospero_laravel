<?php
namespace App\Services;

use App\Mail\VerificarCorreo;
use App\Models\User;
use App\Models\VerificacionCorreo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Illuminate\Support\Str;

/**
 * Genera, envía y valida los enlaces de confirmación de correo.
 * El token en claro solo viaja en el correo; en la base se guarda su hash.
 */
class VerificacionCorreoService
{
    public const HORAS_VIGENCIA = 24;

    /**
     * Envía (o reenvía) el enlace. Anula los enlaces anteriores del mismo tipo.
     * Devuelve false si el servidor de correo falló (el error queda en el log).
     */
    public function enviar(User $user, string $email, string $tipo): bool
    {
        VerificacionCorreo::where('user_id', $user->id)->where('tipo', $tipo)->delete();

        $token = Str::random(64);
        VerificacionCorreo::create([
            'user_id'    => $user->id,
            'email'      => $email,
            'tipo'       => $tipo,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::HORAS_VIGENCIA),
        ]);

        $enlace = rtrim(config('app.frontend_url'), '/') . '/verificar-correo?token=' . $token;

        try {
            Mail::to($email)->send(new VerificarCorreo($user->name, $enlace, $tipo, self::HORAS_VIGENCIA));
            return true;
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el correo de verificación', [
                'user_id' => $user->id, 'tipo' => $tipo, 'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /** Busca un enlace vigente por su token en claro. */
    public function buscar(string $token): ?VerificacionCorreo
    {
        return VerificacionCorreo::where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();
    }
}
