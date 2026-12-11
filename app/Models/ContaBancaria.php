<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContaBancaria extends Model
{
    use HasUuids;

    public const TIPOS = ['corrente', 'poupanca', 'pagamento', 'outra'];

    protected $table = 'contas_bancarias';

    protected $fillable = [
        'empresa_banco_id', 'identificacao', 'agencia', 'numero', 'digito',
        'tipo', 'titular', 'cpf_cnpj', 'observacoes', 'ativo',
    ];

    protected $hidden = ['agencia', 'numero', 'digito', 'titular', 'cpf_cnpj', 'observacoes'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function empresaBanco(): BelongsTo
    {
        return $this->belongsTo(EmpresaBanco::class);
    }

    public function centrosCustos(): HasMany
    {
        return $this->hasMany(CentroCusto::class);
    }
}
