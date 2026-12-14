<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Auditorias extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        $this->lang->load('admin/auditorias');
        $this->load->model('auditorias_model');
        $this->load->model('permissoes_model');
        $this->load->helper('functions_helper');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_auditorias'));
        $this->data['pagetitle'] = $this->page_title->show();

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_auditorias'), 'auditorias');
    }

	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("auditorias", "index"))
        {
            redirect('auth/login', 'refresh');
        }

        $opcoes = $this->auditorias_model->opcoes_filtro();
        $permissoes = $this->permissoes_usuario();
        $telas = array();
        foreach ($opcoes['acoes'] as $acao) {
            if ($permissoes !== null && !$this->pode_ver($permissoes, $acao->controlador, $acao->metodo)) {
                continue;
            }
            if (!isset($telas[$acao->controlador])) {
                $telas[$acao->controlador] = array('nome' => $this->nome_tela($acao->controlador), 'acoes' => array());
            }
            $telas[$acao->controlador]['acoes'][$acao->metodo] = $this->permissoes_model->rotulo($acao->metodo);
        }
        uasort($telas, function ($a, $b) { return strcasecmp($a['nome'], $b['nome']); });

        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['usuarios'] = $opcoes['usuarios'];
        $this->data['telas'] = $telas;
        $this->data['inicio_padrao'] = date('Y-m-d', strtotime('-30 days'));
        $this->data['fim_padrao'] = date('Y-m-d');

        // auditorias?tabela=chamado&registro=123 abre o histórico de um registro (link "Histórico de alterações" do chamado), sem limite de período.
        $this->data['filtro_tabela'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $this->input->get('tabela')));
        $this->data['filtro_registro'] = (int) $this->input->get('registro');
        if ($this->data['filtro_tabela'] === '' || $this->data['filtro_registro'] <= 0) {
            $this->data['filtro_tabela'] = '';
            $this->data['filtro_registro'] = 0;
        }
        // auditorias?q=Chamado #123 ( abre a busca preenchida (tudo do chamado: dados, diálogos, anexos e apontamentos).
        $this->data['filtro_q'] = mb_substr(trim((string) $this->input->get('q')), 0, 200, 'UTF-8');

        $this->template->admin_render('admin/auditorias/index', $this->data);
    }

    public function server_side()
    {
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('auditorias', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('data' => array(), 'recordsTotal' => 0, 'recordsFiltered' => 0)));
            return;
        }

        $data = function ($valor) {
            $valor = (string) $valor;
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : '';
        };
        $filtros = array(
            'inicio' => $data($this->input->post('inicio')),
            'fim' => $data($this->input->post('fim')),
            'usuario' => (int) $this->input->post('usuario'),
            'controlador' => preg_replace('/[^a-z0-9_]/', '', strtolower((string) $this->input->post('controlador'))),
            'metodo' => preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->input->post('metodo')),
            'acao' => in_array($this->input->post('acao'), array('I', 'A', 'E'), true) ? $this->input->post('acao') : '',
            'tabela' => preg_replace('/[^a-z0-9_]/', '', strtolower((string) $this->input->post('tabela'))),
            'registro_id' => (int) $this->input->post('registro_id'),
            'q' => trim((string) $this->input->post('q')),
        );
        $ordem = $this->input->post('order');
        $direcao = isset($ordem[0]['dir']) && $ordem[0]['dir'] === 'asc' ? 'asc' : 'desc';
        $inicio = max(0, (int) $this->input->post('start'));
        $quantidade = (int) $this->input->post('length');
        if ($quantidade <= 0 || $quantidade > 100) {
            $quantidade = 25;
        }

        $permissoes = $this->permissoes_usuario();
        $linhas = array();
        $acoes = array('I' => array('Inclusão', 'success'), 'A' => array('Alteração', 'warning'), 'E' => array('Exclusão', 'danger'));
        foreach ($this->auditorias_model->lista($filtros, $permissoes, $inicio, $quantidade, $direcao) as $registro) {
            // Primeira linha do texto (quem fez o quê) em destaque e até 3 alterações; o restante no "ver detalhes".
            $partes = preg_split('/\r?\n/', trim((string) $registro->obs));
            $cabecalho = array_shift($partes);
            $corte = function ($texto, $limite) {
                return mb_strlen($texto, 'UTF-8') > $limite ? mb_substr($texto, 0, $limite, 'UTF-8') . '…' : $texto;
            };
            $detalhes = '<div class="auditoria-obs"><div class="auditoria-titulo">' . html_escape($corte((string) $cabecalho, 300)) . '</div>';
            foreach (array_slice($partes, 0, 3) as $parte) {
                $detalhes .= '<div>' . html_escape($corte($parte, 200)) . '</div>';
            }
            $detalhes .= '</div>';
            $restantes = count($partes) - 3;
            $cortado = mb_strlen((string) $registro->obs, 'UTF-8') > 300 || $restantes > 0 || !empty($registro->alteracoes);
            if ($cortado) {
                $detalhes .= '<a href="#" class="js-aud-detalhe small" data-id="' . (int) $registro->id . '">'
                    . ($restantes > 0 ? '+' . $restantes . ' alteraç' . ($restantes > 1 ? 'ões' : 'ão') . ' · ' : '') . 'ver detalhes</a>';
            }

            $acao = isset($registro->acao, $acoes[$registro->acao]) ? $acoes[$registro->acao] : null;
            $linhas[] = array(
                '<div class="lista-nome">' . date('d/m/Y', strtotime($registro->created_at)) . '</div><div class="lista-detalhe">' . date('H:i:s', strtotime($registro->created_at)) . '</div>',
                '<div>' . html_escape(trim($registro->usuario) !== '' ? $registro->usuario : 'Usuário #' . (int) $registro->user_id) . '</div>' . ($registro->email ? '<div class="lista-detalhe">' . html_escape($registro->email) . '</div>' : ''),
                '<div>' . html_escape($this->nome_tela($registro->controlador)) . '</div><div class="lista-detalhe">' . html_escape($this->permissoes_model->rotulo((string) $registro->metodo)) . '</div>'
                    . ($acao ? '<span class="label label-' . $acao[1] . '">' . $acao[0] . '</span>' : ''),
                $detalhes,
            );
        }

        $this->output->set_output(json_encode(array(
            'draw' => (int) $this->input->post('draw'),
            'recordsTotal' => $this->auditorias_model->total(array(), $permissoes),
            'recordsFiltered' => $this->auditorias_model->total($filtros, $permissoes),
            'resumo' => $this->auditorias_model->resumo($filtros, $permissoes),
            'data' => $linhas,
        )));
    }

    // Registro completo para o modal "ver detalhes": texto e a lista campo a campo (de → para).
    public function detalhe($id = 0)
    {
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('auditorias', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'message' => 'Sem permissão.')));
            return;
        }

        $registro = $this->auditorias_model->detalhe((int) $id, $this->permissoes_usuario());
        if (!$registro) {
            $this->output->set_status_header(404)->set_output(json_encode(array('ok' => false, 'message' => 'Registro não encontrado.')));
            return;
        }

        $alteracoes = !empty($registro->alteracoes) ? json_decode($registro->alteracoes, true) : null;
        $acoes = array('I' => 'Inclusão', 'A' => 'Alteração', 'E' => 'Exclusão');
        $this->output->set_output(json_encode(array(
            'ok' => true,
            'quando' => date('d/m/Y H:i:s', strtotime($registro->created_at)),
            'usuario' => trim($registro->usuario) !== '' ? $registro->usuario : 'Usuário #' . (int) $registro->user_id,
            'tela' => $this->nome_tela($registro->controlador) . ' / ' . $this->permissoes_model->rotulo((string) $registro->metodo),
            'acao' => isset($registro->acao, $acoes[$registro->acao]) ? $acoes[$registro->acao] : '',
            'ip' => isset($registro->ip) ? (string) $registro->ip : '',
            'titulo' => is_array($alteracoes) && isset($alteracoes['titulo']) ? $alteracoes['titulo'] : '',
            'campos' => is_array($alteracoes) && isset($alteracoes['campos']) && is_array($alteracoes['campos']) ? $alteracoes['campos'] : array(),
            'obs' => (string) $registro->obs,
        )));
    }

    // null = administrador (vê tudo); senão, as permissões somadas dos grupos do usuário.
    private function permissoes_usuario()
    {
        if ($this->ion_auth->is_admin()) {
            return null;
        }
        $permissoes = array();
        foreach ($this->ion_auth_model->get_users_groups_permissoes()->result() as $grupo) {
            foreach (Permissoes_model::desserializar($grupo->permissoes) as $controlador => $metodos) {
                if (!is_array($metodos)) {
                    continue;
                }
                $permissoes[$controlador] = array_values(array_unique(array_merge(isset($permissoes[$controlador]) ? $permissoes[$controlador] : array(), $metodos)));
            }
        }
        return $permissoes;
    }

    private function pode_ver($permissoes, $controlador, $metodo)
    {
        return isset($permissoes[$controlador]) && is_array($permissoes[$controlador])
            && (in_array('index', $permissoes[$controlador]) || in_array($metodo, $permissoes[$controlador]));
    }

    private function nome_tela($controlador)
    {
        static $nomes = null;
        if ($nomes === null) {
            $nomes = array();
            foreach ($this->db->select('controlador, nome, pai_id')->order_by('pai_id IS NULL', 'DESC', false)->get('menus')->result() as $menu) {
                $chave = strtolower(trim($menu->controlador));
                if ($chave !== '' && !isset($nomes[$chave])) {
                    $nomes[$chave] = $menu->nome;
                }
            }
        }
        $controlador = strtolower((string) $controlador);
        return isset($nomes[$controlador]) ? $nomes[$controlador] : ucfirst(str_replace('_', ' ', $controlador));
    }
}
