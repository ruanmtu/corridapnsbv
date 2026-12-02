# Corrida da Paróquia Nossa Senhora da Boa Viagem — site de inscrições

Este repositório é publicado direto na `public_html` da Hostinger (corridapnsbv.xyz).

- `app/config.php` **não fica no repositório**: ele existe só no servidor, com a senha do banco.
  Para uma instalação nova, copie `app/config.exemplo.php` para `app/config.php` e preencha.
- As pastas `uploads/` (comprovantes) e `midia/` (imagens das modalidades) também ficam só no servidor.
- Os arquivos de banco e o guia completo estão em `_instalacao/` (pasta bloqueada para acesso pela web).
- O banco se atualiza sozinho no primeiro acesso depois de cada envio.

---

# Plataforma de Inscrições — Corrida da Padroeira

Sistema completo em **PHP 8 + MySQL**, sem bibliotecas para instalar, pronto para a Hostinger.

## O que vem no pacote

```
database.sql        → banco de dados (importar no phpMyAdmin)
public_html/        → conteúdo para enviar à pasta public_html do domínio
  index.php         → página inicial do evento
  cadastro.php      → criar conta
  login.php         → entrar
  painel.php        → área do participante (modalidades + minhas inscrições)
  inscricao.php     → formulário de inscrição
  pagamento.php     → cupom, Pix (QR Code + copia e cola) e envio do comprovante
  install.php       → cria o primeiro administrador (apagar depois!)
  admin/            → painel da organização (login separado)
  app/              → código interno (bloqueado para acesso direto)
  uploads/          → comprovantes (bloqueado para acesso direto)
```

## Instalação na Hostinger (passo a passo)

1. **Banco de dados** — hPanel › *Bancos de Dados* › *Gerenciamento*: crie um banco MySQL e um usuário.
   Anote: nome do banco, usuário e senha.
2. **Importar** — clique em *Entrar no phpMyAdmin*, selecione o banco, aba *Importar*, escolha `database.sql` e execute.
3. **Enviar arquivos** — hPanel › *Gerenciador de Arquivos* › `public_html` do seu domínio.
   Envie **o conteúdo** da pasta `public_html` deste pacote (pode subir o .zip e usar *Extrair*).
4. **Configurar** — edite `public_html/app/config.php` com os dados do banco e o endereço do site
   (ex.: `https://corridadapadroeira.com.br`, sem barra no final).
5. **SSL** — hPanel › *Segurança* › *SSL*: ative o certificado gratuito (o site força HTTPS).
6. **Primeiro admin** — acesse `https://seudominio.com.br/install.php`, crie o administrador e
   **apague o arquivo `install.php`** no Gerenciador de Arquivos.
7. **Painel** — entre em `https://seudominio.com.br/admin/` e vá em **Configurações**:
   nome e data do evento, local, prazo das inscrições, WhatsApp e, principalmente, a **chave Pix**.
   Use o "Testar a chave" para conferir no app do banco se aparece o nome certo do recebedor.
8. Revise as **Modalidades** (já vêm *Caminhada 2 km* e *Corrida Kids 150 m – até 12 anos*, com valores de exemplo) e crie os **Cupons**.

## Como funciona o pagamento

**Pix + comprovante**
- O sistema gera o QR Code e o "copia e cola" do Pix **com o valor exato** (já com o desconto do cupom), direto para a chave da paróquia.
- O participante paga e anexa o print/PDF do comprovante → as inscrições são **confirmadas na hora** e cada atleta recebe o número.
- Na aba **Conferência**, a gestão confere se cada comprovante bate com o **valor** e o **destinatário** e marca **Conferido**
  (ou registra uma **divergência**, que aparece para o atleta com a opção de enviar outro comprovante).
  A lista segue a ordem de envio e mostra **"Você parou aqui"** no primeiro pedido ainda não conferido.

**Cupons**.

## Como funciona o pagamento

**Modo padrão — Pix + comprovante (não precisa de conta em nenhum gateway)**
- O sistema gera o QR Code e o "copia e cola" do Pix **com o valor exato** (já com o desconto do cupom), direto para a chave da paróquia.
- O participante paga e envia o print/PDF do comprovante → a inscrição vai para **"Comprovante em análise"**.
- No painel, a equipe abre a inscrição, confere o comprovante com o extrato e clica **Confirmar pagamento**.
  Nesse momento é gerado o **número da inscrição** (em ordem de confirmação) e ela aparece nas confirmadas.

**Modo automático — Mercado Pago (opcional)**
- Em *Configurações*, escolha "Usar Mercado Pago: Sim" e cole o **Access Token de produção**
  (mercadopago.com.br/developers › Suas integrações › Credenciais).
- O Pix passa a ser gerado pelo Mercado Pago e a inscrição é **confirmada sozinha** quando o pagamento cai
  (a página do participante atualiza automaticamente). Não precisa de comprovante.
- O Mercado Pago cobra uma taxa por Pix recebido; confira a tarifa atual na sua conta.

**Cupons**: percentual sobre o valor da modalidade, com limite de usos, validade e modalidade opcionais.
Cupom de 100% confirma a inscrição sem pagamento.

## Perfis de acesso ao painel

| Perfil | Pode |
|---|---|
| **Gestão da corrida** | Visão geral, lista e detalhes das inscrições, ver comprovantes, confirmar/cancelar, gerar PDF e planilha |
| **Administrador** | Tudo do operador + modalidades, cupons, usuários do painel, contas do site (redefinir senha), editar dados e configurações |

## Relatórios

- **PDF em paisagem (A4)** — botão *Gerar PDF* na lista de inscrições (respeita os filtros).
  Colunas: ordem, nº da inscrição, nome, CPF, nascimento, idade até 31/12, modalidade, camisa, contato, e-mail,
  informações adicionais (ex.: responsável), cupom, valor e situação. No final: totais por modalidade e **quantidade de camisetas por tamanho**.
- **Planilha (CSV)** — abre no Excel e no Google Planilhas.

## Modalidades e campos do formulário

Cada modalidade tem: nome, distância, descrição, valor, idade mínima/máxima (calculada pela idade que a pessoa
completa até 31/12 do ano do evento), limite de vagas, tamanhos de camiseta e **campos adicionais** (texto, número,
data, lista de opções ou sim/não, obrigatórios ou não). Os campos fixos de toda inscrição são: nome, CPF, nascimento,
idade, tamanho da camiseta, telefone/WhatsApp e e-mail, além do aceite do termo de participação.

## Segurança incluída

Senhas com hash (bcrypt), proteção CSRF em todos os formulários, consultas preparadas (sem SQL injection),
limite de tentativas de login, pastas `app/` e `uploads/` bloqueadas, comprovantes só visíveis para a equipe logada,
validação de CPF, e cada participante só vê as próprias inscrições.

## Dicas

- "Esqueci a senha": o participante fala com a organização e o admin redefine em *Contas do site*.
- Inscrições "aguardando pagamento" ocupam vaga. Se houver limite de vagas, cancele as abandonadas no painel.
- Faça backup do banco periodicamente (hPanel › Bancos de Dados › phpMyAdmin › Exportar).


## Inscrições por pedido (carrinho)
- Na área do participante, cada modalidade tem um seletor de quantidade e o botão **Adicionar**.
- No **carrinho**, a pessoa ajusta as quantidades e preenche os dados de cada atleta: nome, CPF,
  data de nascimento, idade até 31/12 (calculada sozinha), tamanho da camiseta e os campos extras
  da modalidade (ex.: responsável na Corrida Kids).
- Ao confirmar, nasce um **pedido** com todos os atletas. Na página de pagamento aparecem a chave Pix, o
  titular, o QR Code com o **valor total** (por modalidade × quantidade, com o cupom aplicado) e o envio
  **obrigatório** do comprovante.
- Ao anexar o comprovante, todos os atletas do pedido são confirmados e numerados. Na Gestão da Corrida,
  a aba **Conferência** mostra cada comprovante (clique para ampliar) ao lado do valor e do destinatário
  esperados, com o botão **Conferido** e o progresso "X de Y conferidos".

## Pagamento (configuração atual)
O Pix cai **direto na conta** da chave (celular) **(88) 98818-7915**, destinatário **Paróquia Nossa Senhora da Boa Viagem**.
Na página de pagamento o atleta vê a chave (botão "Copiar chave"), o **QR Code com o valor exato**
(gerado no próprio servidor, sem serviço externo) e o Pix Copia e Cola. O **envio do comprovante é
obrigatório**: é ele que confirma a inscrição. Se o comprovante chegar por WhatsApp, a gestão pode
anexá-lo na página do pedido (isso também confirma as inscrições e manda o pedido para a conferência).
A chave, o destinatário mostrado e o nome do QR são editados em **Dados da corrida › Recebimento via Pix**.

## Acessos da plataforma (v2)

| Acesso | Quem | Onde entra | O que faz |
|---|---|---|---|
| **Participante** | atletas | site (`/login.php`) | cria conta, inscreve a família, paga via Pix, acompanha a inscrição, lê o regulamento |
| **Gestão da corrida** | organização da paróquia | `/admin/` | inscrições e relatórios, **pedidos e comprovantes**, **recebimentos**, dados da corrida (data, horário, local de saída, abertura/encerramento das inscrições), **regulamento**, modalidades (cards), cupons, contas do site |
| **Administrador** | equipe da plataforma | `/admin/` | tudo da gestão + **controle dos usuários** do painel |

Crie os usuários da gestão em **Usuários do painel** (perfil "Gestão da corrida").

### Já tinha instalado a versão anterior?
Basta enviar os arquivos novos por cima, **sem substituir `app/config.php`**: no primeiro acesso o sistema
atualiza o banco sozinho (arquivo `app/migrar.php`). O `atualizacao_v2.sql` fica como alternativa manual —
não importe se o site já foi acessado com a versão nova. Usuários "operador" viram "Gestão da corrida".
Instalação nova: use só o `database.sql`.

## Identidade visual (Festa de Nossa Senhora da Boa Viagem)

As cores, fontes e imagens seguem o cartaz da festa:

| Elemento | Valor |
|---|---|
| Azul mariano (principal) | `#0A4787` |
| Dourado (filetes e destaques) | `#C6AE72` |
| Azul-névoa (fundos, flores) | `#DBE5F2` / `#EEF3F9` |
| Fontes | Anton (números e "1ª CORRIDA"), Cinzel (títulos em caixa alta), Cormorant Garamond (títulos), Great Vibes (caligrafia "Boa Viagem"), Lato (textos) |

Imagens em `public_html/assets/img/` (pode trocar mantendo o mesmo nome):
- `logo-paroquia.png` (brasão em azul) e `logo-paroquia-branco.png` (para fundo azul)
- `nossa-senhora.jpg` (destaque da página inicial), `cartaz-corrida.jpg` (cartaz da 1ª Corrida), `cartaz-festa.jpg` (cartaz da festa)
- `corredor.png`, `corredor-branco.png`, `corredor-dourado.png` (silhueta do corredor, usada nos cards e nas telas de acesso)
- `flores.jpg` / `flores.png` (cantos florais)
- `favicon.png` (ícone da aba do navegador)
- O brasão do PDF fica em `public_html/app/logo-pdf.jpg`

O texto "2026 · 13 a 23 de dezembro" do topo do site é editável em **Configurações › Período da festa**.


## E-mails automáticos (confirmação e "esqueci minha senha")
O site manda e-mails sozinho, no visual da festa:
- **Inscrições confirmadas**: quando o atleta anexa o comprovante, com o número de cada atleta, data, local e link do pedido.
- **Comprovante com problema**: quando a gestão registra uma divergência na aba Conferência, com o motivo e o link para enviar outro.
- **Criar nova senha**: o atleta clica em "Esqueci minha senha" na tela de entrar e recebe um link que vale por 1 hora (uso único).

Para ligar:
1. No painel da Hostinger, em **E-mails › Contas de e-mail**, crie uma caixa (ex.: `inscricoes@corridapnsbv.xyz`).
2. Entre como **administrador** e abra **E-mail de envio** (menu Administração). Informe esse e-mail e a senha dele
   (servidor `smtp.hostinger.com`, porta `465`, SSL), marque **Enviar e-mails automáticos** e salve.
3. Use **Mandar um e-mail de teste**. Se der erro, a mensagem explica o motivo (ex.: senha errada).
O quadro **Últimos envios** mostra o que foi enviado ou falhou. Com o envio desligado, a página "Esqueci minha senha"
orienta o atleta a falar com a organização pelo WhatsApp.

## Comprovante de inscrição (PDF)
Quando a inscrição é confirmada, o sistema gera o **comprovante de inscrição** personalizado (uma página por atleta):
número de inscrição, nome, CPF, data de nascimento, idade em 31/12, modalidade, distância, camiseta, e-mail, telefone,
campos extras (ex.: responsável), data/horário/local da corrida, pedido, valor, cupom, forma de pagamento,
código de autenticação e um QR Code para a retirada do kit.
- Vai **anexado ao e-mail de confirmação**.
- O atleta baixa em **Meus pedidos** e na página do pedido.
- A gestão abre na página do pedido (todos os atletas) ou na página de cada atleta.

## Usuários
- **Gestão › Usuários**: contas criadas no site pelos atletas. A gestão pode **alterar a senha** e **excluir** o usuário
  (a exclusão apaga também os pedidos, inscrições e comprovantes dele; é preciso digitar EXCLUIR para confirmar).
- **Administração › Usuários do painel**: quem acessa a Gestão da Corrida (somente administrador).
- **Administração › E-mail de envio**: conta que envia os e-mails automáticos (somente administrador).

## Encerrar as inscrições de uma modalidade
Em **Gestão › Modalidades**, clique em **Encerrar inscrições** na linha da modalidade (ou escolha "Inscrições: Encerradas"
ao editar). A modalidade continua aparecendo no site com o selo **Inscrições encerradas**, sem botão de inscrição;
quem já tinha ela no carrinho a perde automaticamente. As inscrições já feitas não mudam. Para voltar, **Reabrir inscrições**.

## Corrigir uma ficha já confirmada
Em **Inscrições** (ou no pedido) abra o atleta e use **Editar ficha de inscrição**: nome, CPF, nascimento, camiseta,
telefone, e-mail e campos extras (ex.: responsável). O número de inscrição continua o mesmo, o painel do cliente
e o comprovante em PDF passam a mostrar os dados novos, e — com a opção marcada — o **novo comprovante** é enviado
por e-mail para a conta que fez a inscrição.
