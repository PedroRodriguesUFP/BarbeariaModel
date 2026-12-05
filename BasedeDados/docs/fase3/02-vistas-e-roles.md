# Vistas e papéis (ROLE) — Tarefas 1 (vistas) e 2, enunciado 7.1/7.2

## 1. Vistas de consulta (`sql/05_vistas.sql`)

| Vista | Necessidade de acesso (`docs/fase1.md` §2.3) | Base | Confirmação real |
|---|---|---|---|
| `v_barbeiros_publico` | Cliente/visitante: ver barbeiros e catálogo **sem** dados pessoais | `users` + `service_user` + `services` | devolve `nome, biografia, servico, preco, duracao_minutos, categoria` — sem `email`, `telefone` nem `password` (conferido por inspeção das colunas da vista) |
| `v_agenda_barbeiro` | Barbeiro: ver a sua agenda sem aceder a `payments` | `appointments` + `services` + `users` | devolve `marcacao_id, barbeiro_id, data, hora, servico, cliente, estado` — nenhuma coluna de `payments` |
| `v_saldo_cortes` | Cliente (ver o seu saldo) e Gestor (auditar quotas) — baseada em Q04/NI04 | `subscriptions` + `users` + `subscription_plans` + `appointments` | usa `CURRENT_DATE` (não `\set hoje` como Q04, porque uma vista corre sempre no "agora" real do servidor); testada e devolve `quota`/`cortes_usados`/`cortes_disponiveis` corretos para o mês corrente |
| `v_receitas_mensais` | Gestor/Auditor: receita avulso vs mensalidade, todos os meses — baseada em Q05/NI05 | `payments` | devolve uma linha por mês × origem; ver `docs/fase3/01-consultas.md` para os valores |

## 2. Papéis (`sql/06_roles.sql`)

Três `ROLE`, um por ator da Fase 1, criados de forma idempotente
(`DO $$ ... IF NOT EXISTS ...`). Menor privilégio: `REVOKE ALL ON ALL TABLES
IN SCHEMA public FROM PUBLIC` primeiro, depois só o necessário.

| ROLE | Privilégio concedido | Porquê |
|---|---|---|
| `gestor_role` | `SELECT` em todas as tabelas | auditoria (necessidade "relatórios... receitas") |
| `gestor_role` | `INSERT, UPDATE` em `users, services, service_user, subscription_plans` | gerir contas, catálogo, habilitações, planos |
| `gestor_role` | **sem** `DELETE` em `payments` (nunca concedido; `REVOKE` explícito e redundante só para documentar a decisão) | um recibo/pagamento é histórico, nunca se apaga |
| `barbeiro_role` | `SELECT` em `v_agenda_barbeiro` | ver a sua agenda |
| `barbeiro_role` | `SELECT` em `reviews` (tabela inteira — ver nota RLS abaixo) | ver avaliações |
| `barbeiro_role` | `SELECT (id, barber_id)` + `UPDATE (status)` em `appointments` | confirmar/concluir marcações, sem poder mudar `date`/`time`/cliente |
| `barbeiro_role` | `INSERT, UPDATE` em `working_hours`, `schedule_blocks` | gerir o seu horário e bloqueios |
| `barbeiro_role` | **sem** acesso a `users.password`, `payments`, `subscriptions` | dados pessoais/financeiros de outros |
| `cliente_role` | `SELECT` em `v_barbeiros_publico`, `services`, `v_saldo_cortes` | ver barbeiros, catálogo, o seu saldo |
| `cliente_role` | `INSERT` em `appointments`, `reviews` | marcar e avaliar |

### Nota RLS (Row Level Security)

"O cliente só vê os **seus** dados" (e, simetricamente, "o barbeiro só vê as
**suas** avaliações") exigiria `CREATE POLICY` por `customer_id`/`barber_id`.
É uma funcionalidade fora do mínimo do enunciado (7.2), e optou-se
explicitamente pela opção **(b)**: a aplicação Laravel é responsável por
filtrar sempre por "utilizador autenticado" nas suas próprias queries;
`cliente_role` e `barbeiro_role` só recebem acesso direto a dados não
pessoais (catálogo, vistas agregadas) ou a dados de leitura ampla mas não
sensível (`reviews`, que não tem e-mail/password). Esta foi a decisão dos
dois estudantes por não quererem introduzir um mecanismo (RLS) que não
dominassem o suficiente para defender linha a linha na defesa individual —
exatamente o critério que o próprio enunciado sugere para decidir entre (a)
e (b).

## 3. Testes (`08_testes_fase3.sql`, execução real)

12 testes RBAC com `SET LOCAL ROLE`/`RESET ROLE`, um par aceite/recusado por
privilégio relevante — **23/23 testes da Fase 3 a passar** (ver
`docs/fase3/03-triggers-e-testes.md` para o quadro completo e
`docs/fase3/execucao_postgres16.txt` para a execução de ponta a ponta).
