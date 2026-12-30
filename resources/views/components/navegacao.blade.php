{{--
    Apresenta a navegação principal da aplicação.

    A identificação do utilizador, as páginas ativas, a autorização para gerir
    utilizadores e convites e a quantidade de notificações por ler são
    preparadas pela classe App\View\Components\Navegacao.

    @since 1.0.0
--}}

<nav
    {{
        $attributes
            ->except([
                'aria-label',
            ])
            ->class([
                'navbar',
                'navbar-expand-md',
                'navbar-dark',
                'bg-dark',
                'border-bottom',
                'border-secondary',
                'shadow-sm',
            ])
    }}
    aria-label="Navegação principal"
>
    <div class="container">
        <a
            class="navbar-brand me-2 me-sm-3"
            href="{{ route('inicio') }}"
            aria-label="{{ $nomeAplicacao }} — página inicial"
        >
            <img
                src="{{ asset('images/logo.png') }}"
                alt=""
                height="60"
                aria-hidden="true"
                decoding="async"
            >
        </a>

        <ul
            class="navbar-nav flex-row d-md-none ms-auto align-items-center flex-shrink-0"
            aria-label="Acessos rápidos"
        >
            @if ($podeConsultarPerfil)
                <li class="nav-item me-2 me-sm-3">
                    <a
                        @class([
                            'nav-link text-white position-relative icone-notificacoes icone-chat',
                            'active' => request()->routeIs('chat.indice'),
                        ])
                        href="{{ route('chat.indice') }}"
                        data-chat-indicadores="{{ route('chat.indicadores') }}"
                        aria-label="Chat da comunidade"
                        title="Chat da comunidade"
                        @if (request()->routeIs('chat.indice'))
                            aria-current="page"
                        @endif
                    >
                        <i class="bi bi-chat-dots" aria-hidden="true"></i>
                        <span class="visually-hidden">Chat</span>
                    </a>
                </li>
            @endif

            <li class="nav-item me-2 me-sm-3">
                <x-icone-notificacoes
                    :quantidade="$numeroNotificacoesNaoLidas"
                />
            </li>
        </ul>

        <button
            class="navbar-toggler ms-sm-3 flex-shrink-0"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#conteudo-navegacao-principal"
            aria-controls="conteudo-navegacao-principal"
            aria-expanded="false"
            aria-label="Abrir ou fechar a navegação principal"
        >
            <span
                class="navbar-toggler-icon"
                aria-hidden="true"
            ></span>
        </button>

        <div
            id="conteudo-navegacao-principal"
            class="collapse navbar-collapse"
        >
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a
                        class="nav-link {{
                            $paginaInicialAtiva
                                ? 'active'
                                : ''
                        }}"
                        href="{{ route('inicio') }}"
                        @if ($paginaInicialAtiva)
                            aria-current="page"
                        @endif
                    >
                        Início
                    </a>
                </li>

                <li class="nav-item">
                    <a
                        @class([
                            'nav-link',
                            'active' => request()->routeIs(
                                'ouvir-mais-tarde.indice',
                                'musicas-favoritas.indice',
                            ),
                        ])
                        href="{{ route('ouvir-mais-tarde.indice') }}"
                        @if (request()->routeIs('ouvir-mais-tarde.indice'))
                            aria-current="page"
                        @elseif (request()->routeIs('musicas-favoritas.indice'))
                            aria-current="true"
                        @endif
                    >
                        Área pessoal
                    </a>
                </li>

                @if ($podeConsultarPerfil)
                    <li class="nav-item">
                        <a
                            @class([
                                'nav-link',
                                'active' => request()->routeIs('membros.indice'),
                            ])
                            href="{{ route('membros.indice') }}"
                            @if (request()->routeIs('membros.indice'))
                                aria-current="page"
                            @endif
                        >
                            Membros
                        </a>
                    </li>
                @endif

                @if ($podeGerirUtilizadores)
                    <li class="nav-item">
                        <a
                            class="nav-link {{
                                $paginaUtilizadoresAtiva
                                    ? 'active'
                                    : ''
                            }}"
                            href="{{ route('utilizadores.indice') }}"
                            @if ($paginaUtilizadoresAtiva)
                                aria-current="page"
                            @endif
                        >
                            Utilizadores
                        </a>
                    </li>
                @endif

                @if ($podeGerirConvites)
                    <li class="nav-item">
                        <a
                            class="nav-link {{
                                $paginaConvitesAtiva
                                    ? 'active'
                                    : ''
                            }}"
                            href="{{ route('convites.indice') }}"
                            @if ($paginaConvitesAtiva)
                                aria-current="page"
                            @endif
                        >
                            Convites
                        </a>
                    </li>
                @endif

                @if ($podeGerirUtilizadores)
                    <li class="nav-item">
                        <a
                            class="nav-link {{ request()->routeIs('moderacao.*') ? 'active' : '' }}"
                            href="{{ route('moderacao.denuncias-comentarios.painel') }}"
                            @if (request()->routeIs('moderacao.*'))
                                aria-current="page"
                            @endif
                        >
                            Moderação
                        </a>
                    </li>
                @endif

                <li
                    class="nav-item d-md-none"
                    aria-hidden="true"
                >
                    <hr class="border-secondary">
                </li>

                @if ($podeConsultarPerfil)
                    <li class="nav-item d-md-none">
                        <a
                            @class([
                                'nav-link',
                                'active' => $paginaMeuPerfilAtiva,
                            ])
                            href="{{ route('utilizadores.perfil', $utilizadorAutenticado->id) }}"
                            @if ($paginaMeuPerfilAtiva)
                                aria-current="page"
                            @endif
                        >
                            O meu perfil
                        </a>
                    </li>
                @endif

                <li class="nav-item d-md-none">
                    <a
                        class="nav-link {{
                            $paginaPerfilAtiva
                                ? 'active'
                                : ''
                        }}"
                        href="{{ route('perfil.editar') }}"
                        @if ($paginaPerfilAtiva)
                            aria-current="page"
                        @endif
                    >
                        Editar perfil
                    </a>
                </li>

                <li class="nav-item d-md-none">
                    <button
                        class="nav-link w-100 border-0 bg-transparent text-start"
                        type="button"
                        data-terminar-sessao
                    >
                        Sair
                    </button>
                </li>
            </ul>

            <ul
                class="navbar-nav ms-auto d-none d-md-flex align-items-center"
                aria-label="Conta do utilizador"
            >
                @if ($podeConsultarPerfil)
                    <li class="nav-item me-3">
                        <a
                            @class([
                                'nav-link text-white position-relative icone-notificacoes icone-chat',
                                'active' => request()->routeIs('chat.indice'),
                            ])
                            href="{{ route('chat.indice') }}"
                            data-chat-indicadores="{{ route('chat.indicadores') }}"
                            aria-label="Chat da comunidade"
                            title="Chat da comunidade"
                            @if (request()->routeIs('chat.indice'))
                                aria-current="page"
                            @endif
                        >
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <span class="visually-hidden">Chat</span>
                        </a>
                    </li>
                @endif

                <li class="nav-item me-3">
                    <x-icone-notificacoes
                        :quantidade="$numeroNotificacoesNaoLidas"
                    />
                </li>

                <li class="nav-item dropdown">
                    <button
                        id="alternador-menu-utilizador"
                        class="nav-link dropdown-toggle p-0 border-0 bg-transparent"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="Menu do utilizador"
                    >
                        <span class="contentor-avatar-navegacao">
                            <x-avatar
                                :utilizador="$utilizadorAutenticado"
                                :tamanho="40"
                                descricao=""
                            />

                            <span
                                class="indicador-menu-utilizador position-absolute bg-dark rounded-circle"
                                aria-hidden="true"
                            >
                                <i class="bi bi-chevron-down"></i>
                            </span>
                        </span>
                    </button>

                    <ul
                        class="dropdown-menu dropdown-menu-end bg-dark border-secondary"
                        aria-labelledby="alternador-menu-utilizador"
                    >
                        @if ($podeConsultarPerfil)
                            <li>
                                <a
                                    @class([
                                        'dropdown-item text-white',
                                        'active' => $paginaMeuPerfilAtiva,
                                    ])
                                    href="{{ route('utilizadores.perfil', $utilizadorAutenticado->id) }}"
                                    @if ($paginaMeuPerfilAtiva)
                                        aria-current="page"
                                    @endif
                                >
                                    O meu perfil
                                </a>
                            </li>
                        @endif

                        <li>
                            <a
                                class="dropdown-item text-white {{
                                    $paginaPerfilAtiva
                                        ? 'active'
                                        : ''
                                }}"
                                href="{{ route('perfil.editar') }}"
                                @if ($paginaPerfilAtiva)
                                    aria-current="page"
                                @endif
                            >
                                Editar perfil
                            </a>
                        </li>

                        <li>
                            <hr class="dropdown-divider border-secondary">
                        </li>

                        <li>
                            <button
                                class="dropdown-item text-white"
                                type="button"
                                data-terminar-sessao
                            >
                                Sair
                            </button>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
