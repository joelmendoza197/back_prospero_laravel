<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Prueba la configuración de correo: php artisan correo:prueba tu@correo.com
 */
class CorreoPrueba extends Command
{
    protected $signature = 'correo:prueba {email : Dirección a la que se envía la prueba}';

    protected $description = 'Envía un correo de prueba y muestra la configuración usada';

    public function handle(): int
    {
        $mailer = config('mail.default');
        $smtp   = config('mail.mailers.smtp');

        $this->line("Mailer:    <info>{$mailer}</info>");
        if ($mailer === 'smtp') {
            $this->line("Servidor:  {$smtp['host']}:{$smtp['port']} (" . ($smtp['encryption'] ?: 'sin cifrado') . ')');
            $this->line('Usuario:   ' . ($smtp['username'] ?: '(vacío)'));
        }
        $this->line('Remitente: ' . config('mail.from.address'));

        if ($mailer === 'log') {
            $this->warn('MAIL_MAILER=log: el correo NO sale a internet, solo se escribe en storage/logs/laravel.log.');
        }

        try {
            Mail::raw('Si lees esto, Próspero ya puede enviar correos.', function ($m) {
                $m->to($this->argument('email'))->subject('Prueba de correo de Próspero');
            });
        } catch (Throwable $e) {
            $this->error('No se pudo enviar: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info($mailer === 'log' ? 'Correo escrito en el log.' : 'Correo enviado. Revisa la bandeja (y la carpeta de spam).');
        return self::SUCCESS;
    }
}
