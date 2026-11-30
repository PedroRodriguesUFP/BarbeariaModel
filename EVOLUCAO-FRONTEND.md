# Evolução do Frontend — BarbeariaModel

Este pacote contém os ficheiros evoluídos mantendo **100% da identidade visual original** (paleta `light-dark()`, tipografia `Archivo`, bordas de `2px`, sombras sólidas, poste 3D da barbearia, carrossel 3D coverflow) e **zero alterações** a rotas, controladores, modelos, políticas ou base de dados.

## Ficheiros incluídos

1. **`package.json` & `resources/js/app.js`**
   - Dependências adicionadas para build via Vite: `gsap`, `lenis`, `swiper` e `lucide`.
2. **`resources/views/layouts/barbearia.blade.php`**
   - Integração de GSAP + ScrollTrigger, Lenis (apenas nas páginas públicas), Swiper e Lucide Icons com carregamento `defer`.
   - Ícones consistentes na navegação, CTA e subnav da bancada do barbeiro.
3. **`public/css/barbearia.css` & `public/css/admin.css`**
   - Estilização completa da **Galeria Swiper**, **Cartões de Serviços**, **Fluxo em Etapas & Grelha de Horários**, **KPIs de Administração** e alinhamento visual das classes da **Bancada do Barbeiro** e **Calendário**.
   - Suporte completo a `@media (prefers-reduced-motion: reduce)` e responsividade em mobile, tablet e desktop.
4. **`public/js/barbearia.js` & `public/js/carousel3d.js`**
   - Animações progressivas com GSAP + ScrollTrigger, parallax subtil no palco 3D da página inicial, scroll suave Lenis nas páginas públicas, inicialização do carrossel Swiper da galeria e feedback visual nos botões de submissão.
5. **`resources/views/welcome.blade.php`**
   - Hero section com entrada escalonada e parallax discreto, lista de serviços com badges de duração e nova secção **Galeria da bancada** com Swiper.js.
6. **`resources/views/services/index.blade.php` & `resources/views/services/show.blade.php`**
   - Cartões de serviços com hierarquia clara entre categoria, duração, descrição e preço, com efeitos de hover suaves.
7. **`resources/views/appointments/_fields.blade.php`, `create.blade.php` & `edit.blade.php`**
   - Indicador visual de 3 etapas (**1. Serviço → 2. Barbeiro → 3. Data e Horário**), barra de resumo em tempo real e **grelha interativa de horários** calculada a partir do horário semanal, bloqueios e marcações reais do barbeiro selecionado.
8. **`resources/views/admin/dashboard.blade.php` & `resources/views/calendar/create.blade.php`**
   - Cartões estatísticos com ícones Lucide, suporte a `prefers-reduced-motion` nos gráficos Chart.js e alternância fluida entre cliente registado e walk-in.

## Como aplicar no projeto

1. Extrai o conteúdo deste `.zip` para a raiz do projeto `BarbeariaModel` (substituindo os ficheiros correspondentes).
2. Caso pretendas também compilar os assets via Vite no futuro, executa:
   ```bash
   npm install
   npm run build
   ```
   *(Nota: todos os scripts e estilos já funcionam imediatamente no navegador mesmo sem correr `npm run build`.)*
