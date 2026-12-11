<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lancamento extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'lancamentos';

    protected $fillable = [
        'fornecedor_id', 'periodo_inicio', 'periodo_fim', 'quantidade_litros',
        'preco_litro', 'creditos', 'descontos', 'observacoes', 'centro_custo_id',
    ];

    protected $hidden = ['centro_custo_id'];

    protected function casts(): array
    {
        return [
            'periodo_inicio' => 'date:Y-m-d',
            'periodo_fim' => 'date:Y-m-d',
            'quantidade_litros' => 'decimal:3',
            'preco_litro' => 'decimal:4',
            'creditos' => 'decimal:2',
            'descontos' => 'decimal:2',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function centroCusto(): BelongsTo
    {
        return $this->belongsTo(CentroCusto::class, 'centro_custo_id');
    }
}
