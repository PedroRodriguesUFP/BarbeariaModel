# BarbeariaModel — BDAD 2026/27 (UFP)

Projeto prático da UC de Bases de Dados (Engenharia Informática, UFP, 3º ano, 1º semestre): modelação e implementação de uma base de dados relacional para a gestão de uma barbearia, com uma aplicação Laravel a consumir esse modelo.

## Contexto escolhido

O enunciado da UC disponibiliza três contextos (Alojamento, Transportes, Loja online); o grupo desenvolveu, com aceitação prévia do docente, o contexto **Barbearia**: gestão de utilizadores (clientes, barbeiros, administradores), serviços, habilitações dos barbeiros, horários e exceções de agenda, marcações (com ou sem conta), subscrições mensais, pagamentos e avaliações.

## Elementos do grupo

- Pedro Rodrigues — nº 2024114929
- Guilherme Taipa — nº 2024118263

## Objetivo e âmbito

Representar, do nível conceptual (EA) ao relacional, os dados e regras necessários para gerir uma barbearia, implementar esse modelo em PostgreSQL com restrições declarativas e testes de integridade, e alinhar a aplicação Laravel (nomes, enums, colunas) com o SQL final.

Um utilizador com papel de barbeiro pode também marcar um serviço com outro barbeiro; nessa situação atua como cliente e a marcação ocupa a sua disponibilidade como qualquer outra.

## Organização do repositório

- **`BasedeDados/`** — entregável da UC de Bases de Dados (v3.0: Fases 1+2+3):
  - `sql/` — `01_schema.sql` (esquema), `02_seed.sql` (dados de teste), `03_consultas.sql` (Q01–Q11), `05_vistas.sql` (vistas), `06_roles.sql` (papéis/privilégios), `07_triggers.sql` (trigger RN05 + opcional, com janela/bloco das subscrições), `04_testes_integridade.sql` + `08_testes_fase3.sql` + `09_testes_subscricoes.sql` (106 testes de integridade/RBAC/subscrições)
  - `docs/fase1.md` — glossário, requisitos, regras de negócio, atores/necessidades e modelo conceptual
  - `docs/fase2/` — correções à Fase 1, mapeamento relacional, normalização, dados/consultas, alterações necessárias no Laravel e no diagrama ER
  - `docs/fase3/` — consultas novas, vistas/roles, triggers/testes, transações, concorrência, desempenho e índices (rastreabilidade completa)
  - `docs/evolucao.md` — histórico v1.0 → v2.0 → v3.0
  - `experiencias/` — transações, concorrência (duas sessões coordenadas) e desempenho (dados sintéticos + EXPLAIN)
  - `modelo/` — diagramas (Chen — modelo final —, UML, antigos)
  - `run_all.sh` / `run_desempenho.sh` — recriam a base de dados do zero e correm tudo
- **Restante repositório** — a aplicação Laravel (`app/`, `resources/`, `routes/`, `database/migrations`, `tests/`) que implementa a barbearia sobre (uma versão evolutiva d)o mesmo modelo de dados.

## Como reproduzir

### Base de dados (PostgreSQL 16)
```bash
cd BasedeDados
./run_all.sh barbearia        # dropdb/createdb + schema + seed + consultas + vistas + roles + trigger + testes (106/106)
./run_desempenho.sh           # BD separada barbearia_perf: dados sintéticos + EXPLAIN + índice de desempenho
```
Ver `BasedeDados/README.md` para correr cada script isoladamente, e
`BasedeDados/docs/fase3/` para a análise de cada tarefa da Fase 3.

### Aplicação Laravel (PostgreSQL)
A aplicação usa **apenas PostgreSQL** (requisito PHP 8.4 ou superior).
```bash
createdb barbearia            # e, para os testes: createdb barbearia_test
composer install
cp .env.example .env          # ajustar DB_USERNAME / DB_PASSWORD se necessário
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

## Publicar

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
``` 

### Subscrições (tarefas agendadas e Stripe)
- Cron do servidor (uma linha): `* * * * * cd /caminho/da/app && php artisan schedule:run >> /dev/null 2>&1`.
  Corre `subscriptions:expire` (00:10, expira subscrições e limpa compras pendentes) e
  `subscriptions:notify-window` (09:00, avisa quando abre a janela de marcação).
- Webhook da Stripe: `POST /api/stripe/webhook` com os eventos `checkout.session.completed`
  e `checkout.session.expired`.
- Planos de arranque: `php artisan db:seed --class=SubscriptionPlanSeeder` (mensal 25 € e anual 250 €).

### Testes automatizados da aplicação
Correm na base `barbearia_test` (definida em `phpunit.xml`), nunca na base de desenvolvimento.
```bash
composer test
```
## Arrancar com Docker

```bash
cp .env.example .env      # DB_HOST=db, DB_USERNAME=postgres, DB_PASSWORD=<a tua palavra-passe local>
php artisan key:generate --show   # colar a chave em APP_KEY no .env
docker compose up -d --build
docker compose exec db createdb -U postgres barbearia_test
docker compose exec app php artisan migrate --seed
```

A aplicação fica em http://localhost:8080

## Credenciais de demonstração

| Perfil | Email | Palavra-passe |
|---|---|---|
| Administrador | admin@example.com | password |
| Cliente | client@example.com | password |
| Barbeiro | rui.martins@example.com | password |

## Aplicação publicada

https://92-5-13-12.sslip.io

### Instalação no servidor (Ubuntu na Oracle Cloud, com Docker)

Requisitos: Docker, Docker Compose, Git e as portas 80 e 443 (TCP) abertas na Oracle Cloud.

```bash
git clone https://github.com/PedroRodriguesUFP/BarbeariaModel.git
cd BarbeariaModel
cp .env.example .env
```

Definir no `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://92-5-13-12.sslip.io
SITE_ADDRESS=92-5-13-12.sslip.io
APP_PORT=80
HTTPS_PORT=443
SESSION_SECURE_COOKIE=true
DB_HOST=db
DB_PASSWORD=<palavra-passe forte>
```

```bash
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show   # colar em APP_KEY no .env
docker compose up -d
docker compose exec app php artisan migrate --force --seed
```

O certificado HTTPS é pedido e renovado automaticamente pelo Caddy.

## Testes

```bash
composer test
```

[![Architecture diagram of pedrorodriguesufp/barbeariamodel](https://gitdiagram.com/pedrorodriguesufp/barbeariamodel/diagram.png)](https://gitdiagram.com/pedrorodriguesufp/barbeariamodel?utm_source=readme&utm_medium=picture)
