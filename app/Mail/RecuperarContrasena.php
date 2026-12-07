<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RecuperarContrasena extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $nombre,
        public string $enlace,
        public int $minutos,
    ) {
    }

    public function build()
    {
        return $this->subject('Restablece tu contraseña de Próspero')->view('emails.recuperar-contrasena');
    }
}
