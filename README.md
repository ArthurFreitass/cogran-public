# COGRAN — Controle e Gestão de Insumos

Aplicação web acadêmica para acompanhar insumos, estoque, inventários, produção
e consumo de materiais. Desenvolvida como Trabalho de Conclusão de Curso em
equipe, no contexto da formação técnica do SENAI.

O objetivo é reunir operações de estoque e informações de planejamento em uma
aplicação com permissões, histórico e auditoria. Este projeto não representa
implantação oficial, homologação industrial ou aprovação de políticas pela empresa.

## Funcionalidades

| Módulo | Recursos principais |
| --- | --- |
| M1 — Acesso | Autenticação, sessões, troca e redefinição de senhas, usuários, cargos e permissões |
| M2 — Insumos | Categorias, unidades, insumos, custos versionados e parâmetros de reposição |
| M3 — Estoque | Entradas, saídas, perdas, devoluções, consumo, estornos compensatórios e histórico |
| M4 — Inventários | Corte do saldo virtual, contagens versionadas, divergências e ajustes sujeitos a aprovação |
| M5 — Produção e consumo | Produção por lote, parâmetros versionados, estimativas e consumo efetivo separado |
| M6 — Arquivos | Modelos CSV/XLSX, pré-visualização, importação atômica, histórico e exportação |
| M7 — Planejamento | Dashboard, indicadores, alertas e cronograma de cobertura e reposição |
| M8 — Relatórios | Consultas operacionais e gerenciais, exportação e impressão/Salvar como PDF |
| M9 — Administração | Parâmetros globais versionados e consulta/exportação autorizada da auditoria |

O saldo é calculado a partir das movimentações. Ajustes exigem solicitação e
decisão independente; estornos preservam a operação original. Permissões e
escopos são validados no servidor.

## Tecnologias e arquitetura

- PHP orientado a objetos, PDO e consultas preparadas; sem framework pesado.
- MariaDB/InnoDB, chaves estrangeiras, índices e triggers.
- HTML5, CSS local do design system e JavaScript em módulos ES.
- CSV/XLSX com extensões nativas do PHP, sem pacote de planilhas de terceiros.
- Execução local originalmente em Windows/XAMPP.

**Ambiente originalmente validado: PHP 8.0.30 x64 e MariaDB 10.4.32.** Essas versões
históricas não são uma recomendação atual para produção. A compatibilidade com
versões modernas não foi demonstrada nesta preparação. O assistente SQL é
conservador e verifica MariaDB 10.4.32; uma atualização de plataforma exige revisão
e nova validação. Não exponha diretamente o servidor local à internet.

O runtime não requer Composer, Node, Docker, CDN ou compilação de CSS.

Fluxo MVC: requisição → rota → Controller → Service → Repository/PDO → banco;
o Controller responde com uma View ou JSON. As regras de negócio e transações
permanecem nos Services.

```text
app/
  Controllers/     Requisições e respostas
  Core/            Roteamento, conexão, sessão e renderização
  Middleware/      Autenticação, autorização e CSRF
  Models/          Objetos de domínio utilizados
  Repositories/    Consultas e persistência
  Services/        Regras, validações e transações
  Views/           Templates da interface
config/            Políticas públicas e exemplos de configuração
database/
  schema.sql       Esquema final consolidado M1–M9
  seeds.sql        Somente cadastros técnicos de inicialização
  verificacoes/    Diagnósticos exclusivamente de leitura
public/            Único diretório que deve ser servido pela web
routes/            Mapa de rotas web
scripts/           Instalação, bootstrap, recuperação e diagnósticos
storage/           Diretórios privados de execução, inicialmente vazios
tests/             Testes unitários, integração e suporte isolado
```

## Requisitos

Para reproduzir o ambiente validado:

- Windows x64, Windows PowerShell 5.1 e instalação local do XAMPP compatível.
- PHP CLI 8.0.30 e MariaDB 10.4.32.
- Extensões PHP: pdo_mysql, mbstring, bcmath, fileinfo, iconv, json, session,
  openssl, zip, SimpleXML, dom, xmlreader, xmlwriter e zlib.
- Para os testes: pdo_sqlite e curl; proc_open disponível.
- Permissão de escrita nos diretórios privados de storage e no diretório de sessões.
- Para Apache: mod_rewrite e AllowOverride compatível com os arquivos .htaccess.

Confira o executável efetivamente utilizado:

```powershell
& C:\xampp\php\php.exe -v
& C:\xampp\php\php.exe -m
```

Se usar outra pasta do XAMPP, adapte os caminhos ou os parâmetros dos assistentes.
Não há instaladores nem binários de terceiros incluídos no repositório.

## Instalação nova

Este procedimento destina-se a **um banco que ainda não existe**. Não é um roteiro
de atualização, restauração ou implantação sobre uma base com dados. O instalador
recusa qualquer banco existente, inclusive vazio, e não possui opção de sobrescrita.

### 1. Preparar os arquivos

Extraia ou clone os arquivos em uma pasta local, por exemplo C:\cogran-public.
Abra o PowerShell nessa pasta. Não copie configurações nem dados de outra instalação.

### 2. Criar o banco novo

Inicie manualmente o MariaDB pelo XAMPP. Execute com uma conta local de manutenção
autorizada a criar banco, estrutura e triggers:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\instalar_banco.ps1 -Banco cogran_novo -ContaManutencao root
```

O nome cogran_novo é apenas um exemplo. O padrão do assistente é cogran; um banco
com esse nome já existente será recusado. A conta root é somente um exemplo da
instalação local do XAMPP: utilize a conta de manutenção autorizada no seu ambiente.

O assistente mostra o destino, exige a frase CRIAR BANCO NOVO e solicita a senha
com entrada protegida. Não coloque senhas na linha de comando. Parâmetros opcionais:
`-PhpExecutable 'D:\xampp\php\php.exe'` e `-PortaMariaDB 3306`.

A primeira distribuição pública utiliza diretamente o esquema final M1–M9:

1. Identificar o servidor local e confirmar o nome do banco novo.
2. Recusar um banco existente antes de executar qualquer DDL.
3. Criar o banco novo e executar database/schema.sql.
4. Executar database/seeds.sql, uma única vez.
5. Validar estrutura, dados iniciais e integridade referencial.

O schema consolidado já contém todas as colunas, índices, CHECKs, chaves
estrangeiras e triggers necessários aos nove módulos. Não é necessário obter ou
executar arquivos históricos do desenvolvimento. As FKs permanecem habilitadas
durante toda a criação; os objetos são declarados em ordem de dependência.

O instalador mantém o destino selecionado na conexão e adapta apenas a linha
de seleção dos seeds em memória. Não existe um processo de atualização de versões
anteriores nesta primeira distribuição. Novas mudanças estruturais poderão exigir
migrações futuras; elas deverão ter um procedimento próprio, com backup e testes.
Nunca reaplique o schema em um banco parcialmente instalado ou em uso.

Resultado esperado antes do primeiro administrador: **33 tabelas, 31 triggers,
70 chaves estrangeiras, 126 índices, 295 colunas e 49 CHECKs**. São criados 121 registros técnicos:
5 cargos, 27 permissões, 78 vínculos cargo/permissão, 6 tipos de movimentação,
4 modelos de consumo e o motivo técnico de entrada Saldo inicial.

Não são criados usuários, categorias, unidades, insumos, lotes, movimentos,
inventários, consumos, parâmetros industriais, sessões ou auditorias. Não há dump,
contas pré-cadastradas, dados exportados da demonstração ou senhas padrão.

**Falha parcial:** DDL possui commits implícitos. Em erro, o assistente interrompe
no primeiro comando com falha e identifica a etapa. Preserve o banco parcial para
análise. Não reexecute o instalador ou migrações, não apague objetos e não restaure
automaticamente. Qualquer recuperação exige decisão específica do responsável.

### 3. Configurar a aplicação

```powershell
if ((Test-Path .\config\app.php) -or (Test-Path .\config\database.php)) {
    throw 'Configuração local já existe. Revise-a sem sobrescrever.'
}
Copy-Item .\config\app.example.php .\config\app.php
Copy-Item .\config\database.example.php .\config\database.php
```

O instalador SQL não cria nem preenche essas configurações. Essa etapa é obrigatória:
o assistente de administrador lê config/database.php **desta mesma cópia**, sem
utilizar automaticamente o nome ou a conta informados ao instalador.

Faça isso somente se os arquivos locais ainda não existirem. Edite database.php
com host, porta, nome do banco realmente criado e credenciais locais.
CONFIGURE_LOCALMENTE é um marcador, nunca uma senha de acesso.

Prefira uma conta própria de aplicação com apenas SELECT, INSERT, UPDATE e DELETE
no banco correspondente. O bootstrap e o login funcionam com esses acessos.
Os guardas de estrutura existentes em outros módulos também consultam os triggers:
no MariaDB 10.4.32, sua visibilidade exige TRIGGER no banco correspondente.
Sem essa visibilidade, esses módulos podem responder com indisponibilidade (503).
O responsável deve avaliar essa concessão, que também permite manutenção de
triggers; não é uma permissão exclusiva de leitura. A conta de manutenção que
aplica o schema deve ser separada. Nenhum assistente concede privilégios.
A revisão dessa dependência para produção permanece pendente.

Em app.php:

- base_path vazio para um servidor cujo DocumentRoot é public.
- Se publicar localmente em uma subpasta, informe o prefixo real da URL, por
  exemplo /cogran/public.
- Preserve timezone UTC para armazenamento e debug false.

Nunca envie app.php, database.php ou qualquer configuração local ao GitHub.

### 4. Criar o primeiro administrador

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\criar_admin.ps1
```

Se necessário, informe `-PhpExecutable 'D:\xampp\php\php.exe'`.
Antes de solicitar a senha, o assistente confere a conexão e mostra host, porta,
banco e versão do PHP, sem divulgar a conta de conexão. Confirme digitando o nome
exato do banco novo. Depois informe nome, login e senha provisória com confirmação
protegida. O diretório corrente não muda a configuração usada pelo script.

Para conferir o destino sem criar conta:

```powershell
& C:\xampp\php\php.exe .\scripts\criar_admin.php --diagnostico
```

CONFIGURACAO_AUSENTE indica que a etapa 3 não foi concluída nesta cópia.
BANCO_INCORRETO indica divergência entre o nome confirmado e a configuração.
BANCO_INEXISTENTE, BANCO_INDISPONIVEL e ACESSO_BANCO_NEGADO orientam a conferência
local da conexão; nunca compartilhe credenciais. PERMISSAO_ESCRITA exige revisar
os acessos autorizados ao banco novo. SENHA_REJEITADA descreve a regra violada.
USUARIOS_EXISTENTES impede repetir o bootstrap; use o acesso existente ou uma
recuperação autorizada. Em falha transacional, pare para análise e não reinstale
o banco. O assistente não altera configurações nem recupera automaticamente.

Não envie os arquivos locais de configuração ao GitHub.
Ele recusa uma base que já contenha usuários. A senha deve atender à política
técnica do projeto; será exigida sua troca no primeiro acesso.

Não há uma conta admin ou senha conhecida previamente. Guarde as credenciais
escolhidas em local privado. Não as inclua no README, em scripts ou em capturas.

### 5. Iniciar localmente

Uma opção para desenvolvimento, sem depender do Apache:

```powershell
& C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
```

Abra http://127.0.0.1:8080/login. Entre com a conta criada, troque a senha e faça
novo login. Ctrl+C encerra somente esse servidor PHP.

Alternativamente, configure o Apache para servir somente public. O arquivo
public/.htaccess contém o roteamento sem um RewriteBase fixo. Se usar a estrutura
tradicional htdocs/cogran/public, ajuste base_path para /cogran/public.

O servidor embutido do PHP destina-se a desenvolvimento local, não à produção.

### 6. Configuração operacional

A instalação começa vazia. Cadastre categorias, unidades e insumos antes de
registrar operações. Configure custos, reposição, parâmetros e permissões somente
conforme decisões autorizadas.

Motivos de saída/perda e causas de divergência são catálogos operacionais. Não são
preenchidos com classificações institucionais presumidas. A versão atual não oferece
uma tela administrativa geral para esses catálogos: a definição/carga autorizada
deve ser planejada pelo responsável técnico antes dessas operações. Não use
consumo, estorno ou ajuste para contornar essa dependência.

O lote de produção é identificado por código no fluxo de produção existente.
Fatores, tolerâncias e prazos devem ser informados explicitamente; não são
inventados pela instalação. O gerador e os pacotes de demonstração do ambiente
original não integram esta primeira publicação.

## Testes

Execute a seleção de testes em memória, sem conectar ao banco configurado:

```powershell
& C:\xampp\php\php.exe .\tests\executar.php
```

Para validar a instalação completa em uma instância MariaDB nova e descartável:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\support\validar_instalacao.ps1
```

Esse helper cria diretório exclusivo em TEMP, escolhe porta diferente de 3306,
verifica a identidade da instância e usa uma cópia temporária dos arquivos públicos.
Testa instalação, recusa de sobrescrita, falha parcial de DDL, bootstrap, login,
troca obrigatória, rotas M1–M9 e assets. Se Edge estiver disponível no caminho
Windows usual, captura a tela de login em desktop e celular. O navegador é iniciado
com perfil exclusivo e --no-sandbox somente nesse ensaio local descartável.
No final, encerra seus próprios processos e remove somente seus temporários.
Não inicia, para ou reinicia serviços do XAMPP.

Testes avançados de transações e concorrência:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\support\executar_m4_mariadb.ps1 -Suite M5
```

O helper também aceita M4, M5Consolidado, M6, M7, M8 e M9; utiliza somente uma
instância sintética isolada. Leia os testes antes de executar outras ferramentas.
O teste catalogo_acesso.php consulta o banco configurado, diferentemente da seleção
em memória; não faz parte de tests/executar.php.

Os testes .mjs requerem Node e, nos casos visuais, Edge. São ferramentas opcionais
de desenvolvimento, sem dependência no runtime. A validação desta preparação não
comprova compatibilidade em todos os navegadores, sistemas ou versões recentes.

## Segurança e operação

- Nunca servir app, config, database, scripts, storage ou tests pela web.
- Preservar RBAC, escopos, CSRF, cookies protegidos e regeneração de sessão.
- Credenciais são geradas/escolhidas localmente; senhas usam password_hash e
  password_verify. Os valores sintéticos de testes não são contas da instalação.
- Configurações, uploads, exports, sessões, logs e backups devem permanecer privados.
- O .gitignore não protege um upload manual pelo site do GitHub: selecione os
  arquivos públicos e revise a lista antes de enviar.
- Importações têm validação no servidor, limites e transação atômica. Em erro,
  nenhum conjunto parcial de registros é confirmado.
- Use scripts de manutenção somente com autorização. Recuperação excepcional do
  administrador: scripts/redefinir_senha_admin.ps1, em console local protegido.
- Avaliação de alertas por CLI grava alertas/auditoria; não é leitura. Não configure
  agendamento automaticamente. A instalação não agenda nenhuma rotina.
- Futuras atualizações de bancos existentes exigirão backup restaurável, janela de manutenção
  e revisão das alterações. Este instalador não é um migrador incremental.

## Limitações conhecidas

- Regras operacionais e parâmetros institucionais permanecem sujeitos à validação
  dos responsáveis. Não representam políticas oficiais da empresa.
- M5: decisões D04/D09/D16 são políticas técnicas provisórias; QP representa aves
  efetivamente processadas, base de peso e fonte INFORMADO/APURADO são explícitas,
  confirmação requer usuário independente e saldo insuficiente impede baixas parciais.
- Modelo D funciona por LOTE. DIA e EVENTO estão bloqueados até definição de
  identificação, distribuição, rastreabilidade e prevenção de duplicidade.
- M6: modelos técnicos v1 e decisões D06/D07 continuam provisórios. Limites:
  5 MiB por arquivo, 10.000 linhas e 25 MiB de conteúdo XLSX descompactado,
  configurados centralmente; processamento exclusivamente atômico.
- M7: prazos de atraso precisam ser configurados. Não são gerados atrasos com
  prazos institucionais presumidos. Gerenciamento de alertas usa a combinação
  provisória das permissões existentes.
- M8: processamento síncrono e limitado; PDF utiliza a impressão do navegador.
  Não há exportação assíncrona, API REST pública ou integração automática com legado.
- Proteções transacionais da aplicação não tornam o histórico inviolável para um
  administrador privilegiado do banco. A não sobreposição de inventários é
  protegida pelo serviço; escrita SQL privilegiada exige controles operacionais.
- Desempenho em produção, D21 e cenários não cobertos não devem ser considerados
  homologados por esta publicação acadêmica.

## Autoria

O COGRAN foi desenvolvido em equipe como Trabalho de Conclusão de Curso do SENAI.

## Licença

Este projeto é distribuído sob a licença MIT. Consulte o arquivo LICENSE para mais informações.

Recursos de terceiros mantêm seus próprios avisos e condições de licenciamento aplicáveis.

Os ícones incorporam um subconjunto do Lucide (ISC), com partes herdadas do Feather (MIT).
Consulte [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md) para fontes, atribuições e avisos integrais.
