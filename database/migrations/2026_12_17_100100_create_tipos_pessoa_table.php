<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de pessoa passam a ser um cadastro de cada empresa (antes: lista fixa).
 * Cada empresa recebe os 6 tipos que existiam; o "produtor" é do sistema (libera
 * lançamentos de leite e abatimentos), então não pode ser excluído nem inativado.
 * fornecedores.tipo continua guardando a chave do tipo, agora com FK para a empresa.
 */
return new class extends Migration
{
    private const PADROES = [
        ['produtor', 'Produtor de leite', true, 1],
        ['fornecedor', 'Fornecedor', false, 2],
        ['cliente', 'Cliente', false, 3],
        ['funcionario', 'Funcionário', false, 4],
        ['transportador', 'Transportador', false, 5],
        ['outro', 'Outro', false, 6],
    ];

    public function up(): void
    {
        Schema::create('tipos_pessoa', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Tipos padrão saem junto com a empresa (empresa com pessoas não pode ser excluída).
            $table->foreignUuid('empresa_id')->constrained('empresas')->cascadeOnDelete();
            // Identificador fixo (não muda quando o nome muda).
            $table->string('chave', 40);
            $table->string('nome', 60);
            $table->boolean('sistema')->default(false);
            $table->boolean('ativo')->default(true);
            $table->unsignedSmallInteger('ordem')->default(100);
            $table->timestampsTz();

            $table->unique(['empresa_id', 'chave']);
        });

        DB::statement("ALTER TABLE tipos_pessoa ADD CONSTRAINT tipos_pessoa_valido CHECK (chave ~ '^[a-z0-9_]{1,40}$' AND btrim(nome) <> '' AND (NOT sistema OR ativo))");
        DB::statement('CREATE UNIQUE INDEX tipos_pessoa_empresa_nome_unico ON tipos_pessoa (empresa_id, lower(nome))');

        foreach (self::PADROES as [$chave, $nome, $sistema, $ordem]) {
            DB::statement(
                'INSERT INTO tipos_pessoa (id, empresa_id, chave, nome, sistema, ativo, ordem, created_at, updated_at)
                 SELECT gen_random_uuid(), e.id, ?, ?, ?, true, ?, NOW(), NOW() FROM empresas e',
                [$chave, $nome, $sistema, $ordem],
            );
        }

        DB::statement('ALTER TABLE fornecedores DROP CONSTRAINT fornecedores_tipo_valido');
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->foreign(['empresa_id', 'tipo'], 'fornecedores_tipo_pessoa_fk')
                ->references(['empresa_id', 'chave'])->on('tipos_pessoa')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->dropForeign('fornecedores_tipo_pessoa_fk');
        });

        // Tipos criados pelas empresas voltam a ser "outro" (a lista fixa não os conhece).
        DB::statement("UPDATE fornecedores SET tipo = 'outro' WHERE tipo NOT IN ('produtor', 'fornecedor', 'cliente', 'funcionario', 'transportador', 'outro')");
        DB::statement("ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_tipo_valido CHECK (tipo IN ('produtor', 'fornecedor', 'cliente', 'funcionario', 'transportador', 'outro'))");

        Schema::dropIfExists('tipos_pessoa');
    }
};
