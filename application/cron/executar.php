<?php
/**
 * Executa uma rotina do controller Crons pelo agendador do painel da hospedagem, que só aceita
 * "php7.2 /caminho/do/script.php" (sem cd nem variável de ambiente na linha do comando).
 *
 * Uso: php7.2 /home/xkeysti/appxkey/v2/application/cron/executar.php open_finance
 *      equivale a: cd /home/xkeysti/appxkey/v2 && CI_ENV=production php index.php crons open_finance
 *
 * Só roda pela linha de comando (a pasta application/ já é bloqueada para a web pelo .htaccess).
 */
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 404 Not Found');
    exit;
}

$rotina = isset($argv[1]) ? preg_replace('/[^a-z0-9_]/', '', strtolower($argv[1])) : '';
if ($rotina === '') {
    fwrite(STDERR, "Informe a rotina do Crons. Ex.: php executar.php open_finance\n");
    exit(1);
}

// Os crons precisam de CI_ENV=production (sem isso, a base_url aponta para localhost)
$_SERVER['CI_ENV'] = 'production';
putenv('CI_ENV=production');

// Argumentos como se fosse "php index.php crons <rotina> [parâmetros]"
$argumentos = array_merge(array('index.php', 'crons', $rotina), array_slice($argv, 2));
$_SERVER['argv'] = $argv = $argumentos;
$_SERVER['argc'] = $argc = count($argumentos);

$raiz = dirname(dirname(__DIR__));
chdir($raiz);
require $raiz . '/index.php';
