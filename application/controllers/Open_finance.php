<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Menu "Conferência Open Finance": conferência das habilitações de Open Finance do MaestriaTech com os pagadores e contas ativas na TecnoSpeed
 * (cada CNPJ com habilitação é consultado como pagador),
 * apurações gravadas e histórico.
 *
 * - index: a tela; a comparação é carregada por consultar() (consulta na hora, só leitura).
 * - apurar: o botão APURADOR. Consulta tudo de novo (não usa o que está na tela), grava e devolve o resultado
 *   para a aba Apuração. exportar_apuracao: a apuração gravada em Excel ou PDF.
 * - repetidas e desligar_repetidas: a mesma conta bancária cadastrada mais de uma vez no pagador (cada cadastro ativo conta
 *   como conta em uso). A primeira confere cada cadastro na TecnoSpeed; a segunda desliga, revoga ou exclui os que sobram.
 * - desligar_pendentes: desliga, uma ou várias de cada vez, as contas que não estão conectadas ao banco (liberam a vaga);
 *   com excluir=1, apaga o cadastro das que a TecnoSpeed não deixa desligar.
 * - historico, detalhe e comparar: só os dados gravados nas apurações (nada da TecnoSpeed nem das habilitações atuais).
 *
 * Integração com a TecnoSpeed em libraries/Tecnospeed_open_finance.php; regras e gravação em models/Open_finance_model.php.
 * Só a MaestriaTech (empresa 1) consulta: os pagadores são os clientes do ERP, e o admin de outra empresa passaria pelo has_permissao.
 */
class Open_finance extends Admin_Controller {

    const EMPRESA_DONA = ID_EMPRESA_OPEN_FINANCE;
    const POR_PAGINA_HISTORICO = 30;
    const TEMPO_LIMITE_SEG = 180;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('open_finance_model');
        $this->page_title->push('Conferência Open Finance');
        $this->data['pagetitle'] = $this->page_title->show();
        $this->breadcrumbs->unshift(1, 'Conferência Open Finance', 'open_finance');
    }

    public function index()
    {
        if (!$this->da_xkey() || !$this->ion_auth->has_permissao('open_finance', 'index')) {
            $this->session->set_flashdata('message', show_alert_error('Você não tem permissão para consultar o Open Finance.'));
            redirect('dashboard', 'refresh');
        }
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['pode_apurar'] = $this->ion_auth->has_permissao('open_finance', 'apurar');
        $this->data['pode_desligar'] = $this->ion_auth->has_permissao('open_finance', 'desligar_repetidas');
        $this->data['pode_historico'] = $this->ion_auth->has_permissao('open_finance', 'historico');
        $this->data['situacoes'] = $this->open_finance_model->situacoes();
        $this->data['rotulos_situacoes'] = $this->open_finance_model->rotulos_situacoes();
        $this->template->admin_render('admin/open_finance/index', $this->data);
    }

    // Comparação atual (TecnoSpeed na hora x habilitações atuais). Só leitura.
    public function consultar()
    {
        if (!$this->exigir_acesso('index')) {
            return;
        }
        // Várias chamadas HTTP: libera a sessão para não travar as outras abas do usuário.
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);
        try {
            list($linhas, $erros) = $this->comparacao_atual();
        } catch (RuntimeException $e) {
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), 502);
            return;
        }
        $linhas = $this->marcar_api($linhas);
        $this->responder_json(array(
            'erro' => false,
            'consultado_em' => date('d/m/Y H:i:s'),
            'resumo' => $this->open_finance_model->resumo($linhas),
            'linhas' => $linhas,
            'erros' => $erros,
        ));
    }

    // Botão APURADOR: nova consulta completa e gravação da apuração (open_finance_apuracoes e itens).
    public function apurar()
    {
        if (!$this->exigir_acesso('apurar')) {
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão APURADOR da tela.'), 405);
            return;
        }

        $usuario = $this->ion_auth->user()->row();
        $nome = $usuario ? trim($usuario->first_name . ' ' . $usuario->last_name) : '';
        $user_id = (int) $this->session->userdata('user_id');
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);

        if (!$this->open_finance_model->travar()) {
            $this->responder_json(array('erro' => true, 'msg' => 'Já existe uma apuração em andamento. Aguarde ela terminar.'), 409);
            return;
        }
        $this->open_finance_model->encerrar_interrompidas();
        $andamento = $this->open_finance_model->em_andamento();
        if ($andamento) {
            $this->open_finance_model->destravar();
            $this->responder_json(array('erro' => true, 'msg' => 'Já existe uma apuração em andamento (nº ' . (int) $andamento->id . '). Aguarde ela terminar.'), 409);
            return;
        }

        $id = $this->open_finance_model->iniciar($user_id, $nome);
        if ($id <= 0) {
            $this->open_finance_model->destravar();
            $this->responder_json(array('erro' => true, 'msg' => 'Não foi possível registrar a apuração.'), 500);
            return;
        }

        try {
            // Quem deu erro na consulta (aba Erros) fica fora dos totais, e a apuração registra quem ficou e o motivo.
            list($linhas, $erros) = $this->comparacao_atual();
            if (!$linhas) {
                throw new RuntimeException($erros ? 'Todos os ' . count($erros) . ' CNPJs deram erro na consulta à TecnoSpeed (veja a aba Erros).' : 'Nenhuma unidade com habilitação de Open Finance.');
            }
            $fora = '';
            if ($erros) {
                $nomes = array();
                foreach ($erros as $l) {
                    $nomes[] = $l['unidade'] . ' (' . $this->formatar_documento($l['documento']) . ')';
                }
                $fora = count($erros) . ' fora da apuração por erro na consulta: ' . implode('; ', $nomes) . '.';
            }
            $resumo = $this->open_finance_model->resumo($linhas);
            if (!$this->open_finance_model->concluir($id, $linhas, $resumo, $fora, $erros)) {
                throw new RuntimeException('Não foi possível gravar os itens da apuração no banco de dados. Nada foi gravado; tente de novo.');
            }
        } catch (Exception $e) {
            $this->open_finance_model->falhar($id, $e->getMessage());
            $this->open_finance_model->destravar();
            log_message('error', 'Open Finance: apuração ' . $id . ' com erro: ' . $e->getMessage());
            $this->responder_json(array('erro' => true, 'id' => $id, 'msg' => 'A apuração nº ' . $id . ' foi registrada com erro. ' . $e->getMessage()), 502);
            return;
        }
        $this->open_finance_model->destravar();
        // Devolve o resultado gravado (aba Apuração) e as linhas apuradas, que atualizam também a comparação atual.
        $this->responder_json(array('erro' => false, 'id' => $id, 'resumo' => $resumo, 'linhas' => $this->marcar_api($linhas), 'erros' => $erros,
            'resultado' => $this->resultado_apuracao($this->open_finance_model->get_apuracao($id)),
            'consultado_em' => date('d/m/Y H:i:s'),
            'msg' => 'Apuração nº ' . $id . ' concluída: ' . count($linhas) . ' unidades/pagadores gravados.' . ($fora !== '' ? ' ' . $fora : '')));
    }

    // Cadastros duplicados de um pagador, conferidos um a um na TecnoSpeed (GET documento). Só leitura.
    public function repetidas()
    {
        if (!$this->exigir_acesso('index')) {
            return;
        }
        $documento = $this->documento_habilitado($this->input->get('documento'));
        if ($documento === null) {
            return;
        }
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);
        $this->load->library('open_finance_xkey');
        try {
            $r = $this->open_finance_xkey->repetidas($documento);
        } catch (RuntimeException $e) {
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 502);
            return;
        }
        $this->responder_json(array('erro' => false) + $r);
    }

    // Desliga, revoga ou exclui os cadastros duplicados escolhidos (POST documento, hashes[]).
    public function desligar_repetidas()
    {
        if (!$this->exigir_acesso('desligar_repetidas')) {
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão da tela.'), 405);
            return;
        }
        $documento = $this->documento_habilitado($this->input->post('documento'));
        if ($documento === null) {
            return;
        }
        $hashes = $this->hashes_enviados();
        if (!$hashes) {
            $this->responder_json(array('erro' => true, 'msg' => 'Escolha pelo menos um cadastro para desligar.'), 422);
            return;
        }
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);
        $this->load->library('open_finance_xkey');
        try {
            $feitos = $this->open_finance_xkey->desligar_repetidas($documento, $hashes);
        } catch (RuntimeException $e) {
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 502);
            return;
        }
        $ok = 0;
        $textos = array();
        $rotulos = array('desligada' => 'desligado', 'revogada' => 'revogado', 'excluida' => 'excluído');
        $por_modo = array();
        foreach ($feitos as $f) {
            $ok += $f['ok'] ? 1 : 0;
            if ($f['ok']) {
                $por_modo[$f['como']] = isset($por_modo[$f['como']]) ? $por_modo[$f['como']] + 1 : 1;
            }
            $textos[] = $f['conta'] . ' (hash ' . $f['hash'] . '): ' . ($f['ok'] ? $rotulos[$f['como']] : 'não desligado, ' . $f['erro']);
        }
        $partes = array();
        foreach ($por_modo as $como => $n) {
            $partes[] = $n . ' ' . $rotulos[$como] . ($n > 1 ? 's' : '');
        }
        try {
            $this->load->model('auditorias_model');
            $this->auditorias_model->create('open_finance', 'desligar_repetidas', 'Desligou cadastros duplicados do Open Finance do pagador '
                . $this->formatar_documento($documento) . ":\n- " . implode("\n- ", $textos));
        } catch (Exception $e) {
            log_message('error', 'Open Finance: auditoria não gravada (' . $e->getMessage() . ').');
        }
        $falhas = count($feitos) - $ok;
        $this->responder_json(array('erro' => $falhas > 0, 'desligados' => $ok, 'itens' => $feitos,
            'msg' => ($ok ? 'Cadastros duplicados: ' . implode(', ', $partes) . '.' : 'Nenhum cadastro desligado.') . ($falhas ? ' ' . $falhas . ' não foi(ram): ' . implode('; ', array_unique(array_filter(array_map(function ($f) {
                return $f['erro'];
            }, $feitos), 'strlen'))) : '')), $ok === 0 ? 502 : 200);
    }

    // Desliga contas que não estão conectadas ao banco, para liberar as vagas (POST documento, hashes[]). Mesma permissão das
    // duplicadas. A tela chama uma vez por pagador. excluir=1: apaga o cadastro que a TecnoSpeed não deixa desligar.
    public function desligar_pendentes()
    {
        if (!$this->exigir_acesso('desligar_repetidas')) {
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão da tela.'), 405);
            return;
        }
        $documento = $this->documento_habilitado($this->input->post('documento'));
        if ($documento === null) {
            return;
        }
        $hashes = $this->hashes_enviados();
        if (!$hashes) {
            $this->responder_json(array('erro' => true, 'msg' => 'Escolha pelo menos uma conta para desligar.'), 422);
            return;
        }
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);
        $this->load->library('open_finance_xkey');
        try {
            $feitos = $this->open_finance_xkey->desligar_pendentes($documento, $hashes, $this->input->post('excluir') === '1');
        } catch (RuntimeException $e) {
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 502);
            return;
        }
        $ok = 0;
        $textos = array();
        foreach ($feitos as $f) {
            $ok += $f['ok'] ? 1 : 0;
            $textos[] = $f['conta'] . ' (hash ' . $f['hash'] . '): ' . $f['texto'];
        }
        if ($ok) {
            try {
                $this->load->model('auditorias_model');
                $this->auditorias_model->create('open_finance', 'desligar_pendentes', 'Desligou contas sem conexão do Open Finance do pagador '
                    . $this->formatar_documento($documento) . ":\n- " . implode("\n- ", $textos));
            } catch (Exception $e) {
                log_message('error', 'Open Finance: auditoria não gravada (' . $e->getMessage() . ').');
            }
        }
        $this->responder_json(array('erro' => $ok < count($feitos), 'desligados' => $ok, 'itens' => $feitos));
    }

    // hashes[] do POST, sem vazios nem repetidos
    private function hashes_enviados()
    {
        return array_values(array_unique(array_filter(array_map(function ($h) {
            return is_string($h) ? trim($h) : '';
        }, (array) $this->input->post('hashes')), 'strlen')));
    }

    public function historico()
    {
        if (!$this->exigir_acesso('historico')) {
            return;
        }
        $inicio = max(0, (int) $this->input->get('inicio'));
        $apuracoes = array();
        foreach ($this->open_finance_model->historico($inicio, self::POR_PAGINA_HISTORICO) as $a) {
            $apuracoes[] = $this->apuracao_json($a);
        }
        $total = $this->open_finance_model->historico_total();
        $this->responder_json(array(
            'erro' => false,
            'apuracoes' => $apuracoes,
            'total' => $total,
            'proximo' => $inicio + count($apuracoes) < $total ? $inicio + count($apuracoes) : null,
        ));
    }

    // Uma apuração gravada, para a aba Apuração
    public function detalhe($id = null)
    {
        if (!$this->pode_ver_apuracao()) {
            $this->exigir_acesso('historico');
            return;
        }
        $apuracao = $this->open_finance_model->get_apuracao((int) $id);
        if (!$apuracao) {
            $this->responder_json(array('erro' => true, 'msg' => 'Apuração não encontrada.'), 404);
            return;
        }
        $this->responder_json(array('erro' => false) + $this->resultado_apuracao($apuracao));
    }

    // Apuração concluída em arquivo: exportar_apuracao/<id>/excel ou /pdf
    public function exportar_apuracao($id = null, $formato = '')
    {
        $erro = '';
        $apuracao = null;
        if (!$this->pode_ver_apuracao()) {
            $erro = 'Você não tem permissão para exportar a apuração do Open Finance.';
        } elseif (!in_array($formato, array('excel', 'pdf'), true) || !($apuracao = $this->open_finance_model->get_apuracao((int) $id)) || $apuracao->status !== 'C') {
            $erro = 'Apuração não encontrada ou não concluída.';
        }
        if ($erro !== '') {
            $this->session->set_flashdata('message', show_alert_error($erro));
            redirect('open_finance', 'refresh');
            return;
        }
        session_write_close();
        @set_time_limit(self::TEMPO_LIMITE_SEG);
        $this->load->library('open_finance_relatorio');
        $dados = $this->resultado_apuracao($apuracao);
        $excel = $formato === 'excel';
        $conteudo = $excel ? $this->open_finance_relatorio->excel($dados) : $this->open_finance_relatorio->pdf($dados);
        $this->output
            ->set_content_type($excel ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf', '')
            ->set_header('Content-Disposition: attachment; filename="apuracao_open_finance_' . (int) $apuracao->id . ($excel ? '.xlsx' : '.pdf') . '"')
            ->set_header('Cache-Control: private, no-store')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($conteudo);
    }

    public function comparar()
    {
        if (!$this->exigir_acesso('historico')) {
            return;
        }
        $ids = array((int) $this->input->get('base'), (int) $this->input->get('atual'));
        if ($ids[0] <= 0 || $ids[1] <= 0 || $ids[0] === $ids[1]) {
            $this->responder_json(array('erro' => true, 'msg' => 'Escolha duas apurações diferentes.'), 400);
            return;
        }
        $apuracoes = array();
        foreach ($ids as $id) {
            $a = $this->open_finance_model->get_apuracao($id);
            if (!$a) {
                $this->responder_json(array('erro' => true, 'msg' => 'Apuração nº ' . $id . ' não encontrada.'), 404);
                return;
            }
            if ($a->status !== 'C') {
                $this->responder_json(array('erro' => true, 'msg' => 'A apuração nº ' . $id . ' não foi concluída; só apurações concluídas podem ser comparadas.'), 400);
                return;
            }
            $apuracoes[] = $a;
        }
        // A base é sempre a mais antiga.
        if ((int) $apuracoes[0]->id > (int) $apuracoes[1]->id) {
            $apuracoes = array($apuracoes[1], $apuracoes[0]);
        }
        $linhas = $this->open_finance_model->comparar(
            $this->open_finance_model->itens($apuracoes[0]->id),
            $this->open_finance_model->itens($apuracoes[1]->id)
        );
        $this->responder_json(array(
            'erro' => false,
            'base' => $this->apuracao_json($apuracoes[0]),
            'atual' => $this->apuracao_json($apuracoes[1]),
            'linhas' => $linhas,
        ));
    }

    /* ------------------------------------------------------------------ */

    // CNPJ/CPF (só dígitos) de uma unidade com habilitação, como na tela; senão responde o erro e devolve null.
    private function documento_habilitado($valor)
    {
        $documento = is_string($valor) ? preg_replace('/\D/', '', $valor) : '';
        if ($documento !== '' && in_array($documento, $this->open_finance_model->documentos_habilitados($this->open_finance_model->habilitacoes_por_documento()), true)) {
            return $documento;
        }
        $this->responder_json(array('erro' => true, 'msg' => 'CNPJ sem habilitação de Open Finance.'), 404);
        return null;
    }

    // Consulta a TecnoSpeed e as habilitações agora: array(linhas, linhas com erro na consulta do CNPJ). Lança
    // RuntimeException quando a TecnoSpeed falha para todos.
    private function comparacao_atual()
    {
        $this->load->library('tecnospeed_open_finance');
        $habilitacoes = $this->open_finance_model->habilitacoes_por_documento();
        $pagadores = $this->tecnospeed_open_finance->consultar($this->open_finance_model->documentos_habilitados($habilitacoes), true);
        $linhas = array();
        $erros = array();
        foreach ($this->open_finance_model->montar_comparacao($habilitacoes, $pagadores) as $l) {
            if ($l['situacao'] === 'erro') {
                $erros[] = $l;
            } else {
                $linhas[] = $l;
            }
        }
        return array($linhas, $erros);
    }

    // Contas da API do portal, para a pessoa reconhecer antes de desligar (só na tela, não vai para a apuração)
    private function marcar_api($linhas)
    {
        $this->load->model('open_finance_contas_model', 'of_contas');
        $daqui = $this->of_contas->hashes();
        foreach ($linhas as $i => $l) {
            foreach ($l['contas'] as $k => $c) {
                $linhas[$i]['contas'][$k]['api'] = !empty($daqui[$c['hash']]);
            }
        }
        return $linhas;
    }

    // array(apuracao, itens, resumo) do que foi gravado; sem itens se não foi concluída
    private function resultado_apuracao($apuracao)
    {
        return array('apuracao' => $this->apuracao_json($apuracao))
            + ($apuracao->status === 'C' ? $this->open_finance_model->dados_apuracao($apuracao) : array('itens' => array(), 'resumo' => null));
    }

    // Quem apura vê e exporta o resultado, mesmo sem a permissão do histórico
    private function pode_ver_apuracao()
    {
        return $this->da_xkey() && ($this->ion_auth->has_permissao('open_finance', 'historico') || $this->ion_auth->has_permissao('open_finance', 'apurar'));
    }

    private function apuracao_json($a)
    {
        return array(
            'id' => (int) $a->id,
            'status' => $a->status,
            'iniciada_em' => $this->data_hora($a->iniciada_em),
            'concluida_em' => $this->data_hora($a->concluida_em),
            'usuario' => (string) $a->usuario,
            'pagadores_ativos' => (int) $a->pagadores_ativos,
            'unidades' => (int) $a->unidades,
            'contas_ativas' => (int) $a->contas_ativas,
            'habilitacoes_total' => (int) $a->habilitacoes_total,
            'habilitacoes_ativas' => (int) $a->habilitacoes_ativas,
            'divergencias' => (int) $a->divergencias,
            'sem_unidade' => (int) $a->sem_unidade,
            'mensagem' => (string) $a->mensagem,
        );
    }

    private function da_xkey()
    {
        return (int) $this->session->userdata('empresa_id') === self::EMPRESA_DONA;
    }

    private function exigir_acesso($permissao)
    {
        if ($this->da_xkey() && $this->ion_auth->has_permissao('open_finance', $permissao)) {
            return true;
        }
        $mensagens = array(
            'index' => 'Você não tem permissão para consultar o Open Finance.',
            'apurar' => 'Você não tem permissão para executar o apurador do Open Finance.',
            'desligar_repetidas' => 'Você não tem permissão para desligar cadastros do Open Finance.',
            'historico' => 'Você não tem permissão para consultar o histórico de apurações do Open Finance.',
        );
        $this->responder_json(array('erro' => true, 'msg' => $mensagens[$permissao]), 403);
        return false;
    }

    private function responder_json($dados, $status = 200)
    {
        // Um texto com codificação inválida não pode zerar a resposta inteira.
        $json = json_encode($dados, defined('JSON_PARTIAL_OUTPUT_ON_ERROR') ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0);
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output($json);
    }

    private function data_hora($valor)
    {
        if (!$valor) {
            return '';
        }
        $t = strtotime($valor);
        return $t ? date('d/m/Y H:i:s', $t) : '';
    }

    private function formatar_documento($documento)
    {
        $d = preg_replace('/\D/', '', (string) $documento);
        if (strlen($d) === 14) {
            return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2);
        }
        if (strlen($d) === 11) {
            return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2);
        }
        return $d;
    }
}
