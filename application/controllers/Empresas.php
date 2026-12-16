<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Empresas extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        $this->lang->load('admin/empresas');
        $this->load->model('empresas_model');
        $this->load->helper('functions_helper');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_empresas'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_empresas'), 'empresas');
    }

	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("empresas", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $tem_ativo = $this->ion_auth_model->tem_coluna_ativo('empresas');
        $this->data['empresas'] = $this->db->query("SELECT e.id, e.nome, e.create_on, " . ($tem_ativo ? 'e.ativo' : "'S' AS ativo") . ",
                (SELECT COUNT(*) FROM unidades u WHERE u.empresa_id = e.id AND u.actived = 's') AS filiais,
                (SELECT COUNT(DISTINCT eu.user_id) FROM empresas_users eu JOIN users us ON us.id = eu.user_id AND us.active = 1 WHERE eu.empresa_id = e.id) AS usuarios,
                (SELECT COUNT(*) FROM `groups` g WHERE g.empresa_id = e.id) AS grupos,
                (SELECT COUNT(*) FROM menus_empresas me WHERE me.empresas_id = e.id) AS menus
            FROM empresas e
            ORDER BY e.nome")->result();
        $this->data['empresa_atual'] = (int) $this->session->userdata('empresa_id');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['can_create'] = $this->ion_auth->has_permissao('empresas', 'create');
        $this->data['can_edit'] = $this->ion_auth->has_permissao('empresas', 'edit');
        // Inativar / Excluir: mesma regra da antiga rota delete (permissão empresas/delete e grupo admin).
        $this->data['can_delete'] = $this->ion_auth->has_permissao('empresas', 'delete') && $this->ion_auth->is_admin();
        $this->data['tem_ativo'] = $tem_ativo;
        if ($this->data['can_delete']) {
            $nonce = (string) $this->session->userdata('empresas_nonce');
            if ($nonce === '') {
                $nonce = sha1(uniqid(mt_rand(), true) . session_id());
                $this->session->set_userdata('empresas_nonce', $nonce);
            }
            $this->data['nonce'] = $nonce;
        }

        $this->template->admin_render('admin/empresas/index', $this->data);
    }

	public function create()
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("empresas", "create"))
		{
			redirect('auth', 'refresh');
		}
        $this->formulario(null);
	}

	public function edit($id = null)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("empresas", "edit"))
		{
			redirect('auth', 'refresh');
		}
        $empresa = $this->db->where('id', (int) $id)->get('empresas')->row();
        if (!$empresa) {
            $this->session->set_flashdata('message', show_alert_error('Empresa não encontrada.'));
            redirect('empresas', 'refresh');
        }
        $this->formulario($empresa);
	}

	// A antiga rota delete carregava uma view que não existe: a exclusão agora é pela listagem (situacao).
	public function delete()
	{
        redirect('empresas', 'refresh');
	}

	/**
	 * Inativar, reativar ou excluir uma empresa (POST da listagem: acao, id, nonce). Nunca a empresa da sessão.
	 * Inativa: some do login e do seletor, e quem estiver nela é levado para outra empresa ou desconectado.
	 * Excluir: só a empresa sem uso (sem filiais, setores nem dados), com no máximo o grupo e o usuário criados
	 * junto com ela; a exclusão limpa esse cadastro inicial (grupo, preferências, e-mail, menus).
	 */
	public function situacao()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao('empresas', 'delete') OR ! $this->ion_auth->is_admin())
        {
            $this->session->set_flashdata('message', show_alert_error('Você não tem permissão para inativar ou excluir empresas.'));
            redirect('empresas', 'refresh');
        }
        $nonce = (string) $this->session->userdata('empresas_nonce');
        if ($this->input->method() !== 'post' || $nonce === '' || !hash_equals($nonce, (string) $this->input->post('nonce')))
        {
            $this->session->set_flashdata('message', show_alert_error('A página expirou. Tente de novo.'));
            redirect('empresas', 'refresh');
        }

        $acao = (string) $this->input->post('acao');
        $empresa = $this->db->where('id', (int) $this->input->post('id'))->get('empresas')->row();
        if (!$empresa || !in_array($acao, array('inativar', 'reativar', 'excluir'), true))
        {
            $this->session->set_flashdata('message', show_alert_error('Empresa não encontrada.'));
            redirect('empresas', 'refresh');
        }
        $id = (int) $empresa->id;
        $nome = html_escape($empresa->nome);
        $empresa_sessao = (int) $this->session->userdata('empresa_id');
        $auditar = function ($metodo, $obs) use ($empresa_sessao) {
            $this->ion_auth->create_auditoria(array('user_id' => $this->session->userdata('user_id'), 'empresa_id' => $empresa_sessao, 'controlador' => 'empresas', 'metodo' => $metodo, 'obs' => $obs));
        };

        if ($id === $empresa_sessao && $acao !== 'reativar')
        {
            $this->session->set_flashdata('message', show_alert_error('Você está usando a empresa ' . $nome . '. Troque para outra empresa no seletor antes de inativá-la ou excluí-la.'));
            redirect('empresas', 'refresh');
        }

        if ($acao === 'excluir')
        {
            $this->load->model('vinculos_model');
            // Cadastro inicial criado junto com a empresa (Empresas_model::create): limpo pela exclusão.
            $iniciais = array('empresas_users' => 'empresa_id', 'groups' => 'empresa_id', 'admin_preferences' => 'empresa_id', 'config_email' => 'empresa_id', 'menus_empresas' => 'empresas_id', 'email_padrao' => 'empresa_id');
            $vinculos = $this->vinculos_model->contar(array('empresa_id', 'empresas_id'), $id);
            $bloqueios = array_diff_key($vinculos, $iniciais);
            if (isset($vinculos['empresas_users']) && $vinculos['empresas_users'] > 1) { $bloqueios['empresas_users'] = $vinculos['empresas_users']; }
            if (isset($vinculos['groups']) && $vinculos['groups'] > 1) { $bloqueios['groups'] = $vinculos['groups']; }
            $grupos_ids = array_map('intval', array_map(function ($g) { return $g->id; }, $this->db->select('id')->where('empresa_id', $id)->get('groups')->result()));
            foreach ($grupos_ids as $gid) {
                foreach ($this->vinculos_model->contar(array('group_id'), $gid) as $tabela => $qtd) {
                    if ($tabela !== 'users_groups' || $qtd > 1) {
                        $bloqueios['grupo: ' . $tabela] = $qtd;
                    }
                }
            }
            if ($bloqueios)
            {
                $this->session->set_flashdata('message', show_alert_error('A empresa ' . $nome . ' não pode ser excluída porque já tem uso: ' .
                    html_escape($this->vinculos_model->descrever($bloqueios, array('unidades' => 'filiais', 'setores' => 'setores', 'empresas_users' => 'usuários', 'groups' => 'grupos', 'grupo: users_groups' => 'membros do grupo'))) .
                    '. Use "Inativar".'));
                redirect('empresas', 'refresh');
            }

            $this->db->trans_start();
            if ($grupos_ids) {
                $this->db->where_in('group_id', $grupos_ids)->delete('users_groups');
            }
            foreach ($iniciais as $tabela => $coluna) {
                if (isset($vinculos[$tabela])) {
                    $this->db->where($coluna, $id)->delete($tabela);
                }
            }
            $this->db->where('id', $id)->delete('empresas');
            $this->db->trans_complete();
            if (!$this->db->trans_status())
            {
                $this->session->set_flashdata('message', show_alert_error('Não foi possível excluir a empresa ' . $nome . '. Nada foi apagado.'));
                redirect('empresas', 'refresh');
            }
            $auditar('excluir', 'Empresa ' . $id . ' (' . $empresa->nome . ') excluída.');
            $this->session->set_flashdata('message', show_alert_success('Empresa ' . $nome . ' excluída.'));
            redirect('empresas', 'refresh');
        }

        if (!$this->ion_auth_model->tem_coluna_ativo('empresas'))
        {
            $this->session->set_flashdata('message', show_alert_error('Para inativar empresas, aplique o script sql/2026-12-16_groups_empresas_ativo.sql no banco.'));
            redirect('empresas', 'refresh');
        }
        $ativo = $acao === 'reativar' ? 'S' : 'N';
        $this->db->where('id', $id)->update('empresas', array('ativo' => $ativo));
        $auditar($acao, 'Empresa ' . $id . ' (' . $empresa->nome . ') ' . ($ativo === 'S' ? 'reativada' : 'inativada') . '.');
        $this->session->set_flashdata('message', show_alert_success($ativo === 'S'
            ? 'Empresa ' . $nome . ' reativada.'
            : 'Empresa ' . $nome . ' inativada: ninguém entra nela, e quem estiver usando será levado para outra empresa ou desconectado em até 1 minuto.'));
        redirect('empresas', 'refresh');
	}

    // Criação ($empresa = null) e edição compartilham o formulário admin/empresas/_form.
    private function formulario($empresa)
    {
        $editando = $empresa !== null;
        $this->breadcrumbs->unshift(2, lang($editando ? 'menu_empresas_edit' : 'menu_empresas_create'), $editando ? 'empresas/edit/' . (int) $empresa->id : 'empresas/create');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

        $this->form_validation->set_rules('empresa_name', 'Nome', 'required|trim|max_length[250]');

        if ($this->input->post() && $this->form_validation->run() == TRUE) {
            $nome = $this->input->post('empresa_name');
            if ($editando) {
                $ok = $this->empresas_model->update($empresa->id, $nome);
            } else {
                $ok = $id = $this->empresas_model->create($nome);
                if ($ok) {
                    foreach (get_padrao_email() as $key => $value) {
                        $mensagem = $this->load->view('admin/email/' . $value['id'] . '.tpl.php', array(), true);
                        $this->empresas_model->create_email_padrao(array('empresa_id' => $id, 'assunto' => $value['desc'], 'tipo_email' => $key, 'mensagem' => $mensagem));
                    }
                }
            }
            if ($ok) {
                $this->session->set_flashdata('message', show_alert_success('Empresa "' . html_escape($nome) . '" ' . ($editando ? 'atualizada.' : 'criada. Você foi incluído nela como administrador; habilite as telas em Menus.')));
                redirect('empresas', 'refresh');
            }
            $this->data['message'] = show_alert_error($this->empresas_model->errors() ? $this->empresas_model->errors() : 'Não foi possível salvar a empresa.');
        } elseif ($this->input->post()) {
            $this->data['message'] = show_alert_error(validation_errors());
        }

        $numeros = null;
        if ($editando) {
            $numeros = $this->db->query("SELECT
                    (SELECT COUNT(*) FROM unidades u WHERE u.empresa_id = ? AND u.actived = 's') AS filiais,
                    (SELECT COUNT(DISTINCT eu.user_id) FROM empresas_users eu JOIN users us ON us.id = eu.user_id AND us.active = 1 WHERE eu.empresa_id = ?) AS usuarios,
                    (SELECT COUNT(*) FROM `groups` g WHERE g.empresa_id = ?) AS grupos,
                    (SELECT COUNT(*) FROM menus_empresas me WHERE me.empresas_id = ?) AS menus",
                array((int) $empresa->id, (int) $empresa->id, (int) $empresa->id, (int) $empresa->id))->row();
        }

        $this->data['modo'] = $editando ? 'edit' : 'create';
        $this->data['empresa'] = $empresa;
        $this->data['numeros'] = $numeros;
        $this->data['nome'] = $this->input->post() ? (string) $this->input->post('empresa_name') : ($editando ? $empresa->nome : '');

        $this->template->admin_render('admin/empresas/_form', $this->data);
    }
}
