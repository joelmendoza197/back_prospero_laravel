<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCierresMesTable extends Migration
{
    public function up()
    {
        // Cierre de un mes pasado: lo que sobró pasa al mes siguiente y/o a ahorros.
        // Un mes cerrado no se puede modificar (hasta reabrirlo).
        Schema::create('cierres_mes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('mes', 7); // YYYY-MM
            $table->decimal('sin_presupuestar', 12, 2)->default(0);
            $table->decimal('sin_gastar', 12, 2)->default(0);       // saldo de categorías + parte del plan sin categoría
            $table->decimal('ahorro_pendiente', 12, 2)->default(0); // planificado en Ahorros y no depositado
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('a_siguiente', 12, 2)->default(0);
            $table->decimal('a_ahorros', 12, 2)->default(0);
            $table->foreignId('ingreso_id')->nullable()->constrained('ingresos')->onDelete('set null');
            $table->foreignId('ahorro_id')->nullable()->constrained('ahorros')->onDelete('set null');
            $table->timestamps();
            $table->unique(['user_id', 'mes']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('cierres_mes');
    }
}
