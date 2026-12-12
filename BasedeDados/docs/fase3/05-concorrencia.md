# Concorrência e isolamento (Tarefa 6, enunciado 7.6)

Todas as experiências usam **duas sessões `psql` independentes** contra uma
base de dados dedicada **`barbearia_fase3_c`** (schema + seed + vistas +
roles + trigger), coordenadas com `pg_sleep()` para serem deterministas e
reprodutíveis sem depender de dois terminais abertos à mão. Cada pasta
`experiencias/concorrencia/C*/` tem um `reset.sql` (repõe o estado inicial) e
um `.sql` por sessão. Saída real completa, de uma execução única, em
`docs/fase3/execucao_concorrencia.txt` — nada aqui foi inventado ou copiado de
outra máquina.

Para reproduzir uma experiência (exemplo C1):

```bash
cd BasedeDados/experiencias/concorrencia/C1
psql -d barbearia_fase3_c -f reset.sql
psql -d barbearia_fase3_c -f sessaoA.sql > outA.txt 2>&1 &
psql -d barbearia_fase3_c -f sessaoB.sql > outB.txt 2>&1 &
wait
cat outA.txt outB.txt
```

Para ver bloqueios "ao vivo" com duas sessões reais em dois terminais, basta
abrir `psql -d barbearia_fase3_c` duas vezes e colar os comandos de
`sessaoA.sql`/`sessaoB.sql` manualmente, com uma terceira sessão a correr
`SELECT * FROM pg_stat_activity;` / `SELECT * FROM pg_locks WHERE NOT granted;`
entretanto — é o que `snapshot_locks.sql` (C1) automatiza.

---

## C1 — Duas pessoas marcam o mesmo slot (RN07)

Índice único parcial `uq_appointments_barber_slot (barber_id, date, time)
WHERE status <> 'cancelled'` é o que torna isto possível sem trigger.

### Cenário 1: A faz `COMMIT`

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `INSERT` marcação (barbeiro 2, 2026-12-15 10:00, cliente 6) — sucesso, id 33 | — | A detém a linha ainda não commitada |
| t=0,1s | `SELECT pg_sleep(4)` (segura a transação) | `SELECT pg_sleep(1)` (dá tempo a A arrancar) | |
| t=1,0s | (a dormir) | `BEGIN`; `INSERT` no **mesmo** slot (cliente 7) | B fica bloqueado — confirmado por `pg_stat_activity`: `wait_event_type=Lock`, `wait_event=transactionid`, e por `pg_locks`: uma `transactionid ShareLock` com `granted=f` |
| t=4,0s | `COMMIT` | (ainda bloqueado) | |
| t=4,0s | fim | o `INSERT` de B só agora devolve controlo (~3,0s de espera) → `ERROR: duplicate key value violates unique constraint "uq_appointments_barber_slot"` (`23505`) | B não tem a marcação; `ROLLBACK` |

**Conclusão:** sem o índice único, as duas inserções teriam sido aceites (não
há ali nenhuma verificação); é o índice que faz B esperar pela decisão de A
(ver a fila de espera em `pg_locks`) e falhar a seguir, em vez de aceitar um
duplo agendamento silencioso.

### Cenário 2: A faz `ROLLBACK`

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `INSERT` o mesmo slot — sucesso, id 35 | `SELECT pg_sleep(1)` | |
| t=1,0s | (a dormir) | `BEGIN`; `INSERT` no mesmo slot (cliente 7) → bloqueia | |
| t=4,0s | `ROLLBACK` (desiste) | (ainda bloqueado) | |
| t=4,0s | fim | o `INSERT` de B devolve controlo (~3,0s de espera) com **sucesso** (`INSERT 0 1`) | como A desistiu, o slot "liberta-se" e B consegue a marcação |

**Conclusão:** o resultado depende só de quem decide primeiro ficar com o
slot — exatamente o comportamento pretendido por RN07 (o primeiro commit
"ganha" o slot).

---

## C2 — O último corte da subscrição (RN05) — liga a Tarefa 3 à Tarefa 6

Estado inicial comum às 3 variantes: subscrição 7 (utilizador 12, plano
`cuts_per_month = 2`) com **exatamente 1** marcação coberta em dezembro de
2026 → resta 1 corte de quota. A e B tentam, ao mesmo tempo, marcar **esse**
corte (barbeiro/hora diferentes um do outro, para isolar a corrida da
*quota* da corrida do *slot* já testada em C1).

### C2.1 — `trigger_sem_lock.sql` + `READ COMMITTED`: ambas passam (anomalia)

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t≈0s | `BEGIN`; `INSERT` (barbeiro 2, 09:00) — a função conta `usados=1` (não vê o B, que ainda não correu) → `1 < 2` → aceite, em 2,6 ms | `BEGIN`; `INSERT` (barbeiro 3, 10:00) — conta `usados=1` (não vê o A, ainda não commitado) → aceite, em 3,0 ms | sem `FOR UPDATE`, nenhuma das duas espera pela outra: cada uma vê a mesma "fotografia" desatualizada |
| t≈3s | `COMMIT` | `COMMIT` | as duas committam |
| final | — | — | `SELECT count(*) ... = 3` para uma quota de 2 → **quota ultrapassada** (ver `verificar_quota.sql` na execução) |

### C2.2 — trigger final (`FOR UPDATE`) + `READ COMMITTED`: uma espera, depois é recusada

Nesta execução foi a **Sessão B** quem conseguiu o `PERFORM ... FOR UPDATE`
primeiro (a ordem de chegada ao lock não é garantida — o importante é que
*uma das duas* fica à espera da outra):

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t≈0s | `BEGIN`; `INSERT` → a função tenta `PERFORM ... FOR UPDATE` na subscrição 7 → **bloqueia** | `BEGIN`; `INSERT` → obtém o `FOR UPDATE` primeiro, conta `usados=1` → aceite, em 3,2 ms | A fica à espera (confirmado: o seu `INSERT` demorou 3012 ms, quase exatamente os 3s que B segurou a transação) |
| t≈3s | (ainda bloqueada) | `COMMIT` | liberta o lock da subscrição |
| t≈3s | o `PERFORM FOR UPDATE` de A desbloqueia; agora conta `usados=2` (já vê o commit de B) → `2 >= 2` → `RAISE EXCEPTION` **BQ001** (`RN05: ... ja atingiu a quota`) | fim | A é recusada |
| final | `ROLLBACK` (transação de A estava abortada) | — | `SELECT count(*) = 2` para quota 2 → **quota respeitada** |

### C2.3 — `trigger_sem_lock.sql` + `SERIALIZABLE` (alternativa sem `FOR UPDATE`)

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t≈0s | `BEGIN ISOLATION LEVEL SERIALIZABLE`; `INSERT` (barbeiro 2) → passa a contagem ingénua (`usados=1`), em 2,7 ms | `BEGIN ISOLATION LEVEL SERIALIZABLE`; `INSERT` (barbeiro 3) → passa a contagem ingénua (`usados=1`), em 3,0 ms | tal como em C2.1, nenhuma espera pela outra |
| t≈3s | `COMMIT` → **sucesso** | `COMMIT` → **falha**: `ERROR: could not serialize access due to read/write dependencies among transactions` (`40001`, "Canceled on identification as a pivot") | o motor de verificação de serializабilidade (SSI) do PostgreSQL deteta, só no momento do commit, que as duas transações leram/escreveram dados que se sobrepõem (a mesma contagem de marcações da subscrição 7) |
| final | — | `ROLLBACK` implícito | `SELECT count(*) = 2` para quota 2 → **quota respeitada**, sem precisar de `FOR UPDATE` — mas à custa de a aplicação ter de **repetir** a transação de B |

**Conclusão de C2:** a "fotografia desatualizada" é real e repetível (C2.1);
há duas formas corretas de a evitar — bloqueio explícito no trigger
(`FOR UPDATE`, C2.2, mais previsível: quem perde recebe sempre o mesmo erro de
negócio BQ001) ou isolamento `SERIALIZABLE` (C2.3, mais genérico mas exige que
a aplicação saiba repetir transações que falhem com `40001`). A versão
instalada em produção (`sql/07_triggers.sql`) escolhe a primeira.

---

## C3 — Níveis de isolamento (leitura repetível)

A lê duas vezes "quantas marcações pendentes há hoje" (como Q07/NI07),
enquanto B confirma uma marcação (id 26, pendente) a meio e dá commit.

### `READ COMMITTED` (omissão do PostgreSQL)

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; 1ª leitura: `pendentes = 4` | `SELECT pg_sleep(1)` | |
| t=1,0s | (a dormir) | `BEGIN`; `UPDATE` marcação 26 → `confirmed`; `COMMIT` | |
| t=2,0s | 2ª leitura: `pendentes = 3` | fim | **as duas leituras diferem**: A vê o commit de B a meio da sua própria transação |
| t=2,0s | `COMMIT` | — | |

### `REPEATABLE READ`

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN ISOLATION LEVEL REPEATABLE READ`; 1ª leitura: `pendentes = 4` | `SELECT pg_sleep(1)` | A fixa a sua "fotografia" dos dados já aqui |
| t=1,0s | (a dormir) | `BEGIN`; `UPDATE` marcação 26 → `confirmed`; `COMMIT` | o commit de B acontece normalmente |
| t=2,0s | 2ª leitura: `pendentes = 4` | fim | **as duas leituras são iguais**: A continua a ver a fotografia de t=0, apesar do commit de B |
| t=2,0s | `COMMIT` | — | |

**Conclusão:** para um relatório (como Q07) que precise de números
consistentes do início ao fim, `REPEATABLE READ` evita a "leitura não
repetível"; `READ COMMITTED` é suficiente (e mais barato) quando cada consulta
pode refletir o estado mais recente.

---

## C4 — Atualização concorrente da mesma linha

A e B tentam atualizar a mesma marcação (id 25: `barbeiro 4`, estado inicial
`completed`).

### `READ COMMITTED`: B espera e depois aplica

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `UPDATE` 25 → `confirmed` | `SELECT pg_sleep(1)` | |
| t=1,0s | (a dormir) | `BEGIN`; `UPDATE` 25 → `cancelled` → **bloqueia** | B espera pela linha que A está a segurar |
| t=3,0s | `COMMIT` | o `UPDATE` de B desbloqueia (~2,0s de espera) e aplica-se **sobre o valor já commitado por A** → sucesso | |
| final | — | `COMMIT` | estado final: `cancelled` (o `UPDATE` de B "ganhou", por ser o último a committar) |

### `REPEATABLE READ`: B espera e depois falha com `40001`

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `UPDATE` 25 → `confirmed` | `SELECT pg_sleep(1)` | |
| t=1,0s | (a dormir) | `BEGIN ISOLATION LEVEL REPEATABLE READ`; `UPDATE` 25 → `cancelled` → **bloqueia** | |
| t=3,0s | `COMMIT` | o `UPDATE` de B desbloqueia (~2,0s de espera) mas falha: `ERROR: could not serialize access due to concurrent update` (`40001`) | REPEATABLE READ não deixa B escrever por cima de uma linha que mudou (por outra transação já commitada) depois do início da sua própria transação |
| final | — | `ROLLBACK` | estado final: `confirmed` (só o `UPDATE` de A vingou) |

**Conclusão:** em `READ COMMITTED`, "o último a escrever ganha" sem avisar
ninguém; em `REPEATABLE READ`, a segunda escrita é recusada explicitamente e
a aplicação sabe que tem de repetir (ou avisar o utilizador).

---

## C5 (opcional) — Deadlock

A atualiza a marcação 7 e depois a 8; B atualiza a 8 e depois a 7 (ordem
inversa), ambas a segurar 2 segundos entre os dois passos.

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `UPDATE` 7 → sucesso | `BEGIN`; `UPDATE` 8 → sucesso | cada uma fica com uma linha bloqueada |
| t=2,0s | `UPDATE` 8 → **bloqueia** (B tem-na) | `UPDATE` 7 → **bloqueia** (A tem-na) | espera circular: A espera por B, B espera por A |
| t≈3,0s | (ainda bloqueada) | o detetor de deadlocks do PostgreSQL (corre a cada `deadlock_timeout`, 1s por omissão) escolhe uma vítima: B → `ERROR: deadlock detected` (`40P01`), com a cadeia de espera no `DETAIL` | B é a vítima nesta execução (podia ter sido A; depende de qual o detetor encontra primeiro) |
| t≈3,0s | o `UPDATE` 8 de A desbloqueia (a linha de B já foi libertada pelo abort) → sucesso; `COMMIT` | `ROLLBACK` | |
| final | — | — | estado final: marcações 7 e 8 ambas `confirmed` (só a transação de A vingou) |

**Conclusão:** o PostgreSQL nunca deixa um deadlock bloqueado para sempre —
escolhe sempre uma vítima (aqui, B) ao fim de `deadlock_timeout`; a aplicação
tem de estar preparada para repetir a transação que falhar com `40P01`,
exatamente como com `40001` em C2.3/C4.

---

## C6 (Subscrições v3.1) — 2.ª vs. 3.ª marcação em simultâneo, pós-D1/D2

As subscrições acrescentaram duas verificações novas a `fn_check_subscription_quota()`
(janela D1/`BQ006`, bloco D2/`BQ007`), **depois** do `PERFORM ... FOR UPDATE`
que já existia para RN05. C6 repete o espírito de C2 — não para descobrir
uma anomalia nova, mas para confirmar que o lock continua a proteger a
quota mesmo com a função maior: duas sessões tentam, ao mesmo tempo, o
**último** corte de uma subscrição com `cuts_per_month = 2` (subscrição 9,
utilizador 8, plano Anual), já com 1 corte usado no mês corrente — ou seja,
uma delas vai conseguir a 2.ª marcação e a outra, se tentasse a 3.ª, tem de
ser recusada. Datas relativas a `CURRENT_DATE` (mês corrente), para a
experiência não expirar com o tempo nem cair fora do período da subscrição
nem da janela D1 (o mês corrente tem sempre a janela aberta).

| Passo | Sessão A | Sessão B | Observação |
|---|---|---|---|
| t=0,0s | `BEGIN`; `INSERT` (barbeiro 2, 09:30) — a função bloqueia a linha da subscrição 9 (`FOR UPDATE`), conta `usados=1` → `1 < 2` → aceite, em 3,0 ms | `BEGIN`; `INSERT` (barbeiro 3, 10:30) — tenta bloquear a mesma linha da subscrição 9 → **bloqueia**, à espera de A | o lock de RN05 serializa as duas, mesmo com as verificações novas de D1/D2 a meio da função |
| t=3,0s | `SELECT pg_sleep(3)` a decorrer | (ainda bloqueada, ~2,7s de espera) | |
| t=3,0s | `COMMIT` | o `INSERT` de B só agora continua: conta `usados=2` (já vê o commit de A) → `2 >= 2` → `ERROR: RN05: ... ja atingiu a quota de 2 corte(s)` (`BQ001`) | B nunca vê uma fotografia desatualizada — o lock força-a a esperar pelo resultado de A antes de contar |
| final | fim (marcação criada) | `ROLLBACK` (a transação já estava abortada) | `verificar_quota.sql`: 2 usados, quota 2, **quota_ultrapassada = f** |

**Conclusão:** estender `fn_check_subscription_quota()` com a janela (D1) e o
bloco (D2) não enfraqueceu a proteção de concorrência de RN05 — o
`PERFORM ... FOR UPDATE` continua a ser a primeira coisa que a função faz,
antes de qualquer verificação nova, por isso todas elas (incluindo as novas)
veem sempre o estado já serializado da subscrição. Não foi preciso nenhum
lock adicional para D1/D2: a janela só depende de `CURRENT_DATE` e de
colunas do plano (lidas na mesma `SELECT` já bloqueada), nunca de uma
contagem de linhas de `appointments` que pudesse sofrer a mesma corrida.
