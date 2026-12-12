<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Lançamento no formato do demonstrativo de recebimento de leite:
 * cota consumo, excesso e ácido nos créditos; Funrural, frete e fornecimentos nos débitos.
 */
class DemonstrativoLancamentoTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $produtor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');

        $this->empresa = Empresa::factory()->create();
        $this->produtor = Fornecedor::factory()->for($this->empresa)->create(['codigo' => 'P01', 'nome' => 'Ana Leite', 'preco_litro' => 2.5]);
    }

    /** @return array<string, mixed> */
    private function demonstrativo(array $extra = []): array
    {
        return [
            'fornecedor_id' => $this->produtor->id,
            'periodo_inicio' => '2026-10-26',
            'periodo_fim' => '2026-11-25',
            'quantidade_litros' => 34000, 'preco_litro' => 2.5,
            'litros_excesso' => 1200, 'preco_excesso' => 2.1,
            'litros_acido' => 300, 'preco_acido' => 1,
            'creditos' => 150,
            'funrural' => 1323.78, 'frete' => 420, 'fornecimentos' => 860.5, 'descontos' => 40,
            ...$extra,
        ];
    }

    public function test_calcula_creditos_debitos_e_liquido_do_demonstrativo(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        // 34000 x 2,50 = 85.000,00 + 1200 x 2,10 = 2.520,00 + 300 x 1,00 = 300,00
        $this->postJson("/api/empresas/{$this->empresa->id}/lancamentos", $this->demonstrativo())
            ->assertCreated()
            ->assertJsonPath('total_litros', '35500.000')
            ->assertJsonPath('valor_bruto', '87820.00')
            ->assertJsonPath('litros_excesso', '1200.000')
            ->assertJsonPath('preco_acido', '1.0000')
            ->assertJsonPath('funrural', '1323.78')
            // 1.323,78 + 420,00 + 860,50 + 40,00
            ->assertJsonPath('total_descontos', '2644.28');
    }

    public function test_produtor_inativo_nao_recebe_lancamento_novo_mas_os_antigos_seguem_editaveis(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $url = "/api/empresas/{$this->empresa->id}/lancamentos";
        $id = $this->postJson($url, $this->demonstrativo())->assertCreated()->json('id');

        $this->produtor->update(['ativo' => false]);

        $this->postJson($url, $this->demonstrativo(['periodo_inicio' => '2026-11-26', 'periodo_fim' => '2026-12-25']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fornecedor_id' => 'Este produtor está inativo. Reative-o no cadastro de pessoas para lançar.']);

        $this->putJson("{$url}/{$id}", $this->demonstrativo(['observacoes' => 'Corrigido']))->assertOk();
    }

    public function test_linhas_e_debitos_vazios_valem_zero(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->postJson("/api/empresas/{$this->empresa->id}/lancamentos", [
            'fornecedor_id' => $this->produtor->id,
            'periodo_inicio' => '2026-10-26',
            'periodo_fim' => '2026-11-25',
            'quantidade_litros' => 1000, 'preco_litro' => 2.5,
            'litros_excesso' => null, 'funrural' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('litros_excesso', '0.000')
            ->assertJsonPath('funrural', '0.00')
            ->assertJsonPath('valor_bruto', '2500.00')
            ->assertJsonPath('total_descontos', '0.00');
    }

    public function test_frete_por_litro_e_calculado_sobre_todos_os_litros_entregues(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $url = "/api/empresas/{$this->empresa->id}/lancamentos";

        // 35.500 L x R$ 0,0800 = R$ 2.840,00 (o frete digitado é ignorado)
        $id = $this->postJson($url, $this->demonstrativo(['frete_por_litro' => 0.08, 'frete' => 1]))
            ->assertCreated()
            ->assertJsonPath('frete_por_litro', '0.0800')
            ->assertJsonPath('frete', '2840.00')
            ->assertJsonPath('total_descontos', '5064.28')
            ->json('id');

        // Ao corrigir os litros, o frete acompanha, mesmo sem reenviar o valor por litro.
        $dados = $this->demonstrativo(['quantidade_litros' => 30000]);
        unset($dados['frete']);
        $this->putJson("{$url}/{$id}", $dados)
            ->assertOk()
            ->assertJsonPath('frete', '2520.00');

        // Voltar para valor fixo.
        $this->putJson("{$url}/{$id}", $this->demonstrativo(['frete_por_litro' => null, 'frete' => 300]))
            ->assertOk()
            ->assertJsonPath('frete_por_litro', null)
            ->assertJsonPath('frete', '300.00');
    }

    public function test_recusa_valores_negativos_nas_novas_linhas(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');

        $this->postJson("/api/empresas/{$this->empresa->id}/lancamentos", $this->demonstrativo(['litros_acido' => -1, 'frete' => -5]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['litros_acido', 'frete']);
    }

    public function test_previa_do_fechamento_usa_os_totais_do_demonstrativo(): void
    {
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->postJson("/api/empresas/{$this->empresa->id}/lancamentos", $this->demonstrativo())->assertCreated();

        // 87.820,00 + 150,00 - 2.644,28
        $this->getJson("/api/empresas/{$this->empresa->id}/fechamentos/previa?competencia=2026-11-01")
            ->assertOk()
            ->assertJsonPath('fornecedores.0.total_litros', '35500.000')
            ->assertJsonPath('fornecedores.0.valor_bruto', '87820.00')
            ->assertJsonPath('fornecedores.0.descontos_lancamentos', '2644.28')
            ->assertJsonPath('fornecedores.0.valor_liquido', '85325.72');
    }

    public function test_pdf_mostra_as_linhas_do_demonstrativo(): void
    {
        $dados = [];
        View::composer('recibos.lancamento', function ($view) use (&$dados) {
            $dados = $view->getData();
        });
        $this->logarNaEmpresa($this->empresa, 'administrador');
        $id = $this->postJson("/api/empresas/{$this->empresa->id}/lancamentos", $this->demonstrativo())->json('id');

        $this->get("/api/empresas/{$this->empresa->id}/lancamentos/{$id}/recibo")->assertOk();

        $this->assertSame(['Cota consumo', 'Excesso', 'Ácido'], $dados['linhas']->pluck('descricao')->all());
        $this->assertSame([85000.0, 2520.0, 300.0], $dados['linhas']->pluck('valor')->all());
        $this->assertSame(87820.0, $dados['bruto']);
        $this->assertSame(87970.0, $dados['somas']);
        $this->assertSame(85325.72, $dados['liquido']);
    }
}
