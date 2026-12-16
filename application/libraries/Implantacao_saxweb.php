<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cliente da rota de implantação do saxweb-api (POST /implantacao, GET /implantacao/:id e POST /implantacao/token).
 * Autentica com o segredo de serviço no header x-implantacao-token. Nunca registra o corpo enviado (leva a senha do supervisor).
 */
class Implantacao_saxweb {

    private $url;
    private $token;

    public function __construct()
    {
        $CI =& get_instance();
        $CI->config->load('implantacao', true);
        $this->url = (string) $CI->config->item('implantacao_saxweb_url', 'implantacao');
        $this->token = (string) $CI->config->item('implantacao_saxweb_token', 'implantacao');
    }

    public function configurada()
    {
        return $this->url !== '' && $this->token !== '';
    }

    /** Inicia a implantação. Devolve array('status' => código HTTP, 'corpo' => array|null, 'erro' => texto de falha de rede). */
    public function iniciar(array $dados)
    {
        return $this->chamar('POST', '/implantacao', $dados);
    }

    /**
     * Token da API do SAX Web para um cliente que já tem base (o que antes só o desktop fazia em Parâmetros da API): a API
     * grava em <prefixo>_principal.parametro_api_sax um token ativo e com tudo liberado e devolve { prefixo, ip, token } (201).
     */
    public function gerar_token($prefixo, $ip, $url_api = '')
    {
        // url_api: API do servidor próprio do cliente (url_node da habilitação); vazio = a API central desta configuração.
        // A API externa precisa do mesmo IMPLANTACAO_TOKEN e do IP do banco em IMPLANTACAO_SERVIDORES.
        return $this->chamar('POST', '/implantacao/token', array('prefixo' => (string) $prefixo, 'ip' => (string) $ip), $url_api);
    }

    /** Andamento da implantação (id devolvido por iniciar). */
    public function situacao($api_id)
    {
        return $this->chamar('GET', '/implantacao/' . rawurlencode((string) $api_id), null);
    }

    private function chamar($metodo, $caminho, $dados, $url_api = '')
    {
        $url_api = rtrim((string) $url_api, '/');
        if (!$this->configurada()) {
            return array('status' => 0, 'corpo' => null, 'erro' => 'A implantação não está configurada neste portal (IMPLANTACAO_SAXWEB_URL e IMPLANTACAO_SAXWEB_TOKEN).');
        }
        $ch = curl_init(($url_api !== '' ? $url_api : $this->url) . $caminho);
        $cabecalhos = array('Accept: application/json', 'x-implantacao-token: ' . $this->token);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
        // A API responde 202 na hora (confere o servidor de banco antes) e trabalha em segundo plano; o GET também é rápido.
        // Prazos curtos: se a API não responde, o portal avisa por conta própria antes de o servidor web ou o Cloudflare darem 502.
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        if ($dados !== null) {
            $cabecalhos[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($dados));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $cabecalhos);
        $resposta = curl_exec($ch);
        $erro = $resposta === false ? curl_error($ch) : '';
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resposta === false) {
            return array('status' => 0, 'corpo' => null, 'erro' => 'Não foi possível falar com a API' . ($url_api !== '' ? ' do servidor próprio (' . $url_api . ')' : '') . ': ' . $erro);
        }
        $corpo = json_decode($resposta, true);
        return array('status' => $status, 'corpo' => is_array($corpo) ? $corpo : null, 'erro' => '');
    }
}
