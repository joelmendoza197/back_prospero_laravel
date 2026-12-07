<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddEsAhorroToPresupuestoItemsTable extends Migration
{
    public function up()
    {
        Schema::table('presupuesto_items', function (Blueprint $table) {
            // Categoría fija "Ahorros": una por plan, no se puede borrar ni renombrar
            $table->boolean('es_ahorro')->default(false)->after('nombre');
        });

        // Los planes que ya existen reciben su categoría Ahorros (en 0)
        $now = now();
        DB::table('presupuestos')->orderBy('id')->each(function ($p) use ($now) {
            DB::table('presupuesto_items')->insert([
                'presupuesto_id'      => $p->id,
                'nombre'              => 'Ahorros',
                'es_ahorro'           => true,
                'porcentaje'          => 0,
                'monto_presupuestado' => 0,
                'monto_real'          => 0,
                'completado'          => false,
                'orden'               => 0,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        });
    }

    public function down()
    {
        DB::table('presupuesto_items')->where('es_ahorro', true)->delete();
        Schema::table('presupuesto_items', function (Blueprint $table) {
            $table->dropColumn('es_ahorro');
        });
    }
}
