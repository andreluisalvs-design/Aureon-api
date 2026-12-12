<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O cadastro de fornecedores passa a ser um cadastro de pessoas com tipo.
 * Os registros existentes são produtores de leite (único uso até aqui).
 * As despesas ganham um vínculo opcional com qualquer pessoa (favorecido).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->string('tipo', 20)->default('produtor')->after('empresa_id');
            $table->index(['empresa_id', 'tipo']);
        });

        DB::statement("ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_tipo_valido CHECK (tipo IN ('produtor', 'fornecedor', 'cliente', 'funcionario', 'transportador', 'outro'))");

        Schema::table('despesas', function (Blueprint $table) {
            $table->uuid('pessoa_id')->nullable();
            $table->index(['empresa_id', 'pessoa_id']);
            // FK composta: a pessoa precisa ser da mesma empresa da despesa.
            $table->foreign(['empresa_id', 'pessoa_id'])
                ->references(['empresa_id', 'id'])->on('fornecedores')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('despesas', function (Blueprint $table) {
            $table->dropForeign(['empresa_id', 'pessoa_id']);
            $table->dropIndex(['empresa_id', 'pessoa_id']);
            $table->dropColumn('pessoa_id');
        });

        DB::statement('ALTER TABLE fornecedores DROP CONSTRAINT fornecedores_tipo_valido');

        Schema::table('fornecedores', function (Blueprint $table) {
            $table->dropIndex(['empresa_id', 'tipo']);
            $table->dropColumn('tipo');
        });
    }
};
