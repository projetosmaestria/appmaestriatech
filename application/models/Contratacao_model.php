<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Contratação de produtos pelo cliente (controllers/Contratacao.php), sem sessão do portal: a empresa e o cliente vêm
 * do token da filial (unidades.token_contratacao_hash).
 *
 * Produto contratável = produtos.contratavel 'S', ativo e que não seja o do sistema (produtos.instala_sistema 'S').
 * Contratar grava uma habilitação (habilitacoes_produto) de 12 meses a partir de hoje com os valores contratados, mais os
 * módulos ativos do produto como Liberado (L), tudo numa transação que trava a filial para duas contratações simultâneas
 * não criarem duas habilitações.
 * Colunas criadas por sql/2026-12-16_contratacao_produtos.sql.
 */
class Contratacao_model extends CI_Model
{
    const MESES_VIGENCIA = 12;
    const DIAS_ALERTA = 30;
    const PREFIXO_TOKEN = 'ct_';

    private $sql_cnpj = "REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '')";

    public function disponivel()
    {
        return $this->db->field_exists('contratavel', 'produtos')
            && $this->db->field_exists('token_contratacao_hash', 'unidades')
            && $this->db->field_exists('origem', 'habilitacoes_produto');
    }

    /* ---------------------------------------------------------------------
     * Token da filial
     * ------------------------------------------------------------------- */

    public function hash_token($token)
    {
        return hash('sha256', (string) $token);
    }

    // Gera o token da filial (substitui o anterior) e devolve o token completo, que só existe aqui; false se não houver bytes seguros.
    public function gerar_token($unidade_id, $empresa_id)
    {
        $bytes = false;
        if (function_exists('random_bytes')) {
            try { $bytes = random_bytes(24); } catch (Exception $e) { $bytes = false; }
        }
        if ($bytes === false && function_exists('openssl_random_pseudo_bytes')) {
            $forte = false;
            $tmp = openssl_random_pseudo_bytes(24, $forte);
            if ($tmp !== false && $forte) {
                $bytes = $tmp;
            }
        }
        if ($bytes === false) {
            return false;
        }
        $token = self::PREFIXO_TOKEN . bin2hex($bytes);
        $this->db->where('id', (int) $unidade_id)->where('empresa_id', (int) $empresa_id)->update('unidades', array(
            'token_contratacao_hash' => $this->hash_token($token),
            'token_contratacao_prefixo' => substr($token, 0, 8),
            'token_contratacao_em' => date('Y-m-d H:i:s'),
        ));
        return $this->db->affected_rows() > 0 ? $token : false;
    }

    public function revogar_token($unidade_id, $empresa_id)
    {
        $this->db->where('id', (int) $unidade_id)->where('empresa_id', (int) $empresa_id)->update('unidades', array(
            'token_contratacao_hash' => null,
            'token_contratacao_prefixo' => null,
            'token_contratacao_em' => null,
        ));
        return $this->db->affected_rows() > 0;
    }

    // Dados do token da filial para a tela (sem o hash): prefixo e quando foi gerado; null se não houver.
    public function token_da_unidade($unidade_id, $empresa_id)
    {
        if (!$this->db->field_exists('token_contratacao_hash', 'unidades')) {
            return null;
        }
        $linha = $this->db->select('token_contratacao_prefixo AS prefixo, token_contratacao_em AS gerado_em')
            ->where('id', (int) $unidade_id)->where('empresa_id', (int) $empresa_id)
            ->where('token_contratacao_hash IS NOT NULL', null, false)
            ->get('unidades')->row();
        return $linha ?: null;
    }

    // A filial dona do token, conferindo o CNPJ (só dígitos); null se o par CNPJ/token não existir.
    public function cliente_por_token($cnpj, $token)
    {
        $token = trim((string) $token);
        if ($token === '' || strlen($cnpj) !== 14) {
            return null;
        }
        return $this->db->query("SELECT u.id, u.empresa_id, u.unidade, u.razao_social, u.cnpj, u.email, u.gestor
                FROM unidades u
                WHERE u.token_contratacao_hash = ? AND {$this->sql_cnpj} = ? AND u.actived <> 'n'
                LIMIT 1", array($this->hash_token($token), $cnpj))->row() ?: null;
    }

    /* ---------------------------------------------------------------------
     * Listagem para o cliente
     * ------------------------------------------------------------------- */

    private function situacao_sql($alias = 'hp')
    {
        $alerta = (int) self::DIAS_ALERTA;
        return "CASE WHEN {$alias}.status = 'N' THEN 'desabilitada'
                     WHEN {$alias}.periodo_fim < CURDATE() THEN 'vencida'
                     WHEN {$alias}.periodo_fim <= CURDATE() + INTERVAL {$alerta} DAY THEN 'vencendo'
                     ELSE 'vigente' END";
    }

    private function valores($licenca, $manutencao, $implantacao)
    {
        return array(
            'licenca' => round((float) $licenca, 2),
            'manutencao' => round((float) $manutencao, 2),
            'implantacao' => round((float) $implantacao, 2),
        );
    }

    // Módulos ativos de cada produto: [id_produto => [[id, nome], ...]].
    private function modulos_dos_produtos($ids)
    {
        $por_produto = array();
        if (!$ids) {
            return $por_produto;
        }
        foreach ($this->db->select('m.id, m.id_produto, m.nome')->where_in('m.id_produto', array_map('intval', $ids))
            ->where('m.status', 'S')->order_by('m.nome')->get('modulos m')->result() as $modulo) {
            $por_produto[(int) $modulo->id_produto][] = array('id' => (int) $modulo->id, 'nome' => $modulo->nome);
        }
        return $por_produto;
    }

    // habilitados (tudo que a filial já teve, com a situação) e contrataveis (o que ela pode contratar agora, com os valores).
    public function listar($cliente)
    {
        $situacao = $this->situacao_sql('hp');
        $linhas = $this->db->query("SELECT hp.id, hp.id_produto, hp.periodo_inicio, hp.periodo_fim, hp.status, hp.demonstracao, hp.origem,
                hp.valor_licenca, hp.valor_manutencao, hp.valor_implantacao, p.nome AS produto, p.aplicacao,
                DATEDIFF(hp.periodo_fim, CURDATE()) AS dias_restantes, $situacao AS situacao
            FROM habilitacoes_produto hp
            JOIN produtos p ON p.id = hp.id_produto
            WHERE hp.id_cliente = ?
            ORDER BY FIELD(situacao, 'vencendo', 'vigente', 'vencida', 'desabilitada'), p.nome, hp.periodo_fim DESC", array((int) $cliente->id))->result();

        $ids_hab = array();
        $ids_produto = array();
        foreach ($linhas as $linha) {
            $ids_hab[] = (int) $linha->id;
            $ids_produto[] = (int) $linha->id_produto;
        }
        $modulos = $this->modulos_dos_produtos(array_unique($ids_produto));
        $status_modulo = array();
        if ($ids_hab) {
            foreach ($this->db->select('id_habilitacao, id_modulo, status')->where_in('id_habilitacao', $ids_hab)->get('habilitacoes_modulo')->result() as $hm) {
                $status_modulo[(int) $hm->id_habilitacao][(int) $hm->id_modulo] = $hm->status;
            }
        }

        $habilitados = array();
        $estado = array(); // por produto: 'habilitado' (vigente/vencendo), 'desabilitado' (a mais recente foi desabilitada) ou 'vencido'
        foreach ($linhas as $linha) {
            $lista_modulos = array();
            foreach (isset($modulos[(int) $linha->id_produto]) ? $modulos[(int) $linha->id_produto] : array() as $modulo) {
                $lista_modulos[] = array(
                    'id' => $modulo['id'],
                    'nome' => $modulo['nome'],
                    'status' => isset($status_modulo[(int) $linha->id][$modulo['id']]) ? $status_modulo[(int) $linha->id][$modulo['id']] : 'B',
                );
            }
            $habilitados[] = array(
                'habilitacao_id' => (int) $linha->id,
                'produto_id' => (int) $linha->id_produto,
                'produto' => $linha->produto,
                'aplicacao' => $linha->aplicacao,
                'situacao' => $linha->situacao,
                'inicio' => $linha->periodo_inicio,
                'fim' => $linha->periodo_fim,
                'dias_restantes' => (int) $linha->dias_restantes,
                'demonstracao' => $linha->demonstracao === 'S',
                'origem' => $linha->origem === 'C' ? 'cliente' : 'equipe',
                'valores' => $linha->valor_licenca === null && $linha->valor_manutencao === null && $linha->valor_implantacao === null
                    ? null : $this->valores($linha->valor_licenca, $linha->valor_manutencao, $linha->valor_implantacao),
                'modulos' => $lista_modulos,
            );
            $id_produto = (int) $linha->id_produto;
            if ($linha->situacao === 'vigente' || $linha->situacao === 'vencendo') {
                $estado[$id_produto] = 'habilitado';
            }
        }
        // A mais recente de cada produto (maior id) decide o bloqueio "desabilitada pela equipe".
        $mais_recente = array();
        foreach ($linhas as $linha) {
            $id_produto = (int) $linha->id_produto;
            if (!isset($mais_recente[$id_produto]) || (int) $linha->id > $mais_recente[$id_produto]['id']) {
                $mais_recente[$id_produto] = array('id' => (int) $linha->id, 'situacao' => $linha->situacao);
            }
        }
        foreach ($mais_recente as $id_produto => $info) {
            if (!isset($estado[$id_produto])) {
                $estado[$id_produto] = $info['situacao'] === 'desabilitada' ? 'desabilitado' : 'vencido';
            }
        }

        $contrataveis = array();
        $produtos = $this->produtos_contrataveis($cliente->empresa_id);
        $modulos_prod = $this->modulos_dos_produtos(array_map(function ($p) { return $p->id; }, $produtos));
        foreach ($produtos as $produto) {
            $id_produto = (int) $produto->id;
            if (isset($estado[$id_produto]) && $estado[$id_produto] !== 'vencido') {
                continue;
            }
            $contrataveis[] = array(
                'produto_id' => $id_produto,
                'nome' => $produto->nome,
                'aplicacao' => $produto->aplicacao,
                'descricao' => (string) $produto->descricao,
                'renovacao' => isset($estado[$id_produto]),
                'vigencia_meses' => self::MESES_VIGENCIA,
                'valores' => $this->valores($produto->valor_licenca, $produto->valor_manutencao, $produto->valor_implantacao),
                'modulos' => isset($modulos_prod[$id_produto]) ? $modulos_prod[$id_produto] : array(),
            );
        }
        return array('habilitados' => $habilitados, 'contrataveis' => $contrataveis);
    }

    // Produtos ativos, contratáveis e que não são o do sistema.
    public function produtos_contrataveis($empresa_id)
    {
        return $this->db->select('p.id, p.nome, p.aplicacao, p.descricao, p.valor_licenca, p.valor_manutencao, p.valor_implantacao')
            ->where('p.empresa_id', (int) $empresa_id)->where('p.status', 'S')->where('p.contratavel', 'S')->where('p.instala_sistema <>', 'S')
            ->order_by('p.nome')->get('produtos p')->result();
    }

    /* ---------------------------------------------------------------------
     * Contratação
     * ------------------------------------------------------------------- */

    private function erro($status, $codigo, $mensagem, $extra = array())
    {
        return array_merge(array('ok' => false, 'status' => $status, 'codigo' => $codigo, 'mensagem' => $mensagem), $extra);
    }

    /**
     * Contrata o produto para a filial. $valores_vistos = ['licenca', 'manutencao', 'implantacao'] ou null (obrigatório: o cliente
     * só paga o que viu). Devolve ['ok' => true, 'habilitacao' => [...], 'produto' => obj] ou ['ok' => false, 'status', 'codigo', 'mensagem'].
     */
    public function contratar($cliente, $id_produto, $valores_vistos, $contratante_nome, $contratante_email)
    {
        $produto = $this->db->where('id', (int) $id_produto)->where('empresa_id', (int) $cliente->empresa_id)->get('produtos')->row();
        if (!$produto) {
            return $this->erro(404, 'produto_nao_encontrado', 'Produto não encontrado.');
        }
        if ($produto->status !== 'S' || $produto->contratavel !== 'S' || $produto->instala_sistema === 'S') {
            return $this->erro(403, 'produto_nao_contratavel', 'Este produto não pode ser contratado pelo cliente.');
        }
        $atuais = $this->valores($produto->valor_licenca, $produto->valor_manutencao, $produto->valor_implantacao);
        if (!is_array($valores_vistos)
            || round((float) $valores_vistos['licenca'], 2) !== $atuais['licenca']
            || round((float) $valores_vistos['manutencao'], 2) !== $atuais['manutencao']
            || round((float) $valores_vistos['implantacao'], 2) !== $atuais['implantacao']) {
            return $this->erro(409, 'valores_alterados', 'Os valores informados diferem dos valores atuais do produto. Consulte a lista de produtos e confirme os novos valores.', array('valores' => $atuais));
        }

        $agora = date('Y-m-d H:i:s');
        $inicio = date('Y-m-d');
        $fim = date('Y-m-d', strtotime('+' . (int) self::MESES_VIGENCIA . ' months'));

        $this->db->trans_start();
        // Trava a filial: contratações simultâneas passam uma de cada vez e a segunda já enxerga a habilitação da primeira.
        $this->db->query('SELECT id FROM unidades WHERE id = ? FOR UPDATE', array((int) $cliente->id));

        $existente = $this->db->query("SELECT hp.id, hp.status, hp.periodo_fim FROM habilitacoes_produto hp
                WHERE hp.id_cliente = ? AND hp.id_produto = ? ORDER BY hp.id DESC", array((int) $cliente->id, (int) $produto->id))->result();
        $renovacao = false;
        foreach ($existente as $i => $hab) {
            if ($hab->status === 'S' && $hab->periodo_fim >= $inicio) {
                $this->db->trans_complete();
                return $this->erro(409, 'ja_habilitado', 'Este produto já está habilitado para a filial até ' . date('d/m/Y', strtotime($hab->periodo_fim)) . '.');
            }
            if ($i === 0 && $hab->status === 'N') {
                $this->db->trans_complete();
                return $this->erro(409, 'desabilitado_pela_equipe', 'Este produto foi desabilitado pela MaestriaTech para a filial. Entre em contato com o suporte.');
            }
            $renovacao = true;
        }

        $this->db->insert('habilitacoes_produto', array(
            'id_produto' => (int) $produto->id,
            'id_cliente' => (int) $cliente->id,
            'periodo_inicio' => $inicio,
            'periodo_fim' => $fim,
            'status' => 'S',
            'demonstracao' => 'N',
            'contrato_sax' => null,
            'valor_licenca' => $atuais['licenca'],
            'valor_manutencao' => $atuais['manutencao'],
            'valor_implantacao' => $atuais['implantacao'],
            'origem' => 'C',
            'contratado_por' => $contratante_nome !== '' ? $contratante_nome : null,
            'contratado_email' => $contratante_email !== '' ? $contratante_email : null,
            'data_cadastro' => $agora,
            'cadastrado_por' => null,
        ));
        $id_habilitacao = (int) $this->db->insert_id();

        $modulos = $this->modulos_dos_produtos(array((int) $produto->id));
        foreach (isset($modulos[(int) $produto->id]) ? $modulos[(int) $produto->id] : array() as $modulo) {
            $this->db->insert('habilitacoes_modulo', array(
                'id_habilitacao' => $id_habilitacao,
                'id_modulo' => $modulo['id'],
                'usuarios' => 0,
                'status' => 'L',
                'data_cadastro' => $agora,
                'cadastrado_por' => null,
            ));
        }

        $this->db->insert('auditorias', array(
            'controlador' => 'contratacao',
            'metodo' => $renovacao ? 'renovar_produto' : 'contratar_produto',
            'obs' => 'id=' . $id_habilitacao . ',id_produto=' . (int) $produto->id . ',id_cliente=' . (int) $cliente->id . ',periodo=' . $inicio . '..' . $fim
                . ',licenca=' . $atuais['licenca'] . ',manutencao=' . $atuais['manutencao'] . ',implantacao=' . $atuais['implantacao']
                . ',contratante=' . substr($contratante_nome . ' <' . $contratante_email . '>', 0, 150),
            'empresa_id' => (int) $cliente->empresa_id,
            'user_id' => null,
        ));
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return $this->erro(500, 'erro_ao_gravar', 'Não foi possível registrar a contratação. Tente novamente.');
        }
        return array(
            'ok' => true,
            'produto' => $produto,
            'habilitacao' => array(
                'habilitacao_id' => $id_habilitacao,
                'produto_id' => (int) $produto->id,
                'produto' => $produto->nome,
                'situacao' => 'vigente',
                'inicio' => $inicio,
                'fim' => $fim,
                'renovacao' => $renovacao,
                'valores' => $atuais,
                'modulos' => isset($modulos[(int) $produto->id]) ? $modulos[(int) $produto->id] : array(),
            ),
        );
    }

    /* ---------------------------------------------------------------------
     * Acesso administrativo
     * ------------------------------------------------------------------- */

    // Usuário ativo do grupo admin (admin_preferences.grupo_admin) de uma empresa dele. Devolve {id, empresa_id} ou null.
    public function admin_por_email($email, $empresa_id = 0)
    {
        $filtro = $empresa_id > 0 ? ' AND ap.empresa_id = ' . (int) $empresa_id : '';
        return $this->db->query("SELECT u.id, ap.empresa_id
                FROM users u
                JOIN users_groups ug ON ug.user_id = u.id
                JOIN admin_preferences ap ON ap.grupo_admin = ug.group_id
                JOIN empresas_users eu ON eu.user_id = u.id AND eu.empresa_id = ap.empresa_id
                WHERE u.email = ? AND u.active = 1 $filtro
                ORDER BY ap.empresa_id
                LIMIT 1", array($email))->row() ?: null;
    }

    /**
     * Clientes (filiais) com produtos habilitados, com valores e vigência. $filtros: situacao (array), produto_id, origem ('C'|'M').
     * Devolve ['total' => clientes, 'clientes' => [...]] da página pedida.
     */
    public function clientes_com_produtos($empresa_id, $filtros, $pagina, $por_pagina)
    {
        $where = 'u.empresa_id = ?';
        $params = array((int) $empresa_id);
        $situacao = $this->situacao_sql('hp');
        if (!empty($filtros['situacao'])) {
            $where .= " AND ($situacao) IN (" . implode(',', array_fill(0, count($filtros['situacao']), '?')) . ')';
            $params = array_merge($params, $filtros['situacao']);
        }
        if (!empty($filtros['produto_id'])) {
            $where .= ' AND hp.id_produto = ?';
            $params[] = (int) $filtros['produto_id'];
        }
        if (!empty($filtros['origem'])) {
            $where .= ' AND hp.origem = ?';
            $params[] = $filtros['origem'];
        }
        $de = 'FROM habilitacoes_produto hp JOIN unidades u ON u.id = hp.id_cliente JOIN produtos p ON p.id = hp.id_produto';

        $total = (int) $this->db->query("SELECT COUNT(DISTINCT u.id) AS total $de WHERE $where", $params)->row()->total;
        $ids = array();
        foreach ($this->db->query("SELECT u.id, MIN(u.unidade) AS unidade $de WHERE $where GROUP BY u.id ORDER BY unidade, u.id LIMIT " . (int) $por_pagina . ' OFFSET ' . (int) (($pagina - 1) * $por_pagina), $params)->result() as $linha) {
            $ids[] = (int) $linha->id;
        }
        if (!$ids) {
            return array('total' => $total, 'clientes' => array());
        }

        $in = implode(',', $ids);
        $linhas = $this->db->query("SELECT hp.id, hp.id_cliente, hp.id_produto, hp.periodo_inicio, hp.periodo_fim, hp.status, hp.demonstracao, hp.contrato_sax,
                hp.origem, hp.valor_licenca, hp.valor_manutencao, hp.valor_implantacao, hp.contratado_por, hp.contratado_email, hp.data_cadastro,
                p.nome AS produto, p.aplicacao, p.valor_licenca AS tab_licenca, p.valor_manutencao AS tab_manutencao, p.valor_implantacao AS tab_implantacao,
                u.unidade, u.razao_social, u.cnpj, u.email, u.gestor,
                DATEDIFF(hp.periodo_fim, CURDATE()) AS dias_restantes, $situacao AS situacao
            $de
            WHERE u.id IN ($in) " . substr($where, strlen('u.empresa_id = ?')) . "
            ORDER BY u.unidade, u.id, p.nome, hp.periodo_fim DESC", array_slice($params, 1))->result();

        $clientes = array();
        foreach ($ids as $id) {
            $clientes[$id] = null;
        }
        foreach ($linhas as $linha) {
            $id = (int) $linha->id_cliente;
            if ($clientes[$id] === null) {
                $clientes[$id] = array(
                    'id' => $id,
                    'unidade' => $linha->unidade,
                    'razao_social' => $linha->razao_social,
                    'cnpj' => preg_replace('/\D/', '', (string) $linha->cnpj),
                    'email' => (string) $linha->email,
                    'gestor' => (string) $linha->gestor,
                    'produtos' => array(),
                );
            }
            $clientes[$id]['produtos'][] = array(
                'habilitacao_id' => (int) $linha->id,
                'produto_id' => (int) $linha->id_produto,
                'produto' => $linha->produto,
                'aplicacao' => $linha->aplicacao,
                'situacao' => $linha->situacao,
                'inicio' => $linha->periodo_inicio,
                'fim' => $linha->periodo_fim,
                'dias_restantes' => (int) $linha->dias_restantes,
                'demonstracao' => $linha->demonstracao === 'S',
                'contrato_sax' => $linha->contrato_sax !== null ? (int) $linha->contrato_sax : null,
                'origem' => $linha->origem === 'C' ? 'cliente' : 'equipe',
                'contratado_por' => $linha->contratado_por,
                'contratado_email' => $linha->contratado_email,
                'cadastrada_em' => $linha->data_cadastro,
                'valores_contratados' => $linha->valor_licenca === null && $linha->valor_manutencao === null && $linha->valor_implantacao === null
                    ? null : $this->valores($linha->valor_licenca, $linha->valor_manutencao, $linha->valor_implantacao),
                'valores_tabela' => $this->valores($linha->tab_licenca, $linha->tab_manutencao, $linha->tab_implantacao),
            );
        }
        return array('total' => $total, 'clientes' => array_values(array_filter($clientes)));
    }
}
