<?php

namespace Tests\Feature;

use App\Enums\Permissao;
use App\Models\Banco;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CadastrosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Empresa::factory()->create();
        $this->base = "/api/empresas/{$this->empresa->id}";
    }

    public function test_crud_de_fornecedor_com_codigo_unico_por_empresa(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        Fornecedor::factory()->create(['codigo' => '001']); // outra empresa: não conflita

        $dados = ['codigo' => '001', 'nome' => 'Ana Souza', 'preco_litro' => 2.65, 'ativo' => true, 'telefone' => '  '];

        $id = $this->postJson("{$this->base}/fornecedores", $dados)
            ->assertCreated()
            ->assertJsonPath('preco_litro', '2.6500')
            ->assertJsonPath('telefone', null)
            ->json('id');

        $this->postJson("{$this->base}/fornecedores", $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo' => 'Já existe um fornecedor com este código.']);

        $this->putJson("{$this->base}/fornecedores/{$id}", [...$dados, 'nome' => 'Ana S.'])
            ->assertOk()
            ->assertJsonPath('nome', 'Ana S.');
    }

    public function test_lancamento_duplicado_no_mesmo_periodo_e_recusado(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        $fornecedor = Fornecedor::factory()->for($this->empresa)->create();

        $dados = [
            'fornecedor_id' => $fornecedor->id,
            'periodo_inicio' => '2026-11-26',
            'periodo_fim' => '2026-12-10',
            'quantidade_litros' => 1520.5,
            'preco_litro' => 2.5,
        ];

        $this->postJson("{$this->base}/lancamentos", $dados)
            ->assertCreated()
            ->assertJsonPath('creditos', '0.00');

        $this->postJson("{$this->base}/lancamentos", $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fornecedor_id' => 'Já existe um lançamento para este fornecedor e período.']);

        $this->postJson("{$this->base}/lancamentos", [...$dados, 'periodo_fim' => '2026-11-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('periodo_fim');
    }

    public function test_despesa_de_fornecedor_exige_fornecedor_e_outras_nao_aceitam(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        $fornecedor = Fornecedor::factory()->for($this->empresa)->create();
        $adiantamento = CategoriaDespesa::factory()->for($this->empresa)->fornecedor()->create();
        $energia = CategoriaDespesa::factory()->for($this->empresa)->create();

        $dados = ['descricao' => 'Teste', 'data_competencia' => '2026-12-01', 'valor' => 100, 'status' => 'pendente'];

        $this->postJson("{$this->base}/despesas", [...$dados, 'categoria_id' => $adiantamento->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Informe o fornecedor da despesa.');

        $this->postJson("{$this->base}/despesas", [...$dados, 'categoria_id' => $energia->id, 'fornecedor_id' => $fornecedor->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Esta categoria não permite vínculo com fornecedor.');

        $this->postJson("{$this->base}/despesas", [...$dados, 'categoria_id' => $energia->id, 'status' => 'pago'])
            ->assertUnprocessable()->assertJsonValidationErrors(['data_pagamento' => 'Informe a data do pagamento.']);

        $this->postJson("{$this->base}/despesas", [...$dados, 'categoria_id' => $adiantamento->id, 'fornecedor_id' => $fornecedor->id])
            ->assertCreated();
    }

    public function test_forma_de_pagamento_inativa_nao_pode_ser_usada(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $forma = FormaPagamento::factory()->for($this->empresa)->create(['ativo' => false]);

        $this->postJson("{$this->base}/despesas", [
            'categoria_id' => $categoria->id,
            'descricao' => 'Conta',
            'data_competencia' => '2026-12-01',
            'data_pagamento' => '2026-12-02',
            'forma_pagamento_id' => $forma->id,
            'valor' => 50,
            'status' => 'pago',
        ])->assertUnprocessable()->assertJsonPath('message', 'Selecione uma forma de pagamento ativa da empresa.');
    }

    public function test_operador_autoriza_abatimento_somente_com_permissao_e_a_despesa_fica_travada(): void
    {
        $fornecedor = Fornecedor::factory()->for($this->empresa)->create();
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->fornecedor('confirmacao_manual')->create();
        $despesa = Despesa::factory()->for($this->empresa)->create([
            'categoria_id' => $categoria->id,
            'fornecedor_id' => $fornecedor->id,
            'data_competencia' => '2026-12-01',
            'valor' => 200,
        ]);
        $dados = [
            ...$despesa->only(['categoria_id', 'fornecedor_id', 'descricao', 'status']),
            'data_competencia' => '2026-12-01',
            'valor' => 200,
        ];
        $url = "{$this->base}/despesas/{$despesa->id}";

        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->putJson("{$url}/abatimento", ['abatimento_confirmado' => true])->assertForbidden();

        $autorizador = $this->logarNaEmpresa($this->empresa, 'operador', [Permissao::AutorizarAbatimentos]);
        $this->putJson("{$url}/abatimento", ['abatimento_confirmado' => true])
            ->assertOk()
            ->assertJsonPath('abatimento_confirmado', true)
            ->assertJsonMissingPath('abatimento_confirmado_por');
        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'abatimento_confirmado_por' => $autorizador->id]);

        // Autorizar não dá ao operador o direito de editar a despesa.
        $this->putJson($url, [...$dados, 'valor' => 250])->assertForbidden();

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($url, [...$dados, 'valor' => 250])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Revogue a autorização do abatimento antes de alterar esta despesa.');

        $this->putJson("{$url}/abatimento", ['abatimento_confirmado' => false])
            ->assertOk()
            ->assertJsonPath('abatimento_confirmado_em', null);

        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'valor' => 200, 'abatimento_confirmado' => false]);
    }

    public function test_categoria_em_uso_nao_muda_tipo_nem_regra(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create(['nome' => 'Energia']);
        Despesa::factory()->for($this->empresa)->create(['categoria_id' => $categoria->id]);

        $this->getJson("{$this->base}/categorias-despesas")->assertJsonPath('0.em_uso', true);

        $this->putJson("{$this->base}/categorias-despesas/{$categoria->id}", ['nome' => 'Energia', 'tipo' => 'extra', 'ativo' => true])
            ->assertUnprocessable();

        $this->putJson("{$this->base}/categorias-despesas/{$categoria->id}", ['nome' => 'Energia elétrica', 'tipo' => 'operacional', 'ativo' => false])
            ->assertOk()
            ->assertJsonPath('ativo', false);
    }

    public function test_regra_de_abatimento_so_vale_para_categoria_de_fornecedor(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->postJson("{$this->base}/categorias-despesas", [
            'nome' => 'Diesel', 'tipo' => 'operacional', 'regra_abatimento' => 'quando_pago', 'ativo' => true,
        ])->assertCreated()->assertJsonPath('regra_abatimento', 'nenhum');
    }

    public function test_forma_de_pagamento_tem_nome_unico_sem_diferenciar_maiusculas(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $codigo = $this->postJson("{$this->base}/formas-pagamento", ['nome' => 'PIX', 'ativo' => true])
            ->assertCreated()->json('codigo');

        $this->postJson("{$this->base}/formas-pagamento", ['nome' => ' pix ', 'ativo' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');

        $this->assertStringStartsWith('pix-', $codigo);
    }

    public function test_catalogo_de_bancos_e_vinculo_com_a_empresa(): void
    {
        $banco = Banco::factory()->create(['codigo' => '999']);

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->postJson('/api/bancos', ['codigo' => '998', 'nome' => 'Novo', 'ativo' => true])->assertForbidden();

        $this->putJson("{$this->base}/bancos/{$banco->id}", ['ativo' => true])->assertOk();
        $this->getJson("{$this->base}/bancos")
            ->assertOk()
            ->assertJsonPath('0.codigo', '999')
            ->assertJsonPath('0.habilitado', true);

        $this->logarComoMaster();
        $this->putJson("/api/bancos/{$banco->id}", ['codigo' => '999', 'nome' => $banco->nome, 'ativo' => false])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este banco possui empresas com vínculo ativo.');

        $this->postJson('/api/bancos', ['codigo' => '1', 'nome' => 'Banco Um', 'ativo' => true])
            ->assertCreated()
            ->assertJsonPath('codigo', '001');
    }

    public function test_nao_habilita_banco_inativo_no_catalogo(): void
    {
        $banco = Banco::factory()->create(['ativo' => false]);
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->putJson("{$this->base}/bancos/{$banco->id}", ['ativo' => true])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Não é permitido habilitar um banco globalmente inativo.');
    }

    public function test_administrador_exclui_lancamento_em_periodo_aberto(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $lancamento = Lancamento::factory()->for($this->empresa)
            ->for(Fornecedor::factory()->for($this->empresa))
            ->create();

        $this->deleteJson("{$this->base}/lancamentos/{$lancamento->id}")->assertNoContent();
        $this->assertModelMissing($lancamento);
    }

    public function test_criar_despesa_paga_exige_permissao_de_pagamento(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $this->logarNaEmpresa($this->empresa, 'consulta', [Permissao::IncluirDespesas]);
        $dados = [
            'categoria_id' => $categoria->id,
            'descricao' => 'Frete',
            'data_competencia' => '2026-12-01',
            'valor' => 100,
            'status' => 'pago',
            'data_pagamento' => '2026-12-05',
        ];

        $this->postJson("{$this->base}/despesas", $dados)->assertForbidden();
        $this->assertDatabaseMissing('despesas', ['empresa_id' => $this->empresa->id, 'descricao' => 'Frete']);

        $this->logarNaEmpresa($this->empresa, 'consulta', [Permissao::RegistrarPagamentos]);
        $this->postJson("{$this->base}/despesas", $dados)->assertCreated()->assertJsonPath('status', 'pago');
    }

    public function test_edicao_geral_nao_registra_pagamento_sem_permissao(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $despesa = Despesa::factory()->for($this->empresa)->create(['categoria_id' => $categoria->id]);
        $this->logarNaEmpresa($this->empresa, 'consulta', [Permissao::AlterarDespesas]);
        $url = "{$this->base}/despesas/{$despesa->id}";
        $dados = [
            ...$despesa->attributesToArray(),
            'status' => 'pago',
            'data_pagamento' => '2026-12-05',
        ];

        $this->putJson($url, $dados)->assertForbidden();
        $this->putJson("{$url}/pagamento", ['data_pagamento' => '2026-12-05'])->assertForbidden();
        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'status' => 'pendente', 'data_pagamento' => null]);

        $this->logarNaEmpresa($this->empresa);
        $this->putJson($url, $dados)->assertOk()->assertJsonPath('status', 'pago');
    }

    public function test_edicao_sem_permissao_de_pagamento_preserva_o_pagamento_existente(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $forma = FormaPagamento::factory()->for($this->empresa)->create();
        $despesa = Despesa::factory()->for($this->empresa)->pago('2026-12-05')->create([
            'categoria_id' => $categoria->id,
            'forma_pagamento_id' => $forma->id,
        ]);
        $this->logarNaEmpresa($this->empresa, 'consulta', [Permissao::AlterarDespesas]);
        $url = "{$this->base}/despesas/{$despesa->id}";
        $dados = $despesa->attributesToArray();

        $this->putJson($url, [...$dados, 'data_pagamento' => '2026-12-06'])->assertForbidden();
        $this->putJson($url, [...$dados, 'forma_pagamento_id' => null])->assertForbidden();
        $this->putJson($url, [...$dados, 'status' => 'pendente'])->assertForbidden();

        $this->putJson($url, [...$dados, 'observacoes' => 'Conferida'])->assertOk();
        $this->assertDatabaseHas('despesas', [
            'id' => $despesa->id,
            'status' => 'pago',
            'data_pagamento' => '2026-12-05',
            'forma_pagamento_id' => $forma->id,
            'observacoes' => 'Conferida',
        ]);
    }

    public function test_operador_registra_e_corrige_o_pagamento_da_despesa(): void
    {
        $forma = FormaPagamento::factory()->for($this->empresa)->create();
        $despesa = Despesa::factory()->for($this->empresa)
            ->create(['categoria_id' => CategoriaDespesa::factory()->for($this->empresa), 'valor' => 100]);
        $url = "{$this->base}/despesas/{$despesa->id}/pagamento";
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->putJson($url, ['data_pagamento' => '2026-12-05', 'forma_pagamento_id' => $forma->id])
            ->assertOk()
            ->assertJsonPath('status', 'pago');

        $this->putJson($url, ['data_pagamento' => '2026-12-06', 'forma_pagamento_id' => $forma->id])->assertOk();

        $this->assertDatabaseHas('despesas', [
            'id' => $despesa->id,
            'status' => 'pago',
            'data_pagamento' => '2026-12-06',
            'forma_pagamento_id' => $forma->id,
            'valor' => 100,
        ]);
    }

    public function test_pagamento_exige_data_422(): void
    {
        $despesa = Despesa::factory()->for($this->empresa)
            ->create(['categoria_id' => CategoriaDespesa::factory()->for($this->empresa)]);
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->putJson("{$this->base}/despesas/{$despesa->id}/pagamento", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_pagamento' => 'O campo data de pagamento é obrigatório.']);
    }

    public function test_despesa_cancelada_nao_recebe_pagamento_422(): void
    {
        $despesa = Despesa::factory()->for($this->empresa)
            ->create(['categoria_id' => CategoriaDespesa::factory()->for($this->empresa), 'status' => 'cancelado']);
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->putJson("{$this->base}/despesas/{$despesa->id}/pagamento", ['data_pagamento' => '2026-12-05'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Despesas canceladas não podem receber pagamento.');

        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'status' => 'cancelado']);
    }

    public function test_perfil_consulta_nao_registra_pagamento_403(): void
    {
        $despesa = Despesa::factory()->for($this->empresa)
            ->create(['categoria_id' => CategoriaDespesa::factory()->for($this->empresa)]);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->putJson("{$this->base}/despesas/{$despesa->id}/pagamento", ['data_pagamento' => '2026-12-05'])
            ->assertForbidden();

        $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'status' => 'pendente']);
    }
}
