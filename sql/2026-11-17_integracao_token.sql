-- Token dos endpoints de integração (integracao/empresas e integracao/usuarios), gerado em
-- Preferências > Integração. Guarda só o hash SHA-256: o token aparece uma única vez, ao ser gerado.
-- Um token ativo por empresa; gerar outro revoga o anterior.
CREATE TABLE IF NOT EXISTS integracao_token (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    empresa_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    prefixo VARCHAR(12) NOT NULL,
    criado_por INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    ultimo_uso_em DATETIME NULL,
    revogado_em DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_integracao_token_hash (token_hash),
    KEY idx_integracao_token_empresa (empresa_id, revogado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
