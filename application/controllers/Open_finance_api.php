<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * API do Open Finance do Xkey Chamados (chamado 52445): a ponte do extrato bancário para qualquer sistema, em qualquer
 * ambiente, pelo endereço do Xkey Chamados. Não tem relação com o SAX Web ERP nem com as contas vinculadas por ele.
 *
 * Autenticação: headers X-Cnpj (CNPJ da unidade habilitada, com ou sem máscara) e X-Token (token da unidade, gerado na
 * habilitação do produto "SAX - OpenFinance" e mostrado em Habilitações > card do produto > Contas bancárias).
 *
 *   POST api/open_finance/conta    { banco, agencia, agencia_digito?, conta, conta_digito?, apelido?, inicio?, fim? }
 *        conta não cadastrada: cadastra na TecnoSpeed (dentro da quantidade de contas da habilitação) e devolve o link
 *        do conector para o titular dar o consentimento no banco (201); aguardando o banco: o mesmo link (200);
 *        liberada: o extrato do período (padrão: últimos 30 dias) e o saldo (200).
 *   GET  api/open_finance/contas   contas do CNPJ (situação, link das pendentes, saldo) e as vagas da licença.
 *   GET  api/open_finance/extrato?conta=<id>&inicio=&fim=   só o extrato de uma conta.
 *
 * Só lê o que a rotina automática (crons open_finance, Open_finance_xkey::rotina) gravou: a única chamada à TecnoSpeed
 * daqui é o cadastro da conta nova (o mesmo do card da habilitação). Documentação: docs/open_finance_api.md.
 */
class Open_finance_api extends CI_Controller {

    // Chamadas por IP a cada JANELA_SEGUNDOS
    const LIMITE_CHAMADAS = 120;
    const JANELA_SEGUNDOS = 60;
    const DIAS_PADRAO = 30;
    const DIAS_MAXIMO = 366;

    private $unidade = null;
    private $documento = '';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->load->library('open_finance_xkey');
    }

    /** POST api/open_finance/conta: cadastra (devolve o link) ou devolve o extrato da conta. */
    public function conta()
    {
        if (!$this->exigir('POST')) {
            return;
        }
        $banco = $this->digitos($this->campo('banco'));
        $agencia = $this->digitos($this->campo('agencia'));
        $conta_num = $this->digitos($this->campo('conta'));
        $faltando = array();
        if (strlen($banco) !== 3) { $faltando[] = 'banco (código de 3 dígitos)'; }
        if ($agencia === '') { $faltando[] = 'agencia'; }
        if ($conta_num === '') { $faltando[] = 'conta'; }
        if ($faltando) {
            $this->erro(422, 'Preencha: ' . implode(', ', $faltando) . '.');
            return;
        }
        $periodo = $this->periodo();
        if (!$periodo) {
            return;
        }

        $conta = $this->localizar($banco, $agencia, $conta_num);
        if (!$conta) {
            @set_time_limit(180);
            try {
                $conta = $this->open_finance_xkey->habilitar(array(
                    'unidade_id' => (int) $this->unidade->id, 'cnpj_pagador' => '', 'apelido' => (string) $this->campo('apelido'),
                    'banco' => $banco, 'agencia' => $agencia, 'agencia_digito' => (string) $this->campo('agencia_digito'),
                    'conta' => $conta_num, 'conta_digito' => (string) $this->campo('conta_digito'),
                ), null);
            } catch (RuntimeException $e) {
                $this->erro($e->getCode() >= 400 ? $e->getCode() : 422, $e->getMessage());
                return;
            }
            log_message('info', 'Open Finance API: conta ' . $conta->id . ' cadastrada para a unidade ' . $this->unidade->id);
            $this->responder(array(
                'situacao' => 'aguardando_consentimento',
                'mensagem' => 'Conta cadastrada na TecnoSpeed. O titular precisa abrir o link e dar o consentimento no banco; depois que o banco liberar, o extrato começa a chegar (a rotina confere a cada 30 minutos).',
                'link_conector' => (string) $conta->link_conector,
                'conta' => $this->conta_json($conta),
            ), 201);
            return;
        }
        if ($conta->situacao !== 'A') {
            $this->erro(409, 'Esta conta está inativa no Xkey Chamados: peça à Xkey para reativá-la.', array('conta' => $this->conta_json($conta)));
            return;
        }
        if ($conta->situacao_banco !== 'LIBERADO') {
            $this->responder(array(
                'situacao' => 'aguardando_banco',
                'mensagem' => 'A conta está cadastrada, mas o banco ainda não liberou o Open Finance (' . $this->open_finance_xkey->rotulo_situacao($conta->situacao_banco)
                    . '). Se o titular ainda não deu o consentimento, envie o link do conector.',
                'link_conector' => (string) $conta->link_conector,
                'conta' => $this->conta_json($conta),
            ));
            return;
        }
        $this->responder(array(
            'situacao' => 'liberada',
            'conta' => $this->conta_json($conta),
            'periodo' => array('inicio' => $periodo[0], 'fim' => $periodo[1]),
            'extrato' => $this->extrato_json($conta->id, $periodo),
        ));
    }

    /** GET api/open_finance/contas */
    public function contas()
    {
        if (!$this->exigir('GET')) {
            return;
        }
        $grupo = Open_finance_contas_model::grupo($this->documento);
        $licenca = $this->of_contas->licenca($grupo);
        $contas = array();
        foreach ($this->of_contas->contas_para_api($this->unidade->id) as $c) {
            $contas[] = $this->conta_json($c);
        }
        $usadas = $this->of_contas->ativas($grupo);
        $this->responder(array(
            'cnpj' => $this->documento,
            'contas' => $contas,
            'vagas' => array(
                'limite' => (int) $licenca['limite'],
                'em_uso' => $usadas,
                'livres' => max(0, (int) $licenca['limite'] - $usadas),
                'observacao' => 'Vagas somadas entre matriz e filiais (mesma raiz de CNPJ)' . ($licenca['saxweb'] ? '; as contas do SAX Web ERP também ocupam vaga e são contadas no cadastro.' : '.'),
            ),
        ));
    }

    /** GET api/open_finance/extrato?conta=<id>&inicio=&fim= */
    public function extrato()
    {
        if (!$this->exigir('GET')) {
            return;
        }
        $conta = $this->of_contas->por_id((int) $this->input->get('conta'));
        if (!$conta || (int) $conta->unidade_id !== (int) $this->unidade->id) {
            $this->erro(404, 'Conta não encontrada para este CNPJ (informe conta = id devolvido em contas).');
            return;
        }
        $periodo = $this->periodo();
        if (!$periodo) {
            return;
        }
        $this->responder(array(
            'situacao' => $conta->situacao !== 'A' ? 'inativa' : ($conta->situacao_banco === 'LIBERADO' ? 'liberada' : 'aguardando_banco'),
            'conta' => $this->conta_json($conta),
            'periodo' => array('inicio' => $periodo[0], 'fim' => $periodo[1]),
            'extrato' => $this->extrato_json($conta->id, $periodo),
        ));
    }

    /* ---------------------------------------------------------------------
     * Autenticação e apoio
     * ------------------------------------------------------------------- */

    /** Método, limite por IP, CNPJ e token. Responde o erro e devolve false se não passar. */
    private function exigir($metodo)
    {
        if ($this->input->method(true) !== $metodo) {
            $this->erro(405, 'Use ' . $metodo . '.');
            return false;
        }
        if (!$this->dentro_do_limite()) {
            $this->erro(429, 'Muitas chamadas: aguarde um minuto.');
            return false;
        }
        $cnpj = $this->digitos($this->input->get_request_header('X-Cnpj', true) ?: $this->campo('cnpj'));
        $token = trim((string) ($this->input->get_request_header('X-Token', true) ?: ''));
        if ($token === '') {
            $autorizacao = (string) $this->input->get_request_header('Authorization', true);
            if (stripos($autorizacao, 'Bearer ') === 0) {
                $token = trim(substr($autorizacao, 7));
            }
        }
        if ($cnpj === '' || $token === '') {
            $this->erro(401, 'Informe os headers X-Cnpj e X-Token.');
            return false;
        }
        $unidade = $this->of_contas->unidade_do_token($token);
        if (!$unidade || Open_finance_contas_model::documento_da_unidade($unidade) !== $cnpj) {
            $this->erro(401, 'CNPJ ou token inválido.');
            return false;
        }
        $licenca = $this->of_contas->licenca(Open_finance_contas_model::grupo($cnpj));
        if ((int) $licenca['limite'] <= 0) {
            $this->erro(403, 'Este CNPJ não tem habilitação vigente do SAX - OpenFinance (com quantidade de contas no módulo OpenFinance).');
            return false;
        }
        $this->unidade = $unidade;
        $this->documento = $cnpj;
        return true;
    }

    /** Conta da unidade com o mesmo banco, agência e número (sem zeros à esquerda; o dígito não precisa vir). */
    private function localizar($banco, $agencia, $conta)
    {
        $base = function ($valor) {
            $partes = explode('-', (string) $valor);
            return ltrim(preg_replace('/\D/', '', $partes[0]), '0');
        };
        foreach ($this->of_contas->contas_para_api($this->unidade->id) as $c) {
            if ($c->banco === $banco && $base($c->agencia) === ltrim($agencia, '0') && $base($c->conta) === ltrim($conta, '0')) {
                return $c;
            }
        }
        return null;
    }

    /** Período (inicio/fim em AAAA-MM-DD ou DD/MM/AAAA; padrão: últimos 30 dias). Responde 422 e devolve null se inválido. */
    private function periodo()
    {
        $fim = $this->data($this->campo('fim')) ?: date('Y-m-d');
        $inicio = $this->data($this->campo('inicio')) ?: date('Y-m-d', strtotime($fim . ' -' . self::DIAS_PADRAO . ' days'));
        if (($this->campo('inicio') !== '' && !$this->data($this->campo('inicio'))) || ($this->campo('fim') !== '' && !$this->data($this->campo('fim')))) {
            $this->erro(422, 'Datas inválidas: use AAAA-MM-DD ou DD/MM/AAAA em inicio e fim.');
            return null;
        }
        if ($inicio > $fim) {
            $this->erro(422, 'O início do período precisa ser igual ou anterior ao fim.');
            return null;
        }
        if ((strtotime($fim) - strtotime($inicio)) / 86400 > self::DIAS_MAXIMO) {
            $this->erro(422, 'Período de no máximo ' . self::DIAS_MAXIMO . ' dias.');
            return null;
        }
        return array($inicio, $fim);
    }

    private function data($valor)
    {
        $valor = trim((string) $valor);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) || preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valor, $m2)) {
            if (isset($m2)) {
                $m = array(0, $m2[3], $m2[2], $m2[1]);
            }
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }
        return null;
    }

    private function conta_json($c)
    {
        return array(
            'id' => (int) $c->id,
            'apelido' => (string) $c->apelido,
            'titular' => (string) $c->cnpj_pagador,
            'banco' => (string) $c->banco,
            'agencia' => (string) $c->agencia,
            'conta' => (string) $c->conta,
            'ativa' => $c->situacao === 'A',
            'liberada' => $c->situacao === 'A' && $c->situacao_banco === 'LIBERADO',
            'situacao_banco' => (string) $c->situacao_banco,
            'situacao_banco_descricao' => $this->open_finance_xkey->rotulo_situacao($c->situacao_banco),
            'link_conector' => $c->situacao === 'A' && $c->situacao_banco !== 'LIBERADO' ? (string) $c->link_conector : '',
            'consentimento_ate' => $c->consentimento_ate,
            'saldo' => $c->saldo !== null ? (float) $c->saldo : null,
            'saldo_em' => $c->saldo_em,
            'ultima_busca' => $c->ultima_sinc,
            'ultima_busca_resultado' => (string) $c->sinc_mensagem,
            'extrato_ate' => $c->sincronizado_ate,
            'ultima_transacao' => isset($c->ultima_transacao) ? $c->ultima_transacao : null,
        );
    }

    private function extrato_json($conta_id, $periodo)
    {
        $linhas = array();
        foreach ($this->of_contas->extrato($conta_id, $periodo[0], $periodo[1]) as $t) {
            $linhas[] = array(
                'data' => $t->data,
                'tipo' => $t->tipo,
                'valor' => (float) $t->valor,
                'descricao' => (string) $t->descricao,
                'documento' => $t->documento,
                'cnpj_cpf' => $t->cnpj_cpf,
                'pendente' => $t->pendente === 'S',
            );
        }
        return $linhas;
    }

    /** Campo do corpo JSON, do formulário ou da querystring. */
    private function campo($nome)
    {
        static $json = null;
        if ($json === null) {
            $json = json_decode($this->input->raw_input_stream, true);
            $json = is_array($json) ? $json : array();
        }
        if (isset($json[$nome]) && is_scalar($json[$nome])) {
            return trim((string) $json[$nome]);
        }
        $valor = $this->input->post($nome);
        if ($valor === null) {
            $valor = $this->input->get($nome);
        }
        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    private function digitos($valor)
    {
        return preg_replace('/\D/', '', (string) $valor);
    }

    /** Limite de chamadas por IP, em arquivo temporário (como o saxweb_app). Sem o arquivo, a chamada segue. */
    private function dentro_do_limite()
    {
        $arquivo = sys_get_temp_dir() . '/open_finance_api_' . md5($this->input->ip_address()) . '.json';
        $fp = @fopen($arquivo, 'c+');
        if (!$fp) {
            return true;
        }
        flock($fp, LOCK_EX);
        $registro = json_decode(stream_get_contents($fp), true);
        $agora = time();
        if (!is_array($registro) || !isset($registro['inicio'], $registro['total']) || $registro['inicio'] + self::JANELA_SEGUNDOS <= $agora) {
            $registro = array('inicio' => $agora, 'total' => 0);
        }
        $registro['total']++;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($registro));
        flock($fp, LOCK_UN);
        fclose($fp);
        return $registro['total'] <= self::LIMITE_CHAMADAS;
    }

    private function erro($status, $mensagem, $extra = array())
    {
        $this->responder(array_merge(array('erro' => true, 'mensagem' => $mensagem), $extra), $status);
    }

    private function responder($dados, $status = 200)
    {
        if (!isset($dados['erro'])) {
            $dados = array_merge(array('erro' => false), $dados);
        }
        $this->output->set_content_type('application/json', 'utf-8')->set_status_header($status)
            ->set_output(json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
