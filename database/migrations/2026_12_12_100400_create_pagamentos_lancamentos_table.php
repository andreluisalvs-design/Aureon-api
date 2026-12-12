<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pagamento ao produtor de um lançamento (o "Recibo" do demonstrativo em papel):
 * data, forma de pagamento, nº do cheque ou comprovante, banco, cidade e a
 * assinatura de quem recebeu. Um pagamento por lançamento.
 */
return new class extends Migration
{
    private const ANTERIORES = [
        'incluir_fornecedores', 'editar_fornecedores', 'incluir_lancamentos', 'alterar_lancamentos',
        'incluir_despesas', 'alterar_despesas', 'registrar_pagamentos', 'autorizar_abatimentos',
        'consultar_fechamentos', 'efetivar_fechamentos', 'visualizar_dados_bancarios_fornecedores',
        'visualizar_contas_bancarias', 'visualizar_centros_custos',
    ];

    private const NOVA = 'pagar_lancamentos';

    public function up(): void
    {
        Schema::create('pagamentos_lancamentos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('empresa_id');
            $table->uuid('lancamento_id')->unique();
            $table->date('data_pagamento');
            $table->uuid('forma_pagamento_id');
            $table->string('numero_documento', 60)->nullable();
            $table->foreignUuid('banco_id')->nullable()->constrained('bancos')->restrictOnDelete();
            $table->string('cidade', 120)->nullable();
            $table->decimal('valor', 14, 2);
            // Assinatura desenhada na tela, guardada como traços ({largura, altura, tracos}),
            // e o nome de quem assinou.
            $table->jsonb('assinatura')->nullable();
            $table->string('assinado_por', 160)->nullable();
            $table->text('observacoes')->nullable();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['empresa_id', 'lancamento_id'])
                ->references(['empresa_id', 'id'])->on('lancamentos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'forma_pagamento_id'])
                ->references(['empresa_id', 'id'])->on('formas_pagamento')->restrictOnDelete();

            $table->index(['empresa_id', 'data_pagamento']);
        });

        DB::statement('ALTER TABLE pagamentos_lancamentos ADD CONSTRAINT pagamentos_lancamentos_valor_valido CHECK (valor >= 0)');

        $this->restringir([...self::ANTERIORES, self::NOVA]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pagamentos_lancamentos');
        DB::table('perfis_permissoes')->where('permissao', self::NOVA)->delete();
        $this->restringir(self::ANTERIORES);
    }

    private function restringir(array $permissoes): void
    {
        $valores = implode(', ', array_map(fn (string $permissao) => "'{$permissao}'", $permissoes));

        DB::statement('ALTER TABLE perfis_permissoes DROP CONSTRAINT perfis_permissoes_permissao_valida');
        DB::statement("ALTER TABLE perfis_permissoes ADD CONSTRAINT perfis_permissoes_permissao_valida CHECK (permissao IN ({$valores}))");
    }
};
