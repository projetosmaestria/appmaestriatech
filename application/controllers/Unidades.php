<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Unidades extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        /* Load :: Common */
        $this->lang->load('admin/unidades');
        $this->load->model('unidades_model');
        $this->load->library('Curl');
        $this->load->helper('functions_helper');
        $this->load->library('form_validation');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_unidades'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_unidades'), 'admin/unidades');
    }


	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("unidades", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $empresa_id = (int) $this->session->userdata('empresa_id');
        $this->data['indicadores'] = $this->db->query("SELECT COUNT(*) AS total,
                SUM(u.actived = 's') AS ativas,
                SUM(u.actived <> 's') AS inativas,
                SUM(u.actived = 's' AND EXISTS (SELECT 1 FROM habilitacoes_produto hp WHERE hp.id_cliente = u.id AND hp.status = 'S' AND hp.periodo_fim >= CURDATE())) AS com_produto
            FROM unidades u WHERE u.empresa_id = ?", array($empresa_id))->row();
        $this->data['ufs'] = $this->db->distinct()->select('uf')->where('empresa_id', $empresa_id)->where('uf !=', '')->where('uf IS NOT NULL', null, false)->order_by('uf')->get('unidades')->result();
        $this->data['caracteristicas'] = $this->unidades_model->get_caracteristicas()->result();
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['can_create'] = $this->ion_auth->has_permissao("unidades", "create");

        $this->template->admin_render('admin/unidades/index', $this->data);
	}

	public function server_side()
	{
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('unidades', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('data' => array(), 'recordsTotal' => 0, 'recordsFiltered' => 0)));
            return;
        }

        $empresa_id = (int) $this->session->userdata('empresa_id');
        $status = (string) $this->input->post('status');
        $tipo = (string) $this->input->post('tipo');
        $filtros = array(
            'q' => trim((string) $this->input->post('q')),
            'status' => in_array($status, array('s', 'n'), true) ? $status : '',
            'tipo' => in_array($tipo, array('J', 'F'), true) ? $tipo : '',
            'uf' => preg_replace('/[^A-Z]/', '', strtoupper((string) $this->input->post('uf'))),
            'caracteristica' => (int) $this->input->post('caracteristica'),
        );
        $aplicar = function ($db, $filtros) use ($empresa_id) {
            $db->from('unidades u')->where('u.empresa_id', $empresa_id);
            if ($filtros['q'] !== '') {
                $digitos = preg_replace('/\D/', '', $filtros['q']);
                $db->group_start()->like('u.unidade', $filtros['q'])->or_like('u.razao_social', $filtros['q'])->or_like('u.gestor', $filtros['q'])->or_like('u.email', $filtros['q'])->or_like('u.cidade', $filtros['q']);
                if ($digitos !== '') {
                    $digitos = $db->escape_like_str($digitos);
                    $db->or_where("REPLACE(REPLACE(REPLACE(u.cnpj, '.', ''), '/', ''), '-', '') LIKE '%" . $digitos . "%' ESCAPE '!'", null, false);
                    $db->or_where("REPLACE(REPLACE(u.cpf, '.', ''), '-', '') LIKE '%" . $digitos . "%' ESCAPE '!'", null, false);
                }
                $db->group_end();
            }
            if ($filtros['status'] === 's') { $db->where('u.actived', 's'); }
            if ($filtros['status'] === 'n') { $db->where("(u.actived IS NULL OR u.actived <> 's')", null, false); }
            if ($filtros['tipo'] !== '') { $db->where('u.tipo', $filtros['tipo']); }
            if ($filtros['uf'] !== '') { $db->where('u.uf', $filtros['uf']); }
            if ($filtros['caracteristica'] > 0) { $db->where('u.caracteristica', $filtros['caracteristica']); }
        };

        $ordem = $this->input->post('order');
        $direcao = isset($ordem[0]['dir']) && $ordem[0]['dir'] === 'desc' ? 'DESC' : 'ASC';
        $colunas = array(0 => 'u.unidade', 2 => 'u.cidade');
        $coluna = isset($ordem[0]['column']) && isset($colunas[(int) $ordem[0]['column']]) ? $colunas[(int) $ordem[0]['column']] : 'u.unidade';
        $inicio = max(0, (int) $this->input->post('start'));
        $quantidade = (int) $this->input->post('length');
        if ($quantidade <= 0 || $quantidade > 100) {
            $quantidade = 25;
        }

        $this->db->select("u.id, u.unidade, u.razao_social, u.cnpj, u.cpf, u.tipo, u.gestor, u.telefone1, u.email, u.cidade, u.uf, u.actived,
            (SELECT COUNT(*) FROM habilitacoes_produto hp WHERE hp.id_cliente = u.id AND hp.status = 'S' AND hp.periodo_fim >= CURDATE()) AS produtos", false);
        $aplicar($this->db, $filtros);
        $this->db->order_by($coluna, $direcao)->limit($quantidade, $inicio);
        $unidades = $this->db->get()->result();

        $acoes_extras = array(
            'recursos_ws' => array('fa-server', 'Recursos Webservice'),
            'facebook_api' => array('fa-facebook-square', 'Facebook API'),
            'rd_station' => array('fa-registered', 'RD Station'),
            'parametros_contrato' => array('fa-cogs', 'Parâmetros de contrato'),
            'iugu' => array('fa-credit-card', 'Iugu'),
            'cursos' => array('fa-book', 'Cursos'),
        );
        $permitidas = array();
        foreach ($acoes_extras as $metodo => $acao) {
            if ($this->ion_auth->has_permissao('unidades', $metodo)) {
                $permitidas[$metodo] = $acao;
            }
        }
        $pode = array(
            'edit' => $this->ion_auth->has_permissao('unidades', 'edit'),
            'activate' => $this->ion_auth->has_permissao('unidades', 'activate'),
            'deactivate' => $this->ion_auth->has_permissao('unidades', 'deactivate'),
        );

        $linhas = array();
        foreach ($unidades as $unidade) {
            $ativa = $unidade->actived === 's';
            $documento = $unidade->cnpj != '' ? $unidade->cnpj : $unidade->cpf;
            $detalhes = array();
            if ($unidade->razao_social != '' && $unidade->razao_social !== $unidade->unidade) { $detalhes[] = html_escape($unidade->razao_social); }
            if ($documento != '') { $detalhes[] = html_escape($documento); }
            $contato = array();
            if ($unidade->gestor != '') { $contato[] = '<div>' . html_escape($unidade->gestor) . '</div>'; }
            $linha_contato = array();
            if ($unidade->telefone1 != '') { $linha_contato[] = html_escape($unidade->telefone1); }
            if ($unidade->email != '') { $linha_contato[] = html_escape($unidade->email); }
            if ($linha_contato) { $contato[] = '<div class="lista-detalhe">' . implode(' · ', $linha_contato) . '</div>'; }

            $botoes = '';
            if ($pode['edit']) {
                $botoes .= '<a href="' . base_url('unidades/edit/' . (int) $unidade->id) . '" class="btn btn-default btn-sm"><i class="fa fa-pencil"></i> Editar</a> ';
            }
            $menu = '';
            foreach ($permitidas as $metodo => $acao) {
                $menu .= '<li><a href="' . base_url('unidades/' . $metodo . '/' . (int) $unidade->id) . '"><i class="fa ' . $acao[0] . '"></i> ' . html_escape($acao[1]) . '</a></li>';
            }
            if ($ativa && $pode['deactivate']) {
                $menu .= ($menu ? '<li class="divider"></li>' : '') . '<li><a href="' . base_url('unidades/deactivate/' . (int) $unidade->id) . '" class="js-confirmar" data-confirmar="Inativar a filial &quot;' . html_escape($unidade->unidade) . '&quot;?"><i class="fa fa-ban"></i> Inativar</a></li>';
            } elseif (!$ativa && $pode['activate']) {
                $menu .= ($menu ? '<li class="divider"></li>' : '') . '<li><a href="' . base_url('unidades/activate/' . (int) $unidade->id) . '"><i class="fa fa-check"></i> Ativar</a></li>';
            }
            if ($menu) {
                $botoes .= '<div class="btn-group"><button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-expanded="false" title="Mais ações"><i class="fa fa-ellipsis-v"></i></button><ul class="dropdown-menu dropdown-menu-right">' . $menu . '</ul></div>';
            }

            $linhas[] = array(
                '<div class="lista-nome">' . html_escape($unidade->unidade) . ($unidade->tipo === 'F' ? ' <span class="lista-chip">Pessoa física</span>' : '') . '</div>' . ($detalhes ? '<div class="lista-detalhe">' . implode(' · ', $detalhes) . '</div>' : ''),
                $contato ? implode('', $contato) : '<span class="text-muted">—</span>',
                $unidade->cidade != '' ? html_escape($unidade->cidade) . ($unidade->uf != '' ? ' / ' . html_escape($unidade->uf) : '') : '<span class="text-muted">—</span>',
                (int) $unidade->produtos > 0 ? (int) $unidade->produtos . ' vigente' . ((int) $unidade->produtos === 1 ? '' : 's') : '<span class="text-muted">Nenhum</span>',
                $ativa ? '<span class="label label-success">Ativa</span>' : '<span class="label label-default">Inativa</span>',
                $botoes,
                'DT_RowClass' => $ativa ? 'is-ativo' : 'is-inativo',
            );
        }

        $this->db->reset_query();
        $aplicar($this->db, array('q' => '', 'status' => '', 'tipo' => '', 'uf' => '', 'caracteristica' => 0));
        $total = (int) $this->db->count_all_results();
        $aplicar($this->db, $filtros);
        $filtrados = (int) $this->db->count_all_results();

        $this->output->set_output(json_encode(array(
            'draw' => (int) $this->input->post('draw'),
            'recordsTotal' => $total,
            'recordsFiltered' => $filtrados,
            'data' => $linhas,
        )));
	}

	public function create()
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("unidades", "create"))
		{
			redirect('auth', 'refresh');
		}
        $this->formulario(null);
	}

	public function recursos_ws($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "recursos_ws"))
		{
			redirect('auth', 'refresh');
		}

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_unidades_recursos_ws'), 'unidades/recursos_ws');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$unidade = $this->unidades_model->get(array('select'=>'*', 'where'=>'id = '.$id, 'order_by'=>array('id','desc')))->row();

		/* Validate form input */
		if($this->input->post('token') && $unidade->token != $this->input->post('token')) {
			$this->form_validation->set_rules('token', 'lang:create_validation_token_label', 'required|is_unique[unidades.token]');
		} else {
			$this->form_validation->set_rules('token', 'lang:create_validation_token_label', 'required');
		}

		$dados["token"] = $this->input->post('token');
		$dados["recursos"] = serialize($this->input->post('recursos'));
		$dados["recursos_cliente"] = serialize($this->input->post('tab'));

		if (isset($_POST) && !empty($_POST))
		{
			if ($this->form_validation->run() == TRUE)
			{
				$unidade_update = $this->unidades_model->update($id, $dados);

				if ($unidade_update)
				{
					$this->session->set_flashdata('message', show_alert_success($this->lang->line('edit_unidade_saved')));
				}
				else
				{
					$this->session->set_flashdata('message', show_alert_error($this->unidades_model->errors()));
				}

				redirect('unidades', 'refresh');
			} else {
				$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->unidades_model->errors() ? show_alert_error($this->unidades_model->errors()) : show_alert_error($this->session->flashdata('message'))));
			}
		}

		$this->data['token'] = array(
			'name'  => 'token',
			'id'    => 'token',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('token', $unidade->token),
			'readonly' => true
		);
		$this->data['recursos_ws'] = get_recursos_ws(unserialize($unidade->recursos));

		$inputs = array();
        $grupos = $this->unidades_model->get_groups(null, $unidade->empresa_id);
        $tabelas = get_tabelas_cliente_ws();
        $recursos_cliente = unserialize($unidade->recursos_cliente);
        foreach ($tabelas as $tab) {
            $inputs[] = array(
                'name'  => 'tab['.$tab.'][]',
                'id'    => $tab,
                'class' => 'multipleSelect',
                'multiple' => 'multiple',
                'options' => $grupos,
                'selected' => @$recursos_cliente[$tab]
            );
        }
        $this->data['inputs'] = $inputs;
		// echo "<pre>".print_r($inputs, true)."</pre>";
		// exit;
		$this->data['btn_token'] = array(
			'id'    => 'token',
			'content'    => 'Gerar',
			'type'  => 'button',
            'class' => 'btn btn-primary btn-flat',
			'onclick' => 'gerarToken();',
			'style' => 'margin-top:5px;'
		);

        /* Load Template */
        $this->template->admin_render('admin/unidades/recursos_ws', $this->data);
	}

	public function facebook_api($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "facebook_api"))
		{
			redirect('auth', 'refresh');
		}

		$this->form_validation->set_rules('status', 'lang:create_validation_status_label', 'required');
		$this->form_validation->set_rules('app_id', 'lang:create_validation_app_id_label', 'required');
		$this->form_validation->set_rules('app_secret', 'lang:create_validation_app_secret_label', 'required');
		$this->form_validation->set_rules('access_token', 'lang:create_validation_access_token_label', 'required');
		$this->form_validation->set_rules('page_id', 'lang:create_validation_page_id_label', 'required');
		$this->form_validation->set_rules('midia', 'lang:create_validation_midia_label', 'required');
		$this->form_validation->set_rules('evento', 'lang:create_validation_evento_label', 'required');

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_unidades_facebook_api'), 'unidades/facebook_api');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$unidade = $this->unidades_model->get(array('select'=>'*', 'where'=>'id = '.$id, 'order_by'=>array('id','desc')))->row();

		$dados["fb_app_id"] = $this->input->post('app_id');
		$dados["fb_app_secret"] = $this->input->post('app_secret');
		$dados["fb_access_token"] = $this->input->post('access_token');
		$dados["fb_page_id"] = $this->input->post('page_id');
		$dados["fb_page_name"] = $this->input->post('page_name');
		//$dados["fb_expires_at"] = date('Y/m/d H:i:s', strtotime("+".$this->input->post('expires_at')." seconds"));
		$dados["fb_expires_at"] = $this->input->post('expires_at');
		$dados["fb_status_api"] = $this->input->post('status');
		$dados["fb_midia_id"] = $this->input->post('midia');
		$dados["fb_evento_id"] = $this->input->post('evento');

		if (isset($_POST) && !empty($_POST))
		{
			if ($this->form_validation->run() == TRUE)
			{
				$fluxo = true;

				if($unidade->fb_access_token == "") {
					$extender_token = $this->unidades_model->extender_token($this->input->post('app_id'), $this->input->post('app_secret'));
					// exit("<pre>".print_r($extender_token,true)."</pre>");
					if($extender_token["erro"] == false) {
						$dados["fb_access_token"] = $extender_token["token"];
						$dados["fb_expires_at"] = $extender_token["expires_at"];
					} else {
						$this->data['message'] = show_alert_error($extender_token["msg"]);
						$fluxo = false;
					}
				}

				if($fluxo == true) {
					$unidade_update = $this->unidades_model->update($id, $dados);

					if ($unidade_update)
					{
						$this->session->set_flashdata('message', show_alert_success($this->lang->line('edit_unidade_saved')));
					}
					else
					{
						$this->session->set_flashdata('message', show_alert_error($this->unidades_model->errors()));
					}
					redirect('unidades', 'refresh');
				}
			} else {
				$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->unidades_model->errors() ? show_alert_error($this->unidades_model->errors()) : show_alert_error($this->session->flashdata('message'))));
			}
		}

		$this->data['id'] = $id;
		$this->data['status'] = $unidade->fb_status_api;
		$this->data['page_id'] = ($this->input->post('page_id')) ? $this->input->post('page_id') : $unidade->fb_page_id;
		$this->data['page_name'] = ($this->input->post('page_name')) ? $this->input->post('page_name') : $unidade->fb_page_name;

		$this->data['app_id'] = array(
			'name'  => 'app_id',
			'id'    => 'app_id',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('app_id', $unidade->fb_app_id)
		);
		$this->data['app_secret'] = array(
			'name'  => 'app_secret',
			'id'    => 'app_secret',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('app_secret', $unidade->fb_app_secret)
		);
		$this->data['access_token'] = array(
			'name'  => 'access_token',
			'id'    => 'access_token',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('access_token', $unidade->fb_access_token),
			'readonly' => true
		);
		$array_midias = array(""=>"Selecione");
		foreach($this->unidades_model->get_midias()->result() as $midia) {
			$array_midias[$midia->id] = $midia->descricao;
		}
		$this->data['midia'] = array(
			'name'  => 'midia',
			'id'    => 'midia',
            'onchange' => "loadEventos(this.value, ".$id.",'".base_url('unidades/')."')",
            'class' => 'form-control',
			'options' => $array_midias,
			'selected' => $this->form_validation->set_value('midia', $unidade->fb_midia_id)
		);

		$array_eventos = array(""=>"Selecione");
		if($unidade->fb_midia_id != "") {
			foreach($this->unidades_model->get_eventos($unidade->fb_midia_id, $id)->result() as $evento) {
				$array_eventos[$evento->id] = $evento->descricao;
			}
		}
		$this->data['evento'] = array(
			'name'  => 'evento',
			'id'    => 'evento',
            'class' => 'form-control',
			'options' => $array_eventos,
			'selected' => $this->form_validation->set_value('evento', $unidade->fb_evento_id)
		);
		$this->data['btn_access_token'] = array(
			'id' => 'btn_access_token',
			'content' => '<i class="fa fa-facebook-square" aria-hidden="true"></i> Continuar com Facebook',
			'type' => 'button',
            'class' => 'btn btn-primary btn-flat btn-facebook',
			'onclick' => 'gerarFbAccessToken();',
			'style' => 'margin-top:5px;'
		);

        /* Load Template */
        $this->template->admin_render('admin/unidades/facebook_api', $this->data);
	}

	public function has_fb_access_token() {
		$post = $_POST;
		$retorno = array();
		$exist = $this->unidades_model->get(array('select'=>'unidades.fb_access_token, unidades.fb_expires_at', 'where'=>'fb_app_id = "'.$post['app_id'].'" AND fb_expires_at > "'.date('Y-m-d H:i:s').'"', 'order_by'=>array('unidades.id', 'desc')));
        if($exist->num_rows() > 0)
        {
            $retorno["erro"] = false;
            $retorno['token'] = $exist->row()->fb_access_token;
            $retorno['expires_at'] = $exist->row()->fb_expires_at;
        } else {
        	$retorno["erro"] = true;
        }
        exit(json_encode($retorno));
	}

	public function update_fb_access_token() {
		$post = $_POST;
		$retorno = array();

		$retorno = $this->unidades_model->update_by_fb_app_id($post["app_id"], array("fb_access_token"=>$post["access_token"], "fb_expires_at"=>date('Y/m/d H:i:s', strtotime("+".$post["expires_at"]." seconds"))));
		exit(json_encode($retorno));
	}

	public function parametros_contrato($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "parametros_contrato"))
		{
			redirect('auth', 'refresh');
		}

		$unidade = $this->unidades_model->get(array('select'=>'*', 'where'=>'id = '.$id, 'order_by'=>array('id','desc')))->row();
		$status = $this->unidades_model->get_status($unidade->empresa_id);
		$historicos = $this->unidades_model->get_historicos_status($unidade->empresa_id);

		if($status->num_rows() == 0) {
			$this->session->set_flashdata('message', show_alert_error("É necessário importar os status do MaestriaTech para acessar a página."));
			redirect('unidades', 'refresh');
		}

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_unidades_parametros_contrato'), 'unidades/parametros_contrato');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$config = $this->unidades_model->get_config_contrato($id)->row();

		if (isset($_POST) && !empty($_POST))
		{
			$dados["LIG_STATUS_CONTRATO_01"] = ($this->input->post('matricula_aluno') == "") ? null : $this->input->post('matricula_aluno');
			$dados["LIG_STATUS_CONTRATO_02"] = ($this->input->post('pagamentro_matricula') == "") ? null : $this->input->post('pagamentro_matricula');
			$dados["LIG_STATUS_CONTRATO_03"] = ($this->input->post('primeira_presenca') == "") ? null : $this->input->post('primeira_presenca');
			$dados["LIG_STATUS_CONTRATO_04"] = ($this->input->post('sem_presenca') == "") ? null : $this->input->post('sem_presenca');
			$dados["LIG_STATUS_CONTRATO_06"] = ($this->input->post('cancelamento_contrato') == "") ? null : $this->input->post('cancelamento_contrato');
			$dados["LIG_STATUS_CONTRATO_05"] = ($this->input->post('matricula_aluno_pauta') == "") ? null : $this->input->post('matricula_aluno_pauta');
			$dados["NUM_FALTAS_CONTRATO_05"] = ($this->input->post('num_faltas') == "") ? null : $this->input->post('num_faltas');
			$dados["LIG_ID_STATUS_TURMA01"] = ($this->input->post('inicio_turma') == "") ? null : $this->input->post('inicio_turma');
			$dados["LIG_ID_STATUS_TURMA02"] = ($this->input->post('lancamento_pauta_inicial') == "") ? null : $this->input->post('lancamento_pauta_inicial');
			$dados["LIG_ID_STATUS_TURMA03"] = ($this->input->post('lancamento_pauta_final') == "") ? null : $this->input->post('lancamento_pauta_final');
			$dados["LIG_ID_STATUS_DESISTENCIA"] = ($this->input->post('matricula_desistencia') == "") ? null : $this->input->post('matricula_desistencia');
			$dados["NUM_DIAS_DESISTENCIA"] = ($this->input->post('dias_desistencia') == "") ? null : $this->input->post('dias_desistencia');
			$dados["LIG_ID_STATUS_NUNCA_ACESSOU"] = ($this->input->post('matricula_nunca_acessou') == "") ? null : $this->input->post('matricula_nunca_acessou');
			$dados["NUM_DIAS_NUNCA_ACESSOU"] = ($this->input->post('dias_nunca_acessou') == "") ? null : $this->input->post('dias_nunca_acessou');
			$dados["LIG_ID_ANULADO"] = ($this->input->post('anulado') == "") ? null : $this->input->post('anulado');
			$dados["STATUS_HISTORICO"] = ($this->input->post('status_historico') == "") ? null : $this->input->post('status_historico');
			$dados["LIG_ID_FILIAL"] = $id;
			$dados["LIG_ID_RESGATE_FINANCEIRO"] = ($this->input->post('resgate_financeiro') == "") ? null : $this->input->post('resgate_financeiro');
			$dados["LIG_ID_RESGATE_PEDAGOGICO"] = ($this->input->post('resgate_pedagogico') == "") ? null : $this->input->post('resgate_pedagogico');
			$dados["LIG_ID_CONCLUIDO"] = ($this->input->post('concluido') == "") ? null : $this->input->post('concluido');

			if($config)
				$config_save = $this->unidades_model->config_update($id, $dados);
			else
				$config_save = $this->unidades_model->config_create(array_filter($dados));

			if ($config_save)
			{
				$this->session->set_flashdata('message', show_alert_success($this->lang->line('edit_config_saved')));
			}
			else
			{
				$this->session->set_flashdata('message', show_alert_error($this->unidades_model->errors()));
			}

			redirect('unidades', 'refresh');
		}

        $status_options = array(""=>"Selecione");
        foreach ($status->result() as $s) {
            $status_options[$s->id] = $s->descricao;
        }
        $this->data['matricula_aluno'] = array(
            'name'  => 'matricula_aluno',
            'id'    => 'matricula_aluno',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('matricula_aluno', @$config->LIG_STATUS_CONTRATO_01)),
        );
        $this->data['pagamentro_matricula'] = array(
            'name'  => 'pagamentro_matricula',
            'id'    => 'pagamentro_matricula',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('pagamentro_matricula', @$config->LIG_STATUS_CONTRATO_02)),
        );
        $this->data['primeira_presenca'] = array(
            'name'  => 'primeira_presenca',
            'id'    => 'primeira_presenca',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('primeira_presenca', @$config->LIG_STATUS_CONTRATO_03)),
        );
        $this->data['sem_presenca'] = array(
            'name'  => 'sem_presenca',
            'id'    => 'sem_presenca',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('sem_presenca', @$config->LIG_STATUS_CONTRATO_04)),
        );
        $this->data['cancelamento_contrato'] = array(
            'name'  => 'cancelamento_contrato',
            'id'    => 'cancelamento_contrato',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('cancelamento_contrato', @$config->LIG_STATUS_CONTRATO_06)),
        );
        $this->data['anulado'] = array(
            'name'  => 'anulado',
            'id'    => 'anulado',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('anulado', @$config->LIG_ID_ANULADO)),
        );
        $this->data['resgate_financeiro'] = array(
            'name'  => 'resgate_financeiro',
            'id'    => 'resgate_financeiro',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('resgate_financeiro', @$config->LIG_ID_RESGATE_FINANCEIRO)),
        );
        $this->data['resgate_pedagogico'] = array(
            'name'  => 'resgate_pedagogico',
            'id'    => 'resgate_pedagogico',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('resgate_pedagogico', @$config->LIG_ID_RESGATE_PEDAGOGICO)),
        );
        $this->data['concluido'] = array(
            'name'  => 'concluido',
            'id'    => 'concluido',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('concluido', @$config->LIG_ID_CONCLUIDO)),
        );
        $this->data['matricula_aluno_pauta'] = array(
            'name'  => 'matricula_aluno_pauta',
            'id'    => 'matricula_aluno_pauta',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('matricula_aluno_pauta', @$config->LIG_STATUS_CONTRATO_05)),
        );
        $this->data['num_faltas'] = array(
            'name'  => 'num_faltas',
            'id'    => 'num_faltas',
            'class' => 'form-control',
			'type'  => 'text',
            'value' => ($this->form_validation->set_value('num_faltas', @$config->NUM_FALTAS_CONTRATO_05)),
        );
        $this->data['inicio_turma'] = array(
            'name'  => 'inicio_turma',
            'id'    => 'inicio_turma',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('inicio_turma', @$config->LIG_ID_STATUS_TURMA01)),
        );
        $this->data['lancamento_pauta_inicial'] = array(
            'name'  => 'lancamento_pauta_inicial',
            'id'    => 'lancamento_pauta_inicial',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('lancamento_pauta_inicial', @$config->LIG_ID_STATUS_TURMA02)),
        );
        $this->data['lancamento_pauta_final'] = array(
            'name'  => 'lancamento_pauta_final',
            'id'    => 'lancamento_pauta_final',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('lancamento_pauta_final', @$config->LIG_ID_STATUS_TURMA03)),
        );
        $this->data['matricula_desistencia'] = array(
            'name'  => 'matricula_desistencia',
            'id'    => 'matricula_desistencia',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('matricula_desistencia', @$config->LIG_ID_STATUS_DESISTENCIA)),
        );
        $this->data['dias_desistencia'] = array(
            'name'  => 'dias_desistencia',
            'id'    => 'dias_desistencia',
            'class' => 'form-control',
			'type'  => 'text',
            'value' => ($this->form_validation->set_value('dias_desistencia', @$config->NUM_DIAS_DESISTENCIA)),
        );
        $this->data['matricula_nunca_acessou'] = array(
            'name'  => 'matricula_nunca_acessou',
            'id'    => 'matricula_nunca_acessou',
            'class' => 'form-control',
            'options' => $status_options,
            'selected' => ($this->form_validation->set_value('matricula_nunca_acessou', @$config->LIG_ID_STATUS_NUNCA_ACESSOU)),
        );
        $historicos_options = array(""=>"Selecione");
        foreach ($historicos->result() as $h) {
            $historicos_options[$h->id] = $h->descricao;
        }
        $this->data['status_historico'] = array(
            'name'  => 'status_historico',
            'id'    => 'status_historico',
            'class' => 'form-control',
            'options' => $historicos_options,
            'selected' => ($this->form_validation->set_value('status_historico', @$config->STATUS_HISTORICO)),
        );
        $this->data['dias_nunca_acessou'] = array(
            'name'  => 'dias_nunca_acessou',
            'id'    => 'dias_nunca_acessou',
            'class' => 'form-control',
			'type'  => 'text',
            'value' => ($this->form_validation->set_value('dias_nunca_acessou', @$config->NUM_DIAS_NUNCA_ACESSOU)),
        );

        /* Load Template */
        $this->template->admin_render('admin/unidades/parametros_contrato', $this->data);
	}

	public function cursos($id)
	{
        if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "index"))
        {
            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->data['breadcrumb'] = $this->breadcrumbs->show();
            $this->data['unidade'] = $this->unidades_model->get(array('select'=>'unidades.*', 'where'=>'unidades.id = '.$id.' and unidades.empresa_id = '.$this->session->userdata('empresa_id') ,'order_by'=>array('unidades.id', 'desc')))->result()[0];
            $this->data['message'] = $this->session->flashdata('message');
			$this->data['cursos'] = [];
			$this->data['cursos_filial'] = [];

			$sql = "SELECT c.id_curso, c.descricao, f.LIG_ID_FILIAL id_filial
					FROM curso c LEFT JOIN curso_filial f ON c.id_curso = f.LIG_ID_CURSO AND f.LIG_ID_FILIAL = $id
					WHERE c.empresa_id = ".$this->session->userdata('empresa_id')." AND c.ativo = 'S'
					GROUP BY c.id_curso ORDER BY c.descricao";

			foreach($this->db->query($sql)->result() as $curso){
				if($curso->id_filial == null){
					$this->data['cursos'][] = $curso;
				}else{
					$this->data['cursos_filial'][] = $curso;
				}
			}
			
            /* Load Template */
            $this->template->admin_render('admin/unidades/cursos', $this->data);
        }
	}

	public function cursoSalvar($id)
	{
		if (isset($_POST) && ! empty($_POST)){
			if($unidade = $this->db->query("SELECT id FROM unidades WHERE id = $id AND empresa_id = ".$this->session->userdata('empresa_id'))->result()){	
				if($curso = $this->db->query("SELECT id_curso FROM curso WHERE descricao = '".$_POST['curso']."'")->result()){
					$sql = "INSERT INTO curso_filial(lig_id_filial, lig_id_curso, data_cadastro) VALUES(".$unidade[0]->id.",".$curso[0]->id_curso.",now())";
					$this->db->query($sql);
				}
			}
		}

		redirect('unidades/cursos/'.$id);
	}

	public function cursoDeletar($id_unidade, $id_curso){
		if($curso_filial = $this->db->query("SELECT * FROM curso_filial WHERE lig_id_filial = $id_unidade AND lig_id_curso = $id_curso")->result()){
			$this->db->query("DELETE FROM curso_filial WHERE lig_id_filial = $id_unidade AND lig_id_curso = $id_curso");
		}
		redirect('unidades/cursos/'.$id_unidade);
	}


	public function delete()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("unidades", "delete"))
        {
            redirect('auth/login', 'refresh');
        }
        elseif ( ! $this->ion_auth->is_admin())
		{
            return show_error('You must be an administrator to view this page.');
        }
        else
        {
            $this->load->view('admin/unidades/delete');
        }
	}

	public function edit($id = null)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("unidades", "edit"))
		{
			redirect('auth', 'refresh');
		}
        $unidade = $this->unidade_da_empresa($id);
        if (!$unidade) {
            $this->session->set_flashdata('message', show_alert_error('Filial não encontrada.'));
            redirect('unidades', 'refresh');
        }
        $this->formulario($unidade);
	}

	public function activate($id = NULL)
	{
        $this->alterar_status($id, 'activate');
	}

	public function deactivate($id = NULL)
	{
        $this->alterar_status($id, 'deactivate');
	}

    private function alterar_status($id, $acao)
    {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('unidades', $acao)) {
            redirect('auth/login', 'refresh');
        }
        $unidade = $this->unidade_da_empresa($id);
        $ok = $unidade && ($acao === 'activate' ? $this->unidades_model->activate($unidade->id) : $this->unidades_model->deactivate($unidade->id));
        if ($ok) {
            $this->session->set_flashdata('message', show_alert_success('Filial "' . html_escape($unidade->unidade) . '" ' . ($acao === 'activate' ? 'ativada.' : 'inativada.')));
        } else {
            $this->session->set_flashdata('message', show_alert_error('Não foi possível alterar a filial.'));
        }
        redirect('unidades', 'refresh');
    }

    private function unidade_da_empresa($id)
    {
        return $this->db->where('id', (int) $id)
            ->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->get('unidades')->row();
    }

    // Criação ($unidade = null) e edição compartilham o formulário admin/unidades/_form.
    private function formulario($unidade)
    {
        $editando = $unidade !== null;
        $this->breadcrumbs->unshift(2, lang($editando ? 'menu_unidades_edit' : 'menu_unidades_create'), $editando ? 'unidades/edit/' . (int) $unidade->id : 'unidades/create');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

        $tipo = $this->input->post('tipo') === 'F' ? 'F' : 'J';
        $this->form_validation->set_rules('status', 'Status', 'required|in_list[s,n]');
        $this->form_validation->set_rules('tipo', 'Tipo', 'required|in_list[J,F]');
        if ($tipo === 'J') {
            $this->form_validation->set_rules('cnpj', 'CNPJ', 'required|validar_cnpj');
            $this->form_validation->set_rules('razao_social', 'Razão social', 'trim|required');
            $this->form_validation->set_rules('fantasia', 'Nome fantasia', 'trim|required');
        } else {
            $this->form_validation->set_rules('cpf', 'CPF', 'required|validar_cpf');
            $this->form_validation->set_rules('rg', 'RG', 'trim|required');
            $this->form_validation->set_rules('nome', 'Nome', 'trim|required');
        }
        $this->form_validation->set_rules('telefone1', 'Telefone', 'trim|required');
        $this->form_validation->set_rules('email', 'E-mail', 'trim|required|valid_email');
        $this->form_validation->set_rules('cep', 'CEP', 'trim|required');
        $this->form_validation->set_rules('logradouro', 'Logradouro', 'trim|required');
        $this->form_validation->set_rules('numero', 'Número', 'trim|required');
        $this->form_validation->set_rules('bairro', 'Bairro', 'trim|required');
        $this->form_validation->set_rules('cidade', 'Cidade', 'trim|required');
        $this->form_validation->set_rules('uf', 'UF', 'trim|required');

        if ($this->input->post() && $this->form_validation->run() == TRUE) {
            if ($tipo === 'J') {
                $dados = array('cnpj' => $this->input->post('cnpj'), 'cpf' => '', 'rg' => '', 'razao_social' => $this->input->post('razao_social'), 'unidade' => $this->input->post('fantasia'));
            } else {
                $dados = array('cpf' => $this->input->post('cpf'), 'rg' => $this->input->post('rg'), 'cnpj' => '', 'razao_social' => '', 'unidade' => $this->input->post('nome'));
            }
            $dados += array(
                'actived' => $this->input->post('status'),
                'tipo_cliente' => $tipo,
                'tipo' => $tipo,
                'gestor' => (string) $this->input->post('gestor'),
                'email' => $this->input->post('email'),
                'site' => (string) $this->input->post('site'),
                'endereco' => $this->input->post('logradouro') . ', ' . $this->input->post('bairro') . ', ' . $this->input->post('numero'),
                'rua' => $this->input->post('logradouro'),
                'numero' => $this->input->post('numero'),
                'bairro' => $this->input->post('bairro'),
                'cidade' => $this->input->post('cidade'),
                'uf' => $this->input->post('uf'),
                'cep' => $this->input->post('cep'),
                'telefone1' => $this->input->post('telefone1'),
                'telefone2' => (string) $this->input->post('telefone2'),
                'agente_encaminhamento' => (string) $this->input->post('responsavel'),
                'caracteristica' => $this->input->post('caracteristica') ? (int) $this->input->post('caracteristica') : null,
                'empresa_id' => (int) $this->session->userdata('empresa_id'),
            );

            if ($editando) {
                $pode_ver_token = $this->pode_gerenciar_token_api();
                $dados['modified'] = date('Y-m-d H:i:s');
                $ok = $this->unidades_model->update($unidade->id, $dados);
                if ($ok) {
                    // Dados do APP por produto habilitado.
                    // No produto Maestria a API é única (api.maestriatech.com.br), validando prefixo do banco e token.
                    // Apenas administradores e desenvolvedores podem ver/alterar token_api.
                    $produtos_post = $this->input->post('produtos_app');
                    $instalaveis = $this->produtos_instalaveis();
                    if (is_array($produtos_post)) {
                        foreach ($produtos_post as $id_produto => $campos) {
                            $update_hp = array();
                            $eh_maestria = in_array((int) $id_produto, $instalaveis, true);
                            if (!$eh_maestria && isset($campos['url_node'])) {
                                $update_hp['url_node'] = trim((string) $campos['url_node']);
                            }
                            if ($pode_ver_token && isset($campos['token_api'])) {
                                $update_hp['token_api'] = trim((string) $campos['token_api']);
                            }
                            if ($eh_maestria) {
                                if (isset($campos['prefixo_banco'])) { $update_hp['prefixo_banco'] = substr(trim((string) $campos['prefixo_banco']), 0, 50); }
                                if (isset($campos['ip_servidor'])) { $update_hp['ip_servidor'] = substr(trim((string) $campos['ip_servidor']), 0, 45); }
                            }
                            if ($update_hp) {
                                $this->db->update('habilitacoes_produto', $update_hp, array('id_cliente' => (int) $unidade->id, 'id_produto' => (int) $id_produto));
                            }
                        }
                    }
                }
            } else {
                $permitir_repetido = $this->input->post('confirmar_repetido') === '1';
                $ok = $this->unidades_model->create($dados, $permitir_repetido);
                if (!$ok && !$permitir_repetido) {
                    // Mesmo CNPJ/CPF de outra filial da empresa: pode ser legítimo, então pede confirmação.
                    $this->data['documento_repetido'] = true;
                }
            }
            if ($ok) {
                $this->session->set_flashdata('message', show_alert_success('Filial "' . html_escape($dados['unidade']) . '" ' . ($editando ? 'atualizada.' : 'criada.')));
                redirect('unidades', 'refresh');
            }
            $this->data['message'] = !empty($this->data['documento_repetido'])
                ? show_alert_warning('Já existe outra filial nesta empresa com este ' . ($tipo === 'J' ? 'CNPJ' : 'CPF') . '. Se for um cadastro separado de propósito, confirme.' .
                    '<p style="margin-top:10px;"><button type="button" class="btn btn-warning btn-sm js-confirmar-repetido"><i class="fa fa-check"></i> Cadastrar mesmo assim</button></p>')
                : show_alert_error($this->unidades_model->errors() ? $this->unidades_model->errors() : 'Não foi possível salvar a filial.');
        } elseif ($this->input->post()) {
            $this->data['message'] = show_alert_error(validation_errors());
        }

        $pode_ver_token = $this->pode_gerenciar_token_api();
        $produtos_app = array();
        $numeros = null;
        if ($editando) {
            $produtos_app = $this->db->select('hp.id_produto, hp.url_node, hp.token_api, hp.prefixo_banco, hp.ip_servidor, hp.status, hp.periodo_fim, p.nome, p.instala_sistema')
                ->from('habilitacoes_produto hp')->join('produtos p', 'hp.id_produto = p.id')
                ->where('hp.id_cliente', (int) $unidade->id)->order_by('p.nome')->get()->result();
            if (!$pode_ver_token) {
                foreach ($produtos_app as $item_app) {
                    $item_app->token_api = '';
                }
            }
            $numeros = $this->db->query("SELECT
                    (SELECT COUNT(*) FROM habilitacoes_produto hp WHERE hp.id_cliente = ? AND hp.status = 'S' AND hp.periodo_fim >= CURDATE()) AS produtos,
                    (SELECT COUNT(DISTINCT uu.user_id) FROM user_unidade uu JOIN users us ON us.id = uu.user_id AND us.active = 1 WHERE uu.unidade_id = ?) AS usuarios,
                    (SELECT COUNT(*) FROM chamado c WHERE c.unidade_id = ? AND c.created >= CURDATE() - INTERVAL 90 DAY) AS chamados_90",
                array((int) $unidade->id, (int) $unidade->id, (int) $unidade->id))->row();
        }

        $post = $this->input->post();
        $atual = function ($campo, $coluna = null) use ($post, $editando, $unidade) {
            if ($post) {
                return (string) $this->input->post($campo);
            }
            $coluna = $coluna ? $coluna : $campo;
            return $editando && isset($unidade->$coluna) ? (string) $unidade->$coluna : '';
        };
        $tipo_atual = $post ? $tipo : ($editando && $unidade->tipo === 'F' ? 'F' : 'J');
        $this->data['valores'] = array(
            'tipo' => $tipo_atual,
            'status' => $post ? (string) $this->input->post('status') : ($editando ? ($unidade->actived === 's' ? 's' : 'n') : 's'),
            'cnpj' => $atual('cnpj'),
            'razao_social' => $atual('razao_social'),
            'fantasia' => $post ? (string) $this->input->post('fantasia') : ($editando && $tipo_atual === 'J' ? $unidade->unidade : ''),
            'cpf' => $atual('cpf'),
            'rg' => $atual('rg'),
            'nome' => $post ? (string) $this->input->post('nome') : ($editando && $tipo_atual === 'F' ? $unidade->unidade : ''),
            'caracteristica' => $atual('caracteristica'),
            'gestor' => $atual('gestor'),
            'responsavel' => $atual('responsavel', 'agente_encaminhamento'),
            'telefone1' => $atual('telefone1'),
            'telefone2' => $atual('telefone2'),
            'email' => $atual('email'),
            'site' => $atual('site'),
            'cep' => $atual('cep'),
            // Cadastros antigos têm o endereço só em "endereco".
            'logradouro' => ($post || !$editando || (string) $unidade->rua !== '') ? $atual('logradouro', 'rua') : (string) $unidade->endereco,
            'numero' => $atual('numero'),
            'bairro' => $atual('bairro'),
            'cidade' => $atual('cidade'),
            'uf' => $atual('uf'),
        );

        $integracoes = array();
        if ($editando) {
            foreach (array(
                'recursos_ws' => array('fa-server', 'Recursos Webservice'),
                'facebook_api' => array('fa-facebook-square', 'Facebook API'),
                'rd_station' => array('fa-registered', 'RD Station'),
                'parametros_contrato' => array('fa-cogs', 'Parâmetros de contrato'),
                'iugu' => array('fa-credit-card', 'Iugu'),
                'cursos' => array('fa-book', 'Cursos'),
            ) as $metodo => $acao) {
                if ($this->ion_auth->has_permissao('unidades', $metodo)) {
                    $integracoes[$metodo] = $acao;
                }
            }
        }

        $this->data['modo'] = $editando ? 'edit' : 'create';
        $this->data['unidade'] = $unidade;
        $this->data['numeros'] = $numeros;
        $this->data['produtos_app'] = $produtos_app;
        $this->data['pode_ver_token_api'] = $pode_ver_token;
        $andamento = $editando ? $this->db->select('id, produto_id')->where('unidade_id', (int) $unidade->id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->group_start()->where_in('situacao', array('aguardando', 'executando'))->or_group_start()->where('situacao', 'concluido')->where('aplicada_em IS NULL', null, false)->group_end()->group_end()
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 12 * 3600))->order_by('id', 'DESC')->limit(1)->get('implantacoes_saxweb')->row() : null;
        $this->data['implantacao_andamento'] = $andamento ? (int) $andamento->id : 0;
        $this->data['implantacao_andamento_produto'] = $andamento ? (int) $andamento->produto_id : 0;
        $this->load->model('contratacao_model');
        $this->data['contratacao_ok'] = $editando && $pode_ver_token && $this->contratacao_model->disponivel();
        $this->data['token_contratacao'] = $this->data['contratacao_ok'] ? $this->contratacao_model->token_da_unidade($unidade->id, $this->session->userdata('empresa_id')) : null;
        $this->data['integracoes'] = $integracoes;
        $this->data['caracteristicas'] = $this->unidades_model->get_caracteristicas()->result();
        $this->data['ufs'] = get_uf();

        $this->template->admin_render('admin/unidades/_form', $this->data);
    }

    /**
     * Apenas administradores e desenvolvedores da empresa atual podem ver e gerar
     * o token de acesso à API dentro do cadastro da unidade.
     */
    private function pode_gerenciar_token_api()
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
        $row = $this->db->query("SELECT 1
                FROM users_groups ug
                JOIN `groups` g ON g.id = ug.group_id
                WHERE ug.user_id = ? AND g.empresa_id = ?
                  AND LOWER(TRIM(g.name)) IN ('admin', 'administrador', 'desenvolvedor')
                LIMIT 1",
            array($user_id, $empresa_id))->row();
        return (bool) $row;
    }

    /**
     * POST unidades/gerar_token_api { unidade_id, produto_id }
     * Gera e grava um token criptograficamente seguro em habilitacoes_produto.token_api.
     * Restrito a administradores e desenvolvedores.
     */
    public function gerar_token_api()
    {
        $this->output->set_content_type('application/json');
        if ($this->input->method() !== 'post') {
            $this->output->set_status_header(405)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Método não permitido.')));
            return;
        }
        if (!$this->pode_gerenciar_token_api()) {
            $this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem gerar o token da API.')));
            return;
        }

        $unidade_id = (int) $this->input->post('unidade_id');
        $produto_id = (int) $this->input->post('produto_id');
        $empresa_id = (int) $this->session->userdata('empresa_id');
        if ($unidade_id <= 0 || $produto_id <= 0) {
            $this->output->set_status_header(422)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Informe a unidade e o produto.')));
            return;
        }

        $habilitacao = $this->db->query("SELECT hp.id, hp.status
                FROM habilitacoes_produto hp
                JOIN unidades u ON u.id = hp.id_cliente
                WHERE hp.id_cliente = ? AND hp.id_produto = ? AND u.empresa_id = ?
                ORDER BY hp.id DESC
                LIMIT 1",
            array($unidade_id, $produto_id, $empresa_id))->row();

        if (!$habilitacao) {
            $this->output->set_status_header(404)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Habilitação não encontrada para esta unidade.')));
            return;
        }
        if ($habilitacao->status !== 'S') {
            $this->output->set_status_header(422)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Só é possível gerar token para produtos habilitados e ativos.')));
            return;
        }

        // Produto com base própria (Produtos > "Permite instalar o sistema"): o token é gerado pela API no banco do cliente
        // (<prefixo>_principal.parametro_api_sax, ativo e com tudo liberado), sem o desktop, e a habilitação guarda token, prefixo e IP.
        if (in_array($produto_id, $this->produtos_instalaveis(), true)) {
            $this->token_api_na_base($habilitacao, $unidade_id);
            return;
        }

        $bytes = false;
        if (function_exists('random_bytes')) {
            try { $bytes = random_bytes(24); } catch (Exception $e) { $bytes = false; }
        }
        if ($bytes === false && function_exists('openssl_random_pseudo_bytes')) {
            $forte = false;
            $tmp = openssl_random_pseudo_bytes(24, $forte);
            if ($tmp !== false && $forte) {
                $bytes = $tmp;
            }
        }
        if ($bytes === false) {
            $this->output->set_status_header(500)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Não foi possível gerar um token seguro neste servidor.')));
            return;
        }

        $token = 'mt_' . bin2hex($bytes);
        $this->db->where('id', (int) $habilitacao->id)->update('habilitacoes_produto', array(
            'token_api' => $token,
            'data_atualizacao' => date('Y-m-d H:i:s'),
            'atualizado_por' => (int) $this->session->userdata('user_id') ?: null,
        ));

        $this->output->set_status_header(200)->set_output(json_encode(array('ok' => true, 'token' => $token)));
    }

    /** Parte de gerar_token_api para produto com base própria: chama POST /implantacao/token da API e grava na habilitação. */
    private function token_api_na_base($habilitacao, $unidade_id)
    {
        $prefixo = trim((string) $this->input->post('prefixo'));
        $ip = trim((string) $this->input->post('ip'));
        $erros = array();
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{1,39}$/', $prefixo)) { $erros[] = 'Preencha o prefixo do banco (letras, números e _, começando por letra).'; }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { $erros[] = 'Preencha o IP do servidor de banco: o token é gravado no banco do cliente.'; }
        if ($erros) {
            $this->output->set_status_header(422)->set_output(json_encode(array('ok' => false, 'mensagem' => implode(' ', $erros))));
            return;
        }

        $this->load->library('implantacao_saxweb');
        $r = $this->implantacao_saxweb->gerar_token($prefixo, $ip);
        if ($r['erro'] !== '') {
            $this->output->set_status_header(422)->set_output(json_encode(array('ok' => false, 'mensagem' => $r['erro'])));
            return;
        }
        if ($r['status'] !== 201 || empty($r['corpo']['token'])) {
            $mensagem_api = isset($r['corpo']['message']) ? $r['corpo']['message'] : '';
            $prefixo_ausente = isset($r['corpo']['codigo']) && $r['corpo']['codigo'] === 'prefixo_nao_encontrado';
            $mapa = array(
                401 => 'A API recusou o segredo de implantação deste portal. Confira IMPLANTACAO_SAXWEB_TOKEN.',
                403 => $mensagem_api ?: 'O servidor de banco informado não está liberado na API (IMPLANTACAO_SERVIDORES).',
                // 404 sem o código: a API ainda não tem esta rota
                404 => $prefixo_ausente ? ($mensagem_api ?: 'O prefixo ' . $prefixo . ' não foi encontrado no servidor de banco ' . $ip . '. Confira o IP do banco.') : 'A API não tem a geração de token: atualize a API.',
                422 => $mensagem_api ?: 'A API recusou os dados.',
                429 => 'A API bloqueou temporariamente este portal (muitas tentativas).',
                502 => $mensagem_api ?: 'A API não conseguiu conectar no servidor de banco.',
                503 => $mensagem_api ?: 'A geração de token está desligada na API (IMPLANTACAO_TOKEN).',
            );
            $mensagem = isset($mapa[$r['status']]) ? $mapa[$r['status']] : 'A API respondeu com erro (' . $r['status'] . ').';
            $this->output->set_status_header(in_array($r['status'], array(403, 404, 422), true) ? $r['status'] : 422)->set_output(json_encode(array('ok' => false, 'mensagem' => $mensagem)));
            return;
        }

        $token = (string) $r['corpo']['token'];
        $this->db->where('id', (int) $habilitacao->id)->update('habilitacoes_produto', array(
            'token_api' => $token,
            'prefixo_banco' => substr($prefixo, 0, 50),
            'ip_servidor' => substr($ip, 0, 45),
            'data_atualizacao' => date('Y-m-d H:i:s'),
            'atualizado_por' => (int) $this->session->userdata('user_id') ?: null,
        ));
        // Sem o token na auditoria: só o prefixo e o servidor
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'unidades', 'metodo' => 'gerar_token_api',
            'obs' => 'Token da API gerado no banco do cliente para a filial ' . (int) $unidade_id . ' (prefixo ' . $prefixo . ', servidor ' . $ip . ').'));
        $this->output->set_status_header(200)->set_output(json_encode(array('ok' => true, 'token' => $token, 'prefixo' => $prefixo, 'ip' => $ip)));
    }

    /**
     * POST unidades/gerar_token_contratacao { unidade_id }
     * Gera o token de integração da filial para a API de contratação (contratacao/produtos e contratacao/contratar). O token completo
     * só é devolvido aqui; o banco guarda o hash. Gerar de novo invalida o anterior. Restrito a administradores e desenvolvedores.
     */
    public function gerar_token_contratacao()
    {
        $unidade_id = $this->token_contratacao_validar();
        if (!$unidade_id) {
            return;
        }
        $token = $this->contratacao_model->gerar_token($unidade_id, (int) $this->session->userdata('empresa_id'));
        if ($token === false) {
            $this->output->set_status_header(500)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Não foi possível gerar um token seguro neste servidor.')));
            return;
        }
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'unidades', 'metodo' => 'gerar_token_contratacao', 'obs' => 'unidade_id=' . $unidade_id));
        $this->output->set_status_header(200)->set_output(json_encode(array('ok' => true, 'token' => $token)));
    }

    // POST unidades/revogar_token_contratacao { unidade_id }
    public function revogar_token_contratacao()
    {
        $unidade_id = $this->token_contratacao_validar();
        if (!$unidade_id) {
            return;
        }
        $ok = $this->contratacao_model->revogar_token($unidade_id, (int) $this->session->userdata('empresa_id'));
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'unidades', 'metodo' => 'revogar_token_contratacao', 'obs' => 'unidade_id=' . $unidade_id));
        $this->output->set_status_header($ok ? 200 : 404)->set_output(json_encode(array('ok' => (bool) $ok, 'mensagem' => $ok ? 'Token revogado.' : 'Esta filial não tem token.')));
    }

    // Confere método, permissão e filial da empresa; devolve o id da unidade ou 0 depois de responder o erro.
    private function token_contratacao_validar()
    {
        $this->output->set_content_type('application/json');
        $this->load->model('contratacao_model');
        if ($this->input->method() !== 'post') {
            $this->output->set_status_header(405)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Método não permitido.')));
            return 0;
        }
        if (!$this->pode_gerenciar_token_api()) {
            $this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem gerenciar o token de contratação.')));
            return 0;
        }
        if (!$this->contratacao_model->disponivel()) {
            $this->output->set_status_header(503)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Aplique o script sql/2026-12-16_contratacao_produtos.sql no banco.')));
            return 0;
        }
        $unidade_id = (int) $this->input->post('unidade_id');
        $existe = $unidade_id > 0 && $this->db->where('id', $unidade_id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))->count_all_results('unidades') > 0;
        if (!$existe) {
            $this->output->set_status_header(404)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Filial não encontrada.')));
            return 0;
        }
        return $unidade_id;
    }

    /**
     * Ids dos produtos da empresa marcados em Produtos > "Permite instalar o sistema" (produtos.instala_sistema = 'S').
     */
    private function produtos_instalaveis()
    {
        $ids = array();
        if (!$this->db->field_exists('instala_sistema', 'produtos')) {
            return $ids;
        }
        foreach ($this->db->select('id')->where('empresa_id', (int) $this->session->userdata('empresa_id'))->where('instala_sistema', 'S')->get('produtos')->result() as $linha) {
            $ids[] = (int) $linha->id;
        }
        return $ids;
    }

    /**
     * Resposta JSON padrão das ações de implantação.
     */
    private function resposta_implantacao($status, $dados)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output(json_encode($dados));
    }

    /**
     * POST unidades/implantar_saxweb
     * Pede ao saxweb-api (POST /implantacao) para criar a base do cliente com o prefixo informado, cadastrar a empresa e o supervisor.
     * Restrito a administradores e desenvolvedores. A senha provisória do supervisor só passa por aqui: não é gravada nem registrada.
     */
    public function implantar_saxweb()
    {
        if ($this->input->method() !== 'post') {
            return $this->resposta_implantacao(405, array('ok' => false, 'mensagem' => 'Método não permitido.'));
        }
        if (!$this->pode_gerenciar_token_api()) {
            return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem implantar uma base.'));
        }
        $unidade = $this->unidade_da_empresa($this->input->post('unidade_id'));
        if (!$unidade) {
            return $this->resposta_implantacao(404, array('ok' => false, 'mensagem' => 'Filial não encontrada.'));
        }
        if ($unidade->tipo !== 'J' || preg_replace('/\D/', '', (string) $unidade->cnpj) === '') {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'A implantação exige uma filial pessoa jurídica com CNPJ.'));
        }

        $produto_id = (int) $this->input->post('produto_id');
        $produto = $this->db->where('id', $produto_id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))->get('produtos')->row();
        if (!$produto || !in_array($produto_id, $this->produtos_instalaveis(), true)) {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'Este produto não permite instalar o sistema (marque em Produtos > Permite instalar o sistema).'));
        }
        $habilitacao = $this->db->where('id_cliente', (int) $unidade->id)->where('id_produto', $produto_id)->order_by('id', 'DESC')->get('habilitacoes_produto')->row();
        if (!$habilitacao || $habilitacao->status !== 'S') {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'A filial não tem o produto ' . $produto->nome . ' habilitado e ativo.'));
        }
        if (trim((string) $habilitacao->prefixo_banco) !== '') {
            return $this->resposta_implantacao(409, array('ok' => false, 'mensagem' => 'Esta filial já tem prefixo de banco (' . $habilitacao->prefixo_banco . '): a base já foi implantada.'));
        }
        $andamento = $this->db->where('unidade_id', (int) $unidade->id)->where('produto_id', $produto_id)->where_in('situacao', array('aguardando', 'executando'))
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 12 * 3600))->get('implantacoes_saxweb')->row();
        if ($andamento) {
            return $this->resposta_implantacao(409, array('ok' => false, 'mensagem' => 'Já existe uma implantação em andamento para esta filial.', 'implantacao_id' => (int) $andamento->id));
        }

        $prefixo = strtolower(trim((string) $this->input->post('prefixo')));
        $ip = trim((string) $this->input->post('ip'));
        $regime = strtoupper(trim((string) $this->input->post('regime')));
        $nome = trim((string) $this->input->post('supervisor_nome'));
        $email = trim((string) $this->input->post('supervisor_email'));
        $apelido = strtoupper(trim((string) $this->input->post('supervisor_apelido')));
        $senha = (string) $this->input->post('supervisor_senha');
        $erros = array();
        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $prefixo)) { $erros[] = 'Prefixo: minúsculas, números e _, começando por letra (2 a 30).'; }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { $erros[] = 'IP do servidor de banco inválido.'; }
        if (!in_array($regime, array('S', 'N'), true)) { $erros[] = 'Informe o regime tributário (Simples Nacional ou regime normal).'; }
        if ($nome === '' || strlen($nome) > 50) { $erros[] = 'Nome do supervisor obrigatório (até 50 caracteres).'; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) { $erros[] = 'E-mail do supervisor inválido.'; }
        if ($apelido !== '' && !preg_match('/^[A-Z0-9._-]{3,20}$/', $apelido)) { $erros[] = 'Login do supervisor: 3 a 20 caracteres (letras, números, ponto, _ e -).'; }
        if (strlen($senha) < 8 || !preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) { $erros[] = 'Senha provisória: mínimo de 8 caracteres, com letras e números.'; }
        $ibge = preg_replace('/\D/', '', (string) $this->input->post('codigo_ibge'));
        if ($ibge !== '' && strlen($ibge) !== 7) { $erros[] = 'Código IBGE do município deve ter 7 dígitos.'; }
        if ($erros) {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => implode(' ', $erros), 'erros' => $erros));
        }
        $em_uso = $this->db->where('prefixo_banco', $prefixo)->where('id_produto', $produto_id)->count_all_results('habilitacoes_produto');
        if ($em_uso > 0) {
            return $this->resposta_implantacao(409, array('ok' => false, 'mensagem' => 'O prefixo "' . $prefixo . '" já é de outra filial.'));
        }

        $this->load->library('implantacao_saxweb');
        $corpo = array(
            'prefixo' => $prefixo,
            'ip' => $ip,
            'pacotes' => array('comercio'),
            'empresa' => array(
                'cnpj' => $unidade->cnpj,
                'razao_social' => $unidade->razao_social,
                'nome_fantasia' => $unidade->unidade,
                'inscricao_estadual' => trim((string) $this->input->post('inscricao_estadual')),
                'regime_tributario' => $regime,
                'cnae' => trim((string) $this->input->post('cnae')),
                'telefone' => $unidade->telefone1,
                'email' => $unidade->email,
                'site' => $unidade->site,
                'endereco' => array(
                    'cep' => $unidade->cep, 'logradouro' => $unidade->rua, 'numero' => $unidade->numero,
                    'complemento' => trim((string) $this->input->post('complemento')),
                    'bairro' => $unidade->bairro, 'cidade' => $unidade->cidade, 'uf' => $unidade->uf, 'codigo_ibge' => $ibge,
                ),
            ),
            'supervisor' => array('nome' => $nome, 'email' => $email, 'apelido' => $apelido, 'senha' => $senha),
        );
        $r = $this->implantacao_saxweb->iniciar($corpo);
        unset($corpo, $senha);

        if ($r['erro'] !== '') {
            // 422 (não 502): o Cloudflare troca o corpo de qualquer 5xx pela página dele; o CI3 só aceita códigos que conhece (424 dá erro)
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => $r['erro']));
        }
        $mensagem_api = isset($r['corpo']['message']) ? $r['corpo']['message'] : '';
        if ($r['status'] !== 202 || empty($r['corpo']['id'])) {
            $mapa = array(
                401 => 'A API recusou o segredo de implantação deste portal. Confira IMPLANTACAO_SAXWEB_TOKEN.',
                403 => $mensagem_api ?: 'O servidor de banco informado não está liberado na API.',
                409 => $mensagem_api ?: 'O prefixo já existe no servidor ou há outra implantação em andamento.',
                422 => $mensagem_api ?: 'A API recusou os dados.',
                429 => 'A API bloqueou temporariamente este portal (muitas tentativas).',
                503 => $mensagem_api ?: 'A implantação está desligada na API ou a base modelo não está pronta.',
            );
            $texto = isset($mapa[$r['status']]) ? $mapa[$r['status']] : 'A API respondeu com erro (' . $r['status'] . ').';
            $retorno = array('ok' => false, 'mensagem' => $texto);
            if (!empty($r['corpo']['erros']) && is_array($r['corpo']['erros'])) { $retorno['erros'] = $r['corpo']['erros']; $retorno['mensagem'] .= ' ' . implode(' ', $r['corpo']['erros']); }
            return $this->resposta_implantacao($r['status'] === 422 || $r['status'] === 409 || $r['status'] === 403 ? $r['status'] : 422, $retorno);
        }

        $agora = date('Y-m-d H:i:s');
        $this->db->insert('implantacoes_saxweb', array(
            'unidade_id' => (int) $unidade->id,
            'produto_id' => $produto_id,
            'empresa_id' => (int) $this->session->userdata('empresa_id'),
            'user_id' => (int) $this->session->userdata('user_id') ?: null,
            'api_id' => (string) $r['corpo']['id'],
            'prefixo' => $prefixo,
            'ip_servidor' => $ip,
            'situacao' => 'aguardando',
            'created_at' => $agora,
            'updated_at' => $agora,
        ));
        return $this->resposta_implantacao(200, array('ok' => true, 'implantacao_id' => (int) $this->db->insert_id()));
    }

    /**
     * GET unidades/implantacao_saxweb_status/<id da implantação no portal>
     * Consulta o andamento na API. Quando conclui, grava prefixo, IP e token da API na habilitação do produto (uma vez só).
     */
    public function implantacao_saxweb_status($id = null)
    {
        if (!$this->pode_gerenciar_token_api()) {
            return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Sem permissão.'));
        }
        $linha = $this->db->where('id', (int) $id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))->get('implantacoes_saxweb')->row();
        if (!$linha) {
            return $this->resposta_implantacao(404, array('ok' => false, 'mensagem' => 'Implantação não encontrada.'));
        }
        $saida = array('ok' => true, 'situacao' => $linha->situacao, 'etapas' => array(), 'avisos' => array(), 'erro' => $linha->erro, 'login' => $linha->login_supervisor, 'aplicada' => $linha->aplicada_em !== null, 'prefixo' => $linha->prefixo);

        $final = in_array($linha->situacao, array('concluido', 'erro'), true) && ($linha->situacao === 'erro' || $linha->aplicada_em !== null);
        if ($final) {
            return $this->resposta_implantacao(200, $saida);
        }

        $this->load->library('implantacao_saxweb');
        $r = $this->implantacao_saxweb->situacao($linha->api_id);
        if ($r['erro'] !== '') {
            // Falha de rede passageira: o andamento continua na API, a tela tenta de novo
            $saida['aviso_rede'] = $r['erro'];
            return $this->resposta_implantacao(200, $saida);
        }
        $agora = date('Y-m-d H:i:s');
        if ($r['status'] === 404) {
            $this->db->where('id', (int) $linha->id)->update('implantacoes_saxweb', array('situacao' => 'erro', 'erro' => 'A API não tem mais o andamento desta implantação (foi reiniciada ou passou de 12 horas). Confira se a base foi criada no servidor.', 'updated_at' => $agora));
            $saida['situacao'] = 'erro';
            $saida['erro'] = 'A API não tem mais o andamento desta implantação (foi reiniciada ou passou de 12 horas). Confira se a base foi criada no servidor.';
            return $this->resposta_implantacao(200, $saida);
        }
        if ($r['status'] !== 200 || !is_array($r['corpo'])) {
            $saida['aviso_rede'] = 'A API respondeu com erro (' . $r['status'] . ').';
            return $this->resposta_implantacao(200, $saida);
        }

        $api = $r['corpo'];
        $saida['situacao'] = isset($api['situacao']) ? $api['situacao'] : $linha->situacao;
        $saida['etapas'] = isset($api['etapas']) && is_array($api['etapas']) ? $api['etapas'] : array();
        $saida['avisos'] = isset($api['avisos']) && is_array($api['avisos']) ? $api['avisos'] : array();
        $saida['erro'] = isset($api['erro']) && $api['erro'] ? (string) $api['erro'] : '';
        $atualiza = array('situacao' => $saida['situacao'], 'etapa' => substr(isset($api['atual']) ? (string) $api['atual'] : '', 0, 120), 'erro' => substr($saida['erro'], 0, 500), 'updated_at' => $agora);

        if ($saida['situacao'] === 'concluido' && !empty($api['resultado']['token_api'])) {
            $resultado = $api['resultado'];
            $this->db->where('id_cliente', (int) $linha->unidade_id)->where('id_produto', (int) $linha->produto_id)->update('habilitacoes_produto', array(
                'prefixo_banco' => $linha->prefixo,
                'ip_servidor' => $linha->ip_servidor,
                'token_api' => (string) $resultado['token_api'],
                'data_atualizacao' => $agora,
                'atualizado_por' => (int) $this->session->userdata('user_id') ?: null,
            ));
            $atualiza['aplicada_em'] = $agora;
            $atualiza['login_supervisor'] = substr(isset($resultado['supervisor']['login']) ? (string) $resultado['supervisor']['login'] : '', 0, 20);
            $saida['aplicada'] = true;
            $saida['login'] = $atualiza['login_supervisor'];
        }
        $this->db->where('id', (int) $linha->id)->update('implantacoes_saxweb', $atualiza);
        return $this->resposta_implantacao(200, $saida);
    }

	/**
	 * POST unidades/consultar_cnpj
	 * Consulta o CNPJ na Receita Federal (ReceitaWS e, se falhar, BrasilAPI: os mesmos serviços do SAX desktop) para
	 * preencher o cadastro da filial. Não grava nada. Corpo: cnpj e, na edição, unidade_id (a própria filial não conta
	 * como duplicada). Respostas: 200 com dados, fonte e aviso (situação cadastral que não é ATIVA); 403 sem permissão;
	 * 405; 409 CNPJ já cadastrado em outra filial da empresa; 422 CNPJ inválido; 404 não encontrado na Receita;
	 * 502 os dois serviços fora do ar.
	 */
	public function consultar_cnpj()
	{
		if ($this->input->method() !== 'post') {
			return $this->resposta_implantacao(405, array('ok' => false, 'mensagem' => 'Método não permitido.'));
		}
		if ( ! $this->ion_auth->logged_in() OR ! ($this->ion_auth->has_permissao('unidades', 'create') OR $this->ion_auth->has_permissao('unidades', 'edit')))
		{
			return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Você não tem permissão para cadastrar filiais.'));
		}

		$cnpj = preg_replace('/\D/', '', (string) $this->input->post('cnpj'));
		if (strlen($cnpj) !== 14 OR ! validar_cnpj($cnpj)) {
			return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'CNPJ inválido. Confira os 14 dígitos.'));
		}

		// O mesmo CNPJ em outra filial da empresa: avisa antes de preencher (na edição, a própria filial não conta)
		$unidade_id = (int) $this->input->post('unidade_id');
		$this->db->select('id, unidade')
			->where('empresa_id', (int) $this->session->userdata('empresa_id'))
			->where("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = " . $this->db->escape($cnpj), null, false);
		if ($unidade_id > 0) {
			$this->db->where('id !=', $unidade_id);
		}
		$duplicada = $this->db->limit(1)->get('unidades')->row();
		if ($duplicada) {
			return $this->resposta_implantacao(409, array(
				'ok' => false,
				'mensagem' => 'Este CNPJ já está cadastrado na filial "' . $duplicada->unidade . '".',
				'duplicada' => array('id' => (int) $duplicada->id, 'nome' => $duplicada->unidade, 'url' => base_url('unidades/edit/' . (int) $duplicada->id)),
			));
		}

		$this->load->library('consulta_cnpj');
		$r = $this->consulta_cnpj->consultar($cnpj);
		if ( ! $r['ok']) {
			log_message('error', 'Consulta do CNPJ ' . $cnpj . ' falhou: ' . implode(' | ', $r['detalhes']));
			return $this->resposta_implantacao($r['status'], array('ok' => false, 'mensagem' => $r['mensagem']));
		}

		$dados = $r['dados'];
		$situacao = strtoupper($dados['situacao']);
		$aviso = '';
		if ($situacao !== '' AND $situacao !== 'ATIVA') {
			$aviso = 'Situação cadastral na Receita Federal: ' . $dados['situacao'] . ($dados['motivo_situacao'] !== '' ? ' (' . $dados['motivo_situacao'] . ')' : '') . '.';
		}
		return $this->resposta_implantacao(200, array('ok' => true, 'fonte' => $r['fonte'], 'dados' => $dados, 'aviso' => $aviso));
	}

	public function buscar_endereco() {
		$retorno = $this->curl->get('app.xkeysti.com.br/api/v1/getEnderecoByCep?cep='.$this->input->post('cep'));
		exit(json_decode($retorno));
	}

	public function buscar_eventos() {
		$eventos = $this->unidades_model->get_eventos($_POST["midia"], $_POST["unidade"]);
		$retorno = array();
		if($eventos->num_rows() > 0) {
			foreach ($eventos->result() as $value) {
				$retorno[$value->id] = $value->descricao;
			}
		}
		exit(json_encode($retorno));
	}

	public function rd_station($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "rd_station"))
		{
			redirect('auth', 'refresh');
		}

		$this->form_validation->set_rules('status', 'lang:create_validation_status_label', 'required');
		$this->form_validation->set_rules('client_id', 'lang:create_validation_client_id_label', 'required');
		$this->form_validation->set_rules('client_secret', 'lang:create_validation_client_secret_label', 'required');
		$this->form_validation->set_rules('token', 'lang:create_validation_token_label', 'required');
		$this->form_validation->set_rules('refresh_token', 'lang:create_validation_refresh_token_label', 'required');

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_unidades_rd_station'), 'unidades/rd_station');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$unidade = $this->unidades_model->get(array('select'=>'*', 'where'=>'id = '.$id, 'order_by'=>array('id','desc')))->row();

		$dados["rd_station_client_id"] = $this->input->post('client_id');
		$dados["rd_station_client_secret"] = $this->input->post('client_secret');
		$dados["rd_station_token"] = $this->input->post('token');
		$dados["rd_station_refresh_token"] = $this->input->post('refresh_token');
		$dados["rd_station_status"] = $this->input->post('status');

		if (isset($_POST) && !empty($_POST))
		{
			if ($this->form_validation->run() == TRUE)
			{
				$unidade_update = $this->unidades_model->update($id, $dados);

				if ($unidade_update)
				{
					$this->session->set_flashdata('message', show_alert_success($this->lang->line('edit_unidade_saved')));
				}
				else
				{
					$this->session->set_flashdata('message', show_alert_error($this->unidades_model->errors()));
				}
				redirect('unidades', 'refresh');
			} else {
				$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->unidades_model->errors() ? show_alert_error($this->unidades_model->errors()) : show_alert_error($this->session->flashdata('message'))));
			}
		}

		$this->data['id'] = $id;
		$this->data['unidade'] = $unidade;
		$this->data['status'] = $unidade->rd_station_status;
		$this->data['client_id'] = array(
			'name'  => 'client_id',
			'id'    => 'client_id',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('client_id', $unidade->rd_station_client_id)
		);
		$this->data['client_secret'] = array(
			'name'  => 'client_secret',
			'id'    => 'client_secret',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('client_secret', $unidade->rd_station_client_secret)
		);
		$this->data['token'] = array(
			'name'  => 'token',
			'id'    => 'token',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('token', $unidade->rd_station_token),
			'readonly' => true
		);
		$this->data['btn_token'] = array(
			'id' => 'btn_token',
			'content' => 'Gerar',
			'type' => 'button',
            'class' => 'btn btn-primary btn-flat',
			'onclick' => 'gerarRdToken();',
			'style' => 'margin-top:5px;'
		);

        /* Load Template */
        $this->template->admin_render('admin/unidades/rd_station', $this->data);
	}
	
	public function iugu($id)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $id OR empty($id) OR ! $this->ion_auth->has_permissao("unidades", "iugu"))
		{
			redirect('auth', 'refresh');
		}

		$this->form_validation->set_rules('token', 'lang:create_validation_token_label', 'required');
		$this->form_validation->set_rules('acc_id', 'lang:create_validation_acc_id_label', 'required');
		$this->form_validation->set_rules('status', 'lang:create_validation_status_label', 'required');

        /* Breadcrumbs */
        $this->breadcrumbs->unshift(2, lang('menu_unidades_iugu'), 'unidades/iugu');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

		$unidade = $this->unidades_model->get(array('select'=>'*', 'where'=>'id = '.$id, 'order_by'=>array('id','desc')))->row();

		$dados["iugu_token"] = $this->input->post('token');
		$dados["iugu_acc_id"] = $this->input->post('acc_id');
		$dados["iugu_status"] = $this->input->post('status');
		$dados["iugu_receb_boleto"] = serialize($this->input->post('receb_boleto'));
		$dados["iugu_receb_credito"] = serialize($this->input->post('receb_credito'));

		if (isset($_POST) && !empty($_POST))
		{
			if ($this->form_validation->run() == TRUE)
			{
				$unidade_update = $this->unidades_model->update($id, $dados);

				if ($unidade_update)
				{
					$this->session->set_flashdata('message', show_alert_success($this->lang->line('edit_unidade_saved')));
				}
				else
				{
					$this->session->set_flashdata('message', show_alert_error($this->unidades_model->errors()));
				}
				redirect('unidades', 'refresh');
			} else {
				$this->data['message'] = (validation_errors() ? show_alert_error(validation_errors()) : ($this->unidades_model->errors() ? show_alert_error($this->unidades_model->errors()) : show_alert_error($this->session->flashdata('message'))));
			}
		}

		$this->data['id'] = $id;
		$this->data['status'] = ($this->input->post('status')) ? $this->input->post('status') : $unidade->iugu_status;

		$this->data['token'] = array(
			'name'  => 'token',
			'id'    => 'token',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('token', $unidade->iugu_token)
		);
		$this->data['acc_id'] = array(
			'name'  => 'acc_id',
			'id'    => 'acc_id',
			'type'  => 'text',
            'class' => 'form-control',
			'value' => $this->form_validation->set_value('acc_id', $unidade->iugu_acc_id)
		);
		$array_receb = array();
		foreach($this->unidades_model->get_recebimentos($id)->result() as $receb) {
			$array_receb[$receb->CODIGO] = $receb->NOME;
		}
		$this->data['receb_boleto'] = array(
            'id'=>'receb_boleto',
            'name'=>'receb_boleto[]',
            'class'=>'multipleSelect', 
            'multiple'=>'multiple', 
            'options' => $array_receb, 
            'selected'=> ($this->input->post('receb_boleto')) ? $this->input->post('receb_boleto') : @unserialize($unidade->iugu_receb_boleto)
        );

		$this->data['receb_credito'] = array(
            'id'=>'receb_credito',
            'name'=>'receb_credito[]',
            'class'=>'multipleSelect', 
            'multiple'=>'multiple', 
            'options' => $array_receb, 
            'selected'=> ($this->input->post('receb_credito')) ? $this->input->post('receb_credito') : @unserialize($unidade->iugu_receb_credito)
        );

        /* Load Template */
        $this->template->admin_render('admin/unidades/iugu', $this->data);
	}
}
