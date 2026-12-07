<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGastosTable extends Migration
{
    public function up()
    {
        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            // Categoría del presupuesto de la que se descuenta el gasto.
            // restrict: no se puede borrar una categoría que ya tiene gastos.
            $table->foreignId('presupuesto_item_id')->constrained('presupuesto_items')->onDelete('restrict');
            $table->string('descripcion');
            $table->decimal('monto', 10, 2);
            $table->date('fecha');
            $table->timestamps();

            $table->index(['user_id', 'fecha']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('gastos');
    }
}
