# Rastreabilidade v3.0 (Tarefa 8.1)

Este documento **estende** a matriz de `docs/fase2/01-mapeamento-relacional.md`
§4 (não a duplica): só lista o que é novo na Fase 3. Para as 55 regras e
testes da Fase 2, ver o documento original.

## 1. Regra de negócio → mecanismo → teste

| Regra | Mecanismo (Fase 3) | Porque não bastava `CHECK`/FK | Testes (`08_testes_fase3.sql`) |
|---|---|---|---|
| RN05 quota de subscrição (imposição, não só cálculo) | Trigger `trg_check_subscription_quota` / `fn_check_subscription_quota()` (`sql/07_triggers.sql`) | Precisa de **contar linhas de `appointments`** agrupadas por subscrição e por mês — um `CHECK` só vê a própria linha, uma FK só verifica existência | 8 testes: quota ok, quota excedida (BQ001), cancelamento liberta quota, mover de mês (ok e excede), subscrição inativa (BQ002), data fora do período (BQ003), marcação sem subscrição não afetada |
| Coerência `reviews.barber_id`/`service_id` com a marcação (`appointment_id`) | Trigger opcional `trg_check_review_coherence` / `fn_check_review_coherence()` (`sql/07_triggers.sql`) | Precisa de **comparar colunas entre duas tabelas** (`reviews` e `appointments`) — nem `CHECK` nem FK comparam colunas de tabelas diferentes | 3 testes: `barber_id` não coincide (BQ004), `service_id` não coincide (BQ005), avaliação coerente (aceite) |

### Candidatos de Fase 2 que ficaram por implementar (decisão explícita desta entrega)

A Fase 2 (`docs/fase2/01-mapeamento-relacional.md`, "Regras que o SQL
declarativo não cobre") tinha identificado mais três candidatos a trigger:
sobreposição de marcações por duração, marcação dentro de `working_hours` e
fora de `schedule_blocks`, e transições válidas de estado
(`pending → confirmed → completed`). **Não foram implementados nesta
entrega** — o próprio enunciado avisa para só os construir "se os dois
[estudantes] o souberem defender" e para não inventar regras só para mostrar
mecanismo. Ficam identificados aqui para uma eventual iteração futura, e não
como pendências escondidas.

## 2. Necessidade de informação → consulta/vista

| Necessidade (`docs/fase1.md` §2.4) | Consulta/vista | Construções novas na v3.0 | Resultado real |
|---|---|---|---|
| NI01 barbeiros mais bem avaliados | Q01 (`sql/03_consultas.sql`) | `HAVING COUNT(*) >= N` | `docs/fase3/01-consultas.md` |
| NI02 ocupação e volume por barbeiro | Q02 | — (inalterada da Fase 2) | idem |
| NI03 adesão a subscrições | Q03 | CTE + subconsulta `MAX` (trata empates) | idem |
| NI04 saldo de cortes de cliente | Q04; **vista `v_saldo_cortes`** | — | idem |
| NI05 receita por origem | Q05; **vista `v_receitas_mensais`** | — | idem |
| NI06 serviços mais requisitados | Q06 | — | idem |
| NI07 agenda pendente do dia | Q07 | — | idem |
| NI08 taxa de cancelamentos | Q08 | — | idem |
| **NI09** horários livres de um barbeiro num dia *(nova v3.0)* | **Q09** | `generate_series` + 2× `NOT EXISTS` | idem |
| **NI10** taxa de ocupação por barbeiro na semana *(nova v3.0)* | **Q10** | CTE + `LEFT JOIN` | idem |
| ver barbeiros/catálogo sem conta (cliente/visitante) | **vista `v_barbeiros_publico`** | — | `docs/fase3/02-vistas-e-roles.md` |
| ver a agenda sem `payments` (barbeiro) | **vista `v_agenda_barbeiro`** | — | idem |

## 3. Ator → necessidade de acesso → ROLE → privilégio → teste

| Ator (`docs/fase1.md` §2.3) | Necessidade de acesso | ROLE | Privilégio | Teste (`08_testes_fase3.sql`) |
|---|---|---|---|---|
| Gestor/Admin | gerir utilizadores/catálogo/planos | `gestor_role` | `INSERT/UPDATE` em `users, services, service_user, subscription_plans` | (ver nota¹) |
| Gestor/Admin | auditar receitas/transações | `gestor_role` | `SELECT` em tudo (incl. `payments`) | RBAC-gestor: "audita os pagamentos" (aceite) |
| Gestor/Admin | nunca apagar histórico de pagamentos | `gestor_role` | **sem** `DELETE` em `payments` | RBAC-gestor: "tenta apagar um pagamento" (42501) |
| Barbeiro | confirmar/concluir as suas marcações | `barbeiro_role` | `UPDATE (status)` em `appointments` | RBAC-barbeiro: "confirma o estado" (aceite) |
| Barbeiro | **não** alterar dados da marcação além do estado | `barbeiro_role` | sem `UPDATE` noutras colunas | RBAC-barbeiro: "tenta mudar a data" (42501) |
| Barbeiro | ver a sua agenda | `barbeiro_role` | `SELECT` em `v_agenda_barbeiro` | (usada nos restantes testes de agenda) |
| Barbeiro | gerir o seu horário/bloqueios | `barbeiro_role` | `INSERT/UPDATE` em `working_hours`, `schedule_blocks` | RBAC-barbeiro: "acrescenta um período" (aceite) |
| Barbeiro | **sem** acesso a dados pessoais/financeiros de outros | `barbeiro_role` | sem acesso a `users.password`, `payments`, `subscriptions` | RBAC-barbeiro: "tenta ler a password" / "ler payments" / "ler subscriptions" (42501 nos 3) |
| Cliente/visitante | ver barbeiros e catálogo sem conta | `cliente_role` | `SELECT` em `v_barbeiros_publico`, `services` | RBAC-cliente: "lê o catálogo público" (aceite) |
| Cliente | marcar e avaliar | `cliente_role` | `INSERT` em `appointments`, `reviews` | RBAC-cliente: "marca um serviço" (aceite) |
| Cliente | ver o seu saldo de cortes | `cliente_role` | `SELECT` em `v_saldo_cortes` | (ver `02-vistas-e-roles.md`) |
| Cliente | **não** alterar o catálogo nem ver pagamentos de terceiros | `cliente_role` | sem `UPDATE` em `services`, sem `SELECT` em `payments` | RBAC-cliente: "tenta alterar o preço" / "ler payments" (42501 nos 2) |

¹ Os privilégios de `INSERT/UPDATE` do gestor em `users/services/service_user/
subscription_plans` não têm teste dedicado em `08_testes_fase3.sql` (o
enunciado pede, por papel, pelo menos um par aceite/recusado — já coberto
pelos testes de auditoria/DELETE acima); ficam concedidos e documentados em
`sql/06_roles.sql` e `docs/fase3/02-vistas-e-roles.md`.

## 4. Resumo dos testes (execução real)

`run_all.sh` corre `04_testes_integridade.sql` (55 testes, Fase 2) e
`08_testes_fase3.sql` (23 testes, Fase 3): **78/78 a passar** — ver
`docs/fase3/execucao_postgres16.txt` (Tarefa 8.4) para a execução completa em
base limpa.
