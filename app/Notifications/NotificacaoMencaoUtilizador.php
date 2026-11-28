<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enumeracoes\IdentificadorPermissaoEmail;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;

/**
 * Notifica um membro mencionado num comentário ou numa descrição de secção.
 *
 * A fila guarda apenas identificadores e o nome do causador. O conteúdo da
 * publicação não é incluído na mensagem e a disponibilidade é revalidada
 * para ambos os canais antes da entrega.
 *
 * @since 2.0.0
 */
final class NotificacaoMencaoUtilizador extends NotificacaoAplicacao
{
    private readonly int $identificadorMencao;

    private readonly int $identificadorDestinatario;

    private readonly int $identificadorCausador;

    private readonly string $nomeCausador;

    private readonly int $identificadorMetalThursday;

    private readonly int $identificadorSujeito;

    private readonly string $dataPublicacao;

    private readonly bool $emComentario;

    /** Preserva a preferência de novas publicações quando substitui esse aviso. */
    private bool $substituiAvisoPublicacao = false;

    /** Estado determinado separadamente antes da entrega em cada canal. */
    private bool $entregarComoPublicacao = false;

    /** Aviso normal que esta menção substituiu na criação do comentário. */
    private ?NotificacaoInteracaoUtilizador $avisoInteracao = null;

    private bool $entregarComoInteracao = false;

    public function __construct(
        MencaoComentario|MencaoSeccao $mencao,
        Utilizador $causador,
        MetalThursday $metalThursday,
        bool $substituiAvisoPublicacao = false,
        ?NotificacaoInteracaoUtilizador $avisoInteracao = null,
    ) {
        if (! $mencao->exists || ! $causador->exists || ! $metalThursday->exists) {
            throw new InvalidArgumentException('A menção, o causador e a publicação têm de estar persistidos.');
        }

        if ($mencao->causador_id !== $causador->id) {
            throw new InvalidArgumentException('O causador não corresponde ao responsável persistido pela menção.');
        }

        $this->substituiAvisoPublicacao = $substituiAvisoPublicacao;
        $this->avisoInteracao = $avisoInteracao;
        $this->identificadorMencao = $mencao->id;
        $this->identificadorDestinatario = $mencao->utilizador_id;
        $this->identificadorCausador = $causador->id;
        $this->nomeCausador = $causador->nome;
        $this->identificadorMetalThursday = $metalThursday->id;
        $this->dataPublicacao = $metalThursday->data->format('Y-m-d');
        $this->emComentario = $mencao instanceof MencaoComentario;
        $this->identificadorSujeito = $mencao instanceof MencaoComentario
            ? $mencao->comentario_id
            : $mencao->seccao_metal_thursday_id;

        if (
            min($this->identificadorMencao, $this->identificadorDestinatario, $this->identificadorCausador, $this->identificadorMetalThursday, $this->identificadorSujeito) < 1
            || $this->identificadorDestinatario === $this->identificadorCausador
        ) {
            throw new InvalidArgumentException('Os identificadores da menção não são válidos.');
        }
    }

    /** @return array<int, string> */
    public function via(object $notificavel): array
    {
        if (! $notificavel instanceof Utilizador || ! $this->destinatarioElegivel($notificavel)) {
            return [];
        }

        return parent::via($notificavel);
    }

    public function shouldSend(object $notificavel, string $canal): bool
    {
        $this->entregarComoPublicacao = false;
        $this->entregarComoInteracao = false;

        if (! $notificavel instanceof Utilizador || ! $notificavel->exists || $notificavel->id !== $this->identificadorDestinatario) {
            return false;
        }

        $destinatario = Utilizador::query()->find($this->identificadorDestinatario);

        if (
            ! $destinatario instanceof Utilizador
            || ! $this->destinatarioElegivel($destinatario)
            || ! $this->publicacaoAindaDisponivel()
        ) {
            return false;
        }

        if (! $this->mencaoAindaDisponivel()) {
            if ($this->avisoInteracao !== null) {
                $this->entregarComoInteracao = true;

                return in_array($canal, ['database', 'mail'], true)
                    && $this->avisoInteracao->shouldSend($destinatario, $canal);
            }

            if (! $this->substituiAvisoPublicacao) {
                return false;
            }

            $this->entregarComoPublicacao = true;
        }

        return match ($canal) {
            'database' => true,
            'mail' => parent::shouldSend($destinatario, $canal),
            default => false,
        };
    }

    private function publicacaoAindaDisponivel(): bool
    {
        $consulta = MetalThursday::query()->publicadas()->whereKey($this->identificadorMetalThursday);

        if ($this->substituiAvisoPublicacao) {
            $consulta->where('data', $this->dataPublicacao);
        }

        return $consulta->exists();
    }

    private function destinatarioElegivel(Utilizador $utilizador): bool
    {
        return $utilizador->exists
            && $utilizador->id === $this->identificadorDestinatario
            && $utilizador->temAcessoAtivo()
            && $utilizador->email_verified_at !== null;
    }

    private function mencaoAindaDisponivel(): bool
    {
        if (! $this->emComentario) {
            return MencaoSeccao::query()
                ->whereKey($this->identificadorMencao)
                ->where('utilizador_id', $this->identificadorDestinatario)
                ->where('seccao_metal_thursday_id', $this->identificadorSujeito)
                ->whereNull('removida_em')
                ->exists()
                && $this->seccaoAindaDisponivel($this->identificadorSujeito);
        }

        if (! MencaoComentario::query()
            ->whereKey($this->identificadorMencao)
            ->where('utilizador_id', $this->identificadorDestinatario)
            ->where('comentario_id', $this->identificadorSujeito)
            ->whereNull('removida_em')
            ->exists()) {
            return false;
        }

        $comentario = Comentario::query()
            ->whereKey($this->identificadorSujeito)
            ->whereNull('conteudo_eliminado_em')
            ->first(['tipo_comentavel', 'comentavel_id']);

        if (! $comentario instanceof Comentario) {
            return false;
        }

        return match ($comentario->tipo_comentavel) {
            'metal_thursday' => $comentario->comentavel_id === $this->identificadorMetalThursday,
            'seccao_metal_thursday' => $this->seccaoAindaDisponivel($comentario->comentavel_id),
        };
    }

    private function seccaoAindaDisponivel(int $identificador): bool
    {
        return SeccaoMetalThursday::query()
            ->whereKey($identificador)
            ->where('metal_thursday_id', $this->identificadorMetalThursday)
            ->exists();
    }

    protected function deveEnviarPorEmail(Utilizador $utilizador): bool
    {
        return $this->destinatarioElegivel($utilizador)
            && (
                $utilizador->temPermissaoEmail(IdentificadorPermissaoEmail::TodasNotificacoes->value)
                || (! $this->entregarComoPublicacao
                    && $utilizador->temPermissaoEmail(IdentificadorPermissaoEmail::InteracoesNasMinhasPublicacoes->value))
                || ($this->substituiAvisoPublicacao
                    && $utilizador->temPermissaoEmail(IdentificadorPermissaoEmail::NovasPublicacoes->value))
            );
    }

    /** @return array{tipo: string, identificador_mencao?: int, identificador_causador?: int, identificador_metal_thursday?: int, tipo_sujeito?: string, identificador_sujeito?: int, acao?: string, titulo: string, mensagem: string, ligacao: string, icone: string, cor: string} */
    public function toArray(Utilizador $utilizador): array
    {
        if ($this->entregarComoInteracao && $this->avisoInteracao !== null) {
            return $this->avisoInteracao->toArray($utilizador);
        }

        if ($this->entregarComoPublicacao) {
            return [
                'tipo' => 'metal_thursday_criada',
                'identificador_metal_thursday' => $this->identificadorMetalThursday,
                'titulo' => 'Nova MetalThursday disponível',
                'mensagem' => $this->obterLinhaMensagem($utilizador),
                'ligacao' => $this->obterUrlAcao($utilizador),
                'icone' => 'bi-fire',
                'cor' => 'text-danger',
            ];
        }

        return [
            'tipo' => 'mencao_utilizador',
            'identificador_mencao' => $this->identificadorMencao,
            'identificador_causador' => $this->identificadorCausador,
            'titulo' => 'Nova menção',
            'mensagem' => $this->obterLinhaMensagem($utilizador),
            'ligacao' => $this->obterUrlAcao($utilizador),
            'icone' => 'bi-at',
            'cor' => 'text-info',
        ];
    }

    public function toMail(object $notificavel): MailMessage
    {
        if ($this->entregarComoInteracao && $this->avisoInteracao !== null) {
            return $this->avisoInteracao->toMail($notificavel);
        }

        return parent::toMail($notificavel);
    }

    protected function obterAssunto(Utilizador $utilizador): string
    {
        return $this->entregarComoPublicacao
            ? 'Nova MetalThursday disponível'
            : 'MetalThursday — Nova menção';
    }

    protected function obterLinhaMensagem(Utilizador $utilizador): string
    {
        if ($this->entregarComoPublicacao) {
            return 'Uma nova MetalThursday está disponível.';
        }

        return $this->emComentario
            ? "{$this->nomeCausador} mencionou-te num comentário."
            : "{$this->nomeCausador} mencionou-te numa secção de uma MetalThursday.";
    }

    protected function obterTextoAcao(Utilizador $utilizador): string
    {
        return $this->entregarComoPublicacao ? 'Ver MetalThursday' : 'Ver menção';
    }

    protected function obterUrlAcao(Utilizador $utilizador): string
    {
        $parametros = ['metalThursday' => $this->identificadorMetalThursday];

        if ($this->entregarComoPublicacao) {
            return route('metal-thursday.detalhes', $parametros);
        }

        if ($this->emComentario) {
            $parametros['comentario'] = $this->identificadorSujeito;

            return route('metal-thursday.detalhes', $parametros);
        }

        return route('metal-thursday.detalhes', $parametros).'#seccao-'.$this->identificadorSujeito;
    }
}
