<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\CategoriaDespesa;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Filtros de pessoa, tipo de pessoa e centro de custos nos relatórios. Hoje = 09/12/2026. */
class RelatoriosFiltrosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $produtor;

    private Fornecedor $transportador;

    private CentroCusto $centro;

    private CategoriaDespesa $categoria;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 12:00:00');

        $this->empresa = Empresa::factory()->create();
        $this->produtor = Fornecedor::factory()->for($this->empresa)->create(['codigo' => '001', 'nome' => 'Ana Leite']);
        $this->transportador = Fornecedor::factory()->for($this->empresa)->create(['codigo' => 'T01', 'nome' => 'Bia Fretes', 'tipo' => 'transportador', 'preco_litro' => 0]);
        $this->centro = $this->centro($this->empresa, 'C1');
        $this->categoria = CategoriaDespesa::factory()->for($this->empresa)->create(['nome' => 'Frete']);
        $this->logarNaEmpresa($this->empresa, 'operador');
    }

    private function url(string $relatorio, string $consulta = ''): string
    {
        return "/api/empresas/{$this->empresa->id}/relatorios/{$relatorio}{$consulta}";
    }

    public function test_catalogo_declara_os_novos_filtros(): void
    {
        $catalogo = collect($this->getJson("/api/empresas/{$this->empresa->id}/relatorios")->assertOk()->json())->keyBy('chave');
        $chaves = fn (string $r) => array_column($catalogo[$r]['filtros'], 'chave');
        $tipos = fn (string $r) => array_column($catalogo[$r]['filtros'], 'tipo', 'chave');

        $this->assertContains('centro_custo_id', $chaves('lancamentos'));
        $this->assertSame('produtor', $tipos('lancamentos')['fornecedor_id']);
        $this->assertSame('produtor', $tipos('producao-fornecedores')['fornecedor_id']);
        $this->assertSame('pessoa', $tipos('despesas')['pessoa_id']);
        $this->assertContains('tipo_pessoa', $chaves('despesas'));
        $this->assertContains('centro_custo_id', $chaves('despesas-categoria'));
        $this->assertContains('pessoa_id', $chaves('contas-a-pagar'));
        $this->assertContains('tipo_pessoa', $chaves('fornecedores'));
    }

    public function test_lancamentos_e_producao_filtram_por_centro(): void
    {
        $base = fn (array $extra, string $inicio = '2026-11-26', string $fim = '2026-12-02') => Lancamento::factory()->for($this->empresa)->for($this->produtor)->periodo($inicio, $fim)
            ->create(['quantidade_litros' => 100, 'preco_litro' => 2, 'creditos' => 0, 'descontos' => 0, ...$extra]);
        $base(['centro_custo_id' => $this->centro->id]);
        $base(['quantidade_litros' => 50], '2026-12-03', '2026-12-09');
        $periodo = '?inicio=2026-11-26&fim=2026-12-25';

        $this->getJson($this->url('lancamentos', $periodo))->assertJsonCount(2, 'linhas');
        $this->getJson($this->url('lancamentos', "{$periodo}&centro_custo_id={$this->centro->id}"))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.centro', 'C1 - Centro C1')
            ->assertJsonPath('filtros.2.valor', 'C1 - Centro C1');
        $this->getJson($this->url('lancamentos', "{$periodo}&centro_custo_id=sem"))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.centro', '—')
            ->assertJsonPath('linhas.0.litros', 50);

        $this->getJson($this->url('producao-fornecedores', "{$periodo}&centro_custo_id={$this->centro->id}"))
            ->assertJsonPath('totais.litros', 100);
    }

    public function test_centro_de_outra_empresa_ou_invalido_e_recusado(): void
    {
        $estranho = $this->centro(Empresa::factory()->create(), 'X1');
        $periodo = '?inicio=2026-11-26&fim=2026-12-25';

        foreach (['lancamentos', 'despesas', 'despesas-categoria'] as $relatorio) {
            $this->getJson($this->url($relatorio, "{$periodo}&centro_custo_id={$estranho->id}"))
                ->assertUnprocessable()->assertJsonValidationErrors('centro_custo_id');
        }
        $this->getJson($this->url('contas-a-pagar', '?centro_custo_id=qualquer'))
            ->assertUnprocessable()->assertJsonValidationErrors('centro_custo_id');
        $this->getJson($this->url('despesas', "{$periodo}&tipo_pessoa=vizinho"))
            ->assertUnprocessable()->assertJsonValidationErrors('tipo_pessoa');
    }

    public function test_despesas_filtram_por_pessoa_vinculada_abatida_tipo_e_centro(): void
    {
        $base = ['categoria_id' => $this->categoria->id, 'data_competencia' => '2026-12-01', 'beneficiario' => null];
        Despesa::factory()->create([...$base, 'descricao' => 'Frete', 'valor' => 300, 'pessoa_id' => $this->transportador->id, 'centro_custo_id' => $this->centro->id]);
        Despesa::factory()->create([...$base, 'descricao' => 'Adiantamento', 'valor' => 80, 'fornecedor_id' => $this->produtor->id]);
        Despesa::factory()->create([...$base, 'descricao' => 'Avulsa', 'valor' => 20, 'beneficiario' => 'Mercado']);
        $periodo = '?inicio=2026-11-26&fim=2026-12-25';

        $this->getJson($this->url('despesas', $periodo))->assertJsonCount(3, 'linhas');

        $this->getJson($this->url('despesas', "{$periodo}&pessoa_id={$this->transportador->id}"))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.favorecido', 'Bia Fretes')
            ->assertJsonPath('linhas.0.centro', 'C1 - Centro C1');

        // A pessoa abatida (fornecedor_id) também entra no filtro de pessoa.
        $this->getJson($this->url('despesas', "{$periodo}&pessoa_id={$this->produtor->id}"))
            ->assertJsonCount(1, 'linhas')->assertJsonPath('totais.valor', 80);

        $this->getJson($this->url('despesas', "{$periodo}&tipo_pessoa=transportador"))
            ->assertJsonCount(1, 'linhas')->assertJsonPath('filtros.4.valor', 'Transportador');
        $this->getJson($this->url('despesas', "{$periodo}&centro_custo_id=sem"))->assertJsonPath('totais.valor', 100);

        $this->getJson($this->url('contas-a-pagar', '?tipo_pessoa=produtor'))
            ->assertJsonCount(1, 'linhas')->assertJsonPath('linhas.0.favorecido', 'Ana Leite');
        $this->getJson($this->url('contas-a-pagar', "?centro_custo_id={$this->centro->id}"))
            ->assertJsonPath('totais.valor', 300);

        $this->getJson($this->url('despesas-categoria', "{$periodo}&centro_custo_id={$this->centro->id}"))
            ->assertJsonPath('totais.total', 300);
    }

    public function test_cadastro_de_pessoas_filtra_por_tipo_e_so_mostra_preco_de_produtor(): void
    {
        $this->getJson($this->url('fornecedores', '?situacao=todos'))
            ->assertOk()
            ->assertJsonPath('titulo', 'Cadastro de pessoas')
            ->assertJsonCount(2, 'linhas');

        $this->getJson($this->url('fornecedores', '?situacao=todos&tipo_pessoa=transportador'))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.tipo', 'Transportador')
            ->assertJsonPath('linhas.0.preco', '—');

        $this->getJson($this->url('fornecedores', '?situacao=todos&tipo_pessoa=produtor'))
            ->assertJsonPath('linhas.0.tipo', 'Produtor de leite');
    }

    public function test_exporta_pdf_e_excel_com_os_novos_filtros(): void
    {
        $consulta = "?inicio=2026-11-26&fim=2026-12-25&tipo_pessoa=transportador&centro_custo_id={$this->centro->id}";

        $this->get($this->url('despesas', "{$consulta}&formato=pdf"))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($this->url('despesas', "{$consulta}&formato=xlsx"))->assertOk();
        $this->get($this->url('fornecedores', '?tipo_pessoa=transportador&formato=pdf'))->assertOk();
    }

    private function centro(Empresa $empresa, string $codigo): CentroCusto
    {
        $vinculo = $empresa->bancos()->create(['banco_id' => Banco::factory()->create()->id, 'ativo' => true]);
        $conta = $empresa->contasBancarias()->create([
            'empresa_banco_id' => $vinculo->id, 'identificacao' => 'Conta de teste', 'agencia' => '01',
            'numero' => '02', 'tipo' => 'corrente', 'titular' => 'Titular fictício', 'cpf_cnpj' => '52998224725', 'ativo' => true,
        ]);

        return $empresa->centrosCustos()->create(['conta_bancaria_id' => $conta->id, 'codigo' => $codigo, 'nome' => 'Centro '.$codigo, 'ativo' => true]);
    }
}
