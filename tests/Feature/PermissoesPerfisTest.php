<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PermissoesPerfisTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Empresa::factory()->create();
    }

    private function url(): string
    {
        return "/api/empresas/{$this->empresa->id}/permissoes";
    }

    public function test_administrador_ve_catalogo_permissoes_padrao_e_usuarios_do_operador(): void
    {
        $operador = User::factory()->create(['name' => 'Olga']);
        $this->empresa->usuarios()->attach($operador, ['perfil' => 'operador']);
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(count(Permissao::cases()), 'catalogo')
            ->assertJsonPath('catalogo.4.chave', 'pagar_lancamentos')
            ->assertJsonPath('catalogo.13.chave', 'visualizar_dados_bancarios_fornecedores')
            ->assertJsonPath('catalogo.12.chave', 'efetivar_fechamentos')
            ->assertJsonPath('catalogo.12.exige', 'consultar_fechamentos')
            ->assertJsonPath('perfis.operador', [
                'editar_fornecedores',
                'incluir_despesas',
                'incluir_fornecedores',
                'incluir_lancamentos',
                'registrar_pagamentos',
            ])
            ->assertJsonPath('perfis.consulta', ['consultar_fechamentos'])
            ->assertJsonPath('usuarios.operador.0.name', 'Olga')
            ->assertJsonPath('usuarios.consulta', []);
    }

    public function test_administrador_redefine_permissoes_e_a_exigida_entra_junto(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->putJson($this->url(), ['operador' => ['incluir_lancamentos', 'efetivar_fechamentos'], 'consulta' => []])
            ->assertOk()
            ->assertJsonPath('perfis.operador', ['consultar_fechamentos', 'efetivar_fechamentos', 'incluir_lancamentos'])
            ->assertJsonPath('perfis.consulta', []);

        $this->assertDatabaseCount('perfis_permissoes', 3);
        $this->assertDatabaseHas('perfis_permissoes', [
            'empresa_id' => $this->empresa->id,
            'perfil' => 'operador',
            'permissao' => 'consultar_fechamentos',
        ]);
    }

    public function test_permissoes_do_perfil_valem_para_todos_os_usuarios_dele(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($this->url(), ['operador' => ['incluir_fornecedores'], 'consulta' => []])->assertOk();
        $url = "/api/empresas/{$this->empresa->id}/fornecedores";

        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->postJson($url, ['codigo' => '1', 'nome' => 'Ana', 'preco_litro' => 2, 'ativo' => true])->assertCreated();
        $this->getJson('/api/me')->assertJsonPath('empresas.0.permissoes', ['incluir_fornecedores']);

        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->postJson($url, ['codigo' => '2', 'nome' => 'Bia', 'preco_litro' => 2, 'ativo' => true])->assertCreated();
        $fornecedor = Fornecedor::where('codigo', '1')->first();
        $this->putJson("{$url}/{$fornecedor->id}", ['codigo' => '1', 'nome' => 'Ana Maria', 'preco_litro' => 2, 'ativo' => true])
            ->assertForbidden();

        $this->assertSame(2, Fornecedor::count());
    }

    public function test_administrador_e_master_tem_todas_as_permissoes_mesmo_com_perfis_zerados(): void
    {
        $this->empresa->definirPermissoes('operador', []);

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $administrador = $this->getJson('/api/me')->assertOk()->json('empresas.0.permissoes');
        $this->assertEqualsCanonicalizing(Permissao::valores(), $administrador);

        $this->logarComoMaster();
        $master = $this->getJson('/api/me')->assertOk()->json('empresas.0.permissoes');
        $this->assertEqualsCanonicalizing(Permissao::valores(), $master);
    }

    public function test_permissoes_de_uma_empresa_nao_afetam_outra(): void
    {
        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($this->url(), ['operador' => [], 'consulta' => []])->assertOk();

        $this->assertContains('incluir_lancamentos', $outra->permissoesDoPerfil('operador'));
    }

    public function test_operador_nao_gerencia_permissoes_403(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->getJson($this->url())->assertForbidden();
        $this->putJson($this->url(), ['operador' => ['alterar_lancamentos'], 'consulta' => []])->assertForbidden();

        $this->assertNotContains('alterar_lancamentos', $this->empresa->permissoesDoPerfil('operador'));
    }

    public function test_administrador_de_outra_empresa_nao_gerencia_permissoes_403(): void
    {
        $this->logarNaEmpresa(Empresa::factory()->create(), 'administrador');

        $this->getJson($this->url())->assertForbidden();
    }

    public function test_permissao_desconhecida_e_recusada_422(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->putJson($this->url(), ['operador' => ['apagar_tudo'], 'consulta' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['operador.0' => 'Permissão desconhecida para o operador.']);
    }

    public function test_master_tambem_gerencia_as_permissoes(): void
    {
        Sanctum::actingAs(User::factory()->master()->create());

        $this->putJson($this->url(), ['operador' => ['alterar_despesas'], 'consulta' => []])
            ->assertOk()
            ->assertJsonPath('perfis.operador', ['alterar_despesas']);
    }

    public function test_consulta_nao_ve_nem_altera_as_permissoes_403(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url())->assertForbidden();
        $this->putJson($this->url(), ['operador' => [], 'consulta' => []])->assertForbidden();

        $this->assertContains('incluir_lancamentos', $this->empresa->permissoesDoPerfil('operador'));
    }

    public function test_consulta_comeca_so_lendo_e_ganha_o_que_o_administrador_conceder(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $despesa = Despesa::factory()->for($this->empresa)->create(['categoria_id' => $categoria->id]);
        $base = "/api/empresas/{$this->empresa->id}";
        $pagamento = "{$base}/despesas/{$despesa->id}/pagamento";

        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->getJson('/api/me')->assertJsonPath('empresas.0.permissoes', ['consultar_fechamentos']);
        $this->getJson("{$base}/fechamentos")->assertOk();
        $this->putJson($pagamento, ['data_pagamento' => '2026-12-01'])->assertForbidden();
        $this->postJson("{$base}/fechamentos", ['competencia' => '2026-11-01'])->assertForbidden();

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($this->url(), ['operador' => [], 'consulta' => ['registrar_pagamentos']])->assertOk();

        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->getJson("{$base}/fechamentos")->assertForbidden();
        $this->putJson($pagamento, ['data_pagamento' => '2026-12-01'])->assertOk();
        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'status' => 'pago']);
    }

    public function test_master_vinculado_nao_aparece_entre_os_usuarios_dos_perfis(): void
    {
        $master = User::factory()->master()->create(['name' => 'Mestre']);
        $this->empresa->usuarios()->attach($master, ['perfil' => 'operador']);
        $this->empresa->usuarios()->attach(User::factory()->create(['name' => 'Olga']), ['perfil' => 'operador']);
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $nomes = collect($this->getJson($this->url())->assertOk()->json('usuarios.operador'))->pluck('name');

        $this->assertNotContains('Mestre', $nomes);
        $this->assertContains('Olga', $nomes);
    }
}
