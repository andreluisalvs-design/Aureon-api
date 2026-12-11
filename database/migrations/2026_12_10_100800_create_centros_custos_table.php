<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centros_custos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('conta_bancaria_id');
            $table->string('codigo', 30);
            $table->string('nome', 120);
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();
            $table->unique(['empresa_id', 'id']);
            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'conta_bancaria_id', 'ativo']);
            $table->foreign(['empresa_id', 'conta_bancaria_id'])->references(['empresa_id', 'id'])->on('contas_bancarias')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('centros_custos');
    }
};
