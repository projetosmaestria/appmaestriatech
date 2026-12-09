<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Implantação de cliente novo no SAX Web (rota POST /implantacao do saxweb-api).
| Defina as variáveis de ambiente do servidor; o segredo nunca deve ser versionado.
| Hospedagem sem variáveis de ambiente: use application/config/production/implantacao.php (modelo: implantacao.php.example).
|
|   IMPLANTACAO_SAXWEB_URL    endereço da API que cria as bases (ex.: https://api.maestriatech.com.br), sem barra no fim
|   IMPLANTACAO_SAXWEB_TOKEN  o mesmo valor de IMPLANTACAO_TOKEN no .env da API (enviado no header x-implantacao-token)
|
| Sem as duas, o botão "Implantar base" avisa que a implantação não está configurada.
*/
$config['implantacao_saxweb_url'] = rtrim((string) (getenv('IMPLANTACAO_SAXWEB_URL') ?: ''), '/');
$config['implantacao_saxweb_token'] = getenv('IMPLANTACAO_SAXWEB_TOKEN') ?: '';

// Hospedagem sem variáveis de ambiente: o CodeIgniter só lê config/<ambiente>/implantacao.php quando CI_ENV é o ambiente do arquivo.
// Se o servidor roda com outro CI_ENV (ex.: o SetEnv CI_ENV local do .htaccess), o arquivo de production/ seria ignorado em silêncio;
// por isso, com as duas configurações ainda vazias, ele é lido daqui mesmo.
if (($config['implantacao_saxweb_url'] === '' || $config['implantacao_saxweb_token'] === '') && ENVIRONMENT !== 'production') {
    $arquivo_producao = APPPATH . 'config/production/implantacao.php';
    if (is_file($arquivo_producao)) {
        include $arquivo_producao;
        $config['implantacao_saxweb_url'] = rtrim((string) $config['implantacao_saxweb_url'], '/');
    }
}
