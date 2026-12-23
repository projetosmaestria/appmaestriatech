-- Menu lateral: as duas telas do Open Finance tinham o mesmo nome ("Open Finance") e confundiam a equipe.
--   extrato_bancario/index: "Extrato Open Finance" (extrato das contas; é a tela que o cliente vê)
--   open_finance/index:     "Gestão Open Finance" (contas na TecnoSpeed x habilitações, só a equipe)
-- Só o nome muda: permissões, endereço, ícone e ordem continuam iguais. Vale na próxima página aberta.
-- Ajuste o nome do banco se for diferente no servidor.
USE rodney;

UPDATE `menus` SET `nome` = 'Extrato Open Finance' WHERE `id` > 0 AND `controlador` = 'extrato_bancario' AND `metodo` = 'index';
UPDATE `menus` SET `nome` = 'Gestão Open Finance' WHERE `id` > 0 AND `controlador` = 'open_finance' AND `metodo` = 'index';

-- Conferência
SELECT `id`, `nome`, `controlador`, `metodo` FROM `menus` WHERE `controlador` IN ('extrato_bancario', 'open_finance');
