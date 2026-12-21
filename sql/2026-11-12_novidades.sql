-- Novidades: avisos cadastrados por empresa, exibidos em um modal para cada usuário durante o período.
-- Ao fechar o modal a leitura é registrada e a novidade passa a aparecer no sino de notificações.
-- As imagens ficam em upload/novidades/ (no servidor/FTP); a tabela guarda só o nome do arquivo.
-- Ajuste o nome do banco se for diferente no servidor.
USE xkeysti1;

CREATE TABLE IF NOT EXISTS `novidades` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `empresa_id` INT NOT NULL,
    `titulo` VARCHAR(150) NOT NULL,
    `conteudo` TEXT NOT NULL,
    `data_inicio` DATETIME NOT NULL,
    `data_fim` DATETIME NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_por` INT NULL DEFAULT NULL,
    `created` DATETIME NOT NULL,
    `modified` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_novidades_vigencia` (`empresa_id`, `ativo`, `data_inicio`, `data_fim`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `novidades_imagens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `novidade_id` INT UNSIGNED NOT NULL,
    `arquivo` VARCHAR(100) NOT NULL,
    `ordem` INT NOT NULL DEFAULT 0,
    `created` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_novidades_imagens_novidade` (`novidade_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `novidades_leituras` (
    `novidade_id` INT UNSIGNED NOT NULL,
    `user_id` INT NOT NULL,
    `lida_em` DATETIME NOT NULL,
    PRIMARY KEY (`novidade_id`, `user_id`),
    KEY `idx_novidades_leituras_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Menu "Novidades" na área de administração, habilitado em todas as empresas.
-- O cadastro é restrito ao grupo admin da empresa (definido em Preferências > Grupo admin);
-- não há permissão por grupo para novidades. Os demais usuários só recebem os avisos.
INSERT INTO `menus` (`nome`, `tipo`, `icon_class`, `pai_id`, `ativo`, `order`, `controlador`, `metodo`)
SELECT 'Novidades', 1, '<i class="fa fa-bullhorn"></i>', NULL, 1, 90, 'novidades', 'index'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `menus` WHERE `controlador` = 'novidades' AND `metodo` = 'index');

INSERT INTO `menus_empresas` (`menus_id`, `empresas_id`)
SELECT m.`id`, e.`id`
FROM `menus` m
JOIN `empresas` e
WHERE m.`controlador` = 'novidades' AND m.`metodo` = 'index'
  AND NOT EXISTS (SELECT 1 FROM `menus_empresas` me WHERE me.`menus_id` = m.`id` AND me.`empresas_id` = e.`id`);

-- O campo icon_class guarda o HTML do ícone (o menu imprime direto). Corrige quem rodou a versão anterior,
-- que gravou só "fa fa-bullhorn" e fazia o texto aparecer no menu.
UPDATE `menus` SET `icon_class` = '<i class="fa fa-bullhorn"></i>' WHERE `id` > 0 AND `controlador` = 'novidades' AND `metodo` = 'index' AND `icon_class` = 'fa fa-bullhorn';
