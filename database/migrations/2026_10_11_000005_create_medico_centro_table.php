<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medico_centro', function (Blueprint $table) {
            $table->id('id_asignacion');
            $table->foreignId('id_medico')
                ->constrained('medicos', 'id_medico')->cascadeOnDelete();
            $table->foreignId('id_centro')
                ->constrained('centros_medicos', 'id_centro')->cascadeOnDelete();
            $table->string('horario_atencion', 255)->nullable();
            $table->timestamps();
            $table->unique(['id_medico', 'id_centro']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medico_centro');
    }
};
