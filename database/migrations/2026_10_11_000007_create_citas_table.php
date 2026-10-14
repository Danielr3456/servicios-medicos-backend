<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citas', function (Blueprint $table) {
            $table->id('id_cita');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->foreignId('id_medico')
                ->constrained('medicos', 'id_medico')->restrictOnDelete();
            $table->foreignId('id_estado')
                ->constrained('estados_cita', 'id_estado')->restrictOnDelete();
            $table->dateTime('fecha_hora');
            $table->text('motivo_consulta')->nullable();
            $table->timestamps();
            $table->index(['id_medico', 'fecha_hora']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citas');
    }
};
