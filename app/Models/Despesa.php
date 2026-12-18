<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Despesa extends Model
{
    use HasFactory, HasUuids;

    public const STATUS = ['pendente', 'pago', 'cancelado'];

    protected $table = 'despesas';

    protected $fillable = [
        'categoria_id', 'fornecedor_id', 'forma_pagamento_id', 'descricao',
        'beneficiario', 'data_competencia', 'data_vencimento', 'data_pagamento',
        'valor', 'status', 'observacoes', 'centro_custo_id', 'pessoa_id',
    ];

    /** Identifica o usuário (às vezes o master): não sai na API. */
    protected $hidden = ['abatimento_confirmado_por', 'centro_custo_id', 'centro_custo_bloqueado'];

    protected function casts(): array
    {
        return [
            'data_competencia' => 'date:Y-m-d',
            'data_vencimento' => 'date:Y-m-d',
            'data_pagamento' => 'date:Y-m-d',
            'valor' => 'decimal:2',
            'abatimento_confirmado' => 'boolean',
            'centro_custo_bloqueado' => 'boolean',
            'abatimento_confirmado_em' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaDespesa::class, 'categoria_id');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** Pessoa favorecida (qualquer tipo de cadastro), independente do abatimento. */
    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'pessoa_id');
    }

    public function centroCusto(): BelongsTo
    {
        return $this->belongsTo(CentroCusto::class, 'centro_custo_id');
    }

    public function formaPagamento(): BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class);
    }

    public function fechamento(): HasOne
    {
        return $this->hasOne(FechamentoDespesa::class);
    }

    /** Cheque emitido para pagar esta despesa. */
    public function cheque(): HasOne
    {
        return $this->hasOne(Cheque::class);
    }
}
