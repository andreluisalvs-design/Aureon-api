<?php

namespace Database\Seeders;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Empresa e usuário de teste para apresentações. Cria só esses dois registros
 * (sem apagar nada); os cadastros e movimentos entram depois pela própria API,
 * como um usuário faria, para passar por todas as validações.
 *
 * A senha vem de APRESENTACAO_SENHA no .env (fora do controle de versão).
 *
 *   php artisan db:seed --class=ApresentacaoSeeder
 */
class ApresentacaoSeeder extends Seeder
{
    public const EMPRESA = 'Laticínio Demonstração';

    /** CNPJ fictício, válido só no formato. */
    public const CNPJ = '11222333000181';

    /** Login do usuário de teste (administrador apenas desta empresa). */
    public const EMAIL = 'apresentacao@laticinio-demonstracao.test';

    public function run(): void
    {
        $senha = env('APRESENTACAO_SENHA');
        if (! is_string($senha) || strlen($senha) < 12) {
            throw new RuntimeException('Defina APRESENTACAO_SENHA no .env (mínimo de 12 caracteres).');
        }

        $empresa = Empresa::firstOrCreate(
            ['cnpj' => self::CNPJ],
            ['nome' => self::EMPRESA, 'razao_social' => 'Laticínio Demonstração Ltda', 'ativa' => true],
        );

        $usuario = User::firstOrCreate(
            ['email' => self::EMAIL],
            ['name' => 'Usuário de Apresentação', 'password' => $senha, 'master' => false, 'ativo' => true],
        );

        $empresa->usuarios()->syncWithoutDetaching([$usuario->id => ['perfil' => 'administrador']]);
    }
}
