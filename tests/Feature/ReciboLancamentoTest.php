<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use App\Models\User;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Recibo em PDF de um lançamento. Hoje = 12/12/2026. */
class ReciboLancamentoTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Lancamento $lancamento;

    /** @var array<string, mixed> Dados que chegaram ao modelo do recibo. */
    private array $dados = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');

        $this->empresa = Empresa::factory()->create(['nome' => 'Laticínio Teste', 'razao_social' => 'Laticínio Teste Ltda', 'cnpj' => '11222333000181']);
        $produtor = Fornecedor::factory()->for($this->empresa)->create([
            'codigo' => 'P01', 'nome' => 'Ana Leite', 'linha' => 'Linha Serra', 'dados_bancarios' => 'PIX ana@exemplo.test',
        ]);
        $this->lancamento = Lancamento::factory()->for($this->empresa)->for($produtor)->periodo('2026-10-26', '2026-11-10')->create([
            'quantidade_litros' => 1340, 'preco_litro' => 2.5, 'creditos' => 100, 'descontos' => 49.5, 'observacoes' => 'Gordura acima da média.',
        ]);

        View::composer('recibos.lancamento', fn ($view) => $this->dados = $view->getData());
    }

    private function url(?Lancamento $lancamento = null): string
    {
        $lancamento ??= $this->lancamento;

        return "/api/empresas/{$lancamento->empresa_id}/lancamentos/{$lancamento->id}/recibo";
    }

    public function test_gera_o_pdf_com_os_valores_do_lancamento(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $resposta = $this->get($this->url())->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $resposta->getContent());
        $this->assertStringContainsString('recibo-', $resposta->headers->get('Content-Disposition'));
        $this->assertStringContainsString('-P01.pdf', $resposta->headers->get('Content-Disposition'));

        // 1340 x 2,50 = 3.350,00 + 100,00 - 49,50 = 3.400,50
        $this->assertSame(3350.0, $this->dados['bruto']);
        $this->assertSame(3400.5, $this->dados['liquido']);
        $this->assertSame('três mil e quatrocentos reais e cinquenta centavos', $this->dados['extenso']);
        $this->assertSame('Novembro/2026', $this->dados['competencia']);
        $this->assertSame('11.222.333/0001-81', $this->dados['cnpj']);
        $this->assertFalse($this->dados['fechada']);
        $this->assertSame(8, strlen($this->dados['numero']));
    }

    public function test_dados_bancarios_so_aparecem_para_quem_pode_ve_los(): void
    {
        $this->logarNaEmpresa($this->empresa, 'consulta');
        $this->get($this->url())->assertOk();
        $this->assertNull($this->dados['dadosBancarios']);

        $this->logarNaEmpresa($this->empresa, 'administrador');
        $this->get($this->url())->assertOk();
        $this->assertSame('PIX ana@exemplo.test', $this->dados['dadosBancarios']);
    }

    public function test_indica_competencia_fechada(): void
    {
        app(FechamentoService::class)->efetivar($this->empresa, CarbonImmutable::parse('2026-11-01'), User::factory()->create());
        $this->logarNaEmpresa($this->empresa, 'consulta');

        $this->get($this->url())->assertOk();

        $this->assertTrue($this->dados['fechada']);
    }

    public function test_isola_empresas(): void
    {
        $outra = Empresa::factory()->create();
        $this->logarNaEmpresa($outra, 'administrador');

        // Sem acesso à empresa do lançamento.
        $this->getJson($this->url())->assertForbidden();
        // Lançamento de outra empresa pela URL da própria empresa.
        $this->getJson("/api/empresas/{$outra->id}/lancamentos/{$this->lancamento->id}/recibo")->assertNotFound();
    }
}
