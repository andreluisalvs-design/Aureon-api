<?php

namespace Tests\Feature;

use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use App\Models\User;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use ZipArchive;

/** Hoje = 09/12/2026: ciclo atual 26/11 a 25/12. */
class RelatoriosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Fornecedor $fornecedor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 12:00:00');

        $this->empresa = Empresa::factory()->create(['nome' => 'Laticínio Teste']);
        $this->fornecedor = Fornecedor::factory()->for($this->empresa)->create(['codigo' => '001', 'nome' => 'Ana Leite']);
    }

    private function url(string $relatorio = '', string $consulta = ''): string
    {
        return "/api/empresas/{$this->empresa->id}/relatorios".($relatorio ? "/{$relatorio}" : '').$consulta;
    }

    private function lancar(Fornecedor $fornecedor, string $inicio, string $fim, float $litros, array $extra = []): void
    {
        Lancamento::factory()->for($fornecedor->empresa)->for($fornecedor)->periodo($inicio, $fim)
            ->create(['quantidade_litros' => $litros, 'preco_litro' => 2, 'creditos' => 0, 'descontos' => 0, ...$extra]);
    }

    public function test_catalogo_lista_filtros_e_oculta_fechamento_sem_permissao(): void
    {
        $this->logarNaEmpresa($this->empresa, 'operador');

        $resposta = $this->getJson($this->url())->assertOk();

        $chaves = array_column($resposta->json(), 'chave');
        $this->assertContains('producao-fornecedores', $chaves);
        $this->assertNotContains('fechamento-mensal', $chaves);
        $resposta->assertJsonPath('0.filtros.0.padrao', '2026-11-26')
            ->assertJsonPath('0.filtros.1.padrao', '2026-12-25');

        $this->getJson($this->url('fechamento-mensal', '?competencia=2026-10-01'))->assertForbidden();
    }

    public function test_consulta_ve_o_relatorio_de_fechamento_pela_permissao_padrao(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->assertContains('fechamento-mensal', array_column($this->getJson($this->url())->json(), 'chave'));
    }

    public function test_quem_nao_acessa_a_empresa_nao_gera_relatorio(): void
    {
        $this->logarNaEmpresa(Empresa::factory()->create());

        $this->getJson($this->url())->assertForbidden();
        $this->getJson($this->url('fornecedores'))->assertForbidden();
    }

    public function test_relatorio_inexistente_e_formato_invalido(): void
    {
        $this->logarNaEmpresa($this->empresa);

        $this->getJson($this->url('nao-existe'))->assertNotFound();
        $this->getJson($this->url('fornecedores', '?formato=docx'))->assertUnprocessable()->assertJsonValidationErrors('formato');
    }

    public function test_producao_soma_por_fornecedor_no_periodo_e_isola_empresas(): void
    {
        $outro = Fornecedor::factory()->for($this->empresa)->create(['codigo' => '002', 'nome' => 'Bruno Campo']);
        $this->lancar($this->fornecedor, '2026-10-26', '2026-11-09', 1000, ['creditos' => 50, 'descontos' => 20]);
        $this->lancar($this->fornecedor, '2026-11-10', '2026-11-25', 500);
        $this->lancar($outro, '2026-11-10', '2026-11-25', 300);
        $this->lancar($this->fornecedor, '2026-09-26', '2026-10-10', 999); // fora do período
        $estranha = Fornecedor::factory()->for(Empresa::factory())->create();
        $this->lancar($estranha, '2026-11-10', '2026-11-25', 7777); // outra empresa
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('producao-fornecedores', '?inicio=2026-10-26&fim=2026-11-25'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonPath('linhas.0.codigo', '001')
            ->assertJsonPath('linhas.0.lancamentos', 2)
            ->assertJsonPath('linhas.0.litros', 1500)
            ->assertJsonPath('linhas.0.bruto', 3000)
            ->assertJsonPath('linhas.0.liquido', 3030)
            ->assertJsonPath('totais.litros', 1800)
            ->assertJsonPath('totais.liquido', 3630)
            ->assertJsonPath('filtros.0.valor', '26/10/2026 a 25/11/2026');

        $this->getJson($this->url('producao-fornecedores', "?inicio=2026-10-26&fim=2026-11-25&fornecedor_id={$outro->id}"))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.fornecedor', 'Bruno Campo')
            ->assertJsonPath('filtros.1.valor', '002 - Bruno Campo');
    }

    public function test_valida_periodo_e_fornecedor_de_outra_empresa(): void
    {
        $estranho = Fornecedor::factory()->for(Empresa::factory())->create();
        $this->logarNaEmpresa($this->empresa);

        $this->getJson($this->url('lancamentos', '?inicio=2026-11-25&fim=2026-11-01'))
            ->assertUnprocessable()->assertJsonValidationErrors('fim');
        $this->getJson($this->url('lancamentos', '?fim=2026-11-01'))
            ->assertUnprocessable()->assertJsonValidationErrors('inicio');
        $this->getJson($this->url('lancamentos', "?inicio=2026-11-01&fim=2026-11-25&fornecedor_id={$estranho->id}"))
            ->assertUnprocessable()->assertJsonValidationErrors('fornecedor_id');
    }

    public function test_despesas_filtra_por_situacao_e_resume_pago_e_pendente(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create(['nome' => 'Energia']);
        $base = ['categoria_id' => $categoria->id, 'data_competencia' => '2026-11-05'];
        Despesa::factory()->create([...$base, 'valor' => 100]);
        Despesa::factory()->pago()->create([...$base, 'valor' => 250]);
        Despesa::factory()->create([...$base, 'valor' => 999, 'status' => 'cancelado']);
        Despesa::factory()->create([...$base, 'valor' => 40, 'data_competencia' => '2026-12-01']); // fora
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->getJson($this->url('despesas', '?inicio=2026-11-01&fim=2026-11-30'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonMissingPath('linhas.0.status')
            ->assertJsonPath('totais.valor', 350)
            ->assertJsonPath('resumo.1.valor', 250)
            ->assertJsonPath('resumo.2.valor', 100);

        $this->getJson($this->url('despesas', '?inicio=2026-11-01&fim=2026-11-30&situacao=cancelado'))
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.situacao', 'Cancelado');
    }

    public function test_despesas_por_categoria_calcula_participacao(): void
    {
        $energia = CategoriaDespesa::factory()->for($this->empresa)->create(['nome' => 'Energia']);
        $frete = CategoriaDespesa::factory()->for($this->empresa)->create(['nome' => 'Frete']);
        Despesa::factory()->pago()->create(['categoria_id' => $energia->id, 'data_competencia' => '2026-11-05', 'valor' => 300]);
        Despesa::factory()->create(['categoria_id' => $frete->id, 'data_competencia' => '2026-11-06', 'valor' => 100]);
        $this->logarNaEmpresa($this->empresa);

        $this->getJson($this->url('despesas-categoria', '?inicio=2026-11-01&fim=2026-11-30'))
            ->assertOk()
            ->assertJsonPath('linhas.0.categoria', 'Energia')
            ->assertJsonPath('linhas.0.participacao', 0.75)
            ->assertJsonPath('linhas.1.pendente', 100)
            ->assertJsonPath('totais.total', 400);
    }

    public function test_contas_a_pagar_separa_vencidas_das_a_vencer(): void
    {
        $categoria = CategoriaDespesa::factory()->for($this->empresa)->create();
        Despesa::factory()->create(['categoria_id' => $categoria->id, 'data_vencimento' => '2026-12-04', 'valor' => 80]);
        Despesa::factory()->create(['categoria_id' => $categoria->id, 'data_vencimento' => '2026-12-12', 'valor' => 20]);
        Despesa::factory()->pago()->create(['categoria_id' => $categoria->id, 'data_vencimento' => '2026-12-01', 'valor' => 500]);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('contas-a-pagar'))
            ->assertOk()
            ->assertJsonCount(2, 'linhas')
            ->assertJsonPath('linhas.0.prazo', 'Vencida há 5 dia(s)')
            ->assertJsonPath('linhas.1.prazo', 'Vence em 3 dia(s)')
            ->assertJsonPath('resumo.1.valor', 80)
            ->assertJsonPath('resumo.2.valor', 20);

        $this->getJson($this->url('contas-a-pagar', '?situacao=vencidas'))->assertJsonCount(1, 'linhas');
    }

    public function test_fechamento_mensal_usa_a_fotografia_do_fechamento(): void
    {
        $this->lancar($this->fornecedor, '2026-09-26', '2026-10-10', 1000);
        app(FechamentoService::class)->efetivar($this->empresa, CarbonImmutable::parse('2026-10-01'), User::factory()->create());
        $this->fornecedor->update(['nome' => 'Nome Novo']);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->getJson($this->url('fechamento-mensal', '?competencia=2026-10-01'))
            ->assertOk()
            ->assertJsonPath('titulo', 'Fechamento mensal - Outubro/2026')
            ->assertJsonPath('linhas.0.fornecedor', 'Ana Leite')
            ->assertJsonPath('totais.liquido', 2000);

        $this->getJson($this->url('fechamento-mensal', '?competencia=2026-11-01'))
            ->assertUnprocessable()->assertJsonValidationErrors('competencia');

        // O título tem "/" (Outubro/2026), que o Excel não aceita no nome da aba.
        $this->get($this->url('fechamento-mensal', '?competencia=2026-10-01&formato=xlsx'))->assertOk();
    }

    public function test_fornecedores_filtra_por_situacao(): void
    {
        Fornecedor::factory()->for($this->empresa)->create(['codigo' => '009', 'ativo' => false]);
        $this->lancar($this->fornecedor, '2026-11-26', '2026-12-08', 400);
        $this->logarNaEmpresa($this->empresa, 'operador');

        $this->getJson($this->url('fornecedores'))
            ->assertOk()
            ->assertJsonCount(1, 'linhas')
            ->assertJsonPath('linhas.0.litros_ciclo', 400)
            ->assertJsonPath('linhas.0.ultimo', '08/12/2026');

        $this->getJson($this->url('fornecedores', '?situacao=todos'))->assertJsonCount(2, 'linhas');
    }

    public function test_exporta_pdf_com_nome_de_arquivo(): void
    {
        $this->lancar($this->fornecedor, '2026-11-26', '2026-12-08', 400);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $resposta = $this->get($this->url('producao-fornecedores', '?inicio=2026-11-26&fim=2026-12-25&formato=pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringContainsString('producao-por-produtor-laticinio-teste-2026-12-09.pdf', $resposta->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $resposta->getContent());
    }

    public function test_exporta_excel_com_cabecalho_filtros_e_valores_numericos(): void
    {
        $this->lancar($this->fornecedor, '2026-11-26', '2026-12-08', 400);
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $resposta = $this->get($this->url('producao-fornecedores', '?inicio=2026-11-26&fim=2026-12-25&formato=xlsx'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString('.xlsx', $resposta->headers->get('Content-Disposition'));

        $zip = new ZipArchive;
        $zip->open($resposta->getFile()->getPathname());
        $planilha = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Produção por produtor', $planilha);
        $this->assertStringContainsString('Laticínio Teste', $planilha);
        $this->assertStringContainsString('26/11/2026 a 25/12/2026', $planilha);
        $this->assertStringContainsString('<v>400</v>', $planilha);
    }
}
