# Transações (Tarefa 5, enunciado 7.5)

Todas as experiências correm em `BasedeDados/experiencias/transacoes/`, contra uma
base de dados dedicada **`barbearia_fase3_tx`** (mesmo schema + seed + vistas +
roles + trigger da Fase 3), para não interferir com `barbearia` nem com as
experiências de concorrência/desempenho. Saída real completa (PostgreSQL 16,
`psql`) em `docs/fase3/execucao_transacoes.txt`.

Para reproduzir do zero:

```bash
dropdb --if-exists barbearia_fase3_tx && createdb barbearia_fase3_tx
psql -d barbearia_fase3_tx -v ON_ERROR_STOP=1 -f sql/01_schema.sql
psql -d barbearia_fase3_tx -v ON_ERROR_STOP=1 -f sql/02_seed.sql
psql -d barbearia_fase3_tx -v ON_ERROR_STOP=1 -f sql/05_vistas.sql
psql -d barbearia_fase3_tx -v ON_ERROR_STOP=1 -f sql/06_roles.sql
psql -d barbearia_fase3_tx -v ON_ERROR_STOP=1 -f sql/07_triggers.sql
psql -d barbearia_fase3_tx -f experiencias/transacoes/T1_atomicidade_marcacao_pagamento.sql
psql -d barbearia_fase3_tx -f experiencias/transacoes/T2_contratar_subscricao_mensalidade.sql
psql -d barbearia_fase3_tx -f experiencias/transacoes/T3_sucesso_commit.sql
psql -d barbearia_fase3_tx -f experiencias/transacoes/T4_savepoint_rollback_parcial.sql
```

---

## T1 — Atomicidade: marcação avulsa + pagamento como unidade

- **Objetivo.** Mostrar que, dentro de uma transação, o falhanço do 2º passo
  (pagamento) desfaz também o 1º (marcação) — não fica marcação órfã. E, por
  contraste, mostrar que em **autocommit** (sem `BEGIN`) isso NÃO acontece: cada
  instrução é a sua própria transação e a marcação fica gravada sozinha.
- **Estado inicial.** 32 marcações, 19 pagamentos (ver execução); cliente 6, par
  (barbeiro 3, serviço 1) habilitado; slots `2026-12-10 09:00` e `09:30` livres.
- **Passos (Parte 1, com `BEGIN`).**
  1. `INSERT appointments` (válido) → sucesso, id 33.
  2. `INSERT payments` com `method = 'bitcoin'` (não está na lista de
     `ck_payments_method`) → **falha de propósito**.
  3. Qualquer instrução seguinte falha com `current transaction is aborted`.
  4. `ROLLBACK`.
- **Esperado.** Nenhuma das duas linhas fica gravada.
- **Observado** (`execucao_transacoes.txt`, linhas 21-31): o passo 2 falha com
  `23514 ck_payments_method`; a tentativa seguinte confirma o aborto da
  transação; depois do `ROLLBACK`, `marcacoes_depois_rollback = 32` (igual ao
  inicial) e `marcacao_orfa_existe = 0`. ✅ Confirma atomicidade.
- **Passos (Parte 2, autocommit).** As mesmas duas instruções, sem `BEGIN`, a
  horas `09:30`.
- **Esperado.** A marcação (passo 1) persiste mesmo o pagamento (passo 2)
  falhando — porque cada instrução commitou sozinha.
- **Observado** (linhas 33-53): depois do erro em `payments`, `marcacoes_total`
  sobe para 33 e a consulta devolve a marcação 34 (`status = pending`), com
  `pagamentos_para_esta_marcacao = 0`. A marcação ficou **órfã**: existe, mas
  nunca será paga, e nada na BD o assinala como anómalo.
- **Estado final.** O script apaga a marcação 34 (limpeza, não faz parte da
  demonstração em si) para a BD ficar pronta para a próxima execução.
- **Conclusão.** A atomicidade não é um "extra": sem `BEGIN...COMMIT/ROLLBACK`
  à volta de "marcação + pagamento", um erro de validação do pagamento deixa o
  sistema num estado inconsistente (marcação sem pagamento associado, sem
  qualquer sinal de erro para quem consulta só a tabela `appointments`).

## T2 — Contratar subscrição + mensalidade, violando RN08

- **Objetivo.** RN08 (`uq_one_active_subscription_per_user`, declarativa) já
  impede duas subscrições `active` para o mesmo utilizador; esta experiência
  mostra que, por ser tudo uma transação, o pagamento da mensalidade **também**
  não fica gravado quando a subscrição que lhe daria origem não existe.
- **Estado inicial.** Utilizador 5 (João Silva) já tem a subscrição 1,
  `active`; 7 subscrições e 19/21 pagamentos no total (ver execução).
- **Passos.**
  1. `BEGIN`.
  2. `INSERT subscriptions` para o utilizador 5, `status = 'active'` → **falha**
     logo aqui (RN08).
  3. `INSERT payments` associado → nunca chega a ser avaliado com sucesso
     (transação já abortada).
  4. `ROLLBACK`.
- **Esperado.** Nada fica gravado: nem a segunda subscrição, nem o pagamento.
- **Observado** (linhas 90-97 de `execucao_transacoes.txt`): erro
  `23505 uq_one_active_subscription_per_user` no passo 2, seguido do esperado
  `current transaction is aborted` no passo 3; depois do `ROLLBACK`,
  `subscricoes_totais_depois = 7` e `pagamentos_depois` sem alteração.
- **Conclusão.** O mesmo princípio de T1, agora para RN08: a transação garante
  que "contratar subscrição" é uma operação tudo-ou-nada, mesmo quando o que
  falha é a própria regra declarativa (não algo "externo" como o método de
  pagamento).

## T3 — Caso com sucesso (`COMMIT`), para contraste

- **Objetivo.** A mesma unidade de T1 ("marcação + pagamento"), mas com os
  dois passos válidos — para mostrar o caminho feliz e servir de contraste.
- **Estado inicial.** Cliente 9 (Sofia Almeida), barbeiro 4, serviço 4 (par
  habilitado), slot `2026-12-11 11:00` livre.
- **Passos.** `BEGIN`; `INSERT appointments` (válido, id 35); `INSERT payments`
  (válido, `method='cash'`, `status='paid'`, id 22); `COMMIT`.
- **Esperado.** As duas linhas ficam gravadas e ligadas uma à outra.
- **Observado** (linhas 130-141): `marcacoes_depois = 33` (+1),
  `pagamentos_depois = 20` (+1); o `SELECT` final com `JOIN` devolve a
  marcação 35 já com o pagamento 22 (`paid`, €10.00) associado.
- **Conclusão.** Sem nenhuma anomalia a reportar: é o comportamento normal de
  uma transação bem-sucedida, documentado aqui só para dar o contraste
  "antes/depois" com T1 e T2.

## T4 (opcional) — `SAVEPOINT`: rollback parcial dentro de uma transação

- **Objetivo.** Ao contrário de T1 (erro aborta a transação inteira), mostrar
  que um `SAVEPOINT` permite desfazer **só** o passo que falhou e continuar a
  mesma transação até ao `COMMIT`.
- **Estado inicial.** Cliente 11 (Diogo Rocha) e barbeiro 2 sem nada marcado em
  `2026-12-12`.
- **Passos.**
  1. `BEGIN`.
  2. Passo A (válido): Diogo Rocha marca com o barbeiro 2, `10:00` → sucesso,
     id 36.
  3. `SAVEPOINT antes_do_passo_b`.
  4. Passo B (inválido de propósito): o barbeiro Tiago Costa (id 2) tenta
     marcar consigo próprio (`customer_id = barber_id = 2`) → viola
     `ck_appointments_customer_not_barber` (RN09) → **falha**.
  5. `ROLLBACK TO SAVEPOINT antes_do_passo_b` — desfaz só o passo B; a
     transação volta a estar "viva".
  6. `INSERT payments` do passo A → sucesso, id 23.
  7. `COMMIT`.
- **Esperado.** O passo A e o seu pagamento ficam gravados; o passo B nunca
  existiu; nenhum erro de "transação abortada" impede o passo 6.
- **Observado** (linhas 160-173): depois do erro do passo B (`23514
  ck_appointments_customer_not_barber`) e do `ROLLBACK TO SAVEPOINT`, o
  `INSERT payments` do passo A corre sem problema e o `COMMIT` é bem-sucedido;
  no estado final, a marcação 36 existe, tem 1 pagamento associado, e
  `marcacao_b_existe = 0`.
- **Conclusão.** `SAVEPOINT`/`ROLLBACK TO SAVEPOINT` dão um controlo mais fino
  do que `BEGIN`/`ROLLBACK`: úteis quando uma transação tem vários passos
  independentes e um erro pontual (por exemplo, numa importação em lote) não
  deve obrigar a refazer tudo desde o início.
