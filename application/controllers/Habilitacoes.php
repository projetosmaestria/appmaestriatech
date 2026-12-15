<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Habilitacoes extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        /* Load :: Common */
        $this->lang->load('admin/habilitacoes');
        $this->load->model('habilitacoes_model');
        $this->load->helper('functions_helper');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_habilitacoes'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_habilitacoes'), 'habilitacoes');
    }

	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("habilitacoes", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['indicadores'] = $this->habilitacoes_model->indicadores();
        $this->data['produtos_filtro'] = $this->habilitacoes_model->produtos_empresa();
        $this->data['pode_historico'] = $this->ion_auth->has_permissao("habilitacoes", "historico");
        $this->data['dias_alerta'] = Habilitacoes_model::DIAS_ALERTA;
        $this->data['message'] = $this->session->flashdata('message');

        $this->template->admin_render('admin/habilitacoes/index', $this->data);
	}

    public function server_side()
    {
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('habilitacoes', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('data' => array(), 'recordsTotal' => 0, 'recordsFiltered' => 0)));
            return;
        }

        $situacoes = array('', 'vigente', 'vencendo', 'vencida', 'sem');
        $situacao = (string) $this->input->post('situacao');
        $filtros = array(
            'q' => trim((string) $this->input->post('q')),
            'situacao' => in_array($situacao, $situacoes, true) ? $situacao : '',
            'produto' => (int) $this->input->post('produto'),
        );

        $ordem_post = $this->input->post('order');
        $coluna = isset($ordem_post[0]['column']) ? (int) $ordem_post[0]['column'] : 0;
        $direcao = (isset($ordem_post[0]['dir']) && $ordem_post[0]['dir'] === 'desc') ? '_desc' : '';
        $ordem = ($coluna === 2 ? 'vencimento' : 'cliente') . $direcao;

        $inicio = max(0, (int) $this->input->post('start'));
        $quantidade = (int) $this->input->post('length');
        if ($quantidade <= 0 || $quantidade > 100) {
            $quantidade = 25;
        }

        $pode_historico = $this->ion_auth->has_permissao('habilitacoes', 'historico');
        $linhas = array();
        foreach ($this->habilitacoes_model->clientes_lista($filtros, $inicio, $quantidade, $ordem) as $cliente) {
            $linhas[] = array(
                $this->html_cliente($cliente),
                $this->html_produtos($cliente),
                $this->html_vencimento($cliente->proximo_vencimento),
                $this->html_acoes($cliente, $pode_historico),
            );
        }

        $this->output->set_output(json_encode(array(
            'draw' => (int) $this->input->post('draw'),
            'recordsTotal' => $this->habilitacoes_model->clientes_total(),
            'recordsFiltered' => $this->habilitacoes_model->clientes_total($filtros),
            'data' => $linhas,
        )));
    }

	public function historico($cliente = null)
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("habilitacoes", "historico"))
        {
            redirect('auth/login', 'refresh');
        }

        $cliente = $this->habilitacoes_model->get_cliente((int) $cliente);
        if (!$cliente) {
            $this->session->set_flashdata('message', show_alert_error('Cliente não encontrado na empresa selecionada.'));
            redirect('habilitacoes', 'refresh');
        }

        $habilitacoes = $this->habilitacoes_model->habilitacoes_cliente($cliente->id);
        $resumo = array('vigente' => 0, 'vencendo' => 0, 'vencida' => 0, 'desabilitada' => 0);
        foreach ($habilitacoes as $habilitacao) {
            $resumo[$habilitacao->situacao]++;
        }

        $this->breadcrumbs->unshift(2, $cliente->unidade, 'habilitacoes/historico/' . (int) $cliente->id);
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['cliente'] = $cliente;
        $this->data['habilitacoes'] = $habilitacoes;
        $this->data['resumo'] = $resumo;
        $this->data['pode_gerenciar'] = $this->ion_auth->has_permissao("habilitacoes", "index");
        $this->data['dias_alerta'] = Habilitacoes_model::DIAS_ALERTA;
        $this->data['message'] = $this->session->flashdata('message');

        $this->template->admin_render('admin/habilitacoes/historico', $this->data);
	}

    // Dados do modal "Produtos do cliente": habilitações atuais e produtos que podem ser habilitados.
    public function produtos_cliente()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 404);
            return;
        }

        // Dados do APP: o token da API só aparece para administradores e desenvolvedores
        $pode_token = $this->pode_gerenciar_token_api();
        $instalaveis = $this->produtos_instalaveis();
        $habilitados = array();
        foreach ($this->habilitacoes_model->habilitacoes_cliente($cliente->id) as $habilitacao) {
            $historico = array();
            foreach ($habilitacao->historico as $registro) {
                $historico[] = array(
                    'acao' => $registro->acao === 'D' ? 'Desabilitou' : 'Reabilitou',
                    'usuario' => $registro->usuario,
                    'data' => date('d/m/Y H:i', strtotime($registro->data_cadastro)),
                    'observacao' => $registro->observacao,
                );
            }
            $habilitados[] = array(
                'id' => (int) $habilitacao->id,
                'id_produto' => (int) $habilitacao->id_produto,
                'produto' => $habilitacao->produto,
                'aplicacao' => $habilitacao->aplicacao,
                'situacao' => $habilitacao->situacao,
                'dias' => (int) $habilitacao->dias_restantes,
                'demonstracao' => $habilitacao->demonstracao === 'S',
                'inicio' => $this->data_br($habilitacao->periodo_inicio),
                'fim' => $this->data_br($habilitacao->periodo_fim),
                'contrato_sax' => $habilitacao->contrato_sax !== null ? (string) $habilitacao->contrato_sax : '',
                // SAX - OpenFinance: o card mostra as contas bancárias do cliente (open_finance_contas)
                'open_finance' => (int) $habilitacao->id_produto === ID_PRODUTO_OPEN_FINANCE,
                // Dados do APP (antes no cadastro da filial). Produto com base própria (Produtos > "Permite instalar o
                // sistema"): API única, com prefixo e IP do banco; os demais têm URL do node
                'instalavel' => in_array((int) $habilitacao->id_produto, $instalaveis, true),
                'url_node' => (string) $habilitacao->url_node,
                'token_api' => $pode_token ? (string) $habilitacao->token_api : '',
                'prefixo_banco' => (string) $habilitacao->prefixo_banco,
                'ip_servidor' => (string) $habilitacao->ip_servidor,
                'modulos' => $habilitacao->modulos,
                'historico' => $historico,
            );
        }

        $disponiveis = array();
        foreach ($this->habilitacoes_model->produtos_empresa() as $produto) {
            $disponiveis[] = array(
                'id' => (int) $produto->id,
                'nome' => $produto->nome,
                'aplicacao' => $produto->aplicacao,
                'versao' => $produto->versao,
                'modulos' => $produto->modulos,
            );
        }

        // Gerar o token da API e implantar a base: administradores e desenvolvedores
        $andamento = $pode_token ? $this->implantacao_em_andamento($cliente->id) : null;
        $filial = $this->unidade_da_empresa($cliente->id);
        // Token de contratação de produtos da filial (admin e desenvolvedor)
        $this->load->model('contratacao_model');
        $contratacao = array('ok' => $pode_token && $this->contratacao_model->disponivel(), 'ativo' => false);
        if ($contratacao['ok']) {
            $token = $this->contratacao_model->token_da_unidade($cliente->id, $this->session->userdata('empresa_id'));
            if ($token) {
                $contratacao = array('ok' => true, 'ativo' => true, 'prefixo' => (string) $token->prefixo, 'gerado_em' => date('d/m/Y H:i', strtotime($token->gerado_em)));
            }
        }

        $this->responder_json(array(
            'erro' => false,
            'cliente' => array('id' => (int) $cliente->id, 'nome' => $cliente->unidade, 'razao_social' => $cliente->razao_social,
                'pj' => $filial && $filial->tipo === 'J' && preg_replace('/\D/', '', (string) $filial->cnpj) !== ''),
            'pode_token' => $pode_token,
            'implantacao_andamento' => $andamento ? (int) $andamento->id : 0,
            'implantacao_produto' => $andamento ? (int) $andamento->produto_id : 0,
            'contratacao' => $contratacao,
            'habilitados' => $habilitados,
            'disponiveis' => $disponiveis,
            'dias_alerta' => Habilitacoes_model::DIAS_ALERTA,
        ));
    }

    // Habilita um produto (id_habilitacao vazio) ou altera uma habilitação existente.
    public function salvar_habilitacao()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }

        $id_habilitacao = (int) $this->input->post('id_habilitacao');
        $atual = null;
        if ($id_habilitacao > 0) {
            $atual = $this->habilitacoes_model->get_habilitacao($id_habilitacao);
            if (!$atual) {
                $this->responder_json(array('erro' => true, 'msg' => 'Habilitação não encontrada.'), 404);
                return;
            }
            $cliente = $this->habilitacoes_model->get_cliente($atual->id_cliente);
            $produto = $this->habilitacoes_model->get_produto($atual->id_produto);
        } else {
            $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
            $produto = $this->habilitacoes_model->get_produto((int) $this->input->post('id_produto'));
        }
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 400);
            return;
        }
        if (!$produto) {
            $this->responder_json(array('erro' => true, 'msg' => 'Selecione um produto ativo da empresa.'), 400);
            return;
        }

        $demonstracao = $this->input->post('demonstracao') === 'S' ? 'S' : 'N';
        if ($demonstracao === 'S') {
            // Demonstração dura 30 dias a partir de quando começa; salvar de novo não estende o prazo.
            if ($atual && $atual->demonstracao === 'S') {
                $inicio = $atual->periodo_inicio;
                $fim = $atual->periodo_fim;
            } else {
                $inicio = date('Y-m-d');
                $fim = date('Y-m-d', strtotime('+30 days'));
            }
        } else {
            $inicio = $this->data_iso($this->input->post('inicio'));
            $fim = $this->data_iso($this->input->post('fim'));
            if (!$inicio || !$fim) {
                $this->responder_json(array('erro' => true, 'msg' => 'Informe o início e o fim do período (dd/mm/aaaa).'), 400);
                return;
            }
            if ($fim < $inicio) {
                $this->responder_json(array('erro' => true, 'msg' => 'O fim do período precisa ser igual ou posterior ao início.'), 400);
                return;
            }
        }

        $contrato = trim((string) $this->input->post('contrato_sax'));
        if ($contrato !== '' && !ctype_digit($contrato)) {
            $this->responder_json(array('erro' => true, 'msg' => 'O contrato MaestriaTech deve ter apenas números.'), 400);
            return;
        }

        // Só módulos ativos do produto; status L (liberado), C (consulta) ou B (bloqueado).
        $modulos = array();
        $modulos_post = $this->input->post('modulos');
        $modulos_post = is_array($modulos_post) ? $modulos_post : array();
        foreach ($this->habilitacoes_model->modulos_produto($produto->id) as $id_modulo) {
            $item = isset($modulos_post[$id_modulo]) && is_array($modulos_post[$id_modulo]) ? $modulos_post[$id_modulo] : array();
            $status = isset($item['status']) && in_array($item['status'], array('L', 'C', 'B'), true) ? $item['status'] : 'B';
            $usuarios = isset($item['usuarios']) ? (int) $item['usuarios'] : 0;
            $modulos[$id_modulo] = array('status' => $status, 'usuarios' => max(0, min($usuarios, 99999)));
        }

        $salvo = $this->habilitacoes_model->salvar_habilitacao($id_habilitacao, array(
            'id_produto' => (int) $produto->id,
            'id_cliente' => (int) $cliente->id,
            'periodo_inicio' => $inicio,
            'periodo_fim' => $fim,
            'demonstracao' => $demonstracao,
            'contrato_sax' => $contrato !== '' ? (int) $contrato : null,
        ), $modulos);

        if (!$salvo) {
            $this->responder_json(array('erro' => true, 'msg' => 'Não foi possível salvar a habilitação. Tente novamente.'), 500);
            return;
        }
        // SAX - OpenFinance: a unidade ganha o token da API do Open Finance (api/open_finance/*), se ainda não tiver
        if ((int) $produto->id === ID_PRODUTO_OPEN_FINANCE) {
            $this->load->model('open_finance_contas_model', 'of_contas');
            $this->of_contas->token_da_unidade($cliente->id);
        }
        $this->responder_json(array(
            'erro' => false,
            'id' => (int) $salvo,
            'msg' => ($id_habilitacao > 0 ? 'Habilitação de ' : 'Produto habilitado: ') . $produto->nome . ($id_habilitacao > 0 ? ' atualizada.' : '.'),
        ));
    }

    // Desabilita (status N) ou reabilita (status S) uma habilitação, com justificativa obrigatória.
    public function alterar_status()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $habilitacao = $this->habilitacoes_model->get_habilitacao((int) $this->input->post('id_habilitacao'));
        $status = $this->input->post('status') === 'S' ? 'S' : 'N';
        $justificativa = trim((string) $this->input->post('justificativa'));

        if (!$habilitacao) {
            $this->responder_json(array('erro' => true, 'msg' => 'Habilitação não encontrada.'), 404);
            return;
        }
        if ($justificativa === '') {
            $this->responder_json(array('erro' => true, 'msg' => 'Informe a justificativa.'), 400);
            return;
        }
        if ($habilitacao->status === $status) {
            $this->responder_json(array('erro' => true, 'msg' => $status === 'N' ? 'A habilitação já está desabilitada.' : 'A habilitação já está ativa.'), 400);
            return;
        }
        if (!$this->habilitacoes_model->alterar_status($habilitacao->id, $status, $justificativa)) {
            $this->responder_json(array('erro' => true, 'msg' => 'Não foi possível alterar a habilitação. Tente novamente.'), 500);
            return;
        }
        $this->responder_json(array('erro' => false, 'msg' => $status === 'N' ? 'Produto desabilitado para o cliente.' : 'Produto reabilitado para o cliente.'));
    }

    /* ---------------------------------------------------------------------
     * Open Finance (chamado 52445): contas bancárias do cliente no produto SAX - OpenFinance. A Xkey cadastra a conta
     * na TecnoSpeed dentro da quantidade do módulo OpenFinance (somada entre matriz e filiais; com o SAX Web ERP vigente,
     * as contas do ERP também contam) e envia o link do conector ao titular. O cliente vê o extrato no menu Open Finance.
     * ------------------------------------------------------------------- */

    // Contas do cliente e o uso da licença (sem consultar a TecnoSpeed)
    public function open_finance_contas()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 404);
            return;
        }
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->load->library('open_finance_xkey');
        $grupo = Open_finance_contas_model::grupo(Open_finance_contas_model::documento_da_unidade($this->of_contas->unidade($cliente->id)));
        $licenca = $this->of_contas->licenca($grupo);
        $contas = array();
        foreach ($this->of_contas->contas_da_unidade($cliente->id) as $c) {
            $contas[] = array(
                'id' => (int) $c->id,
                'titular' => $this->documento_formatado($c->cnpj_pagador),
                'apelido' => (string) $c->apelido,
                'banco' => (string) $c->banco, 'agencia' => (string) $c->agencia, 'conta' => (string) $c->conta,
                'situacao' => $c->situacao,
                'liberada' => $c->situacao_banco === 'LIBERADO',
                'situacao_banco' => $this->open_finance_xkey->rotulo_situacao($c->situacao_banco),
                'link_conector' => (string) $c->link_conector,
                'sinc_situacao' => (string) $c->sinc_situacao,
                'sinc_mensagem' => (string) $c->sinc_mensagem,
                'ultima_sinc' => $c->ultima_sinc ? date('d/m/Y H:i', strtotime($c->ultima_sinc)) : '',
                'ultima_transacao' => $c->ultima_transacao ? date('d/m/Y', strtotime($c->ultima_transacao)) : '',
                'saldo' => $c->saldo !== null ? number_format((float) $c->saldo, 2, ',', '.') : '',
                'criada_em' => date('d/m/Y H:i', strtotime($c->criada_em)),
                'alterada_por' => trim((string) $c->alterada_por_nome),
            );
        }
        $this->responder_json(array('erro' => false, 'contas' => $contas, 'limite' => (int) $licenca['limite'], 'saxweb' => (bool) $licenca['saxweb'],
            'ativas_grupo' => $this->of_contas->ativas($grupo), 'unidades_grupo' => count($licenca['unidades']),
            // API do Open Finance (api/open_finance/*): CNPJ desta unidade + token
            'api_cnpj' => Open_finance_contas_model::documento_da_unidade($this->of_contas->unidade($cliente->id)),
            'api_token' => $this->of_contas->token_da_unidade($cliente->id),
            'api_token_erro' => $this->of_contas->erro_token,
            'api_url' => base_url('api/open_finance/conta')));
    }

    // Gera outro token da API do Open Finance para a unidade (o anterior para de valer)
    public function open_finance_token()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 404);
            return;
        }
        $user_id = (int) $this->session->userdata('user_id');
        $this->load->model('open_finance_contas_model', 'of_contas');
        if ($this->of_contas->gerar_token($cliente->id, $user_id) === '') {
            $this->responder_json(array('erro' => true, 'msg' => $this->of_contas->erro_token), 500);
            return;
        }
        log_message('info', 'Open Finance: token da API trocado para o cliente ' . $cliente->id . ' pelo usuário ' . $user_id);
        $this->responder_json(array('erro' => false, 'msg' => 'Token novo gerado: o anterior parou de valer. Passe o novo ao sistema que usa a API.'));
    }

    // Uso da licença na hora, com as contas do MaestriaTech ERP na TecnoSpeed
    public function open_finance_uso()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 404);
            return;
        }
        session_write_close();
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->load->library('open_finance_xkey');
        $grupo = Open_finance_contas_model::grupo(Open_finance_contas_model::documento_da_unidade($this->of_contas->unidade($cliente->id)));
        $this->responder_json(array('erro' => false, 'uso' => $this->open_finance_xkey->uso($grupo)));
    }

    // Cadastra a conta do cliente na TecnoSpeed e devolve o link do conector
    public function open_finance_incluir()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $cliente = $this->habilitacoes_model->get_cliente((int) $this->input->post('id_cliente'));
        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'Cliente não encontrado na empresa selecionada.'), 404);
            return;
        }
        $user_id = (int) $this->session->userdata('user_id');
        session_write_close();
        @set_time_limit(180);
        $this->load->library('open_finance_xkey');
        $dados = array('unidade_id' => (int) $cliente->id);
        foreach (array('cnpj_pagador', 'apelido', 'banco', 'agencia', 'agencia_digito', 'conta', 'conta_digito') as $campo) {
            $dados[$campo] = (string) $this->input->post($campo);
        }
        try {
            $conta = $this->open_finance_xkey->habilitar($dados, $user_id);
        } catch (RuntimeException $e) {
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), 422);
            return;
        }
        log_message('info', 'Open Finance: conta ' . $conta->id . ' cadastrada para o cliente ' . $cliente->id . ' pelo usuário ' . $user_id);
        $this->responder_json(array('erro' => false, 'id' => (int) $conta->id, 'link_conector' => (string) $conta->link_conector,
            'msg' => 'Conta cadastrada na TecnoSpeed. Envie o link do conector ao titular para o consentimento no banco; depois que o banco liberar, o extrato começa a chegar sozinho.'));
    }

    // Inativa (libera a vaga e para a busca do extrato) ou reativa (só com vaga) uma conta do cliente
    public function open_finance_situacao()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->load->library('open_finance_xkey');
        $conta = $this->of_contas->por_id((int) $this->input->post('id'));
        if (!$conta || !$this->habilitacoes_model->get_cliente($conta->unidade_id)) {
            $this->responder_json(array('erro' => true, 'msg' => 'Conta não encontrada.'), 404);
            return;
        }
        $user_id = (int) $this->session->userdata('user_id');
        if ($this->input->post('situacao') === 'A') {
            if ($conta->situacao !== 'A') {
                try {
                    $this->open_finance_xkey->reativar($conta, $user_id);
                } catch (RuntimeException $e) {
                    $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), 409);
                    return;
                }
            }
            $msg = 'Conta reativada: o extrato volta a ser buscado.';
        } else {
            $this->of_contas->alterar($conta->id, array('situacao' => 'I', 'alterada_em' => date('Y-m-d H:i:s'), 'alterada_por' => $user_id ?: null));
            $msg = 'Conta inativada: a vaga foi liberada, o extrato deixa de ser buscado e o cliente não vê mais a conta.';
        }
        log_message('info', 'Open Finance: conta ' . $conta->id . ' ' . ($this->input->post('situacao') === 'A' ? 'reativada' : 'inativada') . ' pelo usuário ' . $user_id);
        $this->responder_json(array('erro' => false, 'msg' => $msg));
    }

    private function documento_formatado($documento)
    {
        $d = preg_replace('/\D/', '', (string) $documento);
        if (strlen($d) === 14) {
            return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2);
        }
        return strlen($d) === 11 ? substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2) : $d;
    }

    /* ---------------------------------------------------------------------
     * Dados do APP, token da API e implantação da base (antes no cadastro da filial)
     * ------------------------------------------------------------------- */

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

    /** Implantação em andamento (ou concluída e ainda não gravada na habilitação) da filial, nas últimas 12 horas. */
    private function implantacao_em_andamento($unidade_id)
    {
        if (!$this->db->table_exists('implantacoes_saxweb')) {
            return null;
        }
        return $this->db->select('id, produto_id')->where('unidade_id', (int) $unidade_id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->group_start()->where_in('situacao', array('aguardando', 'executando'))->or_group_start()->where('situacao', 'concluido')->where('aplicada_em IS NULL', null, false)->group_end()->group_end()
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 12 * 3600))->order_by('id', 'DESC')->limit(1)->get('implantacoes_saxweb')->row();
    }

    /**
     * POST habilitacoes/implantar_saxweb  { id_habilitacao, ... }
     * Pede à API do SAX Web (POST /implantacao) para criar a base do cliente com o prefixo informado, cadastrar a empresa (dados
     * desta filial) e o supervisor. A senha provisória do supervisor só passa por aqui: não é gravada nem registrada.
     */
    public function implantar_saxweb()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        if ($this->input->method() !== 'post') {
            return $this->resposta_implantacao(405, array('ok' => false, 'mensagem' => 'Método não permitido.'));
        }
        if (!$this->pode_gerenciar_token_api()) {
            return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem implantar uma base.'));
        }
        if (!$this->db->table_exists('implantacoes_saxweb')) {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'A tabela das implantações não existe neste banco: aplique o script sql/2026-12-15_implantacoes_saxweb.sql.'));
        }
        list($habilitacao, $unidade, $erro) = $this->habilitacao_ativa($this->input->post('id_habilitacao'));
        if ($erro) {
            return $this->resposta_implantacao($erro[0], array('ok' => false, 'mensagem' => $erro[1]));
        }
        $produto_id = (int) $habilitacao->id_produto;
        if (!in_array($produto_id, $this->produtos_instalaveis(), true)) {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'Este produto não permite instalar o sistema (marque em Produtos > Permite instalar o sistema).'));
        }
        if ($unidade->tipo !== 'J' || preg_replace('/\D/', '', (string) $unidade->cnpj) === '') {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'A implantação exige uma filial pessoa jurídica com CNPJ.'));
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
        if ($this->db->where('prefixo_banco', $prefixo)->where('id_produto', $produto_id)->count_all_results('habilitacoes_produto') > 0) {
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
            // 422 (não 502): o CI3 só aceita os códigos que conhece e um 5xx do proxy troca o corpo da resposta
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => $r['erro']));
        }
        $mensagem_api = isset($r['corpo']['message']) ? $r['corpo']['message'] : '';
        if ($r['status'] !== 202 || empty($r['corpo']['id'])) {
            $mapa = array(
                401 => 'A API recusou o segredo de implantação deste portal. Confira IMPLANTACAO_SAXWEB_TOKEN.',
                403 => $mensagem_api ?: 'O servidor de banco informado não está liberado na API (IMPLANTACAO_SERVIDORES).',
                409 => $mensagem_api ?: 'O prefixo já existe no servidor ou há outra implantação em andamento.',
                422 => $mensagem_api ?: 'A API recusou os dados.',
                429 => 'A API bloqueou temporariamente este portal (muitas tentativas).',
                503 => $mensagem_api ?: 'A implantação está desligada na API ou a base modelo não está pronta.',
            );
            $retorno = array('ok' => false, 'mensagem' => isset($mapa[$r['status']]) ? $mapa[$r['status']] : 'A API respondeu com erro (' . $r['status'] . ').');
            if (!empty($r['corpo']['erros']) && is_array($r['corpo']['erros'])) { $retorno['erros'] = $r['corpo']['erros']; $retorno['mensagem'] .= ' ' . implode(' ', $r['corpo']['erros']); }
            return $this->resposta_implantacao(in_array($r['status'], array(403, 409, 422), true) ? $r['status'] : 422, $retorno);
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
        log_message('info', 'Implantação SAX Web: prefixo ' . $prefixo . ' em ' . $ip . ' para a filial ' . $unidade->id . ' pelo usuário ' . (int) $this->session->userdata('user_id'));
        return $this->resposta_implantacao(200, array('ok' => true, 'implantacao_id' => (int) $this->db->insert_id()));
    }

    /**
     * POST habilitacoes/gerar_token_api  { id_habilitacao, prefixo, ip }
     * Gera o token da API do produto (antes na linha do produto em Dados do APP da filial). Restrito a administradores e
     * desenvolvedores. Produto com base própria (Produtos > "Permite instalar o sistema"): a API (POST /implantacao/token) grava o
     * token em <prefixo>_principal.parametro_api_sax, ativo e com tudo liberado, sem o desktop, e a habilitação guarda token,
     * prefixo e IP; o anterior continua no banco do cliente. Demais produtos: token aleatório (mt_...) gravado na habilitação,
     * que substitui o anterior na hora.
     */
    public function gerar_token_api()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        if ($this->input->method() !== 'post') {
            return $this->resposta_implantacao(405, array('ok' => false, 'mensagem' => 'Método não permitido.'));
        }
        if (!$this->pode_gerenciar_token_api()) {
            return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem gerar o token da API.'));
        }
        list($habilitacao, $unidade, $erro) = $this->habilitacao_ativa($this->input->post('id_habilitacao'));
        if ($erro) {
            return $this->resposta_implantacao($erro[0], array('ok' => false, 'mensagem' => $erro[1]));
        }
        if (in_array((int) $habilitacao->id_produto, $this->produtos_instalaveis(), true)) {
            return $this->token_api_na_base($habilitacao, $unidade);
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
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => 'Não foi possível gerar um token seguro neste servidor.'));
        }
        $token = 'mt_' . bin2hex($bytes);
        $this->db->where('id', (int) $habilitacao->id)->update('habilitacoes_produto', array(
            'token_api' => $token,
            'data_atualizacao' => date('Y-m-d H:i:s'),
            'atualizado_por' => (int) $this->session->userdata('user_id') ?: null,
        ));
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'habilitacoes', 'metodo' => 'gerar_token_api',
            'obs' => 'Token da API gerado para a filial ' . (int) $unidade->id . ' (habilitação ' . (int) $habilitacao->id . ').'));
        return $this->resposta_implantacao(200, array('ok' => true, 'token' => $token));
    }

    /** Parte de gerar_token_api para produto com base própria: chama POST /implantacao/token da API e grava na habilitação. */
    private function token_api_na_base($habilitacao, $unidade)
    {
        $prefixo = trim((string) $this->input->post('prefixo'));
        $ip = trim((string) $this->input->post('ip'));
        $erros = array();
        if ($prefixo === '') { $erros[] = 'Informe o prefixo do banco.'; }
        elseif (!preg_match('/^[A-Za-z][A-Za-z0-9_]{1,39}$/', $prefixo)) { $erros[] = 'Prefixo do banco: letras, números e _, começando por letra.'; }
        if ($ip === '') { $erros[] = 'Informe o IP do servidor de banco: o token é gravado no banco do cliente.'; }
        elseif (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { $erros[] = 'IP do servidor de banco inválido.'; }
        if ($erros) {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => implode(' ', $erros), 'erros' => $erros));
        }

        $this->load->library('implantacao_saxweb');
        $r = $this->implantacao_saxweb->gerar_token($prefixo, $ip);
        if ($r['erro'] !== '') {
            return $this->resposta_implantacao(422, array('ok' => false, 'mensagem' => $r['erro']));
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
            // 422 (não 5xx): o Cloudflare troca o corpo de qualquer 5xx pela página dele; o CI3 só aceita códigos que conhece
            return $this->resposta_implantacao(in_array($r['status'], array(403, 404, 422), true) ? $r['status'] : 422, array('ok' => false, 'mensagem' => $mensagem));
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
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'habilitacoes', 'metodo' => 'gerar_token_api',
            'obs' => 'Token da API gerado no banco do cliente para a filial ' . (int) $unidade->id . ' (prefixo ' . $prefixo . ', servidor ' . $ip . ')' . (trim((string) $habilitacao->token_api) !== '' ? '; o token anterior continua no banco do cliente.' : '.')));
        return $this->resposta_implantacao(200, array('ok' => true, 'token' => $token, 'prefixo' => $prefixo, 'ip' => $ip, 'na_base' => true));
    }

    /**
     * GET habilitacoes/implantacao_saxweb_status/<id da implantação no portal>
     * Consulta o andamento na API. Ao concluir, grava prefixo, IP e token da API na habilitação do produto (uma vez só).
     */
    public function implantacao_saxweb_status($id = null)
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        if (!$this->pode_gerenciar_token_api()) {
            return $this->resposta_implantacao(403, array('ok' => false, 'mensagem' => 'Sem permissão.'));
        }
        $linha = $this->db->where('id', (int) $id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))->get('implantacoes_saxweb')->row();
        if (!$linha) {
            return $this->resposta_implantacao(404, array('ok' => false, 'mensagem' => 'Implantação não encontrada.'));
        }
        $saida = array('ok' => true, 'situacao' => $linha->situacao, 'etapas' => array(), 'avisos' => array(), 'erro' => $linha->erro, 'login' => $linha->login_supervisor, 'aplicada' => $linha->aplicada_em !== null, 'prefixo' => $linha->prefixo);
        if ($linha->situacao === 'erro' || ($linha->situacao === 'concluido' && $linha->aplicada_em !== null)) {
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
            $erro = 'A API não tem mais o andamento desta implantação (foi reiniciada ou passou de 12 horas). Confira se a base foi criada no servidor.';
            $this->db->where('id', (int) $linha->id)->update('implantacoes_saxweb', array('situacao' => 'erro', 'erro' => $erro, 'updated_at' => $agora));
            $saida['situacao'] = 'erro';
            $saida['erro'] = $erro;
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
     * Habilitação ativa de um cliente da empresa atual.
     * Devolve array(habilitação, filial, erro): erro é array(status HTTP, mensagem) ou null.
     */
    private function habilitacao_ativa($id_habilitacao)
    {
        $habilitacao = $this->habilitacoes_model->get_habilitacao((int) $id_habilitacao);
        if (!$habilitacao) {
            return array(null, null, array(404, 'Habilitação não encontrada.'));
        }
        if ($habilitacao->status !== 'S') {
            return array(null, null, array(422, 'Só é possível para produtos habilitados e ativos: reabilite antes.'));
        }
        $unidade = $this->unidade_da_empresa($habilitacao->id_cliente);
        if (!$unidade) {
            return array(null, null, array(404, 'Cliente não encontrado na empresa selecionada.'));
        }
        return array($habilitacao, $unidade, null);
    }

    /**
     * POST habilitacoes/salvar_dados_app  { id_habilitacao, url_node, token_api, prefixo_banco, ip_servidor }
     * Dados do APP do produto (antes no cadastro da filial). Produto com base própria (Produtos > "Permite instalar o sistema"):
     * API única, com prefixo do banco e IP; os demais: URL do node. O token da API só é gravado por administradores e
     * desenvolvedores. Só habilitação ativa. Grava em todas as habilitações do mesmo produto do cliente, como antes.
     */
    public function salvar_dados_app()
    {
        if (!$this->pode_gerenciar()) {
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->responder_json(array('erro' => true, 'msg' => 'Método não permitido.'), 405);
            return;
        }
        $habilitacao = $this->habilitacoes_model->get_habilitacao((int) $this->input->post('id_habilitacao'));
        if (!$habilitacao) {
            $this->responder_json(array('erro' => true, 'msg' => 'Habilitação não encontrada.'), 404);
            return;
        }
        if ($habilitacao->status !== 'S') {
            $this->responder_json(array('erro' => true, 'msg' => 'Só produtos ativos podem ter os dados do APP alterados.'), 422);
            return;
        }
        $instalavel = in_array((int) $habilitacao->id_produto, $this->produtos_instalaveis(), true);
        $dados = array();
        if (!$instalavel) {
            $dados['url_node'] = rtrim(trim((string) $this->input->post('url_node')), '/');
        }
        if ($this->pode_gerenciar_token_api()) {
            $dados['token_api'] = trim((string) $this->input->post('token_api'));
        }
        if ($instalavel) {
            $dados['prefixo_banco'] = substr(trim((string) $this->input->post('prefixo_banco')), 0, 50);
            $dados['ip_servidor'] = substr(trim((string) $this->input->post('ip_servidor')), 0, 45);
            if ($dados['ip_servidor'] !== '' && !filter_var($dados['ip_servidor'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $this->responder_json(array('erro' => true, 'msg' => 'IP do servidor de banco inválido.'), 422);
                return;
            }
        }
        $alterados = array();
        foreach ($dados as $campo => $valor) {
            if ((string) $habilitacao->$campo !== $valor) {
                $alterados[] = $campo;
            }
        }
        if (!$alterados) {
            $this->responder_json(array('erro' => false, 'msg' => 'Nada mudou nos dados do APP.'));
            return;
        }
        $dados['data_atualizacao'] = date('Y-m-d H:i:s');
        $dados['atualizado_por'] = (int) $this->session->userdata('user_id') ?: null;
        $this->db->update('habilitacoes_produto', $dados, array('id_cliente' => (int) $habilitacao->id_cliente, 'id_produto' => (int) $habilitacao->id_produto));
        // Sem os valores na auditoria (o token é credencial): só os campos que mudaram
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'habilitacoes', 'metodo' => 'salvar_dados_app',
            'obs' => 'Dados do APP de ' . $habilitacao->cliente . ' (habilitação ' . (int) $habilitacao->id . '): ' . implode(', ', $alterados) . '.'));
        $this->responder_json(array('erro' => false, 'msg' => 'Dados do APP salvos.'));
    }

    private function resposta_implantacao($status, $dados)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output(json_encode($dados));
    }

    private function unidade_da_empresa($id)
    {
        return $this->db->where('id', (int) $id)
            ->where('empresa_id', (int) $this->session->userdata('empresa_id'))
            ->get('unidades')->row();
    }

    /**
     * Apenas administradores e desenvolvedores da empresa atual podem ver, gerar e revogar
     * o token de contratação de produtos (Habilitações > Gerenciar produtos).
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
     * POST habilitacoes/gerar_token_contratacao { id_cliente }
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
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'habilitacoes', 'metodo' => 'gerar_token_contratacao', 'obs' => 'unidade_id=' . $unidade_id));
        $this->output->set_status_header(200)->set_output(json_encode(array('ok' => true, 'token' => $token)));
    }

    // POST habilitacoes/revogar_token_contratacao { id_cliente }
    public function revogar_token_contratacao()
    {
        $unidade_id = $this->token_contratacao_validar();
        if (!$unidade_id) {
            return;
        }
        $ok = $this->contratacao_model->revogar_token($unidade_id, (int) $this->session->userdata('empresa_id'));
        $this->ion_auth->create_auditoria(array('user_id' => (int) $this->session->userdata('user_id'), 'empresa_id' => (int) $this->session->userdata('empresa_id'), 'controlador' => 'habilitacoes', 'metodo' => 'revogar_token_contratacao', 'obs' => 'unidade_id=' . $unidade_id));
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
        if (!$this->ion_auth->has_permissao('habilitacoes', 'index') || !$this->pode_gerenciar_token_api()) {
            $this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Apenas administradores e desenvolvedores podem gerenciar o token de contratação.')));
            return 0;
        }
        if (!$this->contratacao_model->disponivel()) {
            $this->output->set_status_header(503)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Aplique o script sql/2026-12-16_contratacao_produtos.sql no banco.')));
            return 0;
        }
        $unidade_id = (int) $this->input->post('id_cliente');
        $existe = $unidade_id > 0 && $this->db->where('id', $unidade_id)->where('empresa_id', (int) $this->session->userdata('empresa_id'))->count_all_results('unidades') > 0;
        if (!$existe) {
            $this->output->set_status_header(404)->set_output(json_encode(array('ok' => false, 'mensagem' => 'Filial não encontrada.')));
            return 0;
        }
        return $unidade_id;
    }

    /* ---------------------------------------------------------------------
     * Auxiliares
     * ------------------------------------------------------------------- */

    private function pode_gerenciar()
    {
        if ($this->ion_auth->logged_in() && $this->ion_auth->has_permissao('habilitacoes', 'index')) {
            return true;
        }
        $this->responder_json(array('erro' => true, 'msg' => 'Você não tem permissão para gerenciar habilitações.'), 403);
        return false;
    }

    private function responder_json($dados, $status = 200)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output(json_encode($dados));
    }

    private function data_br($data)
    {
        return ($data && $data !== '0000-00-00') ? date('d/m/Y', strtotime($data)) : '';
    }

    private function data_iso($data)
    {
        $data = trim((string) $data);
        if (!preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $partes) || !checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return null;
        }
        return $partes[3] . '-' . $partes[2] . '-' . $partes[1];
    }

    private function html_cliente($cliente)
    {
        $documento = $cliente->cnpj != '' ? $cliente->cnpj : $cliente->cpf;
        $html = '<div class="habil-cliente-nome">' . html_escape($cliente->unidade) . '</div>';
        $detalhes = array();
        if ($cliente->razao_social != '' && $cliente->razao_social !== $cliente->unidade) {
            $detalhes[] = html_escape($cliente->razao_social);
        }
        if ($documento != '') {
            $detalhes[] = html_escape($documento);
        }
        if ($detalhes) {
            $html .= '<div class="habil-cliente-detalhe text-muted">' . implode(' · ', $detalhes) . '</div>';
        }
        return $html;
    }

    private function html_produtos($cliente)
    {
        $html = '';
        if ($cliente->produtos_vigentes) {
            foreach (explode('||', $cliente->produtos_vigentes) as $item) {
                $partes = explode('##', $item);
                if (count($partes) < 4) {
                    continue;
                }
                $dias = (int) floor((strtotime($partes[3]) - strtotime(date('Y-m-d'))) / 86400);
                $classe = $dias <= Habilitacoes_model::DIAS_ALERTA ? ' is-vencendo' : '';
                $html .= '<span class="habil-chip' . $classe . '" title="Até ' . date('d/m/Y', strtotime($partes[3])) . '">'
                    . html_escape($partes[1])
                    . ($partes[2] === 'S' ? ' <small>demo</small>' : '')
                    . '</span>';
            }
        }
        $extras = array();
        if ((int) $cliente->vencidas > 0) {
            $extras[] = '<span class="text-red">' . (int) $cliente->vencidas . ' vencida' . ((int) $cliente->vencidas === 1 ? '' : 's') . '</span>';
        }
        if ((int) $cliente->desabilitadas > 0) {
            $extras[] = (int) $cliente->desabilitadas . ' desabilitada' . ((int) $cliente->desabilitadas === 1 ? '' : 's');
        }
        if ($html === '' && !$extras) {
            return '<span class="text-muted">Nenhum produto habilitado</span>';
        }
        if ($html === '') {
            $html = '<span class="text-muted">Nenhum vigente</span>';
        }
        if ($extras) {
            $html .= '<div class="habil-extras text-muted">' . implode(' · ', $extras) . '</div>';
        }
        return $html;
    }

    private function html_vencimento($data)
    {
        if (!$data) {
            return '<span class="text-muted">—</span>';
        }
        $dias = (int) floor((strtotime($data) - strtotime(date('Y-m-d'))) / 86400);
        $html = '<div class="habil-vencimento">' . date('d/m/Y', strtotime($data)) . '</div>';
        if ($dias === 0) {
            $html .= '<small class="text-red">vence hoje</small>';
        } elseif ($dias <= 15) {
            $html .= '<small class="text-red">em ' . $dias . ' dia' . ($dias === 1 ? '' : 's') . '</small>';
        } elseif ($dias <= Habilitacoes_model::DIAS_ALERTA) {
            $html .= '<small class="text-yellow">em ' . $dias . ' dias</small>';
        } elseif ($dias <= 90) {
            $html .= '<small class="text-muted">em ' . $dias . ' dias</small>';
        }
        return $html;
    }

    private function html_acoes($cliente, $pode_historico)
    {
        $html = '<div class="btn-group habil-acoes">'
            . '<button type="button" class="btn btn-default btn-sm js-gerenciar-produtos" data-cliente="' . (int) $cliente->id . '" title="Habilitar ou alterar produtos"><i class="fa fa-th"></i> Produtos</button>';
        if ($pode_historico) {
            $html .= '<a href="' . base_url('habilitacoes/historico/' . (int) $cliente->id) . '" class="btn btn-default btn-sm" title="Produtos habilitados e histórico"><i class="fa fa-history"></i></a>';
        }
        return $html . '</div>';
    }
}
