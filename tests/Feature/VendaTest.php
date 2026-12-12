<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Produto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Módulo de vendas: cadastro de produtos e vendas por kg. */
class VendaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Empresa::factory()->create();
    }

    private function url(string $caminho): string
    {
        return "/api/empresas/{$this->empresa->id}/{$caminho}";
    }

    private function produto(string $codigo): Produto
    {
        return $this->empresa->produtos()->where('codigo', $codigo)->firstOrFail();
    }

    public function test_empresa_nova_comeca_com_os_produtos_da_casa_por_kg(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('produtos'))
            ->assertOk()
            ->assertJsonCount(4)
            ->assertJsonPath('0.nome', 'Creme')
            ->assertJsonPath('0.unidade', 'kg')
            ->assertJsonPath('3.nome', 'Queijo Trança');
    }

    public function test_cadastra_e_altera_produto_sem_repetir_codigo_ou_nome(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $id = $this->postJson($this->url('produtos'), ['codigo' => ' rq ', 'nome' => 'Ricota', 'unidade' => 'kg', 'preco' => '18.90'])
            ->assertCreated()
            ->assertJsonPath('codigo', 'RQ')
            ->assertJsonPath('preco', '18.90')
            ->json('id');

        $this->postJson($this->url('produtos'), ['codigo' => 'CRM', 'nome' => 'queijo trança', 'unidade' => 'kg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo', 'nome']);

        $this->putJson($this->url("produtos/{$id}"), ['codigo' => 'RQ', 'nome' => 'Ricota fresca', 'unidade' => 'kg', 'preco' => null, 'ativo' => false])
            ->assertOk()
            ->assertJsonPath('nome', 'Ricota fresca')
            ->assertJsonPath('ativo', false);
    }

    public function test_registra_venda_por_kg_com_total_dos_itens(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $cliente = Fornecedor::factory()->for($this->empresa)->create(['tipo' => 'cliente', 'nome' => 'Mercado Central']);
        $pix = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'PIX']);

        $venda = $this->postJson($this->url('vendas'), [
            'data_venda' => '2026-12-10',
            'cliente_id' => $cliente->id,
            'forma_pagamento_id' => $pix->id,
            'status' => 'a_receber',
            'itens' => [
                ['produto_id' => $this->produto('QMB-G')->id, 'quantidade' => 12.5, 'preco_unitario' => 32.9],
                ['produto_id' => $this->produto('CRM')->id, 'quantidade' => 3.255, 'preco_unitario' => 21],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('numero', 1)
            ->assertJsonPath('valor_total', '479.61') // 411,25 + 68,36
            ->assertJsonPath('itens.0.valor', '411.25')
            ->assertJsonPath('itens.1.produto.nome', 'Creme')
            ->assertJsonPath('cliente.nome', 'Mercado Central')
            ->json();

        // Recebida: corrige a quantidade e informa a data do recebimento.
        $this->putJson($this->url("vendas/{$venda['id']}"), [
            'data_venda' => '2026-12-10',
            'status' => 'recebido',
            'data_recebimento' => '2026-12-12',
            'itens' => [['produto_id' => $this->produto('QTR')->id, 'quantidade' => 2, 'preco_unitario' => 40]],
        ])
            ->assertOk()
            ->assertJsonPath('numero', 1)
            ->assertJsonPath('valor_total', '80.00')
            ->assertJsonCount(1, 'itens');

        $this->getJson($this->url('vendas?status=recebido'))->assertOk()->assertJsonCount(1);

        $this->postJson($this->url("vendas/{$venda['id']}/cancelar"))
            ->assertOk()
            ->assertJsonPath('status', 'cancelado')
            ->assertJsonPath('data_recebimento', null);
        $this->putJson($this->url("vendas/{$venda['id']}"), [
            'data_venda' => '2026-12-10', 'status' => 'a_receber',
            'itens' => [['produto_id' => $this->produto('QTR')->id, 'quantidade' => 1, 'preco_unitario' => 40]],
        ])->assertStatus(422);
    }

    public function test_valida_itens_e_recebimento(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $outro = Empresa::factory()->create()->produtos()->first();

        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'status' => 'recebido', 'itens' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['itens', 'data_recebimento']);

        $qtr = $this->produto('QTR')->id;
        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'status' => 'a_receber', 'itens' => [
            ['produto_id' => $qtr, 'quantidade' => 0, 'preco_unitario' => 10],
            ['produto_id' => $qtr, 'quantidade' => 1, 'preco_unitario' => 10],
            ['produto_id' => $outro->id, 'quantidade' => 1, 'preco_unitario' => 10],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['itens.0.quantidade', 'itens.1.produto_id', 'itens.2.produto_id']);

        // Venda já paga não pode ter o pagamento antes da própria venda.
        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'status' => 'recebido', 'data_recebimento' => '2026-12-09', 'itens' => [
            ['produto_id' => $qtr, 'quantidade' => 1, 'preco_unitario' => 10],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_recebimento' => 'O pagamento não pode ser antes da data da venda.']);

        $this->produto('CRM')->update(['ativo' => false]);
        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'status' => 'a_receber', 'itens' => [
            ['produto_id' => $this->produto('CRM')->id, 'quantidade' => 1, 'preco_unitario' => 10],
        ]])->assertStatus(422);
    }

    public function test_permissoes_de_vendas_e_produtos(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');
        $item = ['produto_id' => $this->produto('QTR')->id, 'quantidade' => 1, 'preco_unitario' => 40];

        $this->getJson($this->url('vendas'))->assertOk();
        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'status' => 'a_receber', 'itens' => [$item]])->assertForbidden();
        $this->postJson($this->url('produtos'), ['codigo' => 'X', 'nome' => 'X', 'unidade' => 'kg'])->assertForbidden();
    }

    public function test_venda_a_receber_tem_vencimento_e_pagamento_registrado_depois(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $pix = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'PIX']);
        $item = ['produto_id' => $this->produto('QTR')->id, 'quantidade' => 2, 'preco_unitario' => 40];

        $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'data_vencimento' => '2026-12-09', 'status' => 'a_receber', 'itens' => [$item]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data_vencimento');

        $id = $this->postJson($this->url('vendas'), ['data_venda' => '2026-12-10', 'data_vencimento' => '2026-12-20', 'status' => 'a_receber', 'itens' => [$item]])
            ->assertCreated()
            ->assertJsonPath('data_vencimento', '2026-12-20')
            ->json('id');

        $this->putJson($this->url("vendas/{$id}/recebimento"), ['data_recebimento' => '2026-12-09'])->assertStatus(422);
        $this->putJson($this->url("vendas/{$id}/recebimento"), ['data_recebimento' => '2026-12-21'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_recebimento' => 'A data do pagamento não pode ser depois de hoje.']);
        $this->putJson($this->url("vendas/{$id}/recebimento"), ['data_recebimento' => '2026-12-18', 'forma_pagamento_id' => $pix->id])
            ->assertOk()
            ->assertJsonPath('status', 'recebido')
            ->assertJsonPath('data_recebimento', '2026-12-18')
            ->assertJsonPath('data_vencimento', '2026-12-20')
            ->assertJsonPath('forma_pagamento.nome', 'PIX');
        $this->putJson($this->url("vendas/{$id}/recebimento"), ['data_recebimento' => '2026-12-18'])->assertStatus(422);
    }

    public function test_recibo_resume_os_itens_para_caber_em_meia_folha(): void
    {
        $dados = [];
        View::composer('recibos.venda', function ($view) use (&$dados) {
            $dados = $view->getData();
        });
        $this->logarNaEmpresa($this->empresa, 'administrador');
        foreach (['A', 'B', 'C'] as $letra) {
            $this->empresa->produtos()->create(['codigo' => "X{$letra}", 'nome' => "Extra {$letra}", 'unidade' => 'kg']);
        }
        $itens = $this->empresa->produtos()->orderBy('codigo')->get()
            ->map(fn ($p) => ['produto_id' => $p->id, 'quantidade' => 1, 'preco_unitario' => 10])->all();

        $venda = $this->postJson($this->url('vendas'), [
            'data_venda' => '2026-12-10', 'status' => 'recebido', 'data_recebimento' => '2026-12-10', 'cliente_nome' => 'Padaria Sol', 'itens' => $itens,
        ])->assertCreated()->json();

        $this->get($this->url("vendas/{$venda['id']}/recibo"))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertCount(5, $dados['itens']);
        $this->assertSame('E mais 3 produtos', $dados['itens'][4]['descricao']);
        $this->assertSame(30.0, $dados['itens'][4]['valor']);
        $this->assertSame(70.0, $dados['total']);
        $this->assertTrue($dados['pago']);
        $this->assertSame('Padaria Sol', $dados['cliente']);

        $this->postJson($this->url("vendas/{$venda['id']}/cancelar"))->assertOk();
        $this->getJson($this->url("vendas/{$venda['id']}/recibo"))->assertStatus(422);
    }
}
