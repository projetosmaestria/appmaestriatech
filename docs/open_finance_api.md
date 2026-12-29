# API do Open Finance do MaestriaTech

O MaestriaTech é a ponte do extrato bancário (Open Finance da TecnoSpeed) para qualquer sistema, em qualquer ambiente,
pelo endereço dele. Não tem relação com o MaestriaTech ERP nem com as contas vinculadas por ele (chamado 52445).

- Endereço: `<endereço do portal MaestriaTech>/api/open_finance/...` (local: `http://localhost/maestriatech/api/open_finance/...`).
- Código: `application/controllers/Open_finance_api.php`; token em `open_finance_tokens` (`sql/2026-12-14_open_finance_api_tokens.sql`).
- Só lê o que a rotina automática grava (`php index.php crons open_finance`, a cada 30 minutos): busca o extrato às
  04h, 10h e 14h (e de novo cerca de 30 minutos depois de cada pedido ao banco, às 04h e às 10h) e, na conta que acabou de ser liberada pelo banco, logo na primeira passada. A única chamada à
  TecnoSpeed feita pela API é o cadastro de uma conta nova.

## Antes de usar

1. Cadastre a unidade (filial) do cliente.
2. Em Habilitações, habilite o produto **SAX - OpenFinance** para a unidade: período e, no módulo OpenFinance, a
   quantidade de contas bancárias (ex.: 3). Ao salvar, a unidade ganha o token.
3. No card do produto, clique em **Ver Token API**: o quadro **API do Open Finance** mostra o endereço e o token
   (**Gerar token** quando a unidade ainda não tem; **Copiar token**; **Gerar novo** troca o token e o anterior para de
   valer na hora). Abaixo dele ficam as contas já cadastradas, com Inativar/Reativar.

As contas **não são cadastradas pelo MaestriaTech**: entram só pela API (`POST /conta`), até a quantidade em
"Usuários" do módulo OpenFinance (com 5, cabem 5 contas).

As vagas são somadas entre a matriz e as filiais (mesma raiz de CNPJ). Se o cliente também tem o MaestriaTech ERP vigente,
as contas ligadas pelo ERP também ocupam vaga.

Ocupam vaga a conta conectada e a **pendente** (aguardando a autorização, em validação no banco ou com falha na conexão):
com 3 contratadas, 1 ativa e 2 pendentes, a próxima é recusada com 409 até uma das pendentes ser revogada. A revogada e a
desligada não ocupam vaga, e a mesma conta bancária cadastrada mais de uma vez pelo ERP conta uma vez só. Pendente do ERP
que não vai mais ser usada: a equipe da MaestriaTech desliga em Gestão Open Finance > contas do pagador > Desligar.

O MaestriaTech ERP confere a mesma licença antes de ligar uma conta (Contas movimento > Open Finance): consulta
`POST maestriaerp_app/open_finance_licenca` (`cnpj` = CNPJ da empresa com o MaestriaTech ERP habilitado, `titular` = CNPJ da
filial da conta; **sem token**: quem chama é a API do MaestriaTech ERP, nossa), que devolve `limite` (Usuários do módulo
OpenFinance do grupo) e `em_uso_xkey` (contas do grupo cadastradas por esta API). Com `conta` (`hash`, `banco`, `agencia` e
`conta` da que está sendo ligada, que não conta contra ela mesma) e `documentos` (CNPJs das filiais do grupo), devolve
também `em_uso` (total conferido na TecnoSpeed), `pendentes` e `sem_acesso` (a TecnoSpeed não reconhece um dos CNPJs: o ERP
considera também as contas ligadas no banco dele); 503 se a TecnoSpeed não responder. O ERP recusa a conta nova sem vaga. O token desta API (`X-Token`) é só dos aplicativos de terceiros
em `api/open_finance/*`; o MaestriaTech ERP nunca o pede nem o envia.

## Autenticação

Em todas as chamadas:

| Header | Valor |
|---|---|
| `X-Token` | Token da unidade habilitada (também aceito como `Authorization: Bearer <token>`): diz de quem é a licença |
| `X-Cnpj` | CNPJ (ou CPF) do **titular da conta**, com ou sem máscara |

O token é o que autoriza e define a licença: a matriz usa o token dela para cadastrar e consultar contas de qualquer
titular (a própria matriz, as filiais ou outras empresas). Cada conta ocupa vaga na quantidade do módulo OpenFinance da
habilitação da unidade do token (Habilitações > Produtos), somada entre a matriz e as filiais. As consultas devolvem só
as contas do titular informado no `X-Cnpj`.

Limite: 120 chamadas por minuto por IP (429 depois disso).

## POST /api/open_finance/conta

O ponto principal: com os dados da conta, cadastra quando ainda não existe ou devolve o extrato quando já está liberada.

Corpo (JSON ou formulário):

| Campo | Obrigatório | Exemplo |
|---|---|---|
| `banco` | sim | `"033"` (código de 3 dígitos) |
| `agencia` | sim | `"4541"` |
| `agencia_digito` | não | `"7"` |
| `conta` | sim | `"13011534"` |
| `conta_digito` | não | `"4"` |
| `apelido` | não | `"Santander movimento"` (só no cadastro) |
| `titular_nome` | quando o `X-Cnpj` não é da unidade do token nem de uma filial dela | `"Empresa Coligada Ltda"` (razão social ou nome do titular, pedido pela TecnoSpeed; só no cadastro) |
| `inicio`, `fim` | não | `"2026-12-01"` ou `"01/12/2026"`; padrão: últimos 30 dias; no máximo 366 dias |

A conta é localizada pelo titular (`X-Cnpj`), pelo banco, pela agência e pelo número (sem zeros à esquerda; o dígito
não precisa vir).

| Situação da conta | Status | `situacao` | O que vem |
|---|---|---|---|
| Não cadastrada | 201 | `aguardando_consentimento` | `link_conector` para o titular abrir e dar o consentimento no banco |
| Cadastrada, o banco ainda não liberou | 200 | `aguardando_banco` | o mesmo `link_conector` (não cria outro cadastro) |
| Conexão com falha (`situacao_banco` = `FALHA_CONEXAO`) | 200 | `aguardando_consentimento` | a conexão quebrada é revogada no mesmo cadastro (a vaga continua ocupada) e vem o `link_conector` **novo**, com o `motivo_falha_anterior` |
| Liberada | 200 | `liberada` | `extrato` do período e o `saldo` da conta |
| Revogada pelo cliente (`POST /revogar`) | 200 | `aguardando_consentimento` | reativada se houver vaga (409 sem vaga), com o `link_conector` |
| Inativa (vaga liberada pela MaestriaTech) | 409 | | mensagem para pedir a reativação à MaestriaTech |

Cadastro repetido: a mesma conta (banco, agência e conta comparados sem o dígito e sem zeros à esquerda: "4340-0" = "4340",
"27511-5" = "27511") nunca é cadastrada duas vezes na TecnoSpeed. Chamadas repetidas ou ao mesmo tempo devolvem a conta já
cadastrada (200, com a situação dela); se a conta já existe na TecnoSpeed para o titular (cadastro anterior ou do ERP), o
`accountHash` dela é aproveitado, sem criar outro. A conta cadastrada com o token de outra unidade responde 409.

Resposta com a conta liberada:

```json
{
  "erro": false,
  "situacao": "liberada",
  "conta": {
    "id": 12, "apelido": "Santander movimento", "titular": "63354659000166",
    "banco": "033", "agencia": "4541-7", "conta": "13011534-4",
    "ativa": true, "liberada": true, "situacao_banco": "LIBERADO", "situacao_banco_descricao": "Liberado",
    "link_conector": "", "consentimento_ate": "2027-12-10",
    "saldo": 15234.87, "saldo_em": "2026-12-14 10:02:11",
    "ultima_busca": "2026-12-14 10:00:05", "ultima_busca_resultado": "4 transação(ões) nova(s).",
    "extrato_ate": "2026-12-14", "ultima_transacao": "2026-12-13"
  },
  "periodo": { "inicio": "2026-11-14", "fim": "2026-12-14" },
  "extrato": [
    { "data": "2026-12-13", "tipo": "C", "valor": 1500.00, "descricao": "PIX RECEBIDO FULANO", "documento": "E1234", "cnpj_cpf": "12345678000190", "pendente": false },
    { "data": "2026-12-13", "tipo": "D", "valor": 89.90, "descricao": "TARIFA", "documento": null, "cnpj_cpf": null, "pendente": false }
  ]
}
```

`tipo`: `C` entrada, `D` saída. `pendente`: lançamento que o banco ainda não efetivou (pode sumir ou mudar na próxima busca).

### Conexão com falha

Depois do consentimento, a TecnoSpeed confere a conexão com o banco. Se ela não conclui (ex.: "Falha na conexão open
finance informada pela Pluggy" ou "A conta open finance vinculada é diferente da conta cadastrada na API"), a conta fica
com `situacao_banco` = `FALHA_CONEXAO`, `falha_conexao` = `true`, o motivo em `motivo_falha` e `link_conector` vazio (o
link antigo não serve mais). Esperar não resolve: cadastre a conta de novo (`POST conta` com os mesmos dados) para
receber o link novo e peça ao titular para autorizar no banco **a mesma conta cadastrada** (banco, agência e conta). A
rotina confere as contas não liberadas a cada 30 minutos e, assim que a conexão fica ativa, já busca o extrato.

O `link_conector` devolvido depois da falha pode ter o mesmo endereço do anterior: vale de novo, porque a conexão antiga
foi revogada. Na primeira hora depois de gerar o link a conta continua `AGUARDANDO_CONSENTIMENTO`, mesmo que a TecnoSpeed
ainda devolva o motivo da tentativa anterior. Se a tentativa travar e não der para esperar, use `POST revogar` e depois
`POST conta`; não faça isso enquanto o titular estiver autorizando no banco.

Quando a própria TecnoSpeed já revogou a conexão ("Conector revogado após 7 dias sem resolução"), o `POST conta` devolve o
link que ela informa na consulta da conta. Sem link disponível, a resposta é 502 e a conta continua em `FALHA_CONEXAO`.

## GET /api/open_finance/contas

As contas do titular do `X-Cnpj` cadastradas com o token (ativas e inativas, com o `id` usado no extrato) e as vagas
da licença do token (de todos os titulares):

```json
{ "erro": false, "cnpj": "63354659000166", "contas": [ { "id": 12, "...": "..." } ],
  "vagas": { "limite": 3, "em_uso": 1, "livres": 2, "observacao": "..." } }
```

`em_uso` conta só as contas do MaestriaTech, inclusive as pendentes de autorização; as do MaestriaTech ERP são conferidas na TecnoSpeed ao cadastrar uma conta nova.

## GET /api/open_finance/extrato?conta=12&inicio=2026-12-01&fim=2026-12-14

Só o extrato de uma conta do CNPJ (`conta` = `id` de `contas`), no mesmo formato do POST.

## POST /api/open_finance/revogar

Revoga a autorização da conta na TecnoSpeed, **inativa a conta e libera a vaga na hora**: o cliente já pode cadastrar
outra conta no lugar. Use quando não vai mais usar a conta, quando ela foi autorizada errada (ex.: no Nubank, na conta
pessoal em vez da PJ), quando o banco recusou a conexão ou quando o titular precisa refazer o consentimento.

Corpo (JSON), um dos dois:

| Campo | Exemplo |
|---|---|
| `conta` (id devolvido em `contas`) | `{ "conta": 12 }` |
| `banco`, `agencia`, `conta` (número da conta) | `{ "banco": "260", "agencia": "0001", "conta": "385493950" }` |

Resposta 200: `situacao` = `revogada`, `conta` (inativa, `situacao_banco` = `REVOGADA_CLIENTE`) e `vagas` (limite, em uso
e livres já sem esta conta). Peça ao titular para cancelar também o compartilhamento antigo no app do banco (Open Finance >
Meus compartilhamentos).

Para usar a **mesma conta** de novo (ex.: refazer o consentimento na conta certa), chame `POST /conta` com ela outra vez:
a conta é reativada no mesmo cadastro (não cria outra na TecnoSpeed), volta a ocupar uma vaga e a resposta traz o
`link_conector` para o titular autorizar; sem vaga, 409. Em até 30 minutos depois da autorização a rotina confere a
liberação e o extrato volta a chegar.

No máximo uma revogação por conta a cada 10 minutos (429). Conta já revogada: 409 (a vaga já está liberada); conta
inativada pela MaestriaTech: 409 (só a MaestriaTech reativa); conta que não é do `X-Cnpj`/token: 404.

## Erros

Sempre `{ "erro": true, "mensagem": "..." }`:

| Status | Quando |
|---|---|
| 401 | Sem `X-Cnpj`/`X-Token` ou token inválido |
| 403 | A unidade do token sem habilitação vigente do SAX - OpenFinance (ou sem quantidade no módulo OpenFinance) |
| 404 | Extrato de conta que não é do titular do `X-Cnpj` ou não foi cadastrada com o token |
| 405 | Método errado |
| 409 | Sem vaga, conta inativa ou outra conta sendo cadastrada no mesmo momento |
| 422 | Campos faltando, `X-Cnpj` que não é CNPJ nem CPF, `titular_nome` faltando (titular de outra empresa) ou datas inválidas |
| 429 | Mais de 120 chamadas por minuto, ou revogação repetida da mesma conta em menos de 10 minutos |
| 502/503 | A TecnoSpeed recusou ou não respondeu o cadastro |

## Testar no Postman

1. Crie um ambiente com as variáveis `url` = `<endereço do portal MaestriaTech>` (ou `http://localhost/maestriatech`),
   `token` (copiado do card da habilitação, botão Ver Token API) e `cnpj` (CNPJ do titular da conta a testar).
2. Em cada requisição, na aba **Headers**: `X-Cnpj` = `{{cnpj}}` e `X-Token` = `{{token}}`. Para uma conta de outra
   empresa com o token da matriz, troque só o `cnpj` e mande `titular_nome` no corpo do cadastro.
3. **Vagas e contas**: `GET {{url}}/api/open_finance/contas`.
4. **Cadastrar uma conta**: `POST {{url}}/api/open_finance/conta`, aba **Body** > **raw** > **JSON**:
   `{ "banco": "033", "agencia": "4541", "agencia_digito": "7", "conta": "13011534", "conta_digito": "4", "apelido": "Teste" }`.
   Responde 201 com o `link_conector`: abra no navegador (o titular entra no banco e autoriza).
5. **Mesma chamada de novo**: 200 `aguardando_banco` com o mesmo link (não cadastra outra vez).
6. Depois da autorização, em até 30 minutos a rotina libera a conta e traz o extrato: a mesma chamada passa a
   responder `liberada` com o `extrato` (acrescente `"inicio"` e `"fim"` para outro período).
7. **Só o extrato**: `GET {{url}}/api/open_finance/extrato?conta=<id>&inicio=2026-12-01&fim=2026-12-14`.
8. Erros: token errado (401), sem o campo `conta` (422), conta além da quantidade habilitada (409).

Atenção: o cadastro (passo 4) é real, na TecnoSpeed, e ocupa uma vaga da licença. Para testar sem cliente, use uma
unidade de teste com o produto habilitado e uma conta da própria MaestriaTech; ao terminar, inative a conta no card (Ver Token API) para
liberar a vaga.

## Log (o que aconteceu em cada chamada)

Tela do extrato do endpoint (`extrato_bancario`, menu Extrato Open Finance) > aba **Logs**, só para admin e os grupos
da equipe da MaestriaTech (suporte, desenvolvedor, financeiro, supervisor); o cliente vê só o extrato. Tabela
`open_finance_logs` (`sql/2026-12-15_open_finance_logs.sql`), gravada por `libraries/Open_finance_log.php`:

- **API**: toda resposta de `api/open_finance/*`, com o que o sistema enviou (headers `X-Cnpj` e o fim do `X-Token`, o
  corpo) e o que voltou (o extrato só pela quantidade de lançamentos), o IP e o `User-Agent`.
- **TecnoSpeed**: cada chamada ao provedor (cadastro do titular e da conta, protocolo, extrato, saldo) com o corpo
  enviado e a resposta; as consultas de sucesso da rotina ficam de fora (repetem a cada 30 minutos).
- **Rotina**: a situação de cada conta quando muda (ex.: esperando o consentimento, com o `statusOpenFinance` e o motivo
  que a TecnoSpeed devolver; liberada; extrato lido; erro).

Nunca grava o token nem as credenciais da TecnoSpeed. A rotina apaga os registros com mais de 120 dias.

O que acontece na página do conector (o link que o titular abre, da TecnoSpeed com a Pluggy) não passa pelo MaestriaTech
Chamados: o log mostra o que a TecnoSpeed informar depois na conta (consulta da rotina a cada 30 minutos).

## Hashes de cada conta e correção

Todo accountHash que a TecnoSpeed devolveu ou que foi encontrado para uma conta fica em `open_finance_contas_hashes`
(`sql/2026-12-15_open_finance_hashes.sql`), com o link, o openfinanceId e a situação da conexão. Como no ERP
(`services/financeiro/open_finance_vinculo.js` da API):

- **Cadastro novo**: antes do `POST /account`, procura a mesma conta bancária do titular na TecnoSpeed e aproveita o
  cadastro com a conexão ativa ou, sem ela, o que ainda espera o consentimento com link. Só cadastra quando não há nada.
- **Cadastro repetido pela API** de conta ainda não liberada: confere (no máximo a cada 30 minutos) se outro cadastro tem
  a conexão ativa e troca o hash; a conta passa a liberada e o extrato vem no próximo horário automático.
- **Correção pela equipe**: Extrato Open Finance > **Corrigir hash** (só admin e equipe da MaestriaTech): lista os
  hashes conhecidos, "Procurar na TecnoSpeed e corrigir" ou "Usar este hash" (conferido na TecnoSpeed: precisa ser da
  mesma conta bancária do titular e não estar em outra conta). Cada correção fica na aba Logs ("Hash corrigido").

## Caixa: operação da conta

A Caixa (banco 104) identifica a conta pela operação junto com o número (`accountType` na TecnoSpeed). Sem ela, o link
do conector mostra "Não foi possível carregar os dados da conta". A equipe corrige em Extrato Open Finance > Corrigir hash >
"Gravar operação e gerar link novo": `PUT /account/{hash}` com o `accountType` (mesmo hash, sem outro cadastro) e o link
novo do conector para o titular autorizar. Toda ação da tela do extrato (abrir, consultar, exportar, log, hashes,
correção e operação) fica na Auditoria com o usuário; as correções pedem confirmação.
