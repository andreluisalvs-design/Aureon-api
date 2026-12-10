<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lançamentos: litros entregues por fornecedor em um período.
        Schema::create('lancamentos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->uuid('fornecedor_id');
            $table->date('periodo_inicio');
            $table->date('periodo_fim');
            $table->decimal('quantidade_litros', 14, 3);
            $table->decimal('preco_litro', 12, 4);
            $table->decimal('creditos', 14, 2)->default(0);
            $table->decimal('descontos', 14, 2)->default(0);
            $table->text('observacoes')->nullable();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fornecedores')
                ->restrictOnDelete();

            $table->unique(['fornecedor_id', 'periodo_inicio', 'periodo_fim']);
            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'periodo_inicio', 'periodo_fim']);
        });

        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_periodo_valido CHECK (periodo_fim >= periodo_inicio)');
        DB::statement('ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_valores_validos CHECK (quantidade_litros >= 0 AND preco_litro >= 0 AND creditos >= 0 AND descontos >= 0)');

        Schema::create('despesas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->uuid('categoria_id');
            $table->uuid('fornecedor_id')->nullable();
            $table->uuid('forma_pagamento_id')->nullable();
            $table->string('descricao');
            $table->string('beneficiario')->nullable();
            $table->date('data_competencia');
            $table->date('data_vencimento')->nullable();
            $table->date('data_pagamento')->nullable();
            $table->decimal('valor', 14, 2);
            $table->string('status', 20)->default('pendente');
            $table->boolean('abatimento_confirmado')->default(false);
            $table->timestampTz('abatimento_confirmado_em')->nullable();
            $table->foreignUuid('abatimento_confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observacoes')->nullable();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'categoria_id'])
                ->references(['empresa_id', 'id'])->on('categorias_despesas')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fornecedores')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'forma_pagamento_id'])
                ->references(['empresa_id', 'id'])->on('formas_pagamento')
                ->restrictOnDelete();

            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'data_competencia']);
            $table->index('categoria_id');
            $table->index('fornecedor_id');
        });

        DB::statement('ALTER TABLE despesas ADD CONSTRAINT despesas_valor_valido CHECK (valor > 0)');
        DB::statement("ALTER TABLE despesas ADD CONSTRAINT despesas_status_valido CHECK (status IN ('pendente', 'pago', 'cancelado'))");
        DB::statement("ALTER TABLE despesas ADD CONSTRAINT despesas_pago_exige_data CHECK (status <> 'pago' OR data_pagamento IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('despesas');
        Schema::dropIfExists('lancamentos');
    }
};
