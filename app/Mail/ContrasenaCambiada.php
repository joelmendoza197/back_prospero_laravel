<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Aviso de seguridad: la contraseña de la cuenta cambió. */
class ContrasenaCambiada extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $nombre, public string $enlaceRecuperar)
    {
    }

    public function build()
    {
        return $this->subject('Tu contraseña de Próspero cambió')->view('emails.contrasena-cambiada');
    }
}
