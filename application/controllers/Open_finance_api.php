<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * API do Open Finance do MaestriaTech (chamado 52445): a ponte do extrato bancário para qualquer sistema, em qualquer
 * ambiente, pelo endereço do MaestriaTech. Não tem relação com o MaestriaTech ERP nem com as contas vinculadas por ele.
 *
 * Autenticação: X-Token (token da unidade, gerado na habilitação do produto "SAX - OpenFinance" e mostrado em
 * Habilitações > card do produto > Token da API) e X-Cnpj (CNPJ ou CPF do TITULAR da conta, com ou sem máscara). O token
 * diz de quem é a licença: a conta pode ser de qualquer titular (a matriz cadastra contas de filiais ou de outras
 * empresas com o token dela) e ocupa vaga na quantidade do módulo OpenFinance da habilitação da unidade do token
 * (somada entre matriz e filiais).
 *
 *   POST api/open_finance/conta    { banco, agencia, agencia_digito?, conta, conta_digito?, apelido?, titular_nome?, inicio?, fim? }
 *        conta não cadastrada: cadastra na TecnoSpeed (dentro da quantidade de contas da habilitação) e devolve o link
 *        do conector para o titular dar o consentimento no banco (201); aguardando o banco: o mesmo link (200);
 *        liberada: o extrato do período (padrão: últimos 30 dias) e o saldo (200). titular_nome é obrigatório quando o
 *        X-Cnpj não é da unidade do token nem de uma filial dela (a TecnoSpeed pede o nome do titular).
 *   GET  api/open_finance/contas   contas do titular do X-Cnpj cadastradas com o token (situação, link, saldo) e as vagas.
 *   GET  api/open_finance/extrato?conta=<id>&inicio=&fim=   só o extrato de uma conta do titular do X-Cnpj.
 *   POST api/open_finance/revogar  { conta: <id> } ou { banco, agencia, conta }   revoga a autorização da conta na
 *        TecnoSpeed, inativa a conta e libera a vaga na hora (o cliente pode cadastrar outra). Cadastrar a mesma conta de
 *        novo (POST conta) a reativa no mesmo cadastro, se houver vaga, e devolve o link para o titular autorizar. No
 *        máximo uma revogação por conta a cada MINUTOS_ENTRE_REVOGACOES. A conta inativada pela MaestriaTech só a MaestriaTech reativa.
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
    const MINUTOS_ENTRE_REVOGACOES = 10;

    private $unidade = null;   // unidade dona do token (licença)
    private $documento = '';   // CNPJ/CPF do titular da conta (X-Cnpj)
    private $grupo = '';       // grupo da licença (raiz do CNPJ da unidade do token)
    private $comeco;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('open_finance_contas_model', 'of_contas');
        $this->load->library('open_finance_xkey');
        $this->load->library('open_finance_log');
        $this->open_finance_log->contexto(array('origem' => 'API'));
        $this->comeco = microtime(true);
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
                    'unidade_id' => (int) $this->unidade->id, 'cnpj_pagador' => $this->documento, 'apelido' => (string) $this->campo('apelido'),
                    'banco' => $banco, 'agencia' => $agencia, 'agencia_digito' => (string) $this->campo('agencia_digito'),
                    'conta' => $conta_num, 'conta_digito' => (string) $this->campo('conta_digito'),
                    'permitir_outra_raiz' => true, 'titular_nome' => (string) $this->campo('titular_nome'),
                    'devolver_existente' => true,
                ), null);
            } catch (RuntimeException $e) {
                $this->erro($e->getCode() >= 400 ? $e->getCode() : 422, $e->getMessage());
                return;
            }
        }
        if (empty($conta->ja_existia) && isset($conta->ja_existia)) {
            // Cadastrada agora (ou o accountHash que já existia na TecnoSpeed foi aproveitado)
            log_message('info', 'Open Finance API: conta ' . $conta->id . ' cadastrada para a unidade ' . $this->unidade->id);
            $this->responder(array(
                'situacao' => 'aguardando_consentimento',
                'mensagem' => 'Conta cadastrada na TecnoSpeed. O titular precisa abrir o link e dar o consentimento no banco; depois que o banco liberar, o extrato começa a chegar (a rotina confere a cada 30 minutos).',
                'link_conector' => (string) $conta->link_conector,
                'conta' => $this->conta_json($conta),
            ), 201);
            return;
        }
        if ((int) $conta->unidade_id !== (int) $this->unidade->id) {
            $this->erro(409, 'Esta conta já está cadastrada no Open Finance com o token de outra unidade.');
            return;
        }
        // Conta que o próprio cliente revogou (vaga liberada): cadastrar de novo reativa no mesmo hash, se houver vaga
        if ($conta->situacao !== 'A' && $conta->situacao_banco === Open_finance_xkey::REVOGADA_CLIENTE) {
            try {
                $conta = $this->open_finance_xkey->reativar_revogada($conta);
            } catch (RuntimeException $e) {
                $this->erro($e->getCode() >= 400 ? $e->getCode() : 409, $e->getMessage(), array('conta' => $this->conta_json($conta)));
                return;
            }
            $this->responder(array(
                'situacao' => 'aguardando_consentimento',
                'mensagem' => 'A conta revogada foi reativada e voltou a ocupar uma vaga. O titular precisa abrir o link e dar o consentimento no banco.',
                'link_conector' => (string) $conta->link_conector,
                'conta' => $this->conta_json($conta),
            ));
            return;
        }
        // Cadastro repetido de conta ainda não liberada: confere na TecnoSpeed (no máximo a cada 30 minutos) se outro
        // cadastro da mesma conta já tem a conexão ativa e corrige o hash (passa a liberada)
        $conta = $this->open_finance_xkey->conferir_existente($conta);
        if ($conta->situacao !== 'A') {
            $this->erro(409, 'Esta conta está inativa no MaestriaTech: peça à MaestriaTech para reativá-la.', array('conta' => $this->conta_json($conta)));
            return;
        }
        // Conexão que falhou na TecnoSpeed (a rotina leu o openFinanceErrorMessage): cadastrar de novo revoga a conexão
        // quebrada no mesmo hash (a vaga continua ocupada) e devolve o link novo para o titular autorizar de novo
        if ($conta->situacao_banco === Open_finance_xkey::FALHA_CONEXAO) {
            if ($this->revogada_ha_pouco($conta)) {
                return;
            }
            $motivo_anterior = $this->motivo_falha($conta);
            @set_time_limit(180);
            try {
                $r = $this->open_finance_xkey->revogar($conta, null, false);
            } catch (RuntimeException $e) {
                $this->erro($e->getCode() >= 400 ? $e->getCode() : 502, $e->getMessage(), array('conta' => $this->conta_json($conta)));
                return;
            }
            $conta = $this->of_contas->por_id($conta->id);
            $this->responder(array(
                'situacao' => 'aguardando_consentimento',
                'mensagem' => 'A conexão anterior desta conta falhou na TecnoSpeed e foi revogada. ' . ($r['link'] !== ''
                    ? 'O titular precisa abrir o link novo e autorizar no banco esta mesma conta (banco, agência e conta cadastrados).'
                    : 'A TecnoSpeed não devolveu o link novo: tente de novo em alguns minutos.'),
                'motivo_falha_anterior' => $motivo_anterior,
                'link_conector' => (string) $conta->link_conector,
                'conta' => $this->conta_json($conta),
            ));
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
        $grupo = $this->grupo;
        $licenca = $this->of_contas->licenca($grupo);
        $contas = array();
        foreach ($this->contas_do_titular() as $c) {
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
                'observacao' => 'Vagas da habilitação da unidade do token, somadas entre matriz e filiais e com as contas de todos os titulares cadastradas com ela' . ($licenca['saxweb'] ? '; as contas do MaestriaTech ERP também ocupam vaga e são contadas no cadastro.' : '.'),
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
        if (!$conta || (int) $conta->unidade_id !== (int) $this->unidade->id || $this->digitos($conta->cnpj_pagador) !== $this->documento) {
            $this->erro(404, 'Conta não encontrada para este CNPJ (informe conta = id devolvido em contas).');
            return;
        }
        $periodo = $this->periodo();
        if (!$periodo) {
            return;
        }
        $this->responder(array(
            'situacao' => $conta->situacao !== 'A' ? 'inativa' : ($conta->situacao_banco === 'LIBERADO' ? 'liberada'
                : ($conta->situacao_banco === Open_finance_xkey::FALHA_CONEXAO ? 'falha_conexao' : 'aguardando_banco')),
            'conta' => $this->conta_json($conta),
            'periodo' => array('inicio' => $periodo[0], 'fim' => $periodo[1]),
            'extrato' => $this->extrato_json($conta->id, $periodo),
        ));
    }

    /** POST api/open_finance/revogar: revoga a conexão da conta e devolve o link novo. */
    public function revogar()
    {
        if (!$this->exigir('POST')) {
            return;
        }
        $conta = null;
        $id = (int) $this->campo('conta');
        $banco = $this->digitos($this->campo('banco'));
        if ($banco !== '') {
            // Pelos dados da conta bancária (conta = número da conta)
            $conta = $this->localizar($banco, $this->digitos($this->campo('agencia')), $this->digitos($this->campo('conta')));
        } elseif ($id > 0) {
            foreach ($this->contas_do_titular() as $c) {
                if ((int) $c->id === $id) {
                    $conta = $c;
                }
            }
        } else {
            $this->erro(422, 'Informe conta (id devolvido em contas) ou banco, agencia e conta.');
            return;
        }
        if (!$conta) {
            $this->erro(404, 'Conta não encontrada para este CNPJ e token.');
            return;
        }
        if ($conta->situacao !== 'A' && $conta->situacao_banco === Open_finance_xkey::REVOGADA_CLIENTE) {
            $this->erro(409, 'Esta conta já foi revogada e a vaga já está liberada. Para usá-la de novo, cadastre-a outra vez (POST conta).', array('conta' => $this->conta_json($conta)));
            return;
        }
        if ($conta->situacao !== 'A') {
            $this->erro(409, 'Esta conta está inativa no MaestriaTech: peça à MaestriaTech para reativá-la.', array('conta' => $this->conta_json($conta)));
            return;
        }
        if ($this->revogada_ha_pouco($conta)) {
            return;
        }
        @set_time_limit(180);
        try {
            // Revogação pelo cliente: a conta fica inativa e a vaga é liberada na hora
            $r = $this->open_finance_xkey->revogar($conta, null, true);
        } catch (RuntimeException $e) {
            $this->erro($e->getCode() >= 400 ? $e->getCode() : 422, $e->getMessage(), array('conta' => $this->conta_json($conta)));
            return;
        }
        $conta = $this->of_contas->por_id($conta->id);
        $licenca = $this->of_contas->licenca($this->grupo);
        $em_uso = $this->of_contas->ativas($this->grupo);
        $this->responder(array(
            'situacao' => 'revogada',
            'mensagem' => $r['mensagem'] . ' Para usar esta mesma conta de novo, cadastre-a outra vez (POST conta): ela é reativada se houver vaga e devolve o link para o titular autorizar.'
                . ' Peça ao titular para cancelar também o compartilhamento antigo no app do banco.',
            'conta' => $this->conta_json($conta),
            'vagas' => array('limite' => (int) $licenca['limite'], 'em_uso' => $em_uso, 'livres' => max(0, (int) $licenca['limite'] - $em_uso)),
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
            $this->erro(401, 'Informe os headers X-Cnpj (CNPJ ou CPF do titular da conta) e X-Token.');
            return false;
        }
        // O token diz de quem é a licença; o X-Cnpj é o titular da conta (pode ser de outra empresa)
        $unidade = $this->of_contas->unidade_do_token($token);
        if (!$unidade) {
            $this->erro(401, 'Token inválido.');
            return false;
        }
        if (!in_array(strlen($cnpj), array(11, 14), true)) {
            $this->erro(422, 'X-Cnpj inválido: informe o CNPJ (14 dígitos) ou o CPF (11 dígitos) do titular da conta.');
            return false;
        }
        $grupo = Open_finance_contas_model::grupo(Open_finance_contas_model::documento_da_unidade($unidade));
        $licenca = $grupo !== '' ? $this->of_contas->licenca($grupo) : array('limite' => 0);
        if ((int) $licenca['limite'] <= 0) {
            $this->erro(403, 'A unidade deste token não tem habilitação vigente do SAX - OpenFinance (com quantidade de contas no módulo OpenFinance).');
            return false;
        }
        $this->unidade = $unidade;
        $this->documento = $cnpj;
        $this->grupo = $grupo;
        // As chamadas à TecnoSpeed feitas nesta requisição ficam no log com a unidade e o titular
        $this->open_finance_log->contexto(array('unidade_id' => (int) $unidade->id, 'documento' => $cnpj));
        return true;
    }

    /** Contas cadastradas com o token (unidade) cujo titular é o X-Cnpj. */
    private function contas_do_titular()
    {
        $doc = $this->documento;
        $digitos = function ($v) { return preg_replace('/\D/', '', (string) $v); };
        return array_values(array_filter($this->of_contas->contas_para_api($this->unidade->id), function ($c) use ($doc, $digitos) {
            return $digitos($c->cnpj_pagador) === $doc;
        }));
    }

    /** Conta do titular com o mesmo banco, agência e número (sem zeros à esquerda; o dígito não precisa vir). */
    private function localizar($banco, $agencia, $conta)
    {
        $base = function ($valor) {
            $partes = explode('-', (string) $valor);
            return ltrim(preg_replace('/\D/', '', $partes[0]), '0');
        };
        foreach ($this->contas_do_titular() as $c) {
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

    /** Proteção contra repetição (cada revogação é uma chamada à TecnoSpeed): responde 429 e devolve true se for cedo. */
    private function revogada_ha_pouco($conta)
    {
        $this->load->library('open_finance_log');
        if (!$this->open_finance_log->tabela()) {
            return false;
        }
        $ultima = $this->db->select('criado_em')->where(array('conta_id' => (int) $conta->id, 'acao' => 'Conexão revogada'))
            ->order_by('id', 'DESC')->limit(1)->get(Open_finance_log::TABELA)->row();
        if ($ultima && strtotime($ultima->criado_em) > time() - self::MINUTOS_ENTRE_REVOGACOES * 60) {
            $this->erro(429, 'Esta conta foi revogada há menos de ' . self::MINUTOS_ENTRE_REVOGACOES . ' minutos: use o link devolvido naquela chamada (está em link_conector em contas).',
                array('conta' => $this->conta_json($conta)));
            return true;
        }
        return false;
    }

    /** Motivo da falha da conexão gravado pela rotina ('' se a conta não está com falha). */
    private function motivo_falha($c)
    {
        if ($c->situacao_banco !== Open_finance_xkey::FALHA_CONEXAO) {
            return '';
        }
        return trim(preg_replace('/^Falha na conexão:\s*/u', '', (string) $c->sinc_mensagem));
    }

    private function conta_json($c)
    {
        $falha = $c->situacao === 'A' && $c->situacao_banco === Open_finance_xkey::FALHA_CONEXAO;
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
            // Com a conexão em falha o link antigo não serve mais: cadastrar a conta de novo (POST conta) gera o novo
            'link_conector' => $c->situacao === 'A' && $c->situacao_banco !== 'LIBERADO' && !$falha ? (string) $c->link_conector : '',
            'falha_conexao' => $falha,
            'motivo_falha' => $falha ? $this->motivo_falha($c) : '',
            'acao_necessaria' => $falha ? 'Cadastre a conta de novo (POST api/open_finance/conta com os mesmos dados) para receber o link novo e peça ao titular para autorizar no banco esta mesma conta.' : '',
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

    /** Limite de chamadas por IP, em arquivo temporário ((como o maestriaerp_app). Sem o arquivo, a chamada segue. */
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
        $this->registrar_log($dados, $status);
    }

    /**
     * Log de cada resposta (Extrato bancário > aba Logs do MaestriaTech): o que o sistema enviou (sem o token: só os 4 últimos
     * caracteres) e o que voltou (o extrato entra só pela quantidade de lançamentos).
     */
    private function registrar_log($dados, $status)
    {
        $token = trim((string) ($this->input->get_request_header('X-Token', true) ?: ''));
        if ($token === '' && stripos((string) $this->input->get_request_header('Authorization', true), 'Bearer ') === 0) {
            $token = trim(substr((string) $this->input->get_request_header('Authorization', true), 7));
        }
        $enviado = array('x_cnpj' => (string) $this->input->get_request_header('X-Cnpj', true), 'x_token' => $token !== '' ? '...' . substr($token, -4) : '');
        foreach (array('banco', 'agencia', 'agencia_digito', 'conta', 'conta_digito', 'apelido', 'titular_nome', 'inicio', 'fim', 'cnpj') as $c) {
            if ($this->campo($c) !== '') {
                $enviado[$c] = $this->campo($c);
            }
        }
        $resposta = $dados;
        if (isset($resposta['extrato']) && is_array($resposta['extrato'])) {
            $resposta['extrato'] = count($resposta['extrato']) . ' lançamento(s)';
        }
        $conta_id = isset($dados['conta']['id']) ? (int) $dados['conta']['id'] : null;
        $mensagem = isset($dados['mensagem']) ? (string) $dados['mensagem'] : '';
        if ($mensagem === '' && isset($dados['situacao'])) {
            $mensagem = 'Situação: ' . $dados['situacao'];
        }
        if ($mensagem === '' && isset($dados['contas'])) {
            $mensagem = count($dados['contas']) . ' conta(s) do titular';
        }
        $this->open_finance_log->registrar(array(
            'acao' => $this->input->method(true) . ' ' . $this->uri->uri_string(),
            'sucesso' => $status < 400,
            'http_status' => $status,
            'unidade_id' => $this->unidade ? (int) $this->unidade->id : null,
            'conta_id' => $conta_id,
            'documento' => $this->documento !== '' ? $this->documento : $this->digitos($this->input->get_request_header('X-Cnpj', true)),
            'mensagem' => $mensagem,
            'detalhe' => array('enviado' => $enviado, 'resposta' => $resposta, 'user_agent' => (string) $this->input->user_agent()),
            'duracao_ms' => (int) round((microtime(true) - $this->comeco) * 1000),
        ));
    }
}
