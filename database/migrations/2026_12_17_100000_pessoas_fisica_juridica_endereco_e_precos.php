<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastro de pessoas mais completo:
 * - categoria Pessoa Física / Pessoa Jurídica, com CPF ou CNPJ (opcional, único na empresa);
 * - dados próprios de cada categoria (RG e nascimento; razão social e inscrição estadual);
 * - endereço completo e contatos extras (seções opcionais do cadastro);
 * - histórico do preço do litro do produtor, com a data a partir da qual cada preço vale.
 *
 * Os cadastros existentes viram Pessoa Física e o preço atual de cada produtor
 * entra no histórico valendo desde o primeiro lançamento (ou desde o cadastro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fornecedores', function (Blueprint $table) {
            $table->string('natureza', 10)->default('fisica')->after('tipo');
            // Só dígitos (CPF) ou dígitos/letras maiúsculas (CNPJ alfanumérico).
            $table->string('documento', 14)->nullable()->after('natureza');
            $table->string('rg', 20)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('razao_social')->nullable();
            $table->string('inscricao_estadual', 20)->nullable();

            $table->string('cep', 8)->nullable();
            $table->string('logradouro')->nullable();
            $table->string('numero', 20)->nullable();
            $table->string('complemento', 120)->nullable();
            $table->string('bairro', 120)->nullable();
            $table->string('cidade', 120)->nullable();
            $table->char('uf', 2)->nullable();

            $table->string('email')->nullable();
            $table->string('celular', 30)->nullable();
            $table->string('contato', 120)->nullable();
        });

        DB::statement("ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_natureza_valida CHECK (natureza IN ('fisica', 'juridica'))");
        DB::statement("ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_documento_valido CHECK (documento IS NULL OR (natureza = 'fisica' AND documento ~ '^[0-9]{11}$') OR (natureza = 'juridica' AND documento ~ '^[0-9A-Z]{12}[0-9]{2}$'))");
        DB::statement("ALTER TABLE fornecedores ADD CONSTRAINT fornecedores_cep_valido CHECK (cep IS NULL OR cep ~ '^[0-9]{8}$')");
        // O mesmo CPF/CNPJ não se repete dentro da empresa.
        DB::statement('CREATE UNIQUE INDEX fornecedores_empresa_documento_unico ON fornecedores (empresa_id, documento) WHERE documento IS NOT NULL');

        Schema::create('precos_litro', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->uuid('fornecedor_id');
            $table->decimal('preco_litro', 12, 4);
            $table->date('vigente_desde');
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            // Um preço por dia de início; FK composta: o produtor é da mesma empresa.
            $table->unique(['fornecedor_id', 'vigente_desde']);
            $table->foreign(['empresa_id', 'fornecedor_id'])
                ->references(['empresa_id', 'id'])->on('fornecedores')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE precos_litro ADD CONSTRAINT precos_litro_valido CHECK (preco_litro >= 0)');

        DB::statement(<<<'SQL'
            INSERT INTO precos_litro (id, empresa_id, fornecedor_id, preco_litro, vigente_desde, created_at, updated_at)
            SELECT gen_random_uuid(), f.empresa_id, f.id, f.preco_litro,
                   LEAST(COALESCE((SELECT MIN(l.periodo_inicio) FROM lancamentos l WHERE l.fornecedor_id = f.id), f.created_at::date), f.created_at::date),
                   NOW(), NOW()
            FROM fornecedores f
            WHERE f.tipo = 'produtor'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('precos_litro');

        DB::statement('DROP INDEX IF EXISTS fornecedores_empresa_documento_unico');
        DB::statement('ALTER TABLE fornecedores DROP CONSTRAINT IF EXISTS fornecedores_cep_valido');
        DB::statement('ALTER TABLE fornecedores DROP CONSTRAINT IF EXISTS fornecedores_documento_valido');
        DB::statement('ALTER TABLE fornecedores DROP CONSTRAINT IF EXISTS fornecedores_natureza_valida');

        Schema::table('fornecedores', function (Blueprint $table) {
            $table->dropColumn([
                'natureza', 'documento', 'rg', 'data_nascimento', 'razao_social', 'inscricao_estadual',
                'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf',
                'email', 'celular', 'contato',
            ]);
        });
    }
};
