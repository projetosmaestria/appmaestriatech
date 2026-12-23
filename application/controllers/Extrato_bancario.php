<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Open Finance do cliente (menu lateral "Extrato Open Finance", chamado 52445): o cliente consulta no MaestriaTech o extrato das
 * contas bancárias que a Xkey cadastrou em Habilitações > Produtos do cliente > SAX - OpenFinance > Contas bancárias,
 * sem o SAX Web ERP.
 *
 * Acesso: a empresa a que o usuário está vinculado (user_unidade) tem a habilitação vigente do SAX - OpenFinance, como
 * o ERP (sem permissão de grupo; o menu segue a mesma regra em helpers/menu_helper.php). O usuário vê só as contas ativas
 * dessas empresas; admin e os grupos da equipe (suporte, desenvolvedor, financeiro, supervisor) veem todas. Só leitura do que a rotina automática gravou (crons open_finance; nada daqui
 * chama a TecnoSpeed).
 */
class Extrato_bancario extends Admin_Controller {

    const MAX_DIAS = 366;
    const POR_PAGINA_LOGS = 50;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->page_title->push('Extrato Open Finance');
        $this->data['pagetitle'] = $this->page_title->show();
        $this->breadcrumbs->unshift(1, 'Extrato Open Finance', 'extrato_bancario');
    }

    public function index()
    {
        if (!$this->pode()) {
            $this->session->set_flashdata('message', show_alert_error('O Open Finance não está habilitado para a sua empresa. Fale com a MaestriaTech para contratar.'));
            redirect('dashboard', 'refresh');
        }
        $this->load->library('open_finance_xkey');
        $contas = array();
        foreach ($this->contas() as $c) {
            $contas[] = array(
                'id' => (int) $c->id,
                'unidade_id' => (int) $c->unidade_id,
                'unidade' => trim((string) ($c->unidade ?: $c->razao_social)),
                'nome' => trim((string) $c->apelido) !== '' ? $c->apelido : 'Banco ' . $c->banco . ' · Ag. ' . $c->agencia . ' · Conta ' . $c->conta,
                'banco' => ltrim(preg_replace('/\D/', '', (string) $c->banco), '0'),
                'detalhe' => 'Banco ' . $c->banco . ' · Ag. ' . $c->agencia . ' · Conta ' . $c->conta . ' · ' . trim((string) ($c->unidade ?: $c->razao_social)),
                'liberada' => $c->situacao_banco === 'LIBERADO',
                'situacao' => $this->open_finance_xkey->rotulo_situacao($c->situacao_banco),
                'erro' => $c->sinc_situacao === 'E',
                'ultima_sinc' => $this->data_hora($c->ultima_sinc),
                'saldo' => $c->saldo !== null ? (float) $c->saldo : null,
                'saldo_em' => $this->data_hora($c->saldo_em),
                'sincronizado_ate' => $c->sincronizado_ate ? date('d/m/Y', strtotime($c->sincronizado_ate)) : '',
            );
        }
        $this->data['breadcrumb'] = $this->breadcrumbs->show();
        $this->data['message'] = $this->session->flashdata('message');
        $this->data['contas'] = $contas;
        $this->data['pode_logs'] = $this->ve_todas();
        // Filtro por unidade: todas as unidades que o usuário acessa (com a licença vigente), mesmo as ainda sem conta
        $unidades = $this->of_contas->unidades_do_extrato((int) $this->session->userdata('user_id'), $this->ve_todas());
        foreach ($contas as $c) {
            if (!isset($unidades[$c['unidade_id']])) {
                $unidades[$c['unidade_id']] = $c['unidade'] !== '' ? $c['unidade'] : 'Unidade ' . $c['unidade_id'];
            }
        }
        asort($unidades);
        $this->data['unidades'] = $unidades;
        // Quantas contas revogadas cada unidade tem (aviso na aba Extrato, que leva à aba Revogado). Só a equipe.
        $revogadas = array();
        if ($this->data['pode_logs']) {
            foreach ($this->of_contas->revogadas() as $c) {
                $id = (int) $c->unidade_id;
                $revogadas[$id] = isset($revogadas[$id]) ? $revogadas[$id] + 1 : 1;
            }
        }
        $this->data['revogadas_por_unidade'] = $revogadas;
        $this->auditar('index', 'Abriu o Open Finance (extrato bancário): ' . count($contas) . ' conta(s) disponível(is).');
        $this->template->admin_render('admin/extrato_bancario/index', $this->data);
    }

    // Transações da conta no período, com os totais
    public function dados()
    {
        $r = $this->ler();
        if ($r === null) {
            return;
        }
        list($conta, $inicio, $fim, $linhas) = $r;
        $this->auditar('dados', 'Consultou o extrato da ' . $this->descrever($conta) . ' de ' . date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim)) . ' (' . count($linhas) . ' lançamento(s)).');
        $entradas = 0;
        $saidas = 0;
        $transacoes = array();
        foreach ($linhas as $l) {
            if ($l->pendente !== 'S') {
                if ($l->tipo === 'C') {
                    $entradas += (float) $l->valor;
                } else {
                    $saidas += (float) $l->valor;
                }
            }
            $transacoes[] = array(
                'data' => date('d/m/Y', strtotime($l->data)),
                'descricao' => (string) $l->descricao,
                'documento' => (string) $l->documento,
                'contraparte' => $this->formatar_documento($l->cnpj_cpf),
                'tipo' => $l->tipo,
                'valor' => (float) $l->valor,
                'pendente' => $l->pendente === 'S',
            );
        }
        $this->responder_json(array('erro' => false, 'inicio' => date('d/m/Y', strtotime($inicio)), 'fim' => date('d/m/Y', strtotime($fim)),
            'entradas' => round($entradas, 2), 'saidas' => round($saidas, 2), 'transacoes' => $transacoes));
    }

    // Mesmo extrato em CSV (Excel em português: ponto e vírgula e vírgula decimal)
    public function csv()
    {
        $r = $this->ler();
        if ($r === null) {
            return;
        }
        list($conta, $inicio, $fim, $linhas) = $r;
        $this->auditar('csv', 'Exportou o extrato da ' . $this->descrever($conta) . ' de ' . date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim)) . ' (' . count($linhas) . ' lançamento(s)).');
        $nome = 'extrato_' . $conta->banco . '_' . preg_replace('/\D/', '', $conta->conta) . '_' . $inicio . '_' . $fim . '.csv';
        $saida = fopen('php://temp', 'r+');
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, array('Data', 'Descrição', 'Documento', 'CNPJ/CPF', 'Entrada', 'Saída', 'Situação'), ';');
        foreach ($linhas as $l) {
            $valor = number_format((float) $l->valor, 2, ',', '');
            fputcsv($saida, array(date('d/m/Y', strtotime($l->data)), $l->descricao, $l->documento, $this->formatar_documento($l->cnpj_cpf),
                $l->tipo === 'C' ? $valor : '', $l->tipo === 'D' ? $valor : '', $l->pendente === 'S' ? 'Pendente' : 'Lançada'), ';');
        }
        rewind($saida);
        $this->output->set_content_type('text/csv')->set_header('Content-Disposition: attachment; filename="' . $nome . '"')->set_output(stream_get_contents($saida));
        fclose($saida);
    }

    /**
     * Log do endpoint do Open Finance (API do token, chamadas à TecnoSpeed e rotina; libraries/Open_finance_log.php).
     * Só admin e a equipe da MaestriaTech. Sem id: a lista (filtros data_de, data_ate em AAAA-MM-DD, origem, so_erros, busca,
     * conta_id; paginação por inicio). Com id: um registro com o que foi enviado e o que voltou. A origem CRON (e o id
     * cronAAAAMMDDHHMMSS) lê as execuções da rotina no arquivo application/logs/cron_open_finance.log.
     */
    public function logs($id = null)
    {
        if (!$this->pode() || !$this->ve_todas()) {
            $this->responder_json(array('erro' => true, 'msg' => 'O log do Open Finance é só para a equipe da MaestriaTech.'), 403);
            return;
        }
        $this->load->library('open_finance_log');
        if ($id !== null && preg_match('/^cron\d{14}$/', $id)) {
            $this->execucao($id);
            return;
        }
        if ($this->input->get('origem') !== 'CRON' && !$this->open_finance_log->tabela()) {
            $this->responder_json(array('erro' => true, 'msg' => 'O log do Open Finance ainda não foi criado neste servidor: aplique o script sql/2026-12-15_open_finance_logs.sql.'), 422);
            return;
        }
        if ($id !== null) {
            $l = $this->open_finance_log->detalhe((int) $id);
            if (!$l) {
                $this->responder_json(array('erro' => true, 'msg' => 'Registro do log não encontrado.'), 404);
                return;
            }
            $detalhe = json_decode((string) $l->detalhe, true);
            $this->auditar('logs', 'Abriu o registro #' . (int) $l->id . ' do log do Open Finance (' . $l->origem . ' ' . $l->acao . ').');
            $this->responder_json(array('erro' => false, 'log' => $this->log_json($l) + array(
                'detalhe' => $detalhe !== null ? json_encode($detalhe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $l->detalhe,
            )));
            return;
        }
        $data = function ($v) {
            $v = trim((string) $v);
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
        };
        $filtros = array(
            'data_de' => $data($this->input->get('data_de')),
            'data_ate' => $data($this->input->get('data_ate')),
            'origem' => in_array($this->input->get('origem'), array('API', 'TECNOSPEED', 'ROTINA', 'TELA', 'CRON'), true) ? $this->input->get('origem') : '',
            'so_erros' => $this->input->get('so_erros') === '1',
            'busca' => mb_substr(trim((string) $this->input->get('busca')), 0, 100, 'UTF-8'),
            'conta_id' => (int) $this->input->get('conta_id'),
        );
        $inicio = max(0, (int) $this->input->get('inicio'));
        if ($inicio === 0) {
            $this->auditar('logs', 'Consultou o log do Open Finance (' . ($filtros['data_de'] ?: 'início') . ' a ' . ($filtros['data_ate'] ?: 'hoje')
                . ($filtros['origem'] ? ', origem ' . $filtros['origem'] : '') . ($filtros['so_erros'] ? ', só erros' : '')
                . ($filtros['busca'] !== '' ? ', busca "' . $filtros['busca'] . '"' : '') . ').');
        }
        $linhas = array();
        if ($filtros['origem'] === 'CRON') {
            $execucoes = $this->open_finance_log->execucoes($filtros);
            if ($execucoes === null) {
                $this->responder_json(array('erro' => true, 'msg' => 'O arquivo application/logs/cron_open_finance.log ainda não existe neste servidor ou não pode ser lido.'), 422);
                return;
            }
            foreach (array_slice($execucoes, $inicio, self::POR_PAGINA_LOGS) as $e) {
                $linhas[] = $this->execucao_json($e);
            }
            $this->responder_json(array('erro' => false, 'logs' => $linhas, 'total' => count($execucoes),
                'proximo' => $inicio + count($linhas) < count($execucoes) ? $inicio + count($linhas) : null));
            return;
        }
        foreach ($this->open_finance_log->listar($filtros, $inicio, self::POR_PAGINA_LOGS) as $l) {
            $linhas[] = $this->log_json($l);
        }
        $total = $this->open_finance_log->total($filtros);
        $this->responder_json(array('erro' => false, 'logs' => $linhas, 'total' => $total,
            'proximo' => $inicio + count($linhas) < $total ? $inicio + count($linhas) : null));
    }

    /** Contas revogadas de todas as unidades, com o que a TecnoSpeed respondeu (aba Revogado). Só admin e equipe. */
    public function revogadas()
    {
        if (!$this->pode() || !$this->ve_todas()) {
            $this->responder_json(array('erro' => true, 'msg' => 'As contas revogadas são só para a equipe da MaestriaTech.'), 403);
            return;
        }
        $contas = array();
        foreach ($this->of_contas->revogadas() as $c) {
            $contas[] = $this->revogada_json($c);
        }
        $this->auditar('revogadas', 'Consultou as contas revogadas do Open Finance (' . count($contas) . ').');
        $this->responder_json(array('erro' => false, 'contas' => $contas));
    }

    private function revogada_json($c)
    {
        $detalhe = json_decode((string) $c->revogada_detalhe, true);
        $mensagem = isset($detalhe['resposta']['message']) && is_string($detalhe['resposta']['message']) ? $detalhe['resposta']['message'] : '';
        if ($mensagem === '' && $c->revogada_origem === 'ROTINA') {
            // "falha na conexão (TecnoSpeed: REVOGADO: <motivo>)"
            $mensagem = preg_replace('/^.*?TecnoSpeed: (?:[A-Z_]+: )?(.*?)\)?$/us', '$1', (string) $c->revogada_mensagem);
        }
        if ($mensagem === '') {
            $mensagem = (string) ($c->revogada_mensagem ?: preg_replace('/^Falha na conexão:\s*/u', '', (string) $c->sinc_mensagem));
        }
        $por = array('API' => 'Cliente (API)', 'ROTINA' => 'TecnoSpeed (automática)', 'TELA' => 'Equipe da MaestriaTech');
        $origem = isset($por[$c->revogada_origem]) ? $por[$c->revogada_origem] : '';
        return array(
            'id' => (int) $c->id,
            'unidade_id' => (int) $c->unidade_id,
            'unidade' => trim((string) ($c->unidade ?: $c->razao_social)) ?: 'Unidade ' . (int) $c->unidade_id,
            'nome' => trim((string) $c->apelido) !== '' ? (string) $c->apelido : 'Banco ' . $c->banco . ' · Ag. ' . $c->agencia . ' · Conta ' . $c->conta,
            'detalhe' => 'Banco ' . $c->banco . ' · Ag. ' . $c->agencia . ' · Conta ' . $c->conta,
            'titular' => $this->formatar_documento($c->cnpj_pagador),
            'revogada_em' => $this->data_hora($c->revogada_em ?: $c->alterada_em),
            'revogada_por' => $origem . ($c->revogada_origem === 'TELA' && $c->revogada_por ? ': ' . $c->revogada_por : ''),
            'mensagem' => $mensagem,
            'situacao' => $this->rotulo($c->situacao_banco),
            'ativa' => $c->situacao === 'A',
        );
    }

    /** Hashes conhecidos da conta (GET conta). Só admin e equipe. */
    public function hashes()
    {
        $conta = $this->conta_da_equipe((int) $this->input->get('conta'));
        if (!$conta) {
            return;
        }
        $this->auditar('hashes', 'Abriu a correção do hash da ' . $this->descrever($conta) . '.');
        $lista = array();
        foreach ($this->of_contas->hashes_da_conta($conta) as $h) {
            $lista[] = array(
                'hash' => (string) $h->account_hash,
                'atual' => $h->account_hash === $conta->account_hash,
                'status' => (string) $h->status_tecnospeed,
                'openfinance_id' => (string) $h->openfinance_id,
                'link' => (string) $h->link_conector,
                'origem' => (string) $h->origem,
                'agencia' => (string) $h->agencia,
                'conta' => (string) $h->conta,
                'criado_em' => $this->data_hora($h->criado_em),
                'conferido_em' => $this->data_hora($h->conferido_em),
            );
        }
        $this->responder_json(array('erro' => false, 'tabela' => $this->of_contas->hashes_existe(), 'conta' => array(
            'id' => (int) $conta->id, 'hash' => (string) $conta->account_hash, 'nome' => $this->descrever($conta),
            'caixa' => ltrim(preg_replace('/\D/', '', (string) $conta->banco), '0') === '104', 'situacao' => $this->rotulo($conta->situacao_banco),
            'liberada' => $conta->situacao_banco === 'LIBERADO', 'mensagem' => (string) $conta->sinc_mensagem,
            'titular' => $this->formatar_documento($conta->cnpj_pagador)), 'hashes' => $lista));
    }

    /**
     * Corrige o hash da conta (POST conta, hash opcional). Sem hash: procura na TecnoSpeed o cadastro com a conexão ativa
     * (ou o link pendente) da mesma conta bancária; com hash: usa esse, conferido na TecnoSpeed. Conexão ativa = a conta
     * passa a liberada. Só admin e equipe; uma consulta à TecnoSpeed por clique.
     */
    public function corrigir_hash()
    {
        if ($this->input->method(true) !== 'POST') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão Gerenciar conexão.'), 405);
            return;
        }
        $conta = $this->conta_da_equipe((int) $this->input->post('conta'));
        if (!$conta) {
            return;
        }
        if ($conta->situacao !== 'A') {
            $this->responder_json(array('erro' => true, 'msg' => 'A conta está inativa: reative-a em Habilitações antes de corrigir o hash.'), 409);
            return;
        }
        @set_time_limit(180);
        $this->load->library('open_finance_xkey');
        $hash = trim((string) $this->input->post('hash'));
        $como = $hash !== '' ? 'com o hash ' . $hash : 'procurando na TecnoSpeed';
        try {
            $r = $this->open_finance_xkey->corrigir($conta, $hash, (int) $this->session->userdata('user_id'));
        } catch (RuntimeException $e) {
            $this->auditar('corrigir_hash', 'Tentou corrigir o hash da ' . $this->descrever($conta) . ' (' . $como . '), sem sucesso: ' . $e->getMessage());
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 422);
            return;
        }
        $this->auditar('corrigir_hash', 'Corrigiu o hash da ' . $this->descrever($conta) . ' (' . $como . '): ' . $r['mensagem']);
        $this->responder_json(array('erro' => false, 'msg' => $r['mensagem'], 'liberada' => $r['ativo']));
    }

    /**
     * Caixa: grava a operação da conta na TecnoSpeed (mesmo hash) e busca o link novo do conector (POST conta,
     * operacao). Só admin e equipe.
     */
    public function operacao_caixa()
    {
        if ($this->input->method(true) !== 'POST') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão da tela.'), 405);
            return;
        }
        $conta = $this->conta_da_equipe((int) $this->input->post('conta'));
        if (!$conta) {
            return;
        }
        if ($conta->situacao !== 'A') {
            $this->responder_json(array('erro' => true, 'msg' => 'A conta está inativa: reative-a em Habilitações antes.'), 409);
            return;
        }
        $operacao = (string) $this->input->post('operacao');
        @set_time_limit(180);
        $this->load->library('open_finance_xkey');
        try {
            $r = $this->open_finance_xkey->gravar_operacao_caixa($conta, $operacao, (int) $this->session->userdata('user_id'));
        } catch (RuntimeException $e) {
            $this->auditar('operacao_caixa', 'Tentou gravar a operação ' . $operacao . ' na ' . $this->descrever($conta) . ', sem sucesso: ' . $e->getMessage());
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 422);
            return;
        }
        $this->auditar('operacao_caixa', 'Gravou a operação ' . preg_replace('/\D/', '', $operacao) . ' na ' . $this->descrever($conta) . ': ' . $r['mensagem']);
        $this->responder_json(array('erro' => false, 'msg' => $r['mensagem'], 'link' => $r['link'], 'liberada' => $r['ativo']));
    }

    /**
     * Revoga a conexão do Open Finance da conta (POST conta) e devolve o link novo para o titular autorizar de novo
     * (ex.: autorizou na conta pessoal em vez da PJ). Só admin e equipe.
     */
    public function revogar()
    {
        if ($this->input->method(true) !== 'POST') {
            $this->responder_json(array('erro' => true, 'msg' => 'Use o botão da tela.'), 405);
            return;
        }
        $conta = $this->conta_da_equipe((int) $this->input->post('conta'));
        if (!$conta) {
            return;
        }
        if ($conta->situacao !== 'A') {
            $this->responder_json(array('erro' => true, 'msg' => 'A conta está inativa: reative-a em Habilitações antes.'), 409);
            return;
        }
        @set_time_limit(180);
        $this->load->library('open_finance_xkey');
        try {
            $r = $this->open_finance_xkey->revogar($conta, (int) $this->session->userdata('user_id'));
        } catch (RuntimeException $e) {
            $this->auditar('revogar', 'Tentou revogar a conexão do Open Finance da ' . $this->descrever($conta) . ', sem sucesso: ' . $e->getMessage());
            $this->responder_json(array('erro' => true, 'msg' => $e->getMessage()), $e->getCode() >= 400 ? $e->getCode() : 422);
            return;
        }
        $this->auditar('revogar', 'Revogou a conexão do Open Finance da ' . $this->descrever($conta) . ': ' . $r['mensagem']);
        $this->responder_json(array('erro' => false, 'msg' => $r['mensagem'], 'link' => $r['link']));
    }

    // Registro na tela Auditoria (quem fez o quê no extrato). Falha não interrompe a operação.
    private function auditar($metodo, $texto)
    {
        try {
            $this->load->model('auditorias_model');
            $this->auditorias_model->create('extrato_bancario', $metodo, mb_substr($texto, 0, 60000, 'UTF-8'));
        } catch (Exception $e) {
            log_message('error', 'Extrato bancário: auditoria não gravada (' . $e->getMessage() . ').');
        }
    }

    private function descrever($conta)
    {
        return 'conta ' . (int) $conta->id . ' (' . (trim((string) $conta->apelido) !== '' ? $conta->apelido . ' · ' : '')
            . 'banco ' . $conta->banco . ' ag. ' . $conta->agencia . ' conta ' . $conta->conta . ', titular ' . $this->formatar_documento($conta->cnpj_pagador) . ')';
    }

    /* ------------------------------------------------------------------ */

    // Conta para as ações da equipe (hashes). null = já respondeu o erro.
    private function conta_da_equipe($id)
    {
        if (!$this->pode() || !$this->ve_todas()) {
            $this->responder_json(array('erro' => true, 'msg' => 'A correção do hash é só para a equipe da MaestriaTech.'), 403);
            return null;
        }
        $conta = $this->of_contas->por_id($id);
        if (!$conta) {
            $this->responder_json(array('erro' => true, 'msg' => 'Conta não encontrada.'), 404);
            return null;
        }
        return $conta;
    }

    private function rotulo($situacao)
    {
        $this->load->library('open_finance_xkey');
        return $this->open_finance_xkey->rotulo_situacao($situacao);
    }

    private function ve_todas()
    {
        return $this->of_contas->ve_todas((int) $this->session->userdata('user_id'), $this->ion_auth->is_admin());
    }

    private function log_json($l)
    {
        $conta = '';
        if (!empty($l->banco)) {
            $conta = trim(($l->apelido ? $l->apelido . ' · ' : '') . 'Banco ' . $l->banco . ' · Ag. ' . $l->agencia . ' · Conta ' . $l->conta);
        }
        $t = strtotime($l->criado_em);
        return array(
            'id' => (int) $l->id,
            'data' => $t ? date('d/m/Y H:i:s', $t) : '',
            'origem' => (string) $l->origem,
            'acao' => (string) $l->acao,
            'sucesso' => $l->sucesso === 'S',
            'http_status' => $l->http_status !== null ? (int) $l->http_status : null,
            'unidade' => (string) $l->unidade_nome,
            'conta_id' => $l->conta_id !== null ? (int) $l->conta_id : null,
            'conta' => $conta,
            'documento' => $this->formatar_documento($l->documento),
            'mensagem' => (string) $l->mensagem,
            'usuario' => (string) $l->usuario,
            'ip' => (string) $l->ip,
            'duracao_ms' => $l->duracao_ms !== null ? (int) $l->duracao_ms : null,
        );
    }

    // Uma execução da rotina (id cronAAAAMMDDHHMMSS), com a saída completa
    private function execucao($id)
    {
        foreach ((array) $this->open_finance_log->execucoes(array()) as $e) {
            if ($e->id === $id) {
                $this->auditar('logs', 'Abriu a execução da rotina do Open Finance de ' . date('d/m/Y H:i:s', strtotime($e->criado_em)) . '.');
                $this->responder_json(array('erro' => false, 'log' => $this->execucao_json($e) + array('detalhe' => $e->detalhe)));
                return;
            }
        }
        $this->responder_json(array('erro' => true, 'msg' => 'Execução da rotina não encontrada no arquivo de log.'), 404);
    }

    private function execucao_json($e)
    {
        return array(
            'id' => $e->id,
            'data' => date('d/m/Y H:i:s', strtotime($e->criado_em)),
            'origem' => 'CRON',
            'acao' => 'Execução da rotina',
            'sucesso' => $e->sucesso === 'S',
            'http_status' => null,
            'unidade' => '',
            'conta_id' => null,
            'conta' => '',
            'documento' => '',
            'mensagem' => $e->mensagem,
            'usuario' => '',
            'ip' => '',
            'duracao_ms' => null,
        );
    }

    // Conta liberada para o usuário e o período (GET conta, inicio, fim em AAAA-MM-DD). null = já respondeu o erro.
    private function ler()
    {
        if (!$this->pode()) {
            $this->responder_json(array('erro' => true, 'msg' => 'O Open Finance não está habilitado para a sua empresa.'), 403);
            return null;
        }
        $id = (int) $this->input->get('conta');
        $conta = null;
        foreach ($this->contas() as $c) {
            if ((int) $c->id === $id) {
                $conta = $c;
            }
        }
        if (!$conta) {
            $this->responder_json(array('erro' => true, 'msg' => 'Conta não encontrada ou sem acesso para o seu usuário.'), 404);
            return null;
        }
        $inicio = (string) $this->input->get('inicio');
        $fim = (string) $this->input->get('fim');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) || $inicio > $fim) {
            $this->responder_json(array('erro' => true, 'msg' => 'Informe o período (data inicial até a final).'), 422);
            return null;
        }
        if ((strtotime($fim) - strtotime($inicio)) / 86400 > self::MAX_DIAS) {
            $this->responder_json(array('erro' => true, 'msg' => 'Período de no máximo ' . self::MAX_DIAS . ' dias.'), 422);
            return null;
        }
        return array($conta, $inicio, $fim, $this->of_contas->extrato($conta->id, $inicio, $fim));
    }

    private function pode()
    {
        if ((int) $this->session->userdata('empresa_id') !== ID_EMPRESA_OPEN_FINANCE) {
            return false;
        }
        return $this->of_contas->pode_acessar((int) $this->session->userdata('user_id'), $this->ion_auth->is_admin());
    }

    private function contas()
    {
        return $this->of_contas->contas_do_usuario((int) $this->session->userdata('user_id'),
            $this->of_contas->ve_todas((int) $this->session->userdata('user_id'), $this->ion_auth->is_admin()));
    }

    private function responder_json($dados, $status = 200)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)
            ->set_output(json_encode($dados, defined('JSON_PARTIAL_OUTPUT_ON_ERROR') ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0));
    }

    private function data_hora($valor)
    {
        $t = $valor ? strtotime($valor) : false;
        return $t ? date('d/m/Y H:i', $t) : '';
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
