<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Endpoints públicos do MaestriaTech ERP e do aplicativo.
 *
 * descoberta: a partir do CNPJ, devolve a URL da API node e o token do cliente
 * habilitado no produto Maestria.
 *
 * banco: a partir do CNPJ, devolve o prefixo do banco, o IP, a URL do node, o
 * token da API do cliente habilitado no produto Maestria e os módulos liberados
 * na habilitação.
 *
 * empresas: "Acesso restrito" do MaestriaTech ERP. Com o e-mail e a senha de um
 * usuário da MaestriaTech dos grupos liberados (Tentativas_acesso), lista as empresas
 * habilitadas no produto Maestria. A API usa este endpoint nos dois caminhos do
 * Acesso restrito (com e sem CNPJ).
 *
 * login: login do MaestriaTech ERP e do aplicativo pelo e-mail e senha de
 * qualquer usuário da MaestriaTech (devolve o id e os CNPJs dele habilitados).
 *
 * usuarios: usuários ligados a um CNPJ, para o vínculo no Cadastro de
 * colaboradores do MaestriaTech ERP (só com o token_api da habilitação).
 *
 * open_finance_licenca: quantidade de contas do Open Finance contratada (módulo
 * OpenFinance do SAX - OpenFinance) e em uso pela API do MaestriaTech, para o
 * MaestriaTech ERP conferir antes de ligar uma conta (sem token: só a API do MaestriaTech ERP
 * chama; o token do Open Finance é só do api/open_finance/*, de terceiros).
 */
class Maestriaerp_app extends CI_Controller {

    const URL_API_PADRAO = 'https://api.maestriatech.com.br';
    const IP_BANCO_PADRAO = '127.0.0.1';
    // Consultas por IP a cada JANELA_SEGUNDOS: descoberta e banco, e empresas (que confere senha)
    const LIMITE_CONSULTAS = 100;
    const LIMITE_EMPRESAS = 10;
    // login: todas as chamadas vêm do IP da API central; quem segura tentativa de senha é o login_attempts por e-mail
    const LIMITE_LOGIN = 600;
    const JANELA_SEGUNDOS = 60;

    // Produto do sistema (cache da requisição): ver produto_id()
    private $produto_sistema = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->library('tentativas_acesso');
    }

    /**
     * Produto do sistema: o ÚNICO marcado em Produtos > "Permite instalar o sistema" (produtos.instala_sistema = 'S').
     * Todos os endpoints leem a habilitação (prefixo do banco e token_api) deste produto. 0 = nenhum marcado: nada é encontrado.
     */
    private function produto_id()
    {
        if ($this->produto_sistema === null) {
            $linha = $this->db->select('id')->where('instala_sistema', 'S')->order_by('id')->limit(1)->get('produtos')->row();
            $this->produto_sistema = $linha ? (int) $linha->id : 0;
            if ($this->produto_sistema === 0) {
                log_message('error', 'Maestriaerp_app: nenhum produto marcado como sistema (Produtos > Permite instalar o sistema).');
            }
        }
        return $this->produto_sistema;
    }

    /**
     * POST maestriaerp_app/descoberta  { "cnpj": "12.345.678/0001-90" }
     */
    public function descoberta()
    {
        $cnpj = $this->cnpj_da_requisicao();
        if ($cnpj === null) {
            return;
        }

        // Compara só os dígitos, para aceitar o CNPJ gravado com ou sem máscara.
        // API única (api.maestriatech.com.br): valida apenas prefixo_banco e token_api, sem exigir url_node.
        $cliente = $this->db->query("SELECT u.unidade, u.cnpj, hp.prefixo_banco, hp.token_api
                FROM unidades u
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                    AND TRIM(COALESCE(hp.prefixo_banco, '')) <> '' AND TRIM(COALESCE(hp.token_api, '')) <> ''
                WHERE REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '') = ?
                ORDER BY hp.id DESC
                LIMIT 1",
            array($this->produto_id(), $cnpj))->row();

        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'CNPJ não encontrado ou sem prefixo do banco e token da API cadastrados.'), 404);
            return;
        }

        $this->responder_json(array(
            'unidade' => (string) $cliente->unidade,
            'cnpj' => (string) $cliente->cnpj,
            'prefixo_banco' => trim((string) $cliente->prefixo_banco),
            'url_node' => self::URL_API_PADRAO,
            'token_api' => trim((string) $cliente->token_api),
        ));
    }

    /**
     * POST maestriaerp_app/banco  { "cnpj": "12.345.678/0001-90" }
     */
    public function banco()
    {
        $cnpj = $this->cnpj_da_requisicao();
        if ($cnpj === null) {
            return;
        }

        // API única para todas as empresas: valida prefixo_banco e token_api (sem exigir url_node nem ip_servidor).
        $cliente = $this->db->query("SELECT u.unidade, u.cnpj, hp.id AS id_habilitacao, hp.periodo_fim, hp.prefixo_banco, hp.ip_servidor, hp.token_api
                FROM unidades u
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                    AND TRIM(COALESCE(hp.prefixo_banco, '')) <> '' AND TRIM(COALESCE(hp.token_api, '')) <> ''
                WHERE REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '') = ?
                ORDER BY hp.id DESC
                LIMIT 1",
            array($this->produto_id(), $cnpj))->row();

        if (!$cliente) {
            $this->responder_json(array('erro' => true, 'msg' => 'CNPJ não encontrado ou sem prefixo do banco e token da API cadastrados.'), 404);
            return;
        }

        $ip = trim((string) $cliente->ip_servidor);
        $this->responder_json(array(
            'unidade' => (string) $cliente->unidade,
            'cnpj' => (string) $cliente->cnpj,
            'prefixo_banco' => trim((string) $cliente->prefixo_banco),
            'ip' => $ip !== '' ? $ip : self::IP_BANCO_PADRAO,
            'url_node' => '',
            'token_api' => trim((string) $cliente->token_api),
            'modulos' => $this->modulos_liberados($cliente),
        ));
    }

    /**
     * POST maestriaerp_app/empresas  { "email": "...", "password": "..." }
     *
     * "Acesso restrito" do MaestriaTech ERP: confere o e-mail e a senha de um usuário
     * ativo da Maestria Tech (empresa 1) em um dos grupos do acesso restrito e devolve as
     * empresas habilitadas no produto Maestria, com os mesmos critérios do banco().
     * { "login": "success", "empresas": [{ "cnpj": "...", "unidade": "...", "servidor_proprio": false }] }
     */
    public function empresas()
    {
        if ($this->input->method() !== 'post') {
            $this->output->set_header('Allow: POST');
            $this->responder_json(array('erro' => true, 'msg' => 'Método não permitido.'), 405);
            return;
        }

        // Limite próprio: confere senha e não pode servir para tentar senhas em sequência
        if (!$this->dentro_do_limite('empresas')) {
            $this->responder_json(array('erro' => true, 'msg' => 'Muitas tentativas. Tente novamente em instantes.'), 429);
            return;
        }

        $email = trim((string) $this->campo_enviado('email'));
        $senha = (string) $this->campo_enviado('password');
        if ($email === '' || $senha === '') {
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'Informe o e-mail e a senha.'), 401);
            return;
        }

        // Usuário ativo da Maestria Tech (empresa 1) em um dos grupos liberados. Os demais recebem a mesma resposta de
        // senha errada, sem revelar se o e-mail existe
        $usuario = $this->usuario_restrito($email);

        // Quem não é da equipe conta à parte ("restrito:"): bloqueia igual, sem revelar quem é da equipe e sem travar o
        // login pela conta comum de um cliente que clicou no botão errado
        $conferencia = $this->conferir_senha_equipe($usuario, $usuario ? $usuario->email : 'restrito:' . $email, $senha);
        if ($conferencia !== true) {
            if ($conferencia === false) {
                $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'E-mail ou senha inválidos, ou usuário sem permissão para o acesso restrito.'), 401);
            }
            return;
        }

        // Mesmos critérios do banco(): habilitação ativa no produto Maestria, com prefixo e token; a mais recente de cada CNPJ
        $linhas = $this->db->query("SELECT u.unidade, u.cnpj
                FROM unidades u
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                    AND TRIM(COALESCE(hp.prefixo_banco, '')) <> '' AND TRIM(COALESCE(hp.token_api, '')) <> ''
                WHERE TRIM(u.cnpj) <> ''
                ORDER BY hp.id DESC",
            array($this->produto_id()))->result();

        $empresas = array();
        foreach ($linhas as $linha) {
            // O banco() compara só os dígitos: CNPJ que não chega a 14 dígitos não entraria
            $cnpj = preg_replace('/\D/', '', (string) $linha->cnpj);
            if (strlen($cnpj) !== 14 || isset($empresas[$cnpj])) {
                continue;
            }
            $empresas[$cnpj] = array(
                'cnpj' => $cnpj,
                'unidade' => trim((string) $linha->unidade),
                'servidor_proprio' => false,
            );
        }
        $empresas = array_values($empresas);
        usort($empresas, function ($a, $b) {
            return strcasecmp($a['unidade'], $b['unidade']);
        });

        $this->responder_json(array('login' => 'success', 'empresas' => $empresas));
    }

    /**
     * POST maestriaerp_app/login  { "email": "...", "password": "..." }
     *
     * Login do MaestriaTech ERP e do aplicativo pelo usuário da MaestriaTech: confere o e-mail e
     * a senha de qualquer usuário ativo (cliente ou equipe) e devolve o id dele e os CNPJs das
     * unidades dele habilitados no produto Maestria, com os mesmos critérios do banco().
     * Usuário da equipe MaestriaTech (grupos do acesso restrito):
     * { "login": "success", "restrito": true, "usuario": {...}, "empresas": [] } —
     * a API recusa e indica o botão "Acesso restrito".
     */
    public function login()
    {
        if ($this->input->method() !== 'post') {
            $this->output->set_header('Allow: POST');
            $this->responder_json(array('erro' => true, 'msg' => 'Método não permitido.'), 405);
            return;
        }

        if (!$this->dentro_do_limite('login')) {
            $this->responder_json(array('erro' => true, 'msg' => 'Muitas tentativas. Tente novamente em instantes.'), 429);
            return;
        }

        $email = trim((string) $this->campo_enviado('email'));
        $senha = (string) $this->campo_enviado('password');
        if ($email === '' || $senha === '') {
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'Informe o e-mail e a senha.'), 401);
            return;
        }

        // Equipe MaestriaTech (grupos do acesso restrito, como o empresas()): não entra pela conta comum, e sim pelo botão
        // "Acesso restrito". O aviso só sai depois da senha conferida, para não revelar quem é da equipe
        $restrito = $this->usuario_restrito($email);
        if ($restrito) {
            $conferencia = $this->conferir_senha_equipe($restrito, $restrito->email, $senha);
            if ($conferencia === false) {
                $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'E-mail ou senha inválidos.'), 401);
            } elseif ($conferencia === true) {
                $this->responder_json(array(
                    'login' => 'success',
                    'restrito' => true,
                    'usuario' => array('id' => (int) $restrito->id, 'nome' => trim($restrito->first_name . ' ' . $restrito->last_name), 'email' => (string) $restrito->email),
                    'empresas' => array(),
                ));
            }
            return;
        }

        $this->load->model('ion_auth_model');
        if ($this->ion_auth_model->is_time_locked_out($email)) {
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'Muitas tentativas com senha errada. Aguarde alguns minutos ou recupere a senha.'), 429);
            return;
        }

        // Usuário ativo e ligado a alguma empresa (como o login web). Sem ele ou com senha errada: a mesma resposta
        $usuario = $this->db->query("SELECT u.id, u.email, u.first_name, u.last_name
                FROM users u
                WHERE u.email = ? AND u.active = 1
                    AND EXISTS (SELECT 1 FROM empresas_users eu WHERE eu.user_id = u.id)
                ORDER BY u.id DESC
                LIMIT 1",
            array($email))->row();

        if (!$usuario || $this->ion_auth_model->hash_password_db((int) $usuario->id, $senha) !== TRUE) {
            $this->ion_auth_model->increase_login_attempts($email);
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'E-mail ou senha inválidos.'), 401);
            return;
        }
        $this->ion_auth_model->clear_login_attempts($email);

        // Unidades do usuário nas empresas dele, habilitadas no produto Maestria com prefixo e token; a habilitação mais recente
        $linhas = $this->db->query("SELECT u.unidade, u.cnpj
                FROM user_unidade uu
                JOIN unidades u ON u.id = uu.unidade_id
                JOIN empresas_users eu ON eu.user_id = uu.user_id AND eu.empresa_id = u.empresa_id
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                    AND TRIM(COALESCE(hp.prefixo_banco, '')) <> '' AND TRIM(COALESCE(hp.token_api, '')) <> ''
                WHERE uu.user_id = ? AND TRIM(u.cnpj) <> ''
                ORDER BY hp.id DESC",
            array($this->produto_id(), (int) $usuario->id))->result();

        $empresas = array();
        foreach ($linhas as $linha) {
            $cnpj = preg_replace('/\D/', '', (string) $linha->cnpj);
            if (strlen($cnpj) !== 14 || isset($empresas[$cnpj])) {
                continue;
            }
            $empresas[$cnpj] = array(
                'cnpj' => $cnpj,
                'unidade' => trim((string) $linha->unidade),
                'servidor_proprio' => false,
            );
        }

        $this->responder_json(array(
            'login' => 'success',
            'usuario' => array(
                'id' => (int) $usuario->id,
                'nome' => trim($usuario->first_name . ' ' . $usuario->last_name),
                'email' => (string) $usuario->email,
            ),
            'empresas' => array_values($empresas),
        ));
    }

    /**
     * POST maestriaerp_app/usuarios  { "cnpj": "...", "token": "<token_api da habilitação>" }
     *
     * Usuários da MaestriaTech ligados às unidades deste CNPJ (user_unidade), ativos, para
     * o Cadastro de colaboradores vincular o colaborador ao usuário (cad_vend.XKEY_USUARIO_ID).
     * Só com o token_api da habilitação do CNPJ.
     * { "usuarios": [{ "id": 1, "nome": "...", "email": "..." }] }
     */
    public function usuarios()
    {
        $cnpj = $this->cnpj_da_requisicao();
        if ($cnpj === null || !$this->token_do_saxweb($cnpj)) {
            return;
        }

        $linhas = $this->db->query("SELECT DISTINCT us.id, us.email, us.first_name, us.last_name
                FROM unidades u
                JOIN user_unidade uu ON uu.unidade_id = u.id
                JOIN users us ON us.id = uu.user_id AND us.active = 1
                JOIN empresas_users eu ON eu.user_id = us.id AND eu.empresa_id = u.empresa_id
                WHERE REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '') = ?
                ORDER BY us.first_name, us.last_name, us.id",
            array($cnpj))->result();

        $usuarios = array();
        foreach ($linhas as $linha) {
            $usuarios[] = array(
                'id' => (int) $linha->id,
                'nome' => trim($linha->first_name . ' ' . $linha->last_name),
                'email' => (string) $linha->email,
            );
        }
        $this->responder_json(array('usuarios' => $usuarios));
    }

    /**
     * POST maestriaerp_app/open_finance_licenca  { "cnpj": "...", "titular": "<CNPJ/CPF>" }
     *
     * Licença do Open Finance para o MaestriaTech ERP conferir antes de ligar uma conta (Contas movimento > Open Finance):
     * a quantidade em "Usuários" do módulo OpenFinance das habilitações vigentes do SAX - OpenFinance do grupo do
     * titular (raiz do CNPJ ou o CPF; matriz e filiais somadas) e as contas desse grupo já em uso pela API do Open
     * Finance do MaestriaTech. Titular vazio: o grupo do próprio CNPJ.
     * Sem token: quem chama é a API do MaestriaTech ERP (nossa), e basta o CNPJ ter a habilitação ativa do MaestriaTech ERP (404 sem ela;
     * limite de consultas por IP). O token do Open Finance (open_finance_tokens) vale só para os aplicativos de
     * terceiros em api/open_finance/* (Open_finance_api), nunca aqui.
     * { "grupo": "12345678", "limite": 3, "em_uso_xkey": 1 }
     *
     * Com "conta" ({ banco, agencia, conta, hash } da conta que o ERP vai ligar), devolve também o total em uso conferido na
     * TecnoSpeed: em_uso (MaestriaTech + ERP, conectadas ou aguardando a autorização, sem a própria conta), pendentes e
     * sem_acesso (a TecnoSpeed não reconhece um dos CNPJs: o ERP soma também as contas dele). "documentos": CNPJs das
     * filiais do ERP; só os do mesmo grupo são conferidos. Sem resposta da TecnoSpeed: 503.
     */
    public function open_finance_licenca()
    {
        $cnpj = $this->cnpj_da_requisicao();
        if ($cnpj === null) {
            return;
        }
        $saxweb = $this->db->query("SELECT hp.id
                FROM unidades u
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                WHERE REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '') = ?
                LIMIT 1",
            array($this->produto_id(), $cnpj))->row();
        if (!$saxweb) {
            $this->responder_json(array('erro' => true, 'msg' => 'CNPJ não encontrado ou sem o MaestriaTech ERP habilitado.'), 404);
            return;
        }

        $this->load->model('open_finance_contas_model', 'of_contas');
        $titular = Open_finance_contas_model::digitos($this->campo_enviado('titular'));
        $grupo = Open_finance_contas_model::grupo($titular !== '' ? $titular : $cnpj);
        if ($grupo === '') {
            $this->responder_json(array('erro' => true, 'msg' => 'Informe o CNPJ ou CPF do titular da conta.'), 422);
            return;
        }
        $licenca = $this->of_contas->licenca($grupo);
        $resposta = array('grupo' => $grupo, 'limite' => (int) $licenca['limite'], 'em_uso_xkey' => $this->of_contas->ativas($grupo));
        $conta = $this->lista_enviada('conta');
        if ($conta && $resposta['limite'] > 0) {
            $documentos = array($titular !== '' ? $titular : $cnpj);
            foreach (array_slice($this->lista_enviada('documentos'), 0, 30) as $d) {
                $d = is_string($d) ? Open_finance_contas_model::digitos($d) : '';
                if (Open_finance_contas_model::grupo($d) === $grupo) {
                    $documentos[] = $d;
                }
            }
            $ignorar = array();
            foreach (array('hash', 'banco', 'agencia', 'conta') as $campo) {
                $ignorar[$campo] = isset($conta[$campo]) && is_scalar($conta[$campo]) ? trim((string) $conta[$campo]) : '';
            }
            @set_time_limit(120);
            $this->load->library('open_finance_xkey');
            $uso = $this->open_finance_xkey->uso($grupo, true, $ignorar, $documentos);
            if ($uso['falha'] !== '') {
                log_message('error', 'Open Finance: licença do grupo ' . $grupo . ' sem conferir na TecnoSpeed (' . $uso['falha'] . ')');
                $this->responder_json(array('erro' => true, 'msg' => 'Não foi possível conferir na TecnoSpeed as contas em uso. Tente de novo.'), 503);
                return;
            }
            $resposta += array('em_uso' => $uso['usadas'], 'pendentes' => $uso['pendentes'], 'sem_acesso' => $uso['sem_acesso']);
        }
        $this->responder_json($resposta);
    }

    /** Confere o token_api da habilitação do MaestriaTech ERP do CNPJ; responde 401 e devolve false se não confere. */
    private function token_do_saxweb($cnpj)
    {
        $token = trim((string) $this->campo_enviado('token'));
        $habilitacao = $this->db->query("SELECT hp.token_api
                FROM unidades u
                JOIN habilitacoes_produto hp ON hp.id_cliente = u.id AND hp.id_produto = ? AND hp.status = 'S'
                WHERE REPLACE(REPLACE(REPLACE(TRIM(u.cnpj), '.', ''), '/', ''), '-', '') = ?
                ORDER BY hp.id DESC
                LIMIT 1",
            array($this->produto_id(), $cnpj))->row();

        if (!$habilitacao || trim((string) $habilitacao->token_api) === '' || $token === '' || !hash_equals(trim((string) $habilitacao->token_api), $token)) {
            $this->responder_json(array('erro' => true, 'msg' => 'Token inválido para este CNPJ.'), 401);
            return false;
        }
        return true;
    }

    /**
     * Usuário com acesso restrito pelo e-mail: ativo e da equipe MaestriaTech (Tentativas_acesso::equipe_restrita).
     * Não confere a senha (quem chama usa o conferir_senha_equipe).
     */
    private function usuario_restrito($email)
    {
        $usuarios = $this->db->query("SELECT u.id, u.email, u.first_name, u.last_name
                FROM users u
                WHERE u.email = ? AND u.active = 1
                ORDER BY u.id DESC",
            array($email))->result();
        foreach ($usuarios as $usuario) {
            if ($this->tentativas_acesso->equipe_restrita($usuario->id)) {
                return $usuario;
            }
        }
        return null;
    }

    /**
     * Senha da equipe MaestriaTech com o limite de tentativas por e-mail, de qualquer IP ($login = a chave da contagem).
     * true: confere (e zera as tentativas); false: errada (tentativa gravada; quem chama responde); null: bloqueado, já
     * respondido com 429. $usuario nulo conta como senha errada.
     */
    private function conferir_senha_equipe($usuario, $login, $senha)
    {
        if (!$this->tentativas_acesso->travar($login)) {
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => 'Muitas tentativas. Tente novamente em instantes.'), 429);
            return null;
        }
        $minutos = $this->tentativas_acesso->minutos_bloqueado($login);
        $confere = false;
        if ($minutos === 0) {
            $this->load->model('ion_auth_model');
            $confere = $usuario && $this->ion_auth_model->hash_password_db((int) $usuario->id, $senha) === TRUE;
            if ($confere) {
                $this->tentativas_acesso->limpar($login);
            } else {
                $this->tentativas_acesso->registrar($login);
            }
        }
        $this->tentativas_acesso->liberar($login);
        if ($minutos > 0) {
            $this->responder_json(array('erro' => true, 'login' => 'failure', 'msg' => Tentativas_acesso::aviso($minutos)), 429);
            return null;
        }
        return $confere;
    }

    /**
     * Módulos da habilitação do produto Maestria com acesso Liberado (L) ou Consulta (C),
     * do produto e ativos, só com a habilitação dentro do período:
     * [{ "nome": "Food", "status": "L" }].
     */
    private function modulos_liberados($cliente)
    {
        if (!empty($cliente->periodo_fim) && $cliente->periodo_fim < date('Y-m-d')) {
            return array();
        }

        $modulos = array();
        foreach ($this->db->query("SELECT m.nome, hm.status
                FROM habilitacoes_modulo hm
                JOIN modulos m ON m.id = hm.id_modulo AND m.status = 'S'
                WHERE hm.id_habilitacao = ? AND hm.status IN ('L', 'C')
                ORDER BY m.nome",
            array((int) $cliente->id_habilitacao))->result() as $modulo) {
            $modulos[] = array('nome' => (string) $modulo->nome, 'status' => (string) $modulo->status);
        }
        return $modulos;
    }

    /**
     * Valida o método, o limite de consultas e o CNPJ enviado. Devolve os 14
     * dígitos do CNPJ ou null, já tendo respondido o erro.
     */
    private function cnpj_da_requisicao()
    {
        if ($this->input->method() !== 'post') {
            $this->output->set_header('Allow: POST');
            $this->responder_json(array('erro' => true, 'msg' => 'Método não permitido.'), 405);
            return null;
        }

        if (!$this->dentro_do_limite()) {
            $this->responder_json(array('erro' => true, 'msg' => 'Muitas consultas. Tente novamente em instantes.'), 429);
            return null;
        }

        $cnpj = preg_replace('/\D/', '', (string) $this->cnpj_enviado());
        if (strlen($cnpj) !== 14) {
            $this->responder_json(array('erro' => true, 'msg' => 'CNPJ inválido.'), 400);
            return null;
        }

        return $cnpj;
    }

    /**
     * Aceita o CNPJ como campo de formulário ou no corpo JSON.
     */
    private function cnpj_enviado()
    {
        return $this->campo_enviado('cnpj');
    }

    /**
     * Aceita o campo como formulário ou no corpo JSON.
     */
    private function campo_enviado($nome)
    {
        $valor = $this->input->post($nome);
        if ($valor !== null) {
            return $valor;
        }

        $json = json_decode($this->input->raw_input_stream, true);
        return is_array($json) && isset($json[$nome]) && is_scalar($json[$nome]) ? $json[$nome] : '';
    }

    // Campo que é uma lista ou um objeto (formulário ou corpo JSON); array() se não veio
    private function lista_enviada($nome)
    {
        $valor = $this->input->post($nome);
        if ($valor === null) {
            $json = json_decode($this->input->raw_input_stream, true);
            $valor = is_array($json) && isset($json[$nome]) ? $json[$nome] : null;
        }
        return is_array($valor) ? $valor : array();
    }

    /**
     * Limite de consultas por IP, guardado em arquivo temporário, para dificultar
     * a varredura de CNPJs. Se o arquivo não puder ser aberto, a consulta segue.
     */
    private function dentro_do_limite($grupo = 'consulta')
    {
        $sufixo = $grupo === 'consulta' ? '' : $grupo . '_';
        $arquivo = sys_get_temp_dir() . '/maestria_app_' . $sufixo . md5($this->input->ip_address()) . '.json';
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

        $limites = array('empresas' => self::LIMITE_EMPRESAS, 'login' => self::LIMITE_LOGIN);
        return $registro['total'] <= (isset($limites[$grupo]) ? $limites[$grupo] : self::LIMITE_CONSULTAS);
    }

    private function responder_json($dados, $status = 200)
    {
        $this->output->set_content_type('application/json')->set_status_header($status)->set_output(json_encode($dados));
    }
}
