<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FechamentoFornecedor extends Model
{
    use HasUuids;

    protected $table = 'fechamentos_fornecedores';

    protected $fillable = [
        'empresa_id', 'fornecedor_id', 'fornecedor_codigo', 'fornecedor_nome',
        'quantidade_lancamentos', 'quantidade_litros', 'valor_bruto', 'total_creditos',
        'descontos_lancamentos', 'descontos_despesas', 'observacoes',
    ];

    protected function casts(): array
    {
        return [
            'quantidade_lancamentos' => 'integer',
            'quantidade_litros' => 'decimal:3',
            'valor_bruto' => 'decimal:2',
            'total_creditos' => 'decimal:2',
            'descontos_lancamentos' => 'decimal:2',
            'descontos_despesas' => 'decimal:2',
            'total_descontos' => 'decimal:2',
            'valor_liquido' => 'decimal:2',
        ];
    }

    public function fechamento(): BelongsTo
    {
        return $this->belongsTo(Fechamento::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(FechamentoLancamento::class);
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(FechamentoDespesa::class);
    }
}
