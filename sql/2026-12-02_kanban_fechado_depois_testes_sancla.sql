-- Kanban: a coluna "Fechado" passa a ficar depois de "Aguardando testes Sanclá".
-- Ordem desejada: Aberto, Aguardando aprovação, Fazendo, Aguardando atualização do sistema,
-- Aguardando testes com o cliente, Aguardando testes Sanclá, Fechado.
--
-- O nome exibido da coluna é o do status (chamado_status.descricao) ou, sem status, kanban_quadro_coluna.nome.
-- Só troca as duas colunas entre si, em cada quadro onde "Fechado" está antes de "Aguardando testes Sanclá".
-- Rodar de novo não faz nada (a condição f.ordem < s.ordem deixa de valer).

-- 1) Conferência antes (opcional)
SELECT k.quadro, k.ordem, k.id, COALESCE(cs.descricao, k.nome) AS nome
FROM kanban_quadro_coluna k
LEFT JOIN chamado_status cs ON cs.id = k.status
ORDER BY k.quadro, k.ordem;

-- 2) Troca
CREATE TEMPORARY TABLE tmp_kanban_troca AS
SELECT f.id AS id_fechado, f.ordem AS ordem_fechado,
       s.id AS id_sancla,  s.ordem AS ordem_sancla
FROM kanban_quadro_coluna f
JOIN kanban_quadro_coluna s ON s.quadro = f.quadro
LEFT JOIN chamado_status fs ON fs.id = f.status
LEFT JOIN chamado_status ss ON ss.id = s.status
WHERE COALESCE(fs.descricao, f.nome) LIKE 'Fechad%'
  AND COALESCE(ss.descricao, s.nome) LIKE '%teste%Sancl%'
  AND f.ordem < s.ordem;

UPDATE kanban_quadro_coluna k
JOIN tmp_kanban_troca x ON k.id = x.id_fechado
SET k.ordem = x.ordem_sancla;

UPDATE kanban_quadro_coluna k
JOIN tmp_kanban_troca x ON k.id = x.id_sancla
SET k.ordem = x.ordem_fechado;

DROP TEMPORARY TABLE tmp_kanban_troca;

-- 3) Conferência depois
SELECT k.quadro, k.ordem, k.id, COALESCE(cs.descricao, k.nome) AS nome
FROM kanban_quadro_coluna k
LEFT JOIN chamado_status cs ON cs.id = k.status
ORDER BY k.quadro, k.ordem;
