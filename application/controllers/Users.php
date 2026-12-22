<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Users extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        /* Load :: Common */
        $this->lang->load('admin/users');
        $this->load->helper('functions_helper');
        $this->load->library('form_validation');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_users'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_users'), 'users');
    }


	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "index"))
        {
            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            $this->data['message'] = $this->session->flashdata('message');

            $unidades = $this->ion_auth_model->unidades_visiveis_usuarios();
            $base = array('unidades' => array_keys($unidades));
            $this->data['unidades_filtro'] = $unidades;
            $this->data['grupos_filtro'] = $this->db->select('id, name')->where('empresa_id', (int) $this->session->userdata('empresa_id'))->order_by('name', 'asc')->get('groups')->result();
            $this->data['totais'] = array(
                'todos' => $this->ion_auth_model->usuarios_lista_total($base),
                'ativo' => $this->ion_auth_model->usuarios_lista_total(array_merge($base, array('status' => 'ativo'))),
                'inativo' => $this->ion_auth_model->usuarios_lista_total(array_merge($base, array('status' => 'inativo'))),
                'pendente' => $this->ion_auth_model->usuarios_lista_total(array_merge($base, array('status' => 'pendente'))),
            );
            $this->data['can_create'] = $this->ion_auth->has_permissao('users', 'create');
            // Admin: filtro "Sem unidade" para quem está na empresa (empresas_users) sem unidade dela e some da lista.
            if ($this->ion_auth->is_admin()) {
                $this->data['total_sem_unidade'] = $this->ion_auth_model->usuarios_lista_total(array('sem_unidade' => true));
            }

            /* Load Template */
            $this->template->admin_render('admin/users/index', $this->data);
        }
	}

	public function create($tipo = null)
	{
		/* tipos user 
		* 1 = aluno
		*/

		if (!$this->ion_auth->logged_in())
        {
        	redirect('auth/login', 'refresh');
        } else {
        	//if(($tipo == 1 && !$this->ion_auth->has_permissao("app_alunos", "create")) || ($tipo == null && !$this->ion_auth->has_permissao("users", "create"))) {
        	if(!$this->ion_auth->has_permissao("app_alunos", "create") && !$this->ion_auth->has_permissao("users", "create")) {
            	redirect('auth/login', 'refresh');
        	}
        	if(!$this->ion_auth->has_permissao("users", "create"))
        		$tipo = 1;
        }

        $prefs = $this->ion_auth->get_admin_preferences();
        if($tipo != null) {
        	if($tipo == 1) {
				if($prefs->grupo_aluno != "") {
					$this->data['tipo_user'] = 1;	
				} else {
					$this->data['tipo_user'] = 0;
				}
			} else {
				$this->data['tipo_user'] = 0;
			}
		} else {
			$this->data['tipo_user'] = 0;
		}

		if($this->ion_auth->has_permissao("users", "create")) {
			$this->data['has_users_create'] = true;
		} else {
			$this->data['has_users_create'] = false;
		}

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_users_create'), 'users/create');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['is_admin'] = $this->ion_auth->is_admin();
        $this->data['prefs'] = $prefs;

        /* Variables */
		$tables = $this->config->item('tables', 'ion_auth');

		/* Validate form input */
		//$this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email|is_unique['.$tables['users'].'.email]');
		$this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email');
		if($prefs->cadastro_user_completo == 1) {
			$this->form_validation->set_rules('first_name', 'lang:users_firstname', 'required');
			$this->form_validation->set_rules('last_name', 'lang:users_lastname', 'required');

			if ($this->input->post('password'))
			{
				$this->form_validation->set_rules('password', $this->lang->line('users_password'), 'required|min_length[' . $this->config->item('min_password_length', 'ion_auth') . ']|max_length[' . $this->config->item('max_password_length', 'ion_auth') . ']|matches[password_confirm]|is_password_strong');
				$this->form_validation->set_rules('password_confirm', $this->lang->line('users_password_confirm'), 'required');
			}
		}
		$this->form_validation->set_rules('unidades[]', 'lang:users_unidade', 'required');
		//if($this->input->post('cupom_vendedor'))
			//$this->form_validation->set_rules('email', 'lang:users_cupom_vendedor', 'is_unique[pessoas.cupom_vendedor]');
		
		$empresas_user_logado = $this->ion_auth->get_empresas_user($this->session->userdata('user_id'));
		$empresas_user_array = array();
		$dados_empresa = array();

		if($empresas_user_logado->num_rows() > 0) {
            foreach ($empresas_user_logado->result() as $emp) {
            	$empresas_user_array[] = $emp->empresa_id;
            }
        }

        foreach ($empresas_user_array as $emp_usr) {
        	$dados_empresa[$emp_usr]["desc"] = $this->ion_auth->get_empresa($emp_usr)->row()->nome;
        	$dados_empresa[$emp_usr]["unidades"] = $this->ion_auth->lista_unidades(array(
				'select'=>'unidades.*, empresas.nome as nome_empresa', 
				'join'=>array(
					array('empresas','unidades.empresa_id=empresas.id'), 
					array('user_unidade','user_unidade.unidade_id=unidades.id')
				), 
				'where'=>'unidades.empresa_id = "'.$emp_usr.'" AND user_unidade.user_id = '.$this->session->userdata('user_id'), 
				'order_by'=>array('unidades.unidade','asc')))->result_array();
        	$dados_empresa[$emp_usr]["setores"] = $this->ion_auth->lista_setores("empresa_id = ".$emp_usr)->result_array();
        	$this->ion_auth->where("empresa_id = ".$emp_usr);
        	$dados_empresa[$emp_usr]["grupos"] = $this->ion_auth->groups()->result_array();
        	$dados_empresa[$emp_usr]["grupo_aluno"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_aluno;
        	$dados_empresa[$emp_usr]["grupo_vendedor"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_vendedor;
        	$dados_empresa[$emp_usr]["grupo_admin"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_admin;
			$dados_empresa[$emp_usr]['currentEmps'] = (@$this->input->post('active')[$emp_usr] == 1)?1:0;
			$dados_empresa[$emp_usr]['currentGroups'] = $this->input->post('groups');
			$dados_empresa[$emp_usr]['currentSetores'] = array_filter((array) $this->input->post('setores'));
        	$dados_empresa[$emp_usr]['currentUnids'] = $this->input->post('unidades');

        	//aluno tipo = 1
        	if(@$this->data['tipo_user'] == 1) {
        		if($emp_usr == $this->session->userdata('empresa_id'))
    				$dados_empresa[$emp_usr]['currentEmps'] = 1;
        		if(!is_array($dados_empresa[$emp_usr]['currentGroups'])) {
        			$dados_empresa[$emp_usr]['currentGroups'] = array();
        		}
        		if(!in_array($prefs->grupo_aluno, $dados_empresa[$emp_usr]['currentGroups'])) {
        			$dados_empresa[$emp_usr]['currentGroups'][] = $prefs->grupo_aluno;
        		}
    		} else {
    			if(!is_array($dados_empresa[$emp_usr]['currentGroups'])) {
        			$dados_empresa[$emp_usr]['currentGroups'] = array();
        		}
    		}
        }

		if ($this->form_validation->run() == TRUE)
		{
			$email    = strtolower($this->input->post('email'));
			$additional_data = [];
			$password = '';
			// Atendente do "Suporte" nas mensagens (coluna do sql/2026-11-17_users_suporte_ativo.sql; sem ela, o ion_auth ignora).
			$additional_data['suporte_ativo'] = $this->input->post('suporte_ativo') === 'S' ? 'S' : 'N';

			if($prefs->cadastro_user_completo == 1) {
				$additional_data['first_name'] = $this->input->post('first_name');
				$additional_data['last_name'] = $this->input->post('last_name');
				if ($this->input->post('password'))
				{
					$password = $this->input->post('password');
				}
			}
		}

		if ($this->form_validation->run() == TRUE) {
        	$this->ion_auth->where("email", $email);
			$user_num_rows = $this->ion_auth->users()->num_rows();

			if($user_num_rows > 0) {
				// E-mail já cadastrado (em geral, em outra empresa): oferece vincular o usuário existente a esta empresa.
				$this->tratar_email_existente($email, $dados_empresa, $empresas_user_array);
			}

			$id = $user_num_rows > 0 ? FALSE : $this->ion_auth->register('', $password, $email, $additional_data, $this->input->post('active'), $this->input->post('groups'), array_filter((array) $this->input->post('setores')), $this->input->post('unidades'));
			if($id) {
   				$this->load->model('app_alunos_model');
   				$data_aluno = array(
   					'user_id' => $id,
   					'data_nascimento' => ($this->input->post('data_nascimento') != "") ? convertDateBRToEU($this->input->post('data_nascimento')) : "",
   					'telefone' => $this->input->post('telefone'),
   					'celular' => $this->input->post('celular'),
   					'cep' => $this->input->post('cep'),
   					'endereco' => $this->input->post('logradouro'),
   					'numero' => $this->input->post('numero'),
   					'bairro' => $this->input->post('bairro'),
   					'cidade' => $this->input->post('cidade'),
   					'uf' => $this->input->post('uf'),
   					'cpf' => $this->input->post('cpf'),
   					'rg' => $this->input->post('rg'),
					);
   				$this->app_alunos_model->create($data_aluno);

	            if(@$tipo == 1) {
	            	$this->session->set_flashdata('message', show_alert_success($this->app_alunos_model->messages()));
	            	redirect('app_alunos', 'refresh');
	        	}
	            $this->session->set_flashdata('message', show_alert_success($this->ion_auth->messages()));
				redirect('users', 'refresh');
			}
		}

		// Sem redirecionamento acima: exibe o formulário (primeiro acesso, erro de validação ou falha no cadastro).
		{
			if (!empty($this->data['aviso_email_existente']))
				$this->data['message'] = $this->data['aviso_email_existente'];
			elseif($_POST)
            	$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->ion_auth->errors() ? show_alert_error($this->ion_auth->errors()) : show_alert_error($this->session->flashdata('message'))));

			$this->data['empresa_selecionada'] = $this->session->userdata('empresa_id');
			$this->data['dados_empresa'] = $dados_empresa;
			$this->data['first_name'] = array(
				'name'  => 'first_name',
				'id'    => 'first_name',
				'type'  => 'text',
	            'class' => 'form-control',
				'value' => $this->form_validation->set_value('first_name')
			);
			$this->data['last_name'] = array(
				'name'  => 'last_name',
				'id'    => 'last_name',
				'type'  => 'text',
	            'class' => 'form-control',
				'value' => $this->form_validation->set_value('last_name')
			);
			$this->data['email'] = array(
				'name'  => 'email',
				'id'    => 'email',
				'type'  => 'email',
                'class' => 'form-control',
				'value' => $this->form_validation->set_value('email'),
			);
			$this->data['cpf'] = array(
				'name'  => 'cpf',
				'id'    => 'cpf',
				'type'  => 'text',
                'class' => 'form-control',
				'value' => $this->form_validation->set_value('cpf'),
			);
			$this->data['rg'] = array(
				'name'  => 'rg',
				'id'    => 'rg',
				'type'  => 'text',
                'class' => 'form-control',
				'value' => $this->form_validation->set_value('rg'),
			);
			//if(@$this->data['tipo_user'] == 1) {
				$this->data['data_nascimento'] = array(
					'name'  => 'data_nascimento',
					'id'    => 'data_nascimento',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('data_nascimento')
				);
				$this->data['telefone'] = array(
					'name'  => 'telefone',
					'id'    => 'telefone',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('telefone'),
				);
				$this->data['celular'] = array(
					'name'  => 'celular',
					'id'    => 'celular',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('celular'),
				);
				$this->data['cep'] = array(
					'name'  => 'cep',
					'id'    => 'cep',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('cep'),
				);
				$this->data['logradouro'] = array(
					'name'  => 'logradouro',
					'id'    => 'logradouro',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('logradouro'),
				);
				$this->data['numero'] = array(
					'name'  => 'numero',
					'id'    => 'numero',
					'type'  => 'text',
	                'class' => 'form-control',
	                'maxlength' => '10',
					'value' => $this->input->post('numero'),
				);
				$this->data['bairro'] = array(
					'name'  => 'bairro',
					'id'    => 'bairro',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('bairro'),
				);
				$this->data['cidade'] = array(
					'name'  => 'cidade',
					'id'    => 'cidade',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->input->post('cidade'),
				);
				$this->data['uf'] = array(
					'name'  => 'uf',
					'id'    => 'uf',
	                'class' => 'form-control',
	                'options' => array_merge(array(''=>'Selecione'), get_uf()),
					'selected' => $this->input->post('uf'),
				);
			//}

			$this->data['password'] = array(
				'name' => 'password',
				'id'   => 'password',
	            'class' => 'form-control',
				'type' => 'password'
			);
			$this->data['password_confirm'] = array(
				'name' => 'password_confirm',
				'id'   => 'password_confirm',
	            'class' => 'form-control',
				'type' => 'password'
			);
			$this->data['senha_atual'] = array(
				'name' => 'senha_atual',
				'id'   => 'senha_atual',
	            'class' => 'form-control',
				'type' => 'password'
			);

			/*$this->data['cupom_vendedor'] = array(
				'name'  => 'cupom_vendedor',
				'id'    => 'cupom_vendedor',
				'type'  => 'text',
                'class' => 'form-control',
				'value' => $this->input->post('cupom_vendedor'),
			);*/

            /* Load Template */
            $this->template->admin_render('admin/users/create', $this->data);
        }
	}


	public function delete($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "delete") OR ! $id OR $id == null)
        {
            redirect('auth/login', 'refresh');
        }
		if(!$this->ion_auth->can_delete_user($id)) {
			$this->session->set_flashdata('message', show_alert_error("Usuário não está permitido ser deletado."));
			redirect('users', 'refresh');
		}
        if($this->ion_auth->delete_user($id)) {
        	$this->ion_auth->create_auditoria(array("user_id" => $this->session->userdata('user_id'), "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "delete", "obs" => "Usuário ".$id." deletado."));
        	$this->session->set_flashdata('message', show_alert_success("Usuário deletado com sucesso."));
        }
        redirect('users', 'refresh');
	}


	public function edit($id)
	{
        $id = (int) $id;

		/* tipos user 
		* 1 = aluno
		*/
		/*if($this->ion_auth->is_aluno($id))
			$this->data['tipo_user'] = 1;
		else
			$this->data['tipo_user'] = 0;
		*/

		//if($this->ion_auth->is_vendedor($id))
		//	$this->data['is_vendedor'] = 1;
		//else
		//	$this->data['is_vendedor'] = 0;
		

        if (!$this->ion_auth->logged_in() OR ! $this->ion_auth->user()->row()->id == $id)
        {
        	redirect('auth/login', 'refresh');
        } else {
        	//if(($this->data['tipo_user'] == 1 && !$this->ion_auth->has_permissao("app_alunos", "edit")) || ($this->data['tipo_user'] == 0 && !$this->ion_auth->has_permissao("users", "edit"))) {
        	if(!$this->ion_auth->has_permissao("app_alunos", "edit") && !$this->ion_auth->has_permissao("users", "edit")) {
            	redirect('auth/login', 'refresh');
        	}
        }

        if($this->ion_auth->is_admin($id)) {
        	if(!$this->ion_auth->is_admin($this->session->userdata('user_id'))) {
        		$this->session->set_flashdata('message', show_alert_error("Para editar um usuário do grupo admin é preciso que você também esteja no grupo."));
        		redirect('auth/login', 'refresh');
        	}
        }

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_users_edit'), 'users/edit');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['is_admin'] = $this->ion_auth->is_admin();

		/* Validate form input */
		$this->form_validation->set_rules('first_name', 'lang:users_firstname', 'required');
		$this->form_validation->set_rules('last_name', 'lang:users_lastname', 'required');
		$this->form_validation->set_rules('unidades[]', 'lang:users_unidade', 'required');

		$pessoa = $this->ion_auth->get_pessoa($id)->row();
		//if(@$pessoa->cupom_vendedor != $this->input->post('cupom_vendedor') && $this->input->post('cupom_vendedor') != "")
			//$this->form_validation->set_rules('cupom_vendedor', 'lang:users_cupom_vendedor', 'is_unique[pessoas.cupom_vendedor]');

		$user = $this->ion_auth->user($id)->row();
		
		if($user->active == '0') {
    		if ( ! $this->ion_auth->has_permissao("users", "index"))
			{
				$this->session->set_flashdata('message', show_alert_error("Usuário não pode ser acessado."));
				redirect('users/index_ativos', 'refresh');
			}
    	}
		
		if($user->email != $this->input->post('email'))
			$this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email|is_unique[users.email]');
		else
			$this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email');

		
		//lista de todas unidades de todas empresas que o usuário da edição tem acesso filtrada pelas empresas que o usuário logado pode acessar
		$empresas_user_logado = $this->ion_auth->get_empresas_user($this->session->userdata('user_id'));
		$empresas_user_array = array();
		$dados_empresa = array();

		if($empresas_user_logado->num_rows() > 0) {
            foreach ($empresas_user_logado->result() as $emp) {
            	$empresas_user_array[] = $emp->empresa_id;
            }
        }

        /* Data */
		$this->load->model('app_alunos_model');
		$pessoa = $this->app_alunos_model->get_pessoa($user->user_id)->row();


		if($this->ion_auth->has_permissao("users", "edit")) {
			$this->data['has_users_edit'] = true;
		} else {
			$this->data['has_users_edit'] = false;
		}

		// Campo "Usuário ativo" (users.active): mesma regra do selo da listagem (ativar: users/activate ou admin,
		// desenvolvedor e suporte; desativar: users/deactivate ou esses grupos), nunca na própria conta.
		$propria_conta = (int) $id === (int) $this->session->userdata('user_id');
		$pode_ativar_edicao = !$propria_conta && $this->pode_ativar_pela_lista();
		$pode_desativar_edicao = !$propria_conta && ($this->pode_ativar_usuario() || $this->ion_auth->has_permissao('users', 'deactivate'));
		$pode_ativar_usuario = $pode_ativar_edicao || $pode_desativar_edicao;
		$this->data['pode_ativar_usuario'] = $pode_ativar_usuario;

		if (isset($_POST) && ! empty($_POST))
		{
            if ($this->_valid_csrf_nonce() === FALSE OR $id != $this->input->post('id'))
			{
				show_error($this->lang->line('error_csrf'));
			}

            if ($this->input->post('password'))
			{
				$this->form_validation->set_rules('password', $this->lang->line('users_password'), 'required|min_length[' . $this->config->item('min_password_length', 'ion_auth') . ']|max_length[' . $this->config->item('max_password_length', 'ion_auth') . ']|matches[password_confirm]|is_password_strong');
				$this->form_validation->set_rules('password_confirm', $this->lang->line('users_password_confirm'), 'required');
			}

			if ($this->form_validation->run() == TRUE)
			{
				if($this->ion_auth->check_login($this->session->userdata('email'), $this->input->post('senha_atual')) == false) {
					$this->data['message'] = show_alert_error("Senha atual do seu usuário incorreta.");
				}

				elseif($this->ion_auth->check_login($user->email, $this->input->post('password'))) {
                    $this->data['message'] = show_alert_error("A nova senha deverá ser diferente da antiga.");
                }

				// Sem empresa o usuário não consegue entrar: exige ao menos uma (marcada aqui ou de outra empresa que o logado não vê).
				elseif (!$this->ficara_com_empresa($id, $empresas_user_array)) {
					$this->data['message'] = show_alert_error("Vincule o usuário a pelo menos uma empresa. Sem empresa vinculada ele não consegue entrar no sistema.");
				}

                else {
					$data = array(
						'first_name' => $this->input->post('first_name'),
						'last_name'  => $this->input->post('last_name'),
						'email'  => $this->input->post('email'),
						// Atendente do "Suporte" nas mensagens (o ion_auth ignora se a coluna ainda não existir).
						'suporte_ativo' => $this->input->post('suporte_ativo') === 'S' ? 'S' : 'N'
					);

					if ($this->input->post('password'))
					{
						$data['password'] = $this->input->post('password');
						$data['password_updated'] = date('Y-m-d H:i:s');
					}

					$grupos_registrados = array();
					foreach ($empresas_user_array as $emp_usr) {
						$grupos_registrados_model = $this->ion_auth->get_users_groups($id, $emp_usr);
				    	foreach ($grupos_registrados_model->result() as $value) {
				    		$grupos_registrados[] = $value->id;
				    	}
				    }

					$this->ion_auth->update_user_info($empresas_user_array, $this->input->post('active'), $this->input->post('groups'), $this->input->post('unidades'), $this->input->post('setores'), $id);

					if($this->ion_auth->update($user->id, $data))
					{
						$msg_edicao_usuario = "Usuário ".$id." alterado.";
				    	if ($this->input->post('password'))
				    		$msg_edicao_usuario .= " Senha do usuário ".$id." alterada.";

				    	// Ativação manual: activate() limpa o código do e-mail de ativação; deactivate() gera outro.
				    	$usuario_ativo = $this->input->post('usuario_ativo');
				    	if ($pode_ativar_usuario && ($usuario_ativo === '0' || $usuario_ativo === '1') && (int) $usuario_ativo !== (int) $user->active) {
				    		if ($usuario_ativo === '1') {
				    			if ($pode_ativar_edicao) {
				    				$this->ion_auth->activate($user->id);
				    				$msg_edicao_usuario .= " Usuário ".$id." ativado manualmente.";
				    			}
				    		} elseif ($pode_desativar_edicao) {
				    			$this->ion_auth->deactivate($user->id);
				    			$msg_edicao_usuario .= " Usuário ".$id." desativado.";
				    		}
				    	}

				    	$novos_grupos = ' Novos grupos: '.implode(', ', (array) $this->input->post('groups'));
				    	$antigos_grupos = ' Antigos grupos: '.implode(', ', $grupos_registrados);

				    	$this->ion_auth->create_auditoria(array("user_id" => $this->session->userdata('user_id'), "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "edit", "obs" => $msg_edicao_usuario.$novos_grupos.$antigos_grupos));

						$data = array();
						if($this->input->post('data_nascimento')) { $data["data_nascimento"] = convertDateBRToEU($this->input->post('data_nascimento')); }
						if($this->input->post('telefone')) { $data["telefone"] = $this->input->post('telefone'); }
						if($this->input->post('celular')) { $data["celular"] = $this->input->post('celular'); }
						if($this->input->post('cep')) { $data["cep"] = $this->input->post('cep'); }
						if($this->input->post('logradouro')) { $data["endereco"] = $this->input->post('logradouro'); }
						if($this->input->post('numero')) { $data["numero"] = $this->input->post('numero'); }
						if($this->input->post('bairro')) { $data["bairro"] = $this->input->post('bairro'); }
						if($this->input->post('cidade')) { $data["cidade"] = $this->input->post('cidade'); }
						if($this->input->post('uf')) { $data["uf"] = $this->input->post('uf'); }
						if($this->input->post('cpf')) { $data["cpf"] = $this->input->post('cpf'); }
						if($this->input->post('rg')) { $data["rg"] = $this->input->post('rg'); }
						//if($this->input->post('cupom_vendedor')) { $data["cupom_vendedor"] = $this->input->post('cupom_vendedor'); }
						// exit("<pre>".print_r($data,true)."</pre>");
						if(!empty($data))
							$this->ion_auth->update_pessoas($user->id, $data);

						$this->session->set_flashdata('message', show_alert_success($this->ion_auth->messages()));
						
						if ( ! $this->ion_auth->has_permissao("users", "index"))
						{
							$this->session->set_flashdata('message', show_alert_error("Usuário não pode ser acessado."));
							redirect('users/index_ativos', 'refresh');
						}

						redirect('users', 'refresh');
					}
					else
					{
						$this->session->set_flashdata('message', show_alert_error($this->ion_auth->errors()));

						redirect('auth', 'refresh');
					}
				}
			} else {
				$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->ion_auth->errors() ? show_alert_error($this->ion_auth->errors()) : show_alert_error($this->session->flashdata('message'))));
			}
		}

        //empresas usuário edição
        $empresas_registradas_model = $this->ion_auth->get_empresas_user($id);
    	$empresas_registradas = [];
    	foreach ($empresas_registradas_model->result() as $value) {
    		$empresas_registradas[$value->empresa_id]['currentEmps'] = 1;
    	}

        foreach ($empresas_user_array as $emp_usr) {
        	$dados_empresa[$emp_usr]["desc"] = $this->ion_auth->get_empresa($emp_usr)->row()->nome;
        	$dados_empresa[$emp_usr]["unidades"] = $this->ion_auth->lista_unidades(array(
				'select'=>'unidades.*, empresas.nome as nome_empresa', 
				'join'=>array(
					array('empresas','unidades.empresa_id=empresas.id'), 
					array('user_unidade','user_unidade.unidade_id=unidades.id')
				), 
				'where'=>'unidades.empresa_id = "'.$emp_usr.'" AND user_unidade.user_id = '.$this->session->userdata('user_id'), 
				'order_by'=>array('unidades.unidade','asc')))->result_array();
        	$dados_empresa[$emp_usr]["setores"] = $this->ion_auth->lista_setores("empresa_id = ".$emp_usr)->result_array();
        	$this->ion_auth->where("empresa_id = ".$emp_usr);
        	$dados_empresa[$emp_usr]["grupos"] = $this->ion_auth->groups()->result_array();
        	$dados_empresa[$emp_usr]["grupo_aluno"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_aluno;
        	$dados_empresa[$emp_usr]["grupo_vendedor"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_vendedor;
        	$dados_empresa[$emp_usr]["grupo_admin"] = $this->ion_auth->get_admin_preferences($emp_usr)->grupo_admin;

        	//empresas 
			$dados_empresa[$emp_usr]['currentEmps'] = ($this->input->post('active'))?((@$this->input->post('active')[$emp_usr] == 1)?1:0):((@$empresas_registradas[$emp_usr]['currentEmps'] == 1)?1:0);

			//grupos
			//grupos usuário edição
	    	$grupos_registrados_model = $this->ion_auth->get_users_groups($id, $emp_usr);
	    	$grupos_registrados = [];
	    	foreach ($grupos_registrados_model->result() as $value) {
	    		$grupos_registrados[] = $value->id;
	    	}
			$dados_empresa[$emp_usr]['currentGroups'] = ($this->input->post('groups'))?$this->input->post('groups'):$grupos_registrados;

			//setores
			//setores usuário edição
	    	$setores_registrados_model = $this->ion_auth->get_users_setores($id, $emp_usr);
	    	$setores_registrados = [];
	    	foreach ($setores_registrados_model->result() as $value) {
	    		$setores_registrados[] = $value->id;
	    	}
			if($this->input->post('setores') != null){
				$dados_empresa[$emp_usr]['currentSetores'] = (@array_filter($this->input->post('setores')))?array_filter($this->input->post('setores')):$setores_registrados;	
			}else{
				$dados_empresa[$emp_usr]['currentSetores'] = $setores_registrados;
			}
			

			//unids
			//unids usuário edição
	    	$unids_registradas_model = $this->ion_auth->get_users_unid($id);
	    	$unids_registradas = [];
	    	foreach ($unids_registradas_model->result() as $value) {
	    		$unids_registradas[] = $value->unidade_id;
	    	}
        	$dados_empresa[$emp_usr]['currentUnids'] = ($this->input->post('unidades'))?$this->input->post('unidades'):$unids_registradas;
        }

		$this->data['empresa_selecionada'] = $this->session->userdata('empresa_id');
		$this->data['dados_empresa'] = $dados_empresa;

		// display the edit user form
		$this->data['csrf'] = $this->_get_csrf_nonce();

		// pass the user to the view
		$this->data['user']          = $user;

		$this->data['first_name'] = array(
			'name'  => 'first_name',
			'id'    => 'first_name',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('first_name', $user->first_name)
		);
		$this->data['last_name'] = array(
			'name'  => 'last_name',
			'id'    => 'last_name',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('last_name', $user->last_name)
		);
		$this->data['email'] = array(
			'name'  => 'email',
			'id'    => 'email',
			'type'  => 'email',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('email', $user->email),
		);
		$this->data['cpf'] = array(
			'name'  => 'cpf',
			'id'    => 'cpf',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('cpf')) ? $this->input->post('cpf') : @$pessoa->cpf,
		);
		$this->data['rg'] = array(
			'name'  => 'rg',
			'id'    => 'rg',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('rg')) ? $this->input->post('rg') : @$pessoa->rg,
		);
		$this->data['password'] = array(
			'name' => 'password',
			'id'   => 'password',
            'class' => 'form-control',
			'type' => 'password'
		);
		$this->data['password_confirm'] = array(
			'name' => 'password_confirm',
			'id'   => 'password_confirm',
            'class' => 'form-control',
			'type' => 'password'
		);
		$this->data['senha_atual'] = array(
			'name' => 'senha_atual',
			'id'   => 'senha_atual',
            'class' => 'form-control',
			'type' => 'password'
		);

		$this->data['data_nascimento'] = array(
			'name'  => 'data_nascimento',
			'id'    => 'data_nascimento',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('data_nascimento')) ? $this->input->post('data_nascimento') : @convertDateEUToBR($pessoa->data_nascimento)
		);
		$this->data['telefone'] = array(
			'name'  => 'telefone',
			'id'    => 'telefone',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('telefone')) ? $this->input->post('telefone') : @$pessoa->telefone
		);
		$this->data['celular'] = array(
			'name'  => 'celular',
			'id'    => 'celular',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('celular')) ? $this->input->post('celular') : @$pessoa->celular
		);
		$this->data['cep'] = array(
			'name'  => 'cep',
			'id'    => 'cep',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('cep')) ? $this->input->post('cep') : @$pessoa->cep
		);
		$this->data['logradouro'] = array(
			'name'  => 'logradouro',
			'id'    => 'logradouro',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('logradouro')) ? $this->input->post('logradouro') : @$pessoa->endereco
		);
		$this->data['numero'] = array(
			'name'  => 'numero',
			'id'    => 'numero',
			'type'  => 'text',
            'class' => 'form-control',
            'maxlength' => '10',
			'value' => ($this->input->post('numero')) ? $this->input->post('numero') : @$pessoa->numero
		);
		$this->data['bairro'] = array(
			'name'  => 'bairro',
			'id'    => 'bairro',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('bairro')) ? $this->input->post('bairro') : @$pessoa->bairro
		);
		$this->data['cidade'] = array(
			'name'  => 'cidade',
			'id'    => 'cidade',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('cidade')) ? $this->input->post('cidade') : @$pessoa->cidade
		);
		$this->data['uf'] = array(
			'name'  => 'uf',
			'id'    => 'uf',
            'class' => 'form-control',
            'options' => array_merge(array(''=>'Selecione'), get_uf()),
			'selected' => ($this->input->post('uf')) ? $this->input->post('uf') : @$pessoa->uf
		);
		/*$this->data['cupom_vendedor'] = array(
			'name'  => 'cupom_vendedor',
			'id'    => 'cupom_vendedor',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => ($this->input->post('cupom_vendedor')) ? $this->input->post('cupom_vendedor') : @$pessoa->cupom_vendedor
		);*/
		/*$setor_options = array(""=>"Selecione");
		foreach ($setores as $setor) {
			$setor_options[$setor['id']] = $setor['descricao'];
		}
		$this->data['setor'] = array(
			'name'  => 'setor',
			'id'    => 'setor',
            'class' => 'form-control',
            'options' => $setor_options,
			'selected' => $this->form_validation->set_value('setor', $user->setor_id),
		);*/

        /* Load Template */
		$this->template->admin_render('admin/users/edit', $this->data);
	}


	function activate($id, $code = FALSE)
	{
        $id = (int) $id;
		$activation = FALSE;

		if ($code !== FALSE)
		{
            $activation = $this->ion_auth->activate($id, $code);
		}
		else
		{
			// Ativação manual (sem o e-mail): só quem pode ativar, nunca a própria conta e só usuário da empresa atual.
			if (!$this->pode_ativar_pela_lista())
			{
				$this->session->set_flashdata('message', show_alert_error('Você não tem permissão para ativar usuários.'));
				redirect($this->ion_auth->logged_in() ? 'users' : 'auth/login', 'refresh');
			}
			$user = $this->ion_auth->user($id)->row();
			if (!$user || $id === (int) $this->session->userdata('user_id') || !$this->usuario_da_empresa($id))
			{
				$this->session->set_flashdata('message', show_alert_error('Usuário não encontrado.'));
				redirect('users', 'refresh');
			}
			if ((int) $user->active === 1)
			{
				$this->session->set_flashdata('message', show_alert_success('Este usuário já está ativo.'));
				redirect('users', 'refresh');
			}
			$sem_senha = $user->last_login == '' && $user->activation_code != '';
			$activation = $this->ion_auth->activate($id);
			if ($activation)
			{
				$this->ion_auth->create_auditoria(array("user_id" => $this->session->userdata('user_id'), "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "activate", "obs" => "Usuário ".$id." ativado manualmente, sem o e-mail de ativação."));
				$aviso = 'Usuário ativado.';
				if ($sem_senha)
				{
					$aviso .= ' Ele ainda não concluiu o cadastro pelo e-mail: para entrar, deve usar "Esqueci minha senha" na tela de login e definir a senha.';
				}
				$this->session->set_flashdata('message', show_alert_success($aviso));
				redirect('users', 'refresh');
			}
		}

		if ($activation)
		{
            $this->session->set_flashdata('message', $this->ion_auth->messages());
			redirect('users', 'refresh');
		}
		else
		{
			$this->session->set_flashdata('message', $this->ion_auth->errors());
			redirect('auth/forgot_password', 'refresh');
		}
	}


	public function deactivate($id = NULL)
	{
		if ( !$this->ion_auth->logged_in() OR !$this->ion_auth->has_permissao("users", "deactivate"))
		{
            redirect('users', 'refresh');
		}

        $this->breadcrumbs->unshift(2, lang('menu_users_deactivate'), 'admin/users/deactivate');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$this->form_validation->set_rules('confirm', 'lang:deactivate_validation_confirm_label', 'required');
		$this->form_validation->set_rules('id', 'lang:deactivate_validation_user_id_label', 'required|alpha_numeric');

		$id = (int) $id;

		if ($this->form_validation->run() === FALSE)
		{
			$user = $this->ion_auth->user($id)->row();

            $this->data['csrf']       = $this->_get_csrf_nonce();
            $this->data['id']         = (int) $user->id;
            $this->data['firstname']  = ! empty($user->first_name) ? htmlspecialchars($user->first_name, ENT_QUOTES, 'UTF-8') : NULL;
            $this->data['lastname']   = ! empty($user->last_name) ? ' '.htmlspecialchars($user->last_name, ENT_QUOTES, 'UTF-8') : NULL;

            $this->template->admin_render('admin/users/deactivate', $this->data);
		}
		else
		{
            if ($this->input->post('confirm') == 'yes')
			{
                if ($this->_valid_csrf_nonce() === FALSE OR $id != $this->input->post('id'))
				{
                    show_error($this->lang->line('error_csrf'));
				}

                if ($this->ion_auth->logged_in() && $this->ion_auth->has_permissao("users", "deactivate"))
				{
					$this->ion_auth->deactivate($id);
					$this->ion_auth->create_auditoria(array("user_id" => $this->session->userdata('user_id'), "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "deactivate", "obs" => "Usuário ".$id." desativado."));
				}
			}

			redirect('users', 'refresh');
		}
	}
	
	public function profile($id = null)
	{
		if ( ! $this->ion_auth->logged_in())
		{
			redirect('auth', 'refresh');
		}

		$id = (int) $id;
		$logado_id = (int) $this->session->userdata('user_id');

		// O próprio perfil (link "Perfil" do cabeçalho, troca de senha e foto) abre sempre; o de outros exige users/profile.
		if ($id !== $logado_id && ! $this->ion_auth->has_permissao("users", "profile"))
		{
			$this->session->set_flashdata('message', show_alert_error("Você não tem permissão para ver o perfil de outros usuários."));
			redirect('/', 'refresh');
		}
		$url_perfil = 'users/profile/' . $id;

		$this->data['message'] = $this->session->flashdata('message');

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_users_profile'), $url_perfil);
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->load->model('app_alunos_model');
        $this->load->model('dashboard_model');
        $this->load->library('foto_usuario');

        $user = $id > 0 ? $this->ion_auth->user($id)->row() : null;
        if (!$user) {
        	$this->session->set_flashdata('message', show_alert_error("Usuário não encontrado."));
        	redirect($this->ion_auth->has_permissao("users", "index") ? 'users' : '/', 'refresh');
        }

		$can_edit = $this->ion_auth->has_permissao("users", "edit");
		$is_self = $id === $logado_id;
		// Foto e senha: o próprio usuário ou quem pode editar usuários. Os demais dados são só leitura.
		$pode_alterar = $is_self || $can_edit;
		$this->data['can_edit'] = $can_edit;
		$this->data['is_self'] = $is_self;
		$this->data['pode_alterar'] = $pode_alterar;
		// Tentativas de acesso com senha errada: só admin, Supervisor e Desenvolvedor veem e limpam
		$this->load->library('tentativas_acesso');
		$pode_limpar_tentativas = $this->tentativas_acesso->pode_limpar($logado_id, $this->session->userdata('empresa_id'), $id);
		$this->data['pode_limpar_tentativas'] = $pode_limpar_tentativas;

        $this->data['user_info'] = $user;
        $this->data['user_info']->groups = $this->ion_auth->get_users_groups($id)->result();
        $this->data['user_info']->empresas_unidades = $this->ion_auth->get_empresas_unidades_user($id)->result();
    	$this->data['user_info']->pessoa = $this->ion_auth_model->get_pessoa($id)->row();

		if ($user->active == '0' && !$this->ion_auth->has_permissao("users", "index")) {
			$this->session->set_flashdata('message', show_alert_error("Usuário não pode ser acessado."));
			redirect('users/index_ativos', 'refresh');
    	}

        // Outros perfis só abrem para quem compartilha ao menos uma unidade com o usuário.
        if (!$is_self) {
	        $unidades_logado = array();
	        foreach ($this->ion_auth->get_empresas_unidades_user($logado_id)->result() as $value) {
	        	$unidades_logado[] = (int) $value->id;
	        }
	        $compartilha_unidade = false;
	        foreach ($this->data['user_info']->empresas_unidades as $value) {
	        	if (in_array((int) $value->id, $unidades_logado, true)) {
	        		$compartilha_unidade = true;
	        		break;
	        	}
	        }
	        if (!$compartilha_unidade) {
	        	$this->session->set_flashdata('message', show_alert_error("Você não tem acesso a este perfil."));
	        	redirect('/', 'refresh');
	        }
        }

        if ($this->input->method() === 'post') {
        	$acao = (string) $this->input->post('acao');
        	$auditar = function ($obs) use ($logado_id) {
        		$this->ion_auth->create_auditoria(array("user_id" => $logado_id, "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "profile", "obs" => $obs));
        	};

        	if ($acao === 'tentativas_acesso') {
        		if (!$pode_limpar_tentativas) {
        			$this->session->set_flashdata('message', show_alert_error("Somente admin, Supervisor ou Desenvolvedor pode limpar as tentativas de acesso."));
        			redirect($url_perfil, 'refresh');
        		}
	        	$this->tentativas_acesso->limpar($user->email);
	        	$auditar("Removida(s) tentativa(s) de acesso(s) do usuário #" . $id . " - " . $user->email);
	        	$this->session->set_flashdata('message', show_alert_success("Tentativa(s) de acesso removida(s)."));
				redirect($url_perfil, 'refresh');
	        }

        	if (!$pode_alterar) {
	        	$this->session->set_flashdata('message', show_alert_error("Seu usuário não pode alterar outros perfis."));
				redirect($url_perfil, 'refresh');
	        }

	        if ($acao === 'foto') {
	        	$foto_anterior = !empty($user->foto) ? $user->foto : '';
	        	$nova_foto = $this->foto_usuario->salvar(isset($_FILES['foto']) ? $_FILES['foto'] : null, $id);
	        	if ($nova_foto === false) {
	        		$this->session->set_flashdata('message', show_alert_error($this->foto_usuario->erro()));
	        	} elseif (!$this->db->update('users', array('foto' => $nova_foto), array('id' => $id))) {
	        		$this->foto_usuario->remover($nova_foto);
	        		$this->session->set_flashdata('message', show_alert_error("Não foi possível salvar a foto. Verifique se o script sql/2026-11-12_users_foto.sql foi aplicado no banco."));
	        	} else {
	        		if ($foto_anterior !== '' && $foto_anterior !== $nova_foto) {
	        			$this->foto_usuario->remover($foto_anterior);
	        		}
	        		$auditar("Foto do usuário #" . $id . " alterada.");
	        		$this->session->set_flashdata('message', show_alert_success("Foto atualizada."));
	        	}
	        	redirect($url_perfil, 'refresh');
	        }

	        if ($acao === 'remover_foto') {
	        	if (!empty($user->foto) && $this->db->update('users', array('foto' => null), array('id' => $id))) {
	        		$this->foto_usuario->remover($user->foto);
	        		$auditar("Foto do usuário #" . $id . " removida.");
	        		$this->session->set_flashdata('message', show_alert_success("Foto removida."));
	        	}
	        	redirect($url_perfil, 'refresh');
	        }

	        if ($acao === 'senha') {
	        	$this->form_validation->set_rules('password', 'Nova senha', 'required|min_length[' . $this->config->item('min_password_length', 'ion_auth') . ']|max_length[' . $this->config->item('max_password_length', 'ion_auth') . ']|matches[password_confirm]|is_password_strong');
				$this->form_validation->set_rules('password_confirm', 'Confirmar nova senha', 'required');
				$this->form_validation->set_rules('senha_atual', 'Sua senha atual', 'required');

				if ($this->form_validation->run() == TRUE) {
					// A senha atual confirma quem está alterando: o próprio usuário ou quem edita o perfil de outro.
					$email_logado = $this->ion_auth->user($logado_id)->row()->email;
					if (!$this->ion_auth->check_login($email_logado, $this->input->post('senha_atual'))) {
						$this->data['message'] = show_alert_error("Sua senha atual está incorreta.");
					} elseif ($this->ion_auth->check_login($user->email, $this->input->post('password'))) {
						$this->data['message'] = show_alert_error("A nova senha deve ser diferente da senha atual do usuário.");
					} elseif ($this->ion_auth->update($id, array('password' => $this->input->post('password'), 'password_updated' => date('Y-m-d H:i:s')))) {
						$auditar("Senha do usuário #" . $id . " alterada pelo perfil.");
						$this->session->set_flashdata('message', show_alert_success("Senha alterada com sucesso."));
						redirect($url_perfil, 'refresh');
					} else {
						$this->data['message'] = show_alert_error($this->ion_auth->errors() ? $this->ion_auth->errors() : "Não foi possível alterar a senha.");
					}
				} else {
					$this->data['message'] = show_alert_error(validation_errors());
				}
				$this->data['abrir_senha'] = true;
	        }
        }

        // Expiração da senha (a política é trocar a cada 90 dias; o login avisa a partir de 80).
        $this->data['senha_dias_restantes'] = null;
        if (!empty($user->password_updated) && strtotime($user->password_updated)) {
        	$dias_desde = (int) floor((time() - strtotime($user->password_updated)) / 86400);
        	$this->data['senha_dias_restantes'] = 90 - $dias_desde;
        }

        $this->data['foto_url'] = !empty($user->foto) ? $this->foto_usuario->url($user->foto) : null;
        $this->data['foto_original_url'] = !empty($user->foto) ? $this->foto_usuario->url($user->foto, false) : null;
        $this->data['foto_limite_envio'] = ini_get('upload_max_filesize');

        if($this->ion_auth->is_aluno($id)) {
        	$this->data['user_info']->is_aluno = true;
        	$this->data['user_info']->turmas = $this->app_alunos_model->get_turmas($id)->result();
        	$ddate = date('Y-m-d');
            $date = new DateTime($ddate);
            $week = $date->format("W");
            $year = $date->format("Y");

            $retorno = array();
            $k = 0;
            $j = 1;
            for($i = 0; $i < 7; $i++) {
                if(($week-$j) == 0) {
                    $year--;
                    $ddate = $year.'-12-31';
                    $date = new DateTime($ddate);
                    $week = $date->format("W");
                    $j = 0;
                }
                $week_show = ($week-$j);
                $between_dates = $this->dashboard_model->get_start_and_end_date(($week-($j-1)), $year);
                $count_resps = $this->dashboard_model->get_count_resps($between_dates, $id);
                $retorno[$k]['y'] = $year.' W'.$week_show;
                $retorno[$k]['qtd'] = $count_resps;
                $k++;
                $j++;
            }
            $this->data['user_info']->grafico = json_encode($retorno);
            $this->data['user_info']->app_respostas = $this->dashboard_model->get_respostas_lista($id)->result();
        }

        if($this->ion_auth->is_aluno_ead($id)) {
        	$this->data['user_info']->is_aluno_ead = true;
        	$this->data['user_info']->contratos = $this->ion_auth_model->get_contratos_ead($id)->result();
        	$k = 0;
            $array_porcentagem_meta = array();
        	foreach ($this->data['user_info']->contratos as $k => $contrato)
            {            	
                if($this->data['user_info']->contratos[$k]->has_pesquisa = $this->ion_auth_model->has_pesquisa($contrato->id)) {
                    $this->data['user_info']->contratos[$k]->pesquisa_perfil = $this->ion_auth_model->get_pesquisa($contrato->id);
                    $array_porcentagem_meta[$contrato->id][] = array("y" => $this->data['user_info']->contratos[$k]->pesquisa_perfil->created_at, "item_".$contrato->id =>$this->data['user_info']->contratos[$k]->pesquisa_perfil->meta_porcentagem);
                }

                $this->data['user_info']->contratos[$k]->is_recorrencia = $this->ion_auth_model->is_recorrencia($contrato->id, $id);

                $tutorias = $this->ion_auth_model->get_tutoria_ead($contrato->id);
	            if($tutorias->num_rows() > 0) {
	            	foreach ($tutorias->result() as $tutoria) {
	            		$array_porcentagem_meta[$contrato->id][] = array("y" => $tutoria->data_hora_fim, "item_".$contrato->id =>$tutoria->meta_porcentagem);
	            	}
	            }
                $k++;
            }          

			foreach ($array_porcentagem_meta as $k => $row)
			{
				$aux = array();
				foreach ($row as $key => $value) {
			    	$aux[$key] = $value['y'];
				}
				array_multisort($aux, SORT_ASC, $row);

				$array_porcentagem_meta[$k] = $row;
			}

			foreach ($array_porcentagem_meta as $k => $row) {
				foreach ($row as $key => $value) {
			    	$array_porcentagem_meta[$k][$key]["y"] = date("d/m/Y", strtotime($value["y"]));
				}
			}

            $this->data['user_info']->porcentagem_meta = $array_porcentagem_meta; 
            $this->data['user_info']->timeline = $this->ion_auth_model->get_timeline_profile($id); 
            // exit("<pre>".print_r($this->data['user_info']->porcentagem_meta, true)."<pre>");
        }

        if($this->ion_auth->is_tutor_ead($id)) {
        	$this->data['user_info']->is_tutor_ead = true;

            $nivel_alunos = $this->dashboard_model->get_nivel_alunos($id);

            $na_array = array(
                "higher" => 0,
                "higher_medium" => 0,
                "medium" => 0,
                "emerging" => 0,
                "total" => 0
            );
            if($nivel_alunos->num_rows() > 0) {
                $last_na = "";
                foreach ($nivel_alunos->result() as $na) {
                    if($last_na != $na->orc_id) {
                        $na_array[$na->desempenho_geral] = $na_array[$na->desempenho_geral] + 1;
                        $na_array["total"] = $na_array["total"] + 1;
                    }
                    $last_na = $na->orc_id;
                }
            }

            $na_json = array(
                array(
                    "value" => $na_array['higher'],
                    "color" => '#00a65a',
                    "highlight" => '#00a65a',
                    "label" => 'Higher'
                ),
                array(
                    "value" => $na_array['higher_medium'],
                    "color" => '#f3d312',
                    "highlight" => '#f3d312',
                    "label" => 'Higher Medium'
                ),
                array(
                    "value" => $na_array['medium'],
                    "color" => '#ff851b',
                    "highlight" => '#ff851b',
                    "label" => 'Medium'
                ),
                array(
                    "value" => $na_array['emerging'],
                    "color" => '#dd4b39',
                    "highlight" => '#dd4b39',
                    "label" => 'Emerging'
                )
            );

            $this->data['user_info']->nivel_alunos = json_encode($na_json);

            $alunos_meta_atingida = $this->dashboard_model->get_alunos_meta_atigida($id)->result();

            foreach ($alunos_meta_atingida as $_key => $met) {
                if($met->desempenho_geral == "higher")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#00a65a"><label style="display:none;">higher</label></i>';
                if($met->desempenho_geral == "higher_medium")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#f3d312"><label style="display:none;">higher_medium</label></i>';
                if($met->desempenho_geral == "medium")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#ff851b"><label style="display:none;">medium</label></i>';
                if($met->desempenho_geral == "emerging")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#dd4b39"><label style="display:none;">emerging</label></i>';
                $alunos_meta_atingida[$_key]->desempenho_geral = $desempenho_geral;
            }
            $this->data['user_info']->alunos_meta_atingida = $alunos_meta_atingida;

            $tutorias_realizadas = $this->dashboard_model->get_tutorias_realizadas($id)->result();

            foreach ($tutorias_realizadas as $_key => $tut) {
                if($tut->desempenho_geral == "higher")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#00a65a"><label style="display:none;">higher</label></i>';
                if($tut->desempenho_geral == "higher_medium")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#f3d312"><label style="display:none;">higher_medium</label></i>';
                if($tut->desempenho_geral == "medium")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#ff851b"><label style="display:none;">medium</label></i>';
                if($tut->desempenho_geral == "emerging")
                    $desempenho_geral = '<i class="fa fa-stop" style="color:#dd4b39"><label style="display:none;">emerging</label></i>';
                $tutorias_realizadas[$_key]->desempenho_geral = $desempenho_geral;
            }
            $this->data['user_info']->tutorias_realizadas = $tutorias_realizadas;

            $this->data['user_info']->cancelamentos = $this->dashboard_model->get_contratos_ead_cancelados_por_tutor($id);
        }

		$this->data['minutos_bloqueado'] = $pode_limpar_tentativas ? $this->tentativas_acesso->minutos_bloqueado($user->email) : 0;
		$this->data['user_info']->tentativas_acesso = $pode_limpar_tentativas ? (array) $this->ion_auth->get_attempts($user->email) : array();

        /* Load Template */
		$this->template->admin_render('admin/users/profile', $this->data);
	}

	public function enviar_email($id) {
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "enviar_email"))
		{
			redirect('auth', 'refresh');
		}

		$user = $this->ion_auth_model->user($id)->row();

		if(@$user->id) {
			if($user->active == 1 || $user->activation_code == "") {
				$this->session->set_flashdata('message', show_alert_info("Este usuário já se encontra ativo."));
				redirect('users', 'refresh');
			}


			$this->load->library("phpmailer_library");

			$email_config_db = $this->ion_auth->get_email_config()->row();

            if($email_config_db->test == 1) {
                $email_config = rowToConfigEmail($email_config_db);
                $from_email = $email_config_db->from_email;
                $from_name = $email_config_db->from_name;
            } else {
                $email_config = $this->config->item('email_config', 'ion_auth');
                $from_email = $this->config->item('admin_email', 'ion_auth');
                $from_name = $this->config->item('site_title', 'ion_auth');
            }

            $data = array(
				'identity'   => $user->email,
				'id'         => $user->id,
				'email'      => $user->email,
				'activation' => $user->activation_code
			);

			if($this->ion_auth_model->is_aluno($id)) {
				$padrao_email = $this->ion_auth->get_email_padrao(2)->row();
				$padrao_email_msg = $padrao_email->mensagem;
				$padrao_email_msg = str_replace("{email}", $data["email"], $padrao_email_msg);
				$padrao_email_msg = str_replace("{link_ativacao}", base_url("auth/activate/".$data["id"]."/".$data["activation"]), $padrao_email_msg);
			}
			else {
				$padrao_email = $this->ion_auth->get_email_padrao(1)->row();
				$padrao_email_msg = $padrao_email->mensagem;
				$padrao_email_msg = str_replace("{email}", $data["email"], $padrao_email_msg);
				$padrao_email_msg = str_replace("{link}", base_url("auth/activate/".$data["id"]."/".$data["activation"]), $padrao_email_msg);
			}

        	$mail = $this->phpmailer_library->load();
        	$mail->isSMTP();
	        $mail->Host     = $email_config['smtp_host'];
	        $mail->SMTPAuth = true;
	        $mail->Username = $email_config['smtp_user'];
	        $mail->Password = $email_config['smtp_pass'];
	        $mail->SMTPSecure = 'tsl';
	        $mail->Port     = $email_config['smtp_port'];

	        $mail->setFrom($from_email, utf8_decode($from_name));

	        $mail->addAddress($user->email);
	        $mail->Subject = utf8_decode($padrao_email->assunto);
	        $mail->isHTML(true);

	        $mail->Body = utf8_decode($padrao_email_msg);

	        // Send email
	        if(!$mail->send()){
	            //$this->session->set_flashdata('message', show_alert_error("Houve um problema ao enviar o e-mail, tente novamente ou entre em contato com o administrador."));
	            $this->session->set_flashdata('message', show_alert_error("Houve um problema ao enviar o e-mail, tente novamente ou entre em contato com o administrador.<br>".$mail->ErrorInfo));
				redirect('users', 'refresh');
	        }else{
	            $this->session->set_flashdata('message', show_alert_success("E-mail reenviado com sucesso."));
				redirect('users', 'refresh');
	        }

			/*$this->load->library(array('email'));

			$email_config_db = $this->ion_auth->get_email_config()->row();

            if($email_config_db->test == 1) {
                $email_config = rowToConfigEmail($email_config_db);
                $from_email = $email_config_db->from_email;
                $from_name = $email_config_db->from_name;
            } else {
                $email_config = $this->config->item('email_config', 'ion_auth');
                $from_email = $this->config->item('admin_email', 'ion_auth');
                $from_name = $this->config->item('site_title', 'ion_auth');
            }

			if ($this->config->item('use_ci_email', 'ion_auth') && isset($email_config) && is_array($email_config))
			{
				$this->email->initialize($email_config);
			}

			$data = array(
				'identity'   => $user->email,
				'id'         => $user->id,
				'email'      => $user->email,
				'activation' => $user->activation_code
			);

			if($this->ion_auth_model->is_aluno($id)) {
				$padrao_email = $this->ion_auth->get_email_padrao(2)->row();
				$padrao_email_msg = $padrao_email->mensagem;
				$padrao_email_msg = str_replace("{email}", $data["email"], $padrao_email_msg);
				$padrao_email_msg = str_replace("{link_ativacao}", base_url("auth/activate/".$data["id"]."/".$data["activation"]), $padrao_email_msg);
			}
			else {
				$padrao_email = $this->ion_auth->get_email_padrao(1)->row();
				$padrao_email_msg = $padrao_email->mensagem;
				$padrao_email_msg = str_replace("{email}", $data["email"], $padrao_email_msg);
				$padrao_email_msg = str_replace("{link}", base_url("auth/activate/".$data["id"]."/".$data["activation"]), $padrao_email_msg);
			}

			$this->email->clear();
			$this->email->from($from_email, utf8_decode($from_name));
			$this->email->to($user->email);
			$this->email->subject(utf8_decode($padrao_email->assunto));
			$this->email->message(utf8_decode($padrao_email_msg));

			if ($this->email->send() == TRUE)
			{
				$this->session->set_flashdata('message', show_alert_success("E-mail reenviado com sucesso."));
				redirect('users', 'refresh');
			} else {
				$this->session->set_flashdata('message', show_alert_error("Houve um problema ao enviar o e-mail, tente novamente ou entre em contato com o administrador."));
				redirect('users', 'refresh');
			}*/
		}
		$this->session->set_flashdata('message', show_alert_error("Usuário não encontrado."));
		redirect('users', 'refresh');
	}

	/** Admin, desenvolvedor e suporte (grupos da empresa atual) ativam e desativam o usuário pelo cadastro, sem o e-mail de ativação. */
	private function pode_ativar_usuario()
	{
		if (!$this->ion_auth->logged_in()) {
			return false;
		}
		if ($this->ion_auth->is_admin()) {
			return true;
		}
		$user_id = (int) $this->session->userdata('user_id');
		$empresa_id = (int) $this->session->userdata('empresa_id');
		if ($user_id <= 0 || $empresa_id <= 0) {
			return false;
		}
		return (bool) $this->db->query("SELECT 1
				FROM users_groups ug
				JOIN `groups` g ON g.id = ug.group_id
				WHERE ug.user_id = ? AND g.empresa_id = ?
				  AND LOWER(TRIM(g.name)) IN ('admin', 'administrador', 'desenvolvedor', 'suporte')
				LIMIT 1",
			array($user_id, $empresa_id))->row();
	}

	/** Ativação manual pela listagem: permissão users/activate ou admin, desenvolvedor e suporte (mesma regra do campo "Usuário ativo"). */
	private function pode_ativar_pela_lista()
	{
		return $this->ion_auth->logged_in()
			&& ($this->ion_auth->has_permissao('users', 'activate') || $this->pode_ativar_usuario());
	}

	/** Depois de salvar a edição, o usuário continua com pelo menos uma empresa em empresas_users. */
	private function ficara_com_empresa($user_id, $empresas_user_array)
	{
		$permitidas = array_map('intval', (array) $empresas_user_array);
		if (array_intersect(array_map('intval', array_keys(array_filter((array) $this->input->post('active')))), $permitidas)) {
			return true;
		}
		$this->db->from('empresas_users')->where('user_id', (int) $user_id);
		if ($permitidas) {
			$this->db->where_not_in('empresa_id', $permitidas);
		}
		return $this->db->count_all_results() > 0;
	}

	/** O usuário tem unidade na empresa da sessão (o mesmo escopo da listagem). */
	private function usuario_da_empresa($user_id)
	{
		return (bool) $this->db->query("SELECT 1
				FROM user_unidade uu
				JOIN unidades u ON u.id = uu.unidade_id
				WHERE uu.user_id = ? AND u.empresa_id = ?
				LIMIT 1",
			array((int) $user_id, (int) $this->session->userdata('empresa_id')))->row();
	}

	/**
	 * Cadastro com e-mail que já existe. Se o usuário já é da empresa atual, aponta para a edição dele. Se não, pede a
	 * confirmação e, com ela (vincular_existente = 1), vincula o usuário existente às empresas, grupos, setores e unidades
	 * marcados, sempre limitados aos que o usuário logado enxerga; nome, senha e demais dados do usuário não mudam.
	 * Sem redirecionar, deixa o aviso em $this->data['aviso_email_existente'] para o formulário.
	 */
	private function tratar_email_existente($email, $dados_empresa, $empresas_user_array)
	{
		$existente = $this->db->select('id')->where('email', $email)->limit(1)->get('users')->row();
		$existente_id = $existente ? (int) $existente->id : 0;

		if (!$this->ion_auth->has_permissao('users', 'create') || $existente_id <= 0) {
			$this->data['aviso_email_existente'] = show_alert_error('Já existe um usuário com este e-mail.');
			return;
		}
		if ($this->usuario_da_empresa($existente_id)) {
			$this->data['aviso_email_existente'] = show_alert_warning('Este e-mail já é de um usuário desta empresa. ' .
				anchor('users/edit/' . $existente_id, 'Abrir o cadastro dele') . ' para mudar grupos e unidades.');
			return;
		}
		if ($this->input->post('vincular_existente') !== '1') {
			$this->data['vincular_existente_disponivel'] = true;
			$this->data['aviso_email_existente'] = show_alert_warning('Este e-mail já tem cadastro no sistema, em outra empresa. ' .
				'Você pode vincular esse usuário a esta empresa com as empresas, grupos, setores e unidades marcados abaixo. ' .
				'Ele continua com o nome e a senha atuais (o nome e a senha informados aqui não são usados).' .
				'<p style="margin-top:10px;"><button type="button" class="btn btn-warning btn-sm js-vincular-existente"><i class="fa fa-link"></i> Vincular usuário existente</button></p>');
			return;
		}

		// Só o que o usuário logado enxerga no formulário (empresas dele, grupos e setores dessas empresas, unidades dele).
		$permitidos = array('grupos' => array(), 'setores' => array(), 'unidades' => array());
		foreach ($dados_empresa as $dados) {
			foreach ((array) $dados['grupos'] as $g) { $permitidos['grupos'][] = (int) $g['id']; }
			foreach ((array) $dados['setores'] as $s) { $permitidos['setores'][] = (int) $s['id']; }
			foreach ((array) $dados['unidades'] as $u) { $permitidos['unidades'][] = (int) $u['id']; }
		}
		$filtrar = function ($valores, $permitidos) {
			return array_values(array_unique(array_intersect(array_map('intval', array_filter((array) $valores)), $permitidos)));
		};
		$empresas = $filtrar(array_keys(array_filter((array) $this->input->post('active'))), array_map('intval', $empresas_user_array));
		$grupos = $filtrar($this->input->post('groups'), $permitidos['grupos']);
		$setores = $filtrar($this->input->post('setores'), $permitidos['setores']);
		$unidades = $filtrar($this->input->post('unidades'), $permitidos['unidades']);

		if (!$unidades) {
			$this->data['aviso_email_existente'] = show_alert_error('Selecione pelo menos uma unidade para vincular o usuário.');
			$this->data['vincular_existente_disponivel'] = true;
			return;
		}

		// Acrescenta só o que ainda não existe (o usuário pode ter vínculos em outras empresas).
		$ja_tem = function ($tabela, $coluna) use ($existente_id) {
			return array_map('intval', array_map(function ($r) use ($coluna) { return $r->$coluna; },
				$this->db->select($coluna)->where('user_id', $existente_id)->get($tabela)->result()));
		};
		$novas_empresas = array_diff($empresas, $ja_tem('empresas_users', 'empresa_id'));
		$novos_grupos = array_diff($grupos, $ja_tem('users_groups', 'group_id'));
		$novos_setores = array_diff($setores, $ja_tem('users_setores', 'setor_id'));
		$novas_unidades = array_diff($unidades, $ja_tem('user_unidade', 'unidade_id'));

		$this->db->trans_start();
		foreach ($novas_empresas as $empresa_id) {
			$this->ion_auth_model->add_to_empresas_users($empresa_id, $existente_id);
		}
		if ($novos_grupos) { $this->ion_auth_model->add_to_group(array_values($novos_grupos), $existente_id); }
		if ($novos_setores) { $this->ion_auth_model->add_to_setor(array_values($novos_setores), $existente_id); }
		if ($novas_unidades) { $this->ion_auth_model->add_to_unid(array_values($novas_unidades), $existente_id); }
		$this->db->trans_complete();

		if (!$this->db->trans_status()) {
			$this->data['aviso_email_existente'] = show_alert_error('Não foi possível vincular o usuário. Tente novamente.');
			$this->data['vincular_existente_disponivel'] = true;
			return;
		}

		$this->ion_auth->create_auditoria(array("user_id" => $this->session->userdata('user_id'), "empresa_id" => $this->session->userdata('empresa_id'), "controlador" => "users", "metodo" => "create",
			"obs" => "Usuário existente ".$existente_id." vinculado pelo e-mail. Empresas: ".implode(', ', $novas_empresas)."; grupos: ".implode(', ', $novos_grupos)."; setores: ".implode(', ', $novos_setores)."; unidades: ".implode(', ', $novas_unidades)."."));
		$this->session->set_flashdata('message', show_alert_success('Usuário existente vinculado a esta empresa. Ele já aparece nesta lista.'));
		redirect('users', 'refresh');
	}


	private function _get_csrf_nonce()
	{
		$this->load->helper('string');
		$key   = random_string('alnum', 8);
		$value = random_string('alnum', 20);
		// Fica na sessão comum: a flashdata expirava com o polling do cabeçalho e o salvar caía em "An Error Was Encountered".
		$this->session->set_userdata(array('users_csrf_key' => $key, 'users_csrf_value' => $value));

		return array($key => $value);
	}


	private function _valid_csrf_nonce()
	{
		$key = $this->session->userdata('users_csrf_key');
		$value = $this->session->userdata('users_csrf_value');

		return $key && $value && $this->input->post($key) === $value;
	}

	public function server_side() {
		$this->output->set_content_type('application/json');
		if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('users', 'index')) {
			$this->output->set_status_header(403)->set_output(json_encode(array('data' => array(), 'recordsTotal' => 0, 'recordsFiltered' => 0)));
			return;
		}

		$unidades = $this->ion_auth_model->unidades_visiveis_usuarios();
		$unidade = (int) $this->input->post('unidade');
		$grupo = (int) $this->input->post('grupo');
		$grupos_empresa = array();
		foreach ($this->db->select('id')->where('empresa_id', (int) $this->session->userdata('empresa_id'))->get('groups')->result() as $g) {
			$grupos_empresa[] = (int) $g->id;
		}
		$status = in_array($this->input->post('status'), array('ativo', 'inativo', 'pendente'), true) ? $this->input->post('status') : '';
		$filtros = array(
			'unidades' => array_keys($unidades),
			'unidade' => isset($unidades[$unidade]) ? $unidade : 0,
			'sem_unidade' => $this->input->post('unidade') === 'sem' && $this->ion_auth->is_admin(),
			'grupo' => in_array($grupo, $grupos_empresa, true) ? $grupo : 0,
			'status' => $status,
			'q' => trim((string) $this->input->post('q')),
		);

		$colunas = array(0 => 'nome', 1 => 'nome', 2 => 'nome', 3 => 'ultimo_acesso', 4 => 'status', 5 => 'nome');
		$ordem = $this->input->post('order');
		$coluna = isset($ordem[0]['column'], $colunas[(int) $ordem[0]['column']]) ? $colunas[(int) $ordem[0]['column']] : 'nome';
		$direcao = isset($ordem[0]['dir']) && $ordem[0]['dir'] === 'desc' ? 'desc' : 'asc';

		$total = $this->ion_auth_model->usuarios_lista_total(array('unidades' => array_keys($unidades)));
		$filtrados = $this->ion_auth_model->usuarios_lista_total($filtros);
		$usuarios = $this->ion_auth_model->usuarios_lista($filtros, $this->input->post('length'), $this->input->post('start'), $coluna, $direcao);
		$grupos = $this->ion_auth_model->grupos_dos_usuarios(array_map(function ($u) { return (int) $u->id; }, $usuarios));

		// O selo de status só vira link para quem pode a ação (as rotas conferem de novo); nunca na própria conta.
		$pode_ativar = $this->pode_ativar_pela_lista();
		$pode_desativar = $this->ion_auth->has_permissao('users', 'deactivate');
		$logado_id = (int) $this->session->userdata('user_id');

		$data = array();
		foreach ($usuarios as $u) {
			$id = (int) $u->id;
			$nome = trim($u->first_name . ' ' . $u->last_name);
			$iniciais = mb_strtoupper(mb_substr(trim((string) $u->first_name), 0, 1, 'UTF-8') . mb_substr(trim((string) $u->last_name), 0, 1, 'UTF-8'), 'UTF-8');
			$pendente = !$u->active && $u->activation_code != '';

			$etiquetas = '';
			if (isset($grupos[$id])) {
				foreach ($grupos[$id] as $g) {
					$etiquetas .= anchor('groups/edit/' . (int) $g->id, '<span class="label" style="background:' . (preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $g->bgcolor) ? $g->bgcolor : '#607d8b') . ';">' . html_escape($g->name) . '</span>') . ' ';
				}
			}

			$propria = $id === $logado_id;
			if ($u->active) {
				$selo = '<span class="label label-success">' . lang('users_active') . '</span>';
				$status_html = ($pode_desativar && !$propria) ? '<a href="' . base_url('users/deactivate/' . $id) . '" title="Clique para desativar">' . $selo . '</a>' : $selo;
			} elseif ($pendente) {
				$selo = '<span class="label label-warning">Pendente</span>';
				$status_html = ($pode_ativar && !$propria)
					? '<a href="' . base_url('users/activate/' . $id) . '" class="js-confirmar" data-confirmar="Ativar este usuário sem a confirmação por e-mail? Se ainda não definiu a senha, ele deverá usar &quot;Esqueci minha senha&quot; no login." title="Aguardando ativação pelo e-mail. Clique para ativar sem o e-mail">' . $selo . '</a>'
					: '<span title="Aguardando ativação pelo e-mail">' . $selo . '</span>';
			} else {
				$selo = '<span class="label label-default">' . lang('users_inactive') . '</span>';
				$status_html = ($pode_ativar && !$propria) ? '<a href="' . base_url('users/activate/' . $id) . '" class="js-confirmar" data-confirmar="Ativar este usuário?" title="Clique para ativar">' . $selo . '</a>' : $selo;
			}

			$acoes = '<div class="btn-group"><button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-expanded="false" title="Ações"><i class="fa fa-ellipsis-v"></i></button>' .
				'<ul class="dropdown-menu dropdown-menu-right" role="menu">' .
				'<li>' . anchor('users/edit/' . $id, '<i class="fa fa-edit"></i> ' . lang('actions_edit')) . '</li>' .
				'<li>' . anchor('users/profile/' . $id, '<i class="fa fa-eye"></i> ' . lang('actions_see')) . '</li>' .
				'<li>' . anchor('users/historico/' . $id, '<i class="fa fa-history"></i> ' . lang('actions_historico')) . '</li>';
			if ($pendente) {
				$acoes .= '<li>' . anchor('users/enviar_email/' . $id, '<i class="fa fa-envelope"></i> ' . lang('actions_send_email')) . '</li>';
			}
			if ($this->ion_auth->is_vendedor($id)) {
				$acoes .= '<li>' . anchor('users/condicoes/' . $id, '<i class="fa fa-credit-card"></i> ' . lang('condicoes')) . '</li>';
			}
			if ($u->first_name == '' && $u->last_name == '' && !$u->active) {
				$acoes .= '<li class="divider"></li><li>' . anchor('users/delete/' . $id, '<i class="fa fa-trash text-red"></i> ' . lang('actions_delete')) . '</li>';
			}
			$acoes .= '</ul></div>';

			$data[] = array(
				'<span class="usuarios-avatar">' . html_escape($iniciais !== '' ? $iniciais : '?') . '</span>',
				'<a href="' . base_url('users/edit/' . $id) . '" class="usuarios-nome">' . html_escape($nome !== '' ? $nome : 'Sem nome') . '</a>' .
					'<div class="usuarios-email text-muted">' . html_escape($u->email) . ' · #' . $id . '</div>',
				$etiquetas !== '' ? $etiquetas : '<span class="text-muted">Sem grupo</span>',
				$u->last_login ? '<span title="' . date('d/m/Y H:i', $u->last_login) . '">' . date('d/m/Y', $u->last_login) . '</span>' : '<span class="text-muted">Nunca</span>',
				$status_html,
				$acoes,
			);
		}

		$this->output->set_output(json_encode(array(
			'draw' => (int) $this->input->post('draw'),
			'recordsTotal' => (int) $total,
			'recordsFiltered' => (int) $filtrados,
			'data' => $data,
		)));
	}

    public function historico($user_id = null)
    {
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "historico") OR $user_id == null)
        {
            if($user_id == null) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não encontrado!"));
                redirect('users', 'refresh');
            }

            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->breadcrumbs->unshift(2, lang('menu_users_historico'), 'users/historico');
            $this->data['pagetitle'] = "<h1>".lang('menu_users_historico')."</h1>";
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            

            $this->data['historico'] = $this->ion_auth_model->get_historico($user_id)->result();
            $this->data['user_id'] = $user_id;
            $this->data['message'] = $this->session->flashdata('message');

            /* Load Template */
            $this->template->admin_render('admin/users/historico', $this->data);
        }
    }

    public function historico_create($user_id = null)
    {
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "historico_create") OR $user_id == null)
        {
            if($user_id == null) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não encontrado!"));
                redirect('users', 'refresh');
            }

            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->breadcrumbs->unshift(2, lang('menu_users_historico'), 'users/historico');
            $this->breadcrumbs->unshift(3, lang('menu_users_historico_create'), 'users/historico_create');
            $this->data['pagetitle'] = "<h1>".lang('menu_users_historico_create')."</h1>";
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            
            $this->data['user_id'] = $user_id;
            $this->data['message'] = $this->session->flashdata('message');
            $user = $this->ion_auth->user($user_id)->row();
            $user_criador = $this->ion_auth->user($this->session->userdata('user_id'))->row();

            $this->form_validation->set_rules('registro', 'lang:registro', 'required');
            $this->form_validation->set_rules('situacao', 'lang:situacao', 'required');
            if(@$this->input->post('enviar_sms') == 1) {
            	$this->form_validation->set_rules('mensagem', 'lang:mensagem', 'max_length[1480]|required');
        	}

            $dados_data = date('Y-m-d');
            $dados_hora = date('H:i:s');
            $dados = array(
            	'LIG_ID_CLIENTE' => $user_id,
            	'LIG_ID_USUARIO' => $this->session->userdata('user_id'),
            	'REGISTRO' => $this->input->post('registro'),
            	'STATUS' => $this->input->post('situacao'),
            	'MENSAGEM' => $this->input->post('mensagem'),
            	'DATA_REGISTRO' => $dados_data,
            	'HORA_REGISTRO' => $dados_hora,
            	'email_enviado' => (@$this->input->post('enviar_email') == 1) ? "S" : "N",
            	'sms_enviado' => (@$this->input->post('enviar_sms') == 1) ? "S" : "N"
        	);

            if ($this->form_validation->run() == TRUE && $id = $this->ion_auth_model->historico_create($dados))
			{
				if(@$this->input->post('enviar_email') == 1) {
					$this->load->library(array('email'));

					$email_config_db = $this->ion_auth->get_email_config()->row();

                    if($email_config_db->test == 1) {
                        $email_config = rowToConfigEmail($email_config_db);
                        $from_email = $email_config_db->from_email;
                        $from_name = $email_config_db->from_name;
                    } else {
                        $email_config = $this->config->item('email_config', 'ion_auth');
                        $from_email = $this->config->item('admin_email', 'ion_auth');
                        $from_name = $this->config->item('site_title', 'ion_auth');
                    }

					if ($this->config->item('use_ci_email', 'ion_auth') && isset($email_config) && is_array($email_config))
					{
						$this->email->initialize($email_config);
					}

					$data = array(
						'status'   		=> $this->input->post('situacao'),
						'mensagem' 		=> $this->input->post('mensagem'),
						'criado_por'    => $user_criador->first_name." ".$user_criador->last_name,
						'data_hora'     => date("d/m/Y", strtotime($dados_data))." ".$dados_hora,
						'empresa'     	=> $this->ion_auth->get_empresa($this->session->userdata('empresa_id'))->row()->nome
					);

					//$message = $this->load->view("admin/email/novo_historico.tpl.php", $data, true);

					$padrao_email = $this->ion_auth->get_email_padrao(4)->row();
					$padrao_email_msg = $padrao_email->mensagem;
					$padrao_email_msg = str_replace("{empresa}", $data["empresa"], $padrao_email_msg);
					$padrao_email_msg = str_replace("{status}", $data["status"], $padrao_email_msg);
					$padrao_email_msg = str_replace("{mensagem}", $data["mensagem"], $padrao_email_msg);
					$padrao_email_msg = str_replace("{criado_por}", $data["criado_por"], $padrao_email_msg);
					$padrao_email_msg = str_replace("{data_hora}", $data["data_hora"], $padrao_email_msg);

					$this->email->clear();
					$this->email->from($from_email, utf8_decode($from_name));
					$this->email->to($user->email);
					$this->email->subject(utf8_decode($padrao_email->assunto));
					$this->email->message(utf8_decode($padrao_email_msg));

					$this->email->send();
				}

				if(@$this->input->post('enviar_sms') == 1 && trim($this->input->post('mensagem')) != "") {
					$this->load->library('zenvia');
           			$pessoa = $this->ion_auth->get_pessoa($user_id);
           			if($pessoa->num_rows() > 0) {
						$data = array();
	                    $data['from'] = "MaestriaTech";
	                    $data['to'] = formatCelApi($pessoa->row()->celular);
	                    $data['msg'] = trim($this->input->post('mensagem'));

	                    $zenvia = new Zenvia();
						$retorno_call = $zenvia->zenviaCallSingle("send-sms", $zenvia->createSingleJsonSms($data));
						$data_decode = json_decode($retorno_call["data"], true);

						//provisório
						$data["unidade_id"] = 519;
						$data["status_code"] = $data_decode["sendSmsResponse"]["statusCode"];
						$data["status_description"] = getCodesDescription($data_decode["sendSmsResponse"]["statusCode"], 'status');
						$data["detail_code"] = $data_decode["sendSmsResponse"]["detailCode"];
						$data["detail_description"] = getCodesDescription($data_decode["sendSmsResponse"]["detailCode"], 'detail');
						$data["remetente"] = $data["from"];
						$data["telefone"] = $data["to"];
						$data["mensagem"] = $data["msg"];
						unset($data["from"]);
						unset($data["to"]);
						unset($data["msg"]);
	                    $this->ion_auth->create_sms($data);

						// exit("<pre>".print_r($data_decode,true)."</pre>");
					}
				}

				$this->session->set_flashdata('message', show_alert_success($this->ion_auth_model->messages()));
				redirect('users/historico/'.$user_id, 'refresh');
			} else {
				if($_POST)
	            	$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->ion_auth_model->errors() ? show_alert_error($this->ion_auth_model->errors()) : show_alert_error($this->session->flashdata('message'))));

	            $this->data['registro'] = array(
					'name'  => 'registro',
					'id'    => 'registro',
		            'class' => 'form-control',
		            'options' => array('true'=>'True', 'false'=>'False'),
					'selected' => $this->form_validation->set_value('registro', $this->input->post('registro'))
				);

				$status = $this->ion_auth->get_historico_status()->result();
				$status_array = array("" => "Selecione");
				foreach ($status as $value) {
					$status_array[$value->id] = $value->descricao;
				}
				$this->data['situacao'] = array(
					'name'  => 'situacao',
					'id'    => 'situacao',
		            'class' => 'form-control',
		            'options' => $status_array,
					'selected' => $this->form_validation->set_value('situacao', $this->input->post('situacao'))
				);
	            $this->data['mensagem'] = array(
					'name'  => 'mensagem',
					'id'    => 'mensagem',
					'type'  => 'text',
	                'class' => 'form-control',
					'value' => $this->form_validation->set_value('mensagem', $this->input->post('mensagem'))
				);
				$this->data['enviar_email'] = array(
					'name'  => 'enviar_email',
					'id'    => 'enviar_email',
	                'class' => 'checkbox',
					'value' => 1,
					'checked' => ($this->input->post('enviar_email') == 1) ? true : false
				);
				$this->data['enviar_sms'] = array(
					'name'  => 'enviar_sms',
					'id'    => 'enviar_sms',
	                'class' => 'checkbox',
					'value' => 1,
					'checked' => ($this->input->post('enviar_sms') == 1) ? true : false
				);

	            /* Load Template */
	            $this->template->admin_render('admin/users/historico_create', $this->data);
			}
        }
    }

    public function condicoes($user_id = null)
    {
    	$is_vendedor = $this->ion_auth->is_vendedor($user_id);
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "condicoes") OR $user_id == null OR !$is_vendedor)
        {
            if($user_id == null) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não encontrado!"));
                redirect('users', 'refresh');
            }

            if(!$is_vendedor) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não é um vendedor!"));
                redirect('users', 'refresh');
            }

            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->breadcrumbs->unshift(2, lang('menu_users_condicoes'), 'users/condicoes');
            $this->data['pagetitle'] = "<h1>".lang('menu_users_condicoes')."</h1>";
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            

            $this->data['condicoes'] = $this->ion_auth_model->get_condicoes($user_id)->result();
            $this->data['user_id'] = $user_id;
            $this->data['message'] = $this->session->flashdata('message');

            /* Load Template */
            $this->template->admin_render('admin/users/condicoes', $this->data);
        }
    }

    public function condicoes_vincular($user_id = null)
    {
    	$is_vendedor = $this->ion_auth->is_vendedor($user_id);
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "historico_create") OR $user_id == null OR !$is_vendedor)
        {
            if($user_id == null) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não encontrado!"));
                redirect('users', 'refresh');
            }
            
            if(!$is_vendedor) {
                $this->session->set_flashdata('message', show_alert_error("Usuário não é um vendedor!"));
            }

            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->breadcrumbs->unshift(2, lang('menu_users_condicoes'), 'users/condicoes');
            $this->breadcrumbs->unshift(3, lang('menu_users_condicoes_vincular'), 'users/condicoes_vincular');
            $this->data['pagetitle'] = "<h1>".lang('menu_users_condicoes_vincular')."</h1>";
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            
            $this->data['user_id'] = $user_id;
            $this->data['message'] = $this->session->flashdata('message');
            $user = $this->ion_auth->user($user_id)->row();

            if ($_POST)
			{
				$this->ion_auth->remove_user_cond($user_id);
				if(count($_POST["condicoes"]) > 0) {
					$data = array();
					foreach ($_POST["condicoes"] as $cond) {
						$data[] = array(
				                'user_id' => $user_id,
				                'condicao_id' => $cond
				        );
					}
					$this->ion_auth->insert_user_cond($data);
				}
				$this->session->set_flashdata('message', show_alert_success("Vínculo realizado com sucesso."));
				redirect('users/condicoes/'.$user_id, 'refresh');
			} else {
				if($_POST)
	            	$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->ion_auth_model->errors() ? show_alert_error($this->ion_auth_model->errors()) : show_alert_error($this->session->flashdata('message'))));

	            $unidades = $this->ion_auth->get_unidades_permitidas();
	            $unidades_array = array(''=>'Selecione');
	            foreach ($unidades->result() as $value) {
	            	$unidades_array[$value->unidade_id] = $value->unidade;
	            }
	            $this->data['unidades'] = array(
					'name'  => 'unidades',
					'id'    => 'unidades',
		            'class' => 'singleInputDynamic',
		            'onchange' => 'loadCondicoesVincularUsuario(this.value)',
		            'options' => $unidades_array,
					'selected' => ''
				);
				
				$this->data['condicoes'] = $condicoes = $this->ion_auth->get_condicoes();
				
				$users_cond = $this->ion_auth->get_users_cond($user_id);
		    	$uc_array = array();
		    	foreach ($users_cond->result() as $key => $value) {
		    		$uc_array[] = $value->condicao_id;
		    	}
		    	$this->data['users_cond'] = $uc_array;

	            /* Load Template */
	            $this->template->admin_render('admin/users/condicoes_vincular', $this->data);
			}
        }
    }
	
	/** Usuários ativos (tela index_ativos): a mesma consulta da listagem, com o status fixo em ativo. */
	public function server_side_ativos() {
		$this->output->set_content_type('application/json');
		if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('users', 'index_ativos')) {
			$this->output->set_status_header(403)->set_output(json_encode(array('data' => array(), 'recordsTotal' => 0, 'recordsFiltered' => 0)));
			return;
		}

		$unidades = array_keys($this->ion_auth_model->unidades_visiveis_usuarios());
		$busca = $this->input->post('search');
		$filtros = array(
			'unidades' => $unidades,
			'status' => 'ativo',
			'q' => is_array($busca) && isset($busca['value']) ? trim((string) $busca['value']) : '',
		);
		$colunas = array(0 => 'id', 1 => 'nome', 2 => 'nome', 3 => 'nome', 4 => 'nome', 5 => 'status', 6 => 'nome');
		$ordem = $this->input->post('order');
		$coluna = isset($ordem[0]['column'], $colunas[(int) $ordem[0]['column']]) ? $colunas[(int) $ordem[0]['column']] : 'nome';
		$direcao = isset($ordem[0]['dir']) && $ordem[0]['dir'] === 'desc' ? 'desc' : 'asc';

		$total = $this->ion_auth_model->usuarios_lista_total(array('unidades' => $unidades, 'status' => 'ativo'));
		$filtrados = $filtros['q'] !== '' ? $this->ion_auth_model->usuarios_lista_total($filtros) : $total;
		$usuarios = $this->ion_auth_model->usuarios_lista($filtros, $this->input->post('length'), $this->input->post('start'), $coluna, $direcao);
		$grupos = $this->ion_auth_model->grupos_dos_usuarios(array_map(function ($u) { return (int) $u->id; }, $usuarios));
		$pode_desativar = $this->ion_auth->has_permissao('users', 'deactivate');
		$logado_id = (int) $this->session->userdata('user_id');

		$data = array();
		foreach ($usuarios as $u) {
			$id = (int) $u->id;
			$etiquetas = '';
			if (isset($grupos[$id])) {
				foreach ($grupos[$id] as $g) {
					$etiquetas .= anchor('groups/edit/' . (int) $g->id, '<span class="label" style="background:' . (preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $g->bgcolor) ? $g->bgcolor : '#607d8b') . ';">' . html_escape($g->name) . '</span>') . ' ';
				}
			}
			$selo = '<span class="label label-success">' . lang('users_active') . '</span>';
			$acoes = '<div class="btn-group btn-orders-all"><button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-expanded="true"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button><ul class="dropdown-menu" role="menu">' .
				'<li>' . anchor('users/edit/' . $id, '<i class="fa fa-edit"></i>' . lang('actions_edit')) . '</li>' .
				'<li>' . anchor('users/profile/' . $id, '<i class="fa fa-eye"></i>' . lang('actions_see')) . '</li>' .
				'<li>' . anchor('users/historico/' . $id, '<i class="fa fa-history"></i>' . lang('actions_historico')) . '</li>';
			if ($this->ion_auth->is_vendedor($id)) {
				$acoes .= '<li>' . anchor('users/condicoes/' . $id, '<i class="fa fa-credit-card"></i>' . lang('condicoes')) . '</li>';
			}
			$acoes .= '</ul></div>';

			$data[] = array(
				$id,
				html_escape($u->first_name),
				html_escape($u->last_name),
				html_escape($u->email),
				$etiquetas,
				($pode_desativar && $id !== $logado_id) ? '<a href="' . base_url('users/deactivate/' . $id) . '" title="Clique para desativar">' . $selo . '</a>' : $selo,
				$acoes,
			);
		}

		$this->output->set_output(json_encode(array(
			'draw' => (int) $this->input->post('draw'),
			'recordsTotal' => (int) $total,
			'recordsFiltered' => (int) $filtrados,
			'data' => $data,
		)));
	}

	public function index_ativos()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("users", "index_ativos"))
        {
            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            $this->data['message'] = $this->session->flashdata('message');

            /* Get all users */
            //$this->ion_auth->join(array("user_unidade", "users.id = user_unidade.user_id"));
            //$this->ion_auth->join(array("unidades", "unidades.id = user_unidade.unidade_id"));
         //    $this->ion_auth->join(array("empresas_users", "empresas_users.user_id = users.id"));
        	// $this->ion_auth->where("empresas_users.empresa_id = ".$this->session->userdata('empresa_id'));
         //    $this->data['users'] = $this->ion_auth->users()->result();

            // foreach ($this->data['users'] as $k => $user)
            // {
            //     $this->data['users'][$k]->groups = $this->ion_auth->get_users_groups($user->id)->result();
            // }
            
            /* Load Template */
            $this->template->admin_render('admin/users/index_ativos', $this->data);
        }
	}
}
