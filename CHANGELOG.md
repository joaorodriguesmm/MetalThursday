# Registo de alterações

Todas as alterações relevantes deste projeto serão documentadas neste ficheiro.

O formato baseia-se em [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
e este projeto segue [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Por publicar]

### Adicionado

- Perfis comunitários, diretório de membros e informações pessoais.
- Preferências musicais e controlos de privacidade dos perfis.
- Histórico de publicações, estatísticas pessoais e músicas favoritas nos perfis.
- Envio automático de convites de registo por e-mail.
- Gestão administrativa de utilizadores, papéis, suspensões, sessões e convites.
- Reservas, nomeações, rascunhos, publicação temporal e lembretes de
  MetalThursday.
- Pesquisa textual no arquivo e múltiplas ligações por secção.
- Perfis e histórico contextual de artistas.
- Catálogo musical estruturado em lançamentos, com importação e edição a partir
  do Discogs.
- Validação contínua com GitHub Actions, análise estática com PHPStan e testes
  JavaScript/browser com Vitest e Playwright.
- Guia de deployment e operação em produção.

### Alterado

- Consolidação das músicas favoritas e dos conteúdos para ouvir mais tarde numa área pessoal.
- Uniformização visual e de acessibilidade dos formulários e componentes.
- Ligações para perfis de membros nas publicações, comentários e reações.
- Separação dos ambientes locais de desenvolvimento e testes automatizados.
- Reconstrução do esquema de dados e consolidação dos modelos, serviços,
  pedidos HTTP, políticas e notificações para a v2.
- Evolução do domínio musical de bandas para artistas, permitindo nomes
  repetidos e tornando origem geográfica e géneros opcionais.
- Reforço da robustez das integrações externas, incluindo limitação de pedidos,
  timeouts e controlo de concorrência.
- Alojamento local da fonte Metal Mania, removendo a dependência de Google
  Fonts.

### Corrigido

- Preservação indevida de alterações não guardadas após atualização da página de perfil.
- Colisões não determinísticas na ordem dos tipos de secção durante os testes.
- Recuperação da verificação de e-mail após expiração da ligação ou falha de
  envio, com reenvio limitado e sem revelar contas registadas.
- Enfileiramento atómico das notificações de publicação, permitindo repetir
  falhas parciais sem perder notificações nem duplicar trabalhos.
- Pré-visualização de fotografias locais sob a política de segurança de
  conteúdos e instalação dos catálogos de referência no primeiro deployment.
- Fluxos de autenticação, recuperação de palavra-passe, perfil e formulários.
- Comentários, gostos, audições, avaliações e restantes interações de
  MetalThursday.
- Criação, publicação, reservas, nomeações e formulários de MetalThursday.
- Apresentação e permissões de artistas, géneros e respetivas listagens.
- Compatibilidade das migrações e validações automatizadas com MariaDB.

## [1.0.0] - 2025-12-28

### Adicionado

- Primeira versão estável da aplicação web MetalThursday.
- Estrutura base do projeto em Laravel (backend, rotas e vistas Blade).
- Configuração inicial do frontend com Vite, JavaScript e SCSS.

[Por publicar]: https://github.com/joaorodriguesmm/MetalThursday/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/joaorodriguesmm/MetalThursday/releases/tag/v1.0.0
