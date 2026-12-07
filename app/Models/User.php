<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Mail\BienvenidaProspero;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;



class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'household_name',
        'email',
        'password',
        'base_currency',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'avatar_url', // guarda la ruta interna; al frontend se envía "avatar" (URL completa)
    ];

    protected $appends = ['avatar', 'terminos_pendientes'];

    /** true si el usuario no aceptó la versión vigente de los Términos y la Política de Privacidad. */
    public function getTerminosPendientesAttribute(): bool
    {
        return $this->terminos_version !== config('legal.version');
    }

    /**
     * URL pública de la imagen de perfil (o null).
     * La columna avatar_url guarda la ruta dentro del disco "public" (p. ej. avatars/1/xxx.webp).
     * url() usa el host de la petición, así la URL sirve aunque APP_URL sea otro.
     */
    public function getAvatarAttribute(): ?string
    {
        return $this->avatar_url ? url('storage/' . $this->avatar_url) : null;
    }

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];
    public function sendEmailVerificationNotification()
    {
        // Generamos la URL de verificación (puedes apuntar a una ruta de Laravel que luego redirija a React)
        $verificationUrl = $this->verificationUrl($this);
    
        // Aquí puedes usar una notificación personalizada o simplemente disparar tu Mailable
        // Para simplificar hoy, usaremos la lógica nativa pero con tu texto.
    }
}
