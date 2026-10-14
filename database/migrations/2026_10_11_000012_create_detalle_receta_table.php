<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detalle_receta', function (Blueprint $table) {
            $table->id('id_detalle');
            $table->foreignId('id_receta')
                ->constrained('recetas', 'id_receta')->cascadeOnDelete();
            $table->foreignId('id_medicamento')
                ->constrained('medicamentos', 'id_medicamento')->restrictOnDelete();
            $table->string('dosis', 100);
            $table->string('frecuencia', 100);
            $table->string('duracion', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detalle_receta');
    }
};
