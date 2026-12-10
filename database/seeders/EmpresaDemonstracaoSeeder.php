<?php

namespace Database\Seeders;

use App\Models\Banco;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\Fornecedor;
use App\Models\Lancamento;
use App\Models\User;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Popula uma empresa com cadastros, um histórico de ciclos já fechados (para os
 * gráficos do painel) e os movimentos do ciclo anterior e do atual. As datas são
 * relativas a hoje, então o cenário continua coerente com o tempo.
 */
class EmpresaDemonstracaoSeeder extends Seeder
{
    public function __construct(private FechamentoService $fechamentos) {}

    /** Fator sazonal da captação por mês (1 = jan): a seca reduz a produção de maio a setembro. */
    private const SAZONALIDADE = [1 => 1.12, 1.14, 1.1, 1.0, 0.9, 0.82, 0.78, 0.8, 0.86, 0.95, 1.03, 1.1];

    /** @var array<string, float> Litros médios por quinzena de cada produtor. */
    private array $producaoBase = [];

    /**
     * @param  int  $historico  Ciclos fechados antes do ciclo anterior.
     */
    public function run(
        Empresa $empresa,
        User $responsavel,
        int $fornecedores = 6,
        bool $efetivarFechamento = true,
        int $historico = 11,
    ): void
    {
        $categorias = $this->categorias($empresa);
        $formas = $this->formasPagamento($empresa);
        $this->bancos($empresa);

        $produtores = Fornecedor::factory()
            ->count($fornecedores)
            ->sequence(fn ($sequencia) => ['codigo' => str_pad((string) ($sequencia->index + 1), 3, '0', STR_PAD_LEFT)])
            ->for($empresa)
            ->create();

        $hoje = CarbonImmutable::now(FechamentoService::FUSO)->startOfDay();
        $competenciaAtual = ($hoje->day >= 26 ? $hoje->addMonthNoOverflow() : $hoje)->startOfMonth();
        $competenciaAnterior = $competenciaAtual->subMonthNoOverflow();

        foreach ($produtores as $produtor) {
            $this->producaoBase[$produtor->id] = fake()->randomFloat(1, 2200, 5200);
        }

        // Histórico: ciclos antigos com despesas operacionais, fechados do mais antigo ao mais novo.
        $antigos = collect(range($historico, 1))
            ->map(fn (int $meses) => $competenciaAnterior->subMonthsNoOverflow($meses));

        foreach ($antigos as $competencia) {
            $this->lancarCiclo($produtores, $competencia, $hoje);
            $this->despesasOperacionais($empresa, $categorias, $formas, $competencia);
        }

        foreach ($antigos as $competencia) {
            [, $fim] = $this->fechamentos->periodo($competencia);
            $this->fechamentos->efetivar($empresa, $competencia, $responsavel)
                ->update(['fechado_em' => CarbonImmutable::parse($fim, FechamentoService::FUSO)->addDays(3)->setTime(10, 0)]);
        }

        // Ciclo anterior completo: duas quinzenas por produtor ativo.
        $this->lancarCiclo($produtores, $competenciaAnterior, $hoje);
        // Ciclo atual: só as quinzenas que já terminaram.
        $this->lancarCiclo($produtores, $competenciaAtual, $hoje);

        $this->despesas($empresa, $categorias, $formas, $produtores, $competenciaAnterior, $responsavel);
        $this->contasDoCicloAtual($empresa, $categorias, $hoje);

        if ($efetivarFechamento) {
            $this->fechamentos->efetivar($empresa, $competenciaAnterior, $responsavel);
        }
    }

    /** @return array<string, CategoriaDespesa> */
    private function categorias(Empresa $empresa): array
    {
        $dados = [
            'energia' => ['Energia elétrica', 'operacional', 'nenhum'],
            'combustivel' => ['Combustível', 'operacional', 'nenhum'],
            'frete' => ['Frete do leite', 'operacional', 'nenhum'],
            'manutencao' => ['Manutenção de equipamentos', 'extra', 'nenhum'],
            'adiantamento' => ['Adiantamento a fornecedor', 'fornecedor', 'quando_pago'],
            'insumos' => ['Insumos fornecidos ao produtor', 'fornecedor', 'confirmacao_manual'],
        ];

        return collect($dados)->map(fn (array $c) => CategoriaDespesa::factory()->for($empresa)->create([
            'nome' => $c[0],
            'tipo' => $c[1],
            'regra_abatimento' => $c[2],
        ]))->all();
    }

    /** @return array<string, FormaPagamento> */
    private function formasPagamento(Empresa $empresa): array
    {
        return collect(['pix' => 'PIX', 'transferencia' => 'Transferência', 'boleto' => 'Boleto', 'dinheiro' => 'Dinheiro'])
            ->map(fn (string $nome, string $codigo) => FormaPagamento::factory()->for($empresa)->create([
                'nome' => $nome,
                'codigo' => $codigo,
            ]))->all();
    }

    private function bancos(Empresa $empresa): void
    {
        Banco::whereIn('codigo', ['001', '104', '756', '748'])->each(
            fn (Banco $banco) => $empresa->bancos()->create(['banco_id' => $banco->id, 'ativo' => true])
        );
    }

    private function lancarCiclo(Collection $produtores, CarbonImmutable $competencia, CarbonImmutable $hoje): void
    {
        [$inicio, $fim] = array_map(CarbonImmutable::parse(...), $this->fechamentos->periodo($competencia));

        $quinzenas = [
            [$inicio, $inicio->addDays(14)],
            [$inicio->addDays(15), $fim],
        ];

        $fator = self::SAZONALIDADE[$competencia->month];

        foreach ($quinzenas as [$de, $ate]) {
            if ($ate->gte($hoje)) {
                continue;
            }

            foreach ($produtores as $produtor) {
                Lancamento::factory()
                    ->for($produtor->empresa)
                    ->for($produtor)
                    ->periodo($de->toDateString(), $ate->toDateString())
                    ->create([
                        'quantidade_litros' => round($this->producaoBase[$produtor->id] * $fator * fake()->randomFloat(3, 0.9, 1.1), 1),
                        'preco_litro' => $produtor->preco_litro,
                        'creditos' => fake()->boolean(20) ? fake()->randomFloat(2, 50, 300) : 0,
                        'descontos' => fake()->boolean(20) ? fake()->randomFloat(2, 20, 150) : 0,
                    ]);
            }
        }
    }

    private function despesas(
        Empresa $empresa,
        array $categorias,
        array $formas,
        Collection $produtores,
        CarbonImmutable $competencia,
        User $responsavel,
    ): void {
        [$inicio, $fim] = array_map(CarbonImmutable::parse(...), $this->fechamentos->periodo($competencia));

        // Despesas operacionais do ciclo, pagas e pendentes.
        foreach (['energia' => 'Conta de energia', 'combustivel' => 'Diesel do caminhão', 'frete' => 'Frete da coleta'] as $chave => $descricao) {
            Despesa::factory()->for($empresa)->pago($fim->subDays(3)->toDateString())->create([
                'categoria_id' => $categorias[$chave]->id,
                'descricao' => $descricao,
                'data_competencia' => $inicio->addDays(10)->toDateString(),
                'forma_pagamento_id' => $formas['pix']->id,
            ]);
        }

        Despesa::factory()->for($empresa)->create([
            'categoria_id' => $categorias['manutencao']->id,
            'descricao' => 'Revisão do tanque de resfriamento',
            'data_competencia' => $fim->addDays(5)->toDateString(),
            'data_vencimento' => $fim->addDays(20)->toDateString(),
        ]);

        // Adiantamentos pagos: abatidos automaticamente no fechamento.
        foreach ($produtores->take(2) as $produtor) {
            Despesa::factory()->for($empresa)->pago($inicio->addDays(12)->toDateString())->create([
                'categoria_id' => $categorias['adiantamento']->id,
                'fornecedor_id' => $produtor->id,
                'descricao' => 'Adiantamento quinzenal',
                'beneficiario' => $produtor->nome,
                'data_competencia' => $inicio->addDays(12)->toDateString(),
                'valor' => 800,
                'forma_pagamento_id' => $formas['transferencia']->id,
            ]);
        }

        // Insumos com abatimento autorizado manualmente.
        $produtor = $produtores->get(2) ?? $produtores->first();
        Despesa::factory()->for($empresa)->create([
            'categoria_id' => $categorias['insumos']->id,
            'fornecedor_id' => $produtor->id,
            'descricao' => 'Sal mineral e ração',
            'beneficiario' => $produtor->nome,
            'data_competencia' => $inicio->addDays(5)->toDateString(),
            'valor' => 450,
            'abatimento_confirmado' => true,
            'abatimento_confirmado_em' => $inicio->addDays(6)->setTime(10, 0),
            'abatimento_confirmado_por' => $responsavel->id,
        ]);

        // Insumo aguardando autorização: não entra no fechamento.
        Despesa::factory()->for($empresa)->create([
            'categoria_id' => $categorias['insumos']->id,
            'fornecedor_id' => $produtores->last()->id,
            'descricao' => 'Medicamentos veterinários',
            'beneficiario' => $produtores->last()->nome,
            'data_competencia' => $fim->subDays(2)->toDateString(),
            'valor' => 320,
        ]);
    }

    /** Contas operacionais de um ciclo do histórico, todas pagas. */
    private function despesasOperacionais(Empresa $empresa, array $categorias, array $formas, CarbonImmutable $competencia): void
    {
        [$inicio, $fim] = array_map(CarbonImmutable::parse(...), $this->fechamentos->periodo($competencia));
        $fator = self::SAZONALIDADE[$competencia->month];

        $contas = [
            'energia' => ['Conta de energia', 1400],
            'combustivel' => ['Diesel do caminhão', 2100 * $fator],
            'frete' => ['Frete da coleta', 1800 * $fator],
        ];

        if (fake()->boolean(35)) {
            $contas['manutencao'] = ['Manutenção do resfriador', 900];
        }

        foreach ($contas as $chave => [$descricao, $base]) {
            Despesa::factory()->for($empresa)->pago($fim->subDays(3)->toDateString())->create([
                'categoria_id' => $categorias[$chave]->id,
                'descricao' => $descricao,
                'data_competencia' => $inicio->addDays(10)->toDateString(),
                'data_vencimento' => $fim->subDays(2)->toDateString(),
                'valor' => round($base * fake()->randomFloat(3, 0.85, 1.15), 2),
                'forma_pagamento_id' => $formas['pix']->id,
            ]);
        }
    }

    /** Contas do ciclo atual ainda em aberto: uma vencida e uma a vencer. */
    private function contasDoCicloAtual(Empresa $empresa, array $categorias, CarbonImmutable $hoje): void
    {
        Despesa::factory()->for($empresa)->create([
            'categoria_id' => $categorias['combustivel']->id,
            'descricao' => 'Diesel do caminhão',
            'data_competencia' => $hoje->subDays(8)->toDateString(),
            'data_vencimento' => $hoje->subDays(2)->toDateString(),
            'valor' => 1980.4,
        ]);

        Despesa::factory()->for($empresa)->create([
            'categoria_id' => $categorias['energia']->id,
            'descricao' => 'Conta de energia',
            'data_competencia' => $hoje->subDays(4)->toDateString(),
            'data_vencimento' => $hoje->addDays(6)->toDateString(),
            'valor' => 1452.9,
        ]);
    }
}
