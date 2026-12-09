-- Implantação de cliente novo no SAX Web (unidades/implantar_saxweb): uma linha por tentativa de criar a base do cliente
-- pela rota POST /implantacao do saxweb-api. Guarda só o andamento: a senha provisória do supervisor NUNCA é gravada aqui.
-- Ao concluir, o portal grava prefixo_banco, ip_servidor e token_api na habilitação do SAX Web (habilitacoes_produto).
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

-- Flag do cadastro de produto: "Permite instalar o sistema" (S/N). Só nos produtos marcados aparece o botão "Implantar base"
-- na habilitação da filial (unidades/edit). O SaxWeb (id 3, ID_PRODUTO_SAXWEB) já nasce marcado, para nada mudar para quem usa hoje.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'instala_sistema');
SET @sql := IF(@existe = 0,
  'ALTER TABLE `produtos` ADD COLUMN `instala_sistema` CHAR(1) NOT NULL DEFAULT ''N'' COMMENT ''S = permite implantar a base do cliente (botão Implantar base)'' AFTER `status`',
  'SELECT ''produtos.instala_sistema já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
UPDATE `produtos` SET `instala_sistema` = 'S' WHERE `id` = 3 AND `instala_sistema` = 'N';

CREATE TABLE IF NOT EXISTS `implantacoes_saxweb` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `unidade_id` INT NOT NULL,
    `produto_id` INT NOT NULL DEFAULT 0 COMMENT 'produto (flag instala_sistema) cuja habilitação recebe prefixo, IP e token',
    `empresa_id` INT NOT NULL,
    `user_id` INT NULL DEFAULT NULL,
    `api_id` VARCHAR(64) NOT NULL COMMENT 'id da tarefa devolvido pela API',
    `prefixo` VARCHAR(30) NOT NULL,
    `ip_servidor` VARCHAR(45) NOT NULL,
    `situacao` VARCHAR(12) NOT NULL DEFAULT 'aguardando' COMMENT 'aguardando, executando, concluido, erro',
    `etapa` VARCHAR(120) NOT NULL DEFAULT '',
    `erro` VARCHAR(500) NOT NULL DEFAULT '',
    `login_supervisor` VARCHAR(20) NOT NULL DEFAULT '',
    `aplicada_em` DATETIME NULL DEFAULT NULL COMMENT 'quando prefixo, IP e token foram gravados na habilitação',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_implantacoes_saxweb_api` (`api_id`),
    KEY `idx_implantacoes_saxweb_unidade` (`unidade_id`, `situacao`),
    KEY `idx_implantacoes_saxweb_prefixo` (`prefixo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Quem aplicou a primeira versão deste script (sem produto_id) roda de novo: o CREATE TABLE acima não altera tabela existente.
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'implantacoes_saxweb' AND COLUMN_NAME = 'produto_id');
SET @sql := IF(@existe = 0,
  'ALTER TABLE `implantacoes_saxweb` ADD COLUMN `produto_id` INT NOT NULL DEFAULT 0 COMMENT ''produto (flag instala_sistema) cuja habilitação recebe prefixo, IP e token'' AFTER `unidade_id`',
  'SELECT ''implantacoes_saxweb.produto_id já existe'' AS aviso');
PREPARE comando FROM @sql; EXECUTE comando; DEALLOCATE PREPARE comando;
-- Tentativas gravadas antes da coluna eram todas do SaxWeb (id 3)
UPDATE `implantacoes_saxweb` SET `produto_id` = 3 WHERE `produto_id` = 0;
