<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fornecedor extends Model
{
    use HasFactory, HasUuids;

    /** Tipos do cadastro de pessoas. Só o produtor recebe lançamentos de leite. */
    public const TIPOS = ['produtor', 'fornecedor', 'cliente', 'funcionario', 'transportador', 'outro'];

    public const PRODUTOR = 'produtor';

    /** Nome de cada tipo, para telas e relatórios. */
    public const NOMES_TIPOS = [
        'produtor' => 'Produtor de leite',
        'fornecedor' => 'Fornecedor',
        'cliente' => 'Cliente',
        'funcionario' => 'Funcionário',
        'transportador' => 'Transportador',
        'outro' => 'Outro',
    ];

    protected $table = 'fornecedores';

    protected $fillable = [
        'tipo', 'codigo', 'nome', 'linha', 'telefone', 'preco_litro',
        'dados_bancarios', 'ativo', 'observacoes',
    ];

    protected $hidden = ['dados_bancarios'];

    /** Mesmo padrão do banco, para a resposta de criação já trazer o tipo. */
    protected $attributes = ['tipo' => self::PRODUTOR];

    protected function casts(): array
    {
        return [
            'preco_litro' => 'decimal:4',
            'ativo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    /** Despesas a abater no pagamento deste produtor. */
    public function despesasAbatidas(): HasMany
    {
        return $this->hasMany(Despesa::class, 'fornecedor_id');
    }
}
