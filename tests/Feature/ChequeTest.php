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
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Cheques recebidos (vendas) e emitidos (despesas e leite), e a conferência. */
class ChequeTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '52998224725';

    private Empresa $empresa;

    private FormaPagamento $cheque;

    private FormaPagamento $pix;

    private Banco $banco;

    private Fornecedor $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->empresa = Empresa::factory()->create();
        $this->cheque = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'Cheque']);
        $this->pix = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'PIX']);
        $this->banco = Banco::factory()->create(['codigo' => '756', 'nome' => 'Sicoob']);
        $this->cliente = Fornecedor::factory()->for($this->empresa)->create(['tipo' => 'cliente', 'nome' => 'Mercado Central']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(string $caminho): string
    {
        return "/api/empresas/{$this->empresa->id}/{$caminho}";
    }

    private function dadosCheque(array $extra = []): array
    {
        return [
            'numero' => '850123',
            'banco_id' => $this->banco->id,
            'agencia' => '3001',
            'conta' => '12345-6',
            'data_emissao' => '2026-12-15',
            'data_bom_para' => '2027-01-10',
            'titular_nome' => 'João da Silva',
            'titular_documento' => '529.982.247-25',
            ...$extra,
        ];
    }

    private function venda(float $preco = 50): string
    {
        $produto = $this->empresa->produtos()->where('codigo', 'CRM')->firstOrFail();

        return $this->postJson($this->url('vendas'), [
            'data_venda' => '2026-12-15',
            'cliente_id' => $this->cliente->id,
            'status' => 'a_receber',
            'itens' => [['produto_id' => $produto->id, 'quantidade' => 10, 'preco_unitario' => $preco]],
        ])->assertCreated()->json('id');
    }

    private function receberEmCheque(string $venda, array $extra = []): TestResponse
    {
        return $this->putJson($this->url("vendas/{$venda}/recebimento"), [
            'data_recebimento' => '2026-12-16',
            'forma_pagamento_id' => $this->cheque->id,
            'cheque' => $this->dadosCheque($extra),
        ]);
    }

    public function test_venda_paga_em_cheque_so_fica_paga_quando_o_cheque_e_compensado(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $venda = $this->venda();

        // Sem os dados do cheque, o recebimento em cheque é recusado.
        $this->putJson($this->url("vendas/{$venda}/recebimento"), ['data_recebimento' => '2026-12-16', 'forma_pagamento_id' => $this->cheque->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Pagamento em cheque: informe os dados do cheque.');

        $resposta = $this->receberEmCheque($venda)
            ->assertOk()
            ->assertJsonPath('status', 'a_receber')
            ->assertJsonPath('data_recebimento', null)
            ->assertJsonPath('cheques.0.valor', '500.00')
            ->assertJsonPath('cheques.0.situacao', 'a_compensar');
        $cheque = $resposta->json('cheques.0.id');

        $this->getJson($this->url('cheques'))
            ->assertOk()
            ->assertJsonPath('0.tipo', 'recebido')
            ->assertJsonPath('0.pessoa.nome', 'Mercado Central')
            ->assertJsonPath('0.venda.numero', 1)
            ->assertJsonPath('0.titular_documento_exibido', '529.982.247-25')
            ->assertJsonMissingPath('0.titular_documento');

        // Pagamento manual com cheque pendente é recusado.
        $this->putJson($this->url("vendas/{$venda}/recebimento"), ['data_recebimento' => '2026-12-16', 'forma_pagamento_id' => $this->pix->id])
            ->assertUnprocessable();

        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => true, 'data' => '2026-12-18'])
            ->assertOk()
            ->assertJsonPath('situacao', 'compensado')
            ->assertJsonPath('compensado_em', '2026-12-18');
        $this->getJson($this->url("vendas/{$venda}"))
            ->assertJsonPath('status', 'recebido')
            ->assertJsonPath('data_recebimento', '2026-12-18');

        // Desmarcar a compensação volta a venda para em aberto.
        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => false])->assertOk();
        $this->getJson($this->url("vendas/{$venda}"))
            ->assertJsonPath('status', 'a_receber')
            ->assertJsonPath('data_recebimento', null);
    }

    public function test_venda_com_dois_cheques_e_devolucao(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $venda = $this->venda();

        $primeiro = $this->receberEmCheque($venda, ['valor' => 200])->assertOk()->json('cheques.0.id');
        // O segundo cheque, sem valor, cobre o que falta.
        $resposta = $this->receberEmCheque($venda, ['numero' => '850124', 'data_bom_para' => '2027-02-10'])->assertOk();
        $segundo = collect($resposta->json('cheques'))->firstWhere('numero', '850124');
        $this->assertSame('300.00', $segundo['valor']);

        $this->putJson($this->url("cheques/{$primeiro}/compensacao"), ['compensado' => true, 'data' => '2026-12-18'])->assertOk();
        $this->getJson($this->url("vendas/{$venda}"))->assertJsonPath('status', 'a_receber');

        // Cheque devolvido não pode ser compensado e a venda continua em aberto.
        $this->putJson($this->url("cheques/{$segundo['id']}/devolucao"), ['devolvido' => true, 'data' => '2026-12-19', 'motivo' => 'Sem fundos'])
            ->assertOk()
            ->assertJsonPath('situacao', 'devolvido')
            ->assertJsonPath('motivo_devolucao', 'Sem fundos');
        $this->putJson($this->url("cheques/{$segundo['id']}/compensacao"), ['compensado' => true, 'data' => '2026-12-19'])
            ->assertUnprocessable();
        $this->getJson($this->url("vendas/{$venda}"))->assertJsonPath('status', 'a_receber');

        // Desfeita a devolução e compensado, a venda fica paga na data da última compensação.
        $this->putJson($this->url("cheques/{$segundo['id']}/devolucao"), ['devolvido' => false])->assertOk()->assertJsonPath('motivo_devolucao', null);
        $this->putJson($this->url("cheques/{$segundo['id']}/compensacao"), ['compensado' => true, 'data' => '2026-12-20'])->assertOk();
        $this->getJson($this->url("vendas/{$venda}"))
            ->assertJsonPath('status', 'recebido')
            ->assertJsonPath('data_recebimento', '2026-12-20');

        // Compensado não pode ser excluído nem corrigido.
        $this->deleteJson($this->url("cheques/{$primeiro}"))->assertUnprocessable();
        $this->putJson($this->url("cheques/{$primeiro}"), $this->dadosCheque(['valor' => 200]))->assertUnprocessable();
    }

    public function test_venda_cadastrada_ja_paga_em_cheque_fica_em_aberto(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $produto = $this->empresa->produtos()->where('codigo', 'CRM')->firstOrFail();
        $dados = [
            'data_venda' => '2026-12-15',
            'cliente_id' => $this->cliente->id,
            'forma_pagamento_id' => $this->cheque->id,
            'status' => 'recebido',
            'data_recebimento' => '2026-12-15',
            'itens' => [['produto_id' => $produto->id, 'quantidade' => 2, 'preco_unitario' => 40]],
        ];

        $this->postJson($this->url('vendas'), $dados)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Pagamento em cheque: informe os dados do cheque.');

        $venda = $this->postJson($this->url('vendas'), [...$dados, 'cheque' => $this->dadosCheque()])
            ->assertCreated()
            ->assertJsonPath('status', 'a_receber')
            ->assertJsonPath('cheques.0.valor', '80.00')
            ->json('id');

        // Ao corrigir a venda, a situação continua presa ao cheque.
        $this->putJson($this->url("vendas/{$venda}"), [...$dados, 'itens' => [['produto_id' => $produto->id, 'quantidade' => 1, 'preco_unitario' => 40]]])
            ->assertOk()
            ->assertJsonPath('status', 'a_receber')
            ->assertJsonCount(1, 'cheques');
    }

    public function test_despesa_paga_em_cheque_gera_cheque_emitido(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        $despesa = Despesa::factory()->create(['categoria_id' => $categoria->id, 'valor' => 350, 'data_competencia' => '2026-12-10']);

        $this->putJson($this->url("despesas/{$despesa->id}/pagamento"), ['data_pagamento' => '2026-12-16', 'forma_pagamento_id' => $this->cheque->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o número do cheque e a data para quando ele é (bom para).');

        $this->putJson($this->url("despesas/{$despesa->id}/pagamento"), [
            'data_pagamento' => '2026-12-16',
            'forma_pagamento_id' => $this->cheque->id,
            'cheque' => ['numero' => '000777', 'banco_id' => $this->banco->id, 'data_bom_para' => '2027-01-05'],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'pago')
            ->assertJsonPath('cheque.tipo', 'emitido')
            ->assertJsonPath('cheque.valor', '350.00')
            ->assertJsonPath('cheque.numero', '000777');

        $cheque = $this->getJson($this->url('cheques?tipo=emitido'))
            ->assertJsonCount(1)
            ->assertJsonPath('0.despesa.descricao', $despesa->descricao)
            ->json('0.id');

        // Cheque de despesa sai pela despesa, não pela conferência.
        $this->deleteJson($this->url("cheques/{$cheque}"))->assertUnprocessable();

        // Compensado, a despesa não pode deixar de ser paga em cheque.
        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => true, 'data' => '2026-12-19'])->assertOk();
        $pendente = [
            'categoria_id' => $categoria->id,
            'descricao' => $despesa->descricao,
            'data_competencia' => '2026-12-10',
            'valor' => 350,
            'status' => 'pendente',
        ];
        $this->putJson($this->url("despesas/{$despesa->id}"), $pendente)->assertUnprocessable();

        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => false])->assertOk();
        $this->putJson($this->url("despesas/{$despesa->id}"), $pendente)->assertOk()->assertJsonPath('cheque', null);
        $this->assertDatabaseCount('cheques', 0);
    }

    public function test_pagamento_do_leite_em_cheque_gera_cheque_emitido(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $produtor = Fornecedor::factory()->for($this->empresa)->create(['nome' => 'Ana Leite']);
        $lancamento = Lancamento::factory()->create([
            'fornecedor_id' => $produtor->id, 'periodo_inicio' => '2026-11-26', 'periodo_fim' => '2026-12-10',
            'quantidade_litros' => 1000, 'preco_litro' => 2,
        ]);

        $this->putJson($this->url("lancamentos/{$lancamento->id}/pagamento"), [
            'data_pagamento' => '2026-12-16',
            'forma_pagamento_id' => $this->cheque->id,
            'numero_documento' => '000900',
            'banco_id' => $this->banco->id,
            'cheque_bom_para' => '2026-12-30',
        ])->assertOk()->assertJsonPath('cheque.numero', '000900')->assertJsonPath('cheque.data_bom_para', '2026-12-30');

        $this->getJson($this->url('cheques'))
            ->assertJsonCount(1)
            ->assertJsonPath('0.tipo', 'emitido')
            ->assertJsonPath('0.pessoa.nome', 'Ana Leite')
            ->assertJsonPath('0.lancamento.fornecedor.nome', 'Ana Leite');

        $this->deleteJson($this->url("lancamentos/{$lancamento->id}/pagamento"))->assertNoContent();
        $this->assertDatabaseCount('cheques', 0);
    }

    public function test_cpf_mascarado_sem_permissao_e_conferencia_exige_permissao(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $cheque = $this->postJson($this->url('cheques'), [...$this->dadosCheque(), 'valor' => 120, 'pessoa_id' => $this->cliente->id])
            ->assertCreated()
            ->json('id');

        $this->postJson($this->url('cheques'), [...$this->dadosCheque(), 'valor' => 120])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este cheque (mesmo número, banco e conta) já está cadastrado.');
        $this->postJson($this->url('cheques'), [...$this->dadosCheque(['numero' => '1', 'titular_documento' => '111.111.111-11']), 'valor' => 120])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['titular_documento']);

        $this->logarNaEmpresa($this->empresa, 'operador');
        $this->getJson($this->url("cheques/{$cheque}"))
            ->assertOk()
            ->assertJsonPath('titular_documento_exibido', '***.982.247-**');
        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => true, 'data' => '2026-12-18'])->assertForbidden();

        $this->logarNaEmpresa($this->empresa, 'operador', [Permissao::ConferirCheques]);
        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => true, 'data' => '2026-12-18'])->assertOk();
        // Corrigir sem enviar o documento (mascarado na tela) mantém o gravado.
        $this->putJson($this->url("cheques/{$cheque}/compensacao"), ['compensado' => false])->assertOk();
        $this->putJson($this->url("cheques/{$cheque}"), [...$this->dadosCheque(['titular_documento' => '***.982.247-**']), 'valor' => 130])
            ->assertOk()
            ->assertJsonPath('valor', '130.00');
        $this->assertDatabaseHas('cheques', ['id' => $cheque, 'titular_documento' => self::CPF]);

        $this->logarNaEmpresa($this->empresa, 'consulta', [Permissao::VisualizarDocumentosCheques]);
        $this->getJson($this->url("cheques/{$cheque}"))->assertJsonPath('titular_documento_exibido', '529.982.247-25');
    }

    public function test_relatorio_de_cheques_mascara_documento_e_soma_sem_devolvidos(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $venda = $this->venda();
        $id = $this->receberEmCheque($venda)->assertOk()->json('cheques.0.id');
        $this->postJson($this->url('cheques'), [...$this->dadosCheque(['numero' => '999', 'data_bom_para' => '2026-12-18', 'data_emissao' => null]), 'valor' => 70])->assertCreated();
        $this->putJson($this->url("cheques/{$id}/devolucao"), ['devolvido' => true, 'data' => '2026-12-19'])->assertOk();

        $this->getJson($this->url('relatorios/cheques?inicio=2026-12-01&fim=2027-01-31'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonPath('linhas.0.situacao', 'A compensar (vencido)')
            ->assertJsonPath('linhas.1.vinculo', 'Venda nº 00001')
            ->assertJsonPath('linhas.1.titular', 'João da Silva · 529.982.247-25')
            ->assertJsonPath('totais.valor', 70);

        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->getJson($this->url('relatorios/cheques?inicio=2026-12-01&fim=2027-01-31&situacao=devolvido'))
            ->assertOk()
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.titular', 'João da Silva · ***.982.247-**');
        $this->get($this->url('relatorios/cheques?inicio=2026-12-01&fim=2027-01-31&formato=pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get($this->url('relatorios/cheques?inicio=2026-12-01&fim=2027-01-31&formato=xlsx'))->assertOk();
    }
}
