-- Contratação de produtos pelo cliente (API contratacao/*): valores e e-mail no cadastro do produto, token do cliente na filial,
-- valores contratados na habilitação e e-mail de aviso da equipe. Pode rodar de novo: cada coluna só é criada se ainda não existir.
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

-- Produto: valores de contratação, marca "pode ser contratado pelo cliente" e o e-mail enviado ao contratar.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'valor_licenca');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `valor_licenca` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT ''valor da licença cobrado na contratação pelo cliente''', 'SELECT ''produtos.valor_licenca já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'valor_manutencao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `valor_manutencao` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT ''valor da manutenção cobrado na contratação pelo cliente''', 'SELECT ''produtos.valor_manutencao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'valor_implantacao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `valor_implantacao` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT ''valor da implantação cobrado na contratação pelo cliente''', 'SELECT ''produtos.valor_implantacao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'contratavel');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `contratavel` CHAR(1) NOT NULL DEFAULT ''N'' COMMENT ''S = o cliente pode contratar pela API (nunca o produto do sistema)''', 'SELECT ''produtos.contratavel já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'email_assunto');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `email_assunto` VARCHAR(200) NOT NULL DEFAULT '''' COMMENT ''assunto do e-mail enviado ao cliente ao contratar''', 'SELECT ''produtos.email_assunto já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'email_corpo');
SET @sql := IF(@existe = 0, 'ALTER TABLE `produtos` ADD COLUMN `email_corpo` MEDIUMTEXT NULL COMMENT ''corpo HTML do e-mail enviado ao cliente ao contratar''', 'SELECT ''produtos.email_corpo já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;

-- Anexos do e-mail de contratação (manual do produto etc.): os arquivos ficam em upload/produtos_anexos.
CREATE TABLE IF NOT EXISTS `produtos_anexos` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_produto` INT NOT NULL,
    `nome_original` VARCHAR(200) NOT NULL,
    `arquivo` VARCHAR(100) NOT NULL COMMENT 'nome gravado em upload/produtos_anexos',
    `tamanho` INT UNSIGNED NOT NULL DEFAULT 0,
    `mime` VARCHAR(100) NOT NULL DEFAULT '',
    `data_cadastro` DATETIME NOT NULL,
    `cadastrado_por` INT NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_produtos_anexos_produto` (`id_produto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Habilitação: valores contratados, origem (M = cadastrada pela equipe, C = contratada pelo cliente pela API) e quem contratou.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'valor_licenca');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `valor_licenca` DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''valor da licença contratado''', 'SELECT ''habilitacoes_produto.valor_licenca já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'valor_manutencao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `valor_manutencao` DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''valor da manutenção contratado''', 'SELECT ''habilitacoes_produto.valor_manutencao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'valor_implantacao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `valor_implantacao` DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''valor da implantação contratado''', 'SELECT ''habilitacoes_produto.valor_implantacao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'origem');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `origem` CHAR(1) NOT NULL DEFAULT ''M'' COMMENT ''M = equipe, C = contratada pelo cliente pela API''', 'SELECT ''habilitacoes_produto.origem já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'contratado_por');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `contratado_por` VARCHAR(150) NULL DEFAULT NULL COMMENT ''nome de quem contratou pela API''', 'SELECT ''habilitacoes_produto.contratado_por já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'contratado_email');
SET @sql := IF(@existe = 0, 'ALTER TABLE `habilitacoes_produto` ADD COLUMN `contratado_email` VARCHAR(150) NULL DEFAULT NULL COMMENT ''e-mail de quem contratou pela API''', 'SELECT ''habilitacoes_produto.contratado_email já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;

-- A contratação pela API não tem usuário do portal: cadastrado_por (habilitação) e user_id (auditoria) passam a aceitar NULL,
-- mantendo o tipo atual da coluna.
SET @tipo := (SELECT IF(IS_NULLABLE = 'NO', COLUMN_TYPE, NULL) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_produto' AND COLUMN_NAME = 'cadastrado_por');
SET @sql := IF(@tipo IS NULL, 'SELECT ''habilitacoes_produto.cadastrado_por já aceita NULL'' AS aviso', CONCAT('ALTER TABLE `habilitacoes_produto` MODIFY COLUMN `cadastrado_por` ', @tipo, ' NULL DEFAULT NULL'));
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @tipo := (SELECT IF(IS_NULLABLE = 'NO', COLUMN_TYPE, NULL) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'habilitacoes_modulo' AND COLUMN_NAME = 'cadastrado_por');
SET @sql := IF(@tipo IS NULL, 'SELECT ''habilitacoes_modulo.cadastrado_por já aceita NULL'' AS aviso', CONCAT('ALTER TABLE `habilitacoes_modulo` MODIFY COLUMN `cadastrado_por` ', @tipo, ' NULL DEFAULT NULL'));
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @tipo := (SELECT IF(IS_NULLABLE = 'NO', COLUMN_TYPE, NULL) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'auditorias' AND COLUMN_NAME = 'user_id');
SET @sql := IF(@tipo IS NULL, 'SELECT ''auditorias.user_id já aceita NULL'' AS aviso', CONCAT('ALTER TABLE `auditorias` MODIFY COLUMN `user_id` ', @tipo, ' NULL DEFAULT NULL'));
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;

-- Filial: token de integração da contratação. Só o hash SHA-256 fica no banco; o token aparece uma vez, ao gerar em Unidades > Editar.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades' AND COLUMN_NAME = 'token_contratacao_hash');
SET @sql := IF(@existe = 0, 'ALTER TABLE `unidades` ADD COLUMN `token_contratacao_hash` CHAR(64) NULL DEFAULT NULL COMMENT ''SHA-256 do token de contratação''', 'SELECT ''unidades.token_contratacao_hash já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades' AND COLUMN_NAME = 'token_contratacao_prefixo');
SET @sql := IF(@existe = 0, 'ALTER TABLE `unidades` ADD COLUMN `token_contratacao_prefixo` VARCHAR(12) NULL DEFAULT NULL COMMENT ''começo do token, para reconhecer qual está em uso''', 'SELECT ''unidades.token_contratacao_prefixo já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades' AND COLUMN_NAME = 'token_contratacao_em');
SET @sql := IF(@existe = 0, 'ALTER TABLE `unidades` ADD COLUMN `token_contratacao_em` DATETIME NULL DEFAULT NULL COMMENT ''quando o token foi gerado''', 'SELECT ''unidades.token_contratacao_em já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @existe := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades' AND INDEX_NAME = 'idx_unidades_token_contratacao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `unidades` ADD KEY `idx_unidades_token_contratacao` (`token_contratacao_hash`)', 'SELECT ''idx_unidades_token_contratacao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;

-- Empresa: endereços (separados por vírgula) que recebem o aviso de cada contratação. Configurado em Preferências > Integração.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_preferences' AND COLUMN_NAME = 'email_aviso_contratacao');
SET @sql := IF(@existe = 0, 'ALTER TABLE `admin_preferences` ADD COLUMN `email_aviso_contratacao` VARCHAR(300) NULL DEFAULT NULL COMMENT ''e-mails da equipe avisados a cada contratação''', 'SELECT ''admin_preferences.email_aviso_contratacao já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;

-- Menu "Contratações": clientes com os produtos contratados, valores, totais e vigência. Depois de aplicar, libere a permissão
-- (controlador contratacoes, método index) aos grupos que devem ver a tela, em Configurações > Grupos.
INSERT INTO `menus` (`nome`, `tipo`, `icon_class`, `pai_id`, `ativo`, `order`, `controlador`, `metodo`)
SELECT 'Contratações', 0, '<i class="fa fa-shopping-cart"></i>', NULL, 1, 6, 'contratacoes', 'index'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `menus` WHERE `controlador` = 'contratacoes' AND `metodo` = 'index');

INSERT INTO `menus_empresas` (`menus_id`, `empresas_id`)
SELECT m.`id`, e.`id`
FROM `menus` m
JOIN `empresas` e
WHERE m.`controlador` = 'contratacoes' AND m.`metodo` = 'index'
  AND NOT EXISTS (SELECT 1 FROM `menus_empresas` me WHERE me.`menus_id` = m.`id` AND me.`empresas_id` = e.`id`);
