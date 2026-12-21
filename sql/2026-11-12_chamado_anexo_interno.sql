-- Permite marcar anexos do chamado como internos (visíveis só para a equipe, como os diálogos internos).

ALTER TABLE `chamado_anexo`
    ADD COLUMN `interno` TINYINT(1) NOT NULL DEFAULT 0;
