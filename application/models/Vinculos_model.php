<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Vínculos de um registro em todo o banco, para decidir se ele pode ser excluído (Grupos e Empresas).
 * Procura no information_schema as tabelas que têm a coluna de ligação (group_id, empresa_id...), em vez de uma
 * lista fixa: tabela nova que referencie o registro também bloqueia a exclusão.
 */
class Vinculos_model extends CI_Model {

    /**
     * Quantos registros apontam para $valor, por tabela. $colunas: nomes de coluna de ligação; $ignorar: tabelas
     * que não contam (as que a própria exclusão limpa). Devolve array('tabela' => quantidade) só com as que têm algum.
     */
    public function contar($colunas, $valor, $ignorar = array())
    {
        $tabelas = $this->db->query(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ? ORDER BY TABLE_NAME',
            array(array_values((array) $colunas))
        )->result();

        $ignorar = array_map('strtolower', (array) $ignorar);
        $vinculos = array();
        foreach ($tabelas as $t) {
            if (in_array(strtolower($t->TABLE_NAME), $ignorar, true)) {
                continue;
            }
            $qtd = (int) $this->db->query(
                'SELECT COUNT(*) AS qtd FROM ' . $this->db->protect_identifiers($t->TABLE_NAME, true) .
                ' WHERE ' . $this->db->protect_identifiers($t->COLUMN_NAME) . ' = ?',
                array((int) $valor)
            )->row()->qtd;
            if ($qtd > 0) {
                $vinculos[$t->TABLE_NAME] = (isset($vinculos[$t->TABLE_NAME]) ? $vinculos[$t->TABLE_NAME] : 0) + $qtd;
            }
        }
        return $vinculos;
    }

    /** Texto para a mensagem: "users_groups (3), mensagem_canal_grupo (1)", com nome amigável quando conhecido. */
    public function descrever($vinculos, $nomes = array())
    {
        $partes = array();
        foreach ($vinculos as $tabela => $qtd) {
            $partes[] = (isset($nomes[$tabela]) ? $nomes[$tabela] : $tabela) . ' (' . (int) $qtd . ')';
        }
        return implode(', ', $partes);
    }
}
