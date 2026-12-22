<?php
/**
 * Executa uma rotina do controller Crons pelo agendador do painel da hospedagem, que só aceita
 * "php7.2 /caminho/do/script.php" (sem cd nem variável de ambiente na linha do comando).
 *
 * Uso: php7.2 /home/xkeysti/appxkey/v2/application/cron/executar.php open_finance
 *      equivale a: cd /home/xkeysti/appxkey/v2 && CI_ENV=production php index.php crons open_finance
 *
 * Saída em application/logs/cron_<rotina>.log (sem nada na tela quando dá certo, para o e-mail do painel só chegar
 * com erro fatal).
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

// O painel exige e-mail e manda a saída do comando por ele: a saída vai para application/logs/cron_<rotina>.log e
// nada é impresso quando dá certo. Só um erro fatal sai na tela (e chega por e-mail).
$arquivo_log = $raiz . '/application/logs/cron_' . $rotina . '.log';
if (is_file($arquivo_log) && filesize($arquivo_log) > 5 * 1024 * 1024) {
    @rename($arquivo_log, $arquivo_log . '.1');
}
ob_start(function ($saida) use ($arquivo_log) {
    if ($saida !== '') {
        @file_put_contents($arquivo_log, $saida, FILE_APPEND);
    }
    $erro = error_get_last();
    $fatal = $erro && in_array($erro['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true);
    return $fatal ? $saida : '';
});
echo '== ' . date('Y-m-d H:i:s') . ' ' . $rotina . "\n";
require $raiz . '/index.php';
