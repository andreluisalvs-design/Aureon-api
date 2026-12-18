<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Módulo de vendas: produtos vendidos pelo laticínio (por kg) e as vendas, com
 * seus itens. Toda empresa começa com os produtos da casa (ver Produto::PADROES).
 */
return new class extends Migration
{
    private const ANTERIORES = [
        'incluir_fornecedores', 'editar_fornecedores', 'incluir_lancamentos', 'alterar_lancamentos',
        'incluir_despesas', 'alterar_despesas', 'registrar_pagamentos', 'autorizar_abatimentos',
        'consultar_fechamentos', 'efetivar_fechamentos', 'visualizar_dados_bancarios_fornecedores',
        'visualizar_contas_bancarias', 'visualizar_centros_custos', 'pagar_lancamentos',
    ];

    private const NOVAS = ['registrar_vendas', 'cadastrar_produtos'];

    /** Produtos com que as empresas já existentes começam (mesma lista de Produto::PADROES). */
    private const PRODUTOS = [
        ['QMB-G', 'Queijo Mussarela Barra G'],
        ['QM-P', 'Queijo Mussarela P'],
        ['QTR', 'Queijo Trança'],
        ['CRM', 'Creme'],
    ];

    public function up(): void
    {
        Schema::create('produtos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 30);
            $table->string('nome', 120);
            $table->string('unidade', 10)->default('kg');
            // Preço sugerido por unidade; a venda pode usar outro.
            $table->decimal('preco', 12, 2)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'codigo']);
            $table->unique(['empresa_id', 'id']);
        });

        DB::statement("ALTER TABLE produtos ADD CONSTRAINT produtos_valido CHECK (btrim(nome) <> '' AND btrim(codigo) <> '' AND unidade IN ('kg', 'un', 'l') AND (preco IS NULL OR preco >= 0))");
        DB::statement('CREATE UNIQUE INDEX produtos_nome_unico ON produtos (empresa_id, lower(nome))');

        Schema::create('vendas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->date('data_venda');
            $table->uuid('cliente_id')->nullable();
            $table->string('cliente_nome', 160)->nullable();
            $table->uuid('forma_pagamento_id')->nullable();
            $table->string('status', 20)->default('a_receber');
            $table->date('data_recebimento')->nullable();
            $table->decimal('valor_total', 14, 2)->default(0);
            $table->text('observacoes')->nullable();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'cliente_id'])->references(['empresa_id', 'id'])->on('fornecedores')->restrictOnDelete();
            $table->foreign(['empresa_id', 'forma_pagamento_id'])->references(['empresa_id', 'id'])->on('formas_pagamento')->restrictOnDelete();
            $table->unique(['empresa_id', 'numero']);
            $table->unique(['empresa_id', 'id']);
            $table->index(['empresa_id', 'data_venda']);
        });

        DB::statement("ALTER TABLE vendas ADD CONSTRAINT vendas_valida CHECK (status IN ('a_receber', 'recebido', 'cancelado') AND (status <> 'recebido' OR data_recebimento IS NOT NULL) AND valor_total >= 0)");

        Schema::create('vendas_itens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('venda_id');
            $table->uuid('produto_id');
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->decimal('quantidade', 14, 3);
            $table->decimal('preco_unitario', 12, 2);
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'venda_id'])->references(['empresa_id', 'id'])->on('vendas')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'produto_id'])->references(['empresa_id', 'id'])->on('produtos')->restrictOnDelete();
            $table->index('venda_id');
        });

        DB::statement('ALTER TABLE vendas_itens ADD COLUMN valor numeric(14,2) GENERATED ALWAYS AS (ROUND(quantidade * preco_unitario, 2)) STORED');
        DB::statement('ALTER TABLE vendas_itens ADD CONSTRAINT vendas_itens_valido CHECK (quantidade > 0 AND preco_unitario >= 0)');

        $this->restringir([...self::ANTERIORES, ...self::NOVAS]);

        // Produtos da casa nas empresas que já existem.
        $agora = now();
        foreach (DB::table('empresas')->pluck('id') as $empresaId) {
            foreach (self::PRODUTOS as [$codigo, $nome]) {
                DB::table('produtos')->insertOrIgnore([
                    'id' => (string) Str::uuid7(), 'empresa_id' => $empresaId, 'codigo' => $codigo, 'nome' => $nome,
                    'unidade' => 'kg', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendas_itens');
        Schema::dropIfExists('vendas');
        Schema::dropIfExists('produtos');
        DB::table('perfis_permissoes')->whereIn('permissao', self::NOVAS)->delete();
        $this->restringir(self::ANTERIORES);
    }

    private function restringir(array $permissoes): void
    {
        $valores = implode(', ', array_map(fn (string $permissao) => "'{$permissao}'", $permissoes));

        DB::statement('ALTER TABLE perfis_permissoes DROP CONSTRAINT perfis_permissoes_permissao_valida');
        DB::statement("ALTER TABLE perfis_permissoes ADD CONSTRAINT perfis_permissoes_permissao_valida CHECK (permissao IN ({$valores}))");
    }
};
