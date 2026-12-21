-- ============================================================================
-- Sincronização estrutural: SAXweb v2 (xkeysti1) -> MaestriaTech (rodney)
-- Data: 2026-11-23
-- Compatível com MariaDB 10.5+ / 11.8+ (idempotente)
-- ============================================================================

-- 1. Cobrança por hora (módulos e habilitações de produto)
ALTER TABLE `modulos`
    ADD COLUMN IF NOT EXISTS `valor_hora` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `valor_implantacao`;

ALTER TABLE `habilitacoes_produto`
    ADD COLUMN IF NOT EXISTS `cobrar_por_hora` ENUM('S','N') NOT NULL DEFAULT 'N' AFTER `demonstracao`;

-- Foreign Key habilitacoes_produto.id_produto -> produtos.id
ALTER TABLE `habilitacoes_produto`
    ADD CONSTRAINT `FK_PROD_HBLTC` FOREIGN KEY IF NOT EXISTS (`id_produto`) REFERENCES `produtos` (`id`);

-- 2. Último acesso por empresa
ALTER TABLE `empresas_users`
    ADD COLUMN IF NOT EXISTS `ultimo_acesso` DATETIME NULL DEFAULT NULL,
    ADD INDEX IF NOT EXISTS `idx_empresas_users_ultimo_acesso` (`user_id`, `ultimo_acesso`);

-- 3. Token de integração (Preferências > Integração)
CREATE TABLE IF NOT EXISTS `integracao_token` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT(10) UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `prefixo` VARCHAR(12) NOT NULL,
    `criado_por` INT(10) UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `ultimo_uso_em` DATETIME DEFAULT NULL,
    `revogado_em` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_integracao_token_hash` (`token_hash`),
    KEY `idx_integracao_token_empresa` (`empresa_id`, `revogado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- 4. Kanban Discord
CREATE TABLE IF NOT EXISTS `kanban_colaborador_discord` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT(11) NOT NULL,
    `colaborador_id` INT(11) NOT NULL,
    `discord_id` VARCHAR(20) NOT NULL,
    `updated_by` INT(11) DEFAULT NULL,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kanban_colaborador_discord` (`empresa_id`, `colaborador_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

CREATE TABLE IF NOT EXISTS `kanban_discord_envio` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT(11) NOT NULL,
    `colaborador_id` INT(11) NOT NULL,
    `data` DATE NOT NULL,
    `enviado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kanban_discord_envio` (`empresa_id`, `colaborador_id`, `data`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- 5. Gravação de ligações nas mensagens
CREATE TABLE IF NOT EXISTS `mensagem_gravacao` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT(10) UNSIGNED NOT NULL,
    `chamada_id` INT(10) UNSIGNED NOT NULL,
    `user_id` INT(10) UNSIGNED NOT NULL,
    `origem` VARCHAR(10) NOT NULL DEFAULT 'site',
    `arquivo` VARCHAR(100) NOT NULL,
    `extensao` VARCHAR(5) NOT NULL,
    `tamanho` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
    `partes` INT(10) UNSIGNED NOT NULL DEFAULT 0,
    `duracao_seg` INT(10) UNSIGNED NOT NULL DEFAULT 0,
    `status` VARCHAR(12) NOT NULL DEFAULT 'gravando',
    `mensagem_id` INT(10) UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `concluida_em` DATETIME DEFAULT NULL,
    `expira_em` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_mensagem_gravacao_status` (`status`, `expira_em`),
    KEY `idx_mensagem_gravacao_chamada` (`chamada_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

ALTER TABLE `mensagem_chamada_participante`
    ADD COLUMN IF NOT EXISTS `gravando` TINYINT(1) NOT NULL DEFAULT 0;

-- 6. Open Finance (apurações)
CREATE TABLE IF NOT EXISTS `open_finance_apuracoes` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT(11) NOT NULL,
    `status` CHAR(1) NOT NULL DEFAULT 'P' COMMENT 'P = processando, C = concluída, E = erro',
    `iniciada_em` DATETIME NOT NULL,
    `concluida_em` DATETIME DEFAULT NULL,
    `user_id` INT(11) DEFAULT NULL COMMENT 'users.id de quem clicou no APURADOR',
    `usuario` VARCHAR(150) DEFAULT NULL COMMENT 'Nome do usuário no momento da apuração',
    `pagadores_ativos` INT(11) NOT NULL DEFAULT 0,
    `unidades` INT(11) NOT NULL DEFAULT 0 COMMENT 'Itens gravados: pagadores ativos e unidades habilitadas sem pagador ativo',
    `contas_ativas` INT(11) NOT NULL DEFAULT 0 COMMENT 'Contas ativas na TecnoSpeed',
    `habilitacoes_total` INT(11) NOT NULL DEFAULT 0 COMMENT 'Habilitações cadastradas no Xkey (quantidade do módulo)',
    `habilitacoes_ativas` INT(11) NOT NULL DEFAULT 0 COMMENT 'Habilitações ativas no Xkey (vigentes, módulo não bloqueado)',
    `divergencias` INT(11) NOT NULL DEFAULT 0 COMMENT 'Itens com situação diferente de ok',
    `sem_unidade` INT(11) NOT NULL DEFAULT 0 COMMENT 'Pagadores sem unidade com o mesmo CNPJ',
    `mensagem` TEXT DEFAULT NULL COMMENT 'Motivo do erro, quando status = E',
    PRIMARY KEY (`id`),
    KEY `idx_of_apuracoes_empresa` (`empresa_id`, `id`),
    KEY `idx_of_apuracoes_status` (`empresa_id`, `status`, `iniciada_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Apurações do Open Finance (TecnoSpeed x habilitações do Xkey)';

CREATE TABLE IF NOT EXISTS `open_finance_apuracoes_itens` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `apuracao_id` INT(10) UNSIGNED NOT NULL,
    `documento` VARCHAR(14) NOT NULL COMMENT 'CNPJ (ou CPF) do pagador / da unidade, só dígitos',
    `pagador` VARCHAR(255) DEFAULT NULL COMMENT 'Nome do pagador na TecnoSpeed; NULL = unidade sem pagador ativo',
    `unidade_id` INT(11) DEFAULT NULL COMMENT 'unidades.id (sem chave estrangeira: o histórico não depende do cadastro atual)',
    `unidade` VARCHAR(500) DEFAULT NULL COMMENT 'Nome da unidade no momento (várias unidades com o mesmo CNPJ separadas por /)',
    `unidades_qtd` INT(11) NOT NULL DEFAULT 0 COMMENT 'Unidades com o mesmo CNPJ; 0 = pagador sem unidade',
    `habilitacoes_registros` INT(11) NOT NULL DEFAULT 0 COMMENT 'Habilitações do produto SAX - OpenFinance cadastradas',
    `habilitacoes_total` INT(11) NOT NULL DEFAULT 0 COMMENT 'Contas habilitadas no Xkey (soma do módulo OpenFinance, todas)',
    `habilitacoes_ativas` INT(11) NOT NULL DEFAULT 0 COMMENT 'Contas habilitadas no Xkey só nas habilitações ativas',
    `contas_total` INT(11) NOT NULL DEFAULT 0 COMMENT 'Contas do pagador cadastradas na TecnoSpeed',
    `contas_ativas` INT(11) NOT NULL DEFAULT 0 COMMENT 'Contas do pagador ativas na TecnoSpeed',
    `situacao` VARCHAR(20) NOT NULL COMMENT 'ok, sobra, excedente, sem_unidade, sem_habilitacao, sem_pagador',
    `contas` TEXT DEFAULT NULL COMMENT 'JSON: [{banco, agencia, conta, ativa}] no momento da apuração',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_of_apuracoes_itens_documento` (`apuracao_id`, `documento`),
    CONSTRAINT `fk_of_apuracoes_itens_apuracao` FOREIGN KEY (`apuracao_id`) REFERENCES `open_finance_apuracoes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Itens de cada apuração do Open Finance (um por pagador/unidade)';

-- 7. Colunas e índices faltantes no módulo de Treinamentos (preservando dados e compatibilidade existente)
ALTER TABLE `treinamento_arquivos`
    ADD COLUMN IF NOT EXISTS `tipo_mime` VARCHAR(100) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `ordem` INT(11) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `downloads_count` INT(11) NOT NULL DEFAULT 0,
    ADD INDEX IF NOT EXISTS `idx_tarq_etapa` (`etapa_id`),
    ADD INDEX IF NOT EXISTS `idx_tarq_treinamento` (`treinamento_id`);

ALTER TABLE `treinamento_atividades`
    ADD COLUMN IF NOT EXISTS `updated_at` DATETIME NULL DEFAULT NULL,
    ADD INDEX IF NOT EXISTS `idx_ta_etapa` (`etapa_id`),
    ADD INDEX IF NOT EXISTS `idx_ta_treinamento` (`treinamento_id`);

ALTER TABLE `treinamento_etapas`
    ADD INDEX IF NOT EXISTS `idx_te_ativo` (`ativo`),
    ADD INDEX IF NOT EXISTS `idx_te_treinamento_ordem` (`treinamento_id`, `ordem`);

ALTER TABLE `treinamento_etapa_progresso`
    ADD INDEX IF NOT EXISTS `idx_teprog_status` (`status`),
    ADD INDEX IF NOT EXISTS `idx_teprog_treinamento_user` (`treinamento_id`, `user_id`);

ALTER TABLE `treinamento_permissoes`
    ADD COLUMN IF NOT EXISTS `tipo_alvo` ENUM('grupo','usuario') NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `alvo_id` INT(11) UNSIGNED NULL DEFAULT NULL,
    ADD INDEX IF NOT EXISTS `idx_tperm_alvo` (`tipo_alvo`, `alvo_id`);

ALTER TABLE `treinamento_progresso`
    ADD INDEX IF NOT EXISTS `idx_tprog_treinamento` (`treinamento_id`),
    ADD INDEX IF NOT EXISTS `idx_tprog_user_status` (`user_id`, `status`),
    ADD UNIQUE INDEX IF NOT EXISTS `unq_tprog_treinamento_user` (`treinamento_id`, `user_id`);
