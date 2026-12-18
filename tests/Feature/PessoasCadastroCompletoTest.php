<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pessoa Física/Jurídica, endereço, contatos e histórico do preço do litro. */
class PessoasCadastroCompletoTest extends TestCase
{
    use RefreshDatabase;

    private function url(Empresa $empresa, string $resto = ''): string
    {
        return "/api/empresas/{$empresa->id}/fornecedores{$resto}";
    }

    public function test_pessoa_fisica_e_juridica_validam_o_documento_e_guardam_sem_mascara(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $base = ['tipo' => 'cliente', 'ativo' => true];

        // Sem categoria continua valendo Pessoa Física (compatível com o que já existia).
        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'A', 'nome' => 'Sem categoria'])
            ->assertCreated()->assertJsonPath('natureza', 'fisica')->assertJsonPath('documento', null);

        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'B', 'nome' => 'Maria', 'natureza' => 'fisica',
            'documento' => '529.982.247-25', 'rg' => '12.345.678-9', 'data_nascimento' => '1980-05-20'])
            ->assertCreated()
            ->assertJsonPath('documento', '52998224725')
            ->assertJsonPath('data_nascimento', '1980-05-20');

        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'C', 'nome' => 'CPF errado', 'documento' => '529.982.247-26'])
            ->assertUnprocessable()->assertJsonValidationErrors('documento');

        // CNPJ numérico e alfanumérico (novo formato da Receita).
        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'D', 'nome' => 'Laticínios Serra', 'natureza' => 'juridica',
            'documento' => '11.222.333/0001-81', 'razao_social' => 'Laticínios Serra Ltda', 'inscricao_estadual' => '123.456.789'])
            ->assertCreated()->assertJsonPath('documento', '11222333000181')->assertJsonPath('razao_social', 'Laticínios Serra Ltda');
        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'E', 'nome' => 'Nova Empresa', 'natureza' => 'juridica',
            'documento' => '12.abc.345/01de-35'])
            ->assertCreated()->assertJsonPath('documento', '12ABC34501DE35');

        // CPF em Pessoa Jurídica (e vice-versa) não passa.
        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'F', 'nome' => 'Trocado', 'natureza' => 'juridica', 'documento' => '52998224725'])
            ->assertUnprocessable()->assertJsonValidationErrors('documento');

        // Mesmo documento na mesma empresa não; em outra empresa sim.
        $this->postJson($this->url($empresa), [...$base, 'codigo' => 'G', 'nome' => 'Repetido', 'documento' => '52998224725'])
            ->assertUnprocessable()->assertJsonValidationErrors('documento');
        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($outra);
        $this->postJson($this->url($outra), [...$base, 'codigo' => 'B', 'nome' => 'Maria', 'documento' => '52998224725'])
            ->assertCreated();
    }

    public function test_trocar_de_categoria_limpa_os_dados_da_outra(): void
    {
        $empresa = Empresa::factory()->create();
        $pessoa = Fornecedor::factory()->for($empresa)->create([
            'tipo' => 'fornecedor', 'natureza' => 'fisica', 'rg' => '123', 'data_nascimento' => '1990-01-01',
        ]);
        $this->logarNaEmpresa($empresa);

        $this->putJson($this->url($empresa, "/{$pessoa->id}"), [
            'tipo' => 'fornecedor', 'natureza' => 'juridica', 'codigo' => $pessoa->codigo, 'nome' => 'Agora empresa',
            'razao_social' => 'Agora Empresa SA', 'ativo' => true,
        ])->assertOk()
            ->assertJsonPath('natureza', 'juridica')
            ->assertJsonPath('rg', null)
            ->assertJsonPath('data_nascimento', null)
            ->assertJsonPath('razao_social', 'Agora Empresa SA');
    }

    public function test_endereco_e_contatos_sao_opcionais_e_validados(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $base = ['tipo' => 'cliente', 'codigo' => 'E1', 'nome' => 'Com endereço', 'ativo' => true];

        $this->postJson($this->url($empresa), [...$base, 'cep' => '12345-67', 'uf' => 'XX', 'email' => 'nao-e-email'])
            ->assertUnprocessable()->assertJsonValidationErrors(['cep', 'uf', 'email']);

        $this->postJson($this->url($empresa), [...$base,
            'cep' => '01310-100', 'logradouro' => 'Avenida Paulista', 'numero' => '1000', 'complemento' => 'Sala 5',
            'bairro' => 'Bela Vista', 'cidade' => 'São Paulo', 'uf' => 'sp',
            'email' => 'Contato@Exemplo.com', 'celular' => '(11) 99999-0000', 'contato' => 'João',
        ])->assertCreated()
            ->assertJsonPath('cep', '01310100')
            ->assertJsonPath('uf', 'SP')
            ->assertJsonPath('email', 'contato@exemplo.com')
            ->assertJsonPath('contato', 'João');
    }

    public function test_preco_do_litro_guarda_historico_e_o_cadastro_mostra_o_que_vale_hoje(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $dados = ['tipo' => 'produtor', 'codigo' => 'P1', 'nome' => 'Produtor', 'ativo' => true];

        $id = $this->postJson($this->url($empresa), [...$dados, 'preco_litro' => 2.5, 'preco_vigente_desde' => '2026-01-01'])
            ->assertCreated()
            ->assertJsonCount(1, 'precos_litro')
            ->json('id');

        // Preço novo a partir de junho e um reajuste já combinado para o futuro.
        $this->putJson($this->url($empresa, "/{$id}"), [...$dados, 'preco_litro' => 2.8, 'preco_vigente_desde' => '2026-06-01'])->assertOk();
        $this->putJson($this->url($empresa, "/{$id}"), [...$dados, 'preco_litro' => 3.1, 'preco_vigente_desde' => '2099-01-01'])
            ->assertOk()
            ->assertJsonPath('preco_litro', '2.8000')
            ->assertJsonCount(3, 'precos_litro')
            ->assertJsonPath('precos_litro.0.vigente_desde', '2099-01-01')
            ->assertJsonPath('precos_litro.2.vigente_desde', '2026-01-01');

        $produtor = Fornecedor::findOrFail($id);
        $this->assertSame('2.5000', $produtor->precoVigenteEm('2026-03-15'));
        $this->assertSame('2.8000', $produtor->precoVigenteEm('2026-06-01'));
        $this->assertSame('2.5000', $produtor->precoVigenteEm('2025-01-01'), 'Antes do histórico vale o preço mais antigo.');
        $this->assertSame('2.8000', $produtor->fresh()->preco_litro, 'O cadastro guarda o preço que vale hoje.');

        // Salvar sem mudar o preço não cria registro novo.
        $this->putJson($this->url($empresa, "/{$id}"), [...$dados, 'nome' => 'Produtor renomeado', 'preco_litro' => 2.8])
            ->assertOk()->assertJsonCount(3, 'precos_litro');

        // Excluir do histórico: o reajuste futuro sai; o último preço nunca sai.
        $precos = $produtor->precosLitro()->get();
        $this->deleteJson($this->url($empresa, "/{$id}/precos/{$precos[0]->id}"))
            ->assertOk()->assertJsonCount(2, 'precos_litro');
        $this->deleteJson($this->url($empresa, "/{$id}/precos/{$precos[1]->id}"))
            ->assertOk()->assertJsonPath('preco_litro', '2.5000');
        $this->deleteJson($this->url($empresa, "/{$id}/precos/{$precos[2]->id}"))->assertStatus(422);
    }

    public function test_excluir_preco_exige_permissao_de_editar_e_nao_alcanca_outra_empresa(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $dados = ['tipo' => 'produtor', 'codigo' => 'P1', 'nome' => 'Produtor', 'ativo' => true];
        $id = $this->postJson($this->url($empresa), [...$dados, 'preco_litro' => 2.5, 'preco_vigente_desde' => '2026-01-01'])->json('id');
        $this->putJson($this->url($empresa, "/{$id}"), [...$dados, 'preco_litro' => 2.7, 'preco_vigente_desde' => '2026-02-01']);
        $preco = Fornecedor::findOrFail($id)->precosLitro()->firstOrFail();

        $this->logarNaEmpresa($empresa, 'consulta');
        $this->deleteJson($this->url($empresa, "/{$id}/precos/{$preco->id}"))->assertForbidden();

        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($outra);
        $this->deleteJson($this->url($outra, "/{$id}/precos/{$preco->id}"))->assertNotFound();
    }
}
