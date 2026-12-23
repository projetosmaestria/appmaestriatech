<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tela Open Finance: comparação das habilitações de Open Finance do MaestriaTech com os pagadores e as contas ativas
 * na TecnoSpeed, e as apurações (gravadas em open_finance_apuracoes / open_finance_apuracoes_itens).
 * A consulta parte das unidades com habilitação (pelo CNPJ): cada CNPJ é consultado como pagador na TecnoSpeed.
 *
 * Habilitação de Open Finance = habilitacoes_produto do produto ID_PRODUTO_OPEN_FINANCE; a quantidade do módulo
 * ID_MODULO_OPEN_FINANCE (campo usuarios) é o número de contas que a unidade pode ter no Open Finance.
 * - habilitações cadastradas: soma da quantidade em todas as habilitações do produto da unidade;
 * - habilitações ativas: soma só nas vigentes (status 'S' e período não encerrado, mesmo critério de Habilitacoes_model)
 *   com o módulo não bloqueado (mesmo critério da contagem de usuários na tela de habilitações).
 * A unidade é localizada pelo CNPJ (ou CPF) só com dígitos, nas unidades da empresa da sessão; unidades com o mesmo
 * documento são somadas na mesma linha.
 *
 * As apurações nunca são alteradas depois de concluídas: só a apuração em andamento (status P) muda para C ou E.
 */
class Open_finance_model extends CI_Model {

    const TABELA = 'open_finance_apuracoes';
    const TABELA_ITENS = 'open_finance_apuracoes_itens';
    // Apuração em andamento há mais tempo que isso foi interrompida (o PHP caiu no meio): passa a erro.
    const MINUTOS_APURACAO_PRESA = 15;
    const TRAVA = 'maestriatech_open_finance_apuracao';

    // Ordem de gravidade das situações (a tela usa a mesma ordem e os mesmos rótulos).
    private $situacoes = array(
        'erro' => 'Erro na consulta',
        'excedente' => 'Contas acima do habilitado',
        'nao_cadastrado' => 'Não cadastrado na TecnoSpeed',
        'pagador_inativo' => 'Pagador inativo na TecnoSpeed',
        'sobra' => 'Habilitações sem uso',
        'ok' => 'Conferido',
    );
    // Situações da primeira versão (consulta pela lista de pagadores): só aparecem em apurações antigas.
    private $situacoes_antigas = array(
        'sem_unidade' => 'Pagador sem unidade',
        'sem_habilitacao' => 'Unidade sem habilitação',
        'sem_pagador' => 'Habilitada sem pagador ativo',
    );

    // Resultado de cada unidade na apuração (cartões da aba Apuração, Excel e PDF): cada unidade entra em um só.
    private $resultados = array(
        'acima' => array('Contas acima do permitido', 'mais contas ativas do que pode ativar'),
        'sem_conta' => array('Pagando sem nenhuma conta ativa', 'com habilitação vigente e nenhuma conta ativa'),
        'pode_mais' => array('Ainda podem ativar mais', 'já têm conta ativa e sobra quantidade'),
        'em_dia' => array('Usando tudo o que contrataram', 'contas ativas = pode ativar'),
        'vencida' => array('Sem habilitação vigente', 'vencida ou bloqueada, sem conta ativa'),
        'erro' => array('De fora por erro na consulta', 'a TecnoSpeed não respondeu'),
    );

    private function empresa_id()
    {
        return (int) $this->session->userdata('empresa_id');
    }

    // Situações da consulta atual (filtro da tela). As com erro ficam na aba Erros.
    public function situacoes()
    {
        return array_diff_key($this->situacoes, array('erro' => true));
    }

    // Rótulos de todas as situações, inclusive as que só existem em apurações antigas.
    public function rotulos_situacoes()
    {
        return array_merge($this->situacoes, $this->situacoes_antigas);
    }

    /* ---------------------------------------------------------------------
     * Habilitações e comparação
     * ------------------------------------------------------------------- */

    /**
     * Habilitações de Open Finance de todas as unidades da empresa, agrupadas por documento (só dígitos).
     * Retorna array('d<documento>' => array(documento, unidades => [array(id, nome)], registros, total, ativas)).
     */
    public function habilitacoes_por_documento()
    {
        $linhas = $this->db->query("SELECT u.id, u.unidade, u.cnpj, u.cpf, u.actived,
                COUNT(DISTINCT hp.id) AS registros,
                IFNULL(SUM(hm.usuarios), 0) AS total,
                IFNULL(SUM(CASE WHEN hp.status = 'S' AND hp.periodo_fim >= CURDATE() AND hm.status <> 'B' THEN hm.usuarios ELSE 0 END), 0) AS ativas
            FROM unidades u
            LEFT JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ?
            LEFT JOIN habilitacoes_modulo hm ON hm.id_habilitacao = hp.id AND hm.id_modulo = ?
            WHERE u.empresa_id = ?
            GROUP BY u.id, u.unidade, u.cnpj, u.cpf, u.actived
            ORDER BY registros DESC, u.actived = 's' DESC, u.id",
            array(ID_PRODUTO_OPEN_FINANCE, ID_MODULO_OPEN_FINANCE, $this->empresa_id()))->result();

        $por_documento = array();
        foreach ($linhas as $l) {
            $documento = preg_replace('/\D/', '', (string) $l->cnpj);
            if (strlen($documento) !== 14) {
                $documento = preg_replace('/\D/', '', (string) $l->cpf);
                if (strlen($documento) !== 11) {
                    continue;
                }
            }
            $chave = 'd' . $documento; // prefixo: CNPJ só com dígitos viraria chave inteira no PHP
            if (!isset($por_documento[$chave])) {
                $por_documento[$chave] = array('documento' => $documento, 'unidades' => array(), 'registros' => 0, 'total' => 0, 'ativas' => 0);
            }
            $por_documento[$chave]['unidades'][] = array('id' => (int) $l->id, 'nome' => trim((string) $l->unidade));
            $por_documento[$chave]['registros'] += (int) $l->registros;
            $por_documento[$chave]['total'] += (int) $l->total;
            $por_documento[$chave]['ativas'] += (int) $l->ativas;
        }
        return $por_documento;
    }

    // Documentos (só dígitos) das unidades com alguma habilitação de Open Finance: os CNPJs consultados na TecnoSpeed.
    public function documentos_habilitados($habilitacoes)
    {
        $documentos = array();
        foreach ($habilitacoes as $h) {
            if ($h['registros'] > 0) {
                $documentos[] = $h['documento'];
            }
        }
        return $documentos;
    }

    /**
     * Linhas da comparação: uma por CNPJ com habilitação de Open Finance (vigente ou não: a unidade com a habilitação
     * vencida e conta ativa na TecnoSpeed também é divergência). $pagadores vem de Tecnospeed_open_finance::consultar().
     */
    public function montar_comparacao($habilitacoes, $pagadores)
    {
        $linhas = array();
        foreach ($habilitacoes as $chave => $h) {
            if ($h['registros'] > 0) {
                $linhas[] = $this->linha($h, isset($pagadores[$chave]) ? $pagadores[$chave] : null);
            }
        }

        $ordem = array_flip(array_keys($this->rotulos_situacoes()));
        usort($linhas, function ($a, $b) use ($ordem) {
            if ($ordem[$a['situacao']] !== $ordem[$b['situacao']]) {
                return $ordem[$a['situacao']] < $ordem[$b['situacao']] ? -1 : 1;
            }
            return strcasecmp($a['pagador'] !== '' ? $a['pagador'] : $a['unidade'], $b['pagador'] !== '' ? $b['pagador'] : $b['unidade']);
        });
        return $linhas;
    }

    private function linha($h, $p)
    {
        $nomes = array();
        foreach ($h['unidades'] as $u) {
            $nomes[] = $u['nome'];
        }
        // Sem resposta da TecnoSpeed para o CNPJ (não deveria acontecer): erro, nunca "conferido".
        if (!$p) {
            $p = array('situacao' => 'erro', 'nome' => '', 'contas' => array(), 'contas_total' => 0, 'contas_ativas' => 0,
                'erro' => 'CNPJ não consultado na TecnoSpeed.', 'detalhe' => '');
        }
        $ativo = $p['situacao'] === 'ativo';
        $linha = array(
            'documento' => (string) $h['documento'],
            'pagador' => (string) $p['nome'],
            'pagador_situacao' => (string) $p['situacao'],
            'na_tecnospeed' => $ativo,
            'unidade_id' => (int) $h['unidades'][0]['id'],
            'unidade' => implode(' / ', array_unique($nomes)),
            'unidades_qtd' => count($h['unidades']),
            'habilitacoes_registros' => (int) $h['registros'],
            'habilitacoes_total' => (int) $h['total'],
            'habilitacoes_ativas' => (int) $h['ativas'],
            // Só as contas de pagador ativo contam.
            'contas_total' => $ativo ? (int) $p['contas_total'] : 0,
            'contas_ativas' => $ativo ? (int) $p['contas_ativas'] : 0,
            'contas' => $ativo ? $p['contas'] : array(),
            // Contas bancárias ainda sem a autorização concluída: não estão ativas, mas ocupam vaga
            'contas_pendentes' => $ativo ? Tecnospeed_open_finance::contar_pendentes($p['contas']) : 0,
            // Cadastros ativos que sobram: a mesma conta bancária cadastrada mais de uma vez
            'contas_repetidas' => $ativo ? Tecnospeed_open_finance::contar_repetidas($p['contas']) : 0,
            'erro' => (string) $p['erro'],
            'detalhe' => (string) $p['detalhe'],
        );
        $linha['situacao'] = $this->situacao($linha);
        return $linha;
    }

    public function situacao($l)
    {
        if ($l['erro'] !== '') {
            return 'erro';
        }
        if (!$l['na_tecnospeed']) {
            // Sem pagador ativo e sem habilitação ativa: nada a conferir.
            if ($l['habilitacoes_ativas'] === 0) {
                return 'ok';
            }
            return $l['pagador_situacao'] === 'inativo' ? 'pagador_inativo' : 'nao_cadastrado';
        }
        if ($l['contas_ativas'] > $l['habilitacoes_ativas']) {
            return 'excedente';
        }
        if ($l['contas_ativas'] < $l['habilitacoes_ativas']) {
            return 'sobra';
        }
        return 'ok';
    }

    public function resumo($linhas)
    {
        $resumo = array('pagadores_ativos' => 0, 'unidades' => count($linhas), 'contas_ativas' => 0, 'contas_total' => 0,
            'habilitacoes_total' => 0, 'habilitacoes_ativas' => 0, 'divergencias' => 0, 'sem_unidade' => 0, 'sem_pagador' => 0, 'erros' => 0);
        foreach ($linhas as $l) {
            if ($l['na_tecnospeed']) {
                $resumo['pagadores_ativos']++;
            }
            $resumo['contas_ativas'] += $l['contas_ativas'];
            $resumo['contas_total'] += $l['contas_total'];
            $resumo['habilitacoes_total'] += $l['habilitacoes_total'];
            $resumo['habilitacoes_ativas'] += $l['habilitacoes_ativas'];
            if ($l['situacao'] !== 'ok') {
                $resumo['divergencias']++;
            }
            if ($l['situacao'] === 'nao_cadastrado' || $l['situacao'] === 'pagador_inativo') {
                $resumo['sem_pagador']++;
            }
            if ($l['situacao'] === 'erro') {
                $resumo['erros']++;
            }
        }
        return $resumo;
    }

    /* ---------------------------------------------------------------------
     * Apuração
     * ------------------------------------------------------------------- */

    // Trava do banco (vale entre requisições e servidores): impede duas apurações ao mesmo tempo.
    public function travar()
    {
        $r = $this->db->query('SELECT GET_LOCK(?, 0) AS ok', array(self::TRAVA))->row();
        return $r && (int) $r->ok === 1;
    }

    public function destravar()
    {
        $this->db->query('SELECT RELEASE_LOCK(?) AS ok', array(self::TRAVA));
    }

    // Apuração que ficou "processando" (requisição interrompida) passa a erro, para não parecer concluída nem travar a tela.
    public function encerrar_interrompidas()
    {
        $this->db->query("UPDATE " . self::TABELA . " SET status = 'E', concluida_em = NOW(),
                mensagem = 'A apuração foi interrompida antes de terminar (nenhum item foi gravado).'
            WHERE empresa_id = ? AND status = 'P' AND iniciada_em < NOW() - INTERVAL " . (int) self::MINUTOS_APURACAO_PRESA . " MINUTE",
            array($this->empresa_id()));
    }

    public function em_andamento()
    {
        return $this->db->select('id, iniciada_em, usuario')
            ->where('empresa_id', $this->empresa_id())
            ->where('status', 'P')
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get(self::TABELA)
            ->row();
    }

    // Registra o início (status P) fora de transação: se a apuração falhar, o registro fica com o erro.
    public function iniciar($user_id, $usuario)
    {
        $this->db->insert(self::TABELA, array(
            'empresa_id' => $this->empresa_id(),
            'status' => 'P',
            'iniciada_em' => date('Y-m-d H:i:s'),
            'user_id' => $user_id > 0 ? (int) $user_id : null,
            'usuario' => mb_substr((string) $usuario, 0, 150, 'UTF-8'),
        ));
        return (int) $this->db->insert_id();
    }

    public function falhar($id_apuracao, $mensagem)
    {
        $this->db->where('id', (int) $id_apuracao)
            ->where('empresa_id', $this->empresa_id())
            ->where('status', 'P')
            ->update(self::TABELA, array(
                'status' => 'E',
                'concluida_em' => date('Y-m-d H:i:s'),
                'mensagem' => mb_substr((string) $mensagem, 0, 2000, 'UTF-8'),
            ));
    }

    /**
     * Grava os itens e conclui a apuração numa transação: ou entram todos os itens e a apuração fica concluída,
     * ou nada entra (e quem chamou marca o erro). $mensagem: quem ficou de fora por erro na consulta; $erros: as linhas
     * deles, gravadas com a situação 'erro' e o motivo em contas ({"erro": "..."}), fora dos totais e das comparações.
     */
    public function concluir($id_apuracao, $linhas, $resumo, $mensagem = '', $erros = array())
    {
        $itens = array();
        foreach ($linhas as $l) {
            $contas = array();
            foreach ($l['contas'] as $c) {
                $contas[] = array('banco' => $c['banco'], 'agencia' => $c['agencia'], 'conta' => $c['conta'], 'ativa' => (bool) $c['ativa'],
                    'estado' => $c['estado']);
            }
            $itens[] = array(
                'apuracao_id' => (int) $id_apuracao,
                'documento' => $l['documento'],
                'pagador' => $l['na_tecnospeed'] ? mb_substr($l['pagador'], 0, 255, 'UTF-8') : null,
                'unidade_id' => $l['unidade_id'],
                'unidade' => $l['unidade'] !== '' ? mb_substr($l['unidade'], 0, 500, 'UTF-8') : null,
                'unidades_qtd' => (int) $l['unidades_qtd'],
                'habilitacoes_registros' => (int) $l['habilitacoes_registros'],
                'habilitacoes_total' => (int) $l['habilitacoes_total'],
                'habilitacoes_ativas' => (int) $l['habilitacoes_ativas'],
                'contas_total' => (int) $l['contas_total'],
                'contas_ativas' => (int) $l['contas_ativas'],
                'situacao' => $l['situacao'],
                'contas' => $contas ? json_encode($contas) : null,
            );
        }

        foreach ($erros as $l) {
            $itens[] = array(
                'apuracao_id' => (int) $id_apuracao,
                'documento' => $l['documento'],
                'pagador' => null,
                'unidade_id' => $l['unidade_id'],
                'unidade' => $l['unidade'] !== '' ? mb_substr($l['unidade'], 0, 500, 'UTF-8') : null,
                'unidades_qtd' => (int) $l['unidades_qtd'],
                'habilitacoes_registros' => (int) $l['habilitacoes_registros'],
                'habilitacoes_total' => (int) $l['habilitacoes_total'],
                'habilitacoes_ativas' => (int) $l['habilitacoes_ativas'],
                'contas_total' => 0,
                'contas_ativas' => 0,
                'situacao' => 'erro',
                'contas' => json_encode(array('erro' => mb_substr($l['erro'], 0, 1000, 'UTF-8'))),
            );
        }

        $this->db->trans_begin();
        $this->db->where('id', (int) $id_apuracao)
            ->where('empresa_id', $this->empresa_id())
            ->where('status', 'P')
            ->update(self::TABELA, array(
                'status' => 'C',
                'concluida_em' => date('Y-m-d H:i:s'),
                'pagadores_ativos' => (int) $resumo['pagadores_ativos'],
                'unidades' => (int) $resumo['unidades'],
                'contas_ativas' => (int) $resumo['contas_ativas'],
                'habilitacoes_total' => (int) $resumo['habilitacoes_total'],
                'habilitacoes_ativas' => (int) $resumo['habilitacoes_ativas'],
                'divergencias' => (int) $resumo['divergencias'],
                'sem_unidade' => (int) $resumo['sem_unidade'],
                'mensagem' => $mensagem !== '' ? mb_substr($mensagem, 0, 2000, 'UTF-8') : null,
            ));
        // Só a apuração ainda em andamento é concluída (nunca regrava uma apuração encerrada).
        $ok = $this->db->affected_rows() === 1;
        if ($ok && $itens) {
            $this->db->insert_batch(self::TABELA_ITENS, $itens);
        }
        if (!$ok || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->trans_commit();
        return true;
    }

    /* ---------------------------------------------------------------------
     * Histórico (só os dados gravados na apuração)
     * ------------------------------------------------------------------- */

    public function historico($inicio, $quantidade)
    {
        return $this->db->select('id, status, iniciada_em, concluida_em, usuario, pagadores_ativos, unidades, contas_ativas,
                habilitacoes_total, habilitacoes_ativas, divergencias, sem_unidade, mensagem')
            ->where('empresa_id', $this->empresa_id())
            ->order_by('id', 'DESC')
            ->limit((int) $quantidade, (int) $inicio)
            ->get(self::TABELA)
            ->result();
    }

    public function historico_total()
    {
        return (int) $this->db->where('empresa_id', $this->empresa_id())->count_all_results(self::TABELA);
    }

    public function get_apuracao($id_apuracao)
    {
        return $this->db->where('id', (int) $id_apuracao)
            ->where('empresa_id', $this->empresa_id())
            ->get(self::TABELA)
            ->row();
    }

    // $com_erros: também as unidades que ficaram de fora por erro na consulta (com o motivo em erro)
    public function itens($id_apuracao, $com_erros = false)
    {
        if (!$com_erros) {
            $this->db->where('situacao <>', 'erro');
        }
        $itens = $this->db->select('documento, pagador, unidade_id, unidade, unidades_qtd, habilitacoes_registros, habilitacoes_total,
                habilitacoes_ativas, contas_total, contas_ativas, situacao, contas')
            ->where('apuracao_id', (int) $id_apuracao)
            ->order_by('id', 'ASC')
            ->get(self::TABELA_ITENS)
            ->result_array();
        foreach ($itens as $i => $item) {
            $contas = $item['contas'] !== null ? json_decode($item['contas'], true) : array();
            $itens[$i]['erro'] = $item['situacao'] === 'erro' ? (isset($contas['erro']) ? (string) $contas['erro'] : 'Erro na consulta.') : '';
            $itens[$i]['contas'] = is_array($contas) && $item['situacao'] !== 'erro' ? $contas : array();
            $itens[$i]['na_tecnospeed'] = $item['pagador'] !== null;
            $itens[$i]['pagador'] = (string) $item['pagador'];
            $itens[$i]['unidade'] = (string) $item['unidade'];
            $itens[$i]['unidade_id'] = $item['unidade_id'] !== null ? (int) $item['unidade_id'] : null;
            foreach (array('unidades_qtd', 'habilitacoes_registros', 'habilitacoes_total', 'habilitacoes_ativas', 'contas_total', 'contas_ativas') as $campo) {
                $itens[$i][$campo] = (int) $item[$campo];
            }
        }
        return $itens;
    }

    /**
     * Uma apuração concluída para a aba Apuração, o Excel e o PDF, só com o que foi gravado: array(itens (com resultado e
     * contas_pendentes), resumo (unidades, pagadores_ativos, totais de contas, aviso e grupos => [rotulo, detalhe, quantidade])).
     */
    public function dados_apuracao($apuracao)
    {
        $itens = $this->itens($apuracao->id, true);
        $resumo = array('unidades' => count($itens), 'pagadores_ativos' => 0, 'permitidas' => 0, 'contas_ativas' => 0, 'contas_pendentes' => 0, 'aviso' => '', 'grupos' => array());
        foreach ($this->resultados as $codigo => $r) {
            $resumo['grupos'][$codigo] = array('rotulo' => $r[0], 'detalhe' => $r[1], 'quantidade' => 0);
        }
        foreach ($itens as $k => $i) {
            $itens[$k]['resultado'] = $this->resultado($i);
            $itens[$k]['contas_pendentes'] = $this->pendentes_gravadas($i['contas']);
            $resumo['grupos'][$itens[$k]['resultado']]['quantidade']++;
            $resumo['pagadores_ativos'] += $i['na_tecnospeed'] ? 1 : 0;
            $resumo['permitidas'] += $i['habilitacoes_ativas'];
            $resumo['contas_ativas'] += $i['contas_ativas'];
            $resumo['contas_pendentes'] += $itens[$k]['contas_pendentes'];
        }
        // Apurações antigas não gravavam as unidades com erro, só o texto
        if (!$resumo['grupos']['erro']['quantidade'] && $apuracao->mensagem) {
            $resumo['aviso'] = (string) $apuracao->mensagem;
        }
        return array('itens' => $itens, 'resumo' => $resumo);
    }

    private function resultado($i)
    {
        if ($i['situacao'] === 'erro') {
            return 'erro';
        }
        if ($i['contas_ativas'] > $i['habilitacoes_ativas']) {
            return 'acima';
        }
        if ($i['habilitacoes_ativas'] === 0) {
            return 'vencida';
        }
        if ($i['contas_ativas'] === 0) {
            return 'sem_conta';
        }
        return $i['contas_ativas'] < $i['habilitacoes_ativas'] ? 'pode_mais' : 'em_dia';
    }

    // Contas bancárias pendentes entre as gravadas (as apurações antigas não têm o estado: zero)
    private function pendentes_gravadas($contas)
    {
        $this->load->library('tecnospeed_open_finance');
        foreach ($contas as $k => $c) {
            $contas[$k]['estado'] = isset($c['estado']) ? $c['estado'] : ($c['ativa'] ? 'ativa' : 'desligada');
            $contas[$k]['ligada'] = $contas[$k]['estado'] !== 'desligada';
        }
        return Tecnospeed_open_finance::contar_pendentes(Tecnospeed_open_finance::marcar_repetidas($contas));
    }

    /**
     * Comparação de duas apurações concluídas pelos itens gravados (documento como chave).
     * $base é a mais antiga e $atual a mais nova; tipo: novo, removido, alterado ou igual.
     */
    public function comparar($itens_base, $itens_atual)
    {
        $base = array();
        foreach ($itens_base as $item) {
            $base['d' . $item['documento']] = $item;
        }
        $atual = array();
        foreach ($itens_atual as $item) {
            $atual['d' . $item['documento']] = $item;
        }

        $linhas = array();
        $campos = array('habilitacoes_ativas', 'contas_ativas');
        foreach (array_unique(array_merge(array_keys($base), array_keys($atual))) as $chave) {
            $a = isset($base[$chave]) ? $base[$chave] : null;
            $b = isset($atual[$chave]) ? $atual[$chave] : null;
            $ref = $b ? $b : $a;
            $linha = array(
                'documento' => $ref['documento'],
                'pagador' => $b && $b['pagador'] !== '' ? $b['pagador'] : ($a ? $a['pagador'] : ''),
                'unidade' => $b && $b['unidade'] !== '' ? $b['unidade'] : ($a ? $a['unidade'] : ''),
                'situacao_base' => $a ? $a['situacao'] : null,
                'situacao_atual' => $b ? $b['situacao'] : null,
            );
            $mudou = false;
            foreach ($campos as $campo) {
                $linha[$campo . '_base'] = $a ? (int) $a[$campo] : null;
                $linha[$campo . '_atual'] = $b ? (int) $b[$campo] : null;
                $linha[$campo . '_diferenca'] = ($b ? (int) $b[$campo] : 0) - ($a ? (int) $a[$campo] : 0);
                if ($linha[$campo . '_diferenca'] !== 0) {
                    $mudou = true;
                }
            }
            if (!$a) {
                $linha['tipo'] = 'novo';
            } elseif (!$b) {
                $linha['tipo'] = 'removido';
            } elseif ($mudou || $a['situacao'] !== $b['situacao'] || $a['na_tecnospeed'] !== $b['na_tecnospeed']) {
                $linha['tipo'] = 'alterado';
            } else {
                $linha['tipo'] = 'igual';
            }
            $linhas[] = $linha;
        }

        $ordem = array('novo' => 0, 'removido' => 1, 'alterado' => 2, 'igual' => 3);
        usort($linhas, function ($x, $y) use ($ordem) {
            if ($ordem[$x['tipo']] !== $ordem[$y['tipo']]) {
                return $ordem[$x['tipo']] < $ordem[$y['tipo']] ? -1 : 1;
            }
            return strcasecmp($x['pagador'] !== '' ? $x['pagador'] : $x['unidade'], $y['pagador'] !== '' ? $y['pagador'] : $y['unidade']);
        });
        return $linhas;
    }
}
