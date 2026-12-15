<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cortes_caja', function (Blueprint $table) {
            $table->id();
            $table->date('fecha_corte');
            $table->integer('total_pedidos');
            $table->decimal('total_ventas', 10, 2);
            $table->json('resumen_productos');
            $table->json('detalle_pedidos');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cortes_caja');
    }
};
