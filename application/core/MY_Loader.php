<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Carrega o banco com a classe CI_DB da auditoria (application/core/Auditoria_db.php).
 *
 * O DB() do CodeIgniter só declara a CI_DB se ela ainda não existir; declarando-a antes, toda gravação feita pelo
 * Query Builder (insert, update, delete e os _batch) passa pela auditoria sem alterar o system/.
 */
class MY_Loader extends CI_Loader {

    public function database($params = '', $return = FALSE, $query_builder = NULL)
    {
        if (!class_exists('CI_DB', FALSE) && ($query_builder === NULL || $query_builder === TRUE)) {
            require_once(BASEPATH . 'database/DB_driver.php');
            require_once(BASEPATH . 'database/DB_query_builder.php');
            require_once(APPPATH . 'core/Auditoria_db.php');
        }
        return parent::database($params, $return, $query_builder);
    }
}
