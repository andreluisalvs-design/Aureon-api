<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\TipoPessoaRequest;
use App\Models\Empresa;
use App\Models\TipoPessoa;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Tipos do cadastro de pessoas. Leitura: quem acessa a empresa; alterações: administrador. */
class TipoPessoaController extends Controller
{
    /** Com "pessoas": quantos cadastros usam cada tipo. */
    public function index(Empresa $empresa): JsonResponse
    {
        return response()->json($this->comQuantidade($empresa)->get());
    }

    public function store(TipoPessoaRequest $request, Empresa $empresa): JsonResponse
    {
        $tipo = DB::transaction(fn () => $empresa->tiposPessoa()->create([
            ...$request->validated(),
            'chave' => TipoPessoa::chaveLivre($empresa, $request->validated('nome')),
            'sistema' => false,
        ]));

        return response()->json($this->comQuantidade($empresa)->findOrFail($tipo->id), 201);
    }

    public function update(TipoPessoaRequest $request, Empresa $empresa, string $tipo): JsonResponse
    {
        $modelo = $empresa->tiposPessoa()->findOrFail($tipo);
        $modelo->fill($request->validated());

        if ($modelo->sistema && ! $modelo->ativo) {
            throw new RegraNegocioException('O tipo "'.$modelo->getOriginal('nome').'" é usado pelos lançamentos de leite e não pode ser inativado.');
        }

        $modelo->save();

        return response()->json($this->comQuantidade($empresa)->findOrFail($modelo->id));
    }

    public function destroy(Empresa $empresa, string $tipo): JsonResponse
    {
        $modelo = $empresa->tiposPessoa()->findOrFail($tipo);

        if ($modelo->sistema) {
            throw new RegraNegocioException('O tipo "'.$modelo->nome.'" é usado pelos lançamentos de leite e não pode ser excluído.');
        }

        $pessoas = $modelo->quantidadePessoas();
        if ($pessoas > 0) {
            throw new RegraNegocioException(
                $pessoas === 1
                    ? 'Há 1 pessoa cadastrada com este tipo. Mude o tipo dela ou inative o tipo.'
                    : "Há {$pessoas} pessoas cadastradas com este tipo. Mude o tipo delas ou inative o tipo."
            );
        }

        $modelo->delete();

        return response()->json(null, 204);
    }

    private function comQuantidade(Empresa $empresa)
    {
        return $empresa->tiposPessoa()->select('tipos_pessoa.*')->selectSub(
            fn ($q) => $q->from('fornecedores as f')->selectRaw('count(*)')
                ->whereColumn('f.empresa_id', 'tipos_pessoa.empresa_id')
                ->whereColumn('f.tipo', 'tipos_pessoa.chave'),
            'pessoas',
        );
    }
}
