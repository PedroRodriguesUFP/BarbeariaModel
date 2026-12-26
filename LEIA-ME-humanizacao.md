# Humanização do backend (Laravel) + levantamento e correções (Base de Dados)

Duas partes neste zip: `app/` (PWLS — humanização do código) e
`BasedeDados/` (BDAD — correções ao que faltava do levantamento).

## Parte 1 — `app/` (PWLS)

Vista de olhos a todo o `app/` (sem frontend, JS, CSS), conforme pedido.
Estes 28 ficheiros foram alterados; o resto já estava limpo, simples e
comentado e não foi mexido (não faz sentido reescrever o que já está bem).

Nenhuma destas alterações muda comportamento (sem lógica nova, sem fix de
bugs — isso já tinha sido entregue no zip anterior). É só formatação,
comentários e reorganização de código já existente. Todos os ficheiros
passaram em `php -l` (sem erros de sintaxe). Corre `composer test` depois
de aplicar para confirmar.

## O que mudou, por grupo

**Enums / Exceptions** (Category, Status, UserRole, GoogleCalendarApiException)
Só docblocks de classe em falta. Já estavam bem.

**Middleware / Requests** (RoleMiddleware, SetLocale)
Só docblocks em falta. O resto do middleware e todos os Form Requests já
estavam simples e bem comentados — não mexi.

**Jobs / Observers** (SyncAppointmentToGoogleCalendar, AppointmentObserver)
Só um comentário de classe a explicar o que o Job/Observer faz (a lógica em
si reflete a complexidade real de sincronizar com o Google Calendar — criar,
mover e apagar eventos consoante o estado da marcação — não dava para
simplificar sem arriscar mudar comportamento).

**Policies** (AppointmentPolicy, PaymentPolicy, ReviewPolicy)
Só docblocks em falta. Já estavam muito simples.

**Models** (Appointment, ScheduleBlock)
`Appointment.php`: limpeza de indentação inconsistente, um comentário
duplicado e uma linha de comentário comentário solta ("verifica se o
cliente é um walk-in") sem função.
`ScheduleBlock.php`: comentário corrigido (estava ao contrário do que o
método faz).
`User.php` já estava muito bem organizado e comentado por secções — não
mexi.

**Services** (GoogleCalendarService, SubscriptionBookingService)
`GoogleCalendarService.php`: comentários acima de cada método público a
explicar o que faz (fala com a API do Google, OAuth, criar/apagar eventos).
`SubscriptionBookingService.php`: comentário a explicar porque é que o
método `fail()` faz uma troca manual de frases PT->EN em vez de usar chaves
de tradução normais (é um atalho deliberado, não um erro). Não mudei a
lógica: já tinha sido identificada como a parte mais "esquisita" do
ficheiro, mas reescrevê-la com segurança precisava de rever todas as
mensagens de erro e testar cada uma, o que é mais risco do que vale a pena
a dias da entrega.
`StripeGateway.php` e `StripePaymentRecorder.php` já estavam muito bem — não mexi.

**Controllers**
- `CalendarController.php`: reescrito por completo. Era o ficheiro mais
  "verboso" de todo o projeto — cada argumento de cada chamada estava na
  sua própria linha, sem comentários nenhuns. Ficou com o mesmo estilo dos
  outros controllers (AppointmentController, PaymentController, etc.):
  comentário curto por método, chamadas numa linha quando cabem.
- `BarberController.php`: comentários com erros de português e uma linha
  solta ("// funcao ser") removidos; o filtro manual de "próximas marcações"
  (um `foreach` com uma flag) passou a usar `reject()` da Collection, mais
  curto e mais fácil de ler; a saudação (bom dia/tarde/noite) passou de
  if/elseif/else para `match`.
- `Admin/DashboardController.php`: método `index()` é longo (reúne muitos
  KPIs), mas é complexidade real do que o painel mostra. Só adicionei
  comentários de secção a dividir os blocos (marcações por dia, receita,
  gráfico de 30 dias, gráfico de 6 meses, top barbeiros/serviços).
- `Admin/BarberController.php`, `Admin/UserController.php`: comentários
  "narrados" (tipo "1. Validar os dados...", "Proteção contra tiros no
  próprio pé") encurtados para o estilo mais direto do resto do projeto;
  sem mudanças de lógica.
- `GoogleCalendarController.php`: comentário por método (o que cada rota
  do fluxo OAuth faz).
- `ReviewController.php`: só formatação (quebras de linha desnecessárias
  nas chamadas a `view()`/`redirect()`), sem mudanças de lógica.
- `Auth/AuthenticatedSessionController.php`, `Auth/ConfirmablePasswordController.php`,
  `Auth/NewPasswordController.php`: estes três tinham comentário por cima
  de quase cada linha, alguns com erros de português e linhas em branco a
  mais. Reescritos para um comentário por método (ou só onde o código não é
  óbvio), sem mudar nenhuma linha de lógica.
- `Auth/EmailVerificationCodeController.php`, `Auth/RegisteredUserController.php`,
  `Auth/GoogleLoginController.php`: pequenos comentários redundantes ou
  linhas partidas sem necessidade, corrigidos.
- Todos os outros controllers (AppointmentController, PaymentController,
  SubscriptionController, SubscriptionBulkBookingController, ServiceController,
  Api/*, Api/V1/*) já estavam bem — não mexi.

## O que NÃO mexi (e porquê)
- Lógica de negócio: nenhuma regra mudou. Isto é só legibilidade.
- `SubscriptionBookingService::bookBulk()` (86 linhas) e
  `GoogleCalendarService::upsertAppointmentEvent()` (70 linhas): são os
  métodos mais longos do projeto a seguir ao dashboard, mas a complexidade
  é do próprio problema (marcar várias datas de uma vez com todas as
  validações; criar/atualizar/mover um evento externo) — partir isto em
  mais funções só ia espalhar a lógica sem a tornar mais simples.
- Views, JavaScript e CSS: como pediste, não toquei em nada disso.

### Como aplicar (Parte 1)
Copia estes ficheiros para cima dos existentes no teu repositório
(mantendo a mesma estrutura de pastas), corre `composer test` e, se
passar tudo, fazes o commit tu próprio.

## Parte 2 — `BasedeDados/` (BDAD)

Correções aos pontos que faltavam do levantamento feito ao projeto de Base
de Dados (que já estava, no geral, muito completo: confirmei 106/106
testes a passar correndo eu próprio `run_all.sh`). 4 ficheiros:

- **`run_desempenho.sh`** — faltava a permissão de execução no Git
  (`100644` em vez de `100755`, ao contrário do `run_all.sh`). Sem isto,
  quem clonasse o repo e corresse `./run_desempenho.sh` como o README manda
  tinha "Permission denied". Já vem com a permissão certa; quando fizeres
  o commit confirma com `git update-index --chmod=+x BasedeDados/run_desempenho.sh`
  se o Git não apanhar a mudança sozinho (depende do teu SO/editor).
- **`sql/03_consultas.sql`** — simplifiquei a Q09 (horários livres de um
  barbeiro): a versão antiga calculava o número de slots de 30 min à mão
  (`floor(extract(epoch FROM ...) / 1800)`); a nova usa
  `generate_series` diretamente sobre timestamps, que é o idiom mais
  comum em PostgreSQL para gerar intervalos de tempo. **Confirmei que o
  resultado é exatamente igual ao de antes** (corri a query toda antes e
  depois e fiz diff — idêntico) e voltei a correr `run_all.sh` depois da
  mudança: continuam a passar os 106/106 testes. As outras consultas
  (Q01-Q08, Q10, Q11) e as vistas já estavam bem escritas e comentadas —
  não mexi mais nada para não arriscar tirar a variedade de técnicas SQL
  que o enunciado quer ver (CTE, HAVING, subconsultas, etc. — isso conta
  a favor na avaliação, não contra).
- **`docs/evolucao.md`** — dois acertos:
  1. A tabela "v3.1" ainda dizia que o Laravel das subscrições estava
     "por fazer"; confirmei que está mesmo implementado (migrations,
     `SubscriptionBookingService`, Stripe, views, admin, cron, 58 testes
     Pest) e atualizei a linha para apontar para
     `docs/fase3/07-subscricoes.md`, que já tinha o estado certo.
  2. **Não escrevi** o feedback do docente por vocês — só deixei a nota
     mais clara sobre o que precisa lá (ponto por entrega, se foi tratado
     e onde). Isso só vocês sabem o que foi dito nas correções de v1.0 e
     v2.0; inventar seria pior do que deixar em branco.
- **`docs/fase2/04-alteracoes-laravel.md`** — acrescentei uma nota no
  topo da secção B ("Subscrições não existem no Laravel") a dizer que isso
  já não é verdade e a apontar para `07-subscricoes.md`, para quem ler os
  documentos por ordem não ficar com a ideia errada.

### Como aplicar (Parte 2)
Copia os 4 ficheiros para cima dos existentes em `BasedeDados/`
(mantendo a estrutura de pastas), corre `./run_all.sh` para confirmares
os 106/106, e preenche a tabela de feedback do docente em
`docs/evolucao.md` antes da entrega final.
