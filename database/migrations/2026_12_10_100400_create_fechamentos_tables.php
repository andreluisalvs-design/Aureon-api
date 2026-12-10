<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fechamento mensal. Competência = 1º dia do mês; o ciclo vai do dia 26
        // do mês anterior ao dia 25 do mês da competência.
        Schema::create('fechamentos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->date('competencia');
            $table->date('periodo_inicio');
            $table->date('periodo_fim');
            $table->string('status', 20)->default('aberto');
            $table->text('observacoes')->nullable();
            $table->foreignUuid('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('fechado_em')->nullable();
            $table->foreignUuid('fechado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['empresa_id', 'competencia']);
            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'status']);
        });

        DB::statement("ALTER TABLE fechamentos ADD CONSTRAINT fechamentos_status_valido CHECK (status IN ('aberto', 'fechado'))");
        DB::statement('ALTER TABLE fechamentos ADD CONSTRAINT fechamentos_competencia_valida CHECK (EXTRACT(DAY FROM competencia) = 1)');
        DB::statement("ALTER TABLE fechamentos ADD CONSTRAINT fechamentos_periodo_valido CHECK (periodo_inicio = (competencia - INTERVAL '1 month' + INTERVAL '25 days')::date AND periodo_fim = competencia + 24)");

        // Fotografia do fechamento por fornecedor.
        Schema::create('fechamentos_fornecedores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('fechamento_id');
            $table->uuid('fornecedor_id');
            $table->string('fornecedor_codigo', 20);
            $table->string('fornecedor_nome');
            $table->unsignedInteger('quantidade_lancamentos')->default(0);
            $table->decimal('quantidade_litros', 16, 3)->default(0);
            $table->decimal('valor_bruto', 16, 2)->default(0);
            $table->decimal('total_creditos', 16, 2)->default(0);
            $table->decimal('descontos_lancamentos', 16, 2)->default(0);
            $table->decimal('descontos_despesas', 16, 2)->default(0);
            $table->decimal('total_descontos', 16, 2)->storedAs('descontos_lancamentos + descontos_despesas');
            $table->decimal('valor_liquido', 16, 2)->storedAs('valor_bruto + total_creditos - descontos_lancamentos - descontos_despesas');
            $table->text('observacoes')->nullable();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'fechamento_id'])
                ->references(['empresa_id', 'id'])->on('fechamentos')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fornecedores')->restrictOnDelete();

            $table->unique(['fechamento_id', 'fornecedor_id']);
            $table->unique(['empresa_id', 'id']);
            $table->index('fornecedor_id');
        });

        Schema::create('fechamentos_lancamentos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('fechamento_fornecedor_id');
            $table->uuid('lancamento_id')->unique();
            $table->date('periodo_inicio');
            $table->date('periodo_fim');
            $table->decimal('quantidade_litros', 14, 3);
            $table->decimal('preco_litro', 12, 4);
            $table->decimal('valor_bruto', 16, 2);
            $table->decimal('creditos', 16, 2)->default(0);
            $table->decimal('descontos', 16, 2)->default(0);
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'fechamento_fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fechamentos_fornecedores')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'lancamento_id'])
                ->references(['empresa_id', 'id'])->on('lancamentos')->restrictOnDelete();

            $table->index('fechamento_fornecedor_id');
        });

        Schema::create('fechamentos_despesas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('fechamento_fornecedor_id');
            $table->uuid('despesa_id')->unique();
            $table->string('descricao');
            $table->string('categoria_nome', 120);
            $table->date('data_competencia');
            $table->decimal('valor', 16, 2);
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'fechamento_fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fechamentos_fornecedores')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'despesa_id'])
                ->references(['empresa_id', 'id'])->on('despesas')->restrictOnDelete();

            $table->index('fechamento_fornecedor_id');
        });

        DB::statement('ALTER TABLE fechamentos_despesas ADD CONSTRAINT fechamentos_despesas_valor_valido CHECK (valor > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('fechamentos_despesas');
        Schema::dropIfExists('fechamentos_lancamentos');
        Schema::dropIfExists('fechamentos_fornecedores');
        Schema::dropIfExists('fechamentos');
    }
};
