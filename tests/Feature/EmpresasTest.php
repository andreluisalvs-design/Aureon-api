<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpresasTest extends TestCase
{
    use RefreshDatabase;

    private const CNPJ_VALIDO = '11222333000181';

    public function test_master_lista_todas_as_empresas_com_contagens(): void
    {
        $empresa = Empresa::factory()->create(['nome' => 'A Laticínio']);
        Empresa::factory()->inativa()->create(['nome' => 'B Laticínio']);
        Fornecedor::factory()->count(2)->for($empresa)->create();
        $this->logarComoMaster();

        $this->getJson('/api/empresas')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.nome', 'A Laticínio')
            ->assertJsonPath('0.fornecedores_count', 2)
            ->assertJsonPath('1.ativa', false);
    }

    public function test_cadastro_de_empresas_exige_autenticacao_401(): void
    {
        $this->getJson('/api/empresas')->assertUnauthorized();
    }

    public function test_administrador_de_empresa_nao_gerencia_empresas_403(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarNaEmpresa($empresa, 'administrador');

        $this->getJson('/api/empresas')->assertForbidden();
        $this->postJson('/api/empresas', ['nome' => 'Nova', 'ativa' => true])->assertForbidden();
        $this->assertDatabaseCount('empresas', 1);
    }

    public function test_master_cria_empresa_com_cnpj_mascarado(): void
    {
        $this->logarComoMaster();

        $this->postJson('/api/empresas', [
            'nome' => '  Laticínio Vale Verde ',
            'razao_social' => 'Vale Verde Ltda',
            'cnpj' => '11.222.333/0001-81',
            'ativa' => true,
        ])->assertCreated()->assertJsonPath('cnpj', self::CNPJ_VALIDO);

        $this->assertDatabaseHas('empresas', [
            'nome' => 'Laticínio Vale Verde',
            'cnpj' => self::CNPJ_VALIDO,
            'ativa' => true,
        ]);
    }

    public function test_campos_obrigatorios_da_empresa_422(): void
    {
        $this->logarComoMaster();

        $this->postJson('/api/empresas', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'nome' => 'O campo nome é obrigatório.',
                'ativa' => 'O campo ativa é obrigatório.',
            ]);
    }

    public function test_cnpj_com_digito_verificador_errado_e_recusado_422(): void
    {
        $this->logarComoMaster();

        $this->postJson('/api/empresas', ['nome' => 'X', 'cnpj' => '11222333000182', 'ativa' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cnpj' => 'Informe um CNPJ válido.']);
    }

    public function test_cnpj_duplicado_e_recusado_mas_a_propria_empresa_pode_mante_lo(): void
    {
        $empresa = Empresa::factory()->create(['cnpj' => self::CNPJ_VALIDO]);
        $this->logarComoMaster();

        $this->postJson('/api/empresas', ['nome' => 'Outra', 'cnpj' => self::CNPJ_VALIDO, 'ativa' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cnpj' => 'Já existe uma empresa com este CNPJ.']);

        $this->putJson("/api/empresas/{$empresa->id}", ['nome' => 'Renomeada', 'cnpj' => self::CNPJ_VALIDO, 'ativa' => false])
            ->assertOk()
            ->assertJsonPath('nome', 'Renomeada');

        $this->assertDatabaseHas('empresas', ['id' => $empresa->id, 'nome' => 'Renomeada', 'ativa' => false]);
    }

    public function test_master_exclui_empresa_sem_registros(): void
    {
        $empresa = Empresa::factory()->create();
        $this->logarComoMaster();

        $this->deleteJson("/api/empresas/{$empresa->id}")->assertNoContent();

        $this->assertModelMissing($empresa);
    }

    public function test_empresa_com_registros_nao_pode_ser_excluida_422(): void
    {
        $empresa = Empresa::factory()->create();
        Fornecedor::factory()->for($empresa)->create();
        $this->logarComoMaster();

        $this->deleteJson("/api/empresas/{$empresa->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Esta empresa possui registros vinculados e não pode ser excluída. Inative-a em vez disso.');

        $this->assertModelExists($empresa);
    }
}
