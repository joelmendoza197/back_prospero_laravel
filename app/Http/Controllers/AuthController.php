<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\VerificacionCorreo;
use App\Services\VerificacionCorreoService;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function register(Request $request)
{
    Log::info('¡El método de registro ha sido llamado!');
    // 1. Definimos las reglas
    $messages = [
        'email.unique' => 'Este correo electrónico ya está registrado en nuestra plataforma.',
        'password.confirmed' => 'Las contraseñas no coinciden.',
        'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        'email.email' => 'Por favor, ingresa una dirección de correo válida.',
    ];

    // Los correos se guardan en minúsculas: Ana@x.com y ana@x.com son la misma cuenta
    $request->merge(['email' => strtolower(trim((string) $request->email))]);

    $validated = $request->validate([
        'name' => 'required|string|max:255',
        'household_name' => 'required|string|max:255',
        'email' => 'required|string|email|max:255|unique:users',
        'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        // Consentimiento explícito de los Términos y la Política de Privacidad
        'acepta_terminos' => 'accepted',
    ], $messages + [
        'password.regex' => 'La contraseña debe tener al menos una letra y un número.',
        'acepta_terminos.accepted' => 'Debes aceptar los Términos del Servicio y la Política de Privacidad.',
    ]);

    // 2. Si pasa la validación, creamos el usuario
    $user = User::create([
        'name' => $validated['name'],
        'household_name' => $validated['household_name'],
        'email' => $validated['email'],
        'password' => Hash::make($validated['password']),
    ]);
    $user->forceFill(['terminos_aceptados_at' => now(), 'terminos_version' => config('legal.version')])->save();
    
    // La cuenta queda pendiente hasta que confirme el correo
    $enviado = app(VerificacionCorreoService::class)->enviar($user, $user->email, VerificacionCorreo::REGISTRO);

    // La cuenta queda creada aunque el correo falle: podrá pedir otro con "Reenviar"
    return response()->json([
        'message'        => $enviado
            ? 'Cuenta creada. Te enviamos un correo para confirmarla.'
            : 'Cuenta creada, pero no pudimos enviar el correo de confirmación. Usa "Reenviar correo" en unos minutos.',
        'email'          => $user->email,
        'correo_enviado' => $enviado,
    ], 201);
}

public function login(Request $request) {
    $fields = $request->validate([
        'email' => 'required|string',
        'password' => 'required|string'
    ]);

    // Revisar email (sin distinguir mayúsculas)
    $user = User::whereRaw('lower(email) = ?', [strtolower(trim($fields['email']))])->first();

    // Revisar password
    if (!$user || !Hash::check($fields['password'], $user->password)) {
        return response([
            'message' => 'Credenciales incorrectas'
        ], 401);
    }

    // Sin correo confirmado no se puede entrar
    if (!$user->email_verified_at) {
        return response()->json([
            'message' => 'Confirma tu correo para activar la cuenta. Revisa tu bandeja de entrada.',
            'code'    => 'correo_no_verificado',
            'email'   => $user->email,
        ], 403);
    }

        $token = $user->createToken('prospero_token')->plainTextToken;

    return response([
        'user' => $user,
        'token' => $token,
        // Minutos de vida del token (null = no vence)
        'expira_en' => config('sanctum.expiration'),
    ], 200);
}

// POST /api/verificar-correo  { token } — confirma un registro o un cambio de correo
public function verificarCorreo(Request $request, VerificacionCorreoService $servicio)
{
    $request->validate(['token' => 'required|string']);
    $v = $servicio->buscar($request->token);
    if (!$v) {
        return response()->json([
            'message' => 'El enlace no es válido o ya venció. Pide uno nuevo.',
            'code'    => 'enlace_invalido',
        ], 422);
    }

    return DB::transaction(function () use ($v) {
        $user = $v->user;

        if ($v->tipo === VerificacionCorreo::CAMBIO) {
            // Pudo haberlo tomado otra cuenta mientras tanto, o haberse cancelado el cambio
            $ocupado = User::where('email', $v->email)->where('id', '!=', $user->id)->exists();
            if ($ocupado || $user->pending_email !== $v->email) {
                $v->delete();
                return response()->json([
                    'message' => $ocupado ? 'Ese correo ya lo usa otra cuenta.' : 'Este cambio de correo fue cancelado.',
                    'code'    => 'enlace_invalido',
                ], 422);
            }
            $user->forceFill(['email' => $v->email, 'pending_email' => null, 'email_verified_at' => now()])->save();
        } else {
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        }

        $v->delete();
        return response()->json(['tipo' => $v->tipo, 'email' => $user->email]);
    });
}

// POST /api/reenviar-verificacion  { email } — reenvía el enlace de una cuenta sin confirmar
public function reenviarVerificacion(Request $request, VerificacionCorreoService $servicio)
{
    $request->validate(['email' => 'required|email']);
    $user = User::whereRaw('lower(email) = ?', [strtolower(trim($request->email))])->first();
    if ($user && !$user->email_verified_at && !$servicio->enviar($user, $user->email, VerificacionCorreo::REGISTRO)) {
        return response()->json(['message' => 'No pudimos enviar el correo en este momento. Intenta de nuevo en unos minutos.'], 503);
    }
    // Misma respuesta exista o no la cuenta: no revela qué correos están registrados
    return response()->json(['message' => 'Si la cuenta existe y no está confirmada, te enviamos un nuevo enlace.']);
}

// POST /api/logout — invalida el token actual en el servidor
public function logout(Request $request)
{
    $request->user()->currentAccessToken()->delete();
    return response()->json(['message' => 'Sesión cerrada']);
}

}
