<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NOVAS = ['visualizar_contas_bancarias', 'visualizar_centros_custos'];

    private const ANTERIORES = [
        'incluir_fornecedores', 'editar_fornecedores', 'incluir_lancamentos', 'alterar_lancamentos',
        'incluir_despesas', 'alterar_despesas', 'registrar_pagamentos', 'autorizar_abatimentos',
        'consultar_fechamentos', 'efetivar_fechamentos', 'visualizar_dados_bancarios_fornecedores',
    ];

    public function up(): void
    {
        $this->restringir([...self::ANTERIORES, ...self::NOVAS]);
    }

    public function down(): void
    {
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
