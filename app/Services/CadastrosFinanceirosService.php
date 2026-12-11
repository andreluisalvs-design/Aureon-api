<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Banco;
use App\Models\CentroCusto;
use App\Models\ContaBancaria;
use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

class CadastrosFinanceirosService
{
    public function salvarConta(Empresa $empresa, array $dados, ?string $id = null): ContaBancaria
    {
        return DB::transaction(function () use ($empresa, $dados, $id) {
            $empresa->travar(exclusivo: true);
            $conta = $id === null ? $empresa->contasBancarias()->make() : $empresa->contasBancarias()->findOrFail($id);
            $conta->fill($dados);

            if ($conta->exists && $conta->isDirty(['empresa_banco_id', 'agencia', 'numero', 'digito'])) {
                throw new RegraNegocioException('O banco, a agência e o número da conta são imutáveis. Cadastre outra conta.');
            }

            if (! $conta->exists || ($conta->ativo && $conta->isDirty('ativo'))) {
                $vinculo = $empresa->bancos()->find($conta->empresa_banco_id);
                $banco = $vinculo ? Banco::lockForUpdate()->findOrFail($vinculo->banco_id) : null;
                if (! $vinculo?->ativo || ! $banco?->ativo) {
                    throw new RegraNegocioException('Selecione um banco ativo e habilitado nesta empresa.');
                }
            }

            if ($conta->exists && ! $conta->ativo && $conta->isDirty('ativo') && $conta->centrosCustos()->where('ativo', true)->exists()) {
                throw new RegraNegocioException('Inative os centros de custos vinculados antes de inativar a conta.');
            }

            $conta->save();

            return $conta->load('empresaBanco.banco');
        });
    }

    public function salvarCentro(Empresa $empresa, array $dados, ?string $id = null): CentroCusto
    {
        return DB::transaction(function () use ($empresa, $dados, $id) {
            $empresa->travar(exclusivo: true);
            $centro = $id === null ? $empresa->centrosCustos()->make() : $empresa->centrosCustos()->findOrFail($id);
            $centro->fill($dados);

            if ($centro->exists && $centro->isDirty('conta_bancaria_id')) {
                throw new RegraNegocioException('A conta bancária do centro de custos é imutável.');
            }

            if (! $centro->exists || ($centro->ativo && $centro->isDirty('ativo'))) {
                if (! $empresa->contasBancarias()->whereKey($centro->conta_bancaria_id)->where('ativo', true)->exists()) {
                    throw new RegraNegocioException('Selecione uma conta bancária ativa desta empresa.');
                }
            }

            $centro->save();

            return $centro->load('contaBancaria');
        });
    }
}
