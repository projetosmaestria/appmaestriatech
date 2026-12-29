<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Open Finance no MaestriaTech (chamado 52445): o cliente vê o extrato bancário sem o SAX Web ERP.
 *
 * - habilitar(): a equipe da Xkey cadastra a conta do cliente na TecnoSpeed (pagador + conta), dentro do limite da
 *   licença, e recebe o link do conector para o titular dar o consentimento no banco.
 * - rotina(): php index.php crons open_finance, a cada 30 minutos. É a ÚNICA que busca extrato e saldo (as telas só leem
 *   o que ela gravou), com as regras da TecnoSpeed (bloqueou a conta da Xkey em 23/11/2026 por excesso de chamadas):
 *     . conta aguardando o consentimento ou a liberação do banco: confere a cada 30 minutos (uma chamada) e, assim que
 *       liberar, já traz o extrato;
 *     . conta liberada: busca nos HORARIOS (04:00, 10:00 e 14:00) e de novo na execução seguinte ao pedido ao banco (releitura_pendente);
 *     . protocolo de extrato no máximo a cada 6 horas por conta (zera à meia-noite); recusa da TecnoSpeed põe a conta
 *       em pausa (pausa_ate) para não repetir a cada 30 minutos;
 *     . o saldo só é lido depois do nextUpdate da leitura anterior (o banco atualiza a cada 6 horas).
 * Mesmas regras de leitura da API do SAX Web (services/financeiro/open_finance_service.js).
 */
class Open_finance_xkey {

    const HORARIOS = array(4, 10, 14);
    const PAGINA = 50;
    // Páginas seguidas sem transação nova: a TecnoSpeed está repetindo a resposta (proteção; não há limite de páginas)
    const PAGINAS_REPETIDAS = 3;
    const ESPERA_REPETIR = 5;
    const ESPERA_PROTOCOLO = 21;
    // Segundos entre as páginas do extrato (no máximo 30 por minuto, somando as contas): a TecnoSpeed não documenta o limite
    // desta consulta e já bloqueou a conta por excesso de requisições (23/11/2026)
    const ESPERA_PAGINA = 2;
    const DIAS_PRIMEIRA = 90;
    const DIAS_FOLGA = 3;
    const HORAS_PROTOCOLO = 6;
    // Minutos depois do pedido ao banco (protocolo, assíncrono) em que o extrato é lido de novo: a leitura feita junto com o
    // pedido ainda traz os dados antigos (os Pix da noite só entravam no horário seguinte)
    const MINUTOS_RELEITURA = 20;
    const TRAVA_LIMITE = 'maestriatech_open_finance_contas';
    const TRAVA_ROTINA = 'maestriatech_open_finance_rotina';
    // situacao_banco da conta revogada pelo cliente na API (inativa, vaga liberada; ver revogar/reativar_revogada)
    const REVOGADA_CLIENTE = 'REVOGADA_CLIENTE';
    // A TecnoSpeed não concluiu a conexão (openFinanceErrorMessage): só revogar e dar o consentimento de novo resolve
    const FALHA_CONEXAO = 'FALHA_CONEXAO';
    // Depois de gerar o link, o motivo de falha pode ser da tentativa anterior: tempo para o titular concluir o vínculo
    // (60 minutos na tela do Santander) e validade do link sem uso (72 horas, a conta segue REVOGADO até ele ser aberto)
    const MINUTOS_VINCULO = 60;
    const HORAS_LINK = 72;
    // Conta recém-vinculada que ainda não recebeu lançamento: por quanto tempo a rotina insiste a cada execução
    const HORAS_PRIMEIRO_EXTRATO = 24;
    // account_hash da conta (inativa) cujo cadastro foi excluído da TecnoSpeed: EXCLUIDO + id. Reativar cadastra de novo
    const EXCLUIDO = 'excluida-';

    private $CI;

    // Hora (microtime) da última página pedida do extrato
    private $ultima_pagina = 0;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->model('open_finance_contas_model', 'of_contas');
        $this->CI->load->library('tecnospeed_open_finance');
        $this->CI->load->library('open_finance_log');
    }

    private function log()
    {
        return $this->CI->open_finance_log;
    }

    private function ts()
    {
        return $this->CI->tecnospeed_open_finance;
    }

    /* ---------------------------------------------------------------------
     * Limite
     * ------------------------------------------------------------------- */

    /**
     * Uso do grupo: array(limite, saxweb, aqui (contas ativas no MaestriaTech, autorizadas ou não), erp (contas na
     * TecnoSpeed pelo ERP, só com o SAX Web vigente), usadas, pendentes (das usadas, as que ainda não estão liberadas),
     * sem_acesso (a TecnoSpeed não reconhece um dos CNPJs como pagador), falha (consulta que não respondeu)).
     * A conta pendente de autorização, em validação no banco ou com falha ocupa vaga; a revogada e a desligada, não. Cada
     * conta bancária conta uma vez, mesmo com cadastros repetidos.
     * $erp: true conta as do ERP mesmo sem o SAX Web vigente. $ignorar: conta que está sendo ligada (hash, banco,
     * agencia, conta), que não conta contra ela mesma. $documentos: outros CNPJs do grupo para conferir.
     */
    public function uso($grupo, $erp = false, $ignorar = null, $documentos = array())
    {
        $licenca = $this->CI->of_contas->licenca($grupo);
        $uso = array('limite' => (int) $licenca['limite'], 'saxweb' => $licenca['saxweb'], 'aqui' => $this->CI->of_contas->ativas($grupo), 'erp' => 0,
            'pendentes' => $this->CI->of_contas->pendentes($grupo), 'sem_acesso' => false, 'falha' => '');
        if ($licenca['saxweb'] || $erp) {
            foreach ($licenca['unidades'] as $u) {
                $documentos[] = $u['documento'];
            }
            try {
                $daqui = $this->CI->of_contas->hashes();
                foreach ($this->ts()->consultar($documentos, true) as $p) {
                    if ($p['erro'] !== '') {
                        // CNPJ que a TecnoSpeed não reconhece como pagador: não há conta para contar
                        if (preg_match('/^Pagador: Acesso n[aã]o autorizado/iu', $p['erro'])) {
                            $uso['sem_acesso'] = true;
                        } else {
                            $uso['falha'] = $p['erro'];
                        }
                        continue;
                    }
                    foreach ($this->ocupadas_pelo_erp($p['contas'], $daqui, $ignorar) as $ativa) {
                        $uso['erp']++;
                        $uso['pendentes'] += $ativa ? 0 : 1;
                    }
                }
            } catch (RuntimeException $e) {
                $uso['falha'] = $e->getMessage();
            }
        }
        $uso['usadas'] = $uso['aqui'] + $uso['erp'];
        return $uso;
    }

    // Contas bancárias do pagador que ocupam vaga pelo ERP: array(grupo => liberada?). Fora: as do MaestriaTech e a $ignorar
    private function ocupadas_pelo_erp($contas, $daqui, $ignorar)
    {
        $ocupadas = array();
        $fora = array();
        foreach ($contas as $c) {
            if (!empty($daqui[$c['hash']])
                || ($ignorar && (($ignorar['hash'] !== '' && $c['hash'] === $ignorar['hash'])
                    || $this->mesma_conta_bancaria(array('bankCode' => $c['banco'], 'agency' => strtok($c['agencia'], '-'), 'accountNumber' => strtok($c['conta'], '-')),
                        $ignorar['banco'], $ignorar['agencia'], $ignorar['conta'])))) {
                $fora[$c['grupo']] = true;
            }
            if (!isset($daqui[$c['hash']]) && in_array($c['estado'], array('ativa', 'pendente', 'validacao', 'falha'), true)) {
                $ocupadas[$c['grupo']] = !empty($ocupadas[$c['grupo']]) || $c['estado'] === 'ativa';
            }
        }
        return array_diff_key($ocupadas, $fora);
    }

    // "3 já estão em uso (1 no MaestriaTech, 2 no MaestriaTech ERP; 2 aguardando autorização)" e o que fazer
    private function texto_sem_vaga($uso, $acao)
    {
        return 'Limite de contas atingido: a licença permite ' . $uso['limite'] . ' conta(s) e ' . $uso['usadas'] . ' já está(ão) em uso ('
            . $uso['aqui'] . ' no MaestriaTech' . ($uso['saxweb'] ? ', ' . $uso['erp'] . ' no MaestriaTech ERP' : '')
            . ($uso['pendentes'] ? '; ' . $uso['pendentes'] . ' ainda sem a autorização concluída no banco' : '') . '). '
            . ($uso['pendentes'] ? 'Aguarde a autorização das pendentes, revogue uma conta' : 'Revogue uma conta') . ' ' . $acao;
    }

    private function sem_resposta_do_erp($uso)
    {
        return new RuntimeException('Não foi possível contar as contas do MaestriaTech ERP deste cliente na TecnoSpeed (' . $uso['falha'] . '). Tente de novo.', 503);
    }

    /* ---------------------------------------------------------------------
     * Configuração (equipe da Xkey)
     * ------------------------------------------------------------------- */

    /**
     * Cadastra a conta na TecnoSpeed e grava como ativa. $d: unidade_id, cnpj_pagador (vazio = o da unidade), apelido,
     * banco, agencia, agencia_digito, conta, conta_digito; permitir_outra_raiz + titular_nome (API: titular de qualquer
     * CNPJ/CPF, a vaga conta na licença da unidade do token; o card da habilitação aceita só a mesma raiz). Lança RuntimeException com a mensagem para a tela e, no código,
     * o status HTTP para a API (422 campos, 403 sem licença, 409 sem vaga ou já cadastrada, 502/503 TecnoSpeed).
     */
    public function habilitar($d, $user_id)
    {
        $unidade = $this->CI->of_contas->unidade((int) $d['unidade_id']);
        if (!$unidade) {
            throw new RuntimeException('Escolha a unidade do cliente.', 422);
        }
        $doc_unidade = Open_finance_contas_model::documento_da_unidade($unidade);
        $pagador = Open_finance_contas_model::digitos($d['cnpj_pagador']) ?: $doc_unidade;
        $this->log()->contexto(array('unidade_id' => (int) $unidade->id, 'documento' => $pagador));
        // A licença (vagas) é sempre a do grupo da unidade, qualquer que seja o titular da conta
        $grupo = Open_finance_contas_model::grupo($doc_unidade);
        $outra_raiz = Open_finance_contas_model::grupo($pagador) !== $grupo;
        $titular_nome = isset($d['titular_nome']) ? trim((string) $d['titular_nome']) : '';
        if ($grupo === '' || Open_finance_contas_model::grupo($pagador) === '') {
            throw new RuntimeException('CNPJ ou CPF do titular da conta inválido.', 422);
        }
        if ($outra_raiz && empty($d['permitir_outra_raiz'])) {
            throw new RuntimeException('O CNPJ do titular da conta precisa ser da unidade ou de uma filial dela (mesma raiz de CNPJ).', 422);
        }
        // Titular de outra empresa (API com o token da unidade): a TecnoSpeed pede o nome dele no cadastro do pagador
        if ($outra_raiz && $titular_nome === '') {
            throw new RuntimeException('Informe titular_nome (razão social ou nome do titular da conta): o CNPJ/CPF dele não é da unidade nem de uma filial.', 422);
        }
        $banco = Open_finance_contas_model::digitos($d['banco']);
        $agencia = Open_finance_contas_model::digitos($d['agencia']);
        $conta = Open_finance_contas_model::digitos($d['conta']);
        $agencia_dv = strtoupper(preg_replace('/[^0-9xX]/', '', (string) $d['agencia_digito']));
        $conta_dv = strtoupper(preg_replace('/[^0-9xX]/', '', (string) $d['conta_digito']));
        $faltando = array();
        if (strlen($banco) !== 3) { $faltando[] = 'banco (código de 3 dígitos)'; }
        if ($agencia === '') { $faltando[] = 'agência'; }
        if ($conta === '') { $faltando[] = 'conta'; }
        if ($faltando) {
            throw new RuntimeException('Preencha: ' . implode(', ', $faltando) . '.', 422);
        }
        $agencia_tela = ltrim($agencia, '0') . ($agencia_dv !== '' ? '-' . $agencia_dv : '');
        $conta_tela = ltrim($conta, '0') . ($conta_dv !== '' ? '-' . $conta_dv : '');
        // A mesma conta nunca é cadastrada duas vezes na TecnoSpeed (cada POST /account gera outro accountHash e o banco
        // passa a recusar o consentimento repetido). Conferido de novo dentro da trava: duas chamadas seguidas do
        // mesmo cadastro esperam uma pela outra e a segunda encontra a conta que a primeira gravou.
        $this->conferir_repetida($pagador, $banco, $agencia, $conta, $d);
        if (!$this->CI->of_contas->travar(self::TRAVA_LIMITE)) {
            throw new RuntimeException('Outra conta está sendo habilitada agora. Tente de novo em instantes.', 409);
        }
        try {
            $repetida = $this->conferir_repetida($pagador, $banco, $agencia, $conta, $d);
            if ($repetida) {
                return $repetida;
            }
            $uso = $this->uso($grupo, false, array('hash' => '', 'banco' => $banco, 'agencia' => $agencia, 'conta' => $conta));
            if ($uso['limite'] <= 0) {
                throw new RuntimeException('Este cliente não tem licença vigente do Open Finance (produto SAX - OpenFinance, módulo OpenFinance).', 403);
            }
            if ($uso['falha'] !== '') {
                throw $this->sem_resposta_do_erp($uso);
            }
            if ($uso['usadas'] + 1 > $uso['limite']) {
                throw new RuntimeException($this->texto_sem_vaga($uso, 'ou aumente a quantidade do módulo OpenFinance na habilitação.'), 409);
            }

            // Pagador (titular). Já cadastrado: só garante o extrato ativo.
            $payer = array(
                'name' => $outra_raiz ? mb_substr($titular_nome, 0, 100, 'UTF-8') : trim((string) ($unidade->razao_social ?: $unidade->unidade)),
                'cpfCnpj' => $pagador,
                'neighborhood' => trim((string) ($unidade->bairro ?: $unidade->rua)),
                'addressNumber' => trim((string) $unidade->numero),
                'zipcode' => Open_finance_contas_model::digitos($unidade->cep),
                'state' => strtoupper(trim((string) $unidade->uf)),
                'city' => trim((string) $unidade->cidade),
                'statementActived' => true,
            );
            $r = $this->ts()->requisitar('POST', '/payer', '', $payer);
            if ($r['erro'] !== '') {
                $r2 = $this->ts()->requisitar('PUT', '/payer', $pagador, array('statementActived' => true));
                if ($r2['erro'] !== '') {
                    throw new RuntimeException('A TecnoSpeed recusou o cadastro do titular: ' . $r['erro'] . ' / ' . $r2['erro'], 502);
                }
            }

            // A conta já existe na TecnoSpeed para este titular (cadastro anterior, do ERP ou de uma chamada que caiu no
            // meio): aproveita o cadastro com a conexão ativa ou, sem ela, o que ainda espera o consentimento (com link),
            // em vez de criar outro hash (como o ERP, open_finance_vinculo.js).
            $achado = $this->procurar($pagador, $banco, $agencia, $conta, null, null);
            if ($achado) {
                $na_tecnospeed = $achado['conta'];
                $hash = trim((string) $na_tecnospeed['accountHash']);
                $aqui = $this->CI->of_contas->por_hash($hash);
                if ($aqui) {
                    return $this->ja_cadastrada($aqui, $d);
                }
                // Cadastro com o extrato desligado (ex.: pendente que a equipe desligou para liberar a vaga): liga de novo
                if (isset($na_tecnospeed['statementActived']) && $na_tecnospeed['statementActived'] === false) {
                    $r = $this->ts()->requisitar('PUT', '/account/' . rawurlencode($hash), $pagador, array('statementActived' => true));
                    if ($r['erro'] !== '') {
                        throw new RuntimeException('A TecnoSpeed não religou o extrato desta conta: ' . $r['erro'], 502);
                    }
                }
                $nova = $this->CI->of_contas->incluir(array(
                    'unidade_id' => (int) $unidade->id, 'grupo' => $grupo, 'cnpj_pagador' => $pagador,
                    'apelido' => trim((string) $d['apelido']) !== '' ? mb_substr(trim((string) $d['apelido']), 0, 100, 'UTF-8') : null,
                    'banco' => $banco, 'agencia' => $agencia_tela, 'conta' => $conta_tela, 'account_hash' => $hash,
                    'openfinance_id' => !empty($na_tecnospeed['openfinanceId']) ? (string) $na_tecnospeed['openfinanceId'] : null,
                    'link_conector' => !empty($na_tecnospeed['openfinanceLink']) ? (string) $na_tecnospeed['openfinanceLink'] : null,
                    'situacao' => 'A', 'situacao_banco' => $achado['ativo'] ? 'LIBERADO' : 'AGUARDANDO_CONSENTIMENTO',
                    'criada_por' => (int) $user_id ?: null,
                ));
                if ($nova) {
                    $this->CI->of_contas->marcar_hash_atual($nova->id, $hash);
                }
                $this->log()->registrar(array('acao' => 'Conta já existente na TecnoSpeed', 'conta_id' => $nova ? (int) $nova->id : null,
                    'mensagem' => 'Conta ' . $banco . ' ' . $agencia_tela . ' ' . $conta_tela . ' já estava na TecnoSpeed para este titular: aproveitado o accountHash existente, sem cadastrar outro.',
                    'detalhe' => array('conta_tecnospeed' => $na_tecnospeed)));
                $nova->ja_existia = false;
                return $nova;
            }

            $acc = $this->cadastrar_na_tecnospeed($pagador, $banco, $agencia, $agencia_dv, $conta, $conta_dv, $agencia_tela, $conta_tela);
            $hash = $acc['accountHash'];
            $aqui = $this->CI->of_contas->por_hash($hash);
            if ($aqui) {
                // A TecnoSpeed devolveu o hash de uma conta já cadastrada aqui (com a agência ou a conta em outro formato)
                return $this->ja_cadastrada($aqui, $d);
            }
            $nova = $this->CI->of_contas->incluir(array(
                'unidade_id' => (int) $unidade->id, 'grupo' => $grupo, 'cnpj_pagador' => $pagador,
                'apelido' => trim((string) $d['apelido']) !== '' ? mb_substr(trim((string) $d['apelido']), 0, 100, 'UTF-8') : null,
                'banco' => $banco, 'agencia' => $agencia_tela, 'conta' => $conta_tela, 'account_hash' => $hash,
                'openfinance_id' => !empty($acc['openfinanceId']) ? (string) $acc['openfinanceId'] : null,
                'link_conector' => !empty($acc['openfinanceLink']) ? (string) $acc['openfinanceLink'] : null,
                'situacao' => 'A', 'situacao_banco' => 'AGUARDANDO_CONSENTIMENTO', 'criada_por' => (int) $user_id ?: null,
            ));
            $sem_link = !empty($acc['openfinanceLinkUnavailableReason']) ? (string) $acc['openfinanceLinkUnavailableReason'] : '';
            $this->log()->registrar(array(
                'acao' => 'Conta cadastrada',
                'conta_id' => $nova ? (int) $nova->id : null,
                'mensagem' => 'Conta ' . $banco . ' ' . $agencia_tela . ' ' . $conta_tela . ' cadastrada na TecnoSpeed: '
                    . (!empty($acc['openfinanceLink']) ? 'link do conector gerado; falta o titular dar o consentimento no banco.' : 'a TecnoSpeed não devolveu o link do conector' . ($sem_link !== '' ? ' (' . $sem_link . ')' : '') . '.'),
                'detalhe' => array('conta_tecnospeed' => $acc),
            ));
            $this->CI->of_contas->marcar_hash_atual($nova->id, $hash);
            $nova->ja_existia = false;
            return $nova;
        } finally {
            $this->CI->of_contas->destravar(self::TRAVA_LIMITE);
        }
    }

    // POST /account: cria o cadastro da conta e guarda o hash. Devolve os dados da TecnoSpeed (com accountHash)
    private function cadastrar_na_tecnospeed($pagador, $banco, $agencia, $agencia_dv, $conta, $conta_dv, $agencia_tela, $conta_tela)
    {
        $dados_conta = array('bankCode' => $banco, 'agency' => $agencia, 'accountNumber' => $conta,
            'convenioNumber' => '22', 'remessaSequential' => 0, 'statementActived' => true);
        if ($agencia_dv !== '') {
            $dados_conta['agencyDigit'] = $agencia_dv;
        }
        if ($conta_dv !== '') {
            $dados_conta['accountNumberDigit'] = $conta_dv;
            $dados_conta['accountDac'] = $conta_dv;
        }
        $r = $this->ts()->requisitar('POST', '/account', $pagador, array($dados_conta));
        if ($r['erro'] !== '') {
            throw new RuntimeException('A TecnoSpeed recusou o cadastro da conta: ' . $r['erro'], 502);
        }
        $j = $r['json'];
        $acc = is_array($j) && isset($j['accounts'][0]) && is_array($j['accounts'][0]) ? $j['accounts'][0] : (is_array($j) ? $j : array());
        $acc['accountHash'] = isset($acc['accountHash']) ? trim((string) $acc['accountHash']) : '';
        if ($acc['accountHash'] === '') {
            throw new RuntimeException('A TecnoSpeed cadastrou a conta mas não devolveu o accountHash. Confira no painel da TecnoSpeed.', 502);
        }
        $this->CI->of_contas->guardar_hash(array('account_hash' => $acc['accountHash'], 'cnpj_pagador' => $pagador, 'banco' => $banco,
            'agencia' => $agencia_tela, 'conta' => $conta_tela, 'openfinance_id' => isset($acc['openfinanceId']) ? (string) $acc['openfinanceId'] : '',
            'link_conector' => isset($acc['openfinanceLink']) ? (string) $acc['openfinanceLink'] : '',
            'status_tecnospeed' => $this->status_da_conta($acc), 'origem' => 'CADASTRO'));
        return $acc;
    }

    /**
     * Conta já cadastrada aqui para o titular (mesmo banco, agência e conta, em qualquer formato). Com
     * devolver_existente (API) devolve a conta com ja_existia = true; sem (tela), recusa com 409.
     */
    private function conferir_repetida($pagador, $banco, $agencia, $conta, $d)
    {
        $existente = $this->CI->of_contas->mesma_conta($pagador, $banco, $agencia, $conta);
        return $existente ? $this->ja_cadastrada($existente, $d) : null;
    }

    private function ja_cadastrada($existente, $d)
    {
        if (empty($d['devolver_existente'])) {
            throw new RuntimeException('Esta conta já está cadastrada no Open Finance' . ($existente->situacao === 'A' ? '.' : ' (inativa): reative-a na lista.'), 409);
        }
        $this->log()->registrar(array('acao' => 'Cadastro repetido', 'conta_id' => (int) $existente->id,
            'mensagem' => 'Pedido de cadastro de uma conta que já existe: devolvida a conta ' . $existente->id . ', sem cadastrar outra na TecnoSpeed.'));
        $existente->ja_existia = true;
        return $existente;
    }

    /* ---------------------------------------------------------------------
     * Hashes: procurar o cadastro aproveitável na TecnoSpeed e corrigir o da conta
     * ------------------------------------------------------------------- */

    const MAX_CONSULTAS_HASH = 5;
    const MINUTOS_CONFERENCIA = 30;

    /**
     * Cadastro aproveitável da conta bancária na TecnoSpeed (como procurar() do open_finance_vinculo.js do ERP), guardando
     * todo hash visto em open_finance_contas_hashes:
     *   1. o hash atual da conta: conexão ativa ou link pendente;
     *   2. outro cadastro da mesma conta no titular (GET /account) com a conexão ativa;
     *   3. sem ativo, o primeiro que ainda espera o consentimento com link.
     * Devolve array('conta' => dados da TecnoSpeed com accountHash, 'ativo' => bool) ou null. Só consultas (GET).
     */
    public function procurar($pagador, $banco, $agencia, $conta, $hash_atual, $conta_id)
    {
        $vistos = array();
        $consultas = 0;
        $pendente = null;
        $guardar = function ($acc, $origem, $id_conta) use ($pagador, $banco, $agencia, $conta) {
            $this->CI->of_contas->guardar_hash(array('account_hash' => (string) $acc['accountHash'], 'conta_id' => $id_conta,
                'cnpj_pagador' => $pagador, 'banco' => $banco,
                'agencia' => isset($acc['agency']) ? (string) $acc['agency'] : (string) $agencia,
                'conta' => isset($acc['accountNumber']) ? (string) $acc['accountNumber'] : (string) $conta,
                'openfinance_id' => $this->id_da_conta($acc), 'link_conector' => $this->link_da_conta($acc),
                'status_tecnospeed' => $this->status_da_conta($acc), 'origem' => $origem));
        };

        if ($hash_atual) {
            $vistos[$hash_atual] = true;
            $consultas++;
            $acc = $this->consultar_hash($pagador, $hash_atual);
            if ($acc) {
                $guardar($acc, 'TECNOSPEED', $conta_id);
                if ($this->conexao_ativa($acc)) {
                    return array('conta' => $acc, 'ativo' => true);
                }
                if ($this->link_da_conta($acc) !== '') {
                    $pendente = $acc;
                }
            }
        }

        $r = $this->ts()->requisitar('GET', '/account', $pagador);
        $lista = $r['erro'] === '' && is_array($r['json']) && isset($r['json']['accounts']) && is_array($r['json']['accounts']) ? $r['json']['accounts'] : array();
        foreach ($lista as $cand) {
            if (!is_array($cand) || empty($cand['accountHash']) || isset($vistos[$cand['accountHash']]) || !$this->mesma_conta_bancaria($cand, $banco, $agencia, $conta)) {
                continue;
            }
            $vistos[$cand['accountHash']] = true;
            $guardar($cand, 'TECNOSPEED', null);
            if ($this->conexao_ativa($cand)) {
                return array('conta' => $cand, 'ativo' => true);
            }
            // A lista nem sempre traz a situação da conexão: confere o cadastro
            if ($consultas >= self::MAX_CONSULTAS_HASH) {
                continue;
            }
            $consultas++;
            $acc = $this->consultar_hash($pagador, $cand['accountHash']);
            if ($acc) {
                $guardar($acc, 'TECNOSPEED', null);
                if ($this->conexao_ativa($acc)) {
                    return array('conta' => $acc, 'ativo' => true);
                }
                if (!$pendente && $this->link_da_conta($acc) !== '') {
                    $pendente = $acc;
                }
            }
        }
        return $pendente ? array('conta' => $pendente, 'ativo' => false) : null;
    }

    /**
     * Corrige o hash da conta. Com $hash (informado pela equipe): confere na TecnoSpeed que é a mesma conta bancária do
     * titular. Sem $hash: procurar(). Conexão ativa: a conta passa a liberada (a rotina pede o extrato no próximo
     * horário); sem ela, fica esperando o consentimento com o link desse cadastro. Lança RuntimeException (código HTTP).
     */
    public function corrigir($conta, $hash, $user_id)
    {
        $hash = trim((string) $hash);
        if ($hash !== '') {
            $outra = $this->CI->of_contas->por_hash($hash);
            if ($outra && (int) $outra->id !== (int) $conta->id) {
                throw new RuntimeException('Este hash já é da conta ' . $outra->id . ' (' . $outra->banco . ' ' . $outra->agencia . ' ' . $outra->conta . ') no MaestriaTech.', 409);
            }
            $acc = $this->consultar_hash($conta->cnpj_pagador, $hash);
            if (!$acc) {
                throw new RuntimeException('A TecnoSpeed não encontrou este hash para o titular ' . $conta->cnpj_pagador . ' (veja o log da TecnoSpeed na aba Logs).', 422);
            }
            if (!$this->mesma_conta_bancaria($acc, $conta->banco, $conta->agencia, $conta->conta)) {
                throw new RuntimeException('Este hash é de outra conta bancária na TecnoSpeed (banco ' . (isset($acc['bankCode']) ? $acc['bankCode'] : '?')
                    . ', agência ' . (isset($acc['agency']) ? $acc['agency'] : '?') . ', conta ' . (isset($acc['accountNumber']) ? $acc['accountNumber'] : '?') . ').', 422);
            }
            $acc['accountHash'] = $hash;
            $this->CI->of_contas->guardar_hash(array('account_hash' => $hash, 'conta_id' => (int) $conta->id, 'cnpj_pagador' => $conta->cnpj_pagador,
                'banco' => $conta->banco, 'agencia' => $conta->agencia, 'conta' => $conta->conta, 'openfinance_id' => $this->id_da_conta($acc),
                'link_conector' => $this->link_da_conta($acc), 'status_tecnospeed' => $this->status_da_conta($acc), 'origem' => 'CORRECAO'));
            $achado = array('conta' => $acc, 'ativo' => $this->conexao_ativa($acc));
        } else {
            $achado = $this->procurar($conta->cnpj_pagador, $conta->banco, $conta->agencia, $conta->conta, $conta->account_hash, (int) $conta->id);
            if (!$achado) {
                throw new RuntimeException('Nenhum cadastro desta conta na TecnoSpeed com a conexão ativa ou com o link do conector. Informe o hash certo ou peça ao titular para refazer o consentimento.', 404);
            }
            $outra = $this->CI->of_contas->por_hash($achado['conta']['accountHash']);
            if ($outra && (int) $outra->id !== (int) $conta->id) {
                throw new RuntimeException('O cadastro aproveitável na TecnoSpeed já é da conta ' . $outra->id . ' no MaestriaTech: confira as duas contas.', 409);
            }
        }
        return $this->aplicar_hash($conta, $achado, $user_id, $hash !== '' ? 'informado pela equipe' : 'encontrado na TecnoSpeed');
    }

    /**
     * Conta já cadastrada que ainda não está liberada (cadastro repetido pela API): confere na TecnoSpeed, no máximo a
     * cada MINUTOS_CONFERENCIA, se há outro cadastro com a conexão ativa e corrige o hash. Falha não interrompe.
     */
    public function conferir_existente($conta)
    {
        if ($conta->situacao !== 'A' || $conta->situacao_banco === 'LIBERADO' || !$this->CI->of_contas->hashes_existe()) {
            return $conta;
        }
        $h = $this->CI->db->get_where(Open_finance_contas_model::TABELA_HASHES, array('account_hash' => (string) $conta->account_hash), 1)->row();
        if ($h && $h->conferido_em && strtotime($h->conferido_em) > time() - self::MINUTOS_CONFERENCIA * 60) {
            return $conta;
        }
        try {
            $achado = $this->procurar($conta->cnpj_pagador, $conta->banco, $conta->agencia, $conta->conta, $conta->account_hash, (int) $conta->id);
            if ($achado && ($achado['ativo'] || $achado['conta']['accountHash'] !== $conta->account_hash)) {
                $outra = $this->CI->of_contas->por_hash($achado['conta']['accountHash']);
                if (!$outra || (int) $outra->id === (int) $conta->id) {
                    return $this->aplicar_hash($conta, $achado, null, 'conferido no cadastro repetido')['conta'];
                }
            }
        } catch (Exception $e) {
            log_message('error', 'Open Finance: conferência do hash da conta ' . $conta->id . ': ' . $e->getMessage());
        }
        return $conta;
    }

    private function aplicar_hash($conta, $achado, $user_id, $como)
    {
        $acc = $achado['conta'];
        $hash = (string) $acc['accountHash'];
        $troca = $hash !== (string) $conta->account_hash;
        $link = $this->link_da_conta($acc);
        $campos = array(
            'account_hash' => $hash,
            'openfinance_id' => $achado['ativo'] && $this->id_da_conta($acc) !== '' ? $this->id_da_conta($acc) : null,
            'situacao_banco' => $achado['ativo'] ? 'LIBERADO' : 'AGUARDANDO_CONSENTIMENTO',
            'sinc_situacao' => 'P', 'pausa_ate' => null,
            'sinc_mensagem' => $achado['ativo'] ? 'Hash corrigido: conexão ativa na TecnoSpeed; o extrato vem no próximo horário automático.'
                : 'Hash corrigido: aguardando o titular dar o consentimento no banco pelo link do conector.',
            'alterada_em' => date('Y-m-d H:i:s'), 'alterada_por' => $user_id ? (int) $user_id : null,
        );
        if ($link !== '') {
            $campos['link_conector'] = $link;
        }
        if ($troca) {
            // O protocolo do extrato é do hash antigo
            $campos['protocolo_id'] = null;
            $campos['protocolo_em'] = null;
        }
        if (!$campos['alterada_por']) {
            unset($campos['alterada_por']);
        }
        $this->CI->of_contas->alterar($conta->id, $campos);
        $this->CI->of_contas->marcar_hash_atual($conta->id, $hash);
        $mensagem = 'Hash ' . ($troca ? 'trocado de ' . substr((string) $conta->account_hash, 0, 10) . '... para ' . substr($hash, 0, 10) . '...' : 'mantido (' . substr($hash, 0, 10) . '...)')
            . ' (' . $como . '): ' . ($achado['ativo'] ? 'conexão ativa, conta liberada.' : 'aguardando o consentimento no banco.');
        $this->log()->registrar(array('acao' => 'Hash corrigido', 'unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id,
            'documento' => $conta->cnpj_pagador, 'mensagem' => $mensagem,
            'detalhe' => array('hash_anterior' => $conta->account_hash, 'hash_novo' => $hash, 'conta_tecnospeed' => $acc)));
        return array('conta' => $this->CI->of_contas->por_id($conta->id), 'ativo' => $achado['ativo'], 'trocado' => $troca, 'mensagem' => $mensagem);
    }

    /**
     * Caixa (banco 104): grava a operação da conta (accountType na TecnoSpeed, PUT /account/{hash}; a TecnoSpeed
     * atualiza um campo por vez) no mesmo hash e busca o link do conector de novo. A conta volta a esperar o
     * consentimento do titular com esse link. Lança RuntimeException (código HTTP).
     */
    public function gravar_operacao_caixa($conta, $operacao, $user_id)
    {
        if (ltrim(preg_replace('/\D/', '', (string) $conta->banco), '0') !== '104') {
            throw new RuntimeException('A operação da conta é só para a Caixa (banco 104).', 422);
        }
        $operacao = preg_replace('/\D/', '', (string) $operacao);
        if ($operacao === '' || strlen($operacao) > 4) {
            throw new RuntimeException('Informe a operação da conta na Caixa (até 4 dígitos, ex.: 003 para conta corrente de empresa, 001 para pessoa física).', 422);
        }
        $r = $this->ts()->requisitar('PUT', '/account/' . rawurlencode($conta->account_hash), $conta->cnpj_pagador, array('accountType' => $operacao));
        if ($r['erro'] !== '') {
            throw new RuntimeException('A TecnoSpeed recusou a operação da conta: ' . $r['erro'], 502);
        }
        $acc = $this->consultar_hash($conta->cnpj_pagador, $conta->account_hash);
        $link = $acc ? $this->link_da_conta($acc) : '';
        $ativo = $acc ? $this->conexao_ativa($acc) : false;
        $campos = array(
            'situacao_banco' => $ativo ? 'LIBERADO' : 'AGUARDANDO_CONSENTIMENTO',
            'openfinance_id' => $ativo && $this->id_da_conta($acc) !== '' ? $this->id_da_conta($acc) : null,
            'sinc_situacao' => 'P', 'pausa_ate' => null,
            'sinc_mensagem' => 'Operação ' . $operacao . ' gravada na conta Caixa: ' . ($ativo ? 'conexão ativa.' : 'aguardando o titular dar o consentimento pelo link novo.'),
            'alterada_em' => date('Y-m-d H:i:s'),
        );
        if ($user_id) {
            $campos['alterada_por'] = (int) $user_id;
        }
        if ($link !== '') {
            $campos['link_conector'] = $link;
        }
        $this->CI->of_contas->alterar($conta->id, $campos);
        if ($acc) {
            $this->CI->of_contas->guardar_hash(array('account_hash' => $conta->account_hash, 'conta_id' => (int) $conta->id, 'cnpj_pagador' => $conta->cnpj_pagador,
                'banco' => $conta->banco, 'agencia' => $conta->agencia, 'conta' => $conta->conta, 'openfinance_id' => $this->id_da_conta($acc),
                'link_conector' => $link, 'status_tecnospeed' => $this->status_da_conta($acc), 'origem' => 'CORRECAO'));
        }
        $mensagem = 'Operação ' . $operacao . ' gravada na TecnoSpeed (mesmo hash). '
            . ($ativo ? 'A conexão já está ativa.' : ($link !== '' ? 'Envie o link novo ao titular para autorizar no banco.' : 'A TecnoSpeed não devolveu o link agora: a rotina confere a conta a cada 30 minutos.'));
        $this->log()->registrar(array('acao' => 'Operação da conta Caixa', 'unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id,
            'documento' => $conta->cnpj_pagador, 'mensagem' => $mensagem, 'detalhe' => array('operacao' => $operacao, 'conta_tecnospeed' => $acc)));
        return array('mensagem' => $mensagem, 'link' => $link, 'ativo' => $ativo);
    }

    /**
     * Revoga a conexão do Open Finance da conta na TecnoSpeed (PUT /account/{hash}/openfinance/revoke com
     * revokeAndDisable = false): remove o consentimento atual (ex.: autorizado na conta errada) e devolve o link novo
     * para o titular autorizar de novo, no mesmo hash. A conta volta a esperar o consentimento.
     *
     * $liberar_vaga (revogação pelo cliente na API): a conta fica inativa e REVOGADA_CLIENTE, deixa de ocupar vaga e o
     * cliente pode cadastrar outra. O POST api/open_finance/conta da mesma conta a reativa sozinho, se houver vaga
     * (reativar_revogada); a conta inativada pela MaestriaTech continua só com a MaestriaTech.
     *
     * Conexão que a TecnoSpeed já revogou sozinha (ex.: "Conector revogado após 7 dias sem resolução"): ela pode recusar a
     * revogação repetida, e aí vale o link que a consulta da conta devolve (como o ERP, open_finance_reconexao.js).
     */
    public function revogar($conta, $user_id, $liberar_vaga = false)
    {
        $r = $this->ts()->requisitar('PUT', '/account/' . rawurlencode($conta->account_hash) . '/openfinance/revoke', $conta->cnpj_pagador,
            array('revokeAndDisable' => false));
        $ja_revogada = false;
        $j = is_array($r['json']) ? $r['json'] : array();
        if ($r['erro'] !== '') {
            $acc = $this->consultar_hash($conta->cnpj_pagador, $conta->account_hash);
            if (!$acc || !in_array($this->status_da_conta($acc), array('REVOGADO', 'INATIVO'), true)) {
                throw new RuntimeException('A TecnoSpeed recusou a revogação: ' . $r['erro'], 502);
            }
            $ja_revogada = true;
            $j = $acc;
        } elseif ($this->link_da_conta($j) === '' && empty($j['openfinanceLinkUnavailableReason'])) {
            $j = $this->consultar_hash($conta->cnpj_pagador, $conta->account_hash) ?: $j;
        }
        $link = $this->link_da_conta($j);
        $sem_link = !empty($j['openfinanceLinkUnavailableReason']) ? (string) $j['openfinanceLinkUnavailableReason'] : '';
        // Nada mudou na TecnoSpeed e não há link para enviar: a conta continua como estava, para tentar de novo
        if ($ja_revogada && $link === '' && !$liberar_vaga) {
            throw new RuntimeException('A conexão já estava revogada na TecnoSpeed e ela não devolveu o link novo' . ($sem_link !== '' ? ' (' . $sem_link . ')' : '') . '.', 502);
        }
        $campos = array(
            'openfinance_id' => null, 'situacao_banco' => 'AGUARDANDO_CONSENTIMENTO', 'sinc_situacao' => 'P', 'pausa_ate' => null,
            'protocolo_id' => null, 'protocolo_em' => null,
            'sinc_mensagem' => 'Conexão revogada: aguardando o titular autorizar de novo pelo link novo.',
            'alterada_em' => date('Y-m-d H:i:s'),
        );
        if ($user_id) {
            $campos['alterada_por'] = (int) $user_id;
        }
        if ($link !== '') {
            $campos['link_conector'] = $link;
        }
        if ($liberar_vaga) {
            $campos['situacao'] = 'I';
            $campos['situacao_banco'] = self::REVOGADA_CLIENTE;
            $campos['sinc_situacao'] = null;
            $campos['sinc_mensagem'] = 'Revogada pelo cliente: a vaga foi liberada. Cadastrar a mesma conta de novo a reativa, se houver vaga.';
        }
        $this->CI->of_contas->alterar($conta->id, $campos);
        $this->CI->of_contas->guardar_hash(array('account_hash' => $conta->account_hash, 'conta_id' => (int) $conta->id, 'cnpj_pagador' => $conta->cnpj_pagador,
            'banco' => $conta->banco, 'agencia' => $conta->agencia, 'conta' => $conta->conta, 'link_conector' => $link,
            'status_tecnospeed' => 'PENDENTE', 'origem' => 'CORRECAO'));
        if ($liberar_vaga) {
            $mensagem = 'Conexão revogada na TecnoSpeed e conta inativada: a vaga foi liberada para cadastrar outra conta.';
        } else {
            $mensagem = ($ja_revogada ? 'A conexão já estava revogada na TecnoSpeed (mesmo hash). ' : 'Conexão revogada na TecnoSpeed (mesmo hash). ') . ($link !== '' ? 'Envie o link novo ao titular para autorizar de novo.'
                : 'A TecnoSpeed não devolveu o link novo' . ($sem_link !== '' ? ' (' . $sem_link . ')' : '') . '.');
        }
        $this->log()->registrar(array('acao' => 'Conexão revogada', 'unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id,
            'documento' => $conta->cnpj_pagador, 'mensagem' => $mensagem, 'detalhe' => array('resposta' => $j, 'vaga_liberada' => (bool) $liberar_vaga)));
        return array('mensagem' => $mensagem, 'link' => $link);
    }

    /**
     * Conta revogada pelo cliente na API (REVOGADA_CLIENTE) cadastrada de novo: reativa no mesmo hash, só com vaga
     * (409 sem vaga), e volta a esperar o consentimento com o link guardado na revogação.
     */
    public function reativar_revogada($conta)
    {
        if (!$this->CI->of_contas->travar(self::TRAVA_LIMITE)) {
            throw new RuntimeException('Outra conta está sendo habilitada agora. Tente de novo em instantes.', 409);
        }
        try {
            $uso = $this->uso($conta->grupo, false, array('hash' => (string) $conta->account_hash, 'banco' => $conta->banco, 'agencia' => strtok($conta->agencia, '-'),
                'conta' => strtok($conta->conta, '-')));
            if ($uso['falha'] !== '') {
                throw $this->sem_resposta_do_erp($uso);
            }
            if ($uso['usadas'] + 1 > $uso['limite']) {
                throw new RuntimeException($this->texto_sem_vaga($uso, 'ou peça à MaestriaTech para aumentar a quantidade.'), 409);
            }
            $this->CI->of_contas->alterar($conta->id, array('situacao' => 'A', 'situacao_banco' => 'AGUARDANDO_CONSENTIMENTO', 'sinc_situacao' => 'P',
                'sinc_mensagem' => 'Reativada pelo cliente: aguardando o titular autorizar pelo link.', 'pausa_ate' => null,
                'alterada_em' => date('Y-m-d H:i:s')) + $this->religar_na_tecnospeed($conta));
            $this->log()->registrar(array('acao' => 'Conta reativada', 'unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id,
                'documento' => $conta->cnpj_pagador, 'mensagem' => 'Conta revogada pelo cliente cadastrada de novo: reativada (ocupa vaga de novo).'));
        } finally {
            $this->CI->of_contas->destravar(self::TRAVA_LIMITE);
        }
        return $this->CI->of_contas->por_id($conta->id);
    }

    /* ---------------------------------------------------------------------
     * Cadastros duplicados (tela Open Finance)
     * ------------------------------------------------------------------- */

    const MAX_CONSULTAS_REPETIDAS = 60;
    const DIAS_USO_REPETIDAS = 7;

    /**
     * Cadastros ativos da mesma conta bancária no pagador (CNPJ), com o que fazer em cada um. Só consulta: a bilhetagem
     * dos últimos DIAS_USO_REPETIDAS dias (extratos e lançamentos puxados por hash: mostra qual está em uso, no ERP ou
     * em outro sistema) e um GET /account/{hash} por cadastro (conexão com o banco). acao em decidir_repetidas().
     * Lança RuntimeException se a TecnoSpeed não responder.
     */
    public function repetidas($documento)
    {
        $documento = preg_replace('/\D/', '', (string) $documento);
        $pagadores = $this->ts()->consultar(array($documento));
        $p = isset($pagadores['d' . $documento]) ? $pagadores['d' . $documento] : null;
        if (!$p || $p['erro'] !== '') {
            throw new RuntimeException($p ? $p['erro'] : 'CNPJ não consultado na TecnoSpeed.', 502);
        }
        $uso = $this->uso_por_hash($documento);
        $consultas = 0;
        $grupos = array();
        foreach ($p['contas'] as $c) {
            if (empty($c['repetida'])) {
                continue;
            }
            $acc = $consultas++ < self::MAX_CONSULTAS_REPETIDAS ? $this->consultar_hash($documento, $c['hash']) : null;
            $aqui = $this->CI->of_contas->por_hash($c['hash']);
            // Caixa: a mesma numeração em operações diferentes são contas diferentes
            $operacao = $acc && !empty($acc['accountType']) ? (string) $acc['accountType'] : '';
            $grupos[$c['grupo'] . '|' . $operacao][] = array(
                'hash' => $c['hash'], 'banco' => $c['banco'], 'agencia' => $c['agencia'], 'conta' => $c['conta'], 'operacao' => $operacao,
                'conferida' => (bool) $acc, 'conectada' => $acc && $this->conexao_ativa($acc), 'status' => $acc ? $this->status_da_conta($acc) : '',
                'aqui' => $aqui && $aqui->situacao === 'A',
                'extratos' => isset($uso['h' . $c['hash']]) ? $uso['h' . $c['hash']]['extratos'] : 0,
                'lancamentos' => isset($uso['h' . $c['hash']]) ? $uso['h' . $c['hash']]['lancamentos'] : 0,
            );
        }
        $resultado = array();
        foreach ($grupos as $itens) {
            if (count($itens) < 2) {
                continue;
            }
            $resultado[] = $this->decidir_repetidas($itens);
        }
        return array('documento' => $documento, 'nome' => $p['nome'], 'dias' => self::DIAS_USO_REPETIDAS, 'grupos' => $resultado);
    }

    // Extratos e lançamentos puxados por accountHash nos últimos dias (bilhetagem da TecnoSpeed): array('h<hash>' => array)
    private function uso_por_hash($documento)
    {
        $r = $this->ts()->requisitar('GET', '/statement/billing/openfinance?dateStart=' . date('Y-m-d', strtotime('-' . self::DIAS_USO_REPETIDAS . ' days'))
            . '&dateEnd=' . date('Y-m-d'), $documento);
        if ($r['status'] === 404) {
            return array();
        }
        if ($r['erro'] !== '' || !is_array($r['json'])) {
            throw new RuntimeException('Não foi possível ver qual cadastro está puxando o extrato: ' . ($r['erro'] !== '' ? $r['erro'] : 'resposta inesperada da TecnoSpeed.'), 502);
        }
        $uso = array();
        foreach ($r['json'] as $sh) {
            foreach (isset($sh['payers']) && is_array($sh['payers']) ? $sh['payers'] : array() as $pagador) {
                foreach (isset($pagador['accounts']) && is_array($pagador['accounts']) ? $pagador['accounts'] : array() as $c) {
                    if (!empty($c['account_hash'])) {
                        $uso['h' . $c['account_hash']] = array('extratos' => isset($c['statement']) ? (int) $c['statement'] : 0,
                            'lancamentos' => isset($c['statementTransactions']) ? (int) $c['statementTransactions'] : 0);
                    }
                }
            }
        }
        return $uso;
    }

    /**
     * O que fazer em cada cadastro da mesma conta: 'manter', 'desligar', 'escolher' (a pessoa decide) ou 'nao_conferido'.
     * Vale primeiro quem puxou extrato (conta sem movimento puxa sem lançamentos): um só, ele fica e os outros são
     * desligados. De vários, saem os que perderam a conexão, se um conectado também puxa. Sem ninguém puxando, vale a conexão com o banco. O cadastro em uso aqui nunca é desligado.
     */
    private function decidir_repetidas($itens)
    {
        $conectados = array();
        $puxaram = array();
        $falhas = 0;
        foreach ($itens as $k => $i) {
            if ($i['conectada']) {
                $conectados[] = $k;
            }
            $falhas += $i['conferida'] ? 0 : 1;
            if ($i['extratos'] > 0 || $i['lancamentos'] > 0) {
                $puxaram[] = $k;
            }
        }
        // Só os que puxam e seguem conectados (ou sem resposta sobre a conexão), se houver algum conectado entre eles
        $em_uso = $puxaram;
        if (array_intersect($puxaram, $conectados)) {
            $em_uso = array_values(array_filter($puxaram, function ($k) use ($itens) {
                return $itens[$k]['conectada'] || !$itens[$k]['conferida'];
            }));
        }
        foreach ($itens as $k => $i) {
            $puxando = in_array($k, $em_uso, true);
            // Quem puxou perdeu a conexão e outro cadastro está conectado (conta refeita há pouco)
            $trocada = count($em_uso) === 1 && $itens[$em_uso[0]]['conferida'] && !$itens[$em_uso[0]]['conectada'] && $conectados;
            if ($i['aqui']) {
                $acao = array('manter', 'Em uso pela API do MaestriaTech.');
            } elseif (count($em_uso) === 1 && !$trocada) {
                $acao = $puxando ? array('manter', 'É o que está puxando o extrato.') : array('desligar', in_array($k, $puxaram, true) ? 'Puxou o extrato nos últimos dias, mas perdeu a conexão; quem puxa agora é outro cadastro.' : 'Não puxa o extrato: quem puxa é outro cadastro desta conta.');
            } elseif ($trocada) {
                if ($puxando) {
                    $acao = array('escolher', 'Puxou o extrato nos últimos dias, mas perdeu a conexão com o banco; o conectado agora é outro.');
                } else {
                    $acao = $i['conectada'] ? array('manter', 'Conectado ao banco agora.') : array('desligar', 'Não puxa o extrato e não está conectado ao banco.');
                }
            } elseif ($em_uso) {
                $acao = $puxando ? array('escolher', 'Há ' . count($em_uso) . ' cadastros puxando o extrato desta conta: confira qual manter.')
                    : array('desligar', in_array($k, $puxaram, true) ? 'Puxou o extrato nos últimos dias, mas perdeu a conexão; quem puxa agora é outro cadastro.' : 'Não puxa o extrato: quem puxa é outro cadastro desta conta.');
            } elseif ($falhas > 0) {
                $acao = array('nao_conferido', 'A TecnoSpeed não respondeu sobre a conexão de um cadastro desta conta. Tente de novo.');
            } elseif (count($conectados) === 1) {
                $acao = $i['conectada'] ? array('manter', 'Conectado ao banco, mas nenhum cadastro desta conta puxou o extrato nos últimos dias.')
                    : array('desligar', 'Não puxa o extrato e não está conectado ao banco; outro cadastro está.');
            } else {
                $acao = array('escolher', $conectados ? 'Há ' . count($conectados) . ' cadastros conectados e nenhum puxou o extrato nos últimos dias: escolha qual manter.'
                    : 'Nenhum cadastro desta conta puxa o extrato nem está conectado: escolha qual manter.');
            }
            $itens[$k]['em_uso'] = $puxando;
            $itens[$k]['puxou'] = in_array($k, $puxaram, true);
            $itens[$k]['acao'] = $acao[0];
            $itens[$k]['motivo'] = $acao[1];
        }
        return $itens;
    }

    /**
     * Tira os cadastros duplicados escolhidos da contagem: desliga o extrato ou, no banco em que a TecnoSpeed não deixa,
     * revoga e, em último caso, exclui o cadastro (tirar_da_tecnospeed). Confere tudo de novo antes: só mexe no que
     * repetidas() permite. Pode tirar todos os cadastros de uma conta, se a pessoa quiser. Devolve array(array(hash, conta, ok, como, erro)).
     */
    public function desligar_repetidas($documento, $hashes)
    {
        $escolhidos = array_fill_keys(array_map('strval', $hashes), true);
        $analise = $this->repetidas($documento);
        $desligar = array();
        foreach ($analise['grupos'] as $itens) {
            foreach ($itens as $i) {
                if (!isset($escolhidos[$i['hash']])) {
                    continue;
                }
                if ($i['acao'] !== 'desligar' && $i['acao'] !== 'escolher') {
                    throw new RuntimeException('O cadastro ' . substr($i['hash'], 0, 6) . '... não pode ser desligado: ' . $i['motivo'] . ' Nada foi alterado.', 422);
                }
                $desligar[] = $i;
            }
        }
        if (count($desligar) !== count($escolhidos)) {
            throw new RuntimeException('A situação dos cadastros mudou desde a conferência. Confira de novo. Nada foi alterado.', 409);
        }
        $feitos = array();
        foreach ($desligar as $i) {
            $r = $this->tirar_da_tecnospeed($analise['documento'], $i, true);
            $feitos[] = array('hash' => $i['hash'], 'conta' => 'Banco ' . $i['banco'] . ' · Ag. ' . $i['agencia'] . ' · C/C ' . $i['conta'],
                'ok' => $r['erro'] === '', 'como' => $r['como'], 'erro' => $r['erro']);
        }
        return $feitos;
    }

    /**
     * Tira um cadastro da contagem e das listas: desliga o extrato (PUT /account/{hash} statementActived false). Em banco
     * não homologado para pagamentos a TecnoSpeed recusa (422, 23/12/2026): aí revoga e desabilita a conexão e confere se
     * o extrato desligou. Se nem assim, só com $excluir apaga o cadastro (DELETE /account, sem volta); sem ele, devolve
     * pode_excluir para a pessoa decidir. Falha de rede ou de credencial nunca leva à exclusão.
     * $c: hash, banco, agencia, conta. Devolve array(como: desligada | revogada | excluida, erro, pode_excluir).
     */
    private function tirar_da_tecnospeed($pagador, $c, $excluir)
    {
        $falha = function ($erro, $pode_excluir = false) {
            return array('como' => '', 'erro' => $erro, 'pode_excluir' => $pode_excluir);
        };
        $rota = '/account/' . rawurlencode($c['hash']);
        $r = $this->ts()->requisitar('PUT', $rota, $pagador, array('statementActived' => false));
        $como = 'desligada';
        if ($r['erro'] !== '') {
            if ($r['status'] !== 422 || !preg_match('/n[aã]o\s+(é\s+)?homologad/iu', $r['motivo'])) {
                return $falha('A TecnoSpeed não desligou a conta: ' . $r['erro']);
            }
            $r = $this->ts()->requisitar('PUT', $rota . '/openfinance/revoke', $pagador, array('revokeAndDisable' => true));
            // Só a recusa da própria conta (ex.: nada para revogar) segue adiante; sem resposta, credencial ou limite, não
            if ($r['erro'] !== '' && !in_array($r['status'], array(400, 404, 409, 422), true)) {
                return $falha('A TecnoSpeed não revogou a conta: ' . $r['erro']);
            }
            $como = 'revogada';
            $desligou = $this->extrato_desligado($pagador, $c['hash'], $r);
            if ($desligou === null) {
                return $falha('A TecnoSpeed não confirmou se a conta foi desligada. Tente de novo.');
            }
            if (!$desligou) {
                if (!$excluir) {
                    return $falha('A TecnoSpeed não desliga contas do banco ' . $c['banco'] . ', nem revogando a conexão: só excluindo o cadastro.', true);
                }
                $r = $this->ts()->requisitar('DELETE', '/account', $pagador, array('accountHash' => array($c['hash'])));
                if ($r['erro'] !== '') {
                    return $falha('A TecnoSpeed não excluiu o cadastro: ' . $r['erro'], true);
                }
                $como = 'excluida';
            }
        }
        $this->refletir_no_portal($pagador, $c, $como);
        return array('como' => $como, 'erro' => '', 'pode_excluir' => false);
    }

    // Depois da revogação: o extrato da conta está desligado? null = sem resposta. Sem o campo na conta, vale a resposta da
    // revogação (sem link novo e sem motivo = desabilitada)
    private function extrato_desligado($pagador, $hash, $revogacao)
    {
        $r = $this->ts()->requisitar('GET', '/account/' . rawurlencode($hash), $pagador);
        if ($r['status'] === 404) {
            return true;
        }
        $acc = $r['erro'] === '' ? $this->dados_da_conta($r['json']) : null;
        if (!$acc) {
            return null;
        }
        if (isset($acc['statementActived'])) {
            return $acc['statementActived'] === false;
        }
        $j = is_array($revogacao['json']) ? $revogacao['json'] : array();
        return $revogacao['erro'] === '' && $this->link_da_conta($j) === '' && empty($j['openfinanceLinkUnavailableReason']) && $this->link_da_conta($acc) === '';
    }

    // Conta da API com este hash: fica inativa (libera a vaga) e, se o cadastro foi excluído, perde o hash que não existe mais
    private function refletir_no_portal($pagador, $c, $como)
    {
        $aqui = $this->CI->of_contas->por_hash($c['hash']);
        if ($como === 'excluida') {
            $this->CI->of_contas->guardar_hash(array('account_hash' => $c['hash'], 'cnpj_pagador' => $pagador, 'banco' => $c['banco'],
                'agencia' => $c['agencia'], 'conta' => $c['conta'], 'status_tecnospeed' => 'EXCLUIDO', 'origem' => 'TECNOSPEED'));
        }
        if (!$aqui) {
            return;
        }
        $campos = array('alterada_em' => date('Y-m-d H:i:s'));
        if (!is_cli() && isset($this->CI->session)) {
            $campos['alterada_por'] = (int) $this->CI->session->userdata('user_id') ?: null;
        }
        if ($aqui->situacao === 'A') {
            $campos['situacao'] = 'I';
        }
        if ($como === 'excluida') {
            $campos += array('account_hash' => self::EXCLUIDO . $aqui->id, 'link_conector' => null, 'openfinance_id' => null);
        }
        $this->CI->of_contas->alterar($aqui->id, $campos);
        $this->log()->registrar(array('acao' => 'Conta desligada', 'unidade_id' => (int) $aqui->unidade_id, 'conta_id' => (int) $aqui->id, 'documento' => $pagador,
            'mensagem' => 'Conta ' . $como . ' na TecnoSpeed pela tela Gestão Open Finance e inativa no MaestriaTech: não ocupa mais vaga.', 'detalhe' => array('hash' => $c['hash'])));
    }

    /**
     * Antes de reativar: o cadastro pode ter sido desligado ou excluído na TecnoSpeed (tirar_da_tecnospeed). Liga o extrato
     * de novo ou cadastra a conta outra vez. Devolve os campos a gravar na conta (vazio = nada mudou lá).
     */
    private function religar_na_tecnospeed($conta)
    {
        if (strpos((string) $conta->account_hash, self::EXCLUIDO) !== 0) {
            $rota = '/account/' . rawurlencode($conta->account_hash);
            $r = $this->ts()->requisitar('GET', $rota, $conta->cnpj_pagador);
            $acc = $r['erro'] === '' ? $this->dados_da_conta($r['json']) : null;
            if (!$acc) {
                throw new RuntimeException('Não foi possível conferir a conta na TecnoSpeed: ' . ($r['erro'] !== '' ? $r['erro'] : 'resposta inesperada.') . ' Tente de novo.', 502);
            }
            if (!isset($acc['statementActived']) || $acc['statementActived'] !== false) {
                return array();
            }
            $r = $this->ts()->requisitar('PUT', $rota, $conta->cnpj_pagador, array('statementActived' => true));
            if ($r['erro'] !== '') {
                throw new RuntimeException('A TecnoSpeed não religou o extrato desta conta: ' . $r['erro'], 502);
            }
            $acc = $this->consultar_hash($conta->cnpj_pagador, $conta->account_hash) ?: $acc;
            if ($this->conexao_ativa($acc)) {
                return array();
            }
            $campos = array();
        } else {
            list($agencia, $agencia_dv) = array_pad(explode('-', $conta->agencia, 2), 2, '');
            list($numero, $numero_dv) = array_pad(explode('-', $conta->conta, 2), 2, '');
            $acc = $this->cadastrar_na_tecnospeed($conta->cnpj_pagador, $conta->banco, $agencia, $agencia_dv, $numero, $numero_dv, $conta->agencia, $conta->conta);
            $campos = array('account_hash' => $acc['accountHash'], 'protocolo_id' => null, 'protocolo_em' => null);
        }
        // Sem conexão com o banco: o titular autoriza de novo pelo link
        $campos += array('situacao_banco' => 'AGUARDANDO_CONSENTIMENTO', 'sinc_situacao' => 'P', 'openfinance_id' => null);
        if ($this->link_da_conta($acc) !== '') {
            $campos['link_conector'] = $this->link_da_conta($acc);
        }
        return $campos;
    }

    // A conta na resposta do GET /account/{hash} ({accounts: {...}}, {accounts: [...]} ou direto) ou null
    private function dados_da_conta($json)
    {
        $acc = is_array($json) && isset($json['accounts']) ? $json['accounts'] : $json;
        if (isset($acc[0]) && is_array($acc[0])) {
            $acc = $acc[0];
        }
        return is_array($acc) && $acc ? $acc : null;
    }

    /**
     * Desliga as contas escolhidas de um pagador que não estão conectadas ao banco (pendente, em validação, com falha ou
     * revogada), para liberar a vaga e tirá-las das listas. Confere a situação antes: conectada ou já desligada é recusada,
     * sem impedir as outras. A conta da API do MaestriaTech fica também inativa nele. $excluir (a pessoa confirmou à
     * parte): apaga o cadastro que a TecnoSpeed não deixa desligar. Devolve array(array(hash, conta, ok, texto, pode_excluir)).
     */
    public function desligar_pendentes($documento, $hashes, $excluir = false)
    {
        $documento = preg_replace('/\D/', '', (string) $documento);
        $pagadores = $this->ts()->consultar(array($documento), true);
        $p = isset($pagadores['d' . $documento]) ? $pagadores['d' . $documento] : null;
        if (!$p || $p['erro'] !== '') {
            throw new RuntimeException($p ? $p['erro'] : 'CNPJ não consultado na TecnoSpeed.', 502);
        }
        $contas = array();
        foreach ($p['contas'] as $c) {
            $contas['h' . $c['hash']] = $c;
        }
        $feitos = array();
        foreach ($hashes as $hash) {
            $c = isset($contas['h' . $hash]) ? $contas['h' . $hash] : null;
            $erro = $this->motivo_nao_desliga($c);
            $r = array('como' => '', 'erro' => $erro, 'pode_excluir' => false);
            if ($erro === '') {
                $r = $this->tirar_da_tecnospeed($documento, $c, $excluir);
                $erro = $r['erro'];
            }
            if ($erro === '') {
                $contas['h' . $hash]['estado'] = 'desligada';
            }
            $feitos[] = array('hash' => $hash, 'conta' => $c ? 'Banco ' . $c['banco'] . ' · Ag. ' . $c['agencia'] . ' · C/C ' . $c['conta'] : 'Hash ' . $hash,
                'ok' => $erro === '', 'como' => $r['como'], 'texto' => $erro, 'pode_excluir' => $r['pode_excluir']);
        }
        // Outro cadastro da mesma conta ainda ligado: a vaga continua ocupada
        foreach ($feitos as $i => $f) {
            if (!$f['ok']) {
                continue;
            }
            $rotulos = array('desligada' => 'Desligada', 'revogada' => 'Revogada e desligada', 'excluida' => 'Excluída da TecnoSpeed');
            $feitos[$i]['texto'] = $rotulos[$f['como']] . ': não ocupa mais vaga.';
            foreach ($contas as $c) {
                if ($c['grupo'] === $contas['h' . $f['hash']]['grupo'] && in_array($c['estado'], array('ativa', 'pendente', 'validacao', 'falha'), true)) {
                    $feitos[$i]['texto'] = $rotulos[$f['como']] . '. A conta tem outro cadastro ligado, que continua ocupando a vaga.';
                }
            }
        }
        return $feitos;
    }

    private function motivo_nao_desliga($conta)
    {
        if (!$conta) {
            return 'Conta não encontrada na TecnoSpeed para este CNPJ.';
        }
        if ($conta['estado'] === 'ativa') {
            return 'Esta conta está conectada ao banco: atualize a tela.';
        }
        if (!$conta['ligada'] || $conta['estado'] === 'desligada') {
            return 'Esta conta já está desligada: atualize a tela.';
        }
        return '';
    }

    // GET /account/{hash}: os dados da conta (com accountHash) ou null
    private function consultar_hash($pagador, $hash)
    {
        $r = $this->ts()->requisitar('GET', '/account/' . rawurlencode($hash), $pagador);
        if ($r['erro'] !== '' || !is_array($r['json'])) {
            return null;
        }
        $acc = isset($r['json']['accounts']) ? $r['json']['accounts'] : $r['json'];
        if (isset($acc[0]) && is_array($acc[0])) {
            $acc = $acc[0];
        }
        if (!is_array($acc)) {
            return null;
        }
        if (empty($acc['accountHash'])) {
            $acc['accountHash'] = $hash;
        }
        return $acc;
    }

    // Conexão concluída: vale a situação informada (ATIVO); sem ela, o openfinanceId (só vem depois do consentimento)
    private function conexao_ativa($acc)
    {
        $situacao = strtoupper(trim((string) (isset($acc['statusOpenfinance']) ? $acc['statusOpenfinance'] : (isset($acc['statusOpenFinance']) ? $acc['statusOpenFinance'] : ''))));
        if ($situacao !== '') {
            return $situacao === 'ATIVO';
        }
        return $this->id_da_conta($acc) !== '';
    }

    private function status_da_conta($acc)
    {
        $situacao = strtoupper(trim((string) (isset($acc['statusOpenfinance']) ? $acc['statusOpenfinance'] : (isset($acc['statusOpenFinance']) ? $acc['statusOpenFinance'] : ''))));
        if ($situacao !== '') {
            return mb_substr($situacao, 0, 20, 'UTF-8');
        }
        return $this->id_da_conta($acc) !== '' ? 'ATIVO' : 'PENDENTE';
    }

    private function id_da_conta($acc)
    {
        return (string) (!empty($acc['openfinanceId']) ? $acc['openfinanceId'] : (!empty($acc['openFinanceId']) ? $acc['openFinanceId'] : ''));
    }

    private function link_da_conta($acc)
    {
        return (string) (!empty($acc['openfinanceLink']) ? $acc['openfinanceLink'] : (!empty($acc['openFinanceLink']) ? $acc['openFinanceLink'] : ''));
    }

    // Mesmo banco e conta; a agência compara pelo começo (a TecnoSpeed pode devolver a agência com o dígito colado)
    private function mesma_conta_bancaria($acc, $banco, $agencia, $conta)
    {
        $sem_zeros = function ($v) { return ltrim(preg_replace('/\D/', '', (string) $v), '0'); };
        if ($sem_zeros(isset($acc['bankCode']) ? $acc['bankCode'] : '') !== $sem_zeros($banco)) {
            return false;
        }
        if ($sem_zeros(isset($acc['accountNumber']) ? $acc['accountNumber'] : '') !== Open_finance_contas_model::numero_base($conta)) {
            return false;
        }
        $ag = Open_finance_contas_model::numero_base($agencia);
        $ag_acc = $sem_zeros(isset($acc['agency']) ? $acc['agency'] : '');
        return $ag !== '' && ($ag_acc === $ag || strpos($ag_acc, $ag) === 0);
    }

    /** Reativa a conta, só com vaga. */
    public function reativar($conta, $user_id)
    {
        if (!$this->CI->of_contas->travar(self::TRAVA_LIMITE)) {
            throw new RuntimeException('Outra conta está sendo habilitada agora. Tente de novo em instantes.', 409);
        }
        try {
            $uso = $this->uso($conta->grupo, false, array('hash' => (string) $conta->account_hash, 'banco' => $conta->banco, 'agencia' => strtok($conta->agencia, '-'),
                'conta' => strtok($conta->conta, '-')));
            if ($uso['falha'] !== '') {
                throw $this->sem_resposta_do_erp($uso);
            }
            if ($uso['usadas'] + 1 > $uso['limite']) {
                throw new RuntimeException($this->texto_sem_vaga($uso, 'ou aumente a quantidade na habilitação.'), 409);
            }
            $campos = array('situacao' => 'A', 'pausa_ate' => null, 'alterada_em' => date('Y-m-d H:i:s'), 'alterada_por' => (int) $user_id ?: null);
            if ($conta->situacao_banco === self::REVOGADA_CLIENTE) {
                // Revogada pelo cliente: o consentimento foi removido, volta a esperar o titular autorizar
                $campos['situacao_banco'] = 'AGUARDANDO_CONSENTIMENTO';
                $campos['sinc_situacao'] = 'P';
            }
            $this->CI->of_contas->alterar($conta->id, $this->religar_na_tecnospeed($conta) + $campos);
            $this->log()->registrar(array('acao' => 'Conta reativada', 'unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id,
                'documento' => $conta->cnpj_pagador, 'mensagem' => 'Conta reativada (ocupa vaga de novo).'));
        } finally {
            $this->CI->of_contas->destravar(self::TRAVA_LIMITE);
        }
    }

    /* ---------------------------------------------------------------------
     * Rotina automática
     * ------------------------------------------------------------------- */

    /** Atende todas as contas ativas. Devolve as linhas do log ("conta: resultado"). */
    public function rotina($agora = null)
    {
        $agora = $agora ?: time();
        if (!$this->CI->of_contas->travar(self::TRAVA_ROTINA, 0)) {
            return array('Rotina já em andamento: nada feito.');
        }
        $log = array();
        try {
            $this->log()->contexto(array('origem' => 'ROTINA'));
            foreach ($this->CI->of_contas->para_rotina() as $conta) {
                $this->log()->contexto(array('unidade_id' => (int) $conta->unidade_id, 'conta_id' => (int) $conta->id, 'documento' => $conta->cnpj_pagador));
                $r = $this->atender($conta, $agora);
                if ($r !== null) {
                    $log[] = 'Conta ' . $conta->id . ' (' . $conta->banco . ' ' . $conta->agencia . ' ' . $conta->conta . '): ' . $r;
                    // No log do Open Finance só quando muda (a conta esperando o consentimento passa aqui a cada 30 minutos)
                    $erro = strpos($r, 'erro:') === 0;
                    if ($erro || $this->log()->ultima_mensagem($conta->id, 'ROTINA') !== mb_substr($r, 0, 500, 'UTF-8')) {
                        $this->log()->registrar(array('acao' => 'Rotina: situação da conta', 'sucesso' => !$erro, 'mensagem' => $r));
                    }
                }
            }
            $this->log()->contexto(array('unidade_id' => null, 'conta_id' => null, 'documento' => null));
            $apagados = $this->log()->limpar_antigos();
            if ($apagados) {
                $log[] = 'Log do Open Finance: ' . $apagados . ' registro(s) com mais de ' . Open_finance_log::DIAS_GUARDADOS . ' dias apagado(s).';
            }
        } finally {
            $this->CI->of_contas->destravar(self::TRAVA_ROTINA);
        }
        return $log;
    }

    // Último horário automático (04, 10 ou 14 h) até agora
    public static function horario_automatico($agora)
    {
        $hoje = strtotime(date('Y-m-d', $agora));
        for ($i = count(self::HORARIOS) - 1; $i >= 0; $i--) {
            $h = $hoje + self::HORARIOS[$i] * 3600;
            if ($h <= $agora) {
                return $h;
            }
        }
        return $hoje - 86400 + self::HORARIOS[count(self::HORARIOS) - 1] * 3600;
    }

    /** Uma conta. null = nada a fazer agora. */
    private function atender($conta, $agora)
    {
        if ($conta->pausa_ate && strtotime($conta->pausa_ate) > $agora) {
            return null;
        }
        $liberada = $conta->situacao_banco === 'LIBERADO';
        if ($liberada && $conta->ultima_sinc && $conta->sinc_situacao === 'O' && strtotime($conta->ultima_sinc) >= self::horario_automatico($agora)
            && !self::primeiro_extrato_pendente($conta, $agora) && !self::releitura_pendente($conta, $agora)) {
            return null;
        }

        // Conta ainda não liberada: a situação real da conexão vem na conta da TecnoSpeed (uma consulta por vez, a cada
        // 30 minutos). PENDENTE_VALIDACAO com openFinanceErrorMessage é falha (a conexão na Pluggy não concluiu ou a
        // conta autorizada é outra), não espera do banco: só revogar e vincular de novo resolve (22/12/2026).
        if (!$liberada) {
            $r = $this->ts()->requisitar('GET', '/account/' . rawurlencode($conta->account_hash), $conta->cnpj_pagador);
            if ($r['erro'] !== '') {
                return $this->falha($conta, $r, $agora);
            }
            $acc = isset($r['json']['accounts']) ? $r['json']['accounts'] : $r['json'];
            if (isset($acc[0]) && is_array($acc[0])) {
                $acc = $acc[0];
            }
            $acc = is_array($acc) ? $acc : array();
            $id = $this->id_da_conta($acc);
            $status = strtoupper(trim((string) (isset($acc['statusOpenfinance']) ? $acc['statusOpenfinance'] : (isset($acc['statusOpenFinance']) ? $acc['statusOpenFinance'] : ''))));
            $motivo = self::motivo_da_falha($acc);
            // openfinanceId novo = o titular começou outra tentativa (ele nasce ao iniciar o vínculo, não na autorização)
            $nova_tentativa = $id !== '' && $id !== (string) $conta->openfinance_id;
            if ($nova_tentativa) {
                $this->CI->of_contas->alterar($conta->id, array('openfinance_id' => $id));
                $conta->openfinance_id = $id;
            }
            if ($status !== 'ATIVO' && $motivo !== '' && self::vinculo_em_andamento($conta->alterada_em ?: $conta->criada_em, $status, $nova_tentativa, $agora)) {
                $this->marcar($conta, array('sinc_situacao' => 'P', 'situacao_banco' => 'AGUARDANDO_CONSENTIMENTO', 'ultima_sinc' => date('Y-m-d H:i:s', $agora),
                    'sinc_mensagem' => 'Aguardando o titular concluir a autorização no banco pelo link do conector.'));
                return 'aguardando o titular concluir o vínculo (TecnoSpeed: ' . $status . ')';
            }
            if ($status !== 'ATIVO' && $motivo !== '') {
                $this->marcar($conta, array('sinc_situacao' => 'E', 'situacao_banco' => self::FALHA_CONEXAO, 'ultima_sinc' => date('Y-m-d H:i:s', $agora),
                    'sinc_mensagem' => mb_substr('Falha na conexão: ' . $motivo, 0, 255, 'UTF-8')));
                return 'falha na conexão (TecnoSpeed: ' . ($status !== '' ? $status . ': ' : '') . $motivo . ')';
            }
            if ($id === '') {
                $this->marcar($conta, array('sinc_situacao' => 'P', 'situacao_banco' => 'AGUARDANDO_CONSENTIMENTO',
                    'sinc_mensagem' => 'Aguardando o titular dar o consentimento no banco pelo link do conector.', 'ultima_sinc' => date('Y-m-d H:i:s', $agora)));
                $situacao = $this->situacao_na_tecnospeed($acc);
                return 'aguardando o consentimento' . ($situacao !== '' ? ' (TecnoSpeed: ' . $situacao . ')' : '');
            }
            if ($status !== '' && $status !== 'ATIVO') {
                // Situação sem motivo de falha (ex.: PENDENTE_VALIDACAO logo depois do consentimento): espera, sem pedir extrato
                $this->marcar($conta, array('sinc_situacao' => 'P', 'situacao_banco' => mb_substr($status, 0, 40, 'UTF-8'), 'ultima_sinc' => date('Y-m-d H:i:s', $agora),
                    'sinc_mensagem' => 'O banco ainda não liberou o Open Finance desta conta (situação: ' . $this->rotulo_situacao($status) . ').'));
                return 'banco: ' . $status;
            }
            // ATIVO (ou sem a situação informada, com o openfinanceId): já busca o extrato nesta execução
        }
        return $this->sincronizar($conta, $agora);
    }

    /**
     * O banco já teve tempo de atender o último pedido (protocolo) e o extrato ainda não foi lido depois dele? Uma leitura
     * a mais por pedido, na execução seguinte da rotina (30 minutos), sem pedir de novo ao banco.
     */
    public static function releitura_pendente($conta, $agora)
    {
        $pedido = $conta->protocolo_em ? strtotime($conta->protocolo_em) : false;
        $lido = $conta->ultima_sinc ? strtotime($conta->ultima_sinc) : false;
        $pronto = $pedido + self::MINUTOS_RELEITURA * 60;
        return $pedido && $agora - $pedido < self::HORAS_PROTOCOLO * 3600 && $agora >= $pronto && (!$lido || $lido < $pronto);
    }

    /**
     * Primeiro extrato ainda não chegou? O protocolo é assíncrono: logo depois do vínculo a TecnoSpeed responde "Nenhuma
     * transação foi encontrada" e, sem insistir, a conta só seria lida no próximo horário (até 14 horas). Usa o mesmo
     * protocolo (6 horas); a conta que segue sem lançamentos volta aos horários normais.
     */
    public static function primeiro_extrato_pendente($conta, $agora)
    {
        $vinculo = strtotime($conta->alterada_em ?: (string) $conta->criada_em);
        $protocolo = $conta->protocolo_em ? strtotime($conta->protocolo_em) : false;
        return !$conta->sincronizado_ate && $vinculo && $agora - $vinculo < self::HORAS_PRIMEIRO_EXTRATO * 3600
            && $protocolo && $agora - $protocolo < self::HORAS_PROTOCOLO * 3600;
    }

    /**
     * O titular ainda pode estar concluindo o vínculo? Logo depois de revogar, a TecnoSpeed segue devolvendo o motivo da
     * tentativa anterior: marcar falha aí esconderia o link e faria o próximo POST conta derrubar a tentativa em curso.
     */
    public static function vinculo_em_andamento($link_em, $status, $nova_tentativa, $agora)
    {
        if ($nova_tentativa && $status !== 'REVOGADO') {
            return true;
        }
        $desde = $link_em ? strtotime($link_em) : false;
        if (!$desde) {
            return false;
        }
        $prazo = $status === 'REVOGADO' ? self::HORAS_LINK * 3600 : self::MINUTOS_VINCULO * 60;
        return $agora - $desde < $prazo;
    }

    /** Motivo da falha da conexão que a TecnoSpeed devolve na conta (openFinanceErrorMessage), '' sem falha. */
    public static function motivo_da_falha($acc)
    {
        foreach (array('openFinanceErrorMessage', 'openfinanceErrorMessage') as $campo) {
            if (is_array($acc) && isset($acc[$campo]) && is_scalar($acc[$campo]) && trim((string) $acc[$campo]) !== '') {
                return trim((string) $acc[$campo]);
            }
        }
        return '';
    }

    /** Campos de situação/motivo que a TecnoSpeed devolve na conta (statusOpenFinance, openfinanceLinkUnavailableReason...). */
    private function situacao_na_tecnospeed($acc)
    {
        $partes = array();
        foreach ((array) $acc as $k => $v) {
            if (is_scalar($v) && (string) $v !== '' && preg_match('/status|reason|motivo|erro|error/i', $k) && !preg_match('/^statement/i', $k)) {
                $partes[] = $k . ': ' . (is_bool($v) ? ($v ? 'true' : 'false') : $v);
            }
        }
        return implode('; ', $partes);
    }

    /** Protocolo + transações + saldo. */
    private function sincronizar($conta, $agora)
    {
        $fim = date('Y-m-d', $agora);
        $inicio = $conta->sincronizado_ate ? date('Y-m-d', strtotime($conta->sincronizado_ate . ' -' . self::DIAS_FOLGA . ' days'))
            : date('Y-m-d', strtotime($fim . ' -' . self::DIAS_PRIMEIRA . ' days'));

        // 1ª etapa: protocolo (no máximo um a cada 6 horas por conta, zerado à meia-noite)
        $protocolo = $conta->protocolo_id;
        $ativo = $conta->protocolo_em && strtotime($conta->protocolo_em) > $agora - self::HORAS_PROTOCOLO * 3600
            && date('Y-m-d', strtotime($conta->protocolo_em)) === $fim;
        // Pedido recusado no horário por ter menos de 6 horas (segundos de diferença, ou o do MaestriaTech ERP): fica sem
        // protocolo_id e a releitura pede mais uma vez
        $repetir_pedido = $ativo && !$conta->protocolo_id && self::releitura_pendente($conta, $agora);
        if (!$ativo || $repetir_pedido) {
            $r = $this->ts()->requisitar('POST', '/statement/openfinance', $conta->cnpj_pagador, array(
                'accountHash' => $conta->account_hash, 'today' => false, 'dateStart' => $inicio, 'dateEnd' => $fim, 'statementType' => 'BANK'));
            if ($r['erro'] !== '') {
                if (Tecnospeed_open_finance::limite_protocolo($r['motivo'])) {
                    // Protocolo já pedido há menos de 6 horas (ex.: pelo SAX Web ERP): vale o que existe
                    if (!$repetir_pedido) {
                        $this->CI->of_contas->alterar($conta->id, array('protocolo_id' => null, 'protocolo_em' => date('Y-m-d H:i:s', $agora)));
                    }
                } else {
                    $situacao = $this->situacao_banco($r['motivo']);
                    if ($situacao) {
                        $this->marcar($conta, array('situacao_banco' => $situacao, 'sinc_situacao' => 'P', 'ultima_sinc' => date('Y-m-d H:i:s', $agora),
                            'sinc_mensagem' => 'O banco ainda não liberou o Open Finance desta conta (situação: ' . $this->rotulo_situacao($situacao) . ').'));
                        return 'banco: ' . $situacao;
                    }
                    return $this->falha($conta, $r, $agora);
                }
            } else {
                $j = $r['json'];
                foreach (array(array('uniqueId'), array('statement', 'uniqueId'), array('data', 'uniqueId')) as $c) {
                    $v = $j;
                    foreach ($c as $k) {
                        $v = is_array($v) && isset($v[$k]) ? $v[$k] : null;
                    }
                    if (is_scalar($v) && (string) $v !== '') {
                        $protocolo = (string) $v;
                        break;
                    }
                }
                $this->CI->of_contas->alterar($conta->id, array('protocolo_id' => $protocolo, 'protocolo_em' => date('Y-m-d H:i:s', $agora), 'situacao_banco' => 'LIBERADO'));
            }
        }

        // 2ª etapa: transações do período (todas as páginas, sem limite)
        $lido = $this->transacoes($conta, $inicio, $fim, $protocolo);
        if ($lido['erro'] !== null) {
            return $this->falha($conta, $lido['erro'], $agora);
        }
        $vistas = array();
        $transacoes = array();
        foreach ($lido['lista'] as $item) {
            $t = $this->normalizar($item['raw'], $item['lado']);
            if ($t && !isset($vistas[$t['chave']])) {
                $vistas[$t['chave']] = true;
                $transacoes[] = $t;
            }
        }
        $g = $this->CI->of_contas->gravar_transacoes($conta->id, $transacoes, $inicio, $fim, !$lido['truncado']);
        if (!$g['ok']) {
            return $this->falha($conta, array('status' => 0, 'motivo' => '', 'erro' => 'Não foi possível gravar o extrato no banco de dados.'), $agora);
        }

        // Saldo (o banco só atualiza depois do nextUpdate)
        $campos = array();
        if (!$conta->saldo_proxima || strtotime($conta->saldo_proxima) <= $agora) {
            $s = $this->ts()->requisitar('GET', '/balance/openfinance/realtime?accountHash=' . rawurlencode($conta->account_hash), $conta->cnpj_pagador);
            if ($s['erro'] === '' && is_array($s['json'])) {
                $d = isset($s['json']['data']) && is_array($s['json']['data']) && !isset($s['json']['data'][0]) ? $s['json']['data'] : $s['json'];
                $bruto = isset($d['balance']) ? $d['balance'] : (isset($d['availableAmount']) ? $d['availableAmount'] : (isset($d['saldo']) ? $d['saldo'] : null));
                if (is_array($bruto)) {
                    $bruto = isset($bruto['amount']) ? $bruto['amount'] : null;
                }
                if (is_numeric($bruto)) {
                    $campos['saldo'] = round((float) $bruto, 2);
                    $campos['saldo_em'] = $this->momento(isset($d['updateDateTime']) ? $d['updateDateTime'] : (isset($d['updatedAt']) ? $d['updatedAt'] : '')) ?: date('Y-m-d H:i:s', $agora);
                    $campos['saldo_proxima'] = $this->momento(isset($d['nextUpdate']) ? $d['nextUpdate'] : '') ?: null;
                }
            }
        }

        $mensagem = $lido['vazio'] ? 'Nenhuma transação no banco de ' . date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim)) . '.'
            : $g['novas'] . ' transação(ões) nova(s)' . ($g['atualizadas'] ? ', ' . $g['atualizadas'] . ' atualizada(s)' : '') . ($g['retiradas'] ? ', ' . $g['retiradas'] . ' pendente(s) retirada(s)' : '') . ($lido['truncado'] ? ' (leitura interrompida: a TecnoSpeed repetiu as páginas; o período será lido de novo no próximo horário)' : '') . '.';
        $campos += array('sinc_situacao' => 'O', 'sinc_mensagem' => mb_substr($mensagem, 0, 255, 'UTF-8'), 'ultima_sinc' => date('Y-m-d H:i:s', $agora),
            'pausa_ate' => null, 'situacao_banco' => 'LIBERADO');
        if (!$lido['truncado'] && !$lido['vazio']) {
            $campos['sincronizado_ate'] = $fim;
        }
        if ($lido['consentimento']) {
            $campos['consentimento_ate'] = $lido['consentimento'];
        }
        $this->CI->of_contas->alterar($conta->id, $campos);
        return $mensagem;
    }

    /**
     * Todas as transações do período, sem limite de páginas (GET /statement/transactions/openfinance; vazio: tenta pelo
     * protocolo). A 1ª consulta é por página e as seguintes pelo cursor (meta.nextCursor), até ele vir nulo, como a
     * TecnoSpeed recomenda. Sem o cursor na resposta, segue por número de página. truncado: a TecnoSpeed parou de avançar
     * (repetiu o cursor ou as transações); o período não é dado como lido.
     */
    private function transacoes($conta, $inicio, $fim, $protocolo)
    {
        $rota = '/statement/transactions/openfinance?accountHash=' . rawurlencode($conta->account_hash)
            . '&dateStart=' . $inicio . '&dateEnd=' . $fim . '&pageLimit=' . self::PAGINA;
        $lista = array();
        $vistas = array();
        $cursores = array();
        $cursor = '';
        $consentimento = null;
        $sem_novidade = 0;
        for ($pagina = 1; ; $pagina++) {
            $this->esperar_pagina();
            $posicao = $cursor !== '' ? '&cursor=' . rawurlencode($cursor) : '&page=' . $pagina;
            $r = $this->ts()->requisitar('GET', $rota . $posicao, $conta->cnpj_pagador);
            if ($r['erro'] !== '' && $pagina > 1 && ($r['status'] === 0 || $r['status'] >= 500)) {
                // Falha passageira no meio da leitura: uma nova tentativa antes de perder as páginas já lidas
                $this->esperar(self::ESPERA_REPETIR);
                $r = $this->ts()->requisitar('GET', $rota . $posicao, $conta->cnpj_pagador);
            }
            if ($r['erro'] !== '') {
                // 404 "Nenhuma transação foi encontrada": período (ou página depois da última) sem lançamentos
                if ($r['status'] === 404 && preg_match('/nenhuma transa/iu', $r['motivo'])) {
                    if ($pagina === 1 && $protocolo) {
                        $doProtocolo = $this->transacoes_protocolo($conta, $protocolo);
                        if ($doProtocolo['lista']) {
                            return array('lista' => $doProtocolo['lista'], 'erro' => null, 'truncado' => !$doProtocolo['completo'], 'vazio' => false, 'consentimento' => null);
                        }
                    }
                    return array('lista' => $lista, 'erro' => null, 'truncado' => false, 'vazio' => $pagina === 1, 'consentimento' => $consentimento);
                }
                return array('lista' => $lista, 'erro' => $r, 'truncado' => false, 'vazio' => false, 'consentimento' => null);
            }
            $j = $r['json'];
            $doJson = $this->extrair($j);
            $novas = self::juntar($lista, $vistas, $doJson);
            $c = isset($j['consentExpirationDate']) ? $j['consentExpirationDate'] : (isset($j['expirationDate']) ? $j['expirationDate'] : (isset($j['consent']['expirationDate']) ? $j['consent']['expirationDate'] : ''));
            if ($c) {
                $consentimento = substr((string) $c, 0, 10);
            }

            $meta = isset($j['meta']) && is_array($j['meta']) ? $j['meta'] : array();
            if ($cursor !== '' || array_key_exists('nextCursor', $meta)) {
                $cursor = isset($meta['nextCursor']) ? (string) $meta['nextCursor'] : '';
                $acabou = $cursor === '';
            } else {
                $total = self::total_paginas($j);
                $acabou = count($doJson) < self::PAGINA || ($total && $pagina >= $total);
            }
            if ($acabou) {
                return array('lista' => $lista, 'erro' => null, 'truncado' => false, 'vazio' => false, 'consentimento' => $consentimento);
            }
            $sem_novidade = $novas ? 0 : $sem_novidade + 1;
            if (($cursor !== '' && isset($cursores[$cursor])) || $sem_novidade >= self::PAGINAS_REPETIDAS) {
                return array('lista' => $lista, 'erro' => null, 'truncado' => true, 'vazio' => false, 'consentimento' => $consentimento);
            }
            if ($cursor !== '') {
                $cursores[$cursor] = true;
            }
        }
    }

    /** Espera a vez da próxima página do extrato: ESPERA_PAGINA segundos desde a anterior, mesmo que de outra conta. */
    private function esperar_pagina()
    {
        $falta = $this->ultima_pagina + self::ESPERA_PAGINA - microtime(true);
        if ($falta > 0) {
            $this->esperar($falta);
        }
        $this->ultima_pagina = microtime(true);
    }

    /** Pausa sem deixar a conexão do banco cair por inatividade: a trava da rotina (GET_LOCK) é dela. */
    private function esperar($segundos)
    {
        usleep((int) ceil($segundos * 1000000));
        $this->CI->db->simple_query('SELECT 1');
    }

    /** Acrescenta à lista as transações da página e devolve quantas ainda não tinham vindo. */
    private static function juntar(&$lista, &$vistas, $pagina)
    {
        $novas = 0;
        foreach ($pagina as $item) {
            $lista[] = $item;
            $id = is_array($item['raw']) && !empty($item['raw']['transactionId']) ? (string) $item['raw']['transactionId'] : md5(json_encode($item));
            if (!isset($vistas[$id])) {
                $vistas[$id] = true;
                $novas++;
            }
        }
        return $novas;
    }

    /** Total de páginas informado na resposta (0 sem a informação). Crédito e débito são paginados em separado: vale o maior. */
    private static function total_paginas($j)
    {
        $total = 0;
        foreach (array(array('totalPages'), array('pagination', 'totalPages'), array('statement', 'totalPages'), array('meta', 'totalPages'),
                array('meta', 'credit', 'totalPages'), array('meta', 'debit', 'totalPages')) as $caminho) {
            $v = $j;
            foreach ($caminho as $k) {
                $v = is_array($v) && isset($v[$k]) ? $v[$k] : null;
            }
            $total = max($total, is_scalar($v) ? (int) $v : 0);
        }
        return $total;
    }

    /** Transações do protocolo, sem limite de páginas: array(lista, completo). */
    private function transacoes_protocolo($conta, $protocolo)
    {
        $lista = array();
        $vistas = array();
        for ($pagina = 1; ; $pagina++) {
            $r = $this->ts()->requisitar('GET', '/statement/openfinance/' . rawurlencode($protocolo) . '/paginated?pageLimit=' . self::PAGINA . '&page=' . $pagina, $conta->cnpj_pagador);
            if ($r['erro'] !== '') {
                // Página depois da última: acabou. Outra recusa: a leitura ficou pela metade
                return array('lista' => $lista, 'completo' => $r['status'] === 404);
            }
            $j = $r['json'];
            $status = strtoupper((string) (isset($j['statement']['status']) ? $j['statement']['status'] : (isset($j['status']) ? $j['status'] : '')));
            if ($status !== '' && !in_array($status, array('SUCCESS', 'COMPLETED', 'DONE'), true)) {
                return array('lista' => $lista, 'completo' => false);
            }
            $doJson = $this->extrair($j);
            $novas = self::juntar($lista, $vistas, $doJson);
            $total = self::total_paginas($j);
            if (count($doJson) < self::PAGINA || ($total && $pagina >= $total)) {
                return array('lista' => $lista, 'completo' => true);
            }
            if (!$novas) {
                return array('lista' => $lista, 'completo' => false);
            }
            $this->esperar(self::ESPERA_PROTOCOLO); // a consulta paginada do protocolo aceita uma chamada a cada 20 segundos
        }
    }

    /** Transações com o lado (credit/debit) de cada uma, nos formatos conhecidos da TecnoSpeed. */
    private function extrair($json)
    {
        if (!is_array($json)) {
            return array();
        }
        $lista = array();
        $achou = false;
        foreach (array('data', 'transaction', 'statement') as $campo) {
            if (isset($json[$campo]) && is_array($json[$campo]) && !isset($json[$campo][0])) {
                foreach (array('credit', 'debit') as $lado) {
                    if (isset($json[$campo][$lado]) && is_array($json[$campo][$lado])) {
                        foreach ($json[$campo][$lado] as $t) {
                            $lista[] = array('raw' => $t, 'lado' => $lado);
                        }
                        $achou = true;
                    }
                }
            }
        }
        if ($achou) {
            return $lista;
        }
        foreach (array('data', 'transactions', 'transaction', 'statement', 'items') as $campo) {
            if (isset($json[$campo]) && is_array($json[$campo]) && (isset($json[$campo][0]) || !$json[$campo])) {
                foreach ($json[$campo] as $t) {
                    $lista[] = array('raw' => $t, 'lado' => null);
                }
                return $lista;
            }
        }
        if (isset($json[0])) {
            foreach ($json as $t) {
                $lista[] = array('raw' => $t, 'lado' => null);
            }
        }
        return $lista;
    }

    /** Transação do provedor -> array(chave, data, tipo, valor, descricao, documento, cnpj_cpf, pendente) ou null. */
    private function normalizar($raw, $lado)
    {
        if (!is_array($raw)) {
            return null;
        }
        $pega = function ($campos) use ($raw) {
            foreach ($campos as $c) {
                if (isset($raw[$c]) && $raw[$c] !== '' && !is_array($raw[$c])) {
                    return $raw[$c];
                }
            }
            return null;
        };
        $id = $pega(array('transactionId', 'id', 'uniqueId', 'fitid'));
        $data = substr((string) $pega(array('date', 'transactionDate', 'bookingDate', 'data')), 0, 10);
        $bruto = $pega(array('amount', 'valor'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !is_numeric($bruto) || (float) $bruto == 0) {
            return null;
        }
        $valor = round(abs((float) $bruto), 2);
        if ($lado === 'credit') {
            $tipo = 'C';
        } elseif ($lado === 'debit') {
            $tipo = 'D';
        } else {
            $tipo = (float) $bruto < 0 ? 'D' : 'C';
            foreach (array('creditDebitType', 'creditDebitIndicator', 'transactionType', 'type', 'operationType', 'tipo') as $c) {
                $v = isset($raw[$c]) && is_scalar($raw[$c]) ? strtoupper(trim((string) $raw[$c])) : '';
                if (in_array($v, array('C', 'CREDIT', 'CREDITO', 'CRÉDITO', 'ENTRADA', 'IN', 'INFLOW', 'RECEBIMENTO'), true)) { $tipo = 'C'; break; }
                if (in_array($v, array('D', 'DEBIT', 'DEBITO', 'DÉBITO', 'SAIDA', 'SAÍDA', 'OUT', 'OUTFLOW', 'PAGAMENTO'), true)) { $tipo = 'D'; break; }
            }
        }
        $descricao = trim(preg_replace('/\s+/u', ' ', (string) ($pega(array('description', 'memo', 'descricao', 'historico', 'name')) ?: 'Lançamento bancário')));
        $doc_de = function ($p) {
            if (!is_array($p) || !isset($p['documentNumber'])) {
                return '';
            }
            return is_array($p['documentNumber']) ? (isset($p['documentNumber']['value']) ? $p['documentNumber']['value'] : '') : $p['documentNumber'];
        };
        $doc_transacao = isset($raw['documentNumber']) ? (is_array($raw['documentNumber']) ? (isset($raw['documentNumber']['value']) ? $raw['documentNumber']['value'] : '') : $raw['documentNumber']) : '';
        $contraparte = '';
        foreach (array($tipo === 'C' ? $doc_de(isset($raw['participantPayer']) ? $raw['participantPayer'] : null) : $doc_de(isset($raw['participantReceiver']) ? $raw['participantReceiver'] : null),
                $pega(array('counterpartCpfCnpj')), $pega(array('cpfCnpj')), $pega(array('cnpjCpf')), $doc_transacao) as $x) {
            $x = preg_replace('/\D/', '', (string) $x);
            if (strlen($x) === 11 || strlen($x) === 14) {
                $contraparte = $x;
                break;
            }
        }
        $chave = $id !== null ? 'OF:' . $id : 'OF:SEMID|' . $data . '|' . number_format($valor, 2, '.', '') . '|' . $tipo . '|' . mb_substr(mb_strtoupper($descricao, 'UTF-8'), 0, 50, 'UTF-8');
        return array(
            'chave' => mb_substr($chave, 0, 120, 'UTF-8'),
            'data' => $data, 'tipo' => $tipo, 'valor' => $valor,
            'descricao' => mb_substr($descricao, 0, 255, 'UTF-8'),
            'documento' => mb_substr(trim((string) $pega(array('numeroDocumento', 'checknum', 'documento'))), 0, 30, 'UTF-8') ?: null,
            'cnpj_cpf' => $contraparte ?: null,
            'pendente' => (bool) preg_match('/^(PENDING|PENDENTE)$/i', trim((string) $pega(array('status', 'situacao')))),
        );
    }

    /* ---------------------------------------------------------------------
     * Situação e falhas
     * ------------------------------------------------------------------- */

    // "Openfinance na função BANK não disponível. Status atual: PENDENTE_VALIDACAO" (internalCode 40056)
    private function situacao_banco($motivo)
    {
        return preg_match('/status\s+atual\s*:?\s*([A-Z][A-Z_]+)/i', (string) $motivo, $m) ? strtoupper($m[1]) : '';
    }

    public function rotulo_situacao($s)
    {
        $rotulos = array('AGUARDANDO_CONSENTIMENTO' => 'aguardando o consentimento no banco', 'PENDENTE_VALIDACAO' => 'pendente de validação pelo banco', 'LIBERADO' => 'liberado', self::REVOGADA_CLIENTE => 'revogada pelo cliente (vaga liberada)',
            self::FALHA_CONEXAO => 'falha na conexão: vincule de novo pelo link novo');
        return isset($rotulos[$s]) ? $rotulos[$s] : strtolower(str_replace('_', ' ', (string) $s));
    }

    /** Recusa da TecnoSpeed: grava o motivo e põe a conta em pausa (credencial 1 h, consentimento 6 h, outras 30 min). */
    private function falha($conta, $r, $agora)
    {
        $status = (int) $r['status'];
        $motivo = (string) ($r['motivo'] ?: $r['erro']);
        if ($status === 401 || $status === 403) {
            $pausa = 3600;
        } elseif ($status === 404 || preg_match('/openfinanceId|openfinanceContaId/i', $motivo)) {
            $pausa = 6 * 3600;
        } else {
            $pausa = 1800;
        }
        $this->marcar($conta, array('sinc_situacao' => 'E', 'sinc_mensagem' => mb_substr('A TecnoSpeed recusou: ' . $r['erro'], 0, 255, 'UTF-8'),
            'ultima_sinc' => date('Y-m-d H:i:s', $agora), 'pausa_ate' => date('Y-m-d H:i:s', $agora + $pausa)));
        return 'erro: ' . $r['erro'];
    }

    private function marcar($conta, $campos)
    {
        $this->CI->of_contas->alterar($conta->id, $campos);
    }

    // Data e hora do provedor (ISO com fuso) na hora local "AAAA-MM-DD HH:MM:SS"
    private function momento($texto)
    {
        $t = trim((string) $texto);
        if ($t === '') {
            return '';
        }
        $ts = strtotime($t);
        return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }
}
