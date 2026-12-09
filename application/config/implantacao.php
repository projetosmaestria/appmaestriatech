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
