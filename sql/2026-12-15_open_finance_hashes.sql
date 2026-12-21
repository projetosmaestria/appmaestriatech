-- Hashes do Open Finance do MaestriaTech (chamado 52445): todo accountHash que a TecnoSpeed devolveu ou que foi
-- encontrado para uma conta (cadastro, conta já existente na TecnoSpeed, correção), com o link do conector, o
-- openfinanceId e a situação da conexão. Como no ERP (services/financeiro/open_finance_vinculo.js da API), o cadastro
-- repetido aproveita a conexão ativa e, se não houver, o link pendente, em vez de criar outro hash; a equipe corrige
-- o hash de uma conta em Open Finance > Extrato bancário > "Corrigir hash" (só admin e equipe da MaestriaTech).
-- Não altera tabelas existentes. Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

CREATE TABLE IF NOT EXISTS `open_finance_contas_hashes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_hash` VARCHAR(100) NOT NULL COMMENT 'accountHash na TecnoSpeed',
    `conta_id` INT NULL DEFAULT NULL COMMENT 'open_finance_contas.id que usa ou usou este hash',
    `cnpj_pagador` VARCHAR(14) NOT NULL COMMENT 'Titular (pagador na TecnoSpeed), só dígitos',
    `banco` VARCHAR(10) NOT NULL,
    `agencia` VARCHAR(20) NOT NULL,
    `conta` VARCHAR(30) NOT NULL,
    `openfinance_id` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Preenchido pela TecnoSpeed depois do consentimento',
    `link_conector` TEXT NULL,
    `status_tecnospeed` VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'ATIVO, INATIVO ou PENDENTE (sem openfinanceId), como a TecnoSpeed informou',
    `origem` VARCHAR(12) NOT NULL DEFAULT 'CADASTRO' COMMENT 'CADASTRO (POST /account), TECNOSPEED (encontrado na conta do titular), CORRECAO (informado pela equipe)',
    `atual` ENUM('N','S') NOT NULL DEFAULT 'N' COMMENT 'S = é o hash em uso pela conta',
    `criado_em` DATETIME NOT NULL,
    `conferido_em` DATETIME NULL DEFAULT NULL COMMENT 'Última consulta da situação na TecnoSpeed',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_open_finance_contas_hashes_hash` (`account_hash`),
    KEY `idx_open_finance_contas_hashes_conta` (`conta_id`),
    KEY `idx_open_finance_contas_hashes_titular` (`cnpj_pagador`, `banco`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Hashes do Open Finance (TecnoSpeed) de cada conta: cadastro, conta já existente e correção';

-- Os hashes que as contas já usam
INSERT IGNORE INTO `open_finance_contas_hashes` (`account_hash`, `conta_id`, `cnpj_pagador`, `banco`, `agencia`, `conta`, `openfinance_id`,
    `link_conector`, `status_tecnospeed`, `origem`, `atual`, `criado_em`)
SELECT c.`account_hash`, c.`id`, c.`cnpj_pagador`, c.`banco`, c.`agencia`, c.`conta`, c.`openfinance_id`, c.`link_conector`,
    IF(c.`openfinance_id` IS NULL OR c.`openfinance_id` = '', 'PENDENTE', 'ATIVO'), 'CADASTRO', 'S', IFNULL(c.`criada_em`, NOW())
FROM `open_finance_contas` c
WHERE c.`account_hash` <> '';
