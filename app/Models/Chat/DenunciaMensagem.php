<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\Chat\MotivoDenunciaMensagem;
use App\Models\Autenticacao\Utilizador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Chat\DenunciaMensagemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa uma denúncia e os dados preservados para moderação.
 *
 * @property int $id
 * @property int $mensagem_id
 * @property int $denunciante_id
 * @property MotivoDenunciaMensagem $motivo
 * @property string|null $detalhes
 * @property string $conteudo_denunciado
 * @property int $versao_mensagem
 * @property EstadoDenunciaMensagem $estado
 * @property int|null $moderador_id
 * @property CarbonImmutable|null $decidida_em
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Mensagem|null $mensagem
 * @property-read Utilizador|null $denunciante
 * @property-read Utilizador|null $moderador
 */
class DenunciaMensagem extends Model
{
    /** @use HasFactory<DenunciaMensagemFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'denuncias_mensagens';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'detalhes' => null,
        'estado' => 'pendente',
        'moderador_id' => null,
        'decidida_em' => null,
    ];

    /** @var list<string> */
    protected $hidden = [
        'detalhes',
        'conteudo_denunciado',
        'mensagem',
        'denunciante',
        'moderador',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mensagem_id' => 'integer',
            'denunciante_id' => 'integer',
            'motivo' => MotivoDenunciaMensagem::class,
            'versao_mensagem' => 'integer',
            'estado' => EstadoDenunciaMensagem::class,
            'moderador_id' => 'integer',
            'decidida_em' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): DenunciaMensagemFactory
    {
        return DenunciaMensagemFactory::new();
    }

    public function estaPendente(): bool
    {
        return $this->estado->estaPendente();
    }

    /** @return BelongsTo<Mensagem, $this> */
    public function mensagem(): BelongsTo
    {
        return $this->belongsTo(Mensagem::class, 'mensagem_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function denunciante(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'denunciante_id');
    }

    /** @return BelongsTo<Utilizador, $this> */
    public function moderador(): BelongsTo
    {
        return $this->belongsTo(Utilizador::class, 'moderador_id');
    }
}
