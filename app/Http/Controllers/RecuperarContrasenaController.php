<?php
namespace App\Http\Controllers;

use App\Mail\RecuperarContrasena;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Recuperación de contraseña:
 * 1. POST /olvide-contrasena {email}: envía un enlace (misma respuesta exista o no la cuenta).
 * 2. POST /restablecer-contrasena/validar {token}: el frontend comprueba el enlace antes de mostrar el formulario.
 * 3. POST /restablecer-contrasena {token, password, password_confirmation}: cambia la contraseña.
 * En la tabla password_resets se guarda solo el hash del token.
 */
class RecuperarContrasenaController extends Controller
{
    public const MINUTOS = 60;

    private const RESPUESTA = 'Si el correo pertenece a una cuenta, te enviamos un enlace para restablecer la contraseña.';

    public function solicitar(Request $request)
    {
        $request->validate(['email' => 'required|email'], ['email.required' => 'Ingresa tu correo.', 'email.email' => 'Ingresa un correo válido.']);
        $email = strtolower(trim($request->email));
        $user  = User::whereRaw('lower(email) = ?', [$email])->first();

        if ($user) {
            $token = Str::random(64);
            DB::table('password_resets')->where('email', $user->email)->delete(); // anula enlaces anteriores
            DB::table('password_resets')->insert([
                'email'      => $user->email,
                'token'      => hash('sha256', $token),
                'created_at' => now(),
            ]);
            $enlace = rtrim(config('app.frontend_url'), '/') . '/restablecer-contrasena?token=' . $token;
            try {
                Mail::to($user->email)->send(new RecuperarContrasena($user->name, $enlace, self::MINUTOS));
            } catch (Throwable $e) {
                // Se registra el error pero la respuesta no cambia (no revela si la cuenta existe)
                Log::error('No se pudo enviar el correo de recuperación', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['message' => self::RESPUESTA]);
    }

    public function validar(Request $request)
    {
        $request->validate(['token' => 'required|string']);
        $fila = $this->buscar($request->token);
        if (!$fila) {
            return $this->invalido();
        }
        // Se devuelve el correo enmascarado para que el usuario reconozca su cuenta
        return response()->json(['email' => $this->enmascarar($fila->email)]);
    }

    public function restablecer(Request $request)
    {
        $request->validate([
            'token'    => 'required|string',
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        ], [
            'password.regex' => 'La contraseña debe tener al menos una letra y un número.',
            'password.min'       => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $fila = $this->buscar($request->token);
        if (!$fila) {
            return $this->invalido();
        }
        $user = User::where('email', $fila->email)->first();
        if (!$user) {
            DB::table('password_resets')->where('email', $fila->email)->delete();
            return $this->invalido();
        }
        if (Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'La nueva contraseña debe ser distinta de la actual.',
                'errors'  => ['password' => ['La nueva contraseña debe ser distinta de la actual.']],
            ], 422);
        }

        DB::transaction(function () use ($user, $request) {
            $user->forceFill([
                'password'          => Hash::make($request->password),
                // Abrir el enlace prueba que el correo es suyo: si no estaba confirmado, queda confirmado
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $user->tokens()->delete(); // cierra todas las sesiones abiertas
            DB::table('password_resets')->where('email', $user->email)->delete();
        });

        PerfilController::avisarCambioContrasena($user);

        return response()->json(['message' => 'Tu contraseña se actualizó. Ya puedes iniciar sesión.']);
    }

    private function buscar(string $token): ?object
    {
        return DB::table('password_resets')
            ->where('token', hash('sha256', $token))
            ->where('created_at', '>', now()->subMinutes(self::MINUTOS))
            ->first();
    }

    private function invalido()
    {
        return response()->json([
            'message' => 'El enlace no es válido o ya venció. Pide uno nuevo.',
            'code'    => 'enlace_invalido',
        ], 422);
    }

    /** ana.perez@gmail.com -> a*******z@gmail.com */
    private function enmascarar(string $email): string
    {
        [$u, $d] = explode('@', $email) + [1 => ''];
        $visible = strlen($u) <= 2 ? substr($u, 0, 1) . '*' : substr($u, 0, 1) . str_repeat('*', max(1, strlen($u) - 2)) . substr($u, -1);
        return "$visible@$d";
    }
}
