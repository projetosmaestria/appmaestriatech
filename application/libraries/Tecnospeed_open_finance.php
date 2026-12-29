<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Open Finance na TecnoSpeed (API de Pagamentos, docs.pagamentobancario.com.br): consulta da tela Open Finance (só leitura)
 * e requisitar(), as chamadas da configuração das contas e da rotina automática do extrato (Open_finance_xkey, chamado 52445).
 *
 * Autenticação no modelo legado, a mesma da API do SAX Web (services/financeiro/open_finance_service.js): headers
 * cnpjsh e tokensh da software house e SEMPRE payercpfcnpj (rotas de um pagador). As rotas da software house inteira
 * (sem payercpfcnpj, ex.: GET /payer/list) param de funcionar no legado assim que um pagador migra para o Access Token,
 * por isso a consulta parte dos CNPJs das unidades com habilitação e não da lista de pagadores.
 * Credenciais em application/config/tecnospeed.php. Elas saem só do servidor (nunca vão para o navegador nem para o log).
 *
 * Para cada CNPJ, com payercpfcnpj = CNPJ (as três chamadas saem juntas, até CHAMADAS_SIMULTANEAS ao mesmo tempo):
 * - GET /payer: nome e situação (active). CNPJ que não é pagador: 401 "CNPJ do pagador informado é inválido";
 *   pagador inativo: 401 "Pagador encontra-se inativo" (ou active = false).
 * - GET /account: contas do pagador.
 * - GET /statement/billing/openfinance: situação de cada conta. O GET /account não documenta a situação; o relatório
 *   de bilhetagem do mês (só deste pagador) traz active_statement_openfinance por accountHash (extrato Open Finance
 *   ativo na conta, o mesmo critério da cobrança da TecnoSpeed). Conta que não aparece ativa conta como inativa.
 * O extrato ligado não quer dizer conta conectada (pendente de autorização e revogada também vêm ligadas): com
 * $com_conexao, um GET /account/{hash} por conta ligada traz a conexão com o banco (statusOpenfinance), e só ATIVO conta.
 */
class Tecnospeed_open_finance {

    const CHAMADAS_SIMULTANEAS = 4;
    const TEMPO_LIMITE_SEG = 30;
    const TENTATIVAS = 3;
    const ESPERA_LIMITE_SEG = 61;

    private $url;
    private $cnpjsh;
    private $tokensh;

    public function __construct()
    {
        $CI =& get_instance();
        $CI->load->config('tecnospeed');
        $this->url = rtrim(trim((string) $CI->config->item('tecnospeed_url')), '/');
        $this->cnpjsh = preg_replace('/\D/', '', (string) $CI->config->item('tecnospeed_cnpjsh'));
        $this->tokensh = trim((string) $CI->config->item('tecnospeed_tokensh'));
    }

    public function configurado()
    {
        return $this->url !== '' && $this->cnpjsh !== '' && $this->tokensh !== '';
    }

    /**
     * Consulta cada CNPJ (só dígitos) como pagador. Lança RuntimeException (mensagem para o usuário) quando a falha é
     * da software house (credencial, conta sem permissão): aí nenhum CNPJ pode ser consultado. Falha de um CNPJ não
     * derruba os demais: ele volta com situacao 'erro' e o motivo.
     *
     * Retorna array('d<documento>' => array(documento, situacao (ativo | inativo | nao_cadastrado | erro), nome,
     * contas => [array(hash, banco, agencia, conta, ligada, ativa, estado)], contas_total, contas_ativas, erro, detalhe)).
     * Só o pagador ativo traz contas. ligada = extrato ligado na TecnoSpeed; ativa = o mesmo, e com $com_conexao também
     * conectada ao banco.
     */
    public function consultar($documentos, $com_conexao = false)
    {
        if (!$this->configurado()) {
            throw new RuntimeException('A integração com a TecnoSpeed não está configurada neste servidor (TECNOSPEED_CNPJSH e TECNOSPEED_TOKENSH; veja application/config/tecnospeed.php).');
        }
        if (!function_exists('curl_multi_init')) {
            throw new RuntimeException('A extensão cURL do PHP não está disponível neste servidor.');
        }

        $documentos = array_values(array_unique(array_filter(array_map(function ($d) {
            return preg_replace('/\D/', '', (string) $d);
        }, (array) $documentos), 'strlen')));
        $resultado = array();
        if (!$documentos) {
            return $resultado;
        }

        $chamadas = array();
        foreach ($documentos as $d) {
            $chamadas[] = array('rota' => '/payer?cpfCnpj=' . $d, 'pagador' => $d);
            $chamadas[] = array('rota' => '/account', 'pagador' => $d);
            $chamadas[] = array('rota' => '/statement/billing/openfinance', 'pagador' => $d);
        }
        $respostas = $this->executar($chamadas);

        foreach ($documentos as $i => $d) {
            $resultado['d' . $d] = $this->montar_pagador($d, $respostas[3 * $i], $respostas[3 * $i + 1], $respostas[3 * $i + 2]);
        }
        return $com_conexao ? $this->conferir_conexoes($resultado) : $resultado;
    }

    /**
     * Confere no banco cada conta com o extrato ligado: só a conectada (ATIVO) segue ativa. Hash que a TecnoSpeed não
     * encontra (404) não conta. Outra falha põe o CNPJ em erro: sem a situação, o total sairia errado.
     */
    private function conferir_conexoes($pagadores)
    {
        $chamadas = array();
        $origem = array();
        foreach ($pagadores as $chave => $p) {
            foreach ($p['contas'] as $k => $c) {
                if ($c['ligada']) {
                    $chamadas[] = array('rota' => '/account/' . rawurlencode($c['hash']), 'pagador' => $p['documento']);
                    $origem[] = array($chave, $k);
                }
            }
        }
        foreach ($this->executar($chamadas) as $i => $r) {
            list($chave, $k) = $origem[$i];
            if ($r['erro'] !== '' && $r['status'] !== 404) {
                $this->falha_da_software_house($r);
                $pagadores[$chave]['situacao'] = 'erro';
                $pagadores[$chave]['erro'] = 'Conexão das contas: ' . $r['erro'];
                continue;
            }
            $estado = $r['erro'] === '' ? self::estado_da_conta($r['json']) : 'nao_encontrada';
            $pagadores[$chave]['contas'][$k]['estado'] = $estado;
            $pagadores[$chave]['contas'][$k]['ativa'] = $estado === 'ativa';
        }
        foreach ($pagadores as $chave => $p) {
            $pagadores[$chave]['contas'] = self::marcar_repetidas($p['contas']);
            $pagadores[$chave]['contas_ativas'] = count(array_filter($p['contas'], function ($c) { return $c['ativa']; }));
        }
        return $pagadores;
    }

    // Resposta do GET /account/{hash}: ativa, pendente, validacao, revogada, falha ou desligada (extrato desligado)
    private static function estado_da_conta($json)
    {
        $acc = is_array($json) && isset($json['accounts']) ? $json['accounts'] : $json;
        if (isset($acc[0]) && is_array($acc[0])) {
            $acc = $acc[0];
        }
        if (!is_array($acc)) {
            return 'pendente';
        }
        if (isset($acc['statementActived']) && $acc['statementActived'] === false) {
            return 'desligada';
        }
        $status = '';
        foreach (array('statusOpenfinance', 'statusOpenFinance') as $campo) {
            if ($status === '' && isset($acc[$campo])) {
                $status = strtoupper(trim((string) $acc[$campo]));
            }
        }
        if ($status === '') {
            // Sem a situação, vale o identificador da conexão (mesma regra de Open_finance_xkey::conexao_ativa)
            return !empty($acc['openfinanceId']) || !empty($acc['openFinanceId']) ? 'ativa' : 'pendente';
        }
        $estados = array('ATIVO' => 'ativa', 'REVOGADO' => 'revogada', 'INATIVO' => 'revogada', 'FALHA' => 'falha', 'PENDENTE_VALIDACAO' => 'validacao');
        return isset($estados[$status]) ? $estados[$status] : 'pendente';
    }

    private function montar_pagador($documento, $r_pagador, $r_contas, $r_bilhetagem)
    {
        $p = array('documento' => $documento, 'situacao' => 'erro', 'nome' => '', 'contas' => array(),
            'contas_total' => 0, 'contas_ativas' => 0, 'erro' => '', 'detalhe' => '');

        // Pagador
        if ($r_pagador['erro'] !== '') {
            $this->falha_da_software_house($r_pagador);
            $motivo = $r_pagador['motivo'];
            if (preg_match('/inativo/iu', $motivo)) {
                $p['situacao'] = 'inativo';
                $p['detalhe'] = $motivo;
            } elseif ($r_pagador['status'] === 404 || preg_match('/pagador informado .*inv[aá]lido|n[aã]o (encontrad|cadastrad)/iu', $motivo)) {
                $p['situacao'] = 'nao_cadastrado';
                $p['detalhe'] = $motivo;
            } elseif (preg_match('/sem autoriza[cç][aã]o para utilizar a api/iu', $motivo)) {
                // Pagador sem produto com contrato e licenciamento ativos (tabela de erros do modelo legado).
                $p['situacao'] = 'inativo';
                $p['detalhe'] = 'Pagador sem contrato ou licenciamento ativo na TecnoSpeed (' . $motivo . ').';
            } else {
                $p['erro'] = 'Pagador: ' . $r_pagador['erro'];
            }
            return $p;
        }
        if (!is_array($r_pagador['json'])) {
            $p['erro'] = 'Resposta inesperada da TecnoSpeed nos dados do pagador.';
            return $p;
        }
        $p['nome'] = isset($r_pagador['json']['name']) ? trim((string) $r_pagador['json']['name']) : '';
        if (!$this->verdadeiro(isset($r_pagador['json']['active']) ? $r_pagador['json']['active'] : null)) {
            $p['situacao'] = 'inativo';
            $p['detalhe'] = 'Pagador desativado na TecnoSpeed.';
            return $p;
        }

        // Situação das contas (bilhetagem). 404 = pagador fora do relatório (nenhuma conta com extrato Open Finance).
        $situacao = array();
        if ($r_bilhetagem['erro'] !== '' && $r_bilhetagem['status'] !== 404) {
            $this->falha_da_software_house($r_bilhetagem);
            $p['erro'] = 'Situação das contas: ' . $r_bilhetagem['erro'];
            return $p;
        }
        if ($r_bilhetagem['erro'] === '') {
            if (!is_array($r_bilhetagem['json'])) {
                $p['erro'] = 'Resposta inesperada da TecnoSpeed na situação das contas.';
                return $p;
            }
            $situacao = $this->situacao_das_contas($r_bilhetagem['json']);
        }

        // Contas. 404 = pagador sem contas cadastradas.
        if ($r_contas['erro'] !== '' && $r_contas['status'] !== 404) {
            $this->falha_da_software_house($r_contas);
            $p['erro'] = 'Contas: ' . $r_contas['erro'];
            return $p;
        }
        $contas = array();
        if ($r_contas['erro'] === '') {
            if (!is_array($r_contas['json']) || !isset($r_contas['json']['accounts']) || !is_array($r_contas['json']['accounts'])) {
                $p['erro'] = 'Resposta inesperada da TecnoSpeed nas contas do pagador.';
                return $p;
            }
            $contas = $r_contas['json']['accounts'];
        }
        foreach ($contas as $c) {
            if (!is_array($c)) {
                continue;
            }
            $hash = isset($c['accountHash']) ? trim((string) $c['accountHash']) : '';
            $ativa = $hash !== '' && isset($situacao[$hash]) && $situacao[$hash] === true;
            $p['contas'][] = array(
                'hash' => $hash,
                'banco' => isset($c['bankCode']) ? trim((string) $c['bankCode']) : '',
                'agencia' => $this->com_digito($c, 'agency', 'agencyDigit'),
                'conta' => $this->com_digito($c, 'accountNumber', 'accountNumberDigit'),
                'ligada' => $ativa,
                'ativa' => $ativa,
                'estado' => $ativa ? 'ativa' : 'desligada',
            );
            $p['contas_total']++;
            if ($ativa) {
                $p['contas_ativas']++;
            }
        }
        $p['contas'] = self::marcar_repetidas($p['contas']);
        $p['situacao'] = 'ativo';
        return $p;
    }

    /**
     * Cadastros da mesma conta bancária (cada POST /account gera outro accountHash): 'grupo' = número igual para a mesma
     * conta, 'repetida' = há mais de um cadastro ATIVO dela (cada um conta como uma conta em uso) e 'duplicada' = há mais
     * de um com o extrato ligado, mesmo sem conexão (dá para desligar os que sobram).
     * Mesma conta: mesmo banco e número, dígito igual quando os dois têm, e a agência compara pelo começo (a TecnoSpeed
     * pode devolver a agência com o dígito colado).
     */
    public static function marcar_repetidas($contas)
    {
        $partes = function ($v) {
            $p = explode('-', (string) $v, 2);
            return array(ltrim(preg_replace('/\D/', '', $p[0]), '0'), isset($p[1]) ? strtoupper(trim($p[1])) : '');
        };
        $grupos = array();
        foreach ($contas as $i => $c) {
            $banco = ltrim(preg_replace('/\D/', '', (string) $c['banco']), '0');
            list($agencia) = $partes($c['agencia']);
            list($numero, $digito) = $partes($c['conta']);
            $achado = null;
            if ($numero !== '' && $agencia !== '') {
                foreach ($grupos as $g => $d) {
                    if ($d['banco'] === $banco && $d['numero'] === $numero && ($digito === '' || $d['digito'] === '' || $d['digito'] === $digito)
                        && (strpos($d['agencia'], $agencia) === 0 || strpos($agencia, $d['agencia']) === 0)) {
                        $achado = $g;
                        break;
                    }
                }
            }
            if ($achado === null) {
                $achado = count($grupos);
                $grupos[$achado] = array('banco' => $banco, 'agencia' => $agencia === '' ? '?' : $agencia, 'numero' => $numero === '' ? '?' : $numero, 'digito' => $digito, 'ativas' => 0, 'ligadas' => 0);
            } elseif ($grupos[$achado]['digito'] === '') {
                $grupos[$achado]['digito'] = $digito;
            }
            $contas[$i]['grupo'] = $achado;
            $grupos[$achado]['ativas'] += $c['ativa'] ? 1 : 0;
            $grupos[$achado]['ligadas'] += $c['ligada'] ? 1 : 0;
        }
        foreach ($contas as $i => $c) {
            $contas[$i]['repetida'] = $c['ativa'] && $grupos[$c['grupo']]['ativas'] > 1;
            $contas[$i]['duplicada'] = $c['ligada'] && $grupos[$c['grupo']]['ligadas'] > 1;
        }
        return $contas;
    }

    /** Contas bancárias pendentes (autorização, validação ou falha) sem nenhum cadastro ativo: ocupam vaga no limite. */
    public static function contar_pendentes($contas)
    {
        $grupos = array();
        foreach ($contas as $c) {
            if ($c['ativa']) {
                $grupos[$c['grupo']] = false;
            } elseif (in_array($c['estado'], array('pendente', 'validacao', 'falha'), true) && !isset($grupos[$c['grupo']])) {
                $grupos[$c['grupo']] = true;
            }
        }
        return count(array_filter($grupos));
    }

    /** Quantos cadastros ativos sobram (o que passa de um por conta bancária). */
    public static function contar_repetidas($contas)
    {
        $repetidas = 0;
        $vistos = array();
        foreach ($contas as $c) {
            if (!empty($c['repetida'])) {
                $repetidas += isset($vistos[$c['grupo']]) ? 1 : 0;
                $vistos[$c['grupo']] = true;
            }
        }
        return $repetidas;
    }

    /**
     * Uma chamada à TecnoSpeed (configuração e rotina automática do Open Finance do MaestriaTech).
     * $corpo: array (vai em JSON) ou null. "Limite de chamadas por minuto" ou HTTP 429 numa consulta: espera ESPERA_LIMITE_SEG e repete (até 3 vezes).
     * Devolve array(status, json, texto, erro, motivo); erro vazio = sucesso (2xx). motivo = mensagem da recusa.
     */
    public function requisitar($metodo, $rota, $pagador, $corpo = null)
    {
        if (!$this->configurado()) {
            return array('status' => 0, 'json' => null, 'texto' => '', 'motivo' => '', 'erro' => 'A integração com a TecnoSpeed não está configurada neste servidor (application/config/tecnospeed.php).');
        }
        $comeco = microtime(true);
        for ($tentativa = 1; ; $tentativa++) {
            $ch = curl_init($this->url . $rota);
            $opcoes = array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_CUSTOMREQUEST => $metodo,
                CURLOPT_HTTPHEADER => $this->cabecalhos((string) $pagador),
            );
            if ($corpo !== null && $metodo !== 'GET') {
                $opcoes[CURLOPT_POSTFIELDS] = json_encode($corpo);
            }
            curl_setopt_array($ch, $opcoes);
            $texto = (string) curl_exec($ch);
            $erro_curl = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($erro_curl !== 0) {
                $r = array('status' => 0, 'json' => null, 'texto' => '', 'motivo' => '',
                    'erro' => $erro_curl === CURLE_OPERATION_TIMEOUTED ? 'A TecnoSpeed não respondeu a tempo.' : 'Sem conexão com a TecnoSpeed (' . curl_strerror($erro_curl) . ').');
                $this->registrar_log($metodo, $rota, $pagador, $corpo, $r, $comeco);
                return $r;
            }
            $json = json_decode($texto, true);
            if ($status >= 200 && $status < 300) {
                $r = array('status' => $status, 'json' => $json, 'texto' => $texto, 'erro' => '', 'motivo' => '');
                $this->registrar_log($metodo, $rota, $pagador, $corpo, $r, $comeco);
                return $r;
            }
            $motivo = $this->motivo_da_recusa($json, $texto);
            $excesso = self::limite_por_minuto($motivo) || ($status === 429 && $metodo === 'GET' && !self::limite_protocolo($motivo));
            if ($excesso && $tentativa < 3) {
                sleep(self::ESPERA_LIMITE_SEG);
                continue;
            }
            // Sem as credenciais (que vão só nos cabeçalhos); o hash da conta é encurtado.
            log_message('error', 'TecnoSpeed Open Finance: HTTP ' . $status . ' em ' . $metodo . ' '
                . preg_replace('/accountHash=([^&]{6})[^&]*/', 'accountHash=$1...', $rota) . ' (pagador ' . $pagador . '): ' . substr($texto, 0, 500));
            $r = array('status' => $status, 'json' => $json, 'texto' => $texto, 'motivo' => $motivo, 'erro' => $motivo . ' (HTTP ' . $status . ').');
            $this->registrar_log($metodo, $rota, $pagador, $corpo, $r, $comeco);
            return $r;
        }
    }

    /**
     * Log da chamada (Open_finance_log). Fica de fora só a consulta (GET) que deu certo na rotina automática, que se
     * repete a cada 30 minutos: a rotina grava a situação da conta quando ela muda. As credenciais vão só nos
     * cabeçalhos e não entram; o corpo enviado e a resposta (cortada) entram.
     */
    private function registrar_log($metodo, $rota, $pagador, $corpo, $r, $comeco)
    {
        $CI =& get_instance();
        $CI->load->library('open_finance_log');
        $log = $CI->open_finance_log;
        $sucesso = $r['erro'] === '';
        if ($sucesso && $metodo === 'GET' && $log->origem() === 'ROTINA') {
            return;
        }
        $resposta = $r['json'] !== null ? $r['json'] : mb_strcut((string) $r['texto'], 0, 4000, 'UTF-8');
        $log->registrar(array(
            'origem' => 'TECNOSPEED',
            'acao' => $metodo . ' ' . preg_replace('#(/account/|accountHash=)([^/&?]{6})[^/&?]*#', '$1$2...', strtok($rota, '?')),
            'sucesso' => $sucesso,
            'http_status' => $r['status'],
            'documento' => $pagador !== '' ? $pagador : null,
            'mensagem' => $sucesso ? 'OK' : $r['erro'],
            'detalhe' => array('quem_chamou' => $log->origem(), 'rota' => $rota, 'enviado' => $corpo, 'resposta' => $resposta),
            'duracao_ms' => (int) round((microtime(true) - $comeco) * 1000),
        ));
    }

    // Limites da TecnoSpeed (internalCode 4005): 3 chamadas por minuto e um protocolo de extrato a cada 6 horas por conta
    public static function limite_por_minuto($motivo)
    {
        return (bool) preg_match('/chamadas\s+por\s+minuto|requisi[cç][oõ]es\s+por\s+minuto|por\s+minuto\s+atingido/iu', (string) $motivo);
    }

    public static function limite_protocolo($motivo)
    {
        return (bool) preg_match('/aguardar\s+6\s*horas|6\s*horas\s+entre/iu', (string) $motivo);
    }

    // Recusa que vale para a software house inteira (nenhum CNPJ pode ser consultado): interrompe a consulta.
    private function falha_da_software_house($resposta)
    {
        if (preg_match('/CNPJ ou TOKEN incorretos|Conta sem permiss[aã]o/iu', $resposta['motivo'])
            || ($resposta['status'] === 403 && !is_array($resposta['json']))) {
            throw new RuntimeException('A TecnoSpeed recusou a credencial da software house: ' . $resposta['erro']);
        }
    }

    // accountHash => true (extrato Open Finance ativo) / false, de todos os pagadores do relatório.
    private function situacao_das_contas($relatorio)
    {
        if (!is_array($relatorio)) {
            throw new RuntimeException('A TecnoSpeed respondeu a situação das contas num formato inesperado.');
        }
        $situacao = array();
        foreach ($relatorio as $sh) {
            if (!is_array($sh) || !isset($sh['payers']) || !is_array($sh['payers'])) {
                continue;
            }
            foreach ($sh['payers'] as $p) {
                if (!is_array($p) || !isset($p['accounts']) || !is_array($p['accounts'])) {
                    continue;
                }
                foreach ($p['accounts'] as $c) {
                    $hash = is_array($c) && isset($c['account_hash']) ? trim((string) $c['account_hash']) : '';
                    if ($hash !== '') {
                        $situacao[$hash] = $this->verdadeiro(isset($c['active_statement_openfinance']) ? $c['active_statement_openfinance'] : null);
                    }
                }
            }
        }
        return $situacao;
    }

    private function verdadeiro($valor)
    {
        return $valor === true || $valor === 1 || $valor === '1' || (is_string($valor) && strtolower($valor) === 'true');
    }

    private function com_digito($c, $campo, $campo_digito)
    {
        $numero = isset($c[$campo]) ? trim((string) $c[$campo]) : '';
        $digito = isset($c[$campo_digito]) ? trim((string) $c[$campo_digito]) : '';
        return $digito !== '' ? $numero . '-' . $digito : $numero;
    }

    /**
     * GET em cada chamada (array(rota, pagador)), até CHAMADAS_SIMULTANEAS ao mesmo tempo. Indisponibilidade
     * (sem conexão, 429, 502, 503, 504) é repetida até TENTATIVAS vezes, com espera crescente.
     * Devolve, na mesma ordem, array(status, json, erro); erro vazio = sucesso.
     */
    private function executar($chamadas)
    {
        $respostas = array();
        $pendentes = array_keys($chamadas);
        for ($tentativa = 1; $pendentes && $tentativa <= self::TENTATIVAS; $tentativa++) {
            if ($tentativa > 1) {
                sleep(2 * ($tentativa - 1));
            }
            $rodada = $this->executar_rodada($chamadas, $pendentes);
            $pendentes = array();
            foreach ($rodada as $i => $r) {
                $respostas[$i] = $r;
                if ($r['repetir'] && $tentativa < self::TENTATIVAS) {
                    $pendentes[] = $i;
                }
            }
        }
        ksort($respostas);
        return $respostas;
    }

    private function executar_rodada($chamadas, $indices)
    {
        $respostas = array();
        $multi = curl_multi_init();
        $ativos = array();
        while ($indices || $ativos) {
            while ($indices && count($ativos) < self::CHAMADAS_SIMULTANEAS) {
                $i = array_shift($indices);
                $ch = curl_init($this->url . $chamadas[$i]['rota']);
                curl_setopt_array($ch, array(
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => self::TEMPO_LIMITE_SEG,
                    CURLOPT_HTTPHEADER => $this->cabecalhos($chamadas[$i]['pagador']),
                ));
                curl_multi_add_handle($multi, $ch);
                // PHP 8: CurlHandle é objeto (não converte para int); por isso a busca por identidade lá embaixo.
                $ativos[] = array('i' => $i, 'ch' => $ch);
            }
            do {
                $estado = curl_multi_exec($multi, $rodando);
            } while ($estado === CURLM_CALL_MULTI_PERFORM);
            if ($rodando && curl_multi_select($multi, 1.0) === -1) {
                usleep(100000);
            }
            while ($info = curl_multi_info_read($multi)) {
                $ch = $info['handle'];
                foreach ($ativos as $k => $item) {
                    if ($item['ch'] === $ch) {
                        $respostas[$item['i']] = $this->ler_resposta($ch, $info['result'], $chamadas[$item['i']]['rota']);
                        unset($ativos[$k]);
                        break;
                    }
                }
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
            }
        }
        curl_multi_close($multi);
        return $respostas;
    }

    private function cabecalhos($pagador)
    {
        $cabecalhos = array(
            'cnpjsh: ' . $this->cnpjsh,
            'tokensh: ' . $this->tokensh,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: MaestriaTech/1.0',
        );
        if ($pagador !== '') {
            $cabecalhos[] = 'payercpfcnpj: ' . $pagador;
        }
        return $cabecalhos;
    }

    private function ler_resposta($ch, $resultado_curl, $rota)
    {
        if ($resultado_curl !== CURLE_OK) {
            return array('status' => 0, 'json' => null, 'repetir' => true, 'motivo' => '',
                'erro' => $resultado_curl === CURLE_OPERATION_TIMEOUTED ? 'a TecnoSpeed não respondeu a tempo.' : 'sem conexão com a TecnoSpeed (' . curl_strerror($resultado_curl) . ').');
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $texto = (string) curl_multi_getcontent($ch);
        $json = json_decode($texto, true);
        if ($status >= 200 && $status < 300) {
            if ($json === null && trim($texto) !== '') {
                return array('status' => $status, 'json' => null, 'repetir' => false, 'erro' => 'resposta da TecnoSpeed não é JSON.', 'motivo' => '');
            }
            return array('status' => $status, 'json' => $json, 'repetir' => false, 'erro' => '', 'motivo' => '');
        }

        $motivo = $this->motivo_da_recusa($json, $texto);
        // Sem as credenciais (que vão só nos cabeçalhos).
        log_message('error', 'TecnoSpeed Open Finance: HTTP ' . $status . ' em GET ' . $rota . ': ' . substr($texto, 0, 500));
        return array(
            'status' => $status,
            'json' => $json,
            'repetir' => in_array($status, array(429, 502, 503, 504), true),
            'erro' => $motivo . ' (HTTP ' . $status . ').',
            'motivo' => $motivo,
        );
    }

    /**
     * Motivo da recusa para mostrar na tela. A TecnoSpeed responde {message, errors[].message}; outras camadas
     * (firewall, balanceador) respondem com outros campos ou uma página HTML, que também precisam aparecer.
     */
    private function motivo_da_recusa($json, $texto)
    {
        $partes = array();
        $acrescentar = function ($valor) use (&$partes) {
            if (is_string($valor)) {
                $valor = trim($valor);
                if ($valor !== '' && !in_array($valor, $partes, true)) {
                    $partes[] = $valor;
                }
            }
        };
        if (is_array($json)) {
            foreach (array('message', 'error', 'detail', 'msg', 'title') as $campo) {
                if (isset($json[$campo])) {
                    $acrescentar(is_array($json[$campo]) && isset($json[$campo]['message']) ? $json[$campo]['message'] : $json[$campo]);
                }
            }
            if (isset($json['errors']) && is_array($json['errors'])) {
                foreach ($json['errors'] as $e) {
                    $acrescentar(is_array($e) && isset($e['message']) ? $e['message'] : $e);
                }
            }
        } elseif (trim($texto) !== '') {
            // Página HTML (ex.: bloqueio de firewall): título e o começo do texto.
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $texto, $m)) {
                $acrescentar(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
            }
            $limpo = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('/<(script|style|title)[^>]*>.*?<\/\1>/is', ' ', $texto)), ENT_QUOTES, 'UTF-8')));
            $acrescentar(mb_substr($limpo, 0, 200, 'UTF-8'));
        }
        if (!$partes) {
            return 'a TecnoSpeed recusou sem informar o motivo';
        }
        return mb_substr(implode(' - ', $partes), 0, 400, 'UTF-8');
    }
}
