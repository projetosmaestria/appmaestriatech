<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Open Finance no MaestriaTech (chamado 52445): contas bancárias configuradas pela Xkey para os clientes
 * (open_finance_contas), o extrato trazido pela rotina automática (open_finance_transacoes) e o limite da licença.
 *
 * Grupo = raiz do CNPJ (8 dígitos) ou o CPF inteiro: matriz e filiais somam as habilitações e dividem as vagas.
 * Limite = soma da quantidade do módulo OpenFinance (ID_MODULO_OPEN_FINANCE) nas habilitações vigentes do produto
 * "SAX - OpenFinance" (ID_PRODUTO_OPEN_FINANCE) das unidades do grupo, o mesmo critério de "Habilitações ativas" da tela
 * Open Finance (Open_finance_model::habilitacoes_por_documento).
 * Em uso = contas ativas daqui, autorizadas ou não, + (só se o grupo tem o MaestriaTech ERP vigente) as contas habilitadas pelo
 * ERP, conectadas ou pendentes de autorização (contadas na hora por Open_finance_xkey::uso, consulta à TecnoSpeed).
 */
class Open_finance_contas_model extends CI_Model {

    const TABELA = 'open_finance_contas';
    const TABELA_TRANSACOES = 'open_finance_transacoes';
    // Clientes do ERP e do MaestriaTech são unidades da empresa ID_EMPRESA_OPEN_FINANCE (config/constants.php)

    public static function digitos($valor)
    {
        return preg_replace('/\D/', '', (string) $valor);
    }

    /** Grupo do documento: raiz do CNPJ ou o CPF; '' se não for CNPJ nem CPF. */
    public static function grupo($documento)
    {
        $d = self::digitos($documento);
        if (strlen($d) === 14) {
            return substr($d, 0, 8);
        }
        return strlen($d) === 11 ? $d : '';
    }

    public static function documento_da_unidade($u)
    {
        $d = self::digitos(isset($u->cnpj) ? $u->cnpj : '');
        return strlen($d) === 14 ? $d : self::digitos(isset($u->cpf) ? $u->cpf : '');
    }

    /* ---------------------------------------------------------------------
     * Licença
     * ------------------------------------------------------------------- */

    /**
     * Unidades da Xkey com habilitação de Open Finance, por grupo:
     * array('g<grupo>' => array(grupo, limite (vigentes), registros, saxweb (ERP vigente), unidades => [array(id, nome, documento)])).
     */
    public function licencas()
    {
        $linhas = $this->db->query("SELECT u.id, u.unidade, u.razao_social, u.cnpj, u.cpf,
                COUNT(DISTINCT hp.id) AS registros,
                IFNULL(SUM(CASE WHEN hp.status = 'S' AND hp.periodo_fim >= CURDATE() AND hm.status <> 'B' THEN hm.usuarios ELSE 0 END), 0) AS ativas
            FROM unidades u
            JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ?
            LEFT JOIN habilitacoes_modulo hm ON hm.id_habilitacao = hp.id AND hm.id_modulo = ?
            WHERE u.empresa_id = ?
            GROUP BY u.id, u.unidade, u.razao_social, u.cnpj, u.cpf
            ORDER BY u.unidade",
            array(ID_PRODUTO_OPEN_FINANCE, ID_MODULO_OPEN_FINANCE, ID_EMPRESA_OPEN_FINANCE))->result();

        $grupos = array();
        foreach ($linhas as $l) {
            $doc = self::documento_da_unidade($l);
            $g = self::grupo($doc);
            if ($g === '') {
                continue;
            }
            if (!isset($grupos['g' . $g])) {
                $grupos['g' . $g] = array('grupo' => $g, 'limite' => 0, 'registros' => 0, 'saxweb' => false, 'unidades' => array());
            }
            $grupos['g' . $g]['limite'] += (int) $l->ativas;
            $grupos['g' . $g]['registros'] += (int) $l->registros;
            $grupos['g' . $g]['unidades'][] = array('id' => (int) $l->id, 'nome' => trim((string) ($l->unidade ?: $l->razao_social)), 'documento' => $doc);
        }
        foreach ($this->grupos_com_saxweb() as $g) {
            if (isset($grupos['g' . $g])) {
                $grupos['g' . $g]['saxweb'] = true;
            }
        }
        return $grupos;
    }

    /**
     * Unidades que o usuário acessa no extrato: as que têm a licença do Open Finance vigente (quantidade no módulo) e,
     * para quem não é da equipe, só as vinculadas a ele (user_unidade). array(id => nome), em ordem de nome.
     */
    public function unidades_do_extrato($user_id, $todas = false)
    {
        $minhas = null;
        if (!$todas) {
            $minhas = array();
            foreach ($this->db->select('unidade_id')->get_where('user_unidade', array('user_id' => (int) $user_id))->result() as $l) {
                $minhas[(int) $l->unidade_id] = true;
            }
        }
        $unidades = array();
        foreach ($this->licencas() as $g) {
            if ($g['limite'] <= 0) {
                continue;
            }
            foreach ($g['unidades'] as $u) {
                if ($minhas === null || isset($minhas[$u['id']])) {
                    $unidades[$u['id']] = $u['nome'] !== '' ? $u['nome'] : 'Unidade ' . $u['id'];
                }
            }
        }
        asort($unidades);
        return $unidades;
    }

    public function licenca($grupo)
    {
        $todas = $this->licencas();
        return isset($todas['g' . $grupo]) ? $todas['g' . $grupo]
            : array('grupo' => $grupo, 'limite' => 0, 'registros' => 0, 'saxweb' => false, 'unidades' => array());
    }

    // Grupos com o SAX Web ERP vigente (as contas habilitadas pelo ERP contam no limite)
    private function grupos_com_saxweb()
    {
        $linhas = $this->db->query("SELECT DISTINCT u.cnpj, u.cpf
            FROM unidades u
            JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                AND (hp.periodo_fim IS NULL OR hp.periodo_fim >= CURDATE())
            WHERE u.empresa_id = ?",
            array(ID_PRODUTO_SAXWEB, ID_EMPRESA_OPEN_FINANCE))->result();
        $grupos = array();
        foreach ($linhas as $l) {
            $g = self::grupo(self::documento_da_unidade($l));
            if ($g !== '') {
                $grupos[$g] = $g;
            }
        }
        return array_values($grupos);
    }

    public function unidade($id)
    {
        return $this->db->get_where('unidades', array('id' => (int) $id, 'empresa_id' => ID_EMPRESA_OPEN_FINANCE), 1)->row();
    }

    /* ---------------------------------------------------------------------
     * Contas
     * ------------------------------------------------------------------- */

    public function ativas($grupo)
    {
        return (int) $this->db->where(array('grupo' => $grupo, 'situacao' => 'A'))->count_all_results(self::TABELA);
    }

    /** Das ativas, as que o banco ainda não liberou (esperando a autorização, em validação ou com falha): ocupam vaga. */
    public function pendentes($grupo)
    {
        return (int) $this->db->where(array('grupo' => $grupo, 'situacao' => 'A'))
            ->where("IFNULL(situacao_banco, '') <> 'LIBERADO'", null, false)->count_all_results(self::TABELA);
    }

    /** Todos os accountHash daqui (não contam como contas do ERP): array(hash => a conta está ativa aqui?). */
    public function hashes()
    {
        $hashes = array();
        foreach ($this->db->select('account_hash, situacao')->get(self::TABELA)->result() as $l) {
            $hashes[$l->account_hash] = $l->situacao === 'A';
        }
        return $hashes;
    }

    public function por_id($id)
    {
        return $this->db->get_where(self::TABELA, array('id' => (int) $id), 1)->row();
    }

    public function por_hash_existe($hash)
    {
        return $this->db->where('account_hash', (string) $hash)->count_all_results(self::TABELA) > 0;
    }

    public function por_dados($pagador, $banco, $agencia, $conta)
    {
        return $this->db->get_where(self::TABELA, array('cnpj_pagador' => $pagador, 'banco' => $banco, 'agencia' => $agencia, 'conta' => $conta), 1)->row();
    }

    /**
     * Mesma conta do titular, qualquer que seja o formato gravado: banco igual e agência e conta iguais sem o dígito e
     * sem zeros à esquerda ("4340-0" = "4340" = "04340"; "27511-5" = "27511"). Ativas primeiro.
     */
    public function mesma_conta($pagador, $banco, $agencia, $conta)
    {
        foreach ($this->db->order_by('situacao', 'ASC')->order_by('id', 'ASC')
            ->get_where(self::TABELA, array('cnpj_pagador' => (string) $pagador, 'banco' => (string) $banco))->result() as $c) {
            if (self::numero_base($c->agencia) === self::numero_base($agencia) && self::numero_base($c->conta) === self::numero_base($conta)) {
                return $c;
            }
        }
        return null;
    }

    /** Agência ou conta sem o dígito (depois do "-") e sem zeros à esquerda. */
    public static function numero_base($valor)
    {
        $partes = explode('-', (string) $valor);
        return ltrim(preg_replace('/\D/', '', $partes[0]), '0');
    }

    /* ---------------------------------------------------------------------
     * Hashes de cada conta (open_finance_contas_hashes: sql/2026-12-15_open_finance_hashes.sql)
     * ------------------------------------------------------------------- */

    const TABELA_HASHES = 'open_finance_contas_hashes';

    public function hashes_existe()
    {
        static $existe = null;
        if ($existe === null) {
            $existe = $this->db->table_exists(self::TABELA_HASHES);
        }
        return $existe;
    }

    /**
     * Guarda (ou atualiza) um hash: account_hash, cnpj_pagador, banco, agencia, conta e, se vierem, conta_id,
     * openfinance_id, link_conector, status_tecnospeed, origem. Sem a tabela, não faz nada.
     */
    public function guardar_hash($d)
    {
        if (!$this->hashes_existe() || trim((string) $d['account_hash']) === '') {
            return;
        }
        $agora = date('Y-m-d H:i:s');
        $atual = $this->db->get_where(self::TABELA_HASHES, array('account_hash' => (string) $d['account_hash']), 1)->row();
        $campos = array();
        foreach (array('conta_id', 'openfinance_id', 'link_conector', 'status_tecnospeed') as $k) {
            if (isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null) {
                $campos[$k] = $d[$k];
            }
        }
        $campos['conferido_em'] = $agora;
        if ($atual) {
            $this->db->where('id', $atual->id)->update(self::TABELA_HASHES, $campos);
            return;
        }
        $this->db->insert(self::TABELA_HASHES, $campos + array(
            'account_hash' => (string) $d['account_hash'], 'cnpj_pagador' => (string) $d['cnpj_pagador'], 'banco' => (string) $d['banco'],
            'agencia' => (string) $d['agencia'], 'conta' => (string) $d['conta'], 'origem' => isset($d['origem']) ? $d['origem'] : 'CADASTRO',
            'atual' => 'N', 'criado_em' => $agora,
        ));
    }

    /** O hash passa a ser o atual da conta (os outros hashes da conta deixam de ser). */
    public function marcar_hash_atual($conta_id, $hash)
    {
        if (!$this->hashes_existe()) {
            return;
        }
        $this->db->where('conta_id', (int) $conta_id)->update(self::TABELA_HASHES, array('atual' => 'N'));
        $this->db->where('account_hash', (string) $hash)->update(self::TABELA_HASHES, array('atual' => 'S', 'conta_id' => (int) $conta_id));
    }

    /** Hashes conhecidos da conta: os ligados a ela e os da mesma conta bancária do titular. Atual primeiro. */
    public function hashes_da_conta($conta)
    {
        if (!$this->hashes_existe()) {
            return array();
        }
        $lista = $this->db->query("SELECT * FROM " . self::TABELA_HASHES . " WHERE conta_id = ? OR (cnpj_pagador = ? AND banco = ?)
            ORDER BY atual DESC, id DESC", array((int) $conta->id, (string) $conta->cnpj_pagador, (string) $conta->banco))->result();
        $ag = self::numero_base($conta->agencia);
        $cc = self::numero_base($conta->conta);
        return array_values(array_filter($lista, function ($h) use ($conta, $ag, $cc) {
            return (int) $h->conta_id === (int) $conta->id
                || (self::numero_base($h->conta) === $cc && (self::numero_base($h->agencia) === $ag || strpos(self::numero_base($h->agencia), $ag) === 0));
        }));
    }

    public function por_hash($hash)
    {
        return $this->db->get_where(self::TABELA, array('account_hash' => (string) $hash), 1)->row();
    }

    public function incluir($dados)
    {
        $dados['criada_em'] = date('Y-m-d H:i:s');
        $this->db->insert(self::TABELA, $dados);
        return $this->por_id($this->db->insert_id());
    }

    public function alterar($id, $campos)
    {
        $this->db->where('id', (int) $id)->update(self::TABELA, $campos);
    }

    // Grupos da equipe que veem o Open Finance de todos os clientes (início do nome, sem acento e minúsculo; os mesmos
    // grupos-padrão das Mensagens): administradores, desenvolvedores, financeiro, supervisores e suporte.
    const GRUPOS_EQUIPE = array('admin', 'desenvolv', 'financ', 'supervis', 'suport');

    /** Acesso ao menu Extrato Open Finance: admin, grupo da equipe (GRUPOS_EQUIPE) ou usuário de unidade com a habilitação vigente. */
    public function pode_acessar($user_id, $is_admin = false)
    {
        return $this->ve_todas($user_id, $is_admin) || $this->usuario_habilitado($user_id);
    }

    /** Admin e grupos da equipe veem as contas de todos os clientes; os demais, só as das próprias unidades. */
    public function ve_todas($user_id, $is_admin = false)
    {
        return $is_admin || $this->equipe($user_id);
    }

    /** O usuário está num grupo da equipe (GRUPOS_EQUIPE) da empresa ID_EMPRESA_OPEN_FINANCE. */
    public function equipe($user_id)
    {
        static $cache = array();
        $user_id = (int) $user_id;
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        $cache[$user_id] = false;
        $grupos = $this->db->query("SELECT g.name FROM users_groups ug JOIN `groups` g ON g.id = ug.group_id
            WHERE ug.user_id = ? AND g.empresa_id = ?", array($user_id, ID_EMPRESA_OPEN_FINANCE))->result();
        foreach ($grupos as $g) {
            $nome = self::sem_acento($g->name);
            foreach (self::GRUPOS_EQUIPE as $inicio) {
                if (strpos($nome, $inicio) === 0) {
                    return $cache[$user_id] = true;
                }
            }
        }
        return false;
    }

    private static function sem_acento($texto)
    {
        $texto = mb_strtolower(trim((string) $texto), 'UTF-8');
        return str_replace(array('á', 'à', 'â', 'ã', 'é', 'ê', 'í', 'ó', 'ô', 'õ', 'ú', 'ü', 'ç'),
            array('a', 'a', 'a', 'a', 'e', 'e', 'i', 'o', 'o', 'o', 'u', 'u', 'c'), $texto);
    }

    /**
     * O usuário tem o Open Finance: alguma unidade a que ele está vinculado (user_unidade) é de um grupo com a habilitação
     * vigente do produto SAX - OpenFinance (Habilitações > Produtos). É o que libera o menu lateral Extrato Open Finance.
     */
    public function usuario_habilitado($user_id)
    {
        $licencas = $this->licencas();
        foreach ($this->unidades_do_usuario($user_id) as $u) {
            $g = self::grupo(self::documento_da_unidade($u));
            if ($g !== '' && isset($licencas['g' . $g]) && $licencas['g' . $g]['limite'] > 0) {
                return true;
            }
        }
        return false;
    }

    public function unidades_do_usuario($user_id)
    {
        return $this->db->query("SELECT u.id, u.cnpj, u.cpf FROM user_unidade uu JOIN unidades u ON u.id = uu.unidade_id AND u.empresa_id = ? WHERE uu.user_id = ?",
            array(ID_EMPRESA_OPEN_FINANCE, (int) $user_id))->result();
    }

    /** Contas da unidade (Habilitações > Produtos do cliente). */
    public function contas_da_unidade($unidade_id)
    {
        return $this->db->query("SELECT c.*, (SELECT MAX(t.data) FROM " . self::TABELA_TRANSACOES . " t WHERE t.conta_id = c.id) AS ultima_transacao,
                CONCAT(us.first_name, ' ', us.last_name) AS alterada_por_nome
            FROM " . self::TABELA . " c
            LEFT JOIN users us ON us.id = IFNULL(c.alterada_por, c.criada_por)
            WHERE c.unidade_id = ?
            ORDER BY c.situacao, c.id DESC", array((int) $unidade_id))->result();
    }

    /**
     * Contas ativas que o usuário pode consultar: as das unidades a que ele está vinculado, só com a habilitação vigente
     * (todas = admin). A conta revogada fica fora até o titular autorizar de novo (ver revogadas()).
     */
    public function contas_do_usuario($user_id, $todas = false)
    {
        if (!$todas) {
            $licencas = $this->licencas();
            return array_values(array_filter($this->contas_do_usuario_sem_licenca($user_id), function ($c) use ($licencas) {
                return isset($licencas['g' . $c->grupo]) && $licencas['g' . $c->grupo]['limite'] > 0;
            }));
        }
        return $this->contas_do_usuario_sem_licenca($user_id, true);
    }

    private function contas_do_usuario_sem_licenca($user_id, $todas = false)
    {
        $filtro = $todas ? '' : ' AND c.unidade_id IN (SELECT uu.unidade_id FROM user_unidade uu WHERE uu.user_id = ' . (int) $user_id . ')';
        return $this->db->query("SELECT c.id, c.unidade_id, c.grupo, c.apelido, c.banco, c.agencia, c.conta, c.cnpj_pagador, c.situacao_banco, c.sinc_situacao,
                c.sinc_mensagem, c.ultima_sinc, c.sincronizado_ate, c.saldo, c.saldo_em, c.consentimento_ate, u.unidade, u.razao_social
            FROM " . self::TABELA . " c
            LEFT JOIN unidades u ON u.id = c.unidade_id
            WHERE c.situacao = 'A' AND NOT " . $this->condicao_revogada() . $filtro . "
            ORDER BY u.unidade, c.apelido, c.id")->result();
    }

    const TABELA_LOGS = 'open_finance_logs';

    private function logs_existe()
    {
        static $existe = null;
        if ($existe === null) {
            $existe = $this->db->table_exists(self::TABELA_LOGS);
        }
        return $existe;
    }

    /**
     * Condição SQL (alias c) da conta revogada e ainda não autorizada de novo: revogada pelo cliente, pela equipe ou pela
     * própria TecnoSpeed ("Conector revogado após 7 dias sem resolução"). Ao voltar a LIBERADO deixa de ser revogada.
     */
    private function condicao_revogada()
    {
        return "(IFNULL(c.situacao_banco, '') <> 'LIBERADO' AND (IFNULL(c.situacao_banco, '') IN ('REVOGADA_CLIENTE', 'REVOGADO')
                OR IFNULL(c.sinc_mensagem, '') LIKE '%revogad%'"
            . ($this->logs_existe() ? " OR EXISTS (SELECT 1 FROM " . self::TABELA_LOGS . " lr WHERE lr.conta_id = c.id AND lr.acao = 'Conexão revogada')" : '') . "))";
    }

    /**
     * Contas revogadas de todas as unidades (aba Revogado, só a equipe), com o registro da última revogação no log:
     * revogada_em, revogada_origem (TELA, API ou ROTINA = a própria TecnoSpeed), revogada_por, revogada_mensagem e
     * revogada_detalhe (resposta da TecnoSpeed em JSON).
     */
    public function revogadas()
    {
        $com_log = $this->logs_existe();
        return $this->db->query("SELECT c.id, c.unidade_id, c.apelido, c.banco, c.agencia, c.conta, c.cnpj_pagador, c.situacao, c.situacao_banco,
                c.sinc_mensagem, c.alterada_em, u.unidade, u.razao_social, "
            . ($com_log ? "l.criado_em AS revogada_em, l.origem AS revogada_origem, us.first_name AS revogada_por, l.mensagem AS revogada_mensagem, l.detalhe AS revogada_detalhe"
                : "NULL AS revogada_em, NULL AS revogada_origem, NULL AS revogada_por, NULL AS revogada_mensagem, NULL AS revogada_detalhe") . "
            FROM " . self::TABELA . " c
            LEFT JOIN unidades u ON u.id = c.unidade_id"
            . ($com_log ? "
            LEFT JOIN " . self::TABELA_LOGS . " l ON l.id = (SELECT MAX(lu.id) FROM " . self::TABELA_LOGS . " lu WHERE lu.conta_id = c.id
                AND (lu.acao = 'Conexão revogada' OR (lu.origem = 'ROTINA' AND lu.mensagem LIKE '%onector revogado%')))
            LEFT JOIN users us ON us.id = l.user_id" : '') . "
            WHERE " . $this->condicao_revogada() . "
            ORDER BY " . ($com_log ? 'l.id DESC, ' : '') . "c.id DESC")->result();
    }

    /** Contas que a rotina automática atende (ativas). */
    public function para_rotina()
    {
        return $this->db->query("SELECT * FROM " . self::TABELA . " WHERE situacao = 'A' ORDER BY id")->result();
    }

    /* ---------------------------------------------------------------------
     * Extrato
     * ------------------------------------------------------------------- */

    /**
     * Grava as transações lidas no período (novas entram; as que já existem são atualizadas: pendente que o banco lançou
     * deixa de ser pendente). $retirar_pendentes: a pendente do período que não veio mais saiu do banco e é excluída.
     * Devolve array(novas, atualizadas, retiradas).
     */
    public function gravar_transacoes($conta_id, $transacoes, $inicio, $fim, $retirar_pendentes)
    {
        $novas = 0;
        $atualizadas = 0;
        $agora = date('Y-m-d H:i:s');
        $this->db->trans_start();
        foreach ($transacoes as $t) {
            $existente = $this->db->select('id, pendente, valor, descricao')->get_where(self::TABELA_TRANSACOES, array('conta_id' => (int) $conta_id, 'chave' => $t['chave']), 1)->row();
            $campos = array('data' => $t['data'], 'tipo' => $t['tipo'], 'valor' => $t['valor'], 'descricao' => $t['descricao'],
                'documento' => $t['documento'], 'cnpj_cpf' => $t['cnpj_cpf'], 'pendente' => $t['pendente'] ? 'S' : 'N');
            if ($existente) {
                if ($existente->pendente !== $campos['pendente'] || (float) $existente->valor !== (float) $t['valor'] || $existente->descricao !== $t['descricao']) {
                    $campos['atualizada_em'] = $agora;
                    $this->db->where('id', $existente->id)->update(self::TABELA_TRANSACOES, $campos);
                    $atualizadas++;
                }
                continue;
            }
            $campos['conta_id'] = (int) $conta_id;
            $campos['chave'] = $t['chave'];
            $campos['criada_em'] = $agora;
            $this->db->insert(self::TABELA_TRANSACOES, $campos);
            $novas++;
        }
        $retiradas = 0;
        if ($retirar_pendentes) {
            // Compara aqui, e não num NOT IN com todas as chaves lidas (sem limite de páginas, a consulta ficaria enorme)
            $lidas = array();
            foreach ($transacoes as $t) {
                $lidas[$t['chave']] = true;
            }
            $sumiram = array();
            $pendentes = $this->db->select('id, chave')->get_where(self::TABELA_TRANSACOES,
                array('conta_id' => (int) $conta_id, 'pendente' => 'S', 'data >=' => $inicio, 'data <=' => $fim))->result();
            foreach ($pendentes as $p) {
                if (!isset($lidas[$p->chave])) {
                    $sumiram[] = (int) $p->id;
                }
            }
            foreach (array_chunk($sumiram, 500) as $ids) {
                $this->db->where_in('id', $ids)->delete(self::TABELA_TRANSACOES);
                $retiradas += $this->db->affected_rows();
            }
        }
        $this->db->trans_complete();
        return array('novas' => $novas, 'atualizadas' => $atualizadas, 'retiradas' => $retiradas, 'ok' => $this->db->trans_status() !== false);
    }

    public function extrato($conta_id, $inicio, $fim)
    {
        return $this->db->query("SELECT data, tipo, valor, descricao, documento, cnpj_cpf, pendente
            FROM " . self::TABELA_TRANSACOES . "
            WHERE conta_id = ? AND data BETWEEN ? AND ?
            ORDER BY data, id", array((int) $conta_id, $inicio, $fim))->result();
    }

    /* ---------------------------------------------------------------------
     * Token da API (api/open_finance/*, controllers/Open_finance_api.php): um por unidade (CNPJ)
     * ------------------------------------------------------------------- */

    const TABELA_TOKENS = 'open_finance_tokens';

    /** Motivo da última falha ao ler ou gravar o token ('' sem falha), para a tela mostrar em vez de sumir com a opção. */
    public $erro_token = '';

    /** Token da unidade; sem token, gera um quando $criar. Devolve '' sem token (ou com falha no banco: ver $erro_token). */
    public function token_da_unidade($unidade_id, $criar = true)
    {
        $this->erro_token = '';
        $q = $this->db->select('token')->get_where(self::TABELA_TOKENS, array('unidade_id' => (int) $unidade_id), 1);
        if ($q === false) {
            return $this->falha_token('ler');
        }
        $l = $q->row();
        if ($l) {
            return (string) $l->token;
        }
        return $criar ? $this->gerar_token($unidade_id) : '';
    }

    /** Gera um token novo para a unidade (o anterior para de valer). Devolve '' se o banco recusar (ver $erro_token). */
    public function gerar_token($unidade_id, $user_id = null)
    {
        $this->erro_token = '';
        $token = bin2hex(function_exists('random_bytes') ? random_bytes(24) : openssl_random_pseudo_bytes(24));
        $ok = $this->db->query("INSERT INTO " . self::TABELA_TOKENS . " (unidade_id, token, criado_em, criado_por) VALUES (?, ?, NOW(), ?)
            ON DUPLICATE KEY UPDATE token = VALUES(token), criado_em = VALUES(criado_em), criado_por = VALUES(criado_por), ultimo_uso_em = NULL",
            array((int) $unidade_id, $token, $user_id ? (int) $user_id : null));
        return $ok ? $token : $this->falha_token('gerar');
    }

    /** Registra a falha do banco no token (ex.: tabela sem o script sql/2026-12-14_open_finance_api_tokens.sql) e devolve ''. */
    private function falha_token($acao)
    {
        $erro = $this->db->error();
        log_message('error', 'Open Finance: não foi possível ' . $acao . ' o token da API: ' . (isset($erro['message']) ? $erro['message'] : ''));
        $sem_tabela = isset($erro['code']) && (int) $erro['code'] === 1146;
        $this->erro_token = $sem_tabela
            ? 'A tabela dos tokens da API não existe neste banco: aplique o script sql/2026-12-14_open_finance_api_tokens.sql.'
            : 'Não foi possível ' . $acao . ' o token da API agora. Tente novamente.';
        return '';
    }

    /** Unidade (da empresa ID_EMPRESA_OPEN_FINANCE) dona do token, ou null. Anota o uso. */
    public function unidade_do_token($token)
    {
        $token = (string) $token;
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        $l = $this->db->get_where(self::TABELA_TOKENS, array('token' => $token), 1)->row();
        if (!$l) {
            return null;
        }
        $this->db->where('id', $l->id)->update(self::TABELA_TOKENS, array('ultimo_uso_em' => date('Y-m-d H:i:s')));
        return $this->unidade($l->unidade_id);
    }

    /** Contas da unidade, ativas e inativas, sem os dados internos da rotina. */
    public function contas_para_api($unidade_id)
    {
        return $this->db->query("SELECT c.*, (SELECT MAX(t.data) FROM " . self::TABELA_TRANSACOES . " t WHERE t.conta_id = c.id) AS ultima_transacao
            FROM " . self::TABELA . " c WHERE c.unidade_id = ? ORDER BY c.situacao, c.id", array((int) $unidade_id))->result();
    }

    /* ---------------------------------------------------------------------
     * Travas nomeadas (limite de contas e rotina automática sem execução dupla)
     * ------------------------------------------------------------------- */

    public function travar($nome, $segundos = 20)
    {
        $r = $this->db->query("SELECT GET_LOCK(?, ?) AS ok", array($nome, (int) $segundos))->row();
        return $r && (int) $r->ok === 1;
    }

    public function destravar($nome)
    {
        $this->db->query("SELECT RELEASE_LOCK(?)", array($nome));
    }
}
