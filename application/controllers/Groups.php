<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Groups extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        $this->lang->load('admin/groups');
        $this->load->helper('functions_helper');
        $this->load->model('permissoes_model');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_security_groups'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_security_groups'), 'groups');
    }

	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("groups", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $empresa_id = (int) $this->session->userdata('empresa_id');
        $tem_ativo = $this->ion_auth_model->tem_coluna_ativo('groups');
        $grupos = $this->db->select('g.id, g.name, g.description, g.bgcolor, g.limited, g.permissoes, ' . ($tem_ativo ? 'g.ativo' : "'S' AS ativo") . ',
                COUNT(DISTINCT CASE WHEN u.active = 1 THEN u.id END) AS usuarios_ativos,
                COUNT(DISTINCT u.id) AS usuarios', false)
            ->from('groups g')
            ->join('users_groups ug', 'ug.group_id = g.id', 'left')
            ->join('users u', 'u.id = ug.user_id', 'left')
            ->where('g.empresa_id', $empresa_id)
            ->group_by('g.id, g.name, g.description, g.bgcolor, g.limited, g.permissoes' . ($tem_ativo ? ', g.ativo' : ''))
            ->order_by('g.name', 'ASC')
            ->get()->result();

        $catalogo = $this->permissoes_model->catalogo($empresa_id);
        $total_permissoes = 0;
        foreach ($catalogo as $item) {
            $total_permissoes += count($item['metodos']);
        }
        $prefs = $this->ion_auth->get_admin_preferences();
        foreach ($grupos as $grupo) {
            $permissoes = Permissoes_model::desserializar($grupo->permissoes);
            $grupo->telas = 0;
            $grupo->acoes = 0;
            foreach ($permissoes as $controlador => $metodos) {
                if (is_array($metodos) && $metodos) {
                    $grupo->telas++;
                    $grupo->acoes += count($metodos);
                }
            }
            $grupo->papel = '';
            if ($prefs && (int) $prefs->grupo_admin === (int) $grupo->id) { $grupo->papel = 'Administradores'; }
            elseif ($prefs && (int) $prefs->grupo_aluno === (int) $grupo->id) { $grupo->papel = 'Alunos'; }
            elseif ($prefs && (int) $prefs->grupo_vendedor === (int) $grupo->id) { $grupo->papel = 'Vendedores'; }
            unset($grupo->permissoes);
        }

        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['groups'] = $grupos;
        $this->data['total_permissoes'] = $total_permissoes;
        $this->data['can_create'] = $this->ion_auth->has_permissao('groups', 'create');
        $this->data['can_edit'] = $this->ion_auth->has_permissao('groups', 'edit');
        // Inativar / Excluir: mesma regra da antiga rota delete (permissão groups/delete e grupo admin).
        $this->data['can_delete'] = $this->ion_auth->has_permissao('groups', 'delete') && $this->ion_auth->is_admin();
        $this->data['tem_ativo'] = $tem_ativo;
        if ($this->data['can_delete']) {
            $this->data['nonce'] = $this->nonce();
        }

        $this->template->admin_render('admin/groups/index', $this->data);
    }

	public function create()
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("groups", "create"))
		{
			redirect('auth', 'refresh');
		}
        $this->formulario(null);
	}

	public function edit($id = null)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("groups", "edit"))
		{
			redirect('auth', 'refresh');
		}
		$group = $this->ion_auth->group((int) $id)->row();
		if (empty($group) || (int) $group->empresa_id !== (int) $this->session->userdata("empresa_id"))
		{
			redirect('groups', 'refresh');
		}
        $this->formulario($group);
	}

	// A antiga rota delete abria uma view vazia: a exclusão agora é pela listagem (situacao).
	public function delete()
	{
        redirect('groups', 'refresh');
	}

	/**
	 * Inativar, reativar ou excluir um grupo da empresa (POST da listagem: acao, id, nonce).
	 * Os grupos com papel nas Preferências (admin, alunos, vendedores) e o de clientes dos chamados não saem.
	 * Excluir só sem nenhum vínculo no banco (membros, canais de mensagens, preferências...).
	 */
	public function situacao()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao('groups', 'delete') OR ! $this->ion_auth->is_admin())
        {
            $this->session->set_flashdata('message', show_alert_error('Você não tem permissão para inativar ou excluir grupos.'));
            redirect('groups', 'refresh');
        }
        $nonce = (string) $this->session->userdata('groups_nonce');
        if ($this->input->method() !== 'post' || $nonce === '' || !hash_equals($nonce, (string) $this->input->post('nonce')))
        {
            $this->session->set_flashdata('message', show_alert_error('A página expirou. Tente de novo.'));
            redirect('groups', 'refresh');
        }

        $empresa_id = (int) $this->session->userdata('empresa_id');
        $acao = (string) $this->input->post('acao');
        $grupo = $this->db->where('id', (int) $this->input->post('id'))->where('empresa_id', $empresa_id)->get('groups')->row();
        if (!$grupo || !in_array($acao, array('inativar', 'reativar', 'excluir'), true))
        {
            $this->session->set_flashdata('message', show_alert_error('Grupo não encontrado.'));
            redirect('groups', 'refresh');
        }
        $id = (int) $grupo->id;
        $nome = html_escape($grupo->name);

        $papel = $this->papel_fixo($grupo);
        if ($papel !== '' && $acao !== 'reativar')
        {
            $this->session->set_flashdata('message', show_alert_error('O grupo ' . $nome . ' não pode ser inativado nem excluído: ' . $papel . '.'));
            redirect('groups', 'refresh');
        }

        if ($acao === 'excluir')
        {
            $this->load->model('vinculos_model');
            $vinculos = $this->vinculos_model->contar(array('group_id', 'grupo_admin', 'grupo_aluno', 'grupo_vendedor'), $id);
            if ($vinculos)
            {
                $this->session->set_flashdata('message', show_alert_error('O grupo ' . $nome . ' não pode ser excluído porque ainda tem vínculos: ' .
                    html_escape($this->vinculos_model->descrever($vinculos, array('users_groups' => 'usuários no grupo', 'mensagem_canal_grupo' => 'canais de mensagens', 'admin_preferences' => 'preferências da empresa'))) .
                    '. Tire os vínculos ou use "Inativar".'));
                redirect('groups', 'refresh');
            }
            $this->db->where('id', $id)->where('empresa_id', $empresa_id)->delete('groups');
            $this->ion_auth->create_auditoria(array('user_id' => $this->session->userdata('user_id'), 'empresa_id' => $empresa_id, 'controlador' => 'groups', 'metodo' => 'excluir', 'obs' => 'Grupo ' . $id . ' (' . $grupo->name . ') excluído.'));
            $this->session->set_flashdata('message', show_alert_success('Grupo ' . $nome . ' excluído.'));
            redirect('groups', 'refresh');
        }

        if (!$this->ion_auth_model->tem_coluna_ativo('groups'))
        {
            $this->session->set_flashdata('message', show_alert_error('Para inativar grupos, aplique o script sql/2026-12-16_groups_empresas_ativo.sql no banco.'));
            redirect('groups', 'refresh');
        }
        $ativo = $acao === 'reativar' ? 'S' : 'N';
        $this->db->where('id', $id)->where('empresa_id', $empresa_id)->update('groups', array('ativo' => $ativo));
        $this->ion_auth->create_auditoria(array('user_id' => $this->session->userdata('user_id'), 'empresa_id' => $empresa_id, 'controlador' => 'groups', 'metodo' => $acao, 'obs' => 'Grupo ' . $id . ' (' . $grupo->name . ') ' . ($ativo === 'S' ? 'reativado' : 'inativado') . '.'));
        $this->session->set_flashdata('message', show_alert_success($ativo === 'S'
            ? 'Grupo ' . $nome . ' reativado: os membros voltam a ter as permissões dele.'
            : 'Grupo ' . $nome . ' inativado: os membros deixam de ter as permissões dele (continuam nos outros grupos).'));
        redirect('groups', 'refresh');
	}

    // Grupos que o sistema usa por papel: não podem ser inativados nem excluídos. Devolve o motivo ou ''.
    private function papel_fixo($grupo)
    {
        $prefs = $this->ion_auth->get_admin_preferences();
        if ($prefs && (int) $prefs->grupo_admin === (int) $grupo->id) { return 'é o grupo de administradores (Preferências)'; }
        if ($prefs && (int) $prefs->grupo_aluno === (int) $grupo->id) { return 'é o grupo de alunos (Preferências)'; }
        if ($prefs && (int) $prefs->grupo_vendedor === (int) $grupo->id) { return 'é o grupo de vendedores (Preferências)'; }
        if (in_array(mb_strtolower(trim($grupo->name), 'UTF-8'), array('clientes', 'cliente'), true)) { return 'é o grupo de clientes usado na abertura de chamados e na integração'; }
        if ($grupo->name === $this->config->item('admin_group', 'ion_auth')) { return 'é o grupo admin'; }
        return '';
    }

    // Código da sessão exigido nos POSTs da listagem (o CSRF global está desligado).
    private function nonce()
    {
        $nonce = (string) $this->session->userdata('groups_nonce');
        if ($nonce === '') {
            $nonce = sha1(uniqid(mt_rand(), true) . session_id());
            $this->session->set_userdata('groups_nonce', $nonce);
        }
        return $nonce;
    }

    // Criação ($group = null) e edição compartilham o formulário admin/groups/_form.
    private function formulario($group)
    {
        $editando = $group !== null;
        $empresa_id = (int) $this->session->userdata('empresa_id');
        $catalogo = $this->permissoes_model->catalogo($empresa_id);
        $atuais = $editando ? Permissoes_model::desserializar($group->permissoes) : array();
        $is_admin_group = $editando && $this->config->item('admin_group', 'ion_auth') === $group->name;

        $this->breadcrumbs->unshift(2, lang($editando ? 'menu_groups_edit' : 'menu_groups_create'), $editando ? 'groups/edit/' . (int) $group->id : 'groups/create');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

        $this->form_validation->set_rules('group_name', 'Nome', 'required|trim|max_length[20]|callback__nome_unico[' . ($editando ? (int) $group->id : 0) . ']');
        $this->form_validation->set_rules('group_description', 'Descrição', 'trim|max_length[100]');
        $this->form_validation->set_rules('group_bgcolor', 'Cor', 'trim|regex_match[/^#[0-9a-fA-F]{6}$/]');

        if ($this->input->post() && $this->form_validation->run() == TRUE)
        {
            $nome = $is_admin_group ? $group->name : $this->input->post('group_name');
            $permissoes = $this->permissoes_model->mesclar($atuais, $this->input->post('permissoes'), $catalogo);
            $dados = array(
                'description' => (string) $this->input->post('group_description'),
                'bgcolor' => $this->input->post('group_bgcolor') ? strtolower($this->input->post('group_bgcolor')) : '#607d8b',
                'limited' => $this->input->post('limited') ? 1 : 0,
                'permissoes' => serialize($permissoes),
            );

            if ($editando) {
                // update_group só valida o nome; descrição, cor, limitação e permissões vão direto.
                $ok = $this->ion_auth->update_group($group->id, $nome, array('empresa_id' => $empresa_id));
                if ($ok) {
                    $this->db->update('groups', $dados, array('id' => (int) $group->id));
                }
                $id = (int) $group->id;
            } else {
                $id = $this->ion_auth->create_group($nome, $dados['description'], array_merge($dados, array('empresa_id' => $empresa_id)));
                $ok = (bool) $id;
            }

            if ($ok) {
                $this->ion_auth->create_auditoria(array(
                    'user_id' => $this->session->userdata('user_id'),
                    'empresa_id' => $empresa_id,
                    'controlador' => 'groups',
                    'metodo' => $editando ? 'edit' : 'create',
                    'obs' => 'Grupo ' . $id . ' (' . $nome . '): ' . count($permissoes) . ' telas com permissão.',
                ));
                $this->session->set_flashdata('message', show_alert_success($editando ? 'Grupo "' . html_escape($nome) . '" atualizado.' : 'Grupo "' . html_escape($nome) . '" criado.'));
                redirect('groups', 'refresh');
            }
            $this->data['message'] = show_alert_error($this->ion_auth->errors() ? $this->ion_auth->errors() : 'Não foi possível salvar o grupo.');
        }
        elseif ($this->input->post())
        {
            $this->data['message'] = show_alert_error(validation_errors());
        }

        // No reenvio com erro, mantém o que foi marcado.
        $marcadas = $this->input->post() ? (array) $this->input->post('permissoes') : $atuais;

        $usuarios = 0;
        if ($editando) {
            $usuarios = (int) $this->db->from('users_groups ug')->join('users u', 'u.id = ug.user_id')
                ->where('ug.group_id', (int) $group->id)->where('u.active', 1)->count_all_results();
        }

        $this->data['modo'] = $editando ? 'edit' : 'create';
        $this->data['group'] = $group;
        $this->data['is_admin_group'] = $is_admin_group;
        $this->data['usuarios_ativos'] = $usuarios;
        $this->data['catalogo'] = $catalogo;
        $this->data['marcadas'] = $marcadas;
        $this->data['rotulos'] = $this->permissoes_model;
        $this->data['valores'] = array(
            'group_name' => $this->input->post() ? $this->input->post('group_name') : ($editando ? $group->name : ''),
            'group_description' => $this->input->post() ? $this->input->post('group_description') : ($editando ? $group->description : ''),
            'group_bgcolor' => $this->input->post('group_bgcolor') ? $this->input->post('group_bgcolor') : ($editando && $group->bgcolor ? $group->bgcolor : '#607d8b'),
            'limited' => $this->input->post() ? (bool) $this->input->post('limited') : ($editando && $group->limited),
        );

        $this->template->admin_render('admin/groups/_form', $this->data);
    }

    // Nome único entre os grupos da empresa.
    public function _nome_unico($nome, $id_atual)
    {
        $existe = $this->db->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->where('name', $nome)
            ->where('id !=', (int) $id_atual)
            ->count_all_results('groups') > 0;
        if ($existe) {
            $this->form_validation->set_message('_nome_unico', 'Já existe um grupo com esse nome nesta empresa.');
            return false;
        }
        return true;
    }
}
