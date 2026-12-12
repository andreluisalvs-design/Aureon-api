<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;

/** Total de despesas (sem canceladas) por categoria, com participação no total. */
class DespesasCategoria extends Relatorio
{
    private const TIPOS = ['operacional' => 'Operacional', 'extra' => 'Extra', 'fornecedor' => 'Fornecedor'];

    public function chave(): string
    {
        return 'despesas-categoria';
    }

    public function titulo(): string
    {
        return 'Despesas por categoria';
    }

    public function descricao(): string
    {
        return 'Quanto foi gasto em cada categoria no período, separando pago e pendente, e a participação no total.';
    }

    public function grupo(): string
    {
        return 'Financeiro';
    }

    public function filtros(Empresa $empresa): array
    {
        return [...$this->filtrosPeriodo('Competência de', 'Competência até'), $this->campoCentro()];
    }

    public function regras(Empresa $empresa): array
    {
        return [...$this->regrasPeriodo(), 'centro_custo_id' => $this->regraCentro($empresa)];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $grupos = DB::table('despesas as d')
            ->join('categorias_despesas as c', 'c.id', '=', 'd.categoria_id')
            ->where('d.empresa_id', $empresa->id)
            ->where('d.status', '!=', 'cancelado')
            ->whereBetween('d.data_competencia', [$filtros['inicio'], $filtros['fim']])
            ->tap(fn ($q) => $this->aplicarCentro($q, 'd.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->groupBy('c.id', 'c.nome', 'c.tipo')
            ->get([
                'c.nome', 'c.tipo',
                DB::raw('COUNT(*) AS quantidade'),
                DB::raw("SUM(CASE WHEN d.status = 'pago' THEN d.valor ELSE 0 END) AS pago"),
                DB::raw("SUM(CASE WHEN d.status = 'pendente' THEN d.valor ELSE 0 END) AS pendente"),
                DB::raw('SUM(d.valor) AS total'),
            ])
            ->sortByDesc(fn ($g) => (float) $g->total);

        $geral = round((float) $grupos->sum(fn ($g) => (float) $g->total), 2);

        $linhas = $grupos->map(fn ($g) => [
            'categoria' => $g->nome,
            'tipo' => self::TIPOS[$g->tipo] ?? $g->tipo,
            'quantidade' => (int) $g->quantidade,
            'pago' => (float) $g->pago,
            'pendente' => (float) $g->pendente,
            'total' => (float) $g->total,
            'participacao' => $geral > 0 ? round((float) $g->total / $geral, 4) : 0,
        ])->values()->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 2);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [$this->filtroPeriodo($filtros, 'Competência'), ['rotulo' => 'Situação', 'valor' => 'Pendentes e pagas'], $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null)],
            colunas: [
                new Coluna('categoria', 'Categoria', 'texto', 28),
                new Coluna('tipo', 'Classificação', 'texto', 14),
                new Coluna('quantidade', 'Qtd.', 'inteiro', 8),
                new Coluna('pago', 'Pago', 'moeda', 15),
                new Coluna('pendente', 'Pendente', 'moeda', 15),
                new Coluna('total', 'Total', 'moeda', 15),
                new Coluna('participacao', 'Participação', 'percentual', 12),
            ],
            linhas: $linhas,
            totais: [
                'categoria' => 'Total',
                'quantidade' => (int) $soma('quantidade'),
                'pago' => $soma('pago'),
                'pendente' => $soma('pendente'),
                'total' => $geral,
                'participacao' => $geral > 0 ? 1 : 0,
            ],
            resumo: [
                ['rotulo' => 'Total', 'valor' => $geral, 'tipo' => 'moeda'],
                ['rotulo' => 'Pago', 'valor' => $soma('pago'), 'tipo' => 'moeda'],
                ['rotulo' => 'Pendente', 'valor' => $soma('pendente'), 'tipo' => 'moeda'],
                ['rotulo' => 'Categorias', 'valor' => count($linhas), 'tipo' => 'inteiro'],
            ],
        );
    }
}
