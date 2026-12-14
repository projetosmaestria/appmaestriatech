-- Open Finance pela API do Xkey Chamados (chamado 52445): o Xkey Chamados vira a ponte do extrato bancário para
-- qualquer sistema. Cada unidade (filial, CNPJ) com o produto "SAX - OpenFinance" habilitado tem um token; com o CNPJ e
-- o token, o sistema chama api/open_finance/conta com banco, agência e conta:
--   - conta não cadastrada: cadastra na TecnoSpeed (dentro da quantidade de contas da habilitação) e devolve o link do
--     conector para o titular dar o consentimento no banco;
--   - cadastrada aguardando o banco: devolve o mesmo link;
--   - liberada: devolve o extrato que a rotina automática (crons open_finance) gravou.
-- Documentação dos endpoints: docs/open_finance_api.md.
--
-- O token é gerado sozinho ao salvar a habilitação do SAX - OpenFinance (ou ao abrir Contas bancárias no card) e pode ser
-- trocado no card (o anterior para de valer). Não altera tabelas existentes.
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

CREATE TABLE IF NOT EXISTS `open_finance_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `unidade_id` INT NOT NULL COMMENT 'unidades.id (filial, CNPJ) dona do token: só vê e cadastra as contas desse CNPJ',
    `token` VARCHAR(64) NOT NULL COMMENT 'Enviado no header X-Token da API (api/open_finance/*)',
    `criado_em` DATETIME NOT NULL,
    `criado_por` INT NULL DEFAULT NULL COMMENT 'users.id (vazio: gerado sozinho ao salvar a habilitação)',
    `ultimo_uso_em` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_of_tokens_unidade` (`unidade_id`),
    UNIQUE KEY `uk_of_tokens_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Token da API do Open Finance do Xkey Chamados, um por unidade (CNPJ)';
