-- Implantação de cliente novo no SAX Web (unidades/implantar_saxweb): uma linha por tentativa de criar a base do cliente
-- pela rota POST /implantacao do saxweb-api. Guarda só o andamento: a senha provisória do supervisor NUNCA é gravada aqui.
-- Ao concluir, o portal grava prefixo_banco, ip_servidor e token_api na habilitação do SAX Web (habilitacoes_produto).
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

CREATE TABLE IF NOT EXISTS `implantacoes_saxweb` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `unidade_id` INT NOT NULL,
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
