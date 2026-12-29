-- Kanban: colunas que cada usuário escolheu ver em cada quadro (Kanban > Colunas).
-- colunas: ids separados por vírgula; número = coluna do quadro (kanban_quadro_coluna.id), "s" + número = status sem
-- coluna no quadro (chamado_status.id). Sem linha ou vazio, valem as colunas padrão do quadro.
-- Antes deste script a escolha funciona, mas só dura até o usuário sair do sistema.
-- Execute no banco do portal da MaestriaTech.

CREATE TABLE IF NOT EXISTS `kanban_usuario_coluna` (
    `user_id` INT NOT NULL,
    `quadro_id` INT NOT NULL,
    `colunas` VARCHAR(255) NOT NULL DEFAULT '',
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`user_id`, `quadro_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
