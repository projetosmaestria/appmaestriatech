-- Open Finance no MaestriaTech (chamado 52445): o cliente consulta o extrato bancário das contas dele no MaestriaTech,
-- sem o MaestriaTech ERP. A MaestriaTech habilita o produto "Open Finance" em Habilitações > Produtos do cliente (quantidade de
-- contas no módulo OpenFinance) e, no mesmo card, em Contas bancárias, cadastra cada conta na TecnoSpeed e envia o link
-- do conector ao titular para o consentimento no banco. Depois que o banco e a TecnoSpeed liberam, a rotina automática
-- (php index.php crons open_finance, a cada 30 minutos) traz o extrato e o saldo. O usuário vinculado à empresa vê o menu
-- lateral "Open Finance" (sem permissão de grupo: basta a habilitação vigente) e só lê o que foi gravado.
--
-- Limite de contas: soma da quantidade do módulo OpenFinance nas habilitações vigentes do produto "Open Finance"
-- das unidades com a mesma raiz de CNPJ (matriz e filiais dividem as vagas). Contam as contas ativas daqui e, se o
-- cliente tem o MaestriaTech ERP vigente, também as contas ativas na TecnoSpeed habilitadas pelo ERP.
--
-- Não altera tabelas existentes. Depois de rodar:
--   - quem cadastra as contas é quem já gerencia as habilitações (permissão "Habilitacoes > Index");
--   - agende no servidor (a cada 30 minutos): */30 * * * * cd <pasta do v2> && CI_ENV=production php index.php crons open_finance
-- Ajuste o nome do banco se for diferente no servidor.
USE rodney;

CREATE TABLE IF NOT EXISTS `open_finance_contas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `unidade_id` INT NOT NULL COMMENT 'unidades.id do cliente dono da conta (quem vê o extrato: usuários vinculados à unidade)',
    `grupo` VARCHAR(14) NOT NULL COMMENT 'Raiz do CNPJ (8 dígitos) ou CPF: as vagas da licença são do grupo',
    `cnpj_pagador` VARCHAR(14) NOT NULL COMMENT 'CNPJ/CPF do titular da conta, pagador na TecnoSpeed (só dígitos)',
    `apelido` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Nome da conta para o cliente (ex.: Itaú movimento)',
    `banco` VARCHAR(10) NOT NULL,
    `agencia` VARCHAR(20) NOT NULL,
    `conta` VARCHAR(30) NOT NULL,
    `account_hash` VARCHAR(100) NOT NULL COMMENT 'accountHash da conta na TecnoSpeed',
    `openfinance_id` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Preenchido pela TecnoSpeed depois do consentimento no banco',
    `link_conector` TEXT NULL COMMENT 'Link do conector do banco para o consentimento (enviado ao titular da conta)',
    `situacao` CHAR(1) NOT NULL DEFAULT 'A' COMMENT 'A = ativa (ocupa vaga, a rotina busca o extrato), I = inativa',
    `situacao_banco` VARCHAR(40) NOT NULL DEFAULT 'AGUARDANDO_CONSENTIMENTO' COMMENT 'AGUARDANDO_CONSENTIMENTO, PENDENTE_VALIDACAO, LIBERADO ou a situação que a TecnoSpeed informar',
    `protocolo_id` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Último protocolo de extrato (a TecnoSpeed aceita um a cada 6 horas por conta)',
    `protocolo_em` DATETIME NULL DEFAULT NULL,
    `sincronizado_ate` DATE NULL DEFAULT NULL COMMENT 'Última data já trazida (a próxima busca volta 3 dias)',
    `ultima_sinc` DATETIME NULL DEFAULT NULL COMMENT 'Última tentativa da rotina automática',
    `sinc_situacao` CHAR(1) NULL DEFAULT NULL COMMENT 'O = ok, P = aguardando o banco/consentimento, E = erro',
    `sinc_mensagem` VARCHAR(255) NULL DEFAULT NULL,
    `pausa_ate` DATETIME NULL DEFAULT NULL COMMENT 'Depois de uma recusa da TecnoSpeed a rotina só tenta de novo a partir daqui',
    `consentimento_ate` DATE NULL DEFAULT NULL,
    `saldo` DECIMAL(15,2) NULL DEFAULT NULL COMMENT 'Saldo disponível no banco na última leitura',
    `saldo_em` DATETIME NULL DEFAULT NULL,
    `saldo_proxima` DATETIME NULL DEFAULT NULL COMMENT 'O banco só atualiza o saldo a partir daqui (nextUpdate)',
    `criada_em` DATETIME NOT NULL,
    `criada_por` INT NULL DEFAULT NULL COMMENT 'users.id',
    `alterada_em` DATETIME NULL DEFAULT NULL,
    `alterada_por` INT NULL DEFAULT NULL COMMENT 'users.id',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_of_contas_hash` (`account_hash`),
    KEY `idx_of_contas_grupo` (`grupo`, `situacao`),
    KEY `idx_of_contas_unidade` (`unidade_id`, `situacao`),
    KEY `idx_of_contas_dados` (`cnpj_pagador`, `banco`, `agencia`, `conta`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Contas bancárias no Open Finance configuradas pela MaestriaTech para os clientes';

CREATE TABLE IF NOT EXISTS `open_finance_transacoes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `conta_id` INT UNSIGNED NOT NULL,
    `chave` VARCHAR(120) NOT NULL COMMENT 'Id da transação na TecnoSpeed (ou data|valor|tipo|descrição sem id)',
    `data` DATE NOT NULL,
    `tipo` CHAR(1) NOT NULL COMMENT 'C = entrada, D = saída',
    `valor` DECIMAL(15,2) NOT NULL,
    `descricao` VARCHAR(255) NOT NULL,
    `documento` VARCHAR(30) NULL DEFAULT NULL,
    `cnpj_cpf` VARCHAR(14) NULL DEFAULT NULL COMMENT 'Contraparte: quem pagou (entrada) ou recebeu (saída)',
    `pendente` CHAR(1) NOT NULL DEFAULT 'N' COMMENT 'S = ainda não lançada pelo banco (PENDING)',
    `criada_em` DATETIME NOT NULL,
    `atualizada_em` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_of_transacoes_chave` (`conta_id`, `chave`),
    KEY `idx_of_transacoes_data` (`conta_id`, `data`),
    CONSTRAINT `fk_of_transacoes_conta` FOREIGN KEY (`conta_id`) REFERENCES `open_finance_contas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Extrato bancário trazido do Open Finance pela rotina automática';

-- Menu do cliente: Open Finance (empresa ID_EMPRESA_OPEN_FINANCE de config/constants.php; aparece só com a habilitação vigente, helpers/menu_helper.php)
INSERT INTO `menus` (`nome`, `tipo`, `icon_class`, `pai_id`, `ativo`, `order`, `controlador`, `metodo`)
SELECT 'Open Finance', 0, '<i class="fa fa-bank"></i>', NULL, 1, 96, 'extrato_bancario', 'index'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `menus` WHERE `controlador` = 'extrato_bancario' AND `metodo` = 'index');

INSERT INTO `menus_empresas` (`menus_id`, `empresas_id`)
SELECT m.`id`, 0 /* trocar pelo ID_EMPRESA_OPEN_FINANCE */
FROM `menus` m
WHERE m.`controlador` = 'extrato_bancario' AND m.`metodo` = 'index'
  AND NOT EXISTS (SELECT 1 FROM `menus_empresas` me WHERE me.`menus_id` = m.`id` AND me.`empresas_id` = 0 /* idem */);
