# Desempenho e índices (Tarefa 7, enunciado 7.7)

## 1. Dados sintéticos

Base dedicada **`barbearia_perf`**, criada só com `sql/01_schema.sql` (schema
puro, sem seed funcional) e depois povoada por
`experiencias/desempenho/gerar_dados_sinteticos.sql` — determinístico
(`SELECT setseed(0.42)`), com `generate_series`/`random()`, respeitando todas
as restrições **por construção** (não por tentativa-erro): slots únicos por
barbeiro (cada combinação barbeiro×dia×slot aparece no máximo uma vez, antes
mesmo de qualquer filtro), pares (barbeiro,serviço) sempre tirados dos
serviços em que esse barbeiro está habilitado, `customer_id` sempre de um
cliente (nunca de um barbeiro), `paid_at` só quando `status='paid'`.

**Nota de escala.** O enunciado (7.7) pede "um volume de dados
significativamente superior ao utilizado nos testes funcionais", sem fixar
um número; gerou-se ~113 mil `appointments` — decisão desta entrega,
documentada também em `docs/evolucao.md`. O volume gerado é
"significativamente superior" ao do seed funcional (dezenas de linhas) e é
mais do que suficiente para que o otimizador do PostgreSQL escolha `Seq Scan`
sobre uma tabela grande quando não há índice para um filtro seletivo — que é
o único objetivo desta tarefa — correndo em segundos em vez de minutos.

| Tabela | Linhas geradas |
|---|---|
| `users` | 5 016 (1 admin + 15 barbeiros + 5 000 clientes) |
| `services` | 10 |
| `service_user` | 53 |
| `working_hours` | 90 |
| `subscription_plans` | 3 |
| `subscriptions` | 752 |
| **`appointments`** | **113 191** |
| **`payments`** | **86 585** |
| **`reviews`** | **17 052** |

Reprodução: `./run_desempenho.sh` (a partir de `BasedeDados/`) faz tudo —
recria `barbearia_perf`, gera os dados, mede Q01–Q10 sem índices novos, mede
Q05 antes/depois do índice escolhido, e corre o contraexemplo de Q08. Saídas
reais em `experiencias/desempenho/*.txt`.

## 2. Q01–Q10 sem nenhum índice novo (evidência, não suposição)

`EXPLAIN (ANALYZE, BUFFERS)` a todas, no estado "de fábrica" do schema (ver
`experiencias/desempenho/saida_sem_indices.txt`):

| Consulta | Tempo de execução | Plano | Observação |
|---|---|---|---|
| Q01 (NI01) | 1,97 ms | Index Scan (`uq_reviews_appointment_barber`) | índice da RN10 já restringe a ~metade de `reviews`; `created_at` fica como `Filter` residual |
| Q02 (NI02) | 10,62 ms | Seq Scan em `appointments` | filtro seletivo (mês + status), mas valor absoluto ainda baixo |
| Q03 (NI03) | 0,32 ms | — | `subscriptions`/`subscription_plans` são pequenas |
| Q04 (NI04) | 2,06 ms | — | idem |
| **Q05 (NI05)** | **6,44 ms** | **Seq Scan em `payments`, `Rows Removed by Filter: 83527`** | **candidato escolhido — ver §3** |
| Q06 (NI06) | 21,60 ms | Seq Scan em `appointments` (36% das linhas servem) | pouco seletivo; ver §4 |
| Q07 (NI07) | 0,86 ms | Bitmap Index Scan (`idx_appointments_barber_date`) | já usa um índice existente — ver §3.1 |
| **Q08 (NI08)** | **44,77 ms** | **Parallel Seq Scan em `appointments` (100% das linhas, sem filtro)** | **contraexemplo — ver §4** |
| Q09 (NI09) | 0,14 ms | — | só 1 barbeiro, 1 dia |
| Q10 (NI10) | 1,34 ms | — | agrega só 15 barbeiros |

## 3. Índice escolhido: `payments (paid_at) WHERE status = 'paid'`

**Porquê Q05 e não Q07/Q01** (os outros dois candidatos do enunciado):

- **Q07** já é resolvida com um índice **existente**
  (`idx_appointments_barber_date`, criado na Fase 2 para RN07): o PostgreSQL
  consegue usá-lo em `Bitmap Index Scan` com `Index Cond` sobre `date`
  mesmo sem filtrar por `barber_id`, porque é mais barato do que varrer a
  tabela toda. `Rows Removed by Filter` é só 122 (muito pouco). **Decisão:
  não acrescentar índice — os dados mostram que já não é preciso.**
- **Q01** já aproveita, por acidente feliz, o índice único parcial de RN10
  (`uq_reviews_appointment_barber`), que à partida só serve para impedir
  duas avaliações da mesma marcação ao mesmo barbeiro — mas, por ser
  parcial (`WHERE barber_id IS NOT NULL`), já corta a tabela a cerca de
  metade antes do filtro por `created_at`. 1,97 ms já é rápido. **Decisão:
  não acrescentar índice dedicado a `reviews.created_at`** — seria o tipo de
  índice "só para mostrar" que o enunciado pede para evitar, sem evidência
  de benefício que o justifique.
- **Q05** é o único dos três que mostra mesmo o padrão-livro do enunciado:
  `Seq Scan` sobre `payments` (86 585 linhas), filtro de `status='paid' AND
  paid_at BETWEEN ...` muito seletivo (mantém 3 058, remove 83 527 — 96,5%
  da tabela), e nenhum índice existente ajuda (os dois índices de `payments`
  são por `appointment_id`/`subscription_id`, não por `paid_at`).

```sql
CREATE INDEX idx_payments_paid_at_paid ON payments (paid_at) WHERE status = 'paid';
```

Parcial (`WHERE status='paid'`) porque é exatamente o único estado que entra
em receita (Q05 nunca filtra por outro `status`); um índice não-parcial
indexaria também os pagamentos `pending`/`failed`/`refunded`, que a consulta
nunca usa.

### Medição (3 execuções, mediana; ver `experiencias/desempenho/medicao_Q05*.txt`)

| | Antes | Depois |
|---|---|---|
| Plano | `Seq Scan on payments` | `Bitmap Heap Scan` + `Bitmap Index Scan using idx_payments_paid_at_paid` |
| Condição aplicada | `Filter` (pós-leitura) | `Index Cond` (na procura) |
| `Rows Removed by Filter` | 83 527 | — (o índice já só devolve as 3 058 certas) |
| Buffers (shared hit) | 1003–1006 (tabela inteira) | 48–59 (+11 `read` na 1ª vez) |
| Execuções (ms) | 6,198 / 6,116 / 5,170 | 0,998 / 0,684 / 0,669 |
| **Mediana** | **6,116 ms** | **0,684 ms** |
| Tempo de planeamento | ~0,36 ms | ~0,3 ms (plano mais simples) |
| Tamanho do índice | — | 1880 kB (≈23% dos 8024 kB da tabela) |

**Resultado: ~8,9× mais rápido** (6,116 ms → 0,684 ms), com um índice que
custa menos de um quarto do tamanho da tabela. O índice foi acrescentado a
`sql/01_schema.sql` (aditivo — ver `docs/evolucao.md`), por ser uma melhoria
que também beneficia a base funcional `barbearia` à medida que crescer, não
só o cenário sintético.

## 4. Contraexemplo: Q08 (agrega o ano inteiro, índice não ajuda)

Q08 (`NI08`, taxa de cancelamento por mês) não tem **nenhum** filtro — agrega
`appointments` inteira, agrupada por mês. Criou-se, só para o teste, um
índice experimental em `appointments(date)` (depois removido, não faz parte
da entrega: ver `experiencias/desempenho/03_contraexemplo_Q08.sql` e
`run_desempenho.sh`, passo 7):

| | Sem o índice experimental | Com o índice experimental |
|---|---|---|
| Plano | `Parallel Seq Scan on appointments` | `Parallel Seq Scan on appointments` (**inalterado**) |
| Linhas lidas | 113 191 (100%) | 113 191 (100%) |
| Execução | ~38 ms | ~37 ms (dentro da variação normal desta máquina) |

**O plano não muda.** Sem nenhum `WHERE`, a consulta tem mesmo de ler todas
as linhas da tabela — um índice obrigaria a ler cada entrada do índice E
depois ir buscar a linha correspondente à heap (acesso aleatório), o que é
sempre mais caro do que uma leitura sequencial quando se vai ler **tudo**. O
otimizador do PostgreSQL reconhece isto sozinho e ignora o índice mesmo
quando ele existe — é a seletividade (ou, aqui, a ausência total dela) que
decide, não a mera existência de um índice.

## 5. Índices não criados (para não serem redundantes)

Por decisão explícita (enunciado 7.7.5), não se criaram índices para:
- Q06 (NI06): seletividade de 36% já não compensa claramente um índice (o
  otimizador normalmente prefere `Seq Scan` acima de ~10–15% de seletividade);
- Q02 (NI02): 10,6 ms já é rápido para o volume gerado, e o filtro
  (mês + `status`) muda de consulta para consulta (não há uma única coluna
  estável para indexar sem duplicar o trabalho de Q05/Q06);
- qualquer índice sobre colunas já cobertas pelos índices existentes
  (listados em `docs/fase2/01-mapeamento-relacional.md` §4 e no prompt desta
  entrega) — evitar redundância.
