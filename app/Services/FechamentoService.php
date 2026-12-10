<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Fechamento;
use App\Models\Lancamento;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fechamento mensal de pagamento aos fornecedores.
 *
 * A competência é sempre o 1º dia do mês. O ciclo de recebimento vai do dia 26
 * do mês anterior até o dia 25 do mês da competência.
 */
class FechamentoService
{
    public const FUSO = 'America/Sao_Paulo';

    /** @return array{0: string, 1: string} [início, fim] no formato Y-m-d */
    public function periodo(CarbonImmutable $competencia): array
    {
        return [
            $competencia->subMonthNoOverflow()->addDays(25)->toDateString(),
            $competencia->addDays(24)->toDateString(),
        ];
    }

    /** Despesas de fornecedor que já podem ser abatidas no fechamento. */
    public function despesasElegiveis(Empresa $empresa, CarbonImmutable $competencia): Builder
    {
        [, $fim] = $this->periodo($competencia);

        return Despesa::query()
            ->join('categorias_despesas as c', function ($join) {
                $join->on('c.id', '=', 'despesas.categoria_id')
                    ->on('c.empresa_id', '=', 'despesas.empresa_id');
            })
            ->where('despesas.empresa_id', $empresa->id)
            ->whereNotNull('despesas.fornecedor_id')
            ->where('c.tipo', 'fornecedor')
            ->where('despesas.status', '<>', 'cancelado')
            ->where('despesas.data_competencia', '<=', $fim)
            ->where(function ($query) use ($fim) {
                $query
                    ->where(function ($q) use ($fim) {
                        $q->where('c.regra_abatimento', 'quando_pago')
                            ->where('despesas.status', 'pago')
                            ->where('despesas.data_pagamento', '<=', $fim);
                    })
                    ->orWhere(function ($q) use ($fim) {
                        $q->where('c.regra_abatimento', 'confirmacao_manual')
                            ->where('despesas.abatimento_confirmado', true)
                            ->whereNotNull('despesas.abatimento_confirmado_em')
                            ->whereRaw(
                                '(despesas.abatimento_confirmado_em AT TIME ZONE ?)::date <= ?',
                                [self::FUSO, $fim],
                            );
                    });
            })
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('fechamentos_despesas as fd')
                    ->whereColumn('fd.despesa_id', 'despesas.id');
            });
    }

    /** Lançamentos do ciclo que ainda não entraram em nenhum fechamento. */
    public function lancamentosDisponiveis(Empresa $empresa, CarbonImmutable $competencia): Builder
    {
        [$inicio, $fim] = $this->periodo($competencia);

        return Lancamento::query()
            ->where('lancamentos.empresa_id', $empresa->id)
            ->where('lancamentos.periodo_inicio', '>=', $inicio)
            ->where('lancamentos.periodo_fim', '<=', $fim)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('fechamentos_lancamentos as fl')
                    ->whereColumn('fl.lancamento_id', 'lancamentos.id');
            });
    }

    /** Prévia do fechamento, uma linha por fornecedor com recebimentos no ciclo. */
    public function previa(Empresa $empresa, CarbonImmutable $competencia): Collection
    {
        $recebimentos = $this->lancamentosDisponiveis($empresa, $competencia)
            ->toBase()
            ->selectRaw('
                lancamentos.fornecedor_id,
                COUNT(lancamentos.id) AS quantidade_lancamentos,
                SUM(lancamentos.quantidade_litros) AS total_litros,
                SUM(ROUND(lancamentos.quantidade_litros * lancamentos.preco_litro, 2)) AS valor_bruto,
                SUM(lancamentos.creditos) AS total_creditos,
                SUM(lancamentos.descontos) AS descontos_lancamentos
            ')
            ->groupBy('lancamentos.fornecedor_id');

        $abatimentos = $this->despesasElegiveis($empresa, $competencia)
            ->toBase()
            ->selectRaw('despesas.fornecedor_id, SUM(despesas.valor) AS descontos_despesas')
            ->groupBy('despesas.fornecedor_id');

        return DB::query()
            ->fromSub($recebimentos, 'r')
            ->join('fornecedores as f', function ($join) use ($empresa) {
                $join->on('f.id', '=', 'r.fornecedor_id')
                    ->where('f.empresa_id', '=', $empresa->id);
            })
            ->leftJoinSub($abatimentos, 'a', 'a.fornecedor_id', '=', 'r.fornecedor_id')
            ->selectRaw('
                f.id AS fornecedor_id,
                f.codigo,
                f.nome AS fornecedor_nome,
                r.quantidade_lancamentos,
                r.total_litros,
                r.valor_bruto,
                r.total_creditos,
                r.descontos_lancamentos,
                COALESCE(a.descontos_despesas, 0) AS descontos_despesas,
                r.descontos_lancamentos + COALESCE(a.descontos_despesas, 0) AS total_descontos,
                r.valor_bruto + r.total_creditos - r.descontos_lancamentos
                    - COALESCE(a.descontos_despesas, 0) AS valor_liquido
            ')
            ->orderBy('f.nome')
            ->get();
    }

    /**
     * Pendências que impedem o fechamento. Lista vazia = pode fechar.
     *
     * @return array<int, array{codigo: string, mensagem: string}>
     */
    public function validar(Empresa $empresa, CarbonImmutable $competencia): array
    {
        if (! $empresa->ativa) {
            return [$this->erro('EMPRESA_INVALIDA', 'Empresa inexistente ou inativa.')];
        }

        if ($competencia->day !== 1) {
            return [$this->erro('COMPETENCIA_INVALIDA', 'Informe o primeiro dia do mês.')];
        }

        [$inicio, $fim] = $this->periodo($competencia);

        $jaFechado = $empresa->fechamentos()
            ->where('competencia', $competencia->toDateString())
            ->where('status', 'fechado')
            ->exists();

        if ($jaFechado) {
            return [$this->erro('JA_FECHADO', 'Esta competência já foi fechada.')];
        }

        $erros = [];

        $foraDoCiclo = $empresa->lancamentos()
            ->where('periodo_inicio', '<=', $fim)
            ->where('periodo_fim', '>=', $inicio)
            ->where(fn ($q) => $q->where('periodo_inicio', '<', $inicio)->orWhere('periodo_fim', '>', $fim))
            ->exists();

        if ($foraDoCiclo) {
            $erros[] = $this->erro('PERIODO_INVALIDO', 'Existem recebimentos fora dos limites do ciclo.');
        }

        $previa = $this->previa($empresa, $competencia);

        if ($previa->isEmpty()) {
            $erros[] = $this->erro('SEM_RECEBIMENTOS', 'Não existem recebimentos disponíveis.');
        }

        foreach ($previa as $linha) {
            if ((float) $linha->valor_liquido < 0) {
                $erros[] = $this->erro('SALDO_NEGATIVO', 'Saldo negativo para o fornecedor: '.$linha->fornecedor_nome);
            }
        }

        return $erros;
    }

    /** Efetiva o fechamento, gravando a fotografia dos valores. */
    public function efetivar(Empresa $empresa, CarbonImmutable $competencia, User $usuario): Fechamento
    {
        return DB::transaction(function () use ($empresa, $competencia, $usuario) {
            // Bloqueia lançamentos e despesas da empresa até o fim da transação.
            $empresa->travar(exclusivo: true);

            $erros = $this->validar($empresa, $competencia);

            if ($erros !== []) {
                throw new RegraNegocioException(
                    implode('; ', array_column($erros, 'mensagem')),
                    $erros,
                );
            }

            [$inicio, $fim] = $this->periodo($competencia);

            if (CarbonImmutable::now(self::FUSO)->toDateString() <= $fim) {
                throw new RegraNegocioException('O período de recebimento ainda não terminou.');
            }

            $previa = $this->previa($empresa, $competencia);
            // O valor bruto é arredondado no banco, igual à prévia, para os totais baterem.
            $lancamentos = $this->lancamentosDisponiveis($empresa, $competencia)
                ->select('lancamentos.*')
                ->selectRaw('ROUND(lancamentos.quantidade_litros * lancamentos.preco_litro, 2) AS valor_bruto')
                ->get()
                ->groupBy('fornecedor_id');
            $despesas = $this->despesasElegiveis($empresa, $competencia)
                ->select('despesas.*', 'c.nome as categoria_nome')
                ->get()
                ->groupBy('fornecedor_id');

            /** @var Fechamento $fechamento */
            $fechamento = $empresa->fechamentos()->create([
                'competencia' => $competencia->toDateString(),
                'periodo_inicio' => $inicio,
                'periodo_fim' => $fim,
                'status' => 'fechado',
                'criado_por' => $usuario->id,
                'fechado_em' => now(),
                'fechado_por' => $usuario->id,
            ]);

            foreach ($previa as $linha) {
                $fornecedor = $fechamento->fornecedores()->create([
                    'empresa_id' => $empresa->id,
                    'fornecedor_id' => $linha->fornecedor_id,
                    'fornecedor_codigo' => $linha->codigo,
                    'fornecedor_nome' => $linha->fornecedor_nome,
                    'quantidade_lancamentos' => $linha->quantidade_lancamentos,
                    'quantidade_litros' => $linha->total_litros,
                    'valor_bruto' => $linha->valor_bruto,
                    'total_creditos' => $linha->total_creditos,
                    'descontos_lancamentos' => $linha->descontos_lancamentos,
                    'descontos_despesas' => $linha->descontos_despesas,
                ]);

                foreach ($lancamentos->get($linha->fornecedor_id, []) as $lancamento) {
                    $fornecedor->lancamentos()->create([
                        'empresa_id' => $empresa->id,
                        'lancamento_id' => $lancamento->id,
                        'periodo_inicio' => $lancamento->periodo_inicio,
                        'periodo_fim' => $lancamento->periodo_fim,
                        'quantidade_litros' => $lancamento->quantidade_litros,
                        'preco_litro' => $lancamento->preco_litro,
                        'valor_bruto' => $lancamento->valor_bruto,
                        'creditos' => $lancamento->creditos,
                        'descontos' => $lancamento->descontos,
                    ]);
                }

                foreach ($despesas->get($linha->fornecedor_id, []) as $despesa) {
                    $fornecedor->despesas()->create([
                        'empresa_id' => $empresa->id,
                        'despesa_id' => $despesa->id,
                        'descricao' => $despesa->descricao,
                        'categoria_nome' => $despesa->categoria_nome,
                        'data_competencia' => $despesa->data_competencia,
                        'valor' => $despesa->valor,
                    ]);
                }
            }

            return $fechamento->load('fornecedores');
        });
    }

    /** @return array{codigo: string, mensagem: string} */
    private function erro(string $codigo, string $mensagem): array
    {
        return ['codigo' => $codigo, 'mensagem' => $mensagem];
    }
}
