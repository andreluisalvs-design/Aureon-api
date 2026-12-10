<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catálogo global de instituições financeiras (mantido pelo usuário master).
        Schema::create('bancos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 3)->unique();
            $table->string('nome');
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE bancos ADD CONSTRAINT bancos_codigo_valido CHECK (codigo ~ '^[0-9]{3}$')");
        DB::statement("ALTER TABLE bancos ADD CONSTRAINT bancos_nome_valido CHECK (btrim(nome) <> '')");

        // Bancos habilitados em cada empresa.
        Schema::create('empresas_bancos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignUuid('banco_id')->constrained('bancos')->restrictOnDelete();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'banco_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas_bancos');
        Schema::dropIfExists('bancos');
    }
};
