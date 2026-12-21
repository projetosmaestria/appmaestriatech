-- Atendente do "Suporte" nas mensagens: quando o cliente fala com "Suporte", a conversa vai para um dos
-- usuários com suporte_ativo = 'S' (checkbox "Suporte ativo" no cadastro do usuário).
ALTER TABLE users ADD COLUMN suporte_ativo CHAR(1) NOT NULL DEFAULT 'N';
