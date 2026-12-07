<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMetasTable extends Migration
{
    public function up()
    {
        Schema::create('metas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('nombre');
            $table->decimal('monto_objetivo', 12, 2);
            $table->date('fecha_inicio');
            // Cuánto se puede ahorrar al mes: monto fijo o % de un ingreso de referencia
            $table->string('modo', 12)->default('monto'); // monto | porcentaje
            $table->decimal('aporte_valor', 12, 2);        // $ o %
            $table->decimal('ingreso_referencia', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('metas');
    }
}
