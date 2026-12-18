<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Models\Produto;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Quanto foi vendido de cada produto no período (vendas canceladas ficam de fora). */
class VendasProdutos extends Relatorio
{
    public const SITUACOES = [
        'ativas' => 'A receber e pagas',
        'a_receber' => 'A receber',
        'recebido' => 'Pagas',
    ];

    public function chave(): string
    {
        return 'vendas-produtos';
    }

    public function titulo(): string
    {
        return 'Vendas por produto';
    }

    public function descricao(): string
    {
        return 'Quilos, número de vendas, preço médio e total vendido de cada produto no período, com a participação no total.';
    }

    public function grupo(): string
    {
        return 'Vendas';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo('Vendas de', 'Até'),
            ['chave' => 'situacao', 'rotulo' => 'Situação', 'tipo' => 'select', 'opcoes' => $this->opcoes(self::SITUACOES), 'padrao' => 'ativas'],
            ['chave' => 'cliente_id', 'rotulo' => 'Cliente', 'tipo' => 'pessoa'],
            $this->campoProduto($empresa),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'cliente_id' => $this->regraFornecedor($empresa),
            'produto_id' => ['nullable', 'uuid', Rule::exists('produtos', 'id')->where('empresa_id', $empresa->id)],
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $situacao = $filtros['situacao'] ?? 'ativas';

        $linhas = DB::table('vendas_itens as i')
            ->join('vendas as v', 'v.id', '=', 'i.venda_id')
            ->join('produtos as p', 'p.id', '=', 'i.produto_id')
            ->where('v.empresa_id', $empresa->id)
            ->whereBetween('v.data_venda', [$filtros['inicio'], $filtros['fim']])
            ->when($situacao === 'ativas', fn ($q) => $q->where('v.status', '<>', 'cancelado'), fn ($q) => $q->where('v.status', $situacao))
            ->when($filtros['cliente_id'] ?? null, fn ($q, $id) => $q->where('v.cliente_id', $id))
            ->when($filtros['produto_id'] ?? null, fn ($q, $id) => $q->where('p.id', $id))
            ->groupBy('p.id', 'p.codigo', 'p.nome', 'p.unidade')
            ->orderByDesc(DB::raw('SUM(i.valor)'))
            ->get([
                'p.codigo', 'p.nome', 'p.unidade',
                DB::raw('COUNT(DISTINCT v.id) AS vendas'),
                DB::raw('SUM(i.quantidade) AS quantidade'),
                DB::raw('SUM(i.valor) AS total'),
            ]);

        $geral = (float) $linhas->sum('total');
        $quilos = round((float) $linhas->where('unidade', 'kg')->sum('quantidade'), 3);
        $linhas = $linhas->map(fn ($p) => [
            'produto' => "{$p->codigo} - {$p->nome}",
            'unidade' => $p->unidade,
            'vendas' => (int) $p->vendas,
            'quantidade' => round((float) $p->quantidade, 3),
            'preco' => (float) $p->quantidade > 0 ? round((float) $p->total / (float) $p->quantidade, 4) : 0.0,
            'total' => round((float) $p->total, 2),
            'participacao' => $geral > 0 ? round((float) $p->total / $geral, 4) : 0.0,
        ])->all();

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros, 'Vendas de'),
                ['rotulo' => 'Situação', 'valor' => self::SITUACOES[$situacao]],
                $this->filtroFornecedor($empresa, $filtros['cliente_id'] ?? null, 'Cliente'),
                ['rotulo' => 'Produto', 'valor' => ($id = $filtros['produto_id'] ?? null) ? (Produto::find($id)?->nome ?? 'Todos') : 'Todos'],
            ],
            colunas: [
                new Coluna('produto', 'Produto', 'texto', 34),
                new Coluna('unidade', 'Unid.', 'texto', 8),
                new Coluna('vendas', 'Vendas', 'inteiro', 9),
                new Coluna('quantidade', 'Quantidade', 'quilos', 13),
                new Coluna('preco', 'Preço médio', 'preco', 13),
                new Coluna('total', 'Total vendido', 'moeda', 15),
                new Coluna('participacao', 'Participação', 'percentual', 12),
            ],
            linhas: $linhas,
            totais: [
                'produto' => 'Total ('.count($linhas).' produtos)',
                'total' => round($geral, 2),
                'participacao' => $geral > 0 ? 1.0 : 0.0,
            ],
            resumo: [
                ['rotulo' => 'Produtos vendidos', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Quantidade', 'valor' => $quilos, 'tipo' => 'quilos'],
                ['rotulo' => 'Total vendido', 'valor' => round($geral, 2), 'tipo' => 'moeda'],
            ],
        );
    }
}
