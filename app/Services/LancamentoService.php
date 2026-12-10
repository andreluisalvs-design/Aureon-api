<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Empresa;
use App\Models\Lancamento;
use Illuminate\Support\Facades\DB;

class LancamentoService
{
    /** Inclui ou altera um lançamento, respeitando as competências já fechadas. */
    public function salvar(Empresa $empresa, array $dados, ?Lancamento $lancamento = null): Lancamento
    {
        return DB::transaction(function () use ($empresa, $dados, $lancamento) {
            $empresa->travar();

            if ($lancamento && $this->periodoFechado($empresa, $lancamento->periodo_inicio->toDateString(), $lancamento->periodo_fim->toDateString())) {
                throw new RegraNegocioException('Recebimento pertence a uma competência fechada.');
            }

            if ($this->periodoFechado($empresa, $dados['periodo_inicio'], $dados['periodo_fim'])) {
                throw new RegraNegocioException('Não é permitido lançar recebimentos em uma competência fechada.');
            }

            $lancamento ??= $empresa->lancamentos()->make();
            $lancamento->fill($dados)->save();

            return $lancamento->refresh();
        });
    }

    public function excluir(Empresa $empresa, Lancamento $lancamento): void
    {
        DB::transaction(function () use ($empresa, $lancamento) {
            $empresa->travar();

            if ($this->periodoFechado($empresa, $lancamento->periodo_inicio->toDateString(), $lancamento->periodo_fim->toDateString())) {
                throw new RegraNegocioException('Recebimento pertence a uma competência fechada.');
            }

            $lancamento->delete();
        });
    }

    private function periodoFechado(Empresa $empresa, string $inicio, string $fim): bool
    {
        return $empresa->fechamentos()->fechadoNoPeriodo($inicio, $fim)->exists();
    }
}
