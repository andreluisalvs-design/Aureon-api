<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cheques recebidos (de clientes, ligados a vendas) e emitidos (pelo laticínio,
 * ligados a despesas ou ao pagamento do leite). A venda paga em cheque só conta
 * como recebida quando o cheque é marcado como compensado.
 */
return new class extends Migration
{
    private const ANTERIORES = [
        'incluir_fornecedores', 'editar_fornecedores', 'incluir_lancamentos', 'alterar_lancamentos',
        'incluir_despesas', 'alterar_despesas', 'registrar_pagamentos', 'autorizar_abatimentos',
        'consultar_fechamentos', 'efetivar_fechamentos', 'visualizar_dados_bancarios_fornecedores',
        'visualizar_contas_bancarias', 'visualizar_centros_custos', 'pagar_lancamentos',
        'registrar_vendas', 'cadastrar_produtos',
    ];

    private const NOVAS = ['conferir_cheques', 'visualizar_documentos_cheques'];

    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('tipo', 10);
            $table->string('numero', 20);
            $table->foreignUuid('banco_id')->nullable()->constrained('bancos')->restrictOnDelete();
            $table->string('agencia', 10)->nullable();
            $table->string('conta', 20)->nullable();
            $table->decimal('valor', 14, 2);
            $table->date('data_emissao')->nullable();
            $table->date('data_bom_para');
            // Dono do cheque (obrigatório nos recebidos; nos emitidos é a própria empresa).
            $table->string('titular_nome', 160)->nullable();
            $table->string('titular_documento', 14)->nullable();
            // De quem recebeu (recebido) ou a quem pagou (emitido).
            $table->uuid('pessoa_id')->nullable();
            $table->uuid('venda_id')->nullable();
            $table->uuid('despesa_id')->nullable();
            $table->uuid('lancamento_id')->nullable();
            $table->date('compensado_em')->nullable();
            $table->date('devolvido_em')->nullable();
            $table->string('motivo_devolucao', 200)->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'pessoa_id'])->references(['empresa_id', 'id'])->on('fornecedores')->restrictOnDelete();
            $table->foreign(['empresa_id', 'venda_id'])->references(['empresa_id', 'id'])->on('vendas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'despesa_id'])->references(['empresa_id', 'id'])->on('despesas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lancamento_id'])->references(['empresa_id', 'id'])->on('lancamentos')->restrictOnDelete();
            $table->index(['empresa_id', 'data_bom_para']);
            $table->index('venda_id');
            $table->unique('despesa_id');
            $table->unique('lancamento_id');
        });

        DB::statement("ALTER TABLE cheques ADD CONSTRAINT cheques_valido CHECK (
            tipo IN ('recebido', 'emitido')
            AND btrim(numero) <> ''
            AND valor > 0
            AND (data_emissao IS NULL OR data_emissao <= data_bom_para)
            AND NOT (compensado_em IS NOT NULL AND devolvido_em IS NOT NULL)
            AND (tipo <> 'recebido' OR (btrim(coalesce(titular_nome, '')) <> '' AND titular_documento ~ '^([0-9]{11}|[0-9]{14})$'))
            AND (tipo <> 'recebido' OR (despesa_id IS NULL AND lancamento_id IS NULL))
            AND (tipo <> 'emitido' OR venda_id IS NULL)
            AND (despesa_id IS NULL OR lancamento_id IS NULL)
        )");

        $this->restringir([...self::ANTERIORES, ...self::NOVAS]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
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
