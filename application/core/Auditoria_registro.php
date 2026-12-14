<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Log de auditoria automático (tela Auditoria).
 *
 * A CI_DB de application/core/Auditoria_db.php anota cada inclusão, alteração e exclusão feita pelo usuário logado;
 * no fim da requisição processar() lê o estado final de cada registro, compara campo a campo e grava em `auditorias`
 * o texto ("Usuário Meire alterou Chamado #123 (...): Título de: "A" para "B"") e a lista das alterações em JSON.
 *
 * - Só registra requisições com usuário e empresa na sessão (crons, webhooks e o próprio login ficam de fora).
 * - Tabelas, rótulos e campos ignorados ficam em application/config/auditoria.php; tabela sem configuração usa o nome
 *   do campo com acentos (descricao → Descrição) e o valor formatado (datas, listas, HTML sem tags).
 * - Senhas, tokens e segredos aparecem só como "(alterado)", sem o valor.
 * - O que foi desfeito por rollback não é registrado (o estado final é igual ao inicial).
 * - Qualquer falha aqui é ignorada: a auditoria nunca interrompe a operação do usuário.
 */
class Auditoria_registro {

    const MAXIMO_LINHAS = 200;
    const MAXIMO_TEXTO = 60000;

    private static $fila = array();
    private static $sequencia = 0;
    private static $db = null;
    private static $config = null;
    private static $cache_pk = array();
    private static $cache_valores = array();

    public static function ativo()
    {
        if ((function_exists('is_cli') && is_cli()) || PHP_SAPI === 'cli') {
            return false;
        }
        return !empty($_SESSION['user_id']) && !empty($_SESSION['empresa_id']);
    }

    public static function deve_auditar($tabela)
    {
        if ($tabela === '' || !preg_match('/^[a-z0-9_]+$/', $tabela)) {
            return false;
        }
        $config = self::config();
        if (in_array($tabela, $config['ignorar_tabelas'], true)) {
            return false;
        }
        foreach ($config['ignorar_prefixos'] as $prefixo) {
            if (strpos($tabela, $prefixo) === 0) {
                return false;
            }
        }
        return self::ativo();
    }

    // Valores de qb_set (já escapados para SQL: 'texto', 12, NULL) de volta para valores simples.
    public static function valores_do_set($set)
    {
        $valores = array();
        foreach ((array) $set as $campo => $valor) {
            $campo = trim(str_replace('`', '', $campo));
            if ($valor === null || strtoupper((string) $valor) === 'NULL') {
                $valores[$campo] = null;
            } elseif (is_string($valor) && strlen($valor) >= 2 && $valor[0] === "'" && substr($valor, -1) === "'") {
                $valores[$campo] = str_replace(array("\\'", '\\"', '\\n', '\\r', '\\\\'), array("'", '"', "\n", "\r", '\\'), substr($valor, 1, -1));
            } else {
                $valores[$campo] = $valor;
            }
        }
        return $valores;
    }

    // Sem nenhuma consulta aqui: logo depois do insert, quem chamou ainda vai ler o insert_id(). A chave primária é
    // conferida no processar(); o id gerado pelo AUTO_INCREMENT é a chave primária em todas as tabelas com id.
    public static function anotar_inclusao($db, $tabela, $valores, $id)
    {
        $chave = $id > 0 ? 'R|' . $tabela . '|' . $id : 'S|' . (++self::$sequencia);
        self::enfileirar($db, $chave, array('acao' => 'I', 'tabela' => $tabela, 'pk' => null, 'id' => $id, 'valores' => $valores));
    }

    public static function anotar_alteracao($db, $tabela, $antes, $set)
    {
        if (!$antes) {
            return;
        }
        if (count($antes) > self::MAXIMO_LINHAS) {
            self::enfileirar($db, 'S|' . (++self::$sequencia), array('acao' => 'M', 'tabela' => $tabela, 'valores' => $set));
            return;
        }
        $pk = self::chave_primaria($db, $tabela);
        foreach ($antes as $linha) {
            if ($pk && isset($linha[$pk])) {
                $chave = 'R|' . $tabela . '|' . $linha[$pk];
                if (isset(self::$fila[$chave])) {
                    continue; // já anotado nesta requisição: vale o estado mais antigo
                }
            } else {
                $chave = 'S|' . (++self::$sequencia);
            }
            self::enfileirar($db, $chave, array('acao' => 'A', 'tabela' => $tabela, 'pk' => ($pk && isset($linha[$pk])) ? $pk : null, 'antes' => $linha, 'valores' => $set));
        }
    }

    public static function anotar_exclusao($db, $tabela, $antes)
    {
        $pk = self::chave_primaria($db, $tabela);
        foreach (array_slice($antes, 0, self::MAXIMO_LINHAS) as $linha) {
            $chave = ($pk && isset($linha[$pk])) ? 'R|' . $tabela . '|' . $linha[$pk] : 'S|' . (++self::$sequencia);
            unset(self::$fila[$chave]);
            self::enfileirar($db, $chave, array('acao' => 'E', 'tabela' => $tabela, 'pk' => ($pk && isset($linha[$pk])) ? $pk : null, 'antes' => $linha));
        }
    }

    private static function enfileirar($db, $chave, $entrada)
    {
        if (self::$db === null) {
            self::$db = $db;
            register_shutdown_function(array('Auditoria_registro', 'processar'));
        }
        $entrada['contexto'] = self::contexto();
        self::$fila[$chave] = $entrada;
    }

    private static function contexto()
    {
        $controlador = '';
        $metodo = '';
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $CI = class_exists('CI_Controller', false) ? CI_Controller::get_instance() : null;
        if ($CI && isset($CI->router)) {
            $controlador = $CI->router->fetch_class();
            $metodo = $CI->router->fetch_method();
        } elseif (isset($GLOBALS['RTR']) && is_object($GLOBALS['RTR'])) {
            $controlador = $GLOBALS['RTR']->fetch_class();
            $metodo = $GLOBALS['RTR']->fetch_method();
        }
        if ($CI && isset($CI->input)) {
            $ip = $CI->input->ip_address();
        }
        return array(
            'user_id' => (int) $_SESSION['user_id'],
            'empresa_id' => (int) $_SESSION['empresa_id'],
            'controlador' => strtolower((string) $controlador),
            'metodo' => (string) $metodo,
            'ip' => substr((string) $ip, 0, 45),
            'quando' => date('Y-m-d H:i:s'),
        );
    }

    /* ------------------------------------------------------------------ processamento no fim da requisição */

    public static function processar()
    {
        $fila = self::$fila;
        self::$fila = array();
        $db = self::$db;
        if (!$fila || !$db || empty($db->conn_id)) {
            return;
        }
        foreach ($fila as $entrada) {
            try {
                self::processar_entrada($db, $entrada);
            } catch (Exception $e) {
                log_message('error', 'Auditoria: ' . $e->getMessage());
            } catch (Throwable $e) {
                log_message('error', 'Auditoria: ' . $e->getMessage());
            }
        }
    }

    private static function processar_entrada($db, $entrada)
    {
        $tabela = $entrada['tabela'];
        $alteracoes = array();
        $linha = array();
        $registro_id = null;
        // Na inclusão e na exclusão o registro pai já aparece no título ("Diálogo #9 em Chamado #123").
        $config_tabela = self::config_tabela($tabela);
        $campo_pai = !empty($config_tabela['pai']) ? $config_tabela['pai'][0] : null;

        if ($entrada['acao'] === 'I') {
            $linha = $entrada['valores'];
            $entrada['pk'] = self::chave_primaria($db, $tabela);
            if ($entrada['pk'] && $entrada['id'] > 0) {
                $linha = self::ler_linha($db, $tabela, $entrada['pk'], $entrada['id']);
                if (!$linha) {
                    return; // desfeito (rollback) ou excluído na mesma requisição
                }
                $registro_id = $entrada['id'];
            } elseif ($entrada['pk'] && isset($linha[$entrada['pk']])) {
                $registro_id = $linha[$entrada['pk']];
            }
            foreach ($linha as $campo => $valor) {
                if (self::campo_ignorado($tabela, $campo) || self::vazio($valor) || $campo === $entrada['pk'] || $campo === $campo_pai) {
                    continue;
                }
                $alteracoes[] = self::alteracao($db, $tabela, $campo, null, $valor);
            }
        } elseif ($entrada['acao'] === 'A') {
            $antes = $entrada['antes'];
            if ($entrada['pk']) {
                $registro_id = $antes[$entrada['pk']];
                $depois = self::ler_linha($db, $tabela, $entrada['pk'], $registro_id);
                if (!$depois) {
                    return; // excluído depois na mesma requisição: a exclusão é registrada à parte
                }
            } else {
                $depois = array_merge($antes, array_intersect_key((array) $entrada['valores'], $antes));
            }
            foreach ($depois as $campo => $valor) {
                if (!array_key_exists($campo, $antes) || self::campo_ignorado($tabela, $campo) || self::iguais($antes[$campo], $valor)) {
                    continue;
                }
                $alteracoes[] = self::alteracao($db, $tabela, $campo, $antes[$campo], $valor);
            }
            $linha = $depois;
        } elseif ($entrada['acao'] === 'E') {
            $linha = $entrada['antes'];
            if ($entrada['pk']) {
                $registro_id = $linha[$entrada['pk']];
                if (self::ler_linha($db, $tabela, $entrada['pk'], $registro_id)) {
                    return; // a exclusão foi desfeita
                }
            }
            foreach ($linha as $campo => $valor) {
                if (self::campo_ignorado($tabela, $campo) || self::vazio($valor) || $campo === $entrada['pk'] || $campo === $campo_pai) {
                    continue;
                }
                $alteracoes[] = self::alteracao($db, $tabela, $campo, $valor, null);
            }
        } elseif ($entrada['acao'] === 'M') {
            foreach ((array) $entrada['valores'] as $campo => $valor) {
                if (!self::campo_ignorado($tabela, $campo)) {
                    $alteracoes[] = self::alteracao($db, $tabela, $campo, null, $valor);
                }
            }
        }

        $alteracoes = array_values(array_filter($alteracoes));
        if (!$alteracoes) {
            return;
        }

        $contexto = $entrada['contexto'];
        $usuario = self::nome_usuario($db, $contexto['user_id']);
        $verbos = array('I' => 'incluiu', 'A' => 'alterou', 'E' => 'excluiu', 'M' => 'alterou em massa');
        $titulo = 'Usuário ' . $usuario . ' ' . $verbos[$entrada['acao']] . ' ' . self::descrever_registro($db, $tabela, $registro_id, $linha);

        $linhas_texto = array($titulo . ':');
        foreach ($alteracoes as $alteracao) {
            $linhas_texto[] = '- ' . self::texto_alteracao($entrada['acao'], $alteracao);
        }

        self::gravar($db, array(
            'user_id' => $contexto['user_id'],
            'empresa_id' => $contexto['empresa_id'],
            'controlador' => $contexto['controlador'] !== '' ? $contexto['controlador'] : $tabela,
            'metodo' => $contexto['metodo'] !== '' ? $contexto['metodo'] : 'index',
            'obs' => implode("\n", $linhas_texto),
            'tabela' => $tabela,
            'registro_id' => $registro_id !== null && is_numeric($registro_id) ? (int) $registro_id : null,
            'acao' => $entrada['acao'] === 'M' ? 'A' : $entrada['acao'],
            'alteracoes' => json_encode(array('titulo' => $titulo, 'campos' => $alteracoes), defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0),
            'ip' => $contexto['ip'],
            'created_at' => $contexto['quando'],
        ));
    }

    private static function texto_alteracao($acao, $alteracao)
    {
        if (!empty($alteracao['oculto'])) {
            return $alteracao['rotulo'] . ': (alterado, valor não exibido)';
        }
        $aspas = function ($valor) {
            return $valor === '' || $valor === null ? '(vazio)' : '"' . $valor . '"';
        };
        if ($acao === 'I' || $acao === 'M') {
            return $alteracao['rotulo'] . ': ' . $aspas($alteracao['para']);
        }
        if ($acao === 'E') {
            return $alteracao['rotulo'] . ': ' . $aspas($alteracao['de']);
        }
        return $alteracao['rotulo'] . ' de: ' . $aspas($alteracao['de']) . ' para ' . $aspas($alteracao['para']);
    }

    private static function gravar($db, $dados)
    {
        $conexao = $db->conn_id;
        $montar = function ($dados) use ($conexao) {
            $colunas = array();
            $valores = array();
            foreach ($dados as $coluna => $valor) {
                $colunas[] = '`' . $coluna . '`';
                $valores[] = $valor === null ? 'NULL' : (is_int($valor) ? (string) $valor : "'" . $conexao->real_escape_string((string) $valor) . "'");
            }
            return 'INSERT INTO auditorias (' . implode(',', $colunas) . ') VALUES (' . implode(',', $valores) . ')';
        };

        $ok = false;
        try {
            $ok = $conexao->query($montar($dados));
        } catch (Exception $e) {
            $ok = false;
        } catch (Throwable $e) {
            $ok = false;
        }
        if ($ok) {
            return;
        }

        // Banco ainda sem o script sql/2026-12-14_auditoria_detalhada.sql (colunas novas, utf8 e MEDIUMTEXT):
        // grava o essencial no formato antigo.
        $obs = $dados['obs'];
        if (function_exists('iconv')) {
            $convertido = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $obs);
            if ($convertido !== false) {
                $obs = utf8_encode_compat($convertido);
            }
        }
        $basico = array(
            'user_id' => $dados['user_id'],
            'empresa_id' => $dados['empresa_id'],
            'controlador' => $dados['controlador'],
            'metodo' => $dados['metodo'],
            'obs' => mb_strcut($obs, 0, 60000, 'UTF-8'),
            'created_at' => $dados['created_at'],
        );
        try {
            $conexao->query($montar($basico));
        } catch (Exception $e) {
        } catch (Throwable $e) {
        }
    }

    /* ------------------------------------------------------------------ campos, rótulos e valores */

    private static function config()
    {
        if (self::$config === null) {
            $config = array();
            include(APPPATH . 'config/auditoria.php');
            self::$config = array_merge(array(
                'ignorar_tabelas' => array(),
                'ignorar_prefixos' => array(),
                'ignorar_campos' => array(),
                'campos_ocultos' => '/senha|password/i',
                'campos_usuario' => array(),
                'palavras' => array(),
                'tabelas' => array(),
            ), isset($config['auditoria']) ? $config['auditoria'] : array());
        }
        return self::$config;
    }

    private static function config_tabela($tabela)
    {
        $config = self::config();
        return isset($config['tabelas'][$tabela]) ? $config['tabelas'][$tabela] : array();
    }

    private static function campo_ignorado($tabela, $campo)
    {
        $config = self::config();
        $tabela_config = self::config_tabela($tabela);
        return in_array($campo, $config['ignorar_campos'], true)
            || (isset($tabela_config['ignorar']) && in_array($campo, $tabela_config['ignorar'], true));
    }

    private static function definicao_campo($tabela, $campo)
    {
        $config = self::config();
        $tabela_config = self::config_tabela($tabela);
        $definicao = isset($tabela_config['campos'][$campo]) ? $tabela_config['campos'][$campo] : null;
        if (is_string($definicao)) {
            $definicao = array($definicao, null);
        }
        if (!is_array($definicao)) {
            $definicao = array(self::humanizar($campo), null);
        }
        if ($definicao[1] === null && in_array($campo, $config['campos_usuario'], true)) {
            $definicao[1] = 'usuario';
        }
        if ($definicao[1] === null && preg_match($config['campos_ocultos'], $campo)) {
            $definicao[1] = 'oculto';
        }
        return $definicao;
    }

    private static function alteracao($db, $tabela, $campo, $de, $para)
    {
        list($rotulo, $tipo) = self::definicao_campo($tabela, $campo);
        if ($tipo === 'oculto') {
            return array('campo' => $campo, 'rotulo' => $rotulo, 'de' => null, 'para' => null, 'oculto' => true);
        }
        $de_formatado = self::formatar($db, $tipo, $de);
        $para_formatado = self::formatar($db, $tipo, $para);
        if ($de !== null && $para !== null && $de_formatado === $para_formatado) {
            if ($tipo === 'html' || $tipo === null) {
                $para_formatado .= ' (alteração só na formatação)';
            } else {
                return null;
            }
        }
        return array('campo' => $campo, 'rotulo' => $rotulo, 'de' => $de_formatado, 'para' => $para_formatado);
    }

    private static function formatar($db, $tipo, $valor)
    {
        if (self::vazio($valor)) {
            return '';
        }
        $valor = (string) $valor;

        if ($tipo === 'usuario') {
            return self::nome_usuario($db, (int) $valor);
        }
        if ($tipo === 'usuarios_serial') {
            $ids = @unserialize($valor);
            $nomes = array();
            foreach (is_array($ids) ? $ids : array() as $id) {
                $nomes[] = self::nome_usuario($db, (int) $id);
            }
            sort($nomes);
            return implode(', ', $nomes);
        }
        if ($tipo === 'sim_nao') {
            return in_array(strtoupper($valor), array('1', 'S', 'SIM', 'Y', 'TRUE'), true) ? 'Sim' : 'Não';
        }
        if (is_string($tipo) && strpos($tipo, '.') !== false && is_numeric($valor)) {
            list($tabela, $coluna) = explode('.', $tipo, 2);
            $nome = self::valor_relacionado($db, $tabela, $coluna, (int) $valor);
            return $nome !== '' ? $nome : '#' . (int) $valor;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valor)) {
            return strpos($valor, '0000-00-00') === 0 ? '' : date('d/m/Y H:i:s', strtotime($valor));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return $valor === '0000-00-00' ? '' : date('d/m/Y', strtotime($valor));
        }
        if (preg_match('/^(a|s|i|b|d):\d*[:;]/', $valor)) {
            $lista = @unserialize($valor);
            if ($lista !== false || $valor === 'b:0;') {
                return self::limitar(self::achatar($lista));
            }
        }
        if ($tipo === 'html' || preg_match('/<\/?[a-z][^>]*>/i', $valor)) {
            $valor = preg_replace('/<(br|\/p|\/div|\/li|\/h\d)[^>]*>/i', "\n", $valor);
            $valor = html_entity_decode(strip_tags($valor), ENT_QUOTES, 'UTF-8');
            $valor = trim(preg_replace("/[ \t\x{00A0}]+/u", ' ', preg_replace("/\n\s*\n+/", "\n", $valor)));
        }
        return self::limitar($valor);
    }

    // Lista serializada (ex.: permissões dos grupos) como texto: "chamados: index, edit; users: index".
    private static function achatar($lista)
    {
        if (!is_array($lista)) {
            return is_bool($lista) ? ($lista ? 'Sim' : 'Não') : (string) $lista;
        }
        $associativa = array_keys($lista) !== range(0, count($lista) - 1);
        $partes = array();
        foreach ($lista as $chave => $valor) {
            $texto = is_array($valor) ? implode(', ', array_map(array('Auditoria_registro', 'achatar'), $valor)) : (string) $valor;
            $partes[] = $associativa ? $chave . ': ' . $texto : $texto;
        }
        return implode($associativa ? '; ' : ', ', $partes);
    }

    private static function limitar($texto)
    {
        $texto = self::sem_emoji((string) $texto);
        if (mb_strlen($texto, 'UTF-8') > self::MAXIMO_TEXTO) {
            $texto = mb_substr($texto, 0, self::MAXIMO_TEXTO, 'UTF-8') . '… (cortado)';
        }
        return $texto;
    }

    // A conexão é utf8 (3 bytes): emoji vira entidade (&#128077;), como no módulo de mensagens.
    private static function sem_emoji($texto)
    {
        return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) {
            $codigo = unpack('N', mb_convert_encoding($m[0], 'UCS-4BE', 'UTF-8'));
            return '&#' . $codigo[1] . ';';
        }, $texto);
    }

    private static function vazio($valor)
    {
        return $valor === null || $valor === '' || $valor === '0000-00-00' || $valor === '0000-00-00 00:00:00';
    }

    private static function iguais($a, $b)
    {
        if (self::vazio($a) && self::vazio($b)) {
            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a == (float) $b;
        }
        return (string) $a === (string) $b;
    }

    private static function humanizar($campo)
    {
        $config = self::config();
        $campo = preg_replace('/_id$/', '', strtolower($campo));
        $palavras = array();
        foreach (explode('_', $campo) as $palavra) {
            $palavra = isset($config['palavras'][$palavra]) ? $config['palavras'][$palavra] : $palavra;
            if ($palavra !== '') {
                $palavras[] = $palavra;
            }
        }
        $texto = implode(' ', $palavras);
        return mb_strtoupper(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($texto, 1, null, 'UTF-8');
    }

    // "Chamado #123 (Erro na nota) do Cliente #4 (Loja X)"
    private static function descrever_registro($db, $tabela, $id, $linha)
    {
        $config = self::config_tabela($tabela);
        $texto = isset($config['nome']) ? $config['nome'] : self::humanizar($tabela);
        if ($id !== null && $id !== '') {
            $texto .= ' #' . $id;
        }
        if (!empty($config['descritor']) && isset($linha[$config['descritor']]) && !self::vazio($linha[$config['descritor']])) {
            $descricao = self::formatar($db, null, $linha[$config['descritor']]);
            if (mb_strlen($descricao, 'UTF-8') > 120) {
                $descricao = mb_substr($descricao, 0, 120, 'UTF-8') . '…';
            }
            $texto .= ' (' . $descricao . ')';
        }
        if (!empty($config['pai']) && !empty($linha[$config['pai'][0]])) {
            $pai_tabela = $config['pai'][1];
            $pai_id = (int) $linha[$config['pai'][0]];
            $pai_config = self::config_tabela($pai_tabela);
            $pai_linha = array();
            if (!empty($pai_config['descritor'])) {
                $pai_linha = self::ler_linha($db, $pai_tabela, 'id', $pai_id);
            }
            $texto .= ' em ' . self::descrever_registro($db, $pai_tabela, $pai_id, $pai_linha ? $pai_linha : array());
        }
        return $texto;
    }

    /* ------------------------------------------------------------------ leituras auxiliares (direto na conexão) */

    private static function consultar($db, $sql)
    {
        try {
            $resultado = $db->conn_id->query($sql);
        } catch (Exception $e) {
            return array();
        } catch (Throwable $e) {
            return array();
        }
        if (!$resultado || $resultado === true) {
            return array();
        }
        $linhas = array();
        while ($linha = $resultado->fetch_assoc()) {
            $linhas[] = $linha;
        }
        $resultado->free();
        return $linhas;
    }

    private static function chave_primaria($db, $tabela)
    {
        if (!array_key_exists($tabela, self::$cache_pk)) {
            $chaves = self::consultar($db, "SHOW KEYS FROM `" . $tabela . "` WHERE Key_name = 'PRIMARY'");
            self::$cache_pk[$tabela] = count($chaves) === 1 ? $chaves[0]['Column_name'] : null;
        }
        return self::$cache_pk[$tabela];
    }

    private static function ler_linha($db, $tabela, $pk, $id)
    {
        if (!preg_match('/^[a-z0-9_]+$/', $tabela) || !preg_match('/^[a-zA-Z0-9_]+$/', (string) $pk)) {
            return array();
        }
        $valor = is_numeric($id) ? (string) (0 + $id) : "'" . $db->conn_id->real_escape_string((string) $id) . "'";
        $linhas = self::consultar($db, 'SELECT * FROM `' . $tabela . '` WHERE `' . $pk . '` = ' . $valor . ' LIMIT 1');
        return $linhas ? $linhas[0] : array();
    }

    private static function nome_usuario($db, $id)
    {
        if ($id <= 0) {
            return '';
        }
        $nome = self::valor_relacionado($db, 'users', "CONCAT_WS(' ', first_name, last_name)", $id);
        return $nome !== '' ? $nome : 'Usuário #' . $id;
    }

    private static function valor_relacionado($db, $tabela, $coluna, $id)
    {
        $chave = $tabela . '|' . $coluna . '|' . $id;
        if (!isset(self::$cache_valores[$chave])) {
            self::$cache_valores[$chave] = '';
            if (preg_match('/^[a-z0-9_]+$/', $tabela)) {
                $expressao = preg_match('/^[a-z0-9_]+$/', $coluna) ? '`' . $coluna . '`' : $coluna;
                $linhas = self::consultar($db, 'SELECT ' . $expressao . ' AS valor FROM `' . $tabela . '` WHERE id = ' . (int) $id . ' LIMIT 1');
                if ($linhas) {
                    self::$cache_valores[$chave] = trim(self::formatar($db, null, $linhas[0]['valor']));
                }
            }
        }
        return self::$cache_valores[$chave];
    }
}

if (!function_exists('utf8_encode_compat')) {
    // utf8_encode() está obsoleto no PHP 8.2.
    function utf8_encode_compat($texto)
    {
        return function_exists('mb_convert_encoding') ? mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1') : $texto;
    }
}
