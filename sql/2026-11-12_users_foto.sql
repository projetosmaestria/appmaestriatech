-- Foto de perfil do usuário (tela users/profile).
-- Guarda só o nome do arquivo; a imagem fica em upload/users/ e a miniatura em upload/users/thumb_<nome>.jpg.

ALTER TABLE `users`
    ADD COLUMN `foto` VARCHAR(100) NULL DEFAULT NULL;
