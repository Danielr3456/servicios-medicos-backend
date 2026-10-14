<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicos', function (Blueprint $table) {
            $table->id('id_medico');
            // Opcional: vincula al medico con su cuenta de acceso (rol = medico)
            $table->foreignId('id_usuario')->nullable()->unique()
                ->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('nombre_completo', 150);
            $table->foreignId('id_especialidad')
                ->constrained('especialidades', 'id_especialidad')->restrictOnDelete();
            $table->string('idioma', 100)->default('Español');
            $table->string('disponibilidad', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicos');
    }
};
