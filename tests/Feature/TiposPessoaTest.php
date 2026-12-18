<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\TipoPessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cadastro de tipos de pessoa por empresa (o produtor é do sistema). */
class TiposPessoaTest extends TestCase
{
    use RefreshDatabase;

    private function url(Empresa $empresa, string $resto = ''): string
    {
        return "/api/empresas/{$empresa->id}/tipos-pessoa{$resto}";
    }

    private function tipo(Empresa $empresa, string $chave): TipoPessoa
    {
        return $empresa->tiposPessoa()->where('chave', $chave)->firstOrFail();
    }

    public function test_empresa_nova_comeca_com_os_tipos_padrao_e_a_lista_conta_as_pessoas(): void
    {
        $empresa = Empresa::factory()->create();
        Fornecedor::factory()->for($empresa)->count(2)->create();
        Fornecedor::factory()->for($empresa)->create(['tipo' => 'cliente']);
        $this->logarNaEmpresa($empresa, 'consulta');

        $this->getJson($this->url($empresa))
            ->assertOk()
            ->assertJsonCount(6)
            ->assertJsonPath('0.chave', 'produtor')
            ->assertJsonPath('0.sistema', true)
            ->assertJsonPath('0.pessoas', 2)
            ->assertJsonPath('2.chave', 'cliente')
            ->assertJsonPath('2.pessoas', 1);
    }

    public function test_administrador_cria_renomeia_e_usa_um_tipo_novo(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);

        $tipo = $this->postJson($this->url($empresa), ['nome' => '  Técnico   agrícola '])
            ->assertCreated()
            ->assertJsonPath('nome', 'Técnico agrícola')
            ->assertJsonPath('chave', 'tecnico_agricola')
            ->assertJsonPath('sistema', false)
            ->assertJsonPath('pessoas', 0)
            ->json();

        // Nome repetido (sem diferenciar maiúsculas) não passa.
        $this->postJson($this->url($empresa), ['nome' => 'TÉCNICO AGRÍCOLA'])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');
        $this->postJson($this->url($empresa), ['nome' => 'cliente'])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');

        // A pessoa recebe o tipo novo e a lista devolve o nome dele.
        $pessoas = "/api/empresas/{$empresa->id}/fornecedores";
        $this->postJson($pessoas, ['tipo' => 'tecnico_agricola', 'codigo' => 'T1', 'nome' => 'Carlos', 'ativo' => true])
            ->assertCreated()
            ->assertJsonPath('tipo', 'tecnico_agricola')
            ->assertJsonPath('tipo_nome', 'Técnico agrícola');

        // Renomear muda o nome, não a chave gravada nas pessoas.
        $this->putJson($this->url($empresa, "/{$tipo['id']}"), ['nome' => 'Técnico de campo'])
            ->assertOk()->assertJsonPath('chave', 'tecnico_agricola')->assertJsonPath('pessoas', 1);
        $this->getJson($pessoas)->assertJsonPath('0.tipo_nome', 'Técnico de campo');

        // O filtro dos relatórios mostra o tipo novo.
        $this->getJson("/api/empresas/{$empresa->id}/relatorios/fornecedores?tipo_pessoa=tecnico_agricola")
            ->assertOk()->assertJsonPath('linhas.0.tipo', 'Técnico de campo');
    }

    public function test_tipo_inativo_sai_das_opcoes_mas_quem_ja_tem_continua_editavel(): void
    {
        $empresa = Empresa::factory()->create();
        $pessoa = Fornecedor::factory()->for($empresa)->create(['tipo' => 'transportador']);
        $this->logarNaEmpresa($empresa);
        $transportador = $this->tipo($empresa, 'transportador');

        $this->putJson($this->url($empresa, "/{$transportador->id}"), ['nome' => 'Transportador', 'ativo' => false])
            ->assertOk()->assertJsonPath('ativo', false);

        $pessoas = "/api/empresas/{$empresa->id}/fornecedores";
        $this->postJson($pessoas, ['tipo' => 'transportador', 'codigo' => 'N1', 'nome' => 'Novo', 'ativo' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->putJson("{$pessoas}/{$pessoa->id}", ['tipo' => 'transportador', 'codigo' => $pessoa->codigo, 'nome' => 'Renomeado', 'ativo' => true])
            ->assertOk()->assertJsonPath('nome', 'Renomeado');

        // Tipo de outra empresa não vale.
        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($outra);
        $this->postJson($this->url($outra), ['nome' => 'Exclusivo']);
        $this->logarNaEmpresa($empresa);
        $this->postJson($pessoas, ['tipo' => 'exclusivo', 'codigo' => 'X1', 'nome' => 'Outra', 'ativo' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('tipo');
    }

    public function test_produtor_nao_pode_ser_inativado_nem_excluido_mas_pode_ser_renomeado(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa);
        $produtor = $this->tipo($empresa, 'produtor');

        $this->putJson($this->url($empresa, "/{$produtor->id}"), ['nome' => 'Produtor rural', 'ativo' => false])
            ->assertUnprocessable();
        $this->deleteJson($this->url($empresa, "/{$produtor->id}"))->assertUnprocessable();
        $this->putJson($this->url($empresa, "/{$produtor->id}"), ['nome' => 'Produtor rural'])
            ->assertOk()->assertJsonPath('nome', 'Produtor rural')->assertJsonPath('ativo', true);
    }

    public function test_exclui_so_tipo_sem_pessoas(): void
    {
        $empresa = Empresa::factory()->create();
        Fornecedor::factory()->for($empresa)->count(2)->create(['tipo' => 'outro']);
        $this->logarNaEmpresa($empresa);

        $this->deleteJson($this->url($empresa, '/'.$this->tipo($empresa, 'outro')->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Há 2 pessoas cadastradas com este tipo. Mude o tipo delas ou inative o tipo.');

        $this->deleteJson($this->url($empresa, '/'.$this->tipo($empresa, 'funcionario')->id))->assertNoContent();
        $this->assertFalse($empresa->tiposPessoa()->where('chave', 'funcionario')->exists());
    }

    public function test_so_administrador_altera_e_nao_alcanca_outra_empresa(): void
    {
        $empresa = Empresa::factory()->create();
        $cliente = $this->tipo($empresa, 'cliente');

        $this->logarNaEmpresa($empresa, 'operador');
        $this->postJson($this->url($empresa), ['nome' => 'Sócio'])->assertForbidden();
        $this->putJson($this->url($empresa, "/{$cliente->id}"), ['nome' => 'Comprador'])->assertForbidden();
        $this->deleteJson($this->url($empresa, "/{$cliente->id}"))->assertForbidden();

        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($outra);
        $this->putJson($this->url($outra, "/{$cliente->id}"), ['nome' => 'Comprador'])->assertNotFound();
    }
}
