<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Chat\ConversaFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Representa uma conversa coletiva ou privada.
 *
 * @property int $id
 * @property TipoConversa $tipo
 * @property string $chave
 * @property string|null $nome
 * @property int|null $utilizador_inferior_id
 * @property int|null $utilizador_superior_id
 * @property int $ultima_versao
 * @property CarbonImmutable|null $ultima_atividade_em
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Utilizador|null $utilizadorInferior
 * @property-read Utilizador|null $utilizadorSuperior
 * @property-read Collection<int, ParticipanteConversa> $participantes
 * @property-read Collection<int, Mensagem> $mensagens
 */
class Conversa extends Model
{
    /** @use HasFactory<ConversaFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'conversas';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'nome' => null,
        'utilizador_inferior_id' => null,
        'utilizador_superior_id' => null,
        'ultima_versao' => 0,
        'ultima_atividade_em' => null,
    ];

    /** @var list<string> */
    protected $hidden = [
        'chave',
        'utilizador_inferior_id',
        'utilizador_superior_id',
        'utilizadorInferior',
        'utilizadorSuperior',
        'participantes',
        'mensagens',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoConversa::class,
            'utilizador_inferior_id' => 'integer',
            'utilizador_superior_id' => 'integer',
            'ultima_versao' => 'integer',
            'ultima_atividade_em' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): ConversaFactory
    {
        return ConversaFactory::new();
    }

    public function eColetiva(): bool
    {
        return $this->tipo === TipoConversa::Coletiva;
    }

    public function ePrivada(): bool
    {
        return $this->tipo === TipoConversa::Privada;
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function utilizadorInferior(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_inferior_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function utilizadorSuperior(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_superior_id');
    }

    /** @return HasMany<ParticipanteConversa, $this> */
    public function participantes(): HasMany
    {
        return $this->hasMany(ParticipanteConversa::class, 'conversa_id');
    }

    /** @return HasMany<Mensagem, $this> */
    public function mensagens(): HasMany
    {
        return $this->hasMany(Mensagem::class, 'conversa_id');
    }
}
