<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lancamento extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'lancamentos';

    protected $fillable = [
        'fornecedor_id', 'periodo_inicio', 'periodo_fim', 'quantidade_litros',
        'preco_litro', 'creditos', 'descontos', 'observacoes', 'centro_custo_id',
        'litros_excesso', 'preco_excesso', 'litros_acido', 'preco_acido',
        'funrural', 'frete', 'frete_por_litro', 'fornecimentos',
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
            'litros_excesso' => 'decimal:3',
            'preco_excesso' => 'decimal:4',
            'litros_acido' => 'decimal:3',
            'preco_acido' => 'decimal:4',
            'funrural' => 'decimal:2',
            'frete' => 'decimal:2',
            'frete_por_litro' => 'decimal:4',
            'fornecimentos' => 'decimal:2',
            // Calculadas pelo banco (ver migração do demonstrativo).
            'total_litros' => 'decimal:3',
            'valor_bruto' => 'decimal:2',
            'total_descontos' => 'decimal:2',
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

    public function pagamento(): HasOne
    {
        return $this->hasOne(PagamentoLancamento::class);
    }

    /** Líquido a receber: leite entregue + outros créditos − descontos. */
    public function liquido(): float
    {
        return round((float) $this->valor_bruto + (float) $this->creditos - (float) $this->total_descontos, 2);
    }

    public function centroCusto(): BelongsTo
    {
        return $this->belongsTo(CentroCusto::class, 'centro_custo_id');
    }

    /** Cheque emitido no pagamento ao produtor. */
    public function cheque(): HasOne
    {
        return $this->hasOne(Cheque::class);
    }
}
