<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Models\VerificacionCorreo;
use App\Services\VerificacionCorreoService;

/**
 * Configuración del usuario: datos personales, contraseña e imagen de perfil.
 */
class PerfilController extends Controller
{
    // GET /api/perfil
    public function show(Request $request)
    {
        return response()->json($request->user());
    }

    // PUT /api/perfil
    public function update(Request $request)
    {
        $user  = $request->user();
        $request->merge(['email' => strtolower(trim((string) $request->email))]);
        $datos = $request->validate([
            'name'           => 'required|string|max:255',
            'household_name' => 'required|string|max:255',
            'email'          => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ], [
            'name.required'           => 'Ingresa tu nombre.',
            'household_name.required' => 'Ingresa el nombre de tu hogar.',
            'email.unique'            => 'Ese correo ya está registrado en otra cuenta.',
            'email.email'             => 'Ingresa un correo válido.',
        ]);

        // El correo no cambia aquí: queda pendiente hasta que se confirme desde el nuevo correo
        $nuevoEmail = strtolower(trim($datos['email']));
        unset($datos['email']);
        $user->update($datos);

        $mensaje = 'Datos guardados.';
        if ($nuevoEmail !== strtolower($user->email)) {
            $user->forceFill(['pending_email' => $nuevoEmail])->save();
            $mensaje = app(VerificacionCorreoService::class)->enviar($user, $nuevoEmail, VerificacionCorreo::CAMBIO)
                ? "Te enviamos un enlace a {$nuevoEmail}. El cambio se aplicará cuando lo confirmes."
                : "Guardamos el cambio a {$nuevoEmail}, pero no pudimos enviar el correo. Usa \"Reenviar correo\" en unos minutos.";
        } elseif ($user->pending_email) {
            // Volvió a escribir su correo actual: se cancela el cambio pendiente
            $this->cancelarPendiente($user);
        }

        return response()->json(['user' => $user->fresh(), 'message' => $mensaje]);
    }

    // POST /api/perfil/correo-pendiente/reenviar
    public function reenviarCambio(Request $request, VerificacionCorreoService $servicio)
    {
        $user = $request->user();
        if (!$user->pending_email) {
            return response()->json(['message' => 'No hay ningún cambio de correo pendiente.'], 422);
        }
        if (User::where('email', $user->pending_email)->exists()) {
            $this->cancelarPendiente($user);
            return response()->json(['message' => 'Ese correo ya lo usa otra cuenta. Se canceló el cambio.'], 422);
        }
        if (!$servicio->enviar($user, $user->pending_email, VerificacionCorreo::CAMBIO)) {
            return response()->json(['message' => 'No pudimos enviar el correo en este momento. Intenta de nuevo en unos minutos.'], 503);
        }
        return response()->json(['message' => "Te reenviamos el enlace a {$user->pending_email}."]);
    }

    // DELETE /api/perfil/correo-pendiente
    public function cancelarCambio(Request $request)
    {
        $user = $request->user();
        $this->cancelarPendiente($user);
        return response()->json($user->fresh());
    }

    private function cancelarPendiente($user): void
    {
        $user->forceFill(['pending_email' => null])->save();
        VerificacionCorreo::where('user_id', $user->id)->where('tipo', VerificacionCorreo::CAMBIO)->delete();
    }

    // PUT /api/perfil/password
    public function password(Request $request)
    {
        $user = $request->user();
        $request->validate([
            'password_actual' => 'required|string',
            'password'        => 'required|string|min:8|confirmed|different:password_actual',
        ], [
            'password_actual.required' => 'Ingresa tu contraseña actual.',
            'password.min'             => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.confirmed'       => 'Las contraseñas no coinciden.',
            'password.different'       => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        if (!Hash::check($request->password_actual, $user->password)) {
            return response()->json([
                'message' => 'La contraseña actual no es correcta.',
                'errors'  => ['password_actual' => ['La contraseña actual no es correcta.']],
            ], 422);
        }

        $user->update(['password' => Hash::make($request->password)]);

        // Cierra las sesiones de otros dispositivos; la actual sigue activa
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Contraseña actualizada.']);
    }

    // POST /api/perfil/avatar   (multipart: avatar)
    public function avatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'avatar.required' => 'Elige una imagen.',
            'avatar.image'    => 'El archivo debe ser una imagen.',
            'avatar.mimes'    => 'Usa una imagen JPG, PNG o WEBP.',
            'avatar.max'      => 'La imagen no puede pesar más de 2 MB.',
        ]);

        $user = $request->user();
        $anterior = $user->avatar_url;

        // Nombre aleatorio: evita que el navegador muestre la versión vieja en caché
        $ruta = $request->file('avatar')->store("avatars/{$user->id}", 'public');
        $user->forceFill(['avatar_url' => $ruta])->save(); // no es asignable desde peticiones

        if ($anterior && Storage::disk('public')->exists($anterior)) {
            Storage::disk('public')->delete($anterior);
        }

        return response()->json($user->fresh());
    }

    // DELETE /api/perfil/avatar
    public function eliminarAvatar(Request $request)
    {
        $user = $request->user();
        if ($user->avatar_url) {
            Storage::disk('public')->delete($user->avatar_url);
            $user->forceFill(['avatar_url' => null])->save();
        }
        return response()->json($user->fresh());
    }
}
