<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permissao;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\PainelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Painel da tela inicial. */
class PainelController extends Controller
{
    public function __construct(private readonly PainelService $painel) {}

    /** Painel da empresa. Os dados de fechamento só vêm para quem pode consultá-los. */
    public function show(Request $request, Empresa $empresa): JsonResponse
    {
        $dados = $request->validate(['ciclos' => ['sometimes', 'integer', Rule::in(PainelService::CICLOS)]]);

        return response()->json($this->painel->painel(
            $empresa,
            (int) ($dados['ciclos'] ?? 6),
            Gate::allows('executar', [$empresa, Permissao::ConsultarFechamentos]),
        ));
    }

    /** Comparativo das empresas ativas (somente master). */
    public function empresas(): JsonResponse
    {
        return response()->json($this->painel->empresas());
    }
}
