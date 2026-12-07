<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAhorrosTable extends Migration
{
    public function up()
    {
        Schema::create('ahorros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('tipo', 10); // deposito | retiro
            // Depósito: categoría Ahorros de la que se descuenta (restrict: no se borra si tiene depósitos)
            $table->foreignId('presupuesto_item_id')->nullable()->constrained('presupuesto_items')->onDelete('restrict');
            // Meta a la que se asigna (null = ahorro general). Si se borra la meta, queda como general.
            $table->foreignId('meta_id')->nullable()->constrained('metas')->onDelete('set null');
            // Retiro: ingreso generado como saldo disponible para presupuestar
            $table->foreignId('ingreso_id')->nullable()->constrained('ingresos')->onDelete('cascade');
            $table->decimal('monto', 12, 2);
            $table->date('fecha');
            $table->timestamps();

            $table->index(['user_id', 'fecha']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('ahorros');
    }
}
