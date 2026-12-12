<?php

namespace App\Relatorios\Tipos;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\Fechamento;
use App\Relatorios\Coluna;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use App\Services\FechamentoService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Fotografia de um fechamento efetivado: o que cada fornecedor recebeu na competência. */
class FechamentoMensal extends Relatorio
{
    private const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function chave(): string
    {
        return 'fechamento-mensal';
    }

    public function titulo(): string
    {
        return 'Fechamento mensal';
    }

    public function descricao(): string
    {
        return 'Valores de cada produtor em um fechamento efetivado: litros, bruto, créditos, descontos, abatimentos e líquido pago.';
    }

    public function grupo(): string
    {
        return 'Fechamento';
    }

    public function permissao(): ?Permissao
    {
        return Permissao::ConsultarFechamentos;
    }

    public function filtros(Empresa $empresa): array
    {
        $competencias = $this->fechados($empresa)->pluck('competencia');

        return [
            [
                'chave' => 'competencia',
                'rotulo' => 'Competência',
                'tipo' => 'select',
                'obrigatorio' => true,
                'opcoes' => $competencias->map(fn ($c) => ['valor' => $c->toDateString(), 'rotulo' => $this->mes($c->toDateString())])->values()->all(),
                'padrao' => $competencias->first()?->toDateString(),
            ],
            $this->campoProdutor(),
        ];
    }

    public function regras(Empresa $empresa): array
    {
        return [
            'competencia' => [
                'required', 'date_format:Y-m-d',
                Rule::exists('fechamentos', 'competencia')->where('empresa_id', $empresa->id)->where('status', 'fechado'),
            ],
            'fornecedor_id' => $this->regraFornecedor($empresa),
        ];
    }

    public function gerar(Empresa $empresa, array $filtros): Resultado
    {
        $fechamento = $this->fechados($empresa)->firstWhere(fn (Fechamento $f) => $f->competencia->toDateString() === $filtros['competencia']);

        // Quanto já foi pago a cada produtor pelos lançamentos deste fechamento.
        $pagos = DB::table('fechamentos_fornecedores as ff')
            ->join('fechamentos_lancamentos as fl', 'fl.fechamento_fornecedor_id', '=', 'ff.id')
            ->join('pagamentos_lancamentos as p', 'p.lancamento_id', '=', 'fl.lancamento_id')
            ->where('ff.fechamento_id', $fechamento->id)
            ->groupBy('ff.fornecedor_id')
            ->selectRaw('ff.fornecedor_id, SUM(p.valor) AS pago')
            ->pluck('pago', 'fornecedor_id');

        $linhas = DB::table('fechamentos_fornecedores')
            ->where('fechamento_id', $fechamento->id)
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('fornecedor_id', $id))
            ->orderBy('fornecedor_codigo')
            ->get()
            ->map(fn ($f) => [
                'pago' => $pago = round((float) ($pagos[$f->fornecedor_id] ?? 0), 2),
                'saldo' => round((float) $f->valor_liquido - $pago, 2),
                'codigo' => $f->fornecedor_codigo,
                'fornecedor' => $f->fornecedor_nome,
                'lancamentos' => (int) $f->quantidade_lancamentos,
                'litros' => (float) $f->quantidade_litros,
                'bruto' => (float) $f->valor_bruto,
                'creditos' => (float) $f->total_creditos,
                'descontos' => (float) $f->descontos_lancamentos,
                'abatimentos' => (float) $f->descontos_despesas,
                'liquido' => (float) $f->valor_liquido,
            ])
            ->all();

        $soma = fn (string $c) => round(array_sum(array_column($linhas, $c)), 3);

        return new Resultado(
            titulo: $this->titulo().' - '.$this->mes($filtros['competencia']),
            empresa: $empresa->nome,
            filtros: [
                ['rotulo' => 'Competência', 'valor' => $this->mes($filtros['competencia'])],
                ['rotulo' => 'Ciclo', 'valor' => $this->data($fechamento->periodo_inicio->toDateString()).' a '.$this->data($fechamento->periodo_fim->toDateString())],
                ['rotulo' => 'Fechado em', 'valor' => $fechamento->fechado_em?->setTimezone(FechamentoService::FUSO)->format('d/m/Y H:i') ?? '—'],
                $this->filtroFornecedor($empresa, $filtros['fornecedor_id'] ?? null),
            ],
            colunas: [
                new Coluna('codigo', 'Cód.', 'texto', 8),
                new Coluna('fornecedor', 'Produtor', 'texto', 24),
                new Coluna('lancamentos', 'Lanç.', 'inteiro', 8),
                new Coluna('litros', 'Litros', 'litros', 13),
                new Coluna('bruto', 'Bruto', 'moeda', 14),
                new Coluna('creditos', 'Créditos', 'moeda', 13),
                new Coluna('descontos', 'Descontos', 'moeda', 13),
                new Coluna('abatimentos', 'Abatimentos', 'moeda', 13),
                new Coluna('liquido', 'Líquido', 'moeda', 14),
                new Coluna('pago', 'Pago', 'moeda', 14),
                new Coluna('saldo', 'Saldo a pagar', 'moeda', 14),
            ],
            linhas: $linhas,
            totais: [
                'codigo' => 'Total',
                'lancamentos' => (int) $soma('lancamentos'),
                'litros' => $soma('litros'),
                'bruto' => round($soma('bruto'), 2),
                'creditos' => round($soma('creditos'), 2),
                'descontos' => round($soma('descontos'), 2),
                'abatimentos' => round($soma('abatimentos'), 2),
                'liquido' => round($soma('liquido'), 2),
                'pago' => round($soma('pago'), 2),
                'saldo' => round($soma('saldo'), 2),
            ],
            resumo: [
                ['rotulo' => 'Produtores', 'valor' => count($linhas), 'tipo' => 'inteiro'],
                ['rotulo' => 'Litros', 'valor' => $soma('litros'), 'tipo' => 'litros'],
                ['rotulo' => 'Abatimentos', 'valor' => round($soma('abatimentos'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Líquido', 'valor' => round($soma('liquido'), 2), 'tipo' => 'moeda'],
                ['rotulo' => 'Saldo a pagar', 'valor' => round($soma('saldo'), 2), 'tipo' => 'moeda'],
            ],
            paisagem: true,
        );
    }

    /** @return Collection<int, Fechamento> */
    private function fechados(Empresa $empresa)
    {
        return $empresa->fechamentos()->where('status', 'fechado')->orderByDesc('competencia')->get();
    }

    private function mes(string $competencia): string
    {
        [$ano, $mes] = explode('-', $competencia);

        return self::MESES[(int) $mes - 1].'/'.$ano;
    }
}
