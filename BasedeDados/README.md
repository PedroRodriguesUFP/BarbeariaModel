# BarbeariaModel — Base de Dados (BDAD 2026/27, UFP) — v3.0

SQL para PostgreSQL 16, alinhado com o Laravel (nomes, enums e colunas do
repo). Decisão D1 = **Opção A** (uma marcação, um serviço). Três entregas:
v1.0 (Fase 1, análise e modelação conceptual), v2.0 (Fase 2, projeto lógico e
implementação) e **v3.0** (Fase 3, consultas avançadas, controlo de acesso,
integridade ativa, transações, concorrência e desempenho) — ver
`docs/evolucao.md` para o histórico completo.

## Como reproduzir

```bash
./run_all.sh barbearia        # dropdb/createdb + 01 schema + 02 seed + 03 consultas
                               # + 05 vistas + 06 roles + 07 triggers + 04+08 testes
./run_desempenho.sh           # BD separada barbearia_perf: dados sintéticos + EXPLAIN + índice (Tarefa 7)
```

**Windows (sem bash):** o `run_all.sh` precisa de bash (Git Bash ou WSL). Só com o
`psql` (PowerShell, CMD ou SQL Shell), a partir de `BasedeDados/`:

```powershell
dropdb --if-exists barbearia
createdb barbearia
psql -d barbearia -f run_all.psql        # corre 01 -> 08 e termina com 55/55 e 26/26
```

(`psql`, `createdb` e `dropdb` têm de estar no PATH — `C:\Program Files\PostgreSQL\16\bin` —
e, se pedir password, defina `PGUSER`/`PGPASSWORD`.) Os testes de integridade
(`04` e `08`) são portáveis: não usam `\o /dev/null`.

Ou ficheiro a ficheiro (ordem obrigatória): `01_schema.sql` → `02_seed.sql` →
`03_consultas.sql` → `05_vistas.sql` → `06_roles.sql` → `07_triggers.sql` →
`04_testes_integridade.sql` → `08_testes_fase3.sql`. Vistas e roles têm de
vir antes dos testes (que dependem deles); o trigger tem de vir depois do
seed (não valida retroativamente os dados já lá postos).

Experiências isoladas (cada uma com o seu `reset.sql` e a sua própria BD, não
mexem em `barbearia`): `experiencias/transacoes/`, `experiencias/concorrencia/`
(ver `docs/fase3/04-transacoes.md` e `05-concorrencia.md` para como correr
cada uma) e `experiencias/desempenho/` (via `run_desempenho.sh`).

## Conteúdo

- `sql/` — `01_schema.sql` (esquema, incl. o índice de desempenho da Tarefa 7
  e as colunas das subscrições v3.1), `02_seed.sql` (dados de teste),
  `03_consultas.sql` (Q01–Q11), `05_vistas.sql` (5 vistas), `06_roles.sql`
  (3 ROLE), `07_triggers.sql` (trigger RN05, estendido com janela/bloco das
  subscrições, + trigger opcional de coerência), `04_testes_integridade.sql`
  (55 testes, Fase 2), `08_testes_fase3.sql` (26 testes, Fase 3) e
  `09_testes_subscricoes.sql` (25 testes, v3.2) — **106/106 a passar**.
- `docs/fase1.md` — glossário, requisitos, regras de negócio, atores e
  necessidades (NI01–NI10) e modelo conceptual.
- `docs/fase2/` — correções à Fase 1, mapeamento relacional, normalização,
  dados/consultas, alterações no Laravel e no diagrama ER.
- `docs/fase3/` — `00-rastreabilidade.md` (estende a matriz da Fase 2),
  `01-consultas.md`, `02-vistas-e-roles.md`, `03-triggers-e-testes.md`,
  `04-transacoes.md`, `05-concorrencia.md`, `06-desempenho.md`, e as
  execuções reais (`execucao_*.txt`).
- `docs/evolucao.md` — o que mudou de v1.0 → v2.0 → v3.0 e porquê.
- `experiencias/` — scripts das Tarefas 5, 6 e 7 (transações, concorrência,
  desempenho), cada uma reprodutível isoladamente.
- `modelo/` — diagramas: `modelo_chen_barbearia.drawio.png` (modelo
  conceptual final), `diagrama_uml_barbearia.png` (material extra, casos de
  uso), `antigos/` (versões anteriores/descartadas, mantidas por histórico).
- `run_all.sh` / `run_desempenho.sh` — reproduzem tudo do zero.
