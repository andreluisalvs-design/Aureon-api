<?php

namespace App\Services;

use App\Enums\Permissao;
use App\Exceptions\RegraNegocioException;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ClassificacaoCentroCusto
{
    public function validar(Empresa $empresa, User $usuario, Despesa|Lancamento $registro): void
    {
        if (! $registro->isDirty('centro_custo_id')) {
            return;
        }

        Gate::forUser($usuario)->authorize('executar', [$empresa, Permissao::VisualizarCentrosCustos]);

        if ($registro instanceof Despesa && $registro->exists
            && ($registro->centro_custo_bloqueado || $registro->getOriginal('status') !== 'pendente')) {
            throw new RegraNegocioException('Somente despesas pendentes e sem pagamento anterior podem mudar de centro de custos.');
        }

        if ($registro->centro_custo_id !== null
            && ! $empresa->centrosCustos()->whereKey($registro->centro_custo_id)->where('ativo', true)->exists()) {
            throw new RegraNegocioException('Selecione um centro de custos ativo desta empresa.');
        }
    }
}
