<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\Comum\Ligacao;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Persiste as informações comunitárias validadas do perfil de membro.
 *
 * A atualização é transacional e independente das operações de gestão
 * da conta, segurança e preferências privadas.
 *
 * @since 2.0.0
 */
final class ServicoAtualizacaoPerfilMembro
{
    private const TENTATIVAS_TRANSACAO = 3;

    /**
     * Atualiza exclusivamente as informações comunitárias do membro.
     *
     * @param  list<string>  $generos
     * @param  list<string>  $bandas
     * @param  list<array{titulo: string, url: string}>  $ligacoes
     */
    public function atualizar(
        Utilizador $utilizador,
        ?string $biografia,
        ?string $localidade,
        ?string $dataNascimento,
        array $generos,
        array $bandas,
        array $ligacoes,
    ): void {
        if (! $utilizador->exists || $utilizador->id < 1) {
            throw new InvalidArgumentException(
                'O utilizador deve estar persistido para atualizar o perfil.',
            );
        }

        $biografia = $this->normalizarBiografia($biografia);
        $localidade = $this->normalizarLocalidade($localidade);
        $nascimento = $dataNascimento === null
            ? null
            : CarbonImmutable::parse($dataNascimento)->startOfDay();

        $ligacoesPreparadas = $this->prepararLigacoes($ligacoes);

        DB::transaction(
            function () use (
                $utilizador,
                $biografia,
                $localidade,
                $nascimento,
                $generos,
                $bandas,
                $ligacoesPreparadas,
            ): void {
                $membro = Utilizador::query()
                    ->whereKey($utilizador->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $membro->temAcessoAtivo() || ! $membro->hasVerifiedEmail()) {
                    throw new AuthorizationException(
                        'Não tens autorização para atualizar o perfil de membro.',
                    );
                }

                $membro->biografia = $biografia;
                $membro->localidade = $localidade;
                $membro->data_nascimento = $nascimento;
                $membro->generos_preferidos = $generos;
                $membro->bandas_preferidas = $bandas;

                if ($membro->isDirty() && ! $membro->saveOrFail()) {
                    throw new RuntimeException(
                        'Não foi possível guardar as informações pessoais.',
                    );
                }

                $this->sincronizarLigacoes(
                    $membro,
                    $ligacoesPreparadas,
                );
            },
            self::TENTATIVAS_TRANSACAO,
        );
    }

    /**
     * Preserva os parágrafos e uniformiza as quebras de linha.
     */
    private function normalizarBiografia(?string $biografia): ?string
    {
        if ($biografia === null) {
            return null;
        }

        $texto = trim(str_replace(["\r\n", "\r"], "\n", $biografia));

        return $texto === '' ? null : $texto;
    }

    private function normalizarLocalidade(?string $localidade): ?string
    {
        if ($localidade === null) {
            return null;
        }

        $texto = Str::squish($localidade);

        return $texto === '' ? null : $texto;
    }

    /**
     * Reutiliza a normalização existente do modelo Ligacao e atribui
     * a ordem correspondente à edição do perfil.
     *
     * @param  list<array{titulo: string, url: string}>  $ligacoes
     * @return list<array{titulo: string, url: string, ordem: int}>
     */
    private function prepararLigacoes(array $ligacoes): array
    {
        $resultado = [];

        foreach ($ligacoes as $indice => $dados) {
            $ligacao = new Ligacao;

            $ligacao->titulo = $dados['titulo'];
            $ligacao->url = $dados['url'];

            $resultado[] = [
                'titulo' => $ligacao->titulo,
                'url' => $ligacao->url,
                'ordem' => $indice + 1,
            ];
        }

        return $resultado;
    }

    /**
     * Preserva as ligações existentes quando o conteúdo não mudou.
     *
     * @param  list<array{titulo: string, url: string, ordem: int}>  $ligacoes
     */
    private function sincronizarLigacoes(
        Utilizador $membro,
        array $ligacoes,
    ): void {
        $atuais = $membro->ligacoes()
            ->get(['titulo', 'url', 'ordem'])
            ->map(static fn (Ligacao $ligacao): array => [
                'titulo' => $ligacao->titulo,
                'url' => $ligacao->url,
                'ordem' => $ligacao->ordem,
            ])
            ->values()
            ->all();

        if ($atuais === $ligacoes) {
            return;
        }

        $membro->ligacoes()->delete();

        if ($ligacoes !== []) {
            $membro->ligacoes()->createMany($ligacoes);
        }
    }
}
