<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NOVA_PERMISSAO = 'visualizar_dados_bancarios_fornecedores';

    private const PERMISSOES_ANTERIORES = [
        'incluir_fornecedores', 'editar_fornecedores', 'incluir_lancamentos', 'alterar_lancamentos',
        'incluir_despesas', 'alterar_despesas', 'registrar_pagamentos', 'autorizar_abatimentos',
        'consultar_fechamentos', 'efetivar_fechamentos',
    ];

    public function up(): void
    {
        $this->restringirPermissoes([...self::PERMISSOES_ANTERIORES, self::NOVA_PERMISSAO]);
    }

    public function down(): void
    {
        DB::table('perfis_permissoes')->where('permissao', self::NOVA_PERMISSAO)->delete();

        $this->restringirPermissoes(self::PERMISSOES_ANTERIORES);
    }

    private function restringirPermissoes(array $permissoes): void
    {
        $valores = implode(', ', array_map(fn (string $permissao) => "'{$permissao}'", $permissoes));

        DB::statement('ALTER TABLE perfis_permissoes DROP CONSTRAINT perfis_permissoes_permissao_valida');
        DB::statement("ALTER TABLE perfis_permissoes ADD CONSTRAINT perfis_permissoes_permissao_valida CHECK (permissao IN ({$valores}))");
    }
};
