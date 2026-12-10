<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fornecedores (produtores de leite).
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('codigo', 20);
            $table->string('nome');
            $table->string('linha')->nullable();
            $table->string('telefone', 30)->nullable();
            $table->decimal('preco_litro', 12, 4)->default(0);
            $table->text('dados_bancarios')->nullable();
            $table->boolean('ativo')->default(true);
            $table->text('observacoes')->nullable();
            $table->timestampsTz();

            $table->unique(['empresa_id', 'codigo']);
            // Alvo das FKs compostas: impede vincular registros de outra empresa.
            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'nome']);
        });

        DB::statement('ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_preco_litro_valido CHECK (preco_litro >= 0)');

        Schema::create('categorias_despesas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('nome', 120);
            $table->string('tipo', 20);
            $table->string('regra_abatimento', 30)->default('nenhum');
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'nome', 'tipo']);
            $table->unique(['empresa_id', 'id']);
        });

        DB::statement("ALTER TABLE categorias_despesas ADD CONSTRAINT categorias_tipo_valido CHECK (tipo IN ('operacional', 'extra', 'fornecedor'))");
        DB::statement("ALTER TABLE categorias_despesas ADD CONSTRAINT categorias_regra_valida CHECK (regra_abatimento IN ('nenhum', 'quando_pago', 'confirmacao_manual'))");
        DB::statement("ALTER TABLE categorias_despesas ADD CONSTRAINT categorias_regra_somente_fornecedor CHECK (tipo = 'fornecedor' OR regra_abatimento = 'nenhum')");

        Schema::create('formas_pagamento', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('codigo', 60);
            $table->string('nome', 120);
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'codigo']);
            $table->unique(['empresa_id', 'id']);
        });

        DB::statement("ALTER TABLE formas_pagamento ADD CONSTRAINT formas_pagamento_nome_valido CHECK (btrim(nome) <> '')");
        DB::statement('CREATE UNIQUE INDEX formas_pagamento_nome_unico ON formas_pagamento (empresa_id, lower(btrim(nome)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('formas_pagamento');
        Schema::dropIfExists('categorias_despesas');
        Schema::dropIfExists('fornecedores');
    }
};
