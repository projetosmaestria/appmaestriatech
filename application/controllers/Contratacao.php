<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * API de contratação de produtos pelo cliente.
 *
 * produtos: lista os produtos habilitados da filial e os que ela pode contratar (flag Produtos > "Pode ser contratado pelo
 * cliente"), com os valores de licença, manutenção e implantação.
 *   POST contratacao/produtos   { "cnpj": "..." }  + token da filial
 *
 * contratar: contrata um produto: habilita para a filial por 12 meses a partir de hoje, com os módulos ativos liberados, e avisa
 * a equipe e o contato da filial por e-mail. O cliente confirma os valores que viu; se mudaram, a resposta é 409 com os atuais.
 *   POST contratacao/contratar  { "cnpj": "...", "id_produto": 1, "valor_licenca": 100.00, "valor_manutencao": 10.00,
 *                                 "valor_implantacao": 10.00, "contratante_nome": "...", "contratante_email": "..." }  + token da filial
 *
 * clientes: todas as filiais com produtos habilitados, com valores e vigência, para o administrativo. Autenticada pelo e-mail e
 * senha de um usuário ativo do grupo admin.
 *   POST contratacao/clientes   { "email": "...", "password": "...", "situacao": "vigente,vencendo", "produto_id": 1,
 *                                 "origem": "cliente", "pagina": 1, "por_pagina": 100 }
 *
 * O token da filial é gerado em Unidades > Editar e enviado em "Authorization: Bearer <token>" (ou "X-Api-Token", ou o campo
 * "token"). Campos como formulário ou JSON. Erros: { "erro": true, "codigo": "...", "msg": "..." }.
 */
class Contratacao extends CI_Controller
{
    const LIMITE_CONSULTAS = 100;
    const LIMITE_LOGIN = 10;
    const JANELA_SEGUNDOS = 60;
    const POR_PAGINA_MAX = 500;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->helper('functions_helper');
        $this->load->model('contratacao_model');
    }

    public function produtos()
    {
        $cliente = $this->autenticar_cliente();
        if (!$cliente) {
            return;
        }
        $lista = $this->contratacao_model->listar($cliente);
        $this->responder_json(array(
            'erro' => false,
            'cliente' => array('id' => (int) $cliente->id, 'nome' => $cliente->unidade, 'razao_social' => $cliente->razao_social, 'cnpj' => preg_replace('/\D/', '', (string) $cliente->cnpj)),
            'habilitados' => $lista['habilitados'],
            'contrataveis' => $lista['contrataveis'],
        ));
    }

    public function contratar()
    {
        $cliente = $this->autenticar_cliente();
        if (!$cliente) {
            return;
        }

        $id_produto = (int) $this->campo('id_produto');
        $nome = trim(strip_tags((string) $this->campo('contratante_nome')));
        $email = trim((string) $this->campo('contratante_email'));
        if ($id_produto <= 0) {
            $this->erro(422, 'dados_invalidos', 'Informe o id_produto.');
            return;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->erro(422, 'dados_invalidos', 'O e-mail do contratante é inválido.');
            return;
        }
        $vistos = array();
        foreach (array('licenca', 'manutencao', 'implantacao') as $parte) {
            $bruto = $this->campo('valor_' . $parte);
            if ($bruto === '' || !preg_match('/^\d+([.,]\d{1,2})?$|^\d{1,3}(\.\d{3})*,\d{1,2}$/', trim((string) $bruto))) {
                $this->erro(422, 'dados_invalidos', 'Informe valor_licenca, valor_manutencao e valor_implantacao exatamente como na lista de produtos.');
                return;
            }
            $vistos[$parte] = (float) valor_decimal_br($bruto);
        }

        $resultado = $this->contratacao_model->contratar($cliente, $id_produto, $vistos, substr($nome, 0, 150), substr($email, 0, 150));
        if (!$resultado['ok']) {
            $extra = isset($resultado['valores']) ? array('valores' => $resultado['valores']) : array();
            $this->erro($resultado['status'], $resultado['codigo'], $resultado['mensagem'], $extra);
            return;
        }

        $this->load->library('contratacao_aviso');
        $avisos = $this->contratacao_aviso->enviar($cliente, $resultado['produto'], $resultado['habilitacao'], array('nome' => $nome, 'email' => $email));
        $this->responder_json(array(
            'erro' => false,
            'msg' => $resultado['habilitacao']['renovacao'] ? 'Produto renovado.' : 'Produto contratado.',
            'habilitacao' => $resultado['habilitacao'],
            'email_enviado' => $avisos['cliente'] > 0,
        ), 201);
    }

    public function clientes()
    {
        if (!$this->exigir_post()) {
            return;
        }
        if (!$this->dentro_do_limite('login')) {
            $this->erro(429, 'muitas_tentativas', 'Muitas tentativas. Tente novamente em instantes.');
            return;
        }
        $email = trim((string) $this->campo('email'));
        $senha = (string) $this->campo('password');
        if ($email === '' || $senha === '') {
            $this->erro(401, 'nao_autorizado', 'Informe o e-mail e a senha.');
            return;
        }
        $admin = $this->contratacao_model->admin_por_email($email, (int) $this->campo('empresa_id'));
        $this->load->model('ion_auth_model');
        if (!$admin || $this->ion_auth_model->hash_password_db((int) $admin->id, $senha) !== TRUE) {
            $this->erro(401, 'nao_autorizado', 'E-mail ou senha inválidos, ou usuário fora do grupo admin.');
            return;
        }

        $filtros = array();
        $situacoes = array();
        foreach (preg_split('/[\s,;]+/', strtolower((string) $this->campo('situacao'))) as $s) {
            if (in_array($s, array('vigente', 'vencendo', 'vencida', 'desabilitada'), true)) {
                $situacoes[] = $s;
            }
        }
        if ($situacoes) {
            $filtros['situacao'] = array_values(array_unique($situacoes));
        }
        if ((int) $this->campo('produto_id') > 0) {
            $filtros['produto_id'] = (int) $this->campo('produto_id');
        }
        $origem = strtolower(trim((string) $this->campo('origem')));
        if ($origem === 'cliente' || $origem === 'equipe') {
            $filtros['origem'] = $origem === 'cliente' ? 'C' : 'M';
        }
        $pagina = max(1, (int) $this->campo('pagina'));
        $por_pagina = (int) $this->campo('por_pagina');
        $por_pagina = $por_pagina > 0 ? min($por_pagina, self::POR_PAGINA_MAX) : 100;

        $dados = $this->contratacao_model->clientes_com_produtos((int) $admin->empresa_id, $filtros, $pagina, $por_pagina);
        $this->responder_json(array(
            'erro' => false,
            'total_clientes' => $dados['total'],
            'pagina' => $pagina,
            'por_pagina' => $por_pagina,
            'paginas' => (int) ceil($dados['total'] / $por_pagina),
            'clientes' => $dados['clientes'],
        ));
    }

    /* ---------------------------------------------------------------------
     * Auxiliares
     * ------------------------------------------------------------------- */

    // POST, limite de consultas, CNPJ e token da filial; devolve a filial ou responde o erro e devolve null.
    private function autenticar_cliente()
    {
        if (!$this->exigir_post()) {
            return null;
        }
        if (!$this->dentro_do_limite('consulta')) {
            $this->erro(429, 'muitas_consultas', 'Muitas consultas. Tente novamente em instantes.');
            return null;
        }
        if (!$this->contratacao_model->disponivel()) {
            $this->erro(503, 'indisponivel', 'Contratação indisponível: aplique o script sql/2026-12-16_contratacao_produtos.sql no banco.');
            return null;
        }
        $cnpj = preg_replace('/\D/', '', (string) $this->campo('cnpj'));
        if (strlen($cnpj) !== 14) {
            $this->erro(400, 'cnpj_invalido', 'CNPJ inválido.');
            return null;
        }
        $cliente = $this->contratacao_model->cliente_por_token($cnpj, $this->token_enviado());
        if (!$cliente) {
            // Mesma resposta para CNPJ desconhecido e token errado: não revela quais CNPJs existem.
            $this->erro(401, 'nao_autorizado', 'CNPJ ou token inválido.');
            return null;
        }
        return $cliente;
    }

    private function token_enviado()
    {
        $authorization = (string) $this->input->get_request_header('Authorization', true);
        if (preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $m)) {
            return trim($m[1]);
        }
        $cabecalho = trim((string) $this->input->get_request_header('X-Api-Token', true));
        return $cabecalho !== '' ? $cabecalho : trim((string) $this->campo('token'));
    }

    private function exigir_post()
    {
        if ($this->input->method() === 'post') {
            return true;
        }
        $this->output->set_header('Allow: POST');
        $this->erro(405, 'metodo_nao_permitido', 'Método não permitido.');
        return false;
    }

    // Campo como formulário ou no corpo JSON.
    private function campo($nome)
    {
        $valor = $this->input->post($nome);
        if ($valor !== null) {
            return is_scalar($valor) ? $valor : '';
        }
        static $json = null;
        if ($json === null) {
            $json = json_decode($this->input->raw_input_stream, true);
            $json = is_array($json) ? $json : array();
        }
        return isset($json[$nome]) && is_scalar($json[$nome]) ? $json[$nome] : '';
    }

    private function dentro_do_limite($grupo)
    {
        $arquivo = sys_get_temp_dir() . '/maestria_contratacao_' . $grupo . '_' . md5($this->input->ip_address()) . '.json';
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
        return $registro['total'] <= ($grupo === 'login' ? self::LIMITE_LOGIN : self::LIMITE_CONSULTAS);
    }

    private function erro($status, $codigo, $mensagem, $extra = array())
    {
        $this->responder_json(array_merge(array('erro' => true, 'codigo' => $codigo, 'msg' => $mensagem), $extra), $status);
    }

    private function responder_json($dados, $status = 200)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output(json_encode($dados));
    }
}
