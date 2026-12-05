# Consultas NI01–NI10 (Tarefa 1, enunciado 7.1)

`sql/03_consultas.sql`, corrido sobre `barbearia` (schema + `02_seed.sql`),
com os `\set` por omissão do próprio ficheiro (`hoje = 2026-10-31`, etc.).
Execução real completa em `docs/fase3/execucao_consultas.txt`.

| NI | Consulta | O que muda na v3.0 | Resultado real (resumo) |
|---|---|---|---|
| NI01 | Q01 | `HAVING COUNT(*) >= 2`: exige pelo menos 2 avaliações no trimestre para entrar no ranking (RD09/RN06) | Tiago Costa lidera com 4,75 (4 avaliações); nenhum barbeiro com 1 avaliação isolada aparece |
| NI02 | Q02 | inalterada | Tiago Costa: 5 serviços concluídos, 3,67h, em setembro de 2026 |
| NI03 | Q03 | CTE + `= (SELECT MAX(...))` em vez de `ORDER BY ... LIMIT 1`: mostra `e_o_mais_aderido` como booleano por linha, não só o topo | Plano Essencial é o mais aderido (3 de 4 subscrições ativas); com `LIMIT 1` um empate futuro passaria despercebido |
| NI04 | Q04 | inalterada (mas agora também existe como vista, `v_saldo_cortes`) | João Silva e Rafael Ferreira já esgotaram a quota de outubro (0 disponíveis); André Martins e Inês Lopes ainda têm cortes |
| NI05 | Q05 | inalterada (também vista `v_receitas_mensais`, para todos os meses) | setembro de 2026: €88,00 de avulsos vs €74,70 de mensalidades |
| NI06 | Q06 | inalterada | "Corte clássico" é o mais requisitado (10, categoria `hair`) no último ano |
| NI07 | Q07 | inalterada | 4 marcações pendentes hoje (2026-10-31), por barbeiro e hora |
| NI08 | Q08 | inalterada | taxa de cancelamento sobe de 8,3% (set.) para 11,1% (out.) |
| **NI09** | **Q09** (nova) | `generate_series` sobre `working_hours` + 2× `NOT EXISTS` (marcações não canceladas; bloqueios de agenda) | barbeiro 2 (Tiago Costa), hoje: 15 horários livres às 10:30, 11:30, 12:00... (exclui corretamente os já ocupados às 10:00, 11:00 e 15:00) |
| **NI10** | **Q10** (nova) | CTE (`horas_horario`, `horas_marcadas`) + `LEFT JOIN` a partir de `users` (inclui barbeiros sem marcações) | taxas de ocupação baixas (1,3%–5,2%) na semana testada — esperado, o seed tem poucas marcações reais; a consulta está correta e vai refletir valores realistas com mais dados (ver Tarefa 7) |

## Porquê estas construções e não outras

- **`HAVING` em Q01** em vez de filtrar antes do `GROUP BY`: a condição é
  sobre o **resultado agregado** (`COUNT(*)` por barbeiro), não sobre cada
  avaliação individual — é exatamente para isto que `HAVING` existe, ao
  contrário de um `WHERE` (que só vê linhas antes de agregar).
- **CTE + subconsulta em Q03** em vez de uma segunda consulta separada: a
  CTE `adesoes` é calculada uma só vez e reutilizada quer para ordenar quer
  para comparar com o máximo; um `JOIN` lateral seria mais complexo para o
  mesmo resultado.
- **`NOT EXISTS` em Q09** em vez de `LEFT JOIN ... WHERE IS NULL`: exprime
  diretamente "não há nenhuma marcação/bloqueio em conflito", sem o risco de
  multiplicar linhas do `generate_series` por cada marcação existente nesse
  dia (que um `LEFT JOIN` simples faria, pedindo `DISTINCT` a mais).
- **`LEFT JOIN` a partir de `users` em Q10** (e não de `appointments`): um
  barbeiro sem nenhuma marcação na semana tem de aparecer com 0% de
  ocupação, não desaparecer do relatório — é exatamente o caso de uso do
  ator Gestor (ver `docs/fase1.md` §2.3, "relatórios de... taxas de
  ocupação").

## Datas parametrizadas

Todas as datas fixas (`\set hoje`, `\set trimestre_ini`, etc., no topo de
`sql/03_consultas.sql`) substituem os valores antes *hardcoded* no texto SQL.
Isto permite correr exatamente as mesmas 10 consultas sobre os dados
sintéticos da Tarefa 7 (`barbearia_perf`), só mudando os `\set` — foi
precisamente o que `experiencias/desempenho/01_explain_sem_indices.sql`
fez (ver `docs/fase3/06-desempenho.md`).
