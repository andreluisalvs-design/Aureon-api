<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Models\Banco;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bancos habilitados na empresa, a partir do catálogo global. */
class EmpresaBancoController extends Controller
{
    public function index(Empresa $empresa): JsonResponse
    {
        $bancos = Banco::query()
            ->leftJoin('empresas_bancos as eb', function ($join) use ($empresa) {
                $join->on('eb.banco_id', '=', 'bancos.id')->where('eb.empresa_id', '=', $empresa->id);
            })
            ->orderBy('bancos.nome')
            ->get([
                'bancos.id as banco_id',
                'bancos.codigo',
                'bancos.nome',
                'bancos.ativo as banco_ativo',
                'eb.id as vinculo_id',
                DB::raw('COALESCE(eb.ativo, false) AS habilitado'),
            ]);

        return response()->json($bancos);
    }

    /** Habilita ou desabilita um banco do catálogo na empresa. */
    public function update(Request $request, Empresa $empresa, string $banco): JsonResponse
    {
        $dados = $request->validate(['ativo' => ['required', 'boolean']]);

        $vinculo = DB::transaction(function () use ($empresa, $banco, $dados) {
            $empresa->travar(exclusivo: true);
            $modelo = Banco::lockForUpdate()->findOrFail($banco);

            if ($dados['ativo'] && ! $modelo->ativo) {
                throw new RegraNegocioException('Não é permitido habilitar um banco globalmente inativo.');
            }

            $vinculo = $empresa->bancos()->firstOrNew(['banco_id' => $modelo->id]);
            if (! $dados['ativo'] && $vinculo->exists && $vinculo->contasBancarias()->where('ativo', true)->exists()) {
                throw new RegraNegocioException('Inative as contas bancárias antes de desabilitar o banco da empresa.');
            }

            $vinculo->fill(['ativo' => $dados['ativo']])->save();

            return $vinculo;
        });

        return response()->json($vinculo);
    }
}
