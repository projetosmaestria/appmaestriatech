# API do Open Finance do Xkey Chamados

O Xkey Chamados é a ponte do extrato bancário (Open Finance da TecnoSpeed) para qualquer sistema, em qualquer ambiente,
pelo endereço dele. Não tem relação com o SAX Web ERP nem com as contas vinculadas por ele (chamado 52445).

- Endereço: `https://app.xkeysti.com.br/v2/api/open_finance/...` (local: `http://localhost/saxwebv2/api/open_finance/...`).
- Código: `application/controllers/Open_finance_api.php`; token em `open_finance_tokens` (`sql/2026-12-14_open_finance_api_tokens.sql`).
- Só lê o que a rotina automática grava (`php index.php crons open_finance`, a cada 30 minutos): busca o extrato às
  04h, 10h e 14h e, na conta que acabou de ser liberada pelo banco, logo na primeira passada. A única chamada à
  TecnoSpeed feita pela API é o cadastro de uma conta nova.

## Antes de usar

1. Cadastre a unidade (filial) do cliente.
2. Em Habilitações, habilite o produto **SAX - OpenFinance** para a unidade: período e, no módulo OpenFinance, a
   quantidade de contas bancárias (ex.: 3). Ao salvar, a unidade ganha o token.
3. No card do produto, clique em **Contas bancárias**: o quadro **API do Open Finance** mostra o endereço, o CNPJ e o
   token (**Copiar token**; **Gerar novo** troca o token e o anterior para de valer na hora).

As vagas são somadas entre a matriz e as filiais (mesma raiz de CNPJ). Se o cliente também tem o SAX Web ERP vigente,
as contas ativas pelo ERP também ocupam vaga.

## Autenticação

Em todas as chamadas:

| Header | Valor |
|---|---|
| `X-Cnpj` | CNPJ da unidade habilitada (com ou sem máscara) |
| `X-Token` | Token da unidade (também aceito como `Authorization: Bearer <token>`) |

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
| `inicio`, `fim` | não | `"2026-12-01"` ou `"01/12/2026"`; padrão: últimos 30 dias; no máximo 366 dias |

A conta é localizada pelo banco, pela agência e pelo número (sem zeros à esquerda; o dígito não precisa vir).

| Situação da conta | Status | `situacao` | O que vem |
|---|---|---|---|
| Não cadastrada | 201 | `aguardando_consentimento` | `link_conector` para o titular abrir e dar o consentimento no banco |
| Cadastrada, o banco ainda não liberou | 200 | `aguardando_banco` | o mesmo `link_conector` (não cria outro cadastro) |
| Liberada | 200 | `liberada` | `extrato` do período e o `saldo` da conta |
| Inativa (vaga liberada pela Xkey) | 409 | | mensagem para pedir a reativação à Xkey |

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

## GET /api/open_finance/contas

As contas do CNPJ (ativas e inativas, com o `id` usado no extrato) e as vagas:

```json
{ "erro": false, "cnpj": "63354659000166", "contas": [ { "id": 12, "...": "..." } ],
  "vagas": { "limite": 3, "em_uso": 1, "livres": 2, "observacao": "..." } }
```

`em_uso` conta só as contas do Xkey Chamados; as do SAX Web ERP são conferidas na TecnoSpeed ao cadastrar uma conta nova.

## GET /api/open_finance/extrato?conta=12&inicio=2026-12-01&fim=2026-12-14

Só o extrato de uma conta do CNPJ (`conta` = `id` de `contas`), no mesmo formato do POST.

## Erros

Sempre `{ "erro": true, "mensagem": "..." }`:

| Status | Quando |
|---|---|
| 401 | Sem `X-Cnpj`/`X-Token`, token inválido ou de outro CNPJ |
| 403 | CNPJ sem habilitação vigente do SAX - OpenFinance (ou sem quantidade no módulo OpenFinance) |
| 404 | Extrato de conta que não é do CNPJ |
| 405 | Método errado |
| 409 | Sem vaga, conta inativa ou outra conta sendo cadastrada no mesmo momento |
| 422 | Campos faltando ou datas inválidas |
| 429 | Mais de 120 chamadas por minuto |
| 502/503 | A TecnoSpeed recusou ou não respondeu o cadastro |

## Testar no Postman

1. Crie um ambiente com as variáveis `url` = `https://app.xkeysti.com.br/v2` (ou `http://localhost/saxwebv2`),
   `cnpj` e `token` (copiados do card da habilitação).
2. Em cada requisição, na aba **Headers**: `X-Cnpj` = `{{cnpj}}` e `X-Token` = `{{token}}`.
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
unidade de teste com o produto habilitado e uma conta da própria Xkey; ao terminar, inative a conta no card para
liberar a vaga.
