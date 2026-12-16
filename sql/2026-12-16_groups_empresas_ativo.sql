-- Inativar grupos e empresas (Segurança > Grupos e Empresas, botão "Inativar").
-- Grupo inativo ('N') deixa de dar permissões aos membros; empresa inativa não entra no login, some do seletor
-- de empresas e derruba as sessões abertas nela. Sem estas colunas, a tela só oferece "Excluir".
ALTER TABLE `groups` ADD COLUMN ativo CHAR(1) NOT NULL DEFAULT 'S';
ALTER TABLE empresas ADD COLUMN ativo CHAR(1) NOT NULL DEFAULT 'S';
