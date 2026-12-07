<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddModoToPlantillasTable extends Migration
{
    public function up()
    {
        // porcentaje: cada categoría recibe su % del monto asignado
        // monto:      cada categoría recibe un monto fijo
        Schema::table('plantillas', function (Blueprint $table) {
            $table->string('modo', 12)->default('porcentaje')->after('nombre');
        });
        Schema::table('plantilla_items', function (Blueprint $table) {
            $table->decimal('monto', 12, 2)->default(0)->after('porcentaje');
        });
    }

    public function down()
    {
        Schema::table('plantilla_items', fn (Blueprint $t) => $t->dropColumn('monto'));
        Schema::table('plantillas', fn (Blueprint $t) => $t->dropColumn('modo'));
    }
}
