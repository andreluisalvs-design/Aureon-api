<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Pagamento ao produtor de um lançamento (recibo do demonstrativo). */
class PagamentoLancamentoTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Lancamento $lancamento;

    private FormaPagamento $cheque;

    private Banco $banco;

    /** Dois traços simples, como os que a tela envia. */
    private const ASSINATURA = ['largura' => 400, 'altura' => 140, 'tracos' => [[[10, 100], [60, 40], [120, 90]], [[150, 70], [220, 72.5]]]];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');

        $this->empresa = Empresa::factory()->create();
        $produtor = Fornecedor::factory()->for($this->empresa)->create(['codigo' => 'P01', 'nome' => 'Ana Leite']);
        // 1000 x 2,50 = 2.500,00 + 100,00 - 150,00 = 2.450,00
        $this->lancamento = Lancamento::factory()->for($this->empresa)->for($produtor)->periodo('2026-11-26', '2026-12-10')
            ->create(['quantidade_litros' => 1000, 'preco_litro' => 2.5, 'creditos' => 100, 'funrural' => 150]);
        $this->cheque = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'Cheque']);
        $this->banco = Banco::query()->create(['codigo' => '756', 'nome' => 'Sicoob', 'ativo' => true]);
    }

    private function url(string $sufixo = '/pagamento'): string
    {
        return "/api/empresas/{$this->empresa->id}/lancamentos/{$this->lancamento->id}{$sufixo}";
    }

    /** @return array<string, mixed> */
    private function pagamento(array $extra = []): array
    {
        return [
            'data_pagamento' => '2026-12-11',
            'forma_pagamento_id' => $this->cheque->id,
            'numero_documento' => '000123',
            'banco_id' => $this->banco->id,
            'cidade' => 'Francisco Beltrão',
            'assinatura' => self::ASSINATURA,
            'assinado_por' => 'Ana Leite',
            ...$extra,
        ];
    }

    public function test_registra_o_pagamento_com_o_liquido_do_demonstrativo(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->putJson($this->url(), $this->pagamento())
            ->assertOk()
            ->assertJsonPath('valor', '2450.00')
            ->assertJsonPath('forma_pagamento.nome', 'Cheque')
            ->assertJsonPath('banco.codigo', '756')
            ->assertJsonPath('cidade', 'Francisco Beltrão')
            ->assertJsonPath('assinado', true)
            ->assertJsonPath('assinatura', self::ASSINATURA);

        // A lista traz o resumo do pagamento, sem a imagem da assinatura.
        $lista = $this->getJson("/api/empresas/{$this->empresa->id}/lancamentos?situacao=pago")
            ->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.pagamento.numero_documento', '000123')
            ->assertJsonPath('0.pagamento.assinado', true)
            ->json();
        $this->assertArrayNotHasKey('assinatura', $lista[0]['pagamento']);

        $this->getJson("/api/empresas/{$this->empresa->id}/lancamentos?situacao=a_pagar")->assertOk()->assertJsonCount(0);
    }

    public function test_lancamento_pago_nao_pode_ser_alterado_nem_excluido(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($this->url(), $this->pagamento())->assertOk();

        $dados = [
            ...$this->lancamento->only(['fornecedor_id', 'preco_litro']),
            'periodo_inicio' => '2026-11-26', 'periodo_fim' => '2026-12-10', 'quantidade_litros' => 2000,
        ];
        $this->putJson($this->url(''), $dados)->assertStatus(422)->assertJsonPath('message', 'Este lançamento já foi pago. Desfaça o pagamento antes de alterá-lo.');
        $this->deleteJson($this->url(''))->assertStatus(422);

        // Desfeito o pagamento, a correção volta a ser possível.
        $this->deleteJson($this->url())->assertNoContent();
        $this->putJson($this->url(''), $dados)->assertOk();
        $this->deleteJson($this->url())->assertStatus(422);
    }

    public function test_valida_forma_de_pagamento_e_assinatura(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $outra = FormaPagamento::factory()->create(['nome' => 'PIX']);

        $this->putJson($this->url(), $this->pagamento(['forma_pagamento_id' => $outra->id, 'assinatura' => ['largura' => 400, 'altura' => 140, 'tracos' => [[['<script>', 1]]]]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['forma_pagamento_id', 'assinatura']);

        // Em cheque, o nº do documento é o nº do cheque: obrigatório.
        $this->putJson($this->url(), $this->pagamento(['numero_documento' => '']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o número do cheque e a data para quando ele é (bom para).');

        // Em outra forma, os campos opcionais vazios são aceitos.
        $pix = FormaPagamento::factory()->for($this->empresa)->create(['nome' => 'PIX']);
        $this->putJson($this->url(), $this->pagamento(['forma_pagamento_id' => $pix->id, 'numero_documento' => '', 'banco_id' => '', 'cidade' => '', 'assinatura' => null]))
            ->assertOk()
            ->assertJsonPath('banco_id', null)
            ->assertJsonPath('assinado', false);
    }

    public function test_nao_paga_lancamento_sem_valor_a_receber(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->lancamento->update(['fornecimentos' => 5000]);

        $this->putJson($this->url(), $this->pagamento())->assertStatus(422);
    }

    public function test_exige_a_permissao_de_pagar_lancamentos(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->putJson($this->url(), $this->pagamento())->assertForbidden();
        $this->deleteJson($this->url())->assertForbidden();
    }

    public function test_recibo_sai_preenchido_com_o_pagamento(): void
    {
        $dados = [];
        View::composer('recibos.lancamento', function ($view) use (&$dados) {
            $dados = $view->getData();
        });
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->putJson($this->url(), $this->pagamento())->assertOk();

        $this->get($this->url('/recibo'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame('000123', $dados['pagamento']->numero_documento);
        $this->assertSame('Cheque', $dados['pagamento']->formaPagamento->nome);
        $this->assertSame('Sicoob', $dados['pagamento']->banco->nome);
        $svg = base64_decode(substr($dados['pagamento']->assinaturaSvg(), strlen('data:image/svg+xml;base64,')));
        $this->assertStringContainsString('d="M10 100 L60 40 L120 90 M150 70 L220 72.5"', $svg);
    }

    public function test_desconta_abatimentos_do_produtor_uma_vez_por_competencia(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->fornecedor('quando_pago')->create(['nome' => 'Ração']);
        Despesa::factory()->for($this->empresa)->pago('2026-12-05')->create([
            'categoria_id' => $categoria->id, 'fornecedor_id' => $this->lancamento->fornecedor_id,
            'descricao' => 'Ração do produtor', 'data_competencia' => '2026-12-01', 'valor' => 300,
        ]);

        $this->getJson($this->url('/pagamento/calculo'))
            ->assertOk()
            ->assertJsonPath('liquido', 2450)
            ->assertJsonPath('abatimentos', 300)
            ->assertJsonPath('valor', 2150)
            ->assertJsonPath('despesas.0.descricao', 'Ração do produtor');

        $this->putJson($this->url(), $this->pagamento())
            ->assertOk()
            ->assertJsonPath('valor', '2150.00')
            ->assertJsonPath('valor_abatimentos', '300.00');

        // Outro lançamento do mesmo produtor e ciclo: a ração já foi descontada.
        $segundo = Lancamento::factory()->for($this->empresa)->for($this->lancamento->fornecedor)->periodo('2026-12-11', '2026-12-25')
            ->create(['quantidade_litros' => 100, 'preco_litro' => 2.5]);
        $this->getJson("/api/empresas/{$this->empresa->id}/lancamentos/{$segundo->id}/pagamento/calculo")
            ->assertOk()
            ->assertJsonPath('ja_abatido', 300)
            ->assertJsonPath('abatimentos', 0)
            ->assertJsonPath('valor', 250);
    }

    public function test_abatimento_maior_que_o_liquido_quita_sem_valor_e_data_futura_e_recusada(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->fornecedor('quando_pago')->create();
        Despesa::factory()->for($this->empresa)->pago('2026-12-05')->create([
            'categoria_id' => $categoria->id, 'fornecedor_id' => $this->lancamento->fornecedor_id,
            'data_competencia' => '2026-12-01', 'valor' => 5000,
        ]);

        $this->putJson($this->url(), $this->pagamento(['data_pagamento' => '2026-12-13']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data_pagamento' => 'A data do pagamento não pode ser depois de hoje.']);

        $this->putJson($this->url(), $this->pagamento())
            ->assertOk()
            ->assertJsonPath('valor', '0.00')
            ->assertJsonPath('valor_abatimentos', '2450.00');
    }
}
