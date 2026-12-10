<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permissao;
use App\Http\Controllers\Controller;
use App\Http\Requests\PermissoesPerfisRequest;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * O administrador da empresa define o que operador e consulta podem fazer.
 * Administrador e master não aparecem aqui: sempre têm todas as permissões.
 */
class PermissaoPerfilController extends Controller
{
    public function index(Empresa $empresa): JsonResponse
    {
        return response()->json($this->estado($empresa));
    }

    public function update(PermissoesPerfisRequest $request, Empresa $empresa): JsonResponse
    {
        DB::transaction(function () use ($request, $empresa) {
            foreach (Permissao::PERFIS_CONFIGURAVEIS as $perfil) {
                $empresa->definirPermissoes($perfil, $request->permissoesDo($perfil));
            }
        });

        return response()->json($this->estado($empresa));
    }

    /**
     * @return array{catalogo: list<array<string, mixed>>, perfis: array<string, list<string>>, usuarios: array<string, mixed>}
     */
    private function estado(Empresa $empresa): array
    {
        $usuarios = $empresa->usuarios()
            ->wherePivotIn('perfil', Permissao::PERFIS_CONFIGURAVEIS)
            ->wherePivot('ativo', true)
            ->where('users.master', false)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.email'])
            ->groupBy('pivot.perfil');

        return [
            'catalogo' => array_map(fn (Permissao $p) => [
                'chave' => $p->value,
                'nome' => $p->nome(),
                'descricao' => $p->descricao(),
                'grupo' => $p->grupo(),
                'exige' => $p->exige()?->value,
            ], Permissao::cases()),
            'perfis' => collect(Permissao::PERFIS_CONFIGURAVEIS)
                ->mapWithKeys(fn (string $perfil) => [$perfil => $empresa->permissoesDoPerfil($perfil)])
                ->all(),
            'usuarios' => collect(Permissao::PERFIS_CONFIGURAVEIS)
                ->mapWithKeys(fn (string $perfil) => [
                    $perfil => ($usuarios->get($perfil) ?? collect())
                        ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])
                        ->values(),
                ])
                ->all(),
        ];
    }
}
