<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Kanban extends Admin_Controller {

    public function __construct()
    {
        parent::__construct();

        /* Load :: Common */
        $this->lang->load('admin/kanban');
        $this->load->model('chamados_model');
        $this->load->model('kanban_model');
        $this->load->model('kanban_dashboard_model');
        $this->load->helper('functions_helper');
        $this->load->library('form_validation');

        /* Title Page :: Common */
        $this->page_title->push(lang('menu_kanban'));
        //$this->data['pagetitle'] = "<h1>".lang('menu_kanban')." <small>Control panel</small></h1>";

        /* Breadcrumbs :: Common */
        $this->breadcrumbs->unshift(1, lang('menu_kanban'), 'kanban');
    }


	public function index()
	{
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("kanban", "index"))
        {
            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->data['breadcrumb'] = $this->breadcrumbs->show();

            $this->data['message'] = $this->session->flashdata('message');

            $unidades_permitidas_ids = $this->get_unidades_permitidas_ids();

            $quadros = $this->kanban_model->get_quadros()->result();
            $quadros_return = array();

            if (empty($quadros)) {
                $this->data['quadros'] = array();
                $this->data['quadros_sel'] = 0;
                $this->data['colunas_sel'] = array();
                $this->data['unidades_permitidas_ids'] = $unidades_permitidas_ids;
                $this->data['pagetitle'] = "<h1>".lang('menu_kanban')."</h1>";
                $this->data['can_metricas'] = $this->ion_auth->has_permissao("kanban", "metricas");
                $this->data['chamados_atrasados'] = array();
                $this->data['can_edit_overdue_schedule'] = false;
                $this->data['overdue_collaborator_id'] = (int) $this->session->userdata('user_id');
                $this->data['overdue_priorities'] = array();
                $this->data['overdue_levels'] = array();
                $this->data['selected_status_ids'] = array();
                $this->data['status_filter_query'] = '';
                $this->template->admin_render('admin/kanban/index', $this->data);
                return;
            }

            $unidades_permitidas = $this->chamados_model->get_unidades_permitidas($this->session->userdata('user_id'), $this->session->userdata('empresa_id'));
            $unids_array = array(''=>'Todos');
            foreach ($unidades_permitidas->result() as $key => $value) {
                $unids_array[$value->unidade_id] = $value->unidade;
            }

            $colunas_array_sel = array();
            foreach ($quadros as $quadro) {
                $quadros_return[$quadro->id] = $quadro;
                $filtro_usuarios_array = array();
                $filtro_unidades_array = array();
                
                $colunas = $this->kanban_model->get_colunas($quadro->id)->result_array();

                $atribuicao_array = array(""=>"Todos");

                if(isset($_GET['btn_filtrar'])) {
                    if($_GET['btn_filtrar'] == $quadro->id) {
                        if(isset($_GET['filtro_usuarios'][$_GET['btn_filtrar']])) {
                            if($_GET['filtro_usuarios'][$_GET['btn_filtrar']] !== "") {
                                $filtro_usuarios_array[$quadro->id] = $_GET['filtro_usuarios'][$_GET['btn_filtrar']];
                            }
                        }
                        if(isset($_GET['filtro_unidades'][$_GET['btn_filtrar']])) {
                            if(count(@$_GET['filtro_unidades'][$_GET['btn_filtrar']]) > 0) {
                                foreach ($_GET['filtro_unidades'][$_GET['btn_filtrar']] as $unid) {
                                    if($unid !== "") {
                                        $filtro_unidades_array[$quadro->id][] = (int)$unid;
                                    }
                                }
                            }
                        }
                    }
                } else {
                    $filtro_usuarios_array[$quadro->id] = $this->session->userdata('user_id');
                }

                // Define as unidades permitidas para a consulta
                if (!empty($filtro_unidades_array[$quadro->id])) {
                    $unidades_busca = array_values(array_intersect($filtro_unidades_array[$quadro->id], $unidades_permitidas_ids));
                    if (empty($unidades_busca)) {
                        $unidades_busca = array(0);
                    }
                } else {
                    $unidades_busca = $unidades_permitidas_ids;
                }

                $opcionais = $this->colunas_opcionais($colunas);
                $padrao = array();
                foreach ($colunas as $value) {
                    if (trim(strtolower($value['nome'])) != 'avaliado') {
                        $padrao[] = (string) $value['id'];
                    }
                }
                $validas = array_map('strval', array_merge(array_column($colunas, 'id'), array_column($opcionais, 'id')));
                $colunas_array_sel[$quadro->id] = $this->colunas_escolhidas($quadro->id, $validas, $padrao);
                $this->data['colunas_opcoes'][$quadro->id] = array('quadro' => $colunas, 'opcionais' => $opcionais, 'padrao' => $padrao);

                foreach ($colunas as $key => $value) {
                    if (!in_array((string) $value['id'], $colunas_array_sel[$quadro->id], true)) {
                        continue;
                    }

                    if(@$filtro_usuarios_array[$quadro->id]) {
                        $tarefas_geral = $this->kanban_model->get_tarefas($quadro->id, $value['id'], @$filtro_usuarios_array[$quadro->id], $unidades_busca)->result_array();

                        foreach ($tarefas_geral as $k => $v) {
                            unset($tarefas_geral[$k]['id']);
                            unset($tarefas_geral[$k]['titulo']);
                            unset($tarefas_geral[$k]['status']);
                            unset($tarefas_geral[$k]['descricao']);
                            unset($tarefas_geral[$k]['created']);
                            unset($tarefas_geral[$k]['data_prazo']);
                            unset($tarefas_geral[$k]['resp']);
                            unset($tarefas_geral[$k]['dono']);
                            unset($tarefas_geral[$k]['responsavel_id']);
                            unset($tarefas_geral[$k]['dev']);
                            unset($tarefas_geral[$k]['desenvolvedor_id']);
                            unset($tarefas_geral[$k]['email']);
                            unset($tarefas_geral[$k]['prioridade']);
                            unset($tarefas_geral[$k]['unidade']);
                            unset($tarefas_geral[$k]['unidade_id']);
                            $tarefas_geral[$k]['user'] = $filtro_usuarios_array[$quadro->id];
                        }
                        $tarefas_user = $this->kanban_model->get_tarefas_user($quadro->id, $value['id'], @$filtro_usuarios_array[$quadro->id], $unidades_busca)->result_array();

                        if(count($tarefas_user) == 0 && count($tarefas_geral) > 0) {
                            $i = 0;
                            foreach ($tarefas_geral as $k1 => $v1) {
                                $tarefas_geral[$k1]['ordem'] = $i;
                                $i++;
                            }
                            $this->kanban_model->insert_tarefa_user($tarefas_geral);
                            $tarefas_user = $this->kanban_model->get_tarefas_user($quadro->id, $value['id'], @$filtro_usuarios_array[$quadro->id], $unidades_busca)->result_array();
                        }

                        // Tela: sem os cards de status que não têm coluna no quadro (ex.: Suspenso).
                        $value['tarefas'] = $this->kanban_model->get_tarefas_user($quadro->id, $value['id'], @$filtro_usuarios_array[$quadro->id], $unidades_busca, false, true)->result_array();
                    } else {
                        $value['tarefas'] = $this->kanban_model->get_tarefas($quadro->id, $value['id'], null, $unidades_busca, false, true)->result_array();
                    }

                    $quadros_return[$quadro->id]->colunas[$key] = $value;
                }

                foreach ($opcionais as $opcional) {
                    if (!in_array($opcional['id'], $colunas_array_sel[$quadro->id], true)) {
                        continue;
                    }
                    $opcional['tarefas'] = $this->kanban_model->get_tarefas_status($quadro->id, $opcional['status'], @$filtro_usuarios_array[$quadro->id], $unidades_busca)->result_array();

                    // Implantação sai da coluna Aberto quando tem a própria coluna.
                    if ($opcional['status'] === 10) {
                        $separadas = array_column($opcional['tarefas'], 'tarefa');
                        foreach ((array) @$quadros_return[$quadro->id]->colunas as $k => $coluna) {
                            if ((int) $coluna['status'] === 1) {
                                foreach ($coluna['tarefas'] as $i => $tarefa) {
                                    if (in_array($tarefa['tarefa'], $separadas)) {
                                        unset($quadros_return[$quadro->id]->colunas[$k]['tarefas'][$i]);
                                    }
                                }
                            }
                        }
                    }
                    $quadros_return[$quadro->id]->colunas[] = $opcional;
                }

                $atribuicao_array += $this->usuarios_por_nome($this->kanban_model->get_atribuicao($quadro->id, $unidades_busca)->result());

                $this->data['filtros']['filtro_usuarios'][$quadro->id] = array(
                    'name'  => 'filtro_usuarios['.$quadro->id.']',
                    'id'    => 'filtro_usuarios-'.$quadro->id,
                    'class' => 'multipleSelect',
                    'options' => $atribuicao_array,
                    'selected' => @$filtro_usuarios_array[$quadro->id]
                );

                $this->data['filtros']['filtro_unidades'][$quadro->id] = array(
                    'name'  => 'filtro_unidades['.$quadro->id.'][]',
                    'id'    => 'filtro_unidades-'.$quadro->id,
                    'class' => 'multipleSelect',
                    'multiple' => 'multiple',
                    'options' => $unids_array,
                    'selected' => @$filtro_unidades_array[$quadro->id]
                );

            }

            $this->data['quadros'] = $quadros_return;
            $quadros_keys = array_keys($quadros_return);
            $default_quadro = !empty($quadros_keys) ? (string)$quadros_keys[0] : '1';
            $this->data['quadros_sel'] = (isset($_GET["btn_filtrar"]) && isset($quadros_return[$_GET["btn_filtrar"]])) ? $_GET["btn_filtrar"] : $default_quadro;
            $this->data['colunas_sel'] = $colunas_array_sel;
            $this->data['unidades_permitidas_ids'] = $unidades_permitidas_ids;

            $quadro_nome = isset($quadros_return[$this->data['quadros_sel']]) ? $quadros_return[$this->data['quadros_sel']]->nome : '';
            $this->data['pagetitle'] = "<h1>".lang('menu_kanban')." <small>".$quadro_nome."</small></h1>";
            
            $this->data['can_metricas'] = $this->ion_auth->has_permissao("kanban", "metricas");
            $statuses = $this->chamados_model->get_status()->result();
            $default_status_ids = $this->get_default_dashboard_statuses($statuses);
            $this->data['chamados_atrasados'] = $this->kanban_model->get_chamados_atrasados(
                $this->session->userdata('user_id'),
                $this->session->userdata('empresa_id'),
                $default_status_ids,
                $unidades_permitidas_ids
            );
            $this->data['can_edit_overdue_schedule'] = $this->ion_auth->is_admin();
            $this->data['overdue_collaborator_id'] = (int) $this->session->userdata('user_id');
            $this->data['overdue_priorities'] = $this->chamados_model->get_prioridades()->result();
            $this->data['overdue_levels'] = $this->chamados_model->get_niveis_ativos()->result();
            $this->data['selected_status_ids'] = $default_status_ids;
            $this->data['status_filter_query'] = http_build_query(array(
                'filtrar_status' => 1,
                'status_ids' => $default_status_ids,
            ));
            
            /* Load Template */
            $this->template->admin_render('admin/kanban/index', $this->data);
        }
	}

    // Opções do filtro de usuários (id => nome e sobrenome), em ordem alfabética. O e-mail só aparece sem nome ou com nome repetido.
    private function usuarios_por_nome($atribuicao)
    {
        $nomes = array();
        $emails = array();
        foreach ($atribuicao as $usuario) {
            $emails[$usuario->responsavel_id] = $usuario->email;
            $nomes[$usuario->responsavel_id] = $usuario->nome !== '' ? $usuario->nome : $usuario->email;
        }

        $vezes = array_count_values(array_map('mb_strtolower', $nomes));
        foreach ($nomes as $id => $nome) {
            if ($vezes[mb_strtolower($nome)] > 1) {
                $nomes[$id] = $nome . ' (' . $emails[$id] . ')';
            }
        }

        $this->load->helper('text');
        uasort($nomes, function ($a, $b) {
            return strcasecmp(convert_accented_characters($a), convert_accented_characters($b));
        });
        return $nomes;
    }

    /**
     * Status ativos sem coluna no quadro (ex.: Suspenso), oferecidos como colunas opcionais. O id é "s" + status.
     * Implantação (10) fica na coluna Aberto enquanto a coluna dela não é escolhida.
     */
    private function colunas_opcionais($colunas)
    {
        $com_coluna = array();
        foreach ($colunas as $coluna) {
            // Coluna sem status mostra chamados de qualquer status: uma coluna por status repetiria os cards.
            if (!$coluna['status']) {
                return array();
            }
            $com_coluna[] = (int) $coluna['status'];
        }

        $cores = array('#605ca8', '#00838f', '#795548', '#ad1457', '#455a64', '#2e7d32');
        $opcionais = array();
        foreach ($this->chamados_model->get_status()->result() as $status) {
            if ((int) $status->status !== 1 || in_array((int) $status->id, $com_coluna, true)) {
                continue;
            }
            $opcionais[] = array(
                'id' => 's' . (int) $status->id,
                'nome' => $status->descricao,
                'status' => (int) $status->id,
                'bg_cor' => $cores[count($opcionais) % count($cores)],
                'txt_cor' => '#ffffff',
                'btn_criar_tarefa' => '0',
            );
        }
        return $opcionais;
    }

    // Colunas à mostra para o usuário: a escolha salva ou, sem escolha (ou se ela não vale mais), o padrão do quadro.
    private function colunas_escolhidas($quadro_id, $validas, $padrao)
    {
        $salvas = $this->kanban_model->get_colunas_usuario($this->session->userdata('user_id'), $quadro_id);
        $salvas = array_values(array_intersect($salvas, $validas));
        return $salvas ? $salvas : $padrao;
    }

    // Grava as colunas do quadro escolhidas pelo usuário. Sem nenhuma marcada, volta para o padrão.
    public function salvar_colunas()
    {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('kanban', 'index')) {
            $this->responder_modal(true, 'Acesso não autorizado.');
        }

        $quadro_id = (int) $this->input->post('quadro');
        if ($quadro_id <= 0 || $this->kanban_model->get_quadros($quadro_id)->num_rows() == 0) {
            $this->responder_modal(true, 'Quadro não encontrado.');
        }

        $colunas = $this->kanban_model->get_colunas($quadro_id)->result_array();
        $validas = array();
        foreach (array_merge($colunas, $this->colunas_opcionais($colunas)) as $coluna) {
            $validas[] = (string) $coluna['id'];
        }

        $escolhidas = $this->input->post('colunas');
        $escolhidas = is_array($escolhidas) ? array_filter($escolhidas, 'is_string') : array();
        $this->kanban_model->salvar_colunas_usuario(
            $this->session->userdata('user_id'),
            $quadro_id,
            array_values(array_intersect($validas, $escolhidas))
        );
        $this->responder_modal(false, 'Colunas salvas.');
    }

    // Dados do modal do chamado (kanban.js). Só chamado da empresa da sessão e só os campos que a tela mostra.
    public function q_geral() {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('kanban', 'index')) {
            $this->responder_modal(true, 'Você não tem permissão para acessar o Kanban.');
        }

        $id = (int) $this->input->post('id');
        $chamado = $id ? $this->kanban_model->get_chamado_modal($id, (int) $this->session->userdata('empresa_id')) : null;
        if (!$chamado) {
            $this->responder_modal(true, 'Chamado não encontrado.');
        }
        if (!$this->tem_acesso_unidade($chamado->unidade_id)) {
            $this->responder_modal(true, 'Acesso não autorizado para chamados desta unidade.');
        }

        $user_id = (int) $this->session->userdata('user_id');
        $participa = in_array($user_id, array((int) $chamado->dono_id, (int) $chamado->responsavel_id, (int) $chamado->desenvolvedor_id), true);
        $pode = array(
            'dialogo' => (bool) $this->ion_auth->has_permissao('chamados', 'dialogo'),
            'anexo' => (bool) $this->ion_auth->has_permissao('chamados', 'anexo'),
            'interno' => (bool) $this->chamados_model->usuario_ve_internos(),
            'status' => (bool) $this->ion_auth->has_permissao('chamados', 'status'),
            // Mesma regra de Chamados::alterar_prioridade: só quem participa do chamado.
            'prioridade' => $participa && $this->ion_auth->has_permissao('chamados', 'alterar_prioridade'),
            'apontar' => (bool) $this->ion_auth->has_permissao('chamados', 'apontamento_automatico_criar'),
            'editar' => (bool) $this->ion_auth->has_permissao('chamados', 'edit'),
        );

        $historico = array();
        foreach ($this->kanban_model->get_historico($id)->result() as $item) {
            $historico[] = array(
                'responsavel' => trim((string) $item->responsavel),
                'status' => $item->status_desc,
                'obs' => trim(strip_tags((string) $item->obs)),
                'data' => $item->criada_em,
            );
        }

        $caminho = array_values(array_filter(array($chamado->produto, $chamado->modulo, $chamado->categoria, $chamado->catalogo)));

        $this->responder_modal(false, array(
            'chamado' => array(
                'id' => $id,
                'titulo' => $chamado->titulo,
                'descricao' => (string) $chamado->descricao,
                'caminho' => $caminho,
                'unidade' => $chamado->unidade,
                'status_id' => (int) $chamado->status_id,
                'status' => $chamado->status,
                'prioridade_id' => (int) $chamado->prioridade_id,
                'prioridade' => $chamado->prioridade,
                'nivel' => $chamado->nivel,
                'atrasado' => $chamado->data_prazo && !$chamado->data_finalizacao && $chamado->data_prazo < date('Y-m-d H:i:s'),
                'dono' => trim((string) $chamado->dono),
                'responsavel' => trim((string) $chamado->responsavel),
                'desenvolvedor' => trim((string) $chamado->desenvolvedor),
                'projeto' => $chamado->projeto,
                'criado' => $this->data_modal($chamado->created),
                'previsao' => $this->data_modal($chamado->data_prazo),
                'inicio' => $this->data_modal($chamado->data_inicio),
                'finalizacao' => $this->data_modal($chamado->data_finalizacao),
                'esforco' => $this->get_total_esforco($id),
            ),
            'pode' => $pode,
            'status_opcoes' => $this->opcoes_modal($this->chamados_model->get_status_n_obrigatorios(in_array((int) $chamado->status_id, array(8, 14), true))->result(), $chamado->status_id, $chamado->status),
            'prioridade_opcoes' => $this->opcoes_modal($this->chamados_model->get_prioridades()->result(), $chamado->prioridade_id, $chamado->prioridade),
            'apontamento' => $this->apontamento_modal($id),
            'conversa' => $this->conversa_modal($id, (int) $chamado->dono_id),
            'historico' => $historico,
        ));
    }

    private function responder_modal($erro, $data) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(array('erro' => $erro, 'data' => $data), JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    private function data_modal($data) {
        return $data && strpos($data, '0000') !== 0 ? date('d/m/Y H:i', strtotime($data)) : '';
    }

    // Lista (e não objeto) para o navegador manter a ordem. A opção atual entra mesmo quando não pode mais ser escolhida.
    private function opcoes_modal($itens, $atual_id, $atual_nome) {
        $opcoes = array();
        $tem_atual = false;
        foreach ($itens as $item) {
            $opcoes[] = array('id' => (int) $item->id, 'nome' => $item->descricao);
            $tem_atual = $tem_atual || (int) $item->id === (int) $atual_id;
        }
        if (!$tem_atual) {
            array_unshift($opcoes, array('id' => (int) $atual_id, 'nome' => $atual_nome));
        }
        return $opcoes;
    }

    // Apontamento aberto do usuário: neste chamado (segundos já contados) ou em outro (que impede iniciar).
    private function apontamento_modal($chamado_id) {
        $ativo = $this->kanban_model->get_apontamento_ativo($chamado_id)->row();
        if ($ativo) {
            $inicio = strtotime($ativo->data . ' ' . $ativo->hora_inicio);
            return array(
                'id' => (int) $ativo->id,
                'inicio' => substr($ativo->hora_inicio, 0, 5),
                'segundos' => max(0, time() - $inicio),
                'outro_chamado' => null,
            );
        }
        $outro = $this->kanban_model->get_apontamento_ativo()->row();
        return array('id' => null, 'inicio' => null, 'segundos' => 0, 'outro_chamado' => $outro ? (int) $outro->chamado_id : null);
    }

    // Diálogos e anexos na mesma linha do tempo, do mais recente ao mais antigo. Os internos só vêm para a equipe
    // (get_dialogos/get_anexos). Arquivos enviados juntos ficam em uma única mensagem, como na tela do chamado.
    private function conversa_modal($chamado_id, $dono_id) {
        $itens = array();
        foreach ($this->chamados_model->get_dialogos($chamado_id)->result_array() as $d) {
            $d['created'] = $d['data_envio'];
            $d['arquivos'] = array();
            $itens[] = $d;
        }
        $grupos = array();
        // get_anexos vem do mais recente: invertido, os arquivos do grupo ficam na ordem de envio.
        foreach (array_reverse($this->chamados_model->get_anexos($chamado_id)->result_array()) as $a) {
            $chave = $a['responsavel_id'] . '|' . $a['created'] . '|' . trim((string) $a['descricao']);
            if (!isset($grupos[$chave])) {
                $a['arquivos'] = array();
                $grupos[$chave] = count($itens);
                $itens[] = $a;
            }
            // Arquivo grande é apagado do servidor depois do prazo: aparece como removido, sem link.
            $info = chamado_anexo_info($a['anexo'], $a['created']);
            $itens[$grupos[$chave]]['arquivos'][] = array(
                'removido' => !$info['existe'],
                'expira' => $info['temporario'] && $info['expira_em'] ? date('d/m/Y', $info['expira_em']) : null,
                'nome' => $a['anexo'],
                'url' => base_url('upload/anexo/' . rawurlencode($a['anexo'])),
                'tipo' => $this->tipo_arquivo(strtolower(pathinfo($a['anexo'], PATHINFO_EXTENSION))),
            );
        }
        usort($itens, function ($a, $b) {
            return strtotime($b['created']) - strtotime($a['created']);
        });

        $fotos = $this->chamados_model->get_fotos_usuarios(array_map(function ($item) {
            return $item['responsavel_id'];
        }, $itens));

        $conversa = array();
        foreach ($itens as $item) {
            $nome = trim($item['first_name'] . ' ' . $item['last_name']);
            $iniciais = mb_substr(trim((string) $item['first_name']), 0, 1, 'UTF-8') . mb_substr(trim((string) $item['last_name']), 0, 1, 'UTF-8');
            $autor_id = (int) $item['responsavel_id'];
            $dia = date('Y-m-d', strtotime($item['created']));
            $conversa[] = array(
                'autor' => $nome !== '' ? $nome : '—',
                'iniciais' => $iniciais !== '' ? mb_strtoupper($iniciais, 'UTF-8') : '?',
                'foto' => isset($fotos[$autor_id]) ? $fotos[$autor_id] : null,
                'solicitante' => $autor_id === $dono_id,
                'interno' => !empty($item['interno']),
                'texto' => trim((string) $item['descricao']),
                'dia' => $dia === date('Y-m-d') ? 'Hoje' : ($dia === date('Y-m-d', strtotime('-1 day')) ? 'Ontem' : date('d/m/Y', strtotime($dia))),
                'hora' => date('H:i', strtotime($item['created'])),
                'arquivos' => $item['arquivos'],
            );
        }
        return $conversa;
    }

    private function tipo_arquivo($extensao) {
        if (in_array($extensao, array('jpg', 'jpeg', 'png', 'gif', 'bmp'), true)) {
            return 'imagem';
        }
        return in_array($extensao, array('mp4', 'webm', 'mov'), true) ? 'video' : 'arquivo';
    }

    private function get_total_esforco($tarefa) {
        $times = array();
        $apontamentos = $this->kanban_model->get_apontamento($tarefa);
        
        foreach ($apontamentos->result() as $apont) {
            $times[] = $apont->esforco;
        }
        return AddPlayTime($times);
    }

    public function alterar_status_tarefa() {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->has_permissao('kanban', 'index')) {
            $this->responder_modal(true, 'Acesso não autorizado.');
        }

        $post = array(
            'quadro' => (int) $this->input->post('quadro'),
            'tarefa' => (int) $this->input->post('tarefa'),
            'pos' => (int) $this->input->post('pos'),
            'usuario' => (int) $this->input->post('usuario'),
        );
        $destino = (string) $this->input->post('coluna');

        $quadro = $post['quadro'] > 0 ? $this->kanban_model->get_quadros($post['quadro']) : null;
        $chamado = $this->kanban_model->get_chamado_modal($post['tarefa'], $this->session->userdata('empresa_id'));
        $tarefa = $chamado ? $this->kanban_model->get_tarefa($post['tarefa']) : null;
        if (!$quadro || $quadro->num_rows() == 0 || !$tarefa || $tarefa->num_rows() == 0) {
            $this->responder_modal(true, 'Chamado não encontrado neste quadro.');
        }
        if (!$this->tem_acesso_unidade($chamado->unidade_id)) {
            $this->responder_modal(true, 'Acesso não autorizado para chamados desta unidade!');
        }

        // Coluna opcional: só o status muda, porque o card não tem posição própria nela.
        if (preg_match('/^s(\d+)$/', $destino, $partes)) {
            $status_id = (int) $partes[1];
            $opcionais = array_column($this->colunas_opcionais($this->kanban_model->get_colunas($post['quadro'])->result_array()), 'nome', 'status');
            if (!isset($opcionais[$status_id])) {
                $this->responder_modal(true, 'Coluna não encontrada.');
            }
            if ($status_id !== (int) $chamado->status_id) {
                $manuais = array_column($this->chamados_model->get_status_n_obrigatorios(true)->result_array(), 'id');
                if (!in_array($status_id, array_map('intval', $manuais), true)) {
                    $this->responder_modal(true, 'O status "' . $opcionais[$status_id] . '" é definido pelo sistema e não pode ser escolhido à mão.');
                }
                $this->kanban_model->mover_para_status($post['tarefa'], $status_id);
            }
            $this->responder_modal(false, '');
        }

        $coluna = $this->kanban_model->get_coluna((int) $destino);
        if (!$coluna || $coluna->num_rows() == 0 || (int) $coluna->row()->quadro !== $post['quadro']) {
            $this->responder_modal(true, 'Coluna não encontrada.');
        }
        $post['coluna'] = (int) $destino;

        // Card que estava numa coluna opcional guarda a coluna antiga: o status precisa mudar mesmo que ela seja a de destino.
        $post['de_opcional'] = $coluna->row()->status && preg_match('/^s\d+$/', (string) $this->input->post('origem'));
        $this->kanban_model->reodenarTarefas($quadro, $coluna, $tarefa, $post);
        if ($post['de_opcional']) {
            $this->kanban_model->garantir_tarefa_user($post['quadro'], $post['coluna'], $chamado);
        }

        $this->responder_modal(false, $this->kanban_model->messages());
    }
	
    public function metricas()
    {
        if ( ! $this->ion_auth->logged_in() OR ! $this->ion_auth->has_permissao("kanban", "metricas"))
        {
            redirect('auth/login', 'refresh');
        }
        else
        {
            /* Breadcrumbs */
            $this->data['breadcrumb'] = $this->breadcrumbs->show();

            $this->data['message'] = $this->session->flashdata('message');

            $this->data['pagetitle'] = "<h1>".lang('menu_kanban')." <small>Métricas</small></h1>";

            $unidades_permitidas_ids = $this->get_unidades_permitidas_ids();

            $data_inicio = date("Y-m-d H:i:s", strtotime("-7 days"));
            $data_fim = date("Y-m-d H:i:s");
            $filtro = [];
            if(@$_GET['filtro_usuarios']) {
                $filtro[] = "Usuário: ".$this->chamados_model->get_user_name($_GET['filtro_usuarios']);
            }
            if(@$_GET['data_filtro_inicio'] || @$_GET['data_filtro_fim']) {
                if($_GET['data_filtro_inicio']) {
                    $filtro[] = "Data Início: ".$_GET['data_filtro_inicio'];
                    $data_inicio = convertDateBRToEU($_GET['data_filtro_inicio'])." 00:00:00";
                }
                if($_GET['data_filtro_fim']) {
                    $filtro[] = "Data Fim: ".$_GET['data_filtro_fim'];
                    $data_fim = convertDateBRToEU($_GET['data_filtro_fim'])." 23:59:59";
                }
            }

            $diferenca_datas = get_diff_dates($data_inicio, $data_fim);

            if($diferenca_datas->days > 30) {
                $this->session->set_flashdata('message', show_alert_error("O período entre as datas não pode ser maior que 30 dias."));
                redirect('kanban/metricas', 'refresh');
            }

            $res = $this->kanban_model->getMetricasChart1($data_inicio, $data_fim, @$_GET['filtro_usuarios'], $unidades_permitidas_ids);
            
            // echo "<Pre>".print_r($diferenca_datas->days,true)."</pre>";
            // exit;
            
            $data_atual = "";
            $data_lista = [];
            foreach($res->result() as $data) {
                if($data->data_envio != $data_atual) {
                    $data_lista[$data->data_envio]["Nível 1"] = 0;
                    $data_lista[$data->data_envio]["Nível 2"] = 0;
                    $data_lista[$data->data_envio]["Nível 3"] = 0;
                    $data_lista[$data->data_envio]["Nível 4"] = 0;
                    $data_atual = $data->data_envio;
                }
                if($data->nivel != "Nível 0")
                    $data_lista[$data->data_envio][$data->nivel]++;
            }

            $labels = [];
            $nivel1 = [];
            $nivel2 = [];
            $nivel3 = [];
            $nivel4 = [];
            foreach($data_lista as $data => $lista) {
                $labels[] = $data;
                foreach($lista as $kn => $nivel) {
                    if($kn == "Nível 1")
                        $nivel1[] = $nivel;
                    elseif($kn == "Nível 2")
                        $nivel2[] = $nivel;
                    elseif($kn == "Nível 3")
                        $nivel3[] = $nivel;
                    elseif($kn == "Nível 4")
                        $nivel4[] = $nivel;
                }
            }

            $json_data = ["labels" => $labels, "niveis" => ["nivel1" => $nivel1, "nivel2" => $nivel2, "nivel3" => $nivel3, "nivel4" => $nivel4]];
            
            // echo "<Pre>".print_r($json_data,true)."</pre>";
            // exit;

            $this->data['json_data'] = json_encode($json_data);
            $this->data['filtros'] = $filtro;

            $atribuicao_array = [''=>'Selecione um usuário'];
            $atribuicao_array += $this->usuarios_por_nome($this->kanban_model->get_atribuicao(null, $unidades_permitidas_ids)->result());

            $this->data['filtro_usuarios'] = array(
                'name'  => 'filtro_usuarios',
                'id'    => 'filtro_usuarios',
                'class' => 'singleInputDynamic form-control',
                //'multiple' => 'multiple',
                'options' => $atribuicao_array,
                'selected' => @$_GET['filtro_usuarios']
            );

            /* Load Template */
            $this->template->admin_render('admin/kanban/metricas', $this->data);
        }
    }

    /**
     * Retorna os IDs das unidades permitidas para o usuário logado
     *
     * @return array
     */
    private function get_unidades_permitidas_ids()
    {
        $unidades_permitidas = $this->chamados_model->get_unidades_permitidas(
            $this->session->userdata('user_id'),
            $this->session->userdata('empresa_id')
        )->result();

        $unidade_in_where = array(0);
        foreach ($unidades_permitidas as $unid) {
            $unidade_in_where[] = (int) $unid->unidade_id;
        }

        return $unidade_in_where;
    }

    /**
     * Verifica se o usuário logado tem permissão de acesso à unidade informada
     *
     * @param int $unidade_id
     * @return bool
     */
    private function tem_acesso_unidade($unidade_id)
    {
        $unidades_permitidas = $this->get_unidades_permitidas_ids();
        return in_array((int) $unidade_id, $unidades_permitidas);
    }

    public function planejamento()
    {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
            return;
        }

        $is_admin = $this->ion_auth->is_admin();
        if (!$is_admin && !$this->ion_auth->has_permissao('kanban', 'index')) {
            show_error('Você não tem permissão para acessar este painel.', 403);
            return;
        }

        $user_id = (int) $this->session->userdata('user_id');
        $company_id = (int) $this->session->userdata('empresa_id');

        if ($this->input->post('action') === 'save_access') {
            if (!$is_admin) {
                show_error('Somente administradores podem configurar acessos.', 403);
                return;
            }
            $viewer_id = (int) $this->input->post('viewer_id');
            $collaborator_ids = $this->input->post('collaborators');
            if (!is_array($collaborator_ids)) {
                $collaborator_ids = array();
            }
            if (!$this->kanban_dashboard_model->save_access($company_id, $viewer_id, $collaborator_ids)) {
                show_error('Não foi possível salvar as permissões. Verifique os usuários selecionados.', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Permissões atualizadas.'));
            redirect('kanban/planejamento?config=1&viewer_id=' . $viewer_id, 'refresh');
            return;
        }

        if ($this->input->post('action') === 'save_goal') {
            if (!$is_admin) {
                show_error('Somente administradores podem configurar metas.', 403);
                return;
            }
            $collaborator_id = (int) $this->input->post('collaborator_id');
            $goal_hours = $this->input->post('goal_hours');
            if (!is_numeric($goal_hours) || (float) $goal_hours < 0 || (float) $goal_hours > 24 ||
                !$this->kanban_dashboard_model->save_goal($company_id, $collaborator_id, (float) $goal_hours)) {
                show_error('Informe um colaborador válido e uma meta diária entre 0 e 24 horas.', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Meta diária atualizada.'));
            redirect('kanban/planejamento?config=1', 'refresh');
            return;
        }

        if ($this->input->post('action') === 'save_discord') {
            if (!$is_admin) {
                show_error('Somente administradores podem configurar o Discord dos colaboradores.', 403);
                return;
            }
            if (!$this->kanban_dashboard_model->save_discord_ids($company_id, $this->input->post('discord_ids'), $user_id)) {
                show_error('Não foi possível salvar. O ID do Discord deve conter somente números (17 a 20 dígitos).', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Discord dos colaboradores atualizado.'));
            redirect('kanban/planejamento?config=1', 'refresh');
            return;
        }

        if ($this->input->post('action') === 'save_unavailability') {
            if (!$is_admin) {
                show_error('Somente administradores podem cadastrar indisponibilidades.', 403);
                return;
            }
            $start_date = $this->input->post('availability_start', true);
            $end_date = $this->input->post('availability_end', true);
            $collaborator_id = (int) $this->input->post('availability_collaborator_id');
            if (!$this->valid_dashboard_date($start_date) ||
                !$this->valid_dashboard_date($end_date) ||
                $start_date > $end_date ||
                !$this->kanban_dashboard_model->save_unavailability(
                    $company_id,
                    $collaborator_id > 0 ? $collaborator_id : null,
                    $this->input->post('availability_type', true),
                    $this->input->post('availability_title', true),
                    $start_date,
                    $end_date,
                    $user_id
                )) {
                show_error('Não foi possível cadastrar a indisponibilidade. Confira tipo, colaborador e período.', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Indisponibilidade cadastrada e adicionada à agenda.'));
            redirect(
                'kanban/planejamento?config=1&tab=availability&colaborador=' . (int) $this->input->post('colaborador') .
                '&inicio=' . rawurlencode($this->input->post('inicio')) .
                '&fim=' . rawurlencode($this->input->post('fim')),
                'refresh'
            );
            return;
        }

        if ($this->input->post('action') === 'delete_unavailability') {
            if (!$is_admin) {
                show_error('Somente administradores podem remover indisponibilidades.', 403);
                return;
            }
            $availability_id = (int) $this->input->post('availability_id');
            if ($availability_id <= 0 ||
                !$this->kanban_dashboard_model->delete_unavailability($company_id, $availability_id, $user_id)) {
                show_error('Não foi possível remover a indisponibilidade selecionada.', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Indisponibilidade removida da agenda.'));
            redirect(
                'kanban/planejamento?config=1&tab=availability&colaborador=' . (int) $this->input->post('colaborador') .
                '&inicio=' . rawurlencode($this->input->post('inicio')) .
                '&fim=' . rawurlencode($this->input->post('fim')),
                'refresh'
            );
            return;
        }

        if ($this->input->post('action') === 'update_schedule') {
            if (!$is_admin) {
                show_error('Somente administradores podem alterar prioridade e prazo.', 403);
                return;
            }
            $ticket_id = (int) $this->input->post('ticket_id');
            $collaborator_id = (int) $this->input->post('collaborator_id');
            $scheduled_date = $this->input->post('scheduled_date', true);
            $deadline = $this->input->post('deadline', true);
            $priority_id = (int) $this->input->post('priority_id');
            $level_id = (int) $this->input->post('level_id');
            if ($this->valid_dashboard_date($scheduled_date) &&
                $this->kanban_dashboard_model->is_date_unavailable($company_id, $collaborator_id, $scheduled_date)) {
                show_error('Não é possível agendar atividades: o colaborador está indisponível nessa data.', 400);
                return;
            }
            if (!$this->valid_dashboard_date($scheduled_date) ||
                !$this->valid_dashboard_datetime($deadline) ||
                $level_id <= 0 ||
                !$this->kanban_dashboard_model->update_schedule(
                    $company_id,
                    $ticket_id,
                    $collaborator_id,
                    $scheduled_date,
                    str_replace('T', ' ', $deadline) . ':00',
                    $priority_id,
                    $level_id,
                    $user_id
                )) {
                show_error('Não foi possível atualizar a atividade. Confira data, prazo, prioridade e nível.', 400);
                return;
            }
            $this->session->set_flashdata('message', show_alert_success('Atividade atualizada.'));
            $status_query = '';
            if ($this->input->get('filtrar_status', true) === '1') {
                $redirect_status_ids = $this->input->get('status_ids');
                if (!is_array($redirect_status_ids)) {
                    $redirect_status_ids = array();
                }
                $safe_redirect_status_ids = array();
                foreach ($redirect_status_ids as $status_id) {
                    if (is_scalar($status_id) && ctype_digit((string) $status_id)) {
                        $safe_redirect_status_ids[] = (int) $status_id;
                    }
                }
                $status_query = '&' . http_build_query(array(
                    'filtrar_status' => 1,
                    'status_ids' => array_values(array_unique($safe_redirect_status_ids)),
                ));
            }
            $redirect_start_date = $this->input->get('inicio', true);
            $redirect_end_date = $this->input->get('fim', true);
            $max_redirect_end_date = $this->valid_dashboard_date($redirect_start_date)
                ? (new DateTime($redirect_start_date))->modify('+89 days')->format('Y-m-d')
                : null;
            if (!$this->valid_dashboard_date($redirect_start_date) ||
                !$this->valid_dashboard_date($redirect_end_date) ||
                $redirect_start_date > $redirect_end_date ||
                $redirect_end_date > $max_redirect_end_date) {
                $redirect_start_date = $scheduled_date;
                $redirect_end_date = $scheduled_date;
            }
            redirect(
                'kanban/planejamento?colaborador=' . $collaborator_id .
                '&inicio=' . rawurlencode($redirect_start_date) .
                '&fim=' . rawurlencode($redirect_end_date) .
                $status_query,
                'refresh'
            );
            return;
        }

        $start_date = $this->input->get('inicio', true) ?: date('Y-m-d', strtotime('monday this week'));
        $end_date = $this->input->get('fim', true) ?: date('Y-m-d', strtotime('friday this week'));
        $max_end_date = $this->valid_dashboard_date($start_date)
            ? (new DateTime($start_date))->modify('+89 days')->format('Y-m-d')
            : null;
        if (!$this->valid_dashboard_date($start_date) || !$this->valid_dashboard_date($end_date) ||
            $start_date > $end_date || $end_date > $max_end_date) {
            show_error('Selecione um período válido de até 90 dias.', 400);
            return;
        }

        $collaborators = $this->kanban_dashboard_model->get_visible_collaborators($company_id, $user_id, $is_admin);
        $statuses = $this->chamados_model->get_status()->result();
        $collaborator_ids = array_map(function ($collaborator) {
            return (int) $collaborator->id;
        }, $collaborators);

        $requested_id = $this->input->get('colaborador', true);
        if ($requested_id !== null && $requested_id !== '') {
            $selected_id = (int) $requested_id;
            if (!in_array($selected_id, $collaborator_ids, true)) {
                show_error('Você não tem permissão para visualizar este colaborador.', 403);
                return;
            }
        } else {
            $selected_id = in_array($user_id, $collaborator_ids, true)
                ? $user_id
                : (isset($collaborator_ids[0]) ? $collaborator_ids[0] : 0);
        }

        $valid_status_ids = array_map(function ($status) {
            return (int) $status->id;
        }, $statuses);
        $filter_submitted = $this->input->get('filtrar_status', true) === '1';
        if ($filter_submitted) {
            $requested_status_ids = $this->input->get('status_ids');
            if (!is_array($requested_status_ids)) {
                $requested_status_ids = array();
            }
            $safe_requested_status_ids = array();
            foreach ($requested_status_ids as $status_id) {
                if (is_scalar($status_id) && ctype_digit((string) $status_id)) {
                    $safe_requested_status_ids[] = (int) $status_id;
                }
            }
            $selected_status_ids = array_values(array_intersect(
                $valid_status_ids,
                array_unique($safe_requested_status_ids)
            ));
        } else {
            $selected_status_ids = $this->get_default_dashboard_statuses($statuses);
        }

        $this->page_title->clear();
        $this->page_title->push('Planejamento da equipe');
        $this->data['pagetitle'] = $this->page_title->show();
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['is_admin'] = $is_admin;
        $this->data['collaborators'] = $collaborators;
        $this->data['statuses'] = $statuses;
        $this->data['selected_status_ids'] = $selected_status_ids;
        $this->data['status_filter_query'] = http_build_query(array(
            'filtrar_status' => 1,
            'status_ids' => $selected_status_ids,
        ));
        $this->data['selected_id'] = $selected_id;
        $this->data['start_date'] = $start_date;
        $this->data['end_date'] = $end_date;
        $this->data['chamados_atrasados'] = $this->kanban_model->get_chamados_atrasados(
            $selected_id,
            $company_id,
            $selected_status_ids
        );
        $this->data['chamados_sem_planejamento'] = $this->kanban_model->get_chamados_sem_planejamento(
            $selected_id,
            $company_id,
            $selected_status_ids
        );
        $this->data['can_edit_overdue_schedule'] = $is_admin;
        $this->data['overdue_collaborator_id'] = $selected_id;
        $this->data['overdue_priorities'] = $this->chamados_model->get_prioridades()->result();
        $this->data['overdue_levels'] = $this->chamados_model->get_niveis_ativos()->result();
        $this->data['dashboard'] = $this->kanban_dashboard_model->get_dashboard(
            $company_id,
            $collaborator_ids,
            $selected_id,
            $start_date,
            $end_date,
            $selected_status_ids
        );
        $comparison_collaborators = $this->kanban_dashboard_model->get_comparison_collaborators($company_id);
        $visible_collaborator_ids = array_flip($collaborator_ids);
        $comparison_collaborators = array_values(array_filter($comparison_collaborators, function ($collaborator) use ($visible_collaborator_ids) {
            return isset($visible_collaborator_ids[(int) $collaborator->id]);
        }));
        $this->data['comparison'] = $this->kanban_dashboard_model->get_comparison(
            $company_id,
            $comparison_collaborators,
            $start_date,
            $end_date
        );
        $this->data['priorities'] = $this->chamados_model->get_prioridades()->result();
        $this->data['unavailabilities'] = $this->kanban_dashboard_model->get_company_unavailability(
            $company_id,
            $start_date,
            $end_date
        );

        if ($is_admin) {
            $this->data['users'] = $this->kanban_dashboard_model->get_company_users($company_id);
            $this->data['configured_viewer_id'] = (int) ($this->input->get('viewer_id', true) ?: $user_id);
            $this->data['configured_access'] = $this->kanban_dashboard_model->get_access(
                $company_id,
                $this->data['configured_viewer_id']
            );
            $this->data['configured_goal_id'] = (int) ($this->input->get('goal_user_id', true) ?: $user_id);
            $this->data['configured_goal'] = $this->kanban_dashboard_model->get_goal(
                $company_id,
                $this->data['configured_goal_id']
            );
        }

        $this->template->admin_render('admin/kanban/planejamento', $this->data);
    }

    public function planejamento_apontamentos()
    {
        $this->output->set_content_type('application/json');
        if (!$this->ion_auth->logged_in()) {
            $this->output->set_status_header(401)->set_output(json_encode(array('erro' => 'Sessão expirada.')));
            return;
        }

        $is_admin = $this->ion_auth->is_admin();
        if (!$is_admin && !$this->ion_auth->has_permissao('kanban', 'index')) {
            $this->output->set_status_header(403)->set_output(json_encode(array('erro' => 'Você não tem permissão para acessar este painel.')));
            return;
        }

        $user_id = (int) $this->session->userdata('user_id');
        $company_id = (int) $this->session->userdata('empresa_id');
        $collaborator_id = (int) $this->input->get('colaborador', true);
        $start_date = $this->input->get('inicio', true);
        $end_date = $this->input->get('fim', true);

        $max_end_date = $this->valid_dashboard_date($start_date)
            ? (new DateTime($start_date))->modify('+89 days')->format('Y-m-d')
            : null;
        if (!$this->valid_dashboard_date($start_date) || !$this->valid_dashboard_date($end_date) ||
            $start_date > $end_date || $end_date > $max_end_date) {
            $this->output->set_status_header(400)->set_output(json_encode(array('erro' => 'Selecione um período válido de até 90 dias.')));
            return;
        }

        $visible_ids = array_map(function ($collaborator) {
            return (int) $collaborator->id;
        }, $this->kanban_dashboard_model->get_visible_collaborators($company_id, $user_id, $is_admin));
        if (!in_array($collaborator_id, $visible_ids, true)) {
            $this->output->set_status_header(403)->set_output(json_encode(array('erro' => 'Você não tem permissão para visualizar este colaborador.')));
            return;
        }

        $items = array();
        foreach ($this->kanban_dashboard_model->get_logged_tickets($company_id, $collaborator_id, $start_date, $end_date) as $row) {
            $items[] = array(
                'data' => date('d/m/Y', strtotime($row->data)),
                'chamado_id' => (int) $row->chamado_id,
                'titulo' => $row->titulo,
                'status' => $row->status,
                'unidade' => $row->unidade,
                'horas' => round((float) $row->horas, 2),
                'planejado' => (bool) $row->planejado,
                'url' => base_url('chamados/details/' . (int) $row->chamado_id),
            );
        }
        $this->output->set_output(json_encode(array('itens' => $items)));
    }

    private function valid_dashboard_date($date)
    {
        if (!is_string($date)) {
            return false;
        }
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    }

    private function valid_dashboard_datetime($datetime)
    {
        if (!is_string($datetime) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $datetime)) {
            return false;
        }
        $parsed = DateTime::createFromFormat('!Y-m-d\TH:i', $datetime);
        return $parsed && $parsed->format('Y-m-d\TH:i') === $datetime;
    }

    private function get_default_dashboard_statuses($statuses)
    {
        $selected = array();
        foreach ($statuses as $status) {
            $description = mb_strtolower(trim($status->descricao), 'UTF-8');
            if (in_array($description, array('aberto', 'fazendo', 'em andamento'), true)) {
                $selected[] = (int) $status->id;
            }
        }
        return $selected;
    }
}
