<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Chat\ParticipanteConversaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa o estado individual de um membro numa conversa.
 *
 * @property int $id
 * @property int $conversa_id
 * @property int $utilizador_id
 * @property int $ultima_sequencia_lida
 * @property bool $silenciada
 * @property CarbonImmutable|null $arquivada_em
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Conversa|null $conversa
 * @property-read Utilizador|null $utilizador
 */
class ParticipanteConversa extends Model
{
    /** @use HasFactory<ParticipanteConversaFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'participantes_conversas';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'ultima_sequencia_lida' => 0,
        'silenciada' => false,
        'arquivada_em' => null,
    ];

    /** @var list<string> */
    protected $hidden = [
        'conversa',
        'utilizador',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'conversa_id' => 'integer',
            'utilizador_id' => 'integer',
            'ultima_sequencia_lida' => 'integer',
            'silenciada' => 'boolean',
            'arquivada_em' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): ParticipanteConversaFactory
    {
        return ParticipanteConversaFactory::new();
    }

    public function estaArquivada(): bool
    {
        return $this->arquivada_em !== null;
    }

    /** @return BelongsTo<Conversa, $this> */
    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class, 'conversa_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_id');
    }
}
