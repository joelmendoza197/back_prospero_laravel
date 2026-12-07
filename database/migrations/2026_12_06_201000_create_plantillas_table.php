<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePlantillasTable extends Migration
{
    public function up()
    {
        // Plantilla de presupuesto: categorías con su % para crear planes rápido
        Schema::create('plantillas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('nombre');
            $table->timestamps();
        });

        Schema::create('plantilla_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plantilla_id')->constrained('plantillas')->onDelete('cascade');
            $table->string('nombre');
            $table->decimal('porcentaje', 6, 2)->default(0);
            $table->boolean('es_ahorro')->default(false); // % para la categoría fija Ahorros
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('plantilla_items');
        Schema::dropIfExists('plantillas');
    }
}
