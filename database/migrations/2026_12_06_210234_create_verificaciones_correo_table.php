<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateVerificacionesCorreoTable extends Migration
{
    public function up()
    {
        // Nuevo correo esperando confirmación (el correo actual no cambia hasta confirmar)
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email')->nullable()->after('email');
        });

        Schema::create('verificaciones_correo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('email');                 // correo que se está confirmando
            $table->string('tipo', 10);              // registro | cambio
            $table->string('token_hash', 64)->unique(); // sha256 del token: el token en claro solo va en el correo
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Las cuentas que ya existen se dan por verificadas para no dejar a nadie fuera
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down()
    {
        Schema::dropIfExists('verificaciones_correo');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pending_email');
        });
    }
}
