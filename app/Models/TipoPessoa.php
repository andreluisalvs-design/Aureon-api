<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Tipo do cadastro de pessoas, próprio de cada empresa.
 * A "chave" não muda (é o que fica gravado na pessoa); o nome pode mudar.
 * O tipo do sistema (produtor) não pode ser inativado nem excluído.
 */
class TipoPessoa extends Model
{
    use HasUuids;

    /** Tipos com que toda empresa começa: [chave, nome, sistema]. */
    public const PADROES = [
        ['produtor', 'Produtor de leite', true],
        ['fornecedor', 'Fornecedor', false],
        ['cliente', 'Cliente', false],
        ['funcionario', 'Funcionário', false],
        ['transportador', 'Transportador', false],
        ['outro', 'Outro', false],
    ];

    protected $table = 'tipos_pessoa';

    protected $fillable = ['chave', 'nome', 'sistema', 'ativo', 'ordem'];

    protected $attributes = ['sistema' => false, 'ativo' => true, 'ordem' => 100];

    protected function casts(): array
    {
        return [
            'sistema' => 'boolean',
            'ativo' => 'boolean',
            'ordem' => 'integer',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** Pessoas da mesma empresa com este tipo. */
    public function quantidadePessoas(): int
    {
        return Fornecedor::query()->where('empresa_id', $this->empresa_id)->where('tipo', $this->chave)->count();
    }

    /** Chave nova a partir do nome ("Técnico agrícola" → "tecnico_agricola"), sem repetir na empresa. */
    public static function chaveLivre(Empresa $empresa, string $nome): string
    {
        $base = Str::limit(Str::slug($nome, '_'), 34, '') ?: 'tipo';
        $chave = $base;

        for ($n = 2; $empresa->tiposPessoa()->where('chave', $chave)->exists(); $n++) {
            $chave = "{$base}_{$n}";
        }

        return $chave;
    }
}
