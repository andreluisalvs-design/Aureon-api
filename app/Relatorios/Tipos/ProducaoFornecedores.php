<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;

/** Litros e valores por fornecedor no período (lançamentos que tocam o intervalo). */
class ProducaoFornecedores extends Relatorio
{
    public function chave(): string
    {
        return 'producao-fornecedores';
    }

    public function titulo(): string
    {
        return 'Produção por produtor';
    }

    public function descricao(): string
    {
        return 'Litros entregues, preço médio e valores (bruto, créditos, descontos e líquido) de cada produtor no período.';
    }

    public function grupo(): string
    {
        return 'Produção';
    }

    public function filtros(Empresa $empresa): array
    {
        return [
            ...$this->filtrosPeriodo(),
            $this->campoProdutor(),
            $this->campoCentro(),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            ...$this->regrasPeriodo(),
            'fornecedor_id' => $this->regraFornecedor($empresa),
            'centro_custo_id' => $this->regraCentro($empresa),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $linhas = DB::table('lancamentos as l')
            ->join('fornecedores as f', 'f.id', '=', 'l.fornecedor_id')
            ->leftJoin('pagamentos_lancamentos as p', 'p.lancamento_id', '=', 'l.id')
            ->where('l.empresa_id', $empresa->id)
            ->where('l.periodo_inicio', '<=', $filtros['fim'])
            ->where('l.periodo_fim', '>=', $filtros['inicio'])
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('f.id', $id))
            ->tap(fn ($q) => $this->aplicarCentro($q, 'l.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->groupBy('f.id', 'f.codigo', 'f.nome')
            ->orderBy('f.codigo')
            ->get([
                'f.codigo', 'f.nome',
                DB::raw('COUNT(*) AS lancamentos'),
                DB::raw('SUM(l.total_litros) AS litros'),
                DB::raw('SUM(l.valor_bruto) AS bruto'),
                DB::raw('SUM(l.creditos) AS creditos'),
                DB::raw('SUM(l.total_descontos) AS descontos'),
                DB::raw('COALESCE(SUM(p.valor), 0) AS pago'),
                DB::raw('SUM(CASE WHEN p.id IS NULL THEN l.valor_bruto + l.creditos - l.total_descontos ELSE 0 END) AS aberto'),
            ])
            ->map(function ($l) {
                $litros = (float) $l->litros;
                $bruto = (float) $l->bruto;
                $liquido = round($bruto + (float) $l->creditos - (float) $l->descontos, 2);

                return [
                    'codigo' => $l->codigo,
                    'fornecedor' => $l->nome,
                    'lancamentos' => (int) $l->lancamentos,
                    'litros' => $litros,
                    'preco_medio' => $litros > 0 ? round($bruto / $litros, 4) : 0,
                    'bruto' => $bruto,
                    'creditos' => (float) $l->creditos,
                    'descontos' => (float) $l->descontos,
                    'liquido' => $liquido,
                    'pago' => round((float) $l->pago, 2),
                    'aberto' => round((float) $l->aberto, 2),
                ];
            })
            ->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 3);
        $litros = $soma('litros');

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros),
                $this->filtroFornecedor($empresa, $filtros['fornecedor_id'] ?? null),
                $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null),
            ],
            colunas: [
                new Coluna('codigo', 'Cód.', 'texto', 8),
                new Coluna('fornecedor', 'Produtor', 'texto', 26),
                new Coluna('lancamentos', 'Lanç.', 'inteiro', 8),
                new Coluna('litros', 'Litros', 'litros', 14),
                new Coluna('preco_medio', 'Preço médio', 'preco', 13),
                new Coluna('bruto', 'Bruto', 'moeda', 15),
                new Coluna('creditos', 'Créditos', 'moeda', 13),
                new Coluna('descontos', 'Descontos', 'moeda', 13),
                new Coluna('liquido', 'Líquido', 'moeda', 14),
                new Coluna('pago', 'Pago', 'moeda', 14),
                new Coluna('aberto', 'Em aberto', 'moeda', 14),
            ],
            linhas: $linhas,
            totais: [
                'codigo' => 'Total',
                'lancamentos' => (int) $soma('lancamentos'),
                'litros' => $litros,
                'preco_medio' => $litros > 0 ? round($soma('bruto') / $litros, 4) : 0,
                'bruto' => round($soma('bruto'), 2),
                'creditos' => round($soma('creditos'), 2),
                'descontos' => round($soma('descontos'), 2),
                'liquido' => round($soma('liquido'), 2),
                'pago' => round($soma('pago'), 2),
                'aberto' => round($soma('aberto'), 2),
            ],
            resumo: [
                ['rotulo' => 'Produtores', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Litros', 'valor' => $litros, 'tipo' => 'litros'],
                ['rotulo' => 'Preço médio', 'valor' => $litros > 0 ? round($soma('bruto') / $litros, 4) : 0, 'tipo' => 'preco'],
                ['rotulo' => 'Líquido', 'valor' => round($soma('liquido'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Em aberto', 'valor' => round($soma('aberto'), 2), 'tipo' => 'moeda'],
            ],
            paisagem: true,
            observacao: 'Considera os lançamentos cujo período toca o intervalo informado. "Pago" é o valor pago aos produtores, já descontados os abatimentos; "Em aberto" é o líquido dos lançamentos sem pagamento.',
        );
    }
}
