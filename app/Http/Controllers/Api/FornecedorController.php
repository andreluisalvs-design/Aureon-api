<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FornecedorRequest;
use App\Http\Resources\FornecedorResource;
use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FornecedorController extends Controller
{
    /** Filtros opcionais: somente_ativos, busca, tipo (ex.: tipo=produtor) e natureza. */
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $request->validate([
            'tipo' => ['nullable', 'string', 'max:40'],
            'natureza' => ['nullable', Rule::in(Fornecedor::NATUREZAS)],
        ]);

        $fornecedores = $empresa->fornecedores()
            ->comNomeDoTipo()
            ->with('precosLitro')
            ->when($request->query('tipo'), fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($request->query('natureza'), fn ($q, $natureza) => $q->where('natureza', $natureza))
            ->when($request->boolean('somente_ativos'), fn ($q) => $q->where('ativo', true))
            ->when($request->query('busca'), function ($q, $busca) {
                $documento = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $busca));
                $q->where(fn ($q) => $q->whereLike('nome', "%{$busca}%")
                    ->orWhereLike('codigo', "%{$busca}%")
                    ->orWhereLike('razao_social', "%{$busca}%")
                    ->when($documento !== '', fn ($q) => $q->orWhereLike('documento', "%{$documento}%")));
            })
            ->orderBy('nome')
            ->get();

        return response()->json(FornecedorResource::collection($fornecedores)->resolve($request));
    }

    public function store(FornecedorRequest $request, Empresa $empresa): JsonResponse
    {
        $fornecedor = DB::transaction(function () use ($request, $empresa) {
            $fornecedor = $empresa->fornecedores()->create($request->cadastro());

            if ($fornecedor->tipo === Fornecedor::PRODUTOR) {
                $this->registrarPreco($request, $fornecedor);
            }

            return $fornecedor;
        });

        return response()->json((new FornecedorResource($this->recarregar($empresa, $fornecedor)))->resolve($request), 201);
    }

    public function show(Request $request, Empresa $empresa, string $fornecedor): JsonResponse
    {
        $modelo = $empresa->fornecedores()->comNomeDoTipo()->with('precosLitro')->findOrFail($fornecedor);

        return response()->json((new FornecedorResource($modelo))->resolve($request));
    }

    public function update(FornecedorRequest $request, Empresa $empresa, string $fornecedor): JsonResponse
    {
        $modelo = $empresa->fornecedores()->findOrFail($fornecedor);
        $precoAnterior = (float) $modelo->precoVigenteEm();
        $modelo->fill($request->cadastro());

        // Um produtor com lançamentos ou abatimentos não pode virar outro tipo:
        // esses vínculos só valem para produtor de leite.
        if ($modelo->isDirty('tipo') && $modelo->getOriginal('tipo') === Fornecedor::PRODUTOR
            && ($modelo->lancamentos()->exists() || $modelo->despesasAbatidas()->exists())) {
            throw new RegraNegocioException('Este produtor tem lançamentos ou despesas a abater e não pode mudar de tipo.');
        }

        DB::transaction(function () use ($request, $modelo, $precoAnterior) {
            $modelo->save();

            // Preço novo (ou com data de início informada) entra no histórico.
            $mudouPreco = abs((float) $modelo->preco_litro - $precoAnterior) >= 0.00005;
            if ($modelo->tipo === Fornecedor::PRODUTOR && ($mudouPreco || $request->filled('preco_vigente_desde'))) {
                $this->registrarPreco($request, $modelo);
            }
        });

        return response()->json((new FornecedorResource($this->recarregar($empresa, $modelo)))->resolve($request));
    }

    /** Remove um preço do histórico do produtor (sempre fica ao menos um). */
    public function excluirPreco(Request $request, Empresa $empresa, string $fornecedor, string $preco): JsonResponse
    {
        $modelo = $empresa->fornecedores()->findOrFail($fornecedor);
        $registro = $modelo->precosLitro()->findOrFail($preco);

        if ($modelo->precosLitro()->count() <= 1) {
            throw new RegraNegocioException('O produtor precisa ter ao menos um preço no histórico.');
        }

        DB::transaction(function () use ($registro, $modelo) {
            $registro->delete();
            $this->sincronizarPrecoAtual($modelo);
        });

        return response()->json((new FornecedorResource($this->recarregar($empresa, $modelo)))->resolve($request));
    }

    /** A pessoa como a lista devolve: com o nome do tipo e o histórico de preços. */
    private function recarregar(Empresa $empresa, Fornecedor $fornecedor): Fornecedor
    {
        return $empresa->fornecedores()->comNomeDoTipo()->with('precosLitro')->findOrFail($fornecedor->id);
    }

    /** Grava o preço do formulário valendo a partir da data informada (ou de hoje). */
    private function registrarPreco(FornecedorRequest $request, Fornecedor $fornecedor): void
    {
        $desde = $request->validated('preco_vigente_desde') ?? Carbon::now('America/Sao_Paulo')->toDateString();

        $fornecedor->precosLitro()->updateOrCreate(
            ['vigente_desde' => $desde],
            [
                'empresa_id' => $fornecedor->empresa_id,
                'preco_litro' => $request->validated('preco_litro'),
                'registrado_por' => $request->user()?->getKey(),
            ],
        );

        $this->sincronizarPrecoAtual($fornecedor);
    }

    /** O campo preco_litro do cadastro guarda o preço que vale hoje. */
    private function sincronizarPrecoAtual(Fornecedor $fornecedor): void
    {
        $fornecedor->unsetRelation('precosLitro');
        $fornecedor->forceFill(['preco_litro' => $fornecedor->precoVigenteEm()])->saveQuietly();
    }
}
