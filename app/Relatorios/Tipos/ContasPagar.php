<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Despesas pendentes ordenadas por vencimento, com atraso ou prazo restante. */
class ContasPagar extends Relatorio
{
    private const SITUACOES = ['todas' => 'Todas as pendentes', 'vencidas' => 'Somente vencidas', 'a_vencer' => 'Somente a vencer'];

    public function chave(): string
    {
        return 'contas-a-pagar';
    }

    public function titulo(): string
    {
        return 'Contas a pagar';
    }

    public function descricao(): string
    {
        return 'Despesas pendentes por vencimento, mostrando o que está vencido e o que vence nos próximos dias.';
    }

    public function grupo(): string
    {
        return 'Financeiro';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'todas'],
            ['chave' => 'vencimento_ate', 'rotulo' => 'Vencimento até', 'tipo' => 'data'],
            ['chave' => 'categoria_id', 'rotulo' => 'Categoria', 'tipo' => 'categoria'],
            $this->campoPessoa(),
            $this->campoTipoPessoa($empresa),
            $this->campoCentro(),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'vencimento_ate' => ['nullable', 'date_format:Y-m-d'],
            'categoria_id' => $this->regraCategoria($empresa),
            'pessoa_id' => $this->regraFornecedor($empresa),
            'fornecedor_id' => $this->regraFornecedor($empresa),
            'tipo_pessoa' => $this->regraTipoPessoa($empresa),
            'centro_custo_id' => $this->regraCentro($empresa),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $hoje = CarbonImmutable::now(FechamentoService::FUSO)->startOfDay();
        $situacao = $filtros['situacao'] ?? 'todas';

        $linhas = DB::table('despesas as d')
            ->join('categorias_despesas as c', 'c.id', '=', 'd.categoria_id')
            ->leftJoin('fornecedores as f', 'f.id', '=', 'd.fornecedor_id')
            ->leftJoin('fornecedores as p', 'p.id', '=', 'd.pessoa_id')
            ->leftJoin('centros_custos as cc', 'cc.id', '=', 'd.centro_custo_id')
            ->where('d.empresa_id', $empresa->id)
            ->where('d.status', 'pendente')
            ->when($situacao === 'vencidas', fn ($q) => $q->where('d.data_vencimento', '<', $hoje->toDateString()))
            ->when($situacao === 'a_vencer', fn ($q) => $q->where(fn ($w) => $w->whereNull('d.data_vencimento')->orWhere('d.data_vencimento', '>=', $hoje->toDateString())))
            ->when($filtros['vencimento_ate'] ?? null, fn ($q, $ate) => $q->where('d.data_vencimento', '<=', $ate))
            ->when($filtros['categoria_id'] ?? null, fn ($q, $id) => $q->where('d.categoria_id', $id))
            ->when($filtros['pessoa_id'] ?? $filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where(fn ($w) => $w->where('d.fornecedor_id', $id)->orWhere('d.pessoa_id', $id)))
            ->when($filtros['tipo_pessoa'] ?? null, fn ($q, $tipo) => $q->where(fn ($w) => $w->where('f.tipo', $tipo)->orWhere('p.tipo', $tipo)))
            ->tap(fn ($q) => $this->aplicarCentro($q, 'd.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->orderByRaw('d.data_vencimento IS NULL, d.data_vencimento')
            ->get(['d.data_vencimento', 'd.descricao', 'c.nome as categoria', 'f.nome as fornecedor', 'p.nome as pessoa', 'cc.codigo as centro_codigo', 'cc.nome as centro_nome', 'd.beneficiario', 'd.data_competencia', 'd.valor'])
            ->map(function ($d) use ($hoje) {
                $dias = $d->data_vencimento ? (int) $hoje->diffInDays(CarbonImmutable::parse($d->data_vencimento, FechamentoService::FUSO), false) : null;

                return [
                    'vencimento' => $this->data($d->data_vencimento),
                    'prazo' => match (true) {
                        $dias === null => 'Sem vencimento',
                        $dias < 0 => 'Vencida há '.abs($dias).' dia(s)',
                        $dias === 0 => 'Vence hoje',
                        default => "Vence em {$dias} dia(s)",
                    },
                    'descricao' => $d->descricao,
                    'categoria' => $d->categoria,
                    'favorecido' => $d->fornecedor ?? $d->pessoa ?? $d->beneficiario ?? '—',
                    'centro' => $this->nomeCentro($d->centro_codigo, $d->centro_nome),
                    'competencia' => $this->data($d->data_competencia),
                    'valor' => (float) $d->valor,
                    'vencida' => $dias !== null && $dias < 0,
                ];
            })
            ->all();

        $vencidas = array_filter($linhas, fn ($l) => $l['vencida']);
        $total = round(array_sum(array_column($linhas, 'valor')), 2);
        $totalVencido = round(array_sum(array_column($vencidas, 'valor')), 2);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                ['rotulo' => 'Posição em', 'valor' => $hoje->format('d/m/Y')],
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                ['rotulo' => 'Vencimento até', 'valor' => $this->data($filtros['vencimento_ate'] ?? null)],
                $this->filtroCategoria($empresa, $filtros['categoria_id'] ?? null),
                $this->filtroFornecedor($empresa, $filtros['pessoa_id'] ?? $filtros['fornecedor_id'] ?? null, 'Pessoa'),
                $this->filtroTipoPessoa($empresa, $filtros['tipo_pessoa'] ?? null),
                $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null),
            ],
            colunas: [
                new Coluna('vencimento', 'Vencimento', 'texto', 12),
                new Coluna('prazo', 'Prazo', 'texto', 20),
                new Coluna('descricao', 'Descrição', 'texto', 30),
                new Coluna('categoria', 'Categoria', 'texto', 22),
                new Coluna('favorecido', 'Pessoa / beneficiário', 'texto', 24),
                new Coluna('centro', 'Centro de custos', 'texto', 18),
                new Coluna('competencia', 'Competência', 'texto', 12),
                new Coluna('valor', 'Valor', 'moeda', 14),
            ],
            linhas: array_map(fn ($l) => array_diff_key($l, ['vencida' => true]), $linhas),
            totais: ['vencimento' => 'Total ('.count($linhas).' contas)', 'valor' => $total],
            resumo: [
                ['rotulo' => 'Total pendente', 'valor' => $total, 'tipo' => 'moeda'],
                ['rotulo' => 'Vencido', 'valor' => $totalVencido, 'tipo' => 'moeda'],
                ['rotulo' => 'A vencer', 'valor' => round($total - $totalVencido, 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Contas vencidas', 'valor' => count($vencidas), 'tipo' => 'inteiro'],
            ],
            paisagem: true,
        );
    }
}
