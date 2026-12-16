<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tela "Contratações": clientes (filiais) com os produtos habilitados, os valores contratados (licença, manutenção e
 * implantação), os totais e o período de vigência. Cada cliente expande para mostrar os produtos. Os dados vêm de
 * Contratacao_model::clientes_com_produtos, os mesmos da rota administrativa contratacao/clientes.
 */
class Contratacoes extends Admin_Controller {

    // Teto de clientes carregados de uma vez; a tela filtra no navegador.
    const MAX_CLIENTES = 2000;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('contratacao_model');
        $this->load->helper('functions_helper');

        $this->page_title->push('Contratações');
        $this->data['pagetitle'] = $this->page_title->show();
        $this->breadcrumbs->unshift(1, 'Contratações', 'contratacoes');
    }

    public function index()
    {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('contratacoes', 'index')) {
            redirect('auth/login', 'refresh');
        }
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['disponivel'] = $this->contratacao_model->disponivel();
        $this->data['produtos_filtro'] = $this->db->select('id, nome')->where('empresa_id', (int) $this->session->userdata('empresa_id'))->order_by('nome')->get('produtos')->result();
        $this->template->admin_render('admin/contratacoes/index', $this->data);
    }

    // GET contratacoes/dados: todos os clientes com produtos da empresa, em JSON.
    public function dados()
    {
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('contratacoes', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('erro' => true, 'msg' => 'Sem permissão.')));
            return;
        }
        if (!$this->contratacao_model->disponivel()) {
            $this->output->set_status_header(503)->set_output(json_encode(array('erro' => true, 'msg' => 'Aplique o script sql/2026-12-16_contratacao_produtos.sql no banco.')));
            return;
        }
        $dados = $this->contratacao_model->clientes_com_produtos((int) $this->session->userdata('empresa_id'), array(), 1, self::MAX_CLIENTES);
        // Habilitação cadastrada pela equipe não guarda valores: a tela usa o valor de tabela do produto (indicado com *).
        $this->output->set_output(json_encode(array(
            'erro' => false,
            'total' => $dados['total'],
            'truncado' => $dados['total'] > count($dados['clientes']),
            'hoje' => date('Y-m-d'),
            'clientes' => $dados['clientes'],
        )));
    }
}
