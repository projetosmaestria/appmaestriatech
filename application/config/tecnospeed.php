<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| API de Pagamentos / Extrato Open Finance da TecnoSpeed (tela "Open Finance").
| Modelo legado de autenticação, o mesmo da API do SAX Web: headers cnpjsh e tokensh da software house
| (sem payercpfcnpj = visão da software house inteira; com payercpfcnpj = um pagador).
| Variáveis de ambiente TECNOSPEED_URL, TECNOSPEED_CNPJSH e TECNOSPEED_TOKENSH (os mesmos valores de
| OPEN_FINANCE_URL, OPEN_FINANCE_CNPJSH e OPEN_FINANCE_TOKENSH da API). Na hospedagem, sem .env, use
| application/config/production/tecnospeed.php (veja tecnospeed.php.example). O token nunca deve ser versionado.
| Homologação: https://staging.pagamentobancario.com.br/api/v1
*/
$config['tecnospeed_url'] = getenv('TECNOSPEED_URL') ?: 'https://api.pagamentobancario.com.br/api/v1';
$config['tecnospeed_cnpjsh'] = getenv('TECNOSPEED_CNPJSH') ?: '';
$config['tecnospeed_tokensh'] = getenv('TECNOSPEED_TOKENSH') ?: '';
