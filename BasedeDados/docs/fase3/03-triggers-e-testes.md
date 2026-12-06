# Triggers e testes (Tarefas 3 e 4, enunciado 7.3/7.4)

## 1. Trigger obrigatório: quota de subscrição (RN05)

`fn_check_subscription_quota()` / `trg_check_subscription_quota`
(`sql/07_triggers.sql`): `BEFORE INSERT OR UPDATE OF subscription_id, status,
date ON appointments`, só quando `NEW.subscription_id IS NOT NULL AND
NEW.status <> 'cancelled'`.

**Porque não bastava `CHECK` nem FK:** a regra ("nº de marcações cobertas e
não canceladas desta subscrição, no mês de `NEW.date`, < `cuts_per_month`")
precisa de **contar linhas de `appointments`** agrupadas por subscrição e por
mês. Um `CHECK` só vê os valores da própria linha a inserir/atualizar; uma FK
só verifica a existência de uma linha noutra tabela, nunca uma contagem. É
exatamente o que `docs/fase2/01-mapeamento-relacional.md` §4 já tinha
identificado como não-declarativo.

**Concorrência:** a função começa por `PERFORM 1 FROM subscriptions WHERE id
= NEW.subscription_id FOR UPDATE`, serializando as marcações da mesma
subscrição — sem isto, duas sessões a marcar o último corte em simultâneo
passavam as duas (ver `docs/fase3/05-concorrencia.md`, experiência C2, com
anomalia real demonstrada e corrigida).

## 2. Trigger opcional: coerência de `reviews`

`fn_check_review_coherence()` / `trg_check_review_coherence`: garante que
`reviews.barber_id`/`service_id`, quando preenchidos, coincidem com o
barbeiro/serviço da marcação indicada em `reviews.appointment_id` (pendência
identificada em `docs/fase2/00-correcoes-fase1.md`). Também não é declarativo
pelo mesmo motivo — exige comparar colunas de **duas tabelas diferentes**
(`reviews` e `appointments`), o que nem `CHECK` nem FK fazem.

## 3. Resultados dos testes (execução real, `08_testes_fase3.sql`)

**26/26 a passar** (mais os 55/55 de `04_testes_integridade.sql`, inalterados
— total 81/81, ver `docs/fase3/execucao_postgres16.txt`):

| # | Regra/necessidade | Teste | Esperado | Observado |
|---|---|---|---|---|
| 1 | RN05 | marcação coberta dentro da quota (sub. 4, 1/2 usados) | aceite | aceite ✅ |
| 2 | RN05 | marcação que excede a quota (sub. 1, já 4/4) | BQ001 | BQ001 ✅ |
| 3 | RN05 | cancelamento liberta quota (sub. 1) | aceite | aceite ✅ |
| 4 | RN05 | mover marcação para mês com quota livre (out.→nov.) | aceite | aceite ✅ |
| 5 | RN05 | mover marcação para mês já cheio (set.→out., sub. 2) | BQ001 | BQ001 ✅ |
| 6 | RN05 | subscrição não ativa (sub. 6, suspensa) | BQ002 | BQ002 ✅ |
| 7 | RN05 | data fora do período da subscrição (sub. 7) | BQ003 | BQ003 ✅ |
| 8 | RN05 | marcação sem subscrição não é afetada | aceite | aceite ✅ |
| 9 | coerência reviews | `barber_id` não coincide (marcação 7) | BQ004 | BQ004 ✅ |
| 10 | coerência reviews | `service_id` não coincide (marcação 7) | BQ005 | BQ005 ✅ |
| 11 | coerência reviews | avaliação coerente | aceite | aceite ✅ |
| 12 | RBAC barbeiro | confirma estado da marcação (coluna `status`) | aceite | aceite ✅ |
| 13 | RBAC barbeiro | tenta mudar a `date` | 42501 | 42501 ✅ |
| 14 | RBAC barbeiro | tenta `SELECT password` | 42501 | 42501 ✅ |
| 15 | RBAC barbeiro | tenta ler `payments` | 42501 | 42501 ✅ |
| 16 | RBAC barbeiro | tenta ler `subscriptions` | 42501 | 42501 ✅ |
| 17 | RBAC barbeiro | acrescenta período ao horário | aceite | aceite ✅ |
| 18 | RBAC cliente | lê `v_barbeiros_publico` | aceite | aceite ✅ |
| 19 | RBAC cliente | tenta `UPDATE services` | 42501 | 42501 ✅ |
| 20 | RBAC cliente | marca um serviço | aceite | aceite ✅ |
| 21 | RBAC cliente | tenta ler `payments` | 42501 | 42501 ✅ |
| 22 | RBAC gestor | tenta `DELETE FROM payments` | 42501 | 42501 ✅ |
| 23 | RBAC gestor | audita `payments` (`SELECT`) | aceite | aceite ✅ |
| 24 | RBAC gestor | cria um serviço (`INSERT` em `services`) | aceite | aceite ✅ |
| 25 | RBAC gestor | atualiza o preço de um plano (`UPDATE` em `subscription_plans`) | aceite | aceite ✅ |
| 26 | RBAC gestor | tenta `UPDATE appointments` | 42501 | 42501 ✅ |

## 4. Padrão dos testes

Mesmo padrão do `04_testes_integridade.sql` (`pg_temp.t(regra, teste, sql,
esperado)`, tudo dentro de `BEGIN ... ROLLBACK`), com dois ajustes:

- **`pg_temp.t`** ganhou um *fallback*: quando a exceção não tem
  `CONSTRAINT_NAME` nem `COLUMN_NAME` (caso de um `RAISE EXCEPTION` num
  trigger, ou de um erro de privilégio), o "observado" passa a ser só o
  `SQLSTATE` (ex. `BQ001`, `42501`).
- **`pg_temp.t_role`** (novo): faz `SET LOCAL ROLE`, tenta a operação, e
  devolve sempre a sessão a `postgres` (`RESET ROLE`), mesmo em caso de
  erro — necessário porque `pg_temp.t` sozinho não mudava de utilizador.
