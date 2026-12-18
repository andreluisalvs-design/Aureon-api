<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Despesas por competência, com situação, vencimento e pagamento. */
class Despesas extends Relatorio
{
    private const SITUACOES = [
        'ativas' => 'Pendentes e pagas',
        'pendente' => 'Pendentes',
        'pago' => 'Pagas',
        'cancelado' => 'Canceladas',
        'todas' => 'Todas (inclui canceladas)',
    ];

    private const STATUS = ['pendente' => 'Pendente', 'pago' => 'Pago', 'cancelado' => 'Cancelado'];

    public function chave(): string
    {
        return 'despesas';
    }

    public function titulo(): string
    {
        return 'Despesas';
    }

    public function descricao(): string
    {
        return 'Despesas por competência com categoria, pessoa ou beneficiário, centro de custos, vencimento, pagamento e situação.';
    }

    public function grupo(): string
    {
        return 'Financeiro';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo('Competência de', 'Competência até'),
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'ativas'],
            ['chave' => 'categoria_id', 'rotulo' => 'Categoria', 'tipo' => 'categoria'],
            $this->campoPessoa(),
            $this->campoTipoPessoa($empresa),
            $this->campoCentro(),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'categoria_id' => $this->regraCategoria($empresa),
            'pessoa_id' => $this->regraFornecedor($empresa),
            'fornecedor_id' => $this->regraFornecedor($empresa),
            'tipo_pessoa' => $this->regraTipoPessoa($empresa),
            'centro_custo_id' => $this->regraCentro($empresa),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $situacao = $filtros['situacao'] ?? 'ativas';

        $linhas = DB::table('despesas as d')
            ->join('categorias_despesas as c', 'c.id', '=', 'd.categoria_id')
            ->leftJoin('fornecedores as f', 'f.id', '=', 'd.fornecedor_id')
            ->leftJoin('fornecedores as p', 'p.id', '=', 'd.pessoa_id')
            ->leftJoin('centros_custos as cc', 'cc.id', '=', 'd.centro_custo_id')
            ->where('d.empresa_id', $empresa->id)
            ->whereBetween('d.data_competencia', [$filtros['inicio'], $filtros['fim']])
            ->when($situacao === 'ativas', fn ($q) => $q->where('d.status', '!=', 'cancelado'))
            ->when(isset(self::STATUS[$situacao]), fn ($q) => $q->where('d.status', $situacao))
            ->when($filtros['categoria_id'] ?? null, fn ($q, $id) => $q->where('d.categoria_id', $id))
            ->when($filtros['pessoa_id'] ?? $filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where(fn ($w) => $w->where('d.fornecedor_id', $id)->orWhere('d.pessoa_id', $id)))
            ->when($filtros['tipo_pessoa'] ?? null, fn ($q, $tipo) => $q->where(fn ($w) => $w->where('f.tipo', $tipo)->orWhere('p.tipo', $tipo)))
            ->tap(fn ($q) => $this->aplicarCentro($q, 'd.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->orderBy('d.data_competencia')
            ->orderBy('d.descricao')
            ->get(['d.data_competencia', 'd.descricao', 'c.nome as categoria', 'f.nome as fornecedor', 'p.nome as pessoa', 'cc.codigo as centro_codigo', 'cc.nome as centro_nome', 'd.beneficiario', 'd.data_vencimento', 'd.data_pagamento', 'd.status', 'd.valor'])
            ->map(fn ($d) => [
                'competencia' => $this->data($d->data_competencia),
                'descricao' => $d->descricao,
                'categoria' => $d->categoria,
                'favorecido' => $d->fornecedor ?? $d->pessoa ?? $d->beneficiario ?? '—',
                'centro' => $this->nomeCentro($d->centro_codigo, $d->centro_nome),
                'vencimento' => $this->data($d->data_vencimento),
                'pagamento' => $this->data($d->data_pagamento),
                'situacao' => self::STATUS[$d->status] ?? $d->status,
                'status' => $d->status,
                'valor' => (float) $d->valor,
            ])
            ->all();

        $porStatus = fn (string $s) => round(array_sum(array_column(array_filter($linhas, fn ($l) => $l['status'] === $s), 'valor')), 2);
        $total = round(array_sum(array_column($linhas, 'valor')), 2);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros, 'Competência'),
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                $this->filtroCategoria($empresa, $filtros['categoria_id'] ?? null),
                $this->filtroFornecedor($empresa, $filtros['pessoa_id'] ?? $filtros['fornecedor_id'] ?? null, 'Pessoa'),
                $this->filtroTipoPessoa($empresa, $filtros['tipo_pessoa'] ?? null),
                $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null),
            ],
            colunas: [
                new Coluna('competencia', 'Competência', 'texto', 12),
                new Coluna('descricao', 'Descrição', 'texto', 30),
                new Coluna('categoria', 'Categoria', 'texto', 22),
                new Coluna('favorecido', 'Pessoa / beneficiário', 'texto', 24),
                new Coluna('centro', 'Centro de custos', 'texto', 18),
                new Coluna('vencimento', 'Vencimento', 'texto', 12),
                new Coluna('pagamento', 'Pagamento', 'texto', 12),
                new Coluna('situacao', 'Situação', 'texto', 11),
                new Coluna('valor', 'Valor', 'moeda', 14),
            ],
            linhas: array_map(fn ($l) => array_diff_key($l, ['status' => true]), $linhas),
            totais: ['competencia' => 'Total ('.count($linhas).' despesas)', 'valor' => $total],
            resumo: [
                ['rotulo' => 'Total', 'valor' => $total, 'tipo' => 'moeda'],
                ['rotulo' => 'Pago', 'valor' => $porStatus('pago'), 'tipo' => 'moeda'],
                ['rotulo' => 'Pendente', 'valor' => $porStatus('pendente'), 'tipo' => 'moeda'],
                ['rotulo' => 'Despesas', 'valor' => count($linhas), 'tipo' => 'inteiro'],
            ],
            paisagem: true,
        );
    }
}
