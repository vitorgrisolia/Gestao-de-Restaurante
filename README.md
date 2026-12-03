# Gestão Restaurante

## Navegação

- [Funcionalidades](#funcionalidades)
- [Acessos](#acessos)
- [Fluxo de atendimento e regras](#fluxo-de-atendimento-e-regras)
- [Tecnologias e requisitos](#tecnologias-e-requisitos)
- [Instalação local](#instalação-local)
- [Preparação da implantação](#preparação-da-implantação)
- [Chat com IA local](#chat-com-ia-local)
- [Backup e monitoramento](#backup-e-monitoramento)
- [Estrutura e rotas](#estrutura-e-rotas)
- [Testes e manutenção](#testes-e-manutenção)
- [Pendências para implantação](#pendências-para-implantação)
- [Licença](#licença)

Aplicação web para salão, comandas, cardápio, pedidos, produção, pagamentos, caixa e estoque. Usa Laravel, React, Inertia e TypeScript, com permissões por papel e histórico das operações.

Os módulos abaixo estão implementados no repositório. Emissão fiscal, funcionamento offline completo e homologação em impressora física continuam pendentes. A existência dos módulos não significa que uma instalação esteja homologada para produção.

### Funcionalidades

| Área                 | Disponível                                                                                                                                                                              |
| -------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Visão geral          | Resumos, indicadores, alertas de produção e reposição, filtros por área e atualização a cada 30 segundos, com pausa e atualização manual.                                               |
| Interface            | Temas claro/escuro, menu por papel, busca de telas com `Ctrl + K` ou `Cmd + K`, layout responsivo e login em português.                                                                 |
| Salão                | Setores, mesas, capacidade, estados, abertura de comanda com quantidade de pessoas, busca e filtros por setor/situação. Atualização a cada 15 segundos, com pausa.                      |
| Cardápio             | Cadastro, edição e exclusão protegida de categorias e produtos pelo proprietário; preço, descrição, imagem, disponibilidade, ordem e setor de produção. Busca de produtos e categorias. |
| Pedidos              | Seleção por categoria, busca, quantidades, observações, valores históricos, edição/remoção em rascunho, envio à produção e cancelamento com motivo, responsável e horário.              |
| Modalidades de venda | Preço por unidade, pessoa ou peso digitado pelo funcionário. Excesso de carne opcional, com escolha de cobrança e valor informado.                                                      |
| Produção             | Cozinha/bar, etapas recebido/em preparo/pronto/entregue, responsáveis, horários, atrasos e controle de impressão/reimpressão.                                                           |
| Conta                | Subtotal, serviço, couvert, desconto, acréscimo, divisão por pessoa/item/valor, pagamentos parciais, múltiplas formas, saldo e troco em dinheiro.                                       |
| Caixa                | Abertura, fechamento com saldo de dinheiro e resumo por forma de pagamento, recebimentos e estornos auditados.                                                                          |
| Estoque              | Ingredientes, unidades, ficha técnica, entradas, perdas, ajustes, custo médio, baixa na produção, inventários, relatório CSV com datas e busca de ingredientes.                         |
| Equipe               | Cadastro/listagem pelo proprietário e busca por nome, e-mail ou papel. Atualização do próprio perfil e proteção da exclusão de contas com histórico.                                    |
| Infraestrutura       | Backup/restauração locais de SQLite com checksum, validação de integridade na criação, retenção, agendamento e monitoramento.                                                           |
| Assistente           | Chat em painel dentro do sistema, exclusivo do proprietário, com IA local via Ollama e processamento em segundo plano.                                                                  |

O endereço inicial redireciona para a visão geral. Quem não estiver autenticado passa pelo login.

### Acessos

| Papel        | Permissões principais                                                                                |
| ------------ | ---------------------------------------------------------------------------------------------------- |
| Proprietário | Cadastros administrativos, salão, pedidos, produção, caixa, estoque, monitoramento e chat de gestão. |
| Gerente      | Gestão do salão e operação de pedidos, produção, pagamentos, caixa e estoque.                        |
| Caixa        | Abertura de comandas, pedidos, recebimentos e operação do caixa.                                     |
| Atendente    | Abertura de comandas e registro de pedidos.                                                          |
| Cozinha      | Painel de produção e atualização das etapas dos itens.                                               |
| Estoque      | Operação de estoque, inventários e relatório.                                                        |

O CRUD administrativo de cardápio, setores de produção, ingredientes e unidades é exclusivo do proprietário, assim como o cadastro de usuários. As autorizações são verificadas no servidor, inclusive no acesso direto às rotas. Consulte `app/PapelUsuario.php`, Form Requests, controllers e policies para as regras de cada ação.

O cadastro público está desativado. A exclusão do próprio perfil exige senha, preserva contas com histórico e impede remover o último proprietário. Ainda não existe interface para editar, desativar ou excluir outros usuários.

### Fluxo de atendimento e regras

1. Abra o caixa antes de receber pagamentos.
2. No salão, escolha uma mesa livre e informe a quantidade de pessoas.
3. Na comanda, selecione produtos, quantidades, peso quando aplicável e observações. Confira o adicional de carne, se houver.
4. Registre o pedido em rascunho. Os preços são consultados no servidor e gravados com o nome histórico do produto.
5. Envie à produção. A ficha técnica gera a baixa de estoque; estoque insuficiente bloqueia o envio inteiro. Saldo negativo não é permitido.
6. Acompanhe recebido, em preparo, pronto e entregue. Itens enviados deixam de aceitar edição de rascunho.
7. Confira a conta e registre os pagamentos. A mesa é liberada automaticamente quando a comanda é quitada.

Regras que afetam a operação:

- Uma mesa não pode ter duas comandas ativas. Operações financeiras e de estoque usam transações e proteções contra repetição.
- Itens cancelados não entram na cobrança. Na divisão por itens, itens cancelados ou já pagos são rejeitados. Serviço, couvert e outros ajustes podem deixar saldo após o pagamento dos produtos.
- Cancelar devolve ingredientes somente dos itens ainda não preparados. Nos demais, o consumo é reconhecido como perda com novos lançamentos; a baixa original permanece no histórico.
- O estorno exige caixa aberto e entra no caixa atualmente aberto. Uma comanda fechada só pode ser reaberta se a mesa estiver livre e sem outro atendimento ativo.
- No inventário, a contagem informada representa o estoque no início do inventário. O ajuste é `contagem − saldo inicial`, aplicado sobre o saldo atual para preservar movimentos posteriores. Se a contagem física ocorrer depois de vendas ou entradas, considere esses movimentos antes de informar o valor. A tela exige confirmação dessa referência e permite recontagem.
- Dinheiro é armazenado em centavos. Totais e permissões são definidos no servidor.

### Tecnologias e requisitos

- PHP **8.4.1 ou superior**, conforme `composer.json` e as dependências instaladas. O desenvolvimento e a automação de testes usam PHP 8.5.
- Composer 2; Node.js 22 e npm para as ferramentas do frontend.
- Laravel 13, Fortify, Wayfinder, Inertia Laravel/React 3, React 19, TypeScript e Tailwind CSS 4.
- Radix UI, Lucide, Vite Plus/Vite 8, PHPUnit 12, Vitest, Pint e PHPStan/Larastan.
- SQLite para desenvolvimento e testes padrão. MySQL/PostgreSQL exigem configuração, backup próprio e validação no banco escolhido.
- Escrita em `storage/` e `bootstrap/cache/`. Para SQLite, também no arquivo e diretório do banco.
- Ollama e modelo local são opcionais, necessários apenas para o chat.

### Instalação local

Execute na raiz do projeto. No Windows, use PowerShell e confira se `php`, `composer`, `node` e `npm` apontam para versões compatíveis. PHP 8.2 não atende ao projeto; use o PHP compatível do Herd ou ajuste o `PATH` da sessão.

```powershell
php --version
node --version
composer install
composer check-platform-reqs

# Apenas em uma instalação nova; mantém arquivos existentes.
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate --no-interaction
}
if (-not (Test-Path database/database.sqlite)) {
    New-Item database/database.sqlite -ItemType File | Out-Null
}
```

Configure localmente a conexão SQLite, o caminho do banco, o endereço da aplicação e o serviço de e-mail quando necessário. Não versione arquivos de ambiente ou segredos. Não gere outra chave de aplicação sobre uma instalação existente.

```powershell
php artisan migrate --no-interaction
npm ci
npm run build

# Opcional: somente em banco de demonstração.
php artisan db:seed --no-interaction

# Iniciar o ambiente de desenvolvimento.
composer run dev
```

O seeder cria um proprietário e dados demonstrativos de salão, cardápio, cozinha e bar. As definições estão em `database/seeders/`. Não o execute sobre dados de cliente: ele atualiza registros existentes e redefine a senha da conta demonstrativa. Seu uso em produção é bloqueado.

O endereço e a porta aparecem no terminal ao iniciar o servidor. A primeira conta real de proprietário pode ser criada pelo comando descrito abaixo; o cadastro público continua desativado.

Docker Desktop pode ser usado como alternativa. O repositório não fornece uma stack Docker de produção pronta. A imagem PHP escolhida precisa atender aos requisitos acima. Não compartilhe o mesmo `node_modules` entre instalações Windows e Linux: bindings nativos do Vite Plus dependem da plataforma.

### Preparação da implantação

O servidor deve servir somente o diretório `public/`, com HTTPS e um domínio definido. `artisan serve` é destinado ao desenvolvimento. Configure `APP_ENV=production`, `APP_DEBUG=false`, o endereço oficial em `APP_URL` e cookies de sessão seguros. O controle de hosts usa o domínio de `APP_URL`; endereços diferentes serão recusados em produção.

Depois de configurar a conexão e executar as migrations, crie o primeiro proprietário no terminal do servidor:

```powershell
php artisan usuario:criar-proprietario
```

Esse comando é interativo: pede nome, e-mail, senha oculta e confirmação. Exige pelo menos 12 caracteres e mantém as regras de senha da aplicação. Não aceita senha como argumento, não carrega dados de demonstração e recusa execução se já existir um proprietário. Novos funcionários e proprietários passam a ser cadastrados pela interface administrativa.

Antes de liberar acesso ao restaurante, valide no servidor:

- envio e recebimento real dos e-mails de recuperação;
- caixa, pedidos, produção, pagamento, cancelamento e estorno com a equipe;
- backup fora da máquina e restauração em ambiente separado;
- execução contínua do agendador e, se o chat estiver habilitado, do worker e do Ollama;
- acesso pelo domínio autorizado e recusa de domínios desconhecidos.

O Ollama é opcional para a operação de mesas, pedidos, produção, caixa e estoque. Sem ele, somente o chat de gestão fica indisponível.

Esses passos não substituem a emissão fiscal, a operação offline e a homologação física descritas nas pendências abaixo. Sem sincronização offline, o restaurante depende da conexão com o servidor instalado em outra loja.

### Chat com IA local

O proprietário abre o **Chat de gestão** sem sair da tela atual. O servidor calcula recebimentos do período, itens mais pedidos e posição atual dos ingredientes no mínimo ou abaixo. O chat consulta esses dados; não executa SQL nem altera registros. As respostas podem conter erros e devem ser conferidas com os relatórios.

O modelo padrão configurado é `qwen3:4b-instruct`. Baixe-o no Ollama antes de usar:

```powershell
ollama pull qwen3:4b-instruct
```

As opções são `OLLAMA_URL` e `OLLAMA_MODELO`, definidas em `config/services.php`. O endereço padrão é local; em Docker, usa `host.docker.internal`. O código aceita somente os endereços locais previstos e rejeita modelos identificados como cloud. Esse fluxo não tem chave de API paga configurada; a inferência usa o computador que executa o Ollama.

O worker precisa acessar o mesmo banco e o mesmo armazenamento de cache da aplicação:

```powershell
php artisan queue:work assistente --queue=assistente --tries=1 --timeout=120
```

`composer run dev` já inclui esse processo no desenvolvimento. Na implantação, mantenha-o como serviço supervisionado. As consultas retornam um identificador, são acompanhadas pelo chat e têm prazo de resposta; a requisição HTTP não fica aberta durante toda a geração. Usar Codex com Ollama é uma configuração separada do chat do restaurante.

### Backup e monitoramento

```powershell
php artisan backup:criar --manter=15 --no-interaction
php artisan sistema:verificar --no-interaction
php artisan schedule:list --no-interaction
```

O backup local suporta **somente SQLite**. Os arquivos ficam em `storage/app/private/backups/`, acompanhados dos metadados de checksum. A criação usa `VACUUM INTO` e publica o backup após validar sua integridade. Preserve arquivos enviados, configurações e chaves em uma rotina própria: o comando copia o banco, não a aplicação inteira.

`routes/console.php` prevê backup diário às 03h00 e verificação de saúde a cada hora, no fuso configurado da aplicação. É necessário manter o agendador ativo: `php artisan schedule:work` em desenvolvimento ou uma tarefa do sistema na implantação.

Para restaurar, consulte `php artisan backup:restaurar --help`. O comando recebe o nome de um arquivo do diretório de backups e exige `--force`, pois substitui o banco atual. Pare os processos que gravam no banco, preserve uma cópia atual e teste o procedimento em ambiente separado antes de uma restauração real. O estado de manutenção anterior é preservado.

O proprietário pode consultar `GET /monitoramento`. Banco indisponível, armazenamento sem escrita, jobs falhos ou ausência de backup SQLite válido e recente geram atenção/HTTP 503. Em MySQL/PostgreSQL, backup externo não verificado aparece como aviso separado e, sozinho, não derruba a disponibilidade. Configure e confira o backup nativo desses bancos.

### Estrutura e rotas

```text
app/Actions/             Regras de pedidos, conta, estoque, caixa e assistente
app/Http/Controllers/    Entrada HTTP e páginas Inertia
app/Http/Requests/       Validação e autorização
app/Models/              Entidades e relacionamentos
app/Policies/            Autorizações do domínio
app/Jobs/                Processamento do assistente
app/Console/Commands/    Backup, restauração e saúde
database/                Migrations, factories e seeders
resources/js/pages/      Visão geral, salão, comandas e administração
resources/js/components/ Componentes compartilhados e chat
resources/js/lib/        Formatação, vendas e navegação por papel
resources/css/app.css    Tema e estilos compartilhados
routes/                  Rotas web, configurações e agendamento
tests/                   Testes PHP de domínio e fluxos HTTP
```

As entidades principais são usuários, setores, mesas, comandas, pedidos, itens, pagamentos, caixas, ingredientes, fichas técnicas, movimentações e inventários. Chaves estrangeiras preservam os vínculos de auditoria.

As páginas operacionais são `/dashboard`, `/salao`, `/comandas/{comanda}`, `/producao`, `/caixas`, `/cardapio`, `/usuarios` e `/estoque`. Exigem autenticação, verificação de e-mail e autorização para a ação. O relatório fica em `/estoque/relatorio.csv`; a configuração da conta, em `/settings/profile` e `/settings/security`. Para a lista completa, execute `php artisan route:list --except-vendor --no-interaction`.

### Testes e manutenção

```powershell
php artisan test --compact --no-interaction
npm exec -- vp test run resources/js/lib/navegacao.test.ts
npm run types:check
npm run check
php vendor/bin/phpstan analyse --no-progress

# Depois de alterar PHP.
php vendor/bin/pint --dirty --format agent

# Depois de alterar o frontend.
npm run build

# Regenerar rotas TypeScript quando necessário.
php artisan wayfinder:generate --with-form --no-interaction
```

A suíte PHP padrão usa SQLite em memória e dublês de serviços externos. Ela não comprova concorrência em MySQL/PostgreSQL, homologação fiscal, impressão física ou tempo de resposta de um modelo real. O teste frontend verifica navegação por papel e normalização da busca. Valide o banco e a infraestrutura escolhidos antes de instalar no cliente.

Se houver erro de escrita em views ou logs nos testes, confira as permissões de `storage/`; não desative testes. Se a interface continuar antiga após o build, recarregue com `Ctrl + F5`.

### Pendências para implantação

- Emissão fiscal ainda não implementada/homologada, inclusive para operação no Distrito Federal. É preciso definir documento e provedor com a contabilidade e validar certificado, credenciamento e fluxo de emissão.
- Sem operação offline completa nem sincronização de pedidos. Com o servidor em outra loja, o restaurante depende da conexão com ele.
- Layout térmico de 80 mm e controle de impressão existem; falta homologação com equipamento físico.
- Uma empresa e uma unidade; sem delivery, marketplaces, reservas ou multiunidade implementados.
- Sem interface de administração completa do ciclo de vida dos usuários.
- A infraestrutura de produção depende de provisionamento, HTTPS, segredos, e-mail, serviços de fila/agendador, backup externo à máquina e restauração testada. `artisan serve` é para desenvolvimento.
- A automação de testes foi alinhada para PHP 8.5; o resultado local não substitui a execução no servidor escolhido.

### Licença

O projeto deriva do Laravel React Starter Kit, cujo `composer.json` declara MIT. Antes de distribuir o produto, revise a licença final e as licenças das dependências e dos ativos usados.
