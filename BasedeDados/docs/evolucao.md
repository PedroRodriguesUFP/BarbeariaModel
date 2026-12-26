# Evolução do projeto: v1.0 → v2.0 → v3.0

## v1.0 — Fase 1 (análise e modelação conceptual)

Glossário, requisitos de dados (RD01–RD10), regras de negócio (RN01–RN10),
atores e necessidades de acesso, necessidades de informação e diagrama
Entidade-Associação (notação de Chen). Documento: `docs/fase1.md`. Tag `v1.0`
→ commit `entrega1` (`7520dfb`, 2026-10-23).

## v2.0 — Fase 2 (projeto lógico e implementação)

Mapeamento para o modelo relacional e normalização (`docs/fase2/`), schema
físico PostgreSQL 16 (`sql/01_schema.sql`, 10 tabelas), dados de exemplo
(`sql/02_seed.sql`), 8 consultas (Q01–Q08) e 55 testes de integridade
(`sql/04_testes_integridade.sql`). Correções à Fase 1 registadas em
`docs/fase2/00-correcoes-fase1.md`. Tag `v2.0` → commit `entrega2`
(`500b730`, 2026-11-16).

## v3.0 — Fase 3 (consultas avançadas, controlo de acesso, integridade
ativa, transações, concorrência, desempenho)

### O que mudou na Fase 1 e na Fase 2 (retroativo, com justificação)

- **Naming NI0x vs Q0x** (`docs/fase1.md` §2.4): a secção chamava-se
  "Q01 a Q08" e confundia o nome da necessidade de informação com o nome da
  consulta SQL que a responde. Unificado: necessidade = `NIxx`, consulta =
  `Qxx`, sempre `NIxx → Qxx`.
- **NI09 e NI10** (`docs/fase1.md` §2.4): duas necessidades de acesso que já
  estavam identificadas em §2.3 desde a Fase 1 ("o cliente consulta a
  disponibilidade"; "relatórios de... taxas de ocupação" do gestor) mas nunca
  tinham ganho uma consulta. Implementadas em `sql/03_consultas.sql` como
  Q09/Q10.
- **`sql/01_schema.sql`**: um único índice novo e aditivo,
  `idx_payments_paid_at_paid` (parcial, `payments(paid_at) WHERE
  status='paid'`), justificado com evidência real em
  `docs/fase3/06-desempenho.md` (Tarefa 7). Nada do que já existia em
  `01_schema.sql` foi reescrito ou removido.
- **Limpeza do repositório** (Tarefa 0): remoção de cópias antigas/parciais
  (`sql/` e `docs/fase2/` da raiz, três versões de `fase1.md`,
  `README(1).md`, `02_dados.sql`, `fixes.patch`), reorganização de
  `modelo/` (Chen como modelo final; UML, EA e ER antigo claramente
  identificados), `.mailmap` para unificar as duas identidades Git de cada
  estudante. Tudo confirmado com `git grep` + `diff` antes de cada remoção
  (ver histórico do branch `fase3`).

### O que é novo na Fase 3

| Tarefa | Entregável | Resumo |
|---|---|---|
| 1 | `sql/03_consultas.sql`, `sql/05_vistas.sql` | `HAVING`, CTE+`MAX` (empates), Q09/Q10 novas (`NOT EXISTS`, CTE), datas parametrizadas (`\set`); 4 vistas por necessidade de acesso |
| 2 | `sql/06_roles.sql` | 3 `ROLE` (gestor/barbeiro/cliente), menor privilégio, decisão explícita sobre RLS (opção b) |
| 3 | `sql/07_triggers.sql`, `experiencias/concorrencia/trigger_sem_lock.sql` | trigger RN05 (quota de subscrição, com `FOR UPDATE`) + trigger opcional de coerência de `reviews` |
| 4 | `sql/08_testes_fase3.sql` | 26 testes novos (RN05, coerência, RBAC); 55+26 = 81/81 a passar |
| 5 | `experiencias/transacoes/` (T1–T4) | atomicidade (`BEGIN`/`ROLLBACK` vs autocommit), `SAVEPOINT` |
| 6 | `experiencias/concorrencia/` (C1–C5) | slot (RN07), quota (RN05, liga à Tarefa 3), isolamento (`READ COMMITTED` vs `REPEATABLE READ`), update concorrente, deadlock |
| 7 | `experiencias/desempenho/` | BD sintética (~113 mil `appointments`), índice `payments(paid_at) WHERE status='paid'` (~8,9× mais rápido em Q05), contraexemplo Q08 |
| 8 | `docs/fase3/*`, este ficheiro, READMEs | documentação transversal e entrega |

### Feedback do docente (v1.0 e v2.0)

> **AINDA POR PREENCHER — ação do grupo antes da entrega final.** Esta
> secção não foi escrita por ninguém de fora do grupo: só o Pedro e o Gui
> sabem o que o docente disse de facto em cada entrega, por isso tem de ser
> preenchida por vocês, não inventada. Para cada ponto que o docente tenha
> levantado na correção de v1.0 ou v2.0 (mesmo que só oralmente ou numa
> nota curta), acrescentem uma linha à tabela: o ponto em si, se foi
> tratado (sim/não/parcial) e onde (ficheiro/secção). Se não houver
> feedback qualitativo registado nalguma das entregas, digam isso mesmo
> em vez de deixar em branco ("sem feedback registado para v1.0").

| Entrega | Ponto levantado pelo docente | Tratado? | Onde |
|---|---|---|---|
| v1.0 | Sem feedback qualitativo do docente registado no repositório. | Não aplicável | — |
| v2.0 | Sem feedback qualitativo do docente registado no repositório. | Não aplicável | — |

### Decisões de escala (para que a avaliação as encontre explicadas)

- **Dados sintéticos da Tarefa 7**: o enunciado pede "um volume de dados
  significativamente superior ao utilizado nos testes funcionais" (7.7), sem
  fixar um número. Geraram-se ~113 mil `appointments` (contra dezenas no seed
  funcional), o suficiente para o otimizador escolher `Seq Scan` numa tabela
  grande quando não há índice para um filtro seletivo (Seq Scan → Index Scan),
  com geração e medição a correrem em segundos em máquinas normais.
- **Triggers não implementados**: dos 5 candidatos identificados na Fase 2
  (`docs/fase2/01-mapeamento-relacional.md` §4), só 2 foram implementados
  (RN05 obrigatório; coerência de `reviews`, opcional). Os outros 3
  (sobreposição por duração, horário de trabalho/bloqueios, transições de
  estado) ficam por implementar nesta entrega — o próprio enunciado da
  Tarefa 3 pede para só se construir o que os dois estudantes souberem
  defender em detalhe, e para não inventar regras.
- **RLS**: não implementado (opção (b), ver `docs/fase3/02-vistas-e-roles.md`
  §2, nota RLS).

## v3.1 — Subscrições mensal/anual

Extensão pedida fora do enunciado académico original: plano mensal/anual de
subscrição (2 marcações/mês, qualquer barbeiro habilitado), janela de
marcação de 15 dias (D1) e marcação em bloco (D2). Plano de implementação:
`PLANO-SUBSCRICOES.md` (8 dez 2026). Decisões D1–D6 e divergências
encontradas entre o plano e o repositório real: `docs/fase3/07-subscricoes.md`.

| Parte | Entregável | Resumo |
|---|---|---|
| F1 (SQL, concluída) | `sql/01_schema.sql`, `07_triggers.sql`, `05_vistas.sql` (Q11 + `v_subscription_usage`), `06_roles.sql`, `02_seed.sql`, `09_testes_subscricoes.sql` | `billing_period`, `booking_window_days`, `allows_bulk_booking`, `booked_in_bulk`; trigger RN05 estendido com janela (`BQ006`) e bloco (`BQ007`); 20 testes novos (104/104 no total; 106/106 com S21a-b da F5) |
| F1 (concorrência) | `experiencias/concorrencia/C6/` | Confirma que o `FOR UPDATE` de RN05 continua a serializar a quota depois da extensão D1/D2 |
| F2–F9 (Laravel) | — | Concluído: migrations, models, `SubscriptionBookingService`, Stripe Checkout, views Blade, admin, cron (`subscriptions:expire`/`subscriptions:notify-window`), 58 testes Pest. Detalhe e notas de implementação em `docs/fase3/07-subscricoes.md` (atualizado por último; esta tabela só regista o estado inicial da F1/SQL). |
