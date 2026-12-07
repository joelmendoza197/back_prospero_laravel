<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTerminosToUsersTable extends Migration
{
    public function up()
    {
        // Registro del consentimiento: cuándo y qué versión de los términos aceptó cada usuario
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terminos_aceptados_at')->nullable()->after('email_verified_at');
            $table->string('terminos_version', 20)->nullable()->after('terminos_aceptados_at');
        });
    }

    public function down()
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['terminos_aceptados_at', 'terminos_version']));
    }
}
