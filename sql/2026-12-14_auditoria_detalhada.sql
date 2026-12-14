-- Auditoria detalhada (tela Auditoria): o log automático (application/core/Auditoria_registro.php) grava em cada
-- registro a tabela e o registro alterados, a ação (I inclusão, A alteração, E exclusão), a lista das alterações
-- campo a campo em JSON ({titulo, campos: [{campo, rotulo, de, para}]}) e o IP.
--
-- A tabela passa de latin1 para utf8 (o texto dos chamados tem caracteres que o latin1 não guarda) e o obs vira
-- MEDIUMTEXT (descrições longas antes e depois da alteração). Enquanto este script não roda, a API grava só o texto no
-- formato antigo. Ajuste o nome do banco se for diferente no servidor.
USE rodney;

ALTER TABLE `auditorias`
    CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;

ALTER TABLE `auditorias`
    MODIFY `obs` MEDIUMTEXT NULL,
    ADD COLUMN `tabela` VARCHAR(64) NULL AFTER `metodo`,
    ADD COLUMN `registro_id` INT NULL AFTER `tabela`,
    ADD COLUMN `acao` CHAR(1) NULL AFTER `registro_id`,
    ADD COLUMN `alteracoes` MEDIUMTEXT NULL AFTER `obs`,
    ADD COLUMN `ip` VARCHAR(45) NULL AFTER `alteracoes`,
    ADD KEY `idx_auditorias_empresa_data` (`empresa_id`, `created_at`),
    ADD KEY `idx_auditorias_registro` (`tabela`, `registro_id`);
