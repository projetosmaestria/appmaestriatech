<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Produtos extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        /* Load :: Common */
        $this->lang->load('admin/produtos');
        $this->load->model('produtos_model');
        $this->load->helper('functions_helper');
        $this->load->library('form_validation');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_produtos'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_produtos'), 'produtos');
    }

	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("produtos", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $empresa_id = (int) $this->session->userdata('empresa_id');
        $contratacao = $this->contratacao_disponivel();
        $extra = $contratacao
            ? "p.valor_licenca, p.valor_manutencao, p.valor_implantacao, p.contratavel,"
            : "0 AS valor_licenca, 0 AS valor_manutencao, 0 AS valor_implantacao, 'N' AS contratavel,";
        $this->data['contratacao_ok'] = $contratacao;
        $this->data['produtos'] = $this->db->query("SELECT p.id, p.nome, p.aplicacao, p.descricao, p.status, $extra
                (SELECT COUNT(*) FROM modulos m WHERE m.id_produto = p.id AND m.status = 'S') AS modulos,
                (SELECT COUNT(DISTINCT hp.id_cliente) FROM habilitacoes_produto hp WHERE hp.id_produto = p.id AND hp.status = 'S' AND hp.periodo_fim >= CURDATE()) AS clientes,
                (SELECT COUNT(*) FROM chamado c WHERE c.produto_id = p.id AND c.created >= CURDATE() - INTERVAL 90 DAY) AS chamados_90,
                (SELECT pc.versao FROM _produtos_changelog pc WHERE pc.id_produto = p.id AND pc.status = 'S' ORDER BY pc.id DESC LIMIT 1) AS versao
            FROM produtos p
            WHERE p.empresa_id = ?
            ORDER BY p.status = 'S' DESC, p.nome", array($empresa_id))->result();
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['can_create'] = $this->ion_auth->has_permissao('produtos', 'create');
        $this->data['can_edit'] = $this->ion_auth->has_permissao('produtos', 'edit');
        $this->data['can_status'] = $this->ion_auth->has_permissao('produtos', 'deactivate') || $this->ion_auth->has_permissao('produtos', 'activate');
        $this->data['can_modulos'] = $this->ion_auth->has_permissao('produtos_modulos', 'index');

        $this->template->admin_render('admin/produtos/index', $this->data);
	}

	public function create()
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("produtos", "create"))
		{
			redirect('auth', 'refresh');
		}
        $this->formulario(null);
	}

	public function edit($id = null)
	{
		if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("produtos", "edit"))
		{
			redirect('auth', 'refresh');
		}
        $produto = $this->produto_da_empresa($id);
        if (!$produto) {
            $this->session->set_flashdata('message', show_alert_error('Produto não encontrado.'));
            redirect('produtos', 'refresh');
        }
        $this->formulario($produto);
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
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('produtos', $acao)) {
            redirect('auth/login', 'refresh');
        }
        $produto = $this->produto_da_empresa($id);
        $ok = $produto && ($acao === 'activate' ? $this->produtos_model->activate($produto->id) : $this->produtos_model->deactivate($produto->id));
        if ($ok) {
            $this->session->set_flashdata('message', show_alert_success('Produto "' . html_escape($produto->nome) . '" ' . ($acao === 'activate' ? 'ativado.' : 'inativado.')));
        } else {
            $this->session->set_flashdata('message', show_alert_error('Não foi possível alterar o produto.'));
        }
        redirect('produtos', 'refresh');
    }

    private function produto_da_empresa($id)
    {
        return $this->db->where('id', (int) $id)
            ->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->get('produtos')->row();
    }

    // As colunas da contratação vêm do script sql/2026-12-16_contratacao_produtos.sql; sem ele a tela segue como antes.
    private function contratacao_disponivel()
    {
        return $this->db->field_exists('contratavel', 'produtos') && $this->db->field_exists('email_corpo', 'produtos');
    }

    const ANEXOS_PASTA = 'upload/produtos_anexos/';
    const ANEXOS_MAX_KB = 10240;        // por arquivo
    const ANEXOS_MAX_TOTAL = 15728640;  // por produto: o e-mail não pode ficar pesado demais

    // Grava os arquivos enviados no campo anexos[] e devolve o aviso de erro ('' se tudo foi gravado).
    private function salvar_anexos($id_produto)
    {
        if (!$this->db->table_exists('produtos_anexos') || empty($_FILES['anexos']['name']) || !is_array($_FILES['anexos']['name'])) {
            return '';
        }
        $pasta = FCPATH . self::ANEXOS_PASTA;
        if (!is_dir($pasta)) {
            @mkdir($pasta, 0755, true);
            @file_put_contents($pasta . 'index.html', '');
            @file_put_contents($pasta . '.htaccess', "Order allow,deny\nDeny from all\n");
        }
        $total = (int) $this->db->select('COALESCE(SUM(tamanho), 0) AS total', false)->where('id_produto', (int) $id_produto)->get('produtos_anexos')->row()->total;
        $erros = array();
        $this->load->library('upload');
        $arquivos = $_FILES['anexos'];
        foreach (array_keys($arquivos['name']) as $i) {
            if ($arquivos['name'][$i] === '' || (int) $arquivos['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $nome_original = substr(basename((string) $arquivos['name'][$i]), 0, 200);
            if ($total + (int) $arquivos['size'][$i] > self::ANEXOS_MAX_TOTAL) {
                $erros[] = html_escape($nome_original) . ': o total de anexos do produto não pode passar de 15 MB.';
                continue;
            }
            $_FILES['anexo_unico'] = array('name' => $arquivos['name'][$i], 'type' => $arquivos['type'][$i], 'tmp_name' => $arquivos['tmp_name'][$i], 'error' => $arquivos['error'][$i], 'size' => $arquivos['size'][$i]);
            $this->upload->initialize(array(
                'upload_path' => $pasta,
                'allowed_types' => 'pdf|doc|docx|xls|xlsx|ppt|pptx|zip|rar|txt|png|jpg|jpeg',
                'max_size' => self::ANEXOS_MAX_KB,
                'encrypt_name' => true,
                'overwrite' => false,
            ), true);
            if (!$this->upload->do_upload('anexo_unico')) {
                $erros[] = html_escape($nome_original) . ': ' . strip_tags($this->upload->display_errors('', ''));
                continue;
            }
            $enviado = $this->upload->data();
            $total += (int) $enviado['file_size'] * 1024;
            $this->db->insert('produtos_anexos', array(
                'id_produto' => (int) $id_produto,
                'nome_original' => $nome_original,
                'arquivo' => $enviado['file_name'],
                'tamanho' => (int) filesize($enviado['full_path']),
                'mime' => substr((string) $enviado['file_type'], 0, 100),
                'data_cadastro' => date('Y-m-d H:i:s'),
                'cadastrado_por' => (int) $this->session->userdata('user_id') ?: null,
            ));
        }
        unset($_FILES['anexo_unico']);
        return $erros ? 'Alguns anexos não foram gravados: ' . implode(' ', $erros) : '';
    }

    // Baixa um anexo do e-mail do produto (só quem pode abrir o cadastro).
    public function anexo($id = null)
    {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('produtos', 'edit')) {
            redirect('auth/login', 'refresh');
        }
        $anexo = $this->anexo_da_empresa($id);
        $caminho = $anexo ? FCPATH . self::ANEXOS_PASTA . basename($anexo->arquivo) : '';
        if (!$anexo || !is_file($caminho)) {
            show_404();
        }
        $this->load->helper('download');
        force_download($anexo->nome_original, file_get_contents($caminho));
    }

    // POST produtos/remover_anexo { id }
    public function remover_anexo()
    {
        $this->output->set_content_type('application/json');
        if ($this->input->method() !== 'post' || !$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('produtos', 'edit')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Sem permissão.')));
            return;
        }
        $anexo = $this->anexo_da_empresa($this->input->post('id'));
        if (!$anexo) {
            $this->output->set_status_header(404)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Anexo não encontrado.')));
            return;
        }
        $this->db->delete('produtos_anexos', array('id' => (int) $anexo->id));
        @unlink(FCPATH . self::ANEXOS_PASTA . basename($anexo->arquivo));
        $this->output->set_output(json_encode(array('ok' => true)));
    }

    private function anexo_da_empresa($id)
    {
        if (!$this->db->table_exists('produtos_anexos')) {
            return null;
        }
        return $this->db->select('a.*')
            ->join('produtos p', 'p.id = a.id_produto')
            ->where('a.id', (int) $id)
            ->where('p.empresa_id', (int) $this->session->userdata('empresa_id'))
            ->get('produtos_anexos a')->row();
    }

    // Criação ($produto = null) e edição compartilham o formulário admin/produtos/_form.
    private function formulario($produto)
    {
        $editando = $produto !== null;
        $this->breadcrumbs->unshift(2, lang($editando ? 'menu_produtos_edit' : 'menu_produtos_create'), $editando ? 'produtos/edit/' . (int) $produto->id : 'produtos/create');
        $this->data['breadcrumb'] = $this->breadcrumbs->show();

        $this->form_validation->set_rules('nome', 'Nome', 'trim|required|max_length[255]');
        $this->form_validation->set_rules('aplicacao', 'Aplicação', 'trim|required|max_length[100]');
        $this->form_validation->set_rules('descricao', 'Descrição', 'trim');
        $this->form_validation->set_rules('status', 'Status', 'required|in_list[S,N]');
        $this->form_validation->set_rules('instala_sistema', 'Permite instalar o sistema', 'in_list[S,N]');
        $contratacao = $this->contratacao_disponivel();
        if ($contratacao) {
            $this->form_validation->set_rules('contratavel', 'Contratação pelo cliente', 'in_list[S,N]');
            foreach (array('valor_licenca' => 'Valor da licença', 'valor_manutencao' => 'Valor da manutenção', 'valor_implantacao' => 'Valor da implantação') as $campo => $rotulo) {
                $this->form_validation->set_rules($campo, $rotulo, 'trim|is_money');
            }
            $this->form_validation->set_rules('email_assunto', 'Assunto do e-mail', 'trim|max_length[200]');
        }

        if ($this->input->post() && $this->form_validation->run() == TRUE) {
            $dados = array(
                'nome' => $this->input->post('nome'),
                'aplicacao' => $this->input->post('aplicacao'),
                'descricao' => (string) $this->input->post('descricao'),
                'status' => $this->input->post('status'),
                'instala_sistema' => $this->input->post('instala_sistema') === 'S' ? 'S' : 'N',
            );
            // Só um produto é o do sistema (o login e o app leem a habilitação dele). Desmarcar o único deixaria o login sem produto:
            // para trocar, marca-se o outro, e a marca sai deste sozinha.
            if ($contratacao) {
                $dados['contratavel'] = $this->input->post('contratavel') === 'S' ? 'S' : 'N';
                $dados['valor_licenca'] = valor_decimal_br($this->input->post('valor_licenca'));
                $dados['valor_manutencao'] = valor_decimal_br($this->input->post('valor_manutencao'));
                $dados['valor_implantacao'] = valor_decimal_br($this->input->post('valor_implantacao'));
                $dados['email_assunto'] = trim((string) $this->input->post('email_assunto'));
                // HTML escrito pela equipe no editor: sem filtro, para manter links e formatação.
                $dados['email_corpo'] = (string) $this->input->post('email_corpo', FALSE);
            }
            $trava = '';
            if ($contratacao && $dados['contratavel'] === 'S' && $dados['instala_sistema'] === 'S') {
                $trava = 'O produto do sistema não pode ser contratado pelo cliente: desmarque "Pode ser contratado pelo cliente" ou "Permite instalar o sistema".';
            } elseif ($contratacao && $dados['contratavel'] === 'S' && $dados['status'] !== 'S') {
                $trava = 'Só um produto ativo pode ser contratado pelo cliente.';
            }
            if ($trava === '' && $editando && $dados['instala_sistema'] !== 'S' && isset($produto->instala_sistema) && $produto->instala_sistema === 'S') {
                $trava = 'Este é o produto do sistema. Para trocar, marque "Permite instalar o sistema" em outro produto: a marca sai deste automaticamente.';
            }
            if ($trava !== '') {
                $ok = FALSE;
            } elseif ($editando) {
                $dados['data_atualizacao'] = date('Y-m-d H:i:s');
                $dados['atualizado_por'] = $this->session->userdata('user_id');
                $ok = $this->produtos_model->update($produto->id, $dados);
            } else {
                $dados['data_cadastro'] = date('Y-m-d H:i:s');
                $dados['cadastrado_por'] = $this->session->userdata('user_id');
                $dados['empresa_id'] = (int) $this->session->userdata('empresa_id');
                $ok = $this->produtos_model->create($dados);
            }
            if ($ok) {
                $aviso_anexos = '';
                if ($contratacao) {
                    $aviso_anexos = $this->salvar_anexos($editando ? (int) $produto->id : (int) $ok);
                }
                $aviso_troca = '';
                if ($dados['instala_sistema'] === 'S') {
                    $id_sistema = $editando ? (int) $produto->id : (int) $ok;
                    $this->db->where('id !=', $id_sistema)->where('instala_sistema', 'S')->update('produtos', array('instala_sistema' => 'N'));
                    if ($this->db->affected_rows() > 0) {
                        $aviso_troca = ' A marca "Permite instalar o sistema" saiu do produto anterior: só um produto é o do sistema.';
                    }
                }
                $this->session->set_flashdata('message', show_alert_success('Produto "' . html_escape($dados['nome']) . '" ' . ($editando ? 'atualizado.' : 'criado.') . $aviso_troca)
                    . ($aviso_anexos !== '' ? show_alert_error($aviso_anexos) : ''));
                redirect('produtos', 'refresh');
            }
            $this->data['message'] = show_alert_error($trava !== '' ? $trava : ($this->produtos_model->errors() ? $this->produtos_model->errors() : 'Não foi possível salvar o produto.'));
        } elseif ($this->input->post()) {
            $this->data['message'] = show_alert_error(validation_errors());
        }

        $uso = null;
        if ($editando) {
            $uso = $this->db->query("SELECT
                    (SELECT COUNT(*) FROM modulos m WHERE m.id_produto = ? AND m.status = 'S') AS modulos,
                    (SELECT COUNT(DISTINCT hp.id_cliente) FROM habilitacoes_produto hp WHERE hp.id_produto = ? AND hp.status = 'S' AND hp.periodo_fim >= CURDATE()) AS clientes,
                    (SELECT pc.versao FROM _produtos_changelog pc WHERE pc.id_produto = ? AND pc.status = 'S' ORDER BY pc.id DESC LIMIT 1) AS versao",
                array((int) $produto->id, (int) $produto->id, (int) $produto->id))->row();
        }

        // Aplicações já usadas, para sugerir no campo.
        $aplicacoes = array();
        foreach ($this->db->distinct()->select('aplicacao')->where('empresa_id', (int) $this->session->userdata('empresa_id'))->where('aplicacao !=', '')->order_by('aplicacao')->get('produtos')->result() as $linha) {
            $aplicacoes[] = $linha->aplicacao;
        }

        $this->data['modo'] = $editando ? 'edit' : 'create';
        $this->data['produto'] = $produto;
        $this->data['uso'] = $uso;
        $this->data['aplicacoes'] = $aplicacoes;
        $this->data['contratacao_ok'] = $contratacao;
        $this->data['anexos'] = ($editando && $contratacao && $this->db->table_exists('produtos_anexos'))
            ? $this->db->where('id_produto', (int) $produto->id)->order_by('id')->get('produtos_anexos')->result() : array();
        $this->data['can_modulos'] = $this->ion_auth->has_permissao('produtos_modulos', 'index');
        $campos = array('nome', 'aplicacao', 'descricao');
        $valores = array();
        foreach ($campos as $campo) {
            $valores[$campo] = $this->input->post() ? (string) $this->input->post($campo) : ($editando ? (string) $produto->$campo : '');
        }
        $valores['instala_sistema'] = $this->input->post() ? ($this->input->post('instala_sistema') === 'S' ? 'S' : 'N') : ($editando && isset($produto->instala_sistema) ? $produto->instala_sistema : 'N');
        $valores['status'] = $this->input->post() ? (string) $this->input->post('status') : ($editando ? $produto->status : 'S');
        $valores['contratavel'] = $this->input->post() ? ($this->input->post('contratavel') === 'S' ? 'S' : 'N') : ($editando && isset($produto->contratavel) ? $produto->contratavel : 'N');
        foreach (array('valor_licenca', 'valor_manutencao', 'valor_implantacao') as $campo) {
            $valores[$campo] = $this->input->post() ? (string) $this->input->post($campo) : ($editando && isset($produto->$campo) ? moeda_br($produto->$campo) : '0,00');
        }
        $valores['email_assunto'] = $this->input->post() ? (string) $this->input->post('email_assunto') : ($editando && isset($produto->email_assunto) ? (string) $produto->email_assunto : '');
        $valores['email_corpo'] = $this->input->post() ? (string) $this->input->post('email_corpo', FALSE) : ($editando && isset($produto->email_corpo) ? (string) $produto->email_corpo : '');
        $this->data['valores'] = $valores;

        $this->template->admin_render('admin/produtos/_form', $this->data);
    }
}
