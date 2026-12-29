# Deployment em produção

Este documento descreve os requisitos operacionais do MetalThursday em
produção. Não assume um fornecedor de alojamento, servidor web ou gestor de
processos específico.

## Requisitos

O servidor de produção deve disponibilizar:

- PHP compatível com a versão indicada em `composer.json`;
- extensão PHP GD com suporte JPEG, PNG e WebP;
- extensão PHP EXIF;
- Composer;
- MariaDB;
- um servidor web cujo document root aponte para `public/`;
- HTTPS;
- um processo persistente para a fila Laravel;
- uma entrada de cron que execute o scheduler Laravel a cada minuto.

Node.js e npm são necessários no servidor apenas quando os assets são
compilados durante o próprio deployment. Se `public/build` for produzido por
CI ou noutro ambiente e distribuído como artefacto, essa compilação pode ser
feita antes da publicação.

As extensões GD e EXIF devem estar disponíveis no PHP utilizado pelo servidor
web e pelo executável de linha de comandos. As novas fotografias dos utilizadores
são processadas para remover metadados e limitar a dimensão máxima a 1024 píxeis,
preservando a proporção original.

## Variáveis de ambiente

O ficheiro `.env` de produção não deve ser versionado. Deve partir da estrutura
de `.env.example`, mas com valores próprios do ambiente.

Configuração mínima recomendada:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://dominio.example
APP_TIMEZONE=Europe/Lisbon

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PARTITIONED_COOKIE=false

CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
```

`APP_URL` deve corresponder ao endereço público efetivo da aplicação. O
MetalThursday utiliza hosts confiáveis do Laravel e gera ligações absolutas em
vários fluxos, incluindo notificações.

`APP_KEY` deve ser gerada e guardada de forma persistente no primeiro
deployment. Não deve ser regenerada em deployments normais, porque é utilizada
pela encriptação da aplicação e das sessões.

Devem ser configuradas credenciais reais para:

- MariaDB;
- servidor SMTP;
- `DISCOGS_TOKEN`;
- restantes integrações externas que sejam utilizadas no ambiente.

O mailer `registo` existente em `.env.example` destina-se ao desenvolvimento.
Para envio real de correio eletrónico deve ser utilizado o mailer `smtp` com
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
`MAIL_FROM_ADDRESS` e restantes opções necessárias ao fornecedor escolhido.

## Primeiro deployment

Depois de disponibilizar o código no servidor e criar o `.env` de produção:

```bash
composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

npm ci --strict-allow-scripts
npm run compilar

php artisan key:generate --force
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan optimize
```

`php artisan key:generate --force` deve ser executado apenas no primeiro
deployment, enquanto `APP_KEY` ainda não possuir um valor persistente. A chave
gerada deve ser preservada nos deployments seguintes.

A ligação `public/storage` é necessária para os ficheiros guardados no disco
`publico` e deve ser criada uma vez com `php artisan storage:link`.

Numa base de dados nova, `php artisan db:seed --force` instala os dados de
referência: origens geográficas, permissões de e-mail e tipos de secção.
O `DatabaseSeeder` não cria contas de utilizador. A conta inicial de
superadministrador deve ser provisionada de forma controlada antes de
disponibilizar o registo por convite. Se forem importados dados existentes,
confirmar a presença destes catálogos e da conta administrativa.

Os diretórios `storage/` e `bootstrap/cache/` têm de ser graváveis pelo
utilizador que executa a aplicação.

Se a compilação dos assets for efetuada fora do servidor, `public/build` deve
ser incluído no artefacto publicado e os comandos npm podem ser omitidos no
servidor.

## Fila

A aplicação utiliza a ligação `database` e a fila `principal`. As notificações
da aplicação implementam `ShouldQueue`, pelo que é necessário manter pelo menos
um worker ativo em produção.

As notificações de publicação e de interações são inseridas na fila dentro
da transação que guarda o respetivo estado. A ligação da fila `database`
tem de utilizar a mesma ligação MariaDB da aplicação; uma configuração
incompatível é rejeitada para preservar a atomicidade.

Comando base:

```bash
php artisan queue:work database --queue=principal --timeout=60 --tries=3
```

O worker deve ser supervisionado por um gestor de processos do sistema
operativo, com arranque automático e reinício em caso de falha.

O exemplo utiliza um limite de execução de 60 segundos e até três
tentativas por trabalho, salvo regras específicas do próprio trabalho.
O `retry_after` da ligação `database` deve ser superior ao `--timeout`;
com os valores predefinidos atuais, são 90 e 60 segundos, respetivamente.
O gestor de processos deve reiniciar o worker quando este terminar.

Depois de publicar uma nova versão da aplicação, os workers existentes devem
ser instruídos a terminar de forma graciosa e arrancar novamente com o código
novo:

```bash
php artisan queue:restart
```

## Diagnóstico e recuperação da fila

Os trabalhos falhados ficam registados na base de dados. Devem ser
inspecionados regularmente, em conjunto com os registos da aplicação.

Para consultar os trabalhos falhados:

```bash
php artisan queue:failed
```

Depois de identificar e corrigir a causa da falha, um trabalho pode ser
repetido individualmente:

```bash
php artisan queue:retry <identificador>
```

Antes de repetir um trabalho, confirmar se a execução anterior já
produziu algum efeito persistente, para evitar operações duplicadas.
Não repetir indiscriminadamente todos os trabalhos falhados.

## Scheduler

O servidor deve executar o scheduler Laravel uma vez por minuto. Exemplo de
entrada cron, substituindo o diretório e o executável PHP pelos valores reais
do servidor:

```cron
* * * * * cd <diretorio-da-aplicacao> && <php> artisan schedule:run >> /dev/null 2>&1
```

O exemplo descarta a saída do cron. Em produção, a execução do
agendador deve ser monitorizada, para detetar falhas na sua invocação
e consultar os respetivos registos.

O scheduler utiliza o fuso horário configurado em `APP_TIMEZONE`. Atualmente
estão definidas as seguintes tarefas:

- notificações de publicações: a cada cinco minutos;
- criação semanal de reservas: de hora a hora, de sexta-feira a quarta-feira;
- lembretes de tarefas do dia: diariamente às 08:00;
- lembretes de atrasos: diariamente às 08:05.

As quatro tarefas utilizam `withoutOverlapping()`.

As tarefas de publicação e reservas utilizam um limite de bloqueio de 60 minutos. As tarefas de lembretes mantêm o limite predefinido.

Por predefinição, os bloqueios de sobreposição podem permanecer até
24 horas. Se uma execução terminar inesperadamente, verificar primeiro
se ainda existe alguma tarefa em curso.

Em caso de bloqueios retidos, pode ser utilizado:

```bash
php artisan schedule:clear-cache
```

Este comando limpa bloqueios do agendador e só deve ser executado
após confirmar que não existem tarefas legítimas ainda em execução.

## Deployment de uma nova versão

No ambiente de produção com atualizador instalado, utilizar o procedimento da
secção [Operação do ambiente de produção](#operação-do-ambiente-de-produção).
Os comandos abaixo são uma referência genérica.

Num deployment normal, depois de colocar a nova versão do código no servidor:

```bash
composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

npm ci --strict-allow-scripts
npm run compilar

php artisan optimize:clear
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

`APP_KEY` não deve ser regenerada. `php artisan storage:link` só precisa de ser
executado novamente se a ligação `public/storage` não existir no ambiente
publicado.

Quando os assets forem construídos fora do servidor, os comandos npm são
substituídos pela publicação do `public/build` produzido pelo processo de
build.

## Verificações após deployment

Depois da publicação devem ser confirmados, pelo menos:

```bash
php artisan metalthursday:validar-producao
php artisan schedule:list
php artisan migrate:status
php artisan queue:failed
```

Adicionalmente:

- `https://<dominio>/up` deve responder com sucesso;
- a aplicação deve abrir exclusivamente pelo domínio e protocolo esperados;
- deve ser possível iniciar sessão;
- deve ser possível gravar e servir um ficheiro do disco público;
- o worker da fila deve permanecer ativo;
- um envio real de notificação/e-mail deve ser processado pela fila;
- os registos em `storage/logs/` devem ser graváveis e não apresentar erros de
  configuração.

## Segurança operacional

Em produção:

- `APP_DEBUG` deve permanecer `false`;
- HTTPS deve ser obrigatório;
- `SESSION_SECURE_COOKIE` deve permanecer `true`;
- `SESSION_HTTP_ONLY` deve permanecer `true`;
- `SESSION_SAME_SITE` deve permanecer `lax`, salvo necessidade funcional
  explicitamente validada;
- `SESSION_PARTITIONED_COOKIE` deve permanecer `false` enquanto a aplicação
  não utilizar cookies em contexto de terceiros;
- `.env`, `storage/` privado e outros ficheiros internos nunca devem ser
  servidos diretamente pelo servidor web;
- o document root deve ser exclusivamente `public/`;
- credenciais e tokens não devem ser guardados no repositório;
- devem existir cópias de segurança regulares da base de dados e dos ficheiros
  persistentes de `storage/app/`.

### Proteção do armazenamento público

Os ficheiros enviados pelos utilizadores são guardados no disco
`publico`, acessível através de `public/storage`.

O servidor web deve impedir a execução de scripts neste diretório,
independentemente da validação realizada pela aplicação.

**Apache:**

- O document root deve apontar exclusivamente para `public/`.
- O módulo `mod_rewrite` deve estar ativo.
- A configuração deve permitir aplicar o ficheiro `public/.htaccess`.
- A regra existente nesse ficheiro bloqueia pedidos para caminhos
  potencialmente executáveis dentro de `/storage/`.

**Nginx:**

O Nginx não interpreta ficheiros `.htaccess`. A configuração do bloco
`server` deve incluir uma proteção equivalente, antes das restantes
localizações definidas por expressões regulares, particularmente da
localização que encaminha pedidos PHP para o PHP-FPM:

```nginx
location ~* ^/storage/.*\.(?:php[0-9]*|phtml|pht|phar)(?:[./;]|$) {
    return 403;
}
```

A configuração deve impedir que qualquer pedido ao armazenamento
público seja encaminhado para um interpretador de scripts. A regra
deve ser adaptada e validada no servidor efetivamente utilizado.
Não utilizar uma localização `^~ /storage/` que impeça a avaliação
desta proteção sem implementar uma alternativa equivalente.

**Validação após o deployment:**

- Uma fotografia pública válida deve ser servida normalmente.
- Pedidos para `/storage/inexistente.php`,
  `/storage/inexistente.phtml`, `/storage/inexistente.phar`
  e `/storage/inexistente.php.jpg` devem devolver HTTP 403.
- Os diretórios privados, incluindo `storage/app/private`,
  nunca devem estar diretamente acessíveis pela Internet.
- Em Nginx, executar `nginx -t` antes de aplicar alterações à
  configuração.

Quando HTTPS terminar num proxy inverso ou balanceador antes de o pedido chegar
ao PHP, os proxies confiáveis devem ser configurados explicitamente no Laravel
através de `trustProxies()`, limitando a confiança aos endereços IP ou redes
efetivamente controlados pela infraestrutura.

Não deve ser utilizada confiança global em proxies (`*`) sem uma garantia
externa de que a aplicação só pode ser alcançada através desses proxies.

Depois do deployment deve ser confirmado que o Laravel reconhece os pedidos
públicos HTTPS como seguros, nomeadamente através da presença do cabeçalho
`Strict-Transport-Security` nas respostas HTTPS.


## Operação do ambiente de produção

O ambiente instalado em dezembro de 2026 utiliza Debian, CloudPanel, Nginx,
PHP-FPM dedicado, MariaDB e serviços systemd. As instruções genéricas anteriores
destinam-se a instalações sem automatização própria. No ambiente existente,
utilizar o atualizador descrito nesta secção.

### Organização das versões

O código é obtido a partir de um repositório Git bare mantido no servidor.

- `releases/`: versões independentes, identificadas pelo SHA completo do commit.
- `shared/.env`: configuração persistente.
- `shared/storage/`: armazenamento persistente.
- `current`: ligação simbólica para a versão ativa.
- `public`: ligação simbólica para `current/public`, utilizada pelo Nginx.

Cada versão tem as próprias dependências PHP e os assets compilados.
O ficheiro `.env`, a `APP_KEY` e o armazenamento persistente são partilhados e
devem ser preservados.

### Atualização de produção

1. Desenvolver e testar as alterações localmente.
2. Criar o commit e publicar na branch `main`.
3. Aguardar pela aprovação das GitHub Actions.
4. Aceder ao servidor por SSH e executar:

    ```bash
    sudo atualizar-metalthursday
    ```

O atualizador valida o commit remoto e a execução das GitHub Actions,
prepara uma versão independente, instala as dependências dos ficheiros lock,
executa as auditorias de segurança e compila os assets. Depois identifica as
migrações pendentes, ativa a manutenção, suspende os serviços da aplicação,
cria e valida um backup externo, aplica as migrações necessárias, otimiza
a aplicação e ativa a nova versão através de `current`. Por fim, reativa
os serviços e valida a disponibilidade.

Se não existir uma nova versão, termina sem colocar a aplicação em
manutenção. Para consultar uma atualização sem a instalar:

```bash
sudo atualizar-metalthursday --verificar
```

É possível passar o SHA completo do commit aprovado como único argumento,
para exigir que corresponda ao commit remoto.

O script principal encontra-se em `/usr/local/sbin/atualizar-metalthursday`.
Os auxiliares encontram-se em `/usr/local/libexec/metalthursday/`.

Não executar seeders, regenerar a APP_KEY ou limpar indiscriminadamente
a cache partilhada durante uma atualização normal.

### Base de dados

A conta MariaDB da aplicação tem privilégios limitados às operações do
funcionamento diário. As migrações utilizam uma conta distinta com privilégios
adicionais. A respetiva palavra-passe é pedida apenas quando existem migrações
pendentes e não é guardada pelo atualizador.

Analisar previamente migrações que necessitem de permissões estruturais
adicionais, bem como alterações incompatíveis com versões anteriores.
O atualizador recusa alterações ou remoções de ficheiros de migração
existentes no diretório `database/migrations`.

Os testes automáticos devem utilizar exclusivamente a base de dados de testes,
nunca as bases de dados de produção ou recuperação.

### Serviços persistentes

O worker utiliza a ligação `database` e a fila `principal`.
O scheduler é executado a cada minuto por um temporizador systemd.
Não criar uma entrada cron adicional para o mesmo agendador.

```bash
sudo systemctl status metalthursday-worker.service
sudo systemctl list-timers 'metalthursday-*' --all
sudo journalctl -u metalthursday-worker.service -n 100 --no-pager
sudo journalctl -u metalthursday-scheduler.service -n 100 --no-pager
sudo journalctl -u metalthursday-backup.service -n 100 --no-pager
sudo journalctl -u metalthursday-monitorizacao.service -n 100 --no-pager
```

### Cópias de segurança

O backup diário é executado às 03:00 UTC e contém:

- Exportação MariaDB da base de dados.
- Ficheiro `.env`.
- Conteúdo persistente de `storage/app/`.
- SHA do commit ativo.

Os backups são cifrados com GPG AES-256, validados através de SHA-256 e
enviados para Backblaze B2 através de rclone crypt.

A retenção local é de sete dias e a retenção remota visível é de 30 dias.
As versões ocultas no B2 dependem das regras de ciclo de vida do bucket.
A retenção só é aplicada depois da validação de uma nova cópia remota.

Para executar um backup manual, incluindo a notificação de monitorização:

```bash
sudo systemctl start metalthursday-backup.service
```

Os backups da aplicação não incluem toda a configuração do servidor.
Os scripts de administração, os serviços e temporizadores systemd e a
configuração dedicada Nginx e PHP-FPM têm uma cópia cifrada independente
de infraestrutura. Renovar essa cópia após alterações a estes ficheiros,
validando a decifragem e o SHA-256 remoto. Não está sujeita à retenção diária.

As credenciais e a chave de cifragem devem estar acessíveis através do gestor
de palavras-passe, independentemente do servidor que é necessário recuperar.

### Monitorização

O Better Stack monitoriza externamente a disponibilidade HTTPS a cada
três minutos e recebe dois heartbeats:

- Serviços internos: a cada cinco minutos.
- Backup: diariamente, após uma cópia externa validada.

A verificação interna confirma o Nginx, PHP-FPM, MariaDB, worker, scheduler,
temporizador de backup, ligação à base de dados, endpoint de saúde e
validade restante do certificado de origem.

O heartbeat de backup não deve ser enviado quando o backup falha.
Uma falha de envio do heartbeat pode assinalar uma falha no serviço mesmo
quando os ficheiros do backup foram criados corretamente.

Os URLs confidenciais de heartbeat ficam exclusivamente em ficheiros
protegidos e no gestor de palavras-passe.

### Falhas durante uma atualização

Uma falha durante a preparação não altera a versão ativa. Se existir
uma versão preparada mas não ativada, analisá-la antes de repetir a
atualização; o preparador não substitui diretórios de versões existentes.

Se ocorrer uma falha depois de iniciar a manutenção, o atualizador tenta
manter a aplicação indisponível e regista um marcador de deployment pendente.

```bash
sudo cat /etc/metalthursday/deployment-pendente
```

Antes de repetir a atualização:

1. Identificar a fase da falha e a versão efetivamente ativa.
2. Identificar o backup criado antes da atualização.
3. Confirmar o estado das migrações e dos serviços.
4. Avaliar a compatibilidade dos dados com a versão anterior.
5. Resolver a causa e validar a aplicação antes de remover o marcador
   ou retomar o funcionamento normal.

Não executar rollbacks automáticos de migrações nem substituir a base
de dados de produção sem avaliar os dados existentes. Não eliminar a
versão ativa ou as versões anteriores indiscriminadamente.

### Recuperação em caso de perda do servidor

1. Recuperar os acessos e credenciais através do gestor de palavras-passe.
2. Preparar um servidor com PHP, MariaDB, Nginx, Git, Composer, Node.js, npm,
   GPG e rclone compatíveis.
3. Descarregar a cópia cifrada de infraestrutura e a cópia dos dados,
   confirmar os SHA-256 e decifrar num diretório temporário protegido.
4. Analisar a configuração de infraestrutura antes de a aplicar.
5. Preparar o código correspondente ao SHA guardado no backup e instalar
   as dependências e assets.
6. Recuperar o `.env` e preservar a APP_KEY.
7. Ensaiar a importação SQL numa instância MariaDB isolada.
8. Após validação explícita, recuperar a base de dados de produção e os
   ficheiros persistentes, repondo as contas e permissões necessárias.
9. Configurar HTTPS e validar as proteções do Nginx.
10. Reativar os serviços systemd e confirmar o funcionamento funcional
    da aplicação, as integrações externas e a monitorização.

Em dezembro de 2026 foi ensaiada com sucesso a recuperação dos dados e
ficheiros persistentes a partir do armazenamento externo, numa instância
MariaDB independente. A recuperação integral de um novo VPS não foi
ensaiada e requer ainda a reposição dos acessos, certificados e
configurações externas que não fazem parte dos backups da aplicação.
