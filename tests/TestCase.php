<?php

namespace Tests;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Cria um usuário vinculado à empresa e autentica como ele. Para operador e
     * consulta, as permissões informadas (além das que o perfil já tem) são
     * concedidas ao perfil na empresa.
     *
     * @param  list<Permissao>  $permissoes
     */
    protected function logarNaEmpresa(Empresa $empresa, string $perfil = 'administrador', array $permissoes = []): User
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario, ['perfil' => $perfil]);

        if ($permissoes !== []) {
            $atuais = array_map(Permissao::from(...), $empresa->permissoesDoPerfil($perfil));
            $empresa->definirPermissoes($perfil, [...$atuais, ...$permissoes]);
        }

        Sanctum::actingAs($usuario);

        return $usuario;
    }

    protected function logarComoMaster(): User
    {
        $usuario = User::factory()->master()->create();
        Sanctum::actingAs($usuario);

        return $usuario;
    }
}
