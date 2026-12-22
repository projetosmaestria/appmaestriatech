<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Log do Open Finance do MaestriaTech (chamado 52445, tabela open_finance_logs: sql/2026-12-15_open_finance_logs.sql).
 *
 * Quem grava: a API do Open Finance (Open_finance_api, cada resposta), a TecnoSpeed (Tecnospeed_open_finance::requisitar)
 * e a rotina automática (Open_finance_xkey::rotina, quando a situação da conta muda ou dá erro). O contexto (origem,
 * unidade, conta, titular) é de quem começou a ação e vale para as chamadas à TecnoSpeed feitas dentro dela.
 * Consulta: Extrato_bancario::logs (tela do extrato do endpoint, aba Logs; só admin e a equipe da MaestriaTech).
 *
 * Nunca grava token nem credenciais. Falha ao gravar o log não interrompe a operação (só vai para o log do PHP).
 */
class Open_finance_log {

    const TABELA = 'open_finance_logs';
    const DETALHE_MAXIMO = 20000;
    const DIAS_GUARDADOS = 120;

    private static $contexto = array();
    private static $tabela_existe = null;

    private $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->database();
    }

    /** Acrescenta ao contexto (origem, unidade_id, conta_id, documento, user_id). null apaga a chave. */
    public function contexto($dados)
    {
        foreach ((array) $dados as $k => $v) {
            if ($v === null) {
                unset(self::$contexto[$k]);
            } else {
                self::$contexto[$k] = $v;
            }
        }
    }

    public function origem()
    {
        if (!empty(self::$contexto['origem'])) {
            return self::$contexto['origem'];
        }
        return is_cli() ? 'ROTINA' : 'TELA';
    }

    /**
     * Grava uma linha: acao, mensagem, sucesso (bool), http_status, detalhe (array ou texto), duracao_ms e, se vierem,
     * origem/unidade_id/conta_id/documento (senão os do contexto).
     */
    public function registrar($d)
    {
        if (!$this->tabela()) {
            return;
        }
        $c = self::$contexto;
        $pega = function ($k) use ($d, $c) {
            if (array_key_exists($k, $d) && $d[$k] !== null && $d[$k] !== '') {
                return $d[$k];
            }
            return isset($c[$k]) && $c[$k] !== '' ? $c[$k] : null;
        };
        $detalhe = isset($d['detalhe']) ? $d['detalhe'] : null;
        if ($detalhe !== null && !is_string($detalhe)) {
            $detalhe = json_encode($detalhe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (defined('JSON_PARTIAL_OUTPUT_ON_ERROR') ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0));
        }
        if ($detalhe !== null && strlen($detalhe) > self::DETALHE_MAXIMO) {
            $detalhe = mb_strcut($detalhe, 0, self::DETALHE_MAXIMO, 'UTF-8') . '... (cortado)';
        }
        $user_id = $pega('user_id');
        if ($user_id === null && !is_cli() && isset($this->CI->session)) {
            $user_id = $this->CI->session->userdata('user_id') ?: null;
        }
        $documento = $pega('documento');
        $linha = array(
            'criado_em' => date('Y-m-d H:i:s'),
            'origem' => isset($d['origem']) ? $d['origem'] : $this->origem(),
            'acao' => mb_substr((string) $d['acao'], 0, 150, 'UTF-8'),
            'sucesso' => !isset($d['sucesso']) || $d['sucesso'] ? 'S' : 'N',
            'http_status' => isset($d['http_status']) && $d['http_status'] !== '' ? (int) $d['http_status'] : null,
            'unidade_id' => $pega('unidade_id') !== null ? (int) $pega('unidade_id') : null,
            'conta_id' => $pega('conta_id') !== null ? (int) $pega('conta_id') : null,
            'documento' => $documento !== null ? substr(preg_replace('/\D/', '', (string) $documento), 0, 14) : null,
            'mensagem' => mb_substr((string) (isset($d['mensagem']) ? $d['mensagem'] : ''), 0, 500, 'UTF-8'),
            'detalhe' => $detalhe,
            'ip' => is_cli() ? null : $this->CI->input->ip_address(),
            'user_id' => $user_id !== null ? (int) $user_id : null,
            'duracao_ms' => isset($d['duracao_ms']) ? (int) $d['duracao_ms'] : null,
        );
        $this->sem_erro_na_tela(function ($db) use ($linha) {
            if (!$db->insert(Open_finance_log::TABELA, $linha)) {
                $e = $db->error();
                log_message('error', 'Open Finance: não gravou o log (' . $e['message'] . ').');
            }
        });
    }

    /** Última mensagem gravada da conta pela origem (a rotina só grava quando muda). */
    public function ultima_mensagem($conta_id, $origem)
    {
        if (!$this->tabela()) {
            return null;
        }
        $l = $this->CI->db->select('mensagem')->where(array('conta_id' => (int) $conta_id, 'origem' => $origem))
            ->order_by('id', 'DESC')->limit(1)->get(self::TABELA)->row();
        return $l ? (string) $l->mensagem : null;
    }

    /** Apaga os logs com mais de DIAS_GUARDADOS dias, menos as revogações (aba Revogado). Devolve quantos. */
    public function limpar_antigos()
    {
        if (!$this->tabela()) {
            return 0;
        }
        $total = 0;
        $limite = date('Y-m-d H:i:s', strtotime('-' . self::DIAS_GUARDADOS . ' days'));
        $this->sem_erro_na_tela(function ($db) use ($limite, &$total) {
            $db->where('criado_em <', $limite)->where('acao <>', 'Conexão revogada')->delete(Open_finance_log::TABELA);
            $total = (int) $db->affected_rows();
        });
        return $total;
    }

    /**
     * Lista para a tela. Filtros: data_de, data_ate (AAAA-MM-DD), origem, so_erros, busca (CNPJ/CPF, conta, unidade ou
     * texto da mensagem/ação), conta_id. Sem o detalhe (ver detalhe()).
     */
    public function listar($f, $inicio, $limite)
    {
        $this->filtrar($f);
        $this->CI->db->select('l.id, l.criado_em, l.origem, l.acao, l.sucesso, l.http_status, l.unidade_id, l.conta_id, l.documento, l.mensagem, l.ip, l.duracao_ms,
                u.unidade AS unidade_nome, c.banco, c.agencia, c.conta, c.apelido, us.first_name AS usuario', false)
            ->order_by('l.id', 'DESC')->limit((int) $limite, (int) $inicio);
        return $this->CI->db->get()->result();
    }

    public function total($f)
    {
        $this->filtrar($f);
        return (int) $this->CI->db->count_all_results();
    }

    public function detalhe($id)
    {
        $this->filtrar(array());
        $this->CI->db->select('l.*, u.unidade AS unidade_nome, c.banco, c.agencia, c.conta, c.apelido, us.first_name AS usuario', false)
            ->where('l.id', (int) $id)->limit(1);
        return $this->CI->db->get()->row();
    }

    /**
     * Execuções da rotina gravadas em application/logs/cron_open_finance.log (cron/executar.php), da mais nova para a mais
     * antiga: id (cronAAAAMMDDHHMMSS), criado_em, sucesso, mensagem e detalhe (saída da execução). A tabela só recebe a
     * rotina quando a situação muda; aqui aparece cada execução, inclusive a que não teve nada a fazer.
     * Filtros: data_de, data_ate, so_erros e busca (texto da saída). null = o arquivo não existe ou não pode ser lido.
     */
    public function execucoes($f, $arquivo = null)
    {
        $arquivo = $arquivo ?: APPPATH . 'logs/cron_open_finance.log';
        $texto = '';
        $leu = false;
        // O .1 é o arquivo anterior, trocado quando passa de 5 MB
        foreach (array($arquivo . '.1', $arquivo) as $a) {
            $parte = is_file($a) && is_readable($a) ? @file_get_contents($a) : false;
            if ($parte !== false) {
                $texto .= rtrim($parte) . "\n";
                $leu = true;
            }
        }
        if (!$leu) {
            return null;
        }
        $busca = isset($f['busca']) ? trim((string) $f['busca']) : '';
        $partes = preg_split('/^== (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) open_finance[ \t]*\r?$/m', $texto, -1, PREG_SPLIT_DELIM_CAPTURE);
        $lista = array();
        for ($i = 1; $i + 1 < count($partes); $i += 2) {
            $em = $partes[$i];
            $dia = substr($em, 0, 10);
            if ((!empty($f['data_de']) && $dia < $f['data_de']) || (!empty($f['data_ate']) && $dia > $f['data_ate'])) {
                continue;
            }
            $saida = trim($partes[$i + 1]);
            $erro = (bool) preg_match('/\): erro:|PHP Error was encountered|Database Error|Fatal error|Parse error|Uncaught/i', $saida);
            if ((!empty($f['so_erros']) && !$erro) || ($busca !== '' && mb_stripos($saida, $busca, 0, 'UTF-8') === false)) {
                continue;
            }
            // Na lista, sem a data repetida em cada linha
            $resumo = trim(preg_replace(array('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} /m', '/\s*\n\s*/'), array('', ' | '), strip_tags($saida)));
            $lista[] = (object) array(
                'id' => 'cron' . preg_replace('/\D/', '', $em),
                'criado_em' => $em,
                'sucesso' => $erro ? 'N' : 'S',
                'mensagem' => $resumo === '' ? 'Nada a fazer nesta execução.' : mb_substr($resumo, 0, 500, 'UTF-8'),
                'detalhe' => $saida === '' ? '' : mb_strcut($saida, 0, self::DETALHE_MAXIMO, 'UTF-8'),
            );
        }
        return array_reverse($lista);
    }

    public function tabela()
    {
        if (self::$tabela_existe === null) {
            self::$tabela_existe = $this->CI->db->table_exists(self::TABELA);
        }
        return self::$tabela_existe;
    }

    private function filtrar($f)
    {
        $db = $this->CI->db;
        $db->from(self::TABELA . ' l')
            ->join('unidades u', 'u.id = l.unidade_id', 'left')
            ->join('open_finance_contas c', 'c.id = l.conta_id', 'left')
            ->join('users us', 'us.id = l.user_id', 'left');
        if (!empty($f['data_de'])) {
            $db->where('l.criado_em >=', $f['data_de'] . ' 00:00:00');
        }
        if (!empty($f['data_ate'])) {
            $db->where('l.criado_em <=', $f['data_ate'] . ' 23:59:59');
        }
        if (!empty($f['origem'])) {
            $db->where('l.origem', $f['origem']);
        }
        if (!empty($f['so_erros'])) {
            $db->where('l.sucesso', 'N');
        }
        if (!empty($f['conta_id'])) {
            $db->where('l.conta_id', (int) $f['conta_id']);
        }
        $busca = isset($f['busca']) ? trim((string) $f['busca']) : '';
        if ($busca !== '') {
            $digitos = preg_replace('/\D/', '', $busca);
            $db->group_start()
                ->like('l.mensagem', $busca)
                ->or_like('l.acao', $busca)
                ->or_like('u.unidade', $busca)
                ->or_like('c.apelido', $busca);
            if (strlen($digitos) >= 3) {
                $db->or_like('l.documento', $digitos)->or_like('c.conta', $digitos);
            }
            $db->group_end();
        }
    }

    // Erro de banco no log não pode virar a página de erro do CodeIgniter no meio da operação.
    private function sem_erro_na_tela($acao)
    {
        $db = $this->CI->db;
        $debug = $db->db_debug;
        $db->db_debug = false;
        try {
            $acao($db);
        } catch (Exception $e) {
            log_message('error', 'Open Finance: falha no log (' . $e->getMessage() . ').');
        } finally {
            $db->db_debug = $debug;
        }
    }
}
