<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Chat\MensagemFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Representa uma mensagem e o seu estado de sincronização.
 *
 * @property int $id
 * @property int $conversa_id
 * @property int $utilizador_id
 * @property string|null $conteudo
 * @property list<array{utilizador_id: int, inicio: int, comprimento: int}>|null $mencoes
 * @property int|null $mensagem_resposta_id
 * @property int $sequencia
 * @property int $versao
 * @property string $chave_submissao
 * @property string $assinatura_submissao
 * @property CarbonImmutable|null $editado_em
 * @property CarbonImmutable|null $conteudo_eliminado_em
 * @property int|null $eliminado_por_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Conversa|null $conversa
 * @property-read Utilizador|null $autor
 * @property-read Mensagem|null $mensagemRespondida
 * @property-read Collection<int, Mensagem> $respostas
 * @property-read Utilizador|null $responsavelEliminacao
 * @property-read Collection<int, DenunciaMensagem> $denuncias
 */
class Mensagem extends Model
{
    /** @use HasFactory<MensagemFactory> */
    use HasFactory;

    public const COMPRIMENTO_MAXIMO_CONTEUDO = 2000;

    /** @var string */
    protected $table = 'mensagens';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'conteudo' => null,
        'mensagem_resposta_id' => null,
        'editado_em' => null,
        'conteudo_eliminado_em' => null,
        'eliminado_por_id' => null,
    ];

    /** @var list<string> */
    protected $hidden = [
        'conteudo',
        'mencoes',
        'chave_submissao',
        'assinatura_submissao',
        'conversa',
        'autor',
        'mensagemRespondida',
        'respostas',
        'responsavelEliminacao',
        'denuncias',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'conversa_id' => 'integer',
            'mencoes' => 'array',
            'utilizador_id' => 'integer',
            'mensagem_resposta_id' => 'integer',
            'sequencia' => 'integer',
            'versao' => 'integer',
            'editado_em' => 'immutable_datetime',
            'conteudo_eliminado_em' => 'immutable_datetime',
            'eliminado_por_id' => 'integer',
        ];
    }

    protected static function newFactory(): MensagemFactory
    {
        return MensagemFactory::new();
    }

    public function temConteudoEliminado(): bool
    {
        return $this->conteudo_eliminado_em !== null;
    }

    public function foiEditada(): bool
    {
        return $this->editado_em !== null;
    }

    /** @return BelongsTo<Conversa, $this> */
    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class, 'conversa_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'utilizador_id');
    }

    /** @return BelongsTo<Mensagem, $this> */
    public function mensagemRespondida(): BelongsTo
    {
        return $this->belongsTo(Mensagem::class, 'mensagem_resposta_id');
    }

    /** @return HasMany<Mensagem, $this> */
    public function respostas(): HasMany
    {
        return $this->hasMany(Mensagem::class, 'mensagem_resposta_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function responsavelEliminacao(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'eliminado_por_id');
    }

    /** @return HasMany<DenunciaMensagem, $this> */
    public function denuncias(): HasMany
    {
        return $this->hasMany(DenunciaMensagem::class, 'mensagem_id');
    }
}
