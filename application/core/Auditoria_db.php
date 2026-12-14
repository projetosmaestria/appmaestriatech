<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/Auditoria_registro.php');

/**
 * CI_DB com auditoria: registra quem incluiu, alterou ou excluiu o quê, campo a campo, em toda gravação feita
 * pelo Query Builder ($this->db->insert/update/delete/insert_batch/update_batch).
 *
 * Aqui só se lê o estado ANTES (para alteração e exclusão) e se anota o que foi gravado. A comparação com o estado
 * final e a gravação na tabela auditorias ficam para o fim da requisição (Auditoria_registro::processar), para não
 * mudar o insert_id()/affected_rows() de quem chamou e para não registrar o que foi desfeito por rollback.
 * Qualquer falha da auditoria é ignorada: ela nunca interrompe a gravação.
 */
class CI_DB extends CI_DB_query_builder {

    public function insert($table = '', $set = NULL, $escape = NULL)
    {
        $tabela = $this->aud_tabela($table !== '' ? $table : (isset($this->qb_from[0]) ? $this->qb_from[0] : ''));
        if (!Auditoria_registro::deve_auditar($tabela) || !empty($this->qb_cache_exists)) {
            return parent::insert($table, $set, $escape);
        }

        if ($set !== NULL) {
            $this->set($set, '', $escape);
        }
        $valores = $this->qb_set;

        $resultado = parent::insert($table, NULL, $escape);
        if ($resultado) {
            try {
                Auditoria_registro::anotar_inclusao($this, $tabela, Auditoria_registro::valores_do_set($valores), (int) $this->conn_id->insert_id);
            } catch (Exception $e) {
            } catch (Throwable $e) {
            }
        }
        return $resultado;
    }

    public function insert_batch($table, $set = NULL, $escape = NULL, $batch_size = 100)
    {
        $tabela = $this->aud_tabela($table !== '' ? $table : (isset($this->qb_from[0]) ? $this->qb_from[0] : ''));
        $resultado = parent::insert_batch($table, $set, $escape, $batch_size);
        if ($resultado && is_array($set) && Auditoria_registro::deve_auditar($tabela)) {
            try {
                foreach (array_slice($set, 0, 200) as $linha) {
                    if (is_array($linha)) {
                        Auditoria_registro::anotar_inclusao($this, $tabela, $linha, 0);
                    }
                }
            } catch (Exception $e) {
            } catch (Throwable $e) {
            }
        }
        return $resultado;
    }

    public function update($table = '', $set = NULL, $where = NULL, $limit = NULL)
    {
        if (!empty($this->qb_cache_exists) || !Auditoria_registro::ativo()) {
            return parent::update($table, $set, $where, $limit);
        }

        // Mesmo preparo do update() original, para conhecer a tabela e o WHERE antes de gravar.
        if ($set !== NULL) {
            $this->set($set);
        }
        if ($this->_validate_update($table) === FALSE) {
            return FALSE;
        }
        if ($where !== NULL) {
            $this->where($where);
        }
        if (!empty($limit)) {
            $this->limit($limit);
        }

        $tabela = $this->aud_tabela($this->qb_from[0]);
        if (Auditoria_registro::deve_auditar($tabela)) {
            try {
                $antes = $this->aud_ler($this->qb_from[0], $this->_compile_wh('qb_where'), $this->qb_limit);
                Auditoria_registro::anotar_alteracao($this, $tabela, $antes, Auditoria_registro::valores_do_set($this->qb_set));
            } catch (Exception $e) {
            } catch (Throwable $e) {
            }
        }

        return parent::update('', NULL, NULL, NULL);
    }

    public function update_batch($table, $set = NULL, $index = NULL, $batch_size = 100)
    {
        $tabela = $this->aud_tabela($table !== '' ? $table : (isset($this->qb_from[0]) ? $this->qb_from[0] : ''));
        if ($table !== '' && is_array($set) && $index !== NULL && Auditoria_registro::deve_auditar($tabela)) {
            try {
                $chaves = array();
                foreach ($set as $linha) {
                    if (is_array($linha) && isset($linha[$index])) {
                        $chaves[] = $this->escape($linha[$index]);
                    }
                }
                if ($chaves) {
                    $where = "\nWHERE " . $this->protect_identifiers($index) . ' IN (' . implode(',', array_slice($chaves, 0, 500)) . ')';
                    $antes = $this->aud_ler($this->protect_identifiers($table, TRUE, NULL, FALSE), $where, FALSE);
                    Auditoria_registro::anotar_alteracao($this, $tabela, $antes, array());
                }
            } catch (Exception $e) {
            } catch (Throwable $e) {
            }
        }
        return parent::update_batch($table, $set, $index, $batch_size);
    }

    public function delete($table = '', $where = '', $limit = NULL, $reset_data = TRUE)
    {
        if (is_array($table) || !empty($this->qb_cache_exists) || $this->return_delete_sql || !Auditoria_registro::ativo()) {
            return parent::delete($table, $where, $limit, $reset_data);
        }

        $from = $table === '' ? (isset($this->qb_from[0]) ? $this->qb_from[0] : '') : $this->protect_identifiers($table, TRUE, NULL, FALSE);
        $tabela = $this->aud_tabela($from);
        if ($from === '' || !Auditoria_registro::deve_auditar($tabela)) {
            return parent::delete($table, $where, $limit, $reset_data);
        }

        if ($where !== '') {
            $this->where($where);
            $where = '';
        }
        $sql_where = $this->_compile_wh('qb_where');
        if ($sql_where !== '') {
            try {
                $antes = $this->aud_ler($from, $sql_where, $limit ? $limit : $this->qb_limit);
                if ($antes) {
                    Auditoria_registro::anotar_exclusao($this, $tabela, $antes);
                }
            } catch (Exception $e) {
            } catch (Throwable $e) {
            }
        }

        return parent::delete($table, $where, $limit, $reset_data);
    }

    // Nome simples da tabela ("`chamado` `c`" → "chamado").
    private function aud_tabela($from)
    {
        $from = trim(str_replace(array('`', '"'), '', (string) $from));
        $partes = preg_split('/\s+/', $from);
        $nome = $partes[0];
        if (strpos($nome, '.') !== FALSE) {
            $nome = substr($nome, strrpos($nome, '.') + 1);
        }
        if ($this->dbprefix !== '' && strpos($nome, $this->dbprefix) === 0) {
            $nome = substr($nome, strlen($this->dbprefix));
        }
        return strtolower($nome);
    }

    // Lê as linhas atingidas pela gravação direto na conexão (sem passar pelo Query Builder em montagem).
    private function aud_ler($from, $sql_where, $limite)
    {
        $maximo = Auditoria_registro::MAXIMO_LINHAS + 1;
        if ($limite && (int) $limite > 0 && (int) $limite < $maximo) {
            $maximo = (int) $limite;
        }
        $resultado = $this->conn_id->query('SELECT * FROM ' . $from . ' ' . $sql_where . ' LIMIT ' . $maximo);
        if (!$resultado || $resultado === TRUE) {
            return array();
        }
        $linhas = array();
        while ($linha = $resultado->fetch_assoc()) {
            $linhas[] = $linha;
        }
        $resultado->free();
        return $linhas;
    }
}
