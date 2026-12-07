<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTipoToIngresosTable extends Migration
{
    public function up()
    {
        Schema::table('ingresos', function (Blueprint $table) {
            // retiro_ahorro: dinero que vuelve de los ahorros. Suma al disponible para
            // presupuestar, pero no cuenta como ingreso en los totales.
            $table->string('tipo', 20)->default('ingreso')->after('user_id');
        });
    }

    public function down()
    {
        Schema::table('ingresos', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }
}
