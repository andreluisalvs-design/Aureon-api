<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\BancoRequest;
use App\Models\Banco;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Catálogo global de bancos: todos consultam, só o master altera. */
class BancoController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Banco::orderBy('nome')->get());
    }

    public function store(BancoRequest $request): JsonResponse
    {
        return response()->json(Banco::create($request->validated()), 201);
    }

    public function update(BancoRequest $request, string $banco): JsonResponse
    {
        $modelo = DB::transaction(function () use ($request, $banco) {
            $modelo = Banco::lockForUpdate()->findOrFail($banco);
            $modelo->fill($request->validated());

            if ($modelo->isDirty('ativo') && ! $modelo->ativo && $modelo->vinculos()->where('ativo', true)->exists()) {
                throw new RegraNegocioException('Este banco possui empresas com vínculo ativo.');
            }

            $modelo->save();

            return $modelo;
        });

        return response()->json($modelo);
    }
}
