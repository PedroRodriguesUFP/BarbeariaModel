#!/usr/bin/env bash
# Cria barbearia_perf, gera os dados sinteticos e corre a medicao de
# desempenho da Tarefa 7. Uso: ./run_desempenho.sh [nome_da_bd]
# (por omissao: barbearia_perf)
set -euo pipefail
DB="${1:-barbearia_perf}"
cd "$(dirname "$0")"

echo "== 1. recriar $DB a partir do schema (01_schema.sql) =="
dropdb --if-exists "$DB" && createdb "$DB"
psql -d "$DB" -v ON_ERROR_STOP=1 -q -f sql/01_schema.sql

echo "== 2. gerar dados sinteticos (determinístico, setseed 0.42) =="
psql -d "$DB" -v ON_ERROR_STOP=1 -f experiencias/desempenho/gerar_dados_sinteticos.sql

echo "== 2.5 baseline limpa: sql/01_schema.sql ja inclui o indice da Tarefa 7"
echo "       (foi acrescentado la depois de esta tarefa o ter justificado);"
echo "       remove-se aqui so para o passo 3/4 partirem de verdade 'sem indices novos' =="
psql -d "$DB" -c "DROP INDEX IF EXISTS idx_payments_paid_at_paid;"
psql -d "$DB" -c "ANALYZE payments;"

echo "== 3. EXPLAIN (ANALYZE, BUFFERS) a Q01-Q10 SEM indices novos =="
psql -d "$DB" -f experiencias/desempenho/01_explain_sem_indices.sql > experiencias/desempenho/saida_sem_indices.txt
echo "   (guardado em experiencias/desempenho/saida_sem_indices.txt)"

echo "== 4. medir Q05 (3x) ANTES do indice de desempenho =="
psql -d "$DB" -f experiencias/desempenho/02_medicao_Q05.sql > experiencias/desempenho/medicao_Q05.txt

echo "== 5. aplicar o indice de desempenho (igual ao acrescentado em sql/01_schema.sql) =="
psql -d "$DB" -c "CREATE INDEX IF NOT EXISTS idx_payments_paid_at_paid ON payments (paid_at) WHERE status = 'paid';"
psql -d "$DB" -c "ANALYZE payments;"

echo "== 6. medir Q05 (3x) DEPOIS do indice =="
psql -d "$DB" -f experiencias/desempenho/02_medicao_Q05.sql > experiencias/desempenho/medicao_Q05_depois.txt

echo "== 7. contraexemplo: indice experimental em appointments(date) nao ajuda Q08 =="
psql -d "$DB" -f experiencias/desempenho/03_contraexemplo_Q08.sql > experiencias/desempenho/contraexemplo_Q08.txt
psql -d "$DB" -c "CREATE INDEX IF NOT EXISTS idx_experimental_appointments_date ON appointments (date);"
psql -d "$DB" -c "ANALYZE appointments;"
psql -d "$DB" -f experiencias/desempenho/03_contraexemplo_Q08.sql >> experiencias/desempenho/contraexemplo_Q08.txt
psql -d "$DB" -c "DROP INDEX IF EXISTS idx_experimental_appointments_date;"

echo "== concluído. Ver docs/fase3/06-desempenho.md para a análise. =="
