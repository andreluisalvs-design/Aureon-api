<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FechamentoLancamento extends Model
{
    use HasUuids;

    protected $table = 'fechamentos_lancamentos';

    protected $fillable = [
        'empresa_id', 'lancamento_id', 'periodo_inicio', 'periodo_fim',
        'quantidade_litros', 'preco_litro', 'valor_bruto', 'creditos', 'descontos',
    ];

    protected function casts(): array
    {
        return [
            'periodo_inicio' => 'date:Y-m-d',
            'periodo_fim' => 'date:Y-m-d',
            'quantidade_litros' => 'decimal:3',
            'preco_litro' => 'decimal:4',
            'valor_bruto' => 'decimal:2',
            'creditos' => 'decimal:2',
            'descontos' => 'decimal:2',
        ];
    }
}
