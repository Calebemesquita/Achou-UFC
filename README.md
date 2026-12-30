# Achou! UFC

Sistema de achados e perdidos para a comunidade da UFC Campus Quixadá. A equipe da recepção registra objetos encontrados, e estudantes autenticados podem solicitar a devolução e acompanhar a análise.

## Funcionalidades

- Cadastro, busca e consulta de itens encontrados, com categoria, local, data e foto.
- Cadastro de estudantes com confirmação do email institucional.
- Solicitação de reivindicação e decisão administrativa de aprovar ou recusar.
- Painéis para administrar itens, categorias, locais, usuários e reivindicações.
- API JSON em PHP, com autenticação JWT, limites de tentativas e PostgreSQL.

## Visão geral

```mermaid
flowchart LR
    browser["Navegador"] --> api["Container api: Apache, PHP e frontend"]
    api --> router["public/index.php / Router"]
    router --> controllers["Controllers"]
    controllers --> validators["Validators"]
    controllers --> services["Services"]
    controllers --> models["Models"]
    services --> models
    models --> db[("Container db: PostgreSQL")]
    services --> storage[("Volume item_photos")]
    controllers --> mail["Container mailpit: SMTP local"]
```

O diretório `public/` contém os arquivos servidos pelo Apache. O código PHP fica em `src/`, fora do document root. As imagens enviadas são gravadas no volume Docker `item_photos`; emails de desenvolvimento ficam no Mailpit. O fluxo também pode ser lido sem o Mermaid: navegador → Apache/PHP → controllers → PostgreSQL, volume de fotos e SMTP local.

## Capturas de tela

![Portal de acesso do Achou! UFC](docs/screenshots/access-portal.png)

![Cadastro de estudante](docs/screenshots/student-registration.png)

## Tecnologias

- PHP 8.5 e Composer
- PostgreSQL 16 e PDO
- Apache e Docker Compose
- Mailpit para receber emails durante o desenvolvimento
- JWT com `firebase/php-jwt`
- PHPUnit e PHP CS Fixer
- JavaScript, HTML e CSS sem framework no frontend

## Executar localmente

Pré-requisitos: Docker e Docker Compose.

```bash
git clone https://github.com/Calebemesquita/Achou-UFC.git
cd Achou-UFC
cp .env.example .env
docker compose up --build -d --wait
```

A aplicação fica em [http://localhost:8000](http://localhost:8000). A caixa de email local fica em [http://localhost:8025](http://localhost:8025); o SMTP só é acessível pela rede interna do Compose. O Compose espera o PostgreSQL, o Mailpit e a API ficarem saudáveis. O schema e os dados básicos são criados na primeira inicialização do volume do banco.

| Serviço | Acesso local | Responsabilidade |
| --- | --- | --- |
| `api` | `127.0.0.1:8000` | PHP 8.5, Apache, frontend e API. |
| `db` | Sem porta publicada | PostgreSQL 16 e schema inicial. |
| `mailpit` | Interface em `127.0.0.1:8025` | Captura emails de desenvolvimento; SMTP fica na rede interna. |
| `cloudflared` | Profile `tunnel` | Quick tunnel opcional para demonstração. |

O volume `postgres_data` mantém o banco e `item_photos` mantém as imagens enviadas após reinicializações e `docker compose down`. `mailpit_data` mantém a caixa de entrada local. `docker compose down -v` apaga os três volumes e seus dados.

O túnel Cloudflare fica desligado por padrão. A opção abaixo cria um quick tunnel com URL temporária para demonstração; não é uma URL permanente de produção:

```bash
docker compose --profile tunnel up --build -d --wait
```

### Dados de demonstração

Os usuários e itens fictícios ficam em `docker/seed-dev.sql`; o Compose não os aplica automaticamente. Para carregá-los no banco local criado com os valores padrão do `.env.example`:

```bash
docker compose exec -T db psql -U achou_user -d achou_ufc < docker/seed-dev.sql
```

Esse arquivo inclui uma conta administrativa e senhas conhecidas para uso local. Não aplique esses dados em produção.

### Configuração

O `.env.example` configura um ambiente local: o SMTP aponta para Mailpit, uploads ficam no volume local e o reCAPTCHA pode ser omitido. Se já houver um `.env` antigo, confira se `JWT_SECRET` tem pelo menos 32 caracteres; a API não emite tokens com uma chave menor. Fora do desenvolvimento, defina `APP_ENV=production`, substitua `JWT_SECRET` por uma chave própria, configure `RECAPTCHA_SECRET_KEY` e `RECAPTCHA_ALLOWED_HOSTS`, e preencha `MAILER_HOST`, `MAILER_PORT`, `MAILER_SECURE`, `MAILER_USER` e `MAILER_PASS` com os dados do SMTP real. As imagens enviadas continuam locais ao volume `item_photos`; o sistema não usa Supabase.

A API e a interface do Mailpit ficam vinculadas a `127.0.0.1`. O PostgreSQL e a porta SMTP não são publicados no host; os containers conversam pela rede interna do Compose.

## Banco de dados existente

Os scripts em `/docker-entrypoint-initdb.d` só rodam quando o volume do PostgreSQL está vazio. Em um banco existente, aplique as migrações necessárias explicitamente. Para adicionar a versão de sessão:

```bash
docker compose exec -T db psql -U achou_user -d achou_ufc < docker/migrations/001_add_token_version.sql
```

Para conferir registros antigos com entidades HTML antes da conversão:

```bash
docker compose exec api php scripts/migrate-html-entities.php
```

Depois de revisar a contagem, `--apply` grava a conversão em uma transação:

```bash
docker compose exec api php scripts/migrate-html-entities.php --apply
```

## Testes e estilo

A suíte usa uma base PostgreSQL isolada chamada `achou_test`. Os testes recusam executar se `APP_ENV=test` e `DB_NAME=achou_test` não estiverem configurados. O workflow de CI inicia essa base, aplica `docker/schema.sql` e executa:

```bash
composer test
```

Para conferir o estilo PHP localmente:

```bash
vendor/bin/php-cs-fixer fix
```

## Rotas principais da API

As rotas protegidas esperam `Authorization: Bearer <token>`. O cadastro, login, confirmação e reenvio de confirmação não exigem sessão. As rotas administrativas exigem um JWT com papel `admin`.

| Método | Rota | Acesso | Descrição |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Público | Cadastra estudante e inicia confirmação de email |
| `POST` | `/api/login` | Público | Autentica e emite JWT |
| `POST` | `/api/verify-email` | Público | Confirma o código enviado por email |
| `POST` | `/api/resend-verification` | Público | Reenvia código de confirmação |
| `POST` | `/api/logout` | Autenticado | Invalida as sessões atuais do usuário |
| `GET` | `/api/usuarios` | Admin | Lista usuários com filtros e paginação |
| `PUT` | `/api/usuarios/{id}` | Próprio usuário ou admin | Atualiza perfil; troca de email não é permitida nesta rota |
| `PUT` | `/api/usuarios/{id}/senha` | Próprio usuário ou admin autorizado | Altera senha e encerra as sessões anteriores |
| `GET`, `POST` | `/api/locais` | Autenticado / admin | Lista locais / cadastra local |
| `GET`, `PUT`, `DELETE` | `/api/locais/{id}` | Autenticado / admin | Consulta / atualiza / remove local |
| `GET`, `POST` | `/api/categorias` | Autenticado / admin | Lista categorias / cadastra categoria |
| `GET`, `PUT`, `DELETE` | `/api/categorias/{id}` | Autenticado / admin | Consulta / atualiza / remove categoria |
| `GET`, `POST` | `/api/itens` | Autenticado / admin | Lista itens / cadastra item |
| `GET`, `PUT`, `DELETE` | `/api/itens/{id}` | Autenticado / admin | Consulta / atualiza / arquiva item |
| `POST` | `/api/reivindicacoes` | Aluno | Solicita reivindicação de item |
| `GET` | `/api/reivindicacoes/minhas` | Autenticado | Lista as próprias reivindicações |
| `GET` | `/api/reivindicacoes` | Admin | Lista reivindicações para análise |
| `PUT` | `/api/reivindicacoes/{id}/status` | Admin | Aprova ou recusa reivindicação |

## Contribuições deste snapshot

- Separação do schema inicial e dos dados fictícios de desenvolvimento.
- Validação de entradas, armazenamento de texto puro e escaping de valores inseridos no email HTML.
- Revogação de JWT por versão de sessão no logout, na troca de senha e na mudança de permissão.
- Regras de item e autenticação isoladas em serviços, com validação e upload de foto em classes próprias.
- Testes PHPUnit para validação de texto, JWT, foto e regras de reivindicação, executados no CI com PostgreSQL.

## Créditos

Projeto desenvolvido por estudantes de Ciência da Computação da UFC Campus Quixadá:

- Willian Silva
- Calebe Mesquita
- José Nilson
- Iago Lô
