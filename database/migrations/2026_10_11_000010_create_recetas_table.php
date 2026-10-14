<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recetas', function (Blueprint $table) {
            $table->id('id_receta');
            $table->foreignId('id_cita')->unique()
                ->constrained('citas', 'id_cita')->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->text('indicaciones_generales')->nullable();
            $table->date('fecha_emision');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recetas');
    }
};
