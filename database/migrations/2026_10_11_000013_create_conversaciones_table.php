<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversaciones', function (Blueprint $table) {
            $table->id('id_conversacion');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->foreignId('id_medico')
                ->constrained('medicos', 'id_medico')->cascadeOnDelete();
            $table->dateTime('fecha_creacion');
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['id_usuario', 'id_medico']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversaciones');
    }
};
