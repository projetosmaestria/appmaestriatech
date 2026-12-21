-- Prefixo do banco e IP do servidor do cliente no produto SaxWeb (aba "Dados do APP" da filial).
-- Usados pelo endpoint POST saxweb_app/banco.
ALTER TABLE habilitacoes_produto
    ADD COLUMN prefixo_banco VARCHAR(50) NULL AFTER token_api,
    ADD COLUMN ip_servidor VARCHAR(45) NULL AFTER prefixo_banco;
