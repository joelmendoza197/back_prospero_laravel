<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CategoriasAhorroExtraYPagoDeuda extends Migration
{
    public function up()
    {
        Schema::table('presupuesto_items', function (Blueprint $table) {
            // es_fija: la categoría "Ahorros" que trae cada plan (no se borra ni se renombra).
            // Las de ahorro adicionales tienen es_ahorro = true y es_fija = false.
            $table->boolean('es_fija')->default(false)->after('es_ahorro');
            // Categoría de pago de una deuda: sus gastos registran pagos de cuotas
            $table->foreignId('deuda_id')->nullable()->after('es_fija')->constrained('deudas')->onDelete('set null');
        });
        DB::table('presupuesto_items')->where('es_ahorro', true)->update(['es_fija' => true]);

        Schema::table('plantilla_items', function (Blueprint $table) {
            $table->boolean('es_fija')->default(false)->after('es_ahorro');
            $table->foreignId('deuda_id')->nullable()->after('es_fija')->constrained('deudas')->onDelete('set null');
        });
        DB::table('plantilla_items')->where('es_ahorro', true)->update(['es_fija' => true]);

        Schema::table('deuda_pagos', function (Blueprint $table) {
            // Pago creado desde un gasto: si el gasto se borra, el pago también
            $table->foreignId('gasto_id')->nullable()->after('deuda_id')->constrained('gastos')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::table('deuda_pagos', fn (Blueprint $t) => [$t->dropForeign(['gasto_id']), $t->dropColumn('gasto_id')]);
        Schema::table('plantilla_items', fn (Blueprint $t) => [$t->dropForeign(['deuda_id']), $t->dropColumn(['deuda_id', 'es_fija'])]);
        Schema::table('presupuesto_items', fn (Blueprint $t) => [$t->dropForeign(['deuda_id']), $t->dropColumn(['deuda_id', 'es_fija'])]);
    }
}
