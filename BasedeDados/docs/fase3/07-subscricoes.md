# Subscrições mensal/anual (v3.1)

Este documento regista a extensão do projeto com a dinâmica de subscrições
descrita no plano de implementação (`PLANO-SUBSCRICOES.md`, 8 dez 2026):
plano mensal/anual, 2 marcações/mês com qualquer barbeiro habilitado, janela
de marcação de 15 dias e marcação em bloco. Estende (não substitui) a
`docs/fase2/01-mapeamento-relacional.md` e a `docs/fase3/00-rastreabilidade.md`.

## 0. Divergências encontradas entre o plano e o repositório real (F0)

O plano foi escrito como se as subscrições não existissem no SQL. Na
realidade, a Fase 3 já tinha `subscription_plans`, `subscriptions`,
`appointments.subscription_id` e o trigger de quota (RN05) completos — só
faltavam o billing period, a janela e o bloco. Divergências concretas:

| Plano assume | Repositório tinha (antes desta entrega) | Decisão |
|---|---|---|
| `subscription_plans.billing_period`, `price`, `appointments_per_month` | `monthly_price`, `cuts_per_month`, sem `billing_period` | Mantidos os nomes existentes (ver nota abaixo); acrescentado só `billing_period` |
| `subscriptions.starts_on`/`ends_on` | `start_date`/`end_date` | Mantidos os nomes existentes — mesmo significado, sem necessidade de os substituir |
| `status` com `pending_payment` | só `active/suspended/cancelled/expired` | Acrescentado `pending_payment` ao `CHECK` |
| índice `uq_subscriptions_one_live_per_user` | `uq_one_active_subscription_per_user` (só `active`) | Recriado com o nome e o âmbito do plano (RN-S07): `pending_payment`, `active`, `suspended` |
| `appointments.booked_in_bulk` | não existia | Acrescentada |
| Códigos de erro livres `BQ006`/`BQ007` | `BQ004`/`BQ005` já usados (coerência de `reviews`) | Confirmado: `BQ006`/`BQ007` ficam livres, como o plano previa |
| `v_subscription_usage`, Q11 | já existia `v_saldo_cortes` (só mês corrente) e Q03/Q04 parcialmente sobrepostos | Vista nova para histórico multi-mês; Q11 auto-contida (corre antes de `05_vistas.sql` em `run_all.sh`) |
| Lado Laravel: migrations/models/controllers de subscrições | **nada existia** (confirmado) | Fica para a F2 em diante |

**Nota sobre nomes:** `monthly_price` passou a significar "preço do período
de faturação" (mensal ou anual), não literalmente "preço por mês" — ver
`COMMENT ON COLUMN` em `01_schema.sql`. Não se renomeou a coluna para não
tocar em todas as consultas/vistas que já a usam sem necessidade funcional
(regra do plano: "nunca dupliques uma tabela ou coluna que já exista").

## 1. Decisões D1–D6

Confirmadas pelo dono do repositório antes da F1 (todas as recomendadas,
exceto D1 que foi explicitamente escolhida):

| Decisão | Opção escolhida | Como mudar |
|---|---|---|
| **D1** — janela de marcação | Modo **window**: abre `booking_window_days` (15) dias antes do início do mês (ex.: março abre a 15 de fevereiro) | `fn_subscription_window_open(date, dias)` (SQL) e, na F3, `SubscriptionBookingService::windowOpensOn()` (PHP) |
| **D2** — marcação em bloco | Cliente marca de uma vez todas as marcações do período restante; ignora D1, nunca a quota mensal nem o período; tudo-ou-nada; só se `plans.allows_bulk_booking = TRUE` | `appointments.booked_in_bulk`; trigger (`BQ007`) |
| **D3** — "mês" | Mês de calendário da data da marcação (coerente com RN05 e os testes 04/08 já existentes) | `date_trunc('month', date)` em `fn_check_subscription_quota()` |
| **D4** — serviços cobertos | A subscrição cobre qualquer serviço do catálogo | Nada a mudar no SQL (a FK composta `barber_id/service_id` já garante a habilitação, RN-S04) |
| **D5** — renovação | v1: cada período paga-se uma vez (Stripe Checkout, modo `payment`); ao passar `end_date`, a subscrição fica `expired` (cron, F8); recorrência automática fica como extensão opcional (F9) | Subscrições novas do seed (8, 9) já seguem este modelo: `end_date` preenchido, não `NULL` |
| **D6** — preços | Mensal 25,00 €, anual 250,00 € (marcadores, editáveis pelo admin) | `subscription_plans` ids 4 e 5 no seed |

## 2. Tabela de códigos de erro (`BQ00x`)

| Código | Regra | Significado |
|---|---|---|
| `BQ001` | RN-S02/RN-S03 | Quota de `cuts_per_month` já atingida no mês da marcação |
| `BQ002` | RN-S06 | A subscrição não está `active` |
| `BQ003` | RN-S06 | A data da marcação está fora de `[start_date, end_date]` |
| `BQ004` | coerência `reviews` (Fase 3, não relacionado com subscrições) | `barber_id` não coincide com o da marcação |
| `BQ005` | coerência `reviews` (idem) | `service_id` não coincide com o da marcação |
| `BQ006` | **D1** (novo) | A janela de marcação do mês ainda não abriu (`booked_in_bulk = FALSE`) |
| `BQ007` | **D2** (novo) | `booked_in_bulk = TRUE` mas o plano tem `allows_bulk_booking = FALSE` |

## 3. Diagrama de estados da subscrição

```mermaid
stateDiagram-v2
    [*] --> pending_payment : compra (Stripe Checkout, F4)
    pending_payment --> active : webhook checkout.session.completed
    pending_payment --> cancelled : checkout expira/cancela (cron 24h, F8)
    active --> suspended : admin suspende
    suspended --> active : admin reativa
    active --> cancelled : cliente/admin cancela
    active --> expired : cron diário, end_date < hoje (F8)
    cancelled --> [*]
    expired --> [*]
```

Só `pending_payment`, `active` e `suspended` contam para RN-S07 ("viva") —
`cancelled` e `expired` libertam a vaga para uma subscrição nova.

## 4. Ponto de situação (F1 concluída)

- `01_schema.sql`, `07_triggers.sql`, `05_vistas.sql`, `03_consultas.sql`
  (Q11), `06_roles.sql`, `02_seed.sql`: concluído e testado.
- `09_testes_subscricoes.sql` (20 casos do plano, 23 `CALL`): **104/104** a
  passar (`run_all.sh` e `run_all.psql`).
- `experiencias/concorrencia/C6/`: concluída — ver
  `docs/fase3/05-concorrencia.md` §C6 e `docs/fase3/execucao_concorrencia.txt`.
- F2–F9 (Laravel: migrations, models, serviço de domínio, Stripe, views,
  admin, cron, testes Pest): por fazer. Sem acesso a `packagist.org` no
  ambiente onde este trabalho foi feito, pelo que o código Laravel tem de
  ser revisto com `composer test` localmente antes do merge.

## Estado da implementação na aplicação Laravel

| Fase | Conteúdo | Estado |
|---|---|---|
| F1 | SQL de referência (`BasedeDados/sql`) | concluída (104/104 testes) |
| F2 | Migrations, enums, models, factories e seeder | concluída (`2026_12_10_1000NN_*`) |
| F3 a F9 | Serviço de marcação, Stripe, UI, admin, comandos | por fazer |

Notas da F2:

- As migrations seguem os nomes do SQL de referência (`monthly_price`, `cuts_per_month`, `subscription_plan_id`, `start_date`, `end_date`), não os do rascunho do plano (`price`, `appointments_per_month`, `starts_on`, `ends_on`).
- O trigger RN05 é carregado de `BasedeDados/sql/07_triggers.sql` (só o bloco "TRIGGER 1"), para existir uma única definição. O trigger de `reviews` não é instalado: o Laravel ainda usa `reviewable` (morph).
- `payments.payer_id` mantém-se (preenchido com o cliente na compra da subscrição); é dívida técnica já registada em `fase2/04-alteracoes-laravel.md`.
- `Appointment.subscription_id` e `booked_in_bulk` não estão no `$fillable`: só o serviço da F3 os define.
