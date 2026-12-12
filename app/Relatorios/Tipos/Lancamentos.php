<?php

namespace App\Relatorios\Tipos;

use App\Models\Empresa;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use Illuminate\Support\Facades\DB;

/** Lista dos lançamentos de produção no período, um por linha. */
class Lancamentos extends Relatorio
{
    public function chave(): string
    {
        return 'lancamentos';
    }

    public function titulo(): string
    {
        return 'Lançamentos de produção';
    }

    public function descricao(): string
    {
        return 'Cada lançamento do período com litros, preço por litro, créditos, descontos e líquido.';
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
            ->leftJoin('centros_custos as cc', 'cc.id', '=', 'l.centro_custo_id')
            ->where('l.empresa_id', $empresa->id)
            ->where('l.periodo_inicio', '<=', $filtros['fim'])
            ->where('l.periodo_fim', '>=', $filtros['inicio'])
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('f.id', $id))
            ->tap(fn ($q) => $this->aplicarCentro($q, 'l.centro_custo_id', $filtros['centro_custo_id'] ?? null))
            ->orderBy('l.periodo_inicio')
            ->orderBy('f.codigo')
            ->get([
                'f.codigo', 'f.nome', 'cc.codigo as centro_codigo', 'cc.nome as centro_nome', 'l.periodo_inicio', 'l.periodo_fim', 'l.quantidade_litros',
                'l.preco_litro', 'l.creditos', 'l.descontos',
                DB::raw('ROUND(l.quantidade_litros * l.preco_litro, 2) AS bruto'),
            ])
            ->map(fn ($l) => [
                'periodo' => $this->data($l->periodo_inicio).' a '.$this->data($l->periodo_fim),
                'fornecedor' => "{$l->codigo} - {$l->nome}",
                'centro' => $this->nomeCentro($l->centro_codigo, $l->centro_nome),
                'litros' => (float) $l->quantidade_litros,
                'preco' => (float) $l->preco_litro,
                'bruto' => (float) $l->bruto,
                'creditos' => (float) $l->creditos,
                'descontos' => (float) $l->descontos,
                'liquido' => round((float) $l->bruto + (float) $l->creditos - (float) $l->descontos, 2),
            ])
            ->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 3);

        return new Resultado(
            titulo: $this->titulo(),
            empresa: $empresa->nome,
            filtros: [
                $this->filtroPeriodo($filtros),
                $this->filtroFornecedor($empresa, $filtros['fornecedor_id'] ?? null),
                $this->filtroCentro($empresa, $filtros['centro_custo_id'] ?? null),
            ],
            colunas: [
                new Coluna('periodo', 'Período', 'texto', 24),
                new Coluna('fornecedor', 'Produtor', 'texto', 28),
                new Coluna('centro', 'Centro de custos', 'texto', 20),
                new Coluna('litros', 'Litros', 'litros', 13),
                new Coluna('preco', 'Preço/litro', 'preco', 12),
                new Coluna('bruto', 'Bruto', 'moeda', 14),
                new Coluna('creditos', 'Créditos', 'moeda', 13),
                new Coluna('descontos', 'Descontos', 'moeda', 13),
                new Coluna('liquido', 'Líquido', 'moeda', 14),
            ],
            linhas: $linhas,
            totais: [
                'periodo' => 'Total ('.count($linhas).' lançamentos)',
                'litros' => $soma('litros'),
                'bruto' => round($soma('bruto'), 2),
                'creditos' => round($soma('creditos'), 2),
                'descontos' => round($soma('descontos'), 2),
                'liquido' => round($soma('liquido'), 2),
            ],
            resumo: [
                ['rotulo' => 'Lançamentos', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Litros', 'valor' => $soma('litros'), 'tipo' => 'litros'],
                ['rotulo' => 'Bruto', 'valor' => round($soma('bruto'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Líquido', 'valor' => round($soma('liquido'), 2), 'tipo' => 'moeda'],
            ],
            paisagem: true,
        );
    }
}
