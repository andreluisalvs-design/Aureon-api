<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Empresa;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LancamentoService
{
    public function __construct(private ClassificacaoCentroCusto $classificacao) {}

    /** Inclui ou altera um lançamento, respeitando as competências já fechadas. */
    public function salvar(Empresa $empresa, User $usuario, array $dados, ?Lancamento $lancamento = null): Lancamento
    {
        return DB::transaction(function () use ($empresa, $usuario, $dados, $lancamento) {
            $empresa->travar();

            if ($lancamento) {
                $lancamento = $empresa->lancamentos()->lockForUpdate()->findOrFail($lancamento->getKey());
            }

            if ($lancamento?->pagamento()->exists()) {
                throw new RegraNegocioException('Este lançamento já foi pago. Desfaça o pagamento antes de alterá-lo.');
            }

            if ($lancamento && $this->periodoFechado($empresa, $lancamento->periodo_inicio->toDateString(), $lancamento->periodo_fim->toDateString())) {
                throw new RegraNegocioException('Recebimento pertence a uma competência fechada.');
            }

            if ($this->periodoFechado($empresa, $dados['periodo_inicio'], $dados['periodo_fim'])) {
                throw new RegraNegocioException('Não é permitido lançar recebimentos em uma competência fechada.');
            }

            $lancamento ??= $empresa->lancamentos()->make();
            $lancamento->fill($dados);
            $this->calcularFrete($lancamento);
            $this->classificacao->validar($empresa, $usuario, $lancamento);
            $lancamento->save();

            return $lancamento->refresh();
        });
    }

    public function excluir(Empresa $empresa, Lancamento $lancamento): void
    {
        DB::transaction(function () use ($empresa, $lancamento) {
            $empresa->travar();

            if ($lancamento->pagamento()->exists()) {
                throw new RegraNegocioException('Este lançamento já foi pago. Desfaça o pagamento antes de excluí-lo.');
            }

            if ($this->periodoFechado($empresa, $lancamento->periodo_inicio->toDateString(), $lancamento->periodo_fim->toDateString())) {
                throw new RegraNegocioException('Recebimento pertence a uma competência fechada.');
            }

            $lancamento->delete();
        });
    }

    /**
     * Frete por litro: o valor do frete é calculado sobre todos os litros entregues
     * (cota consumo, excesso e ácido). Sem valor por litro, vale o frete informado.
     */
    private function calcularFrete(Lancamento $lancamento): void
    {
        if ($lancamento->frete_por_litro === null) {
            return;
        }

        $litros = (float) $lancamento->quantidade_litros
            + (float) $lancamento->litros_excesso
            + (float) $lancamento->litros_acido;

        $lancamento->frete = round($litros * (float) $lancamento->frete_por_litro, 2);
    }

    private function periodoFechado(Empresa $empresa, string $inicio, string $fim): bool
    {
        return $empresa->fechamentos()->fechadoNoPeriodo($inicio, $fim)->exists();
    }
}
