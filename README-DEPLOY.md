# Deploy do Super Gestão — Vercel + Neon

Custo zero, sem cPanel, sem cold start de 60 segundos.

| Peça | Serviço | Plano |
|---|---|---|
| Aplicação | Vercel (runtime comunitário `vercel-php@0.7.4`, PHP 8.3) | Hobby |
| Banco | Neon Postgres | Free permanente |

---

## Por que Postgres se o projeto é MySQL

As 17 migrations rodam em Postgres sem alteração de schema — não há ENUM, `fullText`,
nem SQL específico de MySQL. O único ajuste necessário no código já foi feito:
`FornecedorController` usa `ilike` em vez de `like`, porque Postgres é case-sensitive e
a busca de fornecedores retornaria vazio.

> **Consequência para o desenvolvimento local:** `ilike` não existe no MySQL. Depois do
> passo 2, aponte também o seu `.env` local para o Neon. Rodando contra MySQL, a busca
> de fornecedores dá erro de sintaxe SQL.

---

## 1. Preparar os assets (local)

O layout usa `@vite`, e **não existe PHP no build da Vercel** — além disso a fase `npm`
rodaria antes do `composer install`, quando `vendor/` ainda não existe e o glob do
Tailwind que aponta para a paginação do framework falharia em silêncio.

Por isso `public/build/` é **commitado**:

```bash
npm ci
npm run build
git add public/build
```

Refaça isso sempre que mexer em CSS, JS ou Blade.

## 2. Neon

1. Criar projeto `super-gestao`, Postgres 17.
2. **Casar a região com a da função Vercel.** Função em `iad1` com banco em `sa-east-1`
   são ~120 ms de RTT por query, e cada página faz várias. Na dúvida, use `us-east-1`.
3. Copiar as **duas** connection strings:
   - **pooled** (host com `-pooler`) → runtime
   - **direct** (sem `-pooler`) → migrations

Criar `.env.neon` na raiz (já está no `.gitignore`):

```
APP_NAME="Super Gestão"
APP_ENV=neon
APP_KEY=base64:Oc66uzbUhMIGphQTPH1GyJQJXvsdCDg5B2t6RnnxoSw=
APP_DEBUG=true

DB_CONNECTION=pgsql
DATABASE_URL=postgresql://<user>:<senha>@ep-xxxx.<regiao>.aws.neon.tech/neondb?sslmode=require
DB_SSLMODE=require

CACHE_DRIVER=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

Note o host **sem `-pooler`**.

## 3. Criar as tabelas

**Rode da sua máquina, não por rota temporária:**

```bash
php artisan migrate:status --env=neon    # smoke test da conexão
php artisan migrate --force --env=neon
php artisan db:seed --force --env=neon
```

> **`SiteContatoSeeder` exige as dependências de dev.** Ele usa `fakerphp/faker`, que é
> `require-dev`. Se o `vendor/` local tiver sido instalado com `--no-dev`, o seed quebra com
> `Class "Faker\Factory" not found` — e os três seeders anteriores já terão rodado. Rode
> `composer install` (sem `--no-dev`) antes, e depois apenas o que faltou:
> `php artisan db:seed --class=SiteContatoSeeder --force --env=neon`.
> Não repita o `db:seed` completo: `FornecedorSeeder` e `MotivoContatoSeeder` não são
> idempotentes e duplicariam os registros.

Três motivos para não usar uma rota de instalação:

1. `SiteContatoSeeder` usa `fakerphp/faker`, que é `require-dev` — e o runtime da Vercel
   instala com `--no-dev`. A rota morreria no meio do seed, deixando o banco pela metade.
2. O timeout da função (10 s no Hobby) não cobre 18 migrations + 100 inserts pela rede.
3. Um endpoint rodando `Artisan::call('migrate --seed')` exposto na internet.

`--env=neon` carrega o `.env.neon`; seu `.env` local fica intocado.

**Conferir no SQL Editor do Neon:** 100 em `site_contatos`, 3 em `fornecedores`,
3 em `motivo_contatos`, `demo@supergestao.com` em `users`.

**Antes de subir para a Vercel**, aponte o `.env` local para o Neon **pooled** e rode
`php artisan serve`. Isso testa o app inteiro contra Postgres — é o passo que mais
economiza tempo de depuração.

## 4. Deploy na Vercel

1. New Project → importar `Samuel-Henrique12/App-Super-Gestao`
2. Framework Preset: **Other**. Não sobrescreva Build/Install — o `vercel.json` manda.
3. Colar as variáveis de `.env.producao.exemplo`, usando a connection string **pooled**.
4. Settings → Functions → Region: a mesma do Neon.
5. Deploy. No log devem aparecer as etapas `Installing Composer dependencies` e
   `Running composer scripts`.

O que cada arquivo faz:

| Arquivo | Papel |
|---|---|
| `vercel.json` | Fixa o runtime, serve `public/` pelo CDN antes de cair na função, e impede que `/index.php` devolva o código-fonte como texto |
| `api/index.php` | Entrypoint da função; garante `/tmp/views` |
| `api/php.ini` | Desliga o `display_errors`, que vem ligado no runtime |
| `.vercelignore` | Barra `.env*` e `public/hot` (a CLI ignora o `.gitignore`) |
| `composer.json` → `scripts.vercel` | Única janela do build com PHP: gera `packages.php` e `routes-v7.php` |

### Dois caches que NÃO podem rodar no build

**`config:cache` está proibido.** O build da Vercel roda em `/vercel/path0`, o runtime em
`/var/task/user`. O `config/view.php` define `'paths' => [resource_path('views')]`, que é
resolvido no momento do `config:cache` e **congelado como caminho absoluto da máquina de build**.
Em produção o Laravel procura as views em `/vercel/path0/resources/views`, que não existe, e
toda página que renderiza Blade morre com `View [...] not found` — enquanto redirects e 404
continuam funcionando, o que torna o sintoma confuso. Não há variável de ambiente que
sobrescreva `view.paths`. O mesmo vale para os roots de `config/filesystems.php` e
`config/logging.php`.

O custo de não cachear config é de poucos milissegundos por request. Aceite.

`route:cache` **é seguro**: o cache de rotas guarda nomes de classe e URIs, nenhum caminho de
arquivo. `package:discover` idem.

**`view:cache` também fica de fora.** Num zip de lambda os mtimes são normalizados, o Blade
considera tudo expirado, tenta recompilar em disco read-only e derruba toda página.
Por isso `VIEW_COMPILED_PATH=/tmp/views` — que continua obrigatório, porque sem ele o Blade
tentaria compilar em `storage/framework/views`, somente-leitura no lambda.

## 5. Checklist de verificação

- [ ] Abre **estilizado** — sem CSS significa que `public/build/` não subiu
- [ ] `/index.php` **não** baixa o código-fonte
- [ ] Login com `demo@supergestao.com` / `demo1234` entra em `/app/home`
- [ ] `/app/cliente` sem login redireciona para `/login/2` com a mensagem de erro
- [ ] "Sair" volta para a home e `/app/home` volta a bloquear
- [ ] **Busca de fornecedor por nome retorna resultado** — é o teste do `ilike`
- [ ] Criar → errar a validação de propósito → editar → excluir um cliente
      (valida sessão, flash e `old()` com sessão em banco)
- [ ] Paginação de produtos: página 1 e 2 sem repetir registro
- [ ] Nenhuma resposta HTTP 201 na aba Network
- [ ] Runtime Logs sem `Read-only file system`

## 6. Domínio próprio (opcional)

Para `supergestao.samuelhenrique.dev`, basta **adicionar um CNAME** no DNS atual com o
alvo que a Vercel mostrar em Settings → Domains. Adicionar registro não afeta MX, SPF,
DKIM nem DMARC — o e-mail do domínio continua intacto.

Não troque os nameservers: isso transferiria a zona inteira e você perderia tudo que
não recriasse manualmente.

`.dev` é HSTS preload — não existe fallback `http://`. Enquanto o certificado não é
emitido (segundos a ~10 min após a propagação), o domínio simplesmente não abre.
Não é erro seu.

---

## Notas sobre o projeto

- **Autenticação:** usa `Auth::attempt()` / `Auth::check()` do Laravel. Antes usava
  `session_start()` e `$_SESSION` nativos, que não sobrevivem a serverless — cada
  requisição pode cair numa instância diferente, resultando em loop de login.
- **`LogAcessoMiddleware`** saiu do grupo `web` global e não força mais status 201.
  O 201 fazia o navegador ignorar todo `Location`, então login e CRUDs pareciam não
  fazer nada. Continua ativo por rota em `/` e `/sobre-nos`.
- **Uploads:** o projeto não grava arquivos; não precisa de `storage:link` nem volume.
- **Filas:** `sync`, sem worker.
- **Reset da demo:** `php artisan db:seed --class=UserSeeder --force --env=neon`.
  O seeder usa `updateOrCreate`, então é reexecutável.

## Limites conhecidos

| Limite | Detalhe |
|---|---|
| `vercel-php` é comunitário | Sem SLA da Vercel. Versão fixada em `0.7.4`. Plano B: Fly.io com Dockerfile PHP-FPM. |
| `vercel dev` não funciona | O builder aborta em modo dev. Use `php artisan serve` local e Preview Deployments como staging. |
| Cold start | 1–2 s, mais 0,5–1 s se o Neon estiver suspenso (ele hiberna após 5 min ocioso). |
| Filesystem | Somente leitura fora de `/tmp`: sem upload, sem log em arquivo, sem cron. |
| Laravel 10 | Fora de suporte de segurança desde fev/2025. |
