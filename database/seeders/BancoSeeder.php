<?php

namespace Database\Seeders;

use App\Models\Banco;
use Illuminate\Database\Seeder;

/** Catálogo global de instituições financeiras (códigos de compensação). */
class BancoSeeder extends Seeder
{
    public const BANCOS = [
        '001' => 'Banco do Brasil',
        '004' => 'Banco do Nordeste',
        '033' => 'Santander',
        '041' => 'Banrisul',
        '070' => 'BRB - Banco de Brasília',
        '077' => 'Banco Inter',
        '104' => 'Caixa Econômica Federal',
        '208' => 'BTG Pactual',
        '237' => 'Bradesco',
        '260' => 'Nu Pagamentos (Nubank)',
        '336' => 'Banco C6',
        '341' => 'Itaú Unibanco',
        '422' => 'Banco Safra',
        '748' => 'Sicredi',
        '756' => 'Sicoob',
    ];

    public function run(): void
    {
        foreach (self::BANCOS as $codigo => $nome) {
            Banco::updateOrCreate(['codigo' => $codigo], ['nome' => $nome, 'ativo' => true]);
        }
    }
}
