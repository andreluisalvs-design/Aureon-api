<?php

namespace App\Policies;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\User;

/**
 * Regras de acesso por empresa. Master e administrador podem tudo; operador e
 * consulta têm as permissões que o administrador concedeu ao perfil na empresa.
 * Escrita só em empresa ativa.
 */
class EmpresaPolicy
{
    /** Ler os dados da empresa. O master enxerga inclusive empresas inativas. */
    public function acessar(User $usuario, Empresa $empresa): bool
    {
        return $usuario->ehMaster()
            || ($empresa->ativa && $usuario->vinculo($empresa) !== null);
    }

    /** Configurações da empresa e permissões dos perfis: administrador (ou master). */
    public function administrar(User $usuario, Empresa $empresa): bool
    {
        return $empresa->ativa && (
            $usuario->ehMaster()
            || $usuario->vinculo($empresa)?->perfil === 'administrador'
        );
    }

    /**
     * Executar uma ação do catálogo {@see Permissao}. O master mantém acesso
     * de leitura a fechamentos e cadastros financeiros em empresas inativas.
     */
    public function executar(User $usuario, Empresa $empresa, Permissao|string $permissao): bool
    {
        $permissao = $permissao instanceof Permissao ? $permissao : Permissao::from($permissao);

        if ($usuario->ehMaster() && in_array($permissao, [
            Permissao::ConsultarFechamentos,
            Permissao::VisualizarDadosBancariosFornecedores,
            Permissao::VisualizarContasBancarias,
            Permissao::VisualizarCentrosCustos,
        ], true)) {
            return true;
        }

        if ($this->administrar($usuario, $empresa)) {
            return true;
        }

        $perfil = $usuario->vinculo($empresa)?->perfil;

        return $empresa->ativa
            && in_array($perfil, Permissao::PERFIS_CONFIGURAVEIS, true)
            && in_array($permissao->value, $empresa->permissoesDoPerfil($perfil), true);
    }

    /** Ainda sem tela: fica com o administrador, como no sistema original. */
    public function reabrirFechamentos(User $usuario, Empresa $empresa): bool
    {
        return $this->administrar($usuario, $empresa);
    }

    /**
     * Permissões efetivas do usuário na empresa (para o front montar a tela).
     *
     * @return list<string>
     */
    public function permissoesDe(User $usuario, Empresa $empresa): array
    {
        return array_values(array_filter(
            Permissao::valores(),
            fn (string $p) => $this->executar($usuario, $empresa, $p),
        ));
    }
}
