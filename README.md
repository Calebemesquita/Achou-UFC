# Achou! UFC

Plataforma de achados e perdidos da comunidade da UFC Campus Quixadá. A equipe da Recepção e Vigilância cadastra os objetos encontrados; estudantes consultam a vitrine, solicitam a devolução e acompanham a análise do pedido.

## O que o sistema oferece

- Vitrine de itens com busca e filtros por categoria, local e data.
- Cadastro e confirmação de contas de estudantes com email institucional.
- Solicitação de reivindicação e acompanhamento pelo estudante.
- Após a aprovação, o estudante comparece à Recepção para retirar o item; o prazo de 4 horas começa na aprovação.
- Aprovação ou recusa de solicitações pela equipe administrativa.
- Painel de gestão para itens, categorias, locais, usuários e reivindicações.
- Tema claro e escuro, navegação lateral e páginas adaptadas a telas menores.
- API JSON em PHP, autenticação JWT e persistência em PostgreSQL.

## Telas

As capturas de aluno e administração exibem os registros fictícios incluídos em `docker/seed-dev.sql`.

<p align="center">
  <img src="docs/screenshots/admin-dashboard.png" alt="Painel administrativo com itens e reivindicações de demonstração" width="49%">
  <img src="docs/screenshots/student-vitrine.png" alt="Vitrine do aluno com itens de demonstração" width="49%">
</p>
<p align="center"><em>Painel administrativo e vitrine principal do aluno.</em></p>

<p align="center">
  <img src="docs/screenshots/login.png" alt="Tela de login no tema escuro" width="48%">
</p>
<p align="center"><em>Tela de login com tema escuro.</em></p>

## Arquitetura

O frontend é servido pelo Apache a partir de `public/`. Os arquivos existentes são entregues diretamente; as chamadas `/api/*` passam pelo front controller `public/index.php` e pelo roteador próprio do projeto. O navegador envia e recebe JSON, e inclui um JWT nas rotas protegidas.

```mermaid
flowchart LR
    browser["Navegador<br/>HTML, CSS e JavaScript"]

    subgraph compose["Docker Compose · rede achados_net"]
        apache["api<br/>Apache + PHP 8.5"]
        entry["public/index.php<br/>Request + Router"]
        auth["AuthMiddleware<br/>JWT + token_version"]
        controllers["Controllers"]
        validators["Validators"]
        services["Services"]
        models["Models + PDO"]
        postgres[("db<br/>PostgreSQL 16")]
        photos[("volume item_photos")]
        mailer["Core/Mailer"]
        mailpit["mailpit<br/>SMTP + caixa de entrada local"]
    end

    browser -->|"páginas, estilos, scripts e /api/*"| apache
    apache -->|"requisição de API"| entry
    entry -->|"rotas públicas"| controllers
    entry -->|"rotas protegidas"| auth
    auth --> controllers
    controllers --> validators
    controllers --> services
    controllers --> models
    services --> models
    models --> postgres
    services --> photos
    controllers --> mailer --> mailpit
    controllers -. "reCAPTCHA opcional" .-> recaptcha["Google reCAPTCHA"]
```

### Responsabilidade das camadas

| Parte | Responsabilidade |
| --- | --- |
| `public/` | Páginas HTML, estilos, scripts do navegador, imagens e ponto de entrada da API. É o document root do Apache. |
| `src/Core/` | Request/response, roteamento, conexão PDO, email, armazenamento de fotos, limite de tentativas e reCAPTCHA. |
| `src/Controllers/` | Recebe as rotas, aplica autenticação e autorização e coordena a resposta HTTP. |
| `src/Middlewares/` | Valida o JWT, a versão vigente da sessão e o acesso protegido. |
| `src/Validators/` | Valida dados de entrada antes de persistir itens. |
| `src/Services/` | Regras de autenticação e itens, além do fluxo de fotos. |
| `src/Models/` | Acesso aos registros do domínio e ao banco PostgreSQL. |
| `docker/` | Schema inicial, fixtures opcionais de demonstração e migrações. |
| `tests/` | Testes PHPUnit de autenticação, itens, fotos, texto e reivindicações. |

No frontend, `public/src/js/app.js` centraliza chamadas à API, estado de autenticação e montagem da navegação. `public/src/js/theme.js` aplica a preferência de tema. O token fica na sessão do navegador e é enviado como `Authorization: Bearer ...` nas chamadas protegidas.

### Modelo de dados

```mermaid
erDiagram
    usuario ||--o| aluno : "perfil de estudante"
    usuario ||--o| administracao : "perfil administrativo"
    usuario ||--o{ token_autenticacao : "recebe"
    usuario ||--o{ item_perdido : "registra"
    categoria ||--o{ item_perdido : "classifica"
    local ||--o{ item_perdido : "indica onde foi encontrado"
    item_perdido ||--o{ reivindicacao : "recebe pedidos"
    aluno ||--o{ reivindicacao : "solicita"

    usuario {
        bigint id PK
        string nome
        string email UK
        string role
        int token_version
    }
    aluno {
        bigint aluno_id PK
        string matricula UK
    }
    administracao {
        bigint id PK
        bigint siap UK
    }
    item_perdido {
        bigint id PK
        string titulo
        date data_encontrado
        string status
        bigint local_id FK
        bigint categoria_id FK
        bigint registrado_por FK
    }
    reivindicacao {
        bigint id PK
        string status_reivindicacao
        timestamptz data_solicitacao
        bigint item_id FK
        bigint aluno_id FK
    }
    categoria {
        bigint id PK
        string nome UK
    }
    local {
        bigint id PK
        string nome_local UK
        timestamptz deleted_at
    }
    token_autenticacao {
        bigint id PK
        bigint usuario_id FK
        string tipo
        timestamptz expira_em
    }
```

## Tecnologias

- PHP 8.5, Composer e Apache.
- PostgreSQL 16 com PDO.
- Docker Compose para aplicação, banco e serviços locais.
- JavaScript, HTML e CSS sem framework no código do frontend; Bootstrap e Bootstrap Icons são carregados por CDN.
- `firebase/php-jwt`, `vlucas/phpdotenv` e PHPMailer.
- Mailpit para visualizar emails no desenvolvimento.
- PHPUnit e PHP CS Fixer.

## Executar localmente

Pré-requisitos: Docker e Docker Compose.

```bash
git clone https://github.com/Calebemesquita/Achou-UFC.git
cd Achou-UFC
cp .env.example .env
docker compose up --build -d --wait
```

O arquivo `.env.example` contém valores para desenvolvimento local. Ajuste o `.env` se necessário. A aplicação fica em [http://localhost:8000](http://localhost:8000), e a caixa de entrada do Mailpit em [http://localhost:8025](http://localhost:8025).

Escolha um dos comandos abaixo para iniciar o ambiente:

```bash
# Serviços e registros básicos de categoria/local
docker compose up --build -d --wait

# Serviços mais contas, itens e reivindicações fictícias
sudo ./docker/up-demo.sh
```

O segundo comando também constrói e inicia os serviços; use um comando ou o outro. O seed pode ser reaplicado sem duplicar os itens de exemplo.

| Serviço | Acesso local | Função |
| --- | --- | --- |
| `api` | `127.0.0.1:8000` | Apache, PHP, frontend e API JSON. |
| `db` | Sem porta publicada | PostgreSQL 16 e banco do sistema. |
| `mailpit` | Interface em `127.0.0.1:8025` | Recebe emails de desenvolvimento; SMTP só fica na rede do Compose. |
| `cloudflared` | Perfil `tunnel` | Quick tunnel opcional para uma demonstração temporária. |

O Compose cria o schema e os registros básicos de categoria e local na primeira inicialização do volume do banco. Os volumes `postgres_data`, `item_photos` e `mailpit_data` preservam, respectivamente, os dados do banco, fotos enviadas e mensagens capturadas. `docker compose down` mantém os volumes; `docker compose down -v` remove os dados persistidos.

Contas criadas pelo comando de demonstração:

| Perfil | Email | Senha |
| --- | --- | --- |
| Administrador | `admin@ufc.br` | `Admin@123` |
| Estudante | `aluno@alu.ufc.br` | `Aluno@123` |

Essas credenciais são apenas para desenvolvimento local. Não aplique o seed nem use essas senhas em produção.

### Configuração e operação

- `JWT_SECRET` precisa ter ao menos 32 caracteres. Gere uma chave própria fora do ambiente local.
- Em ambientes compartilhados, configure `APP_ENV=production`, `RECAPTCHA_SECRET_KEY`, `RECAPTCHA_ALLOWED_HOSTS` e as variáveis do SMTP real (`MAILER_HOST`, `MAILER_PORT`, `MAILER_SECURE`, `MAILER_USER` e `MAILER_PASS`).
- O PostgreSQL, SMTP e as interfaces locais ficam na rede interna ou vinculados a `127.0.0.1`, conforme o Compose.
- O perfil `tunnel` cria uma URL temporária e pública; não use esse perfil com as contas e senhas de demonstração.

```bash
docker compose --profile tunnel up --build -d --wait
```

Os scripts em `/docker-entrypoint-initdb.d` só são executados quando o volume PostgreSQL está vazio. Para um banco existente, aplique a migração de versão de sessão explicitamente. O comando usa os valores padrão do `.env.example`; ajuste usuário e banco se o `.env` tiver outros valores:

```bash
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < docker/migrations/001_add_token_version.sql
```

Para revisar registros antigos com entidades HTML antes de convertê-los:

```bash
docker compose exec api php scripts/migrate-html-entities.php
docker compose exec api php scripts/migrate-html-entities.php --apply
```

## Rotas principais da API

As rotas protegidas esperam `Authorization: Bearer <token>`. Cadastro, login e confirmação de email são públicos. As rotas administrativas exigem um usuário com perfil `admin`.

| Método | Rota | Acesso | Descrição |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Público | Cadastra estudante e inicia confirmação de email. |
| `POST` | `/api/login` | Público | Autentica e emite JWT. |
| `POST` | `/api/verify-email` | Público | Confirma o código enviado por email. |
| `POST` | `/api/resend-verification` | Público | Reenvia código de confirmação. |
| `POST` | `/api/logout` | Autenticado | Revoga as sessões atuais do usuário. |
| `GET` | `/api/usuarios` | Admin | Lista usuários. |
| `PUT` | `/api/usuarios/{id}` | Próprio usuário ou admin | Atualiza perfil. |
| `PUT` | `/api/usuarios/{id}/senha` | Próprio usuário ou admin autorizado | Troca a senha e invalida sessões anteriores. |
| `GET`, `POST` | `/api/locais` | Autenticado / admin | Lista locais / cadastra local. |
| `GET`, `PUT`, `DELETE` | `/api/locais/{id}` | Autenticado / admin | Consulta / atualiza / remove local. |
| `GET`, `POST` | `/api/categorias` | Autenticado / admin | Lista categorias / cadastra categoria. |
| `GET`, `PUT`, `DELETE` | `/api/categorias/{id}` | Autenticado / admin | Consulta / atualiza / remove categoria. |
| `GET`, `POST` | `/api/itens` | Autenticado / admin | Lista itens / cadastra item. |
| `GET`, `PUT`, `DELETE` | `/api/itens/{id}` | Autenticado / admin | Consulta / atualiza / arquiva item. |
| `POST` | `/api/reivindicacoes` | Aluno | Solicita reivindicação de item. |
| `GET` | `/api/reivindicacoes/minhas` | Autenticado | Lista reivindicações do usuário. |
| `GET` | `/api/reivindicacoes` | Admin | Lista pedidos para análise. |
| `PUT` | `/api/reivindicacoes/{id}/status` | Admin | Aprova ou recusa reivindicação. |

## Desenvolvimento

Os testes usam o banco PostgreSQL isolado `achou_test`, que precisa estar acessível no host configurado por `DB_HOST` e `DB_PORT`. O Compose padrão não publica a porta do banco da aplicação. Configure também `APP_ENV=test`, `DB_USER`, `DB_PASS` e `JWT_SECRET`; os testes recusam uma configuração que não corresponda ao banco de teste. A CI inicia um serviço PostgreSQL separado e aplica `docker/schema.sql` antes da suíte.

```bash
composer install
PGPASSWORD=achou_test psql -h 127.0.0.1 -U achou_test -d achou_test -v ON_ERROR_STOP=1 -f docker/schema.sql
APP_ENV=test DB_HOST=127.0.0.1 DB_PORT=5432 DB_NAME=achou_test DB_USER=achou_test DB_PASS=achou_test JWT_SECRET=local-test-secret-with-at-least-32-characters composer test
vendor/bin/php-cs-fixer fix
```

## Créditos

Projeto desenvolvido por estudantes de Ciência da Computação da UFC Campus Quixadá:

- Willian Silva
- Calebe Mesquita
- José Nilson
- Iago Lô
