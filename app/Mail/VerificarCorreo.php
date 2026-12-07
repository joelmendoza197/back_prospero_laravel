<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VerificarCorreo extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $nombre,
        public string $enlace,
        public string $tipo,   // registro | cambio
        public int $horas,
    ) {
    }

    public function build()
    {
        return $this
            ->subject($this->tipo === 'cambio' ? 'Confirma tu nuevo correo en Próspero' : 'Confirma tu cuenta de Próspero')
            ->view('emails.verificar-correo');
    }
}
