-- Log do Open Finance do MaestriaTech (chamado 52445): o que aconteceu em cada chamada da API do Open Finance
-- (api/open_finance/*, usada por outros sistemas com X-Cnpj + X-Token), em cada chamada à TecnoSpeed (cadastro do
-- titular e da conta, consentimento, protocolo, extrato e saldo; as consultas de sucesso da rotina não entram para não
-- encher a tabela) e nas mudanças de situação das contas pela rotina automática.
-- Consulta: Open Finance > Extrato bancário (extrato_bancario), aba "Logs", só para admin e a equipe da MaestriaTech.
-- Nunca grava o token (só os 4 últimos caracteres) nem as credenciais da TecnoSpeed. A rotina apaga os logs com mais
-- de 120 dias. Não altera tabelas existentes.
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

CREATE TABLE IF NOT EXISTS `open_finance_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `criado_em` DATETIME NOT NULL,
    `origem` VARCHAR(12) NOT NULL COMMENT 'API (outro sistema pelo token), TECNOSPEED (chamada ao provedor), ROTINA (crons open_finance), TELA (MaestriaTech)',
    `acao` VARCHAR(150) NOT NULL COMMENT 'Endereço chamado (ex.: POST api/open_finance/conta, POST /account) ou o passo da rotina',
    `sucesso` ENUM('N','S') NOT NULL DEFAULT 'S',
    `http_status` SMALLINT NULL DEFAULT NULL,
    `unidade_id` INT NULL DEFAULT NULL COMMENT 'Unidade dona do token / da conta',
    `conta_id` INT NULL DEFAULT NULL COMMENT 'open_finance_contas.id',
    `documento` VARCHAR(14) NULL DEFAULT NULL COMMENT 'CNPJ/CPF do titular (X-Cnpj ou pagador na TecnoSpeed)',
    `mensagem` VARCHAR(500) NOT NULL DEFAULT '',
    `detalhe` MEDIUMTEXT NULL COMMENT 'JSON: o que foi enviado e o que voltou (sem token nem credenciais)',
    `ip` VARCHAR(45) NULL DEFAULT NULL,
    `user_id` INT NULL DEFAULT NULL COMMENT 'Usuário do MaestriaTech, quando a ação foi pela tela',
    `duracao_ms` INT NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_open_finance_logs_data` (`criado_em`),
    KEY `idx_open_finance_logs_unidade` (`unidade_id`, `criado_em`),
    KEY `idx_open_finance_logs_conta` (`conta_id`, `criado_em`),
    KEY `idx_open_finance_logs_documento` (`documento`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Log do Open Finance do MaestriaTech (API, TecnoSpeed e rotina)';
