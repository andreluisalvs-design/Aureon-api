<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\Fornecedor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Números do painel inicial. Tudo é agrupado por ciclo de recebimento
 * (dia 26 do mês anterior ao dia 25), identificado pela competência.
 */
class PainelService
{
    /** Ciclos aceitos no filtro do painel. */
    public const CICLOS = [3, 6, 12];

    public function __construct(private FechamentoService $fechamentos) {}

    /** Competência (1º dia do mês) do ciclo que contém a data. */
    public function competenciaDe(CarbonImmutable $data): CarbonImmutable
    {
        return ($data->day >= 26 ? $data->addMonthNoOverflow() : $data)->startOfMonth();
    }

    /**
     * @return array{
     *     periodo: array<string, mixed>,
     *     indicadores: array<string, mixed>,
     *     serie: list<array<string, mixed>>,
     *     despesas_por_categoria: Collection<int, object>,
     *     fornecedores_destaque: Collection<int, object>,
     *     despesas_situacao: array<string, array{quantidade: int, valor: string}>,
     *     proximos_vencimentos: Collection<int, object>,
     *     fechamentos: array<string, mixed>|null
     * }
     */
    public function painel(Empresa $empresa, int $ciclos, bool $comFechamentos): array
    {
        $hoje = CarbonImmutable::now(FechamentoService::FUSO)->startOfDay();
        $atual = $this->competenciaDe($hoje);
        $anterior = $atual->subMonthNoOverflow();
        $retrasada = $atual->subMonthsNoOverflow(2);
        $primeira = $atual->subMonthsNoOverflow($ciclos - 1);

        [$inicioAtual, $fimAtual] = $this->fechamentos->periodo($atual);
        [$inicioPeriodo] = $this->fechamentos->periodo($primeira);

        $serie = $this->serie($empresa, $primeira, $atual, $comFechamentos);
        $porCompetencia = $this->litrosEBrutoPorCompetencia($empresa, $retrasada, $atual)->keyBy('competencia');
        $valor = fn (CarbonImmutable $c, string $campo): string => (string) ($porCompetencia->get($c->toDateString())?->{$campo} ?? '0');

        $pendentes = $this->despesas($empresa)->where('status', 'pendente');
        $vencidas = (clone $pendentes)->where('data_vencimento', '<', $hoje->toDateString());

        $inicio = CarbonImmutable::parse($inicioAtual);
        $fim = CarbonImmutable::parse($fimAtual);

        return [
            'periodo' => [
                'ciclos' => $ciclos,
                'hoje' => $hoje->toDateString(),
                'competencia_inicial' => $primeira->toDateString(),
                'competencia_atual' => $atual->toDateString(),
                'ciclo_atual' => ['inicio' => $inicioAtual, 'fim' => $fimAtual],
            ],
            'indicadores' => [
                'litros_ciclo_atual' => $valor($atual, 'litros'),
                'dias_decorridos' => (int) $inicio->diffInDays($hoje) + 1,
                'dias_ciclo' => (int) $inicio->diffInDays($fim) + 1,
                'litros_ciclo_anterior' => $valor($anterior, 'litros'),
                'litros_ciclo_retrasado' => $valor($retrasada, 'litros'),
                'bruto_ciclo_anterior' => $valor($anterior, 'valor_bruto'),
                'bruto_ciclo_retrasado' => $valor($retrasada, 'valor_bruto'),
                'fornecedores_ativos' => $empresa->fornecedores()->where('ativo', true)->where('tipo', Fornecedor::PRODUTOR)->count(),
                'fornecedores_com_entrega' => $this->lancamentos($empresa)
                    ->whereBetween('l.periodo_inicio', $this->fechamentos->periodo($anterior))
                    ->distinct()
                    ->count('l.fornecedor_id'),
                'despesas_pendentes' => $this->resumo($pendentes),
                'despesas_vencidas' => $this->resumo($vencidas),
            ],
            'janela' => $this->janela($empresa, $ciclos, $anterior),
            'serie' => $serie,
            'despesas_por_categoria' => $this->despesas($empresa)
                ->join('categorias_despesas as c', 'c.id', '=', 'd.categoria_id')
                ->where('d.status', '<>', 'cancelado')
                ->whereBetween('d.data_competencia', [$inicioPeriodo, $fimAtual])
                ->groupBy('c.id', 'c.nome')
                ->orderByDesc('valor')
                ->get(['c.id as categoria_id', 'c.nome', DB::raw('SUM(d.valor) AS valor')]),
            'fornecedores_destaque' => $this->lancamentos($empresa)
                ->join('fornecedores as f', 'f.id', '=', 'l.fornecedor_id')
                ->whereBetween('l.periodo_inicio', [$inicioPeriodo, $fimAtual])
                ->groupBy('f.id', 'f.codigo', 'f.nome')
                ->orderByDesc('litros')
                ->limit(5)
                ->get(['f.id as fornecedor_id', 'f.codigo', 'f.nome', DB::raw('SUM(l.quantidade_litros) AS litros')]),
            'despesas_situacao' => $this->situacaoDespesas($empresa, $inicioPeriodo, $fimAtual, $hoje),
            'proximos_vencimentos' => (clone $pendentes)
                ->whereNotNull('data_vencimento')
                ->orderBy('data_vencimento')
                ->limit(6)
                ->get(['d.id', 'd.descricao', 'd.data_vencimento', 'd.valor', DB::raw('d.data_vencimento < '.DB::getPdo()->quote($hoje->toDateString()).' AS vencida')]),
            'fechamentos' => $comFechamentos ? $this->resumoFechamentos($empresa, $anterior, $hoje) : null,
        ];
    }

    /**
     * Totais dos últimos N ciclos completos (até o ciclo anterior, sem o atual, que
     * ainda está em andamento) e dos N ciclos antes deles, para comparar.
     *
     * @return array<string, mixed>
     */
    private function janela(Empresa $empresa, int $ciclos, CarbonImmutable $anterior): array
    {
        $inicial = $anterior->subMonthsNoOverflow($ciclos - 1);
        $inicialAntes = $inicial->subMonthsNoOverflow($ciclos);

        $porCompetencia = $this->litrosEBrutoPorCompetencia($empresa, $inicialAntes, $anterior);
        $soma = function (string $campo, bool $naJanela) use ($porCompetencia, $inicial): float {
            return (float) $porCompetencia
                ->filter(fn ($linha) => ($linha->competencia >= $inicial->toDateString()) === $naJanela)
                ->sum(fn ($linha) => (float) $linha->{$campo});
        };

        [$inicio] = $this->fechamentos->periodo($inicial);
        [, $fim] = $this->fechamentos->periodo($anterior);

        return [
            'ciclos' => $ciclos,
            'competencia_inicial' => $inicial->toDateString(),
            'competencia_final' => $anterior->toDateString(),
            'litros' => number_format($soma('litros', true), 3, '.', ''),
            'valor_bruto' => number_format($soma('valor_bruto', true), 2, '.', ''),
            'litros_antes' => number_format($soma('litros', false), 3, '.', ''),
            'valor_bruto_antes' => number_format($soma('valor_bruto', false), 2, '.', ''),
            'ciclos_com_entrega' => $porCompetencia->filter(fn ($l) => $l->competencia >= $inicial->toDateString() && (float) $l->litros > 0)->count(),
            'fornecedores_com_entrega' => $this->lancamentos($empresa)
                ->whereBetween('l.periodo_inicio', [$inicio, $fim])
                ->distinct()
                ->count('l.fornecedor_id'),
            'despesas' => number_format((float) $this->despesas($empresa)
                ->where('d.status', '<>', 'cancelado')
                ->whereBetween('d.data_competencia', [$inicio, $fim])
                ->sum('d.valor'), 2, '.', ''),
        ];
    }

    /**
     * Resumo de todas as empresas ativas no ciclo anterior (visão do master).
     *
     * @return Collection<int, object>
     */
    public function empresas(): Collection
    {
        $anterior = $this->competenciaDe(CarbonImmutable::now(FechamentoService::FUSO))->subMonthNoOverflow();
        [$inicio, $fim] = $this->fechamentos->periodo($anterior);

        return Empresa::query()
            ->where('ativa', true)
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(function (Empresa $empresa) use ($inicio, $fim, $anterior) {
                $totais = $this->lancamentos($empresa)
                    ->whereBetween('l.periodo_inicio', [$inicio, $fim])
                    ->selectRaw('COALESCE(SUM(l.quantidade_litros), 0) AS litros')
                    ->selectRaw('COALESCE(SUM(ROUND(l.quantidade_litros * l.preco_litro, 2)), 0) AS valor_bruto')
                    ->first();

                return (object) [
                    'empresa_id' => $empresa->id,
                    'nome' => $empresa->nome,
                    'litros' => $totais->litros,
                    'valor_bruto' => $totais->valor_bruto,
                    'fornecedores_ativos' => $empresa->fornecedores()->where('ativo', true)->where('tipo', Fornecedor::PRODUTOR)->count(),
                    'competencia_fechada' => $empresa->fechamentos()
                        ->where('competencia', $anterior->toDateString())
                        ->where('status', 'fechado')
                        ->exists(),
                ];
            })
            ->sortByDesc('litros')
            ->values();
    }

    /** Expressão SQL da competência do ciclo de uma coluna de data. */
    private function competenciaSql(string $coluna): string
    {
        return "(date_trunc('month', {$coluna}) + CASE WHEN EXTRACT(DAY FROM {$coluna}) >= 26 THEN INTERVAL '1 month' ELSE INTERVAL '0 month' END)::date";
    }

    private function lancamentos(Empresa $empresa): Builder
    {
        return DB::table('lancamentos as l')->where('l.empresa_id', $empresa->id);
    }

    private function despesas(Empresa $empresa): Builder
    {
        return DB::table('despesas as d')->where('d.empresa_id', $empresa->id);
    }

    /** @return Collection<int, object> */
    private function litrosEBrutoPorCompetencia(Empresa $empresa, CarbonImmutable $de, CarbonImmutable $ate): Collection
    {
        [$inicio] = $this->fechamentos->periodo($de);
        [, $fim] = $this->fechamentos->periodo($ate);
        $competencia = $this->competenciaSql('l.periodo_inicio');

        return $this->lancamentos($empresa)
            ->whereBetween('l.periodo_inicio', [$inicio, $fim])
            ->groupByRaw($competencia)
            ->get([
                DB::raw("{$competencia} AS competencia"),
                DB::raw('SUM(l.quantidade_litros) AS litros'),
                DB::raw('SUM(ROUND(l.quantidade_litros * l.preco_litro, 2)) AS valor_bruto'),
            ]);
    }

    /**
     * Uma linha por ciclo do período, inclusive os ciclos sem movimento (zerados).
     *
     * @return list<array<string, mixed>>
     */
    private function serie(Empresa $empresa, CarbonImmutable $primeira, CarbonImmutable $atual, bool $comFechamentos): array
    {
        [$inicio] = $this->fechamentos->periodo($primeira);
        [, $fim] = $this->fechamentos->periodo($atual);

        $recebimentos = $this->litrosEBrutoPorCompetencia($empresa, $primeira, $atual)->keyBy('competencia');

        $competenciaDespesa = $this->competenciaSql('d.data_competencia');
        $despesas = $this->despesas($empresa)
            ->where('d.status', '<>', 'cancelado')
            ->whereBetween('d.data_competencia', [$inicio, $fim])
            ->groupByRaw($competenciaDespesa)
            ->get([DB::raw("{$competenciaDespesa} AS competencia"), DB::raw('SUM(d.valor) AS valor')])
            ->pluck('valor', 'competencia');

        $pagos = $comFechamentos
            ? DB::table('fechamentos as fe')
                ->join('fechamentos_fornecedores as ff', 'ff.fechamento_id', '=', 'fe.id')
                ->where('fe.empresa_id', $empresa->id)
                ->where('fe.status', 'fechado')
                ->whereBetween('fe.competencia', [$primeira->toDateString(), $atual->toDateString()])
                ->groupBy('fe.competencia')
                ->get(['fe.competencia', DB::raw('SUM(ff.valor_liquido) AS valor')])
                ->pluck('valor', 'competencia')
            : collect();

        $linhas = [];

        for ($competencia = $primeira; $competencia->lte($atual); $competencia = $competencia->addMonthNoOverflow()) {
            $chave = $competencia->toDateString();
            $linha = [
                'competencia' => $chave,
                'litros' => (string) ($recebimentos->get($chave)?->litros ?? '0'),
                'valor_bruto' => (string) ($recebimentos->get($chave)?->valor_bruto ?? '0'),
                'despesas' => (string) ($despesas->get($chave) ?? '0'),
                'parcial' => $competencia->equalTo($atual),
            ];

            if ($comFechamentos) {
                $linha['valor_pago'] = $pagos->has($chave) ? (string) $pagos->get($chave) : null;
            }

            $linhas[] = $linha;
        }

        return $linhas;
    }

    /** @return array{quantidade: int, valor: string} */
    private function resumo(Builder $consulta): array
    {
        $linha = (clone $consulta)->selectRaw('COUNT(*) AS quantidade, COALESCE(SUM(d.valor), 0) AS valor')->first();

        return ['quantidade' => (int) $linha->quantidade, 'valor' => (string) $linha->valor];
    }

    /** @return array<string, array{quantidade: int, valor: string}> */
    private function situacaoDespesas(Empresa $empresa, string $inicio, string $fim, CarbonImmutable $hoje): array
    {
        $periodo = $this->despesas($empresa)->whereBetween('d.data_competencia', [$inicio, $fim]);
        $pendentes = (clone $periodo)->where('d.status', 'pendente');

        return [
            'pagas' => $this->resumo((clone $periodo)->where('d.status', 'pago')),
            'a_vencer' => $this->resumo((clone $pendentes)->where(
                fn (Builder $q) => $q->whereNull('d.data_vencimento')->orWhere('d.data_vencimento', '>=', $hoje->toDateString())
            )),
            'vencidas' => $this->resumo((clone $pendentes)->where('d.data_vencimento', '<', $hoje->toDateString())),
        ];
    }

    /** @return array<string, mixed> */
    private function resumoFechamentos(Empresa $empresa, CarbonImmutable $anterior, CarbonImmutable $hoje): array
    {
        [, $fimAnterior] = $this->fechamentos->periodo($anterior);

        $ultimos = DB::table('fechamentos as fe')
            ->join('fechamentos_fornecedores as ff', 'ff.fechamento_id', '=', 'fe.id')
            ->where('fe.empresa_id', $empresa->id)
            ->where('fe.status', 'fechado')
            ->groupBy('fe.id', 'fe.competencia', 'fe.fechado_em')
            ->orderByDesc('fe.competencia')
            ->limit(4)
            ->get([
                'fe.id', 'fe.competencia', 'fe.fechado_em',
                DB::raw('COUNT(ff.id) AS fornecedores'),
                DB::raw('SUM(ff.valor_liquido) AS valor_liquido'),
            ]);

        return [
            'competencia_anterior' => [
                'competencia' => $anterior->toDateString(),
                'fechada' => $empresa->fechamentos()
                    ->where('competencia', $anterior->toDateString())
                    ->where('status', 'fechado')
                    ->exists(),
                'ciclo_encerrado' => $hoje->toDateString() > $fimAnterior,
            ],
            'ultimos' => $ultimos,
        ];
    }
}
