<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\ObjetosValor\Utilizadores\EnderecoEmail;
use App\ObjetosValor\Utilizadores\NomeUtilizador;
use App\Regras\Autenticacao\RequisitosPalavraPasse;
use App\Resultados\Utilizadores\PerfilAtualizado;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Gere a atualização dos dados gerais do perfil.
 *
 * A atualização da base de dados é transacional. O armazenamento da
 * fotografia é coordenado com a transação através de operações
 * compensatórias, uma vez que o sistema de ficheiros não participa nas
 * transações SQL.
 *
 * @since 2.0.0
 */
final class ServicoAtualizacaoPerfil
{
    /**
     * Número máximo de tentativas perante conflitos transitórios.
     *
     * @since 2.0.0
     */
    private const TENTATIVAS_TRANSACAO = 3;

    /**
     * Cria o serviço.
     *
     * @param  ServicoFotografiasUtilizador  $servicoFotografias  Serviço
     *                                                            responsável
     *                                                            pelas
     *                                                            fotografias.
     *
     * @since 2.0.0
     */
    public function __construct(
        private readonly ServicoFotografiasUtilizador $servicoFotografias,
    ) {}

    /**
     * Atualiza os dados gerais do perfil.
     *
     * A fotografia nova é guardada antes da transação para evitar manter um
     * bloqueio da base de dados durante uma operação de armazenamento.
     *
     * Quando a transação falha, a fotografia nova é eliminada. Quando a
     * transação termina com sucesso, a fotografia anterior é eliminada.
     *
     * @param  Utilizador  $utilizador  Utilizador autenticado.
     * @param  string  $nome  Novo nome.
     * @param  string  $email  Novo endereço de e-mail.
     * @param  UploadedFile|null  $fotografia  Nova fotografia opcional.
     * @param  bool|null  $disponivelParaNomeacao  Nova disponibilidade ou
     *                                             nulo para preservar o estado.
     * @return PerfilAtualizado Resultado da atualização.
     *
     * @throws DomainException Quando o endereço de e-mail já está em uso.
     * @throws InvalidArgumentException Quando o utilizador ou os dados não são
     *                                  válidos.
     * @throws ModelNotFoundException Quando o utilizador deixou de existir.
     * @throws Throwable Quando ocorre outro erro.
     *
     * @since 2.0.0
     */
    public function atualizar(
        Utilizador $utilizador,
        string $nome,
        string $email,
        ?UploadedFile $fotografia = null,
        ?bool $disponivelParaNomeacao = null,
        #[\SensitiveParameter] ?string $palavraPasseAtual = null,
    ): PerfilAtualizado {
        $identificadorUtilizador =
            $this->obterIdentificadorUtilizador(
                $utilizador,
            );

        $nomeUtilizador =
            NomeUtilizador::deTexto(
                $nome,
            );

        $enderecoEmail =
            EnderecoEmail::deTexto(
                $email,
            );

        $caminhoFotografiaNova =
            $fotografia instanceof UploadedFile
            ? $this->servicoFotografias->guardar(
                $fotografia,
            )
            : null;

        $caminhoFotografiaAnterior = null;

        try {
            $resultado = DB::transaction(
                function () use (
                    $identificadorUtilizador,
                    $nomeUtilizador,
                    $enderecoEmail,
                    $caminhoFotografiaNova,
                    &$caminhoFotografiaAnterior,
                    $disponivelParaNomeacao,
                    $palavraPasseAtual,
                ): PerfilAtualizado {
                    $utilizadorBloqueado =
                        Utilizador::query()
                            ->whereKey(
                                $identificadorUtilizador,
                            )
                            ->lockForUpdate()
                            ->firstOrFail();

                    $caminhoFotografiaAnterior =
                        $utilizadorBloqueado->fotografia;

                    $emailAlterado =
                        $this->emailFoiAlterado(
                            $utilizadorBloqueado,
                            $enderecoEmail,
                        );

                    if ($emailAlterado) {
                        if (
                            $palavraPasseAtual === null
                            || ! RequisitosPalavraPasse::compativelComBcrypt($palavraPasseAtual)
                            || ! Hash::check($palavraPasseAtual, $utilizadorBloqueado->password)
                        ) {
                            throw ValidationException::withMessages([
                                'palavra_passe_atual' => 'Confirma a palavra-passe atual para alterar o endereço de e-mail.',
                            ])->errorBag('perfil');
                        }

                        Password::broker()->deleteToken($utilizadorBloqueado);

                        $this->garantirEmailDisponivel(
                            $enderecoEmail,
                            $identificadorUtilizador,
                        );
                    }

                    $utilizadorBloqueado->nome =
                        $nomeUtilizador->valor();

                    $utilizadorBloqueado->email =
                        $enderecoEmail->valor();

                    if ($caminhoFotografiaNova !== null) {
                        $utilizadorBloqueado->fotografia =
                            $caminhoFotografiaNova;
                    }

                    if ($emailAlterado) {
                        $utilizadorBloqueado->email_verified_at =
                            null;
                    }

                    if ($disponivelParaNomeacao !== null) {
                        $utilizadorBloqueado->disponivel_para_nomeacao =
                            $disponivelParaNomeacao;
                    }

                    $utilizadorBloqueado->saveOrFail();

                    if ($emailAlterado) {
                        Password::broker()->deleteToken($utilizadorBloqueado);
                    }

                    return new PerfilAtualizado(
                        utilizador: $utilizadorBloqueado,
                        emailAlterado: $emailAlterado,
                    );
                },
                self::TENTATIVAS_TRANSACAO,
            );
        } catch (
            UniqueConstraintViolationException $excecao
        ) {
            $this->eliminarFotografiaNovaAposFalha(
                $caminhoFotografiaNova,
                $excecao,
            );

            if (
                $this->emailPertenceAOutroUtilizador(
                    $enderecoEmail,
                    $identificadorUtilizador,
                )
            ) {
                throw new DomainException(
                    'O endereço de e-mail já está associado a outro utilizador.',
                    previous: $excecao,
                );
            }

            /*
             * A restrição violada não corresponde ao endereço de e-mail.
             * Preserva-se a exceção original para não esconder o erro real.
             */
            throw $excecao;
        } catch (Throwable $excecao) {
            $this->eliminarFotografiaNovaAposFalha(
                $caminhoFotografiaNova,
                $excecao,
            );

            throw $excecao;
        }

        if (
            $caminhoFotografiaNova !== null
            && $caminhoFotografiaAnterior !== null
            && $caminhoFotografiaAnterior
            !== $caminhoFotografiaNova
        ) {
            $this->eliminarFotografiaAnterior(
                $caminhoFotografiaAnterior,
            );
        }

        return $resultado;
    }

    /**
     * Remove a fotografia do perfil sem alterar os outros dados do utilizador.
     *
     * A remoção do caminho na base de dados ocorre dentro de uma transação,
     * com bloqueio do registo. O ficheiro anterior só é eliminado depois
     * do commit, seguindo a mesma política de compensação da substituição.
     * Pedidos repetidos sem fotografia não produzem alterações.
     *
     * @param  Utilizador  $utilizador  Utilizador autenticado.
     *
     * @throws InvalidArgumentException Quando o utilizador não está persistido.
     * @throws ModelNotFoundException Quando o utilizador deixou de existir.
     * @throws Throwable Quando a atualização falha.
     *
     * @since 2.0.0
     */
    public function removerFotografia(Utilizador $utilizador): void
    {
        $identificadorUtilizador = $this->obterIdentificadorUtilizador(
            $utilizador,
        );

        $caminhoAnterior = DB::transaction(
            static function () use ($identificadorUtilizador): ?string {
                $utilizadorBloqueado = Utilizador::query()
                    ->whereKey($identificadorUtilizador)
                    ->lockForUpdate()
                    ->firstOrFail();

                $caminho = $utilizadorBloqueado->fotografia;

                if ($caminho !== null) {
                    $utilizadorBloqueado->fotografia = null;
                    $utilizadorBloqueado->saveOrFail();
                }

                return $caminho;
            },
            self::TENTATIVAS_TRANSACAO,
        );

        if ($caminhoAnterior !== null) {
            $this->eliminarFotografiaAnterior(
                $caminhoAnterior,
            );
        }
    }

    /**
     * Obtém o identificador de um utilizador persistido.
     *
     * @param  Utilizador  $utilizador  Utilizador recebido.
     * @return int Identificador do utilizador.
     *
     * @throws InvalidArgumentException Quando o utilizador não está
     *                                  persistido.
     *
     * @since 2.0.0
     */
    private function obterIdentificadorUtilizador(
        Utilizador $utilizador,
    ): int {
        if (! $utilizador->exists) {
            throw new InvalidArgumentException(
                'O utilizador deve estar persistido para atualizar o perfil.',
            );
        }

        $identificador = $utilizador->getKey();

        if (
            is_int($identificador)
            && $identificador > 0
        ) {
            return $identificador;
        }

        if (! is_string($identificador)) {
            throw new InvalidArgumentException(
                'O utilizador deve possuir um identificador válido.',
            );
        }

        $identificadorNormalizado = trim(
            $identificador,
        );

        if (
            $identificadorNormalizado === ''
            || ! ctype_digit(
                $identificadorNormalizado,
            )
            || (int) $identificadorNormalizado < 1
        ) {
            throw new InvalidArgumentException(
                'O utilizador deve possuir um identificador válido.',
            );
        }

        return (int) $identificadorNormalizado;
    }

    /**
     * Determina se o endereço de e-mail foi alterado.
     *
     * @param  Utilizador  $utilizador  Utilizador bloqueado.
     * @param  EnderecoEmail  $novoEmail  Novo endereço normalizado.
     * @return bool Verdadeiro quando o endereço foi alterado.
     *
     * @since 2.0.0
     */
    private function emailFoiAlterado(
        Utilizador $utilizador,
        EnderecoEmail $novoEmail,
    ): bool {
        $emailAtual = $utilizador->email;

        if (
            ! is_string($emailAtual)
            || trim($emailAtual) === ''
        ) {
            return true;
        }

        return ! EnderecoEmail::deTexto(
            $emailAtual,
        )->igualA(
            $novoEmail,
        );
    }

    /**
     * Confirma que o endereço não pertence a outro utilizador.
     *
     * Esta validação melhora a mensagem apresentada, mas a restrição única da
     * base de dados continua a ser a proteção definitiva contra concorrência.
     *
     * @param  EnderecoEmail  $email  Endereço pretendido.
     * @param  int  $identificadorUtilizador  Utilizador atualmente editado.
     *
     * @throws DomainException Quando o endereço já está em utilização.
     *
     * @since 2.0.0
     */
    private function garantirEmailDisponivel(
        EnderecoEmail $email,
        int $identificadorUtilizador,
    ): void {
        if (
            ! $this->emailPertenceAOutroUtilizador(
                $email,
                $identificadorUtilizador,
            )
        ) {
            return;
        }

        throw new DomainException(
            'O endereço de e-mail já está associado a outro utilizador.',
        );
    }

    /**
     * Determina se o endereço pertence a outro utilizador.
     *
     * @param  EnderecoEmail  $email  Endereço pesquisado.
     * @param  int  $identificadorUtilizador  Utilizador atualmente editado.
     * @return bool Verdadeiro quando existe outro utilizador com o endereço.
     *
     * @since 2.0.0
     */
    private function emailPertenceAOutroUtilizador(
        EnderecoEmail $email,
        int $identificadorUtilizador,
    ): bool {
        return Utilizador::query()
            ->where(
                'email',
                $email->valor(),
            )
            ->whereKeyNot(
                $identificadorUtilizador,
            )
            ->exists();
    }

    /**
     * Elimina a fotografia nova quando a atualização falha.
     *
     * A exceção original nunca é substituída por uma eventual falha da
     * operação compensatória.
     *
     * @param  string|null  $caminho  Caminho da fotografia nova.
     * @param  Throwable  $excecaoOriginal  Erro que provocou a compensação.
     *
     * @since 2.0.0
     */
    private function eliminarFotografiaNovaAposFalha(
        ?string $caminho,
        Throwable $excecaoOriginal,
    ): void {
        if ($caminho === null) {
            return;
        }

        try {
            $this
                ->servicoFotografias
                ->eliminar(
                    $caminho,
                );
        } catch (Throwable $excecaoLimpeza) {
            Log::error(
                'Ocorreu um erro ao eliminar a fotografia nova após uma falha na atualização do perfil.',
                [
                    'caminho' => $caminho,

                    'excecao_original' => $excecaoOriginal::class,

                    'excecao_limpeza' => $excecaoLimpeza::class,
                ],
            );
        }
    }

    /**
     * Elimina a fotografia anterior depois da atualização.
     *
     * Uma falha nesta limpeza é registada, mas não invalida a atualização já
     * confirmada na base de dados.
     *
     * @param  string  $caminho  Caminho da fotografia anterior.
     *
     * @since 2.0.0
     */
    private function eliminarFotografiaAnterior(
        string $caminho,
    ): void {
        try {
            $this
                ->servicoFotografias
                ->eliminar(
                    $caminho,
                );
        } catch (Throwable $excecao) {
            Log::warning(
                'Ocorreu um erro ao eliminar a fotografia anterior do utilizador.',
                [
                    'caminho' => $caminho,

                    'excecao' => $excecao::class,
                ],
            );
        }
    }
}
