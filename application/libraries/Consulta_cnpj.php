<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Consulta de CNPJ na Receita Federal pelos mesmos dois serviços do SAX desktop (uEmpresaData.pas): ReceitaWS primeiro e,
 * se ela falhar (erro, CNPJ não encontrado ou limite de consultas), BrasilAPI. Só falha se as duas falharem.
 *
 * consultar($cnpj) devolve sempre um array:
 *   ok       bool    achou os dados
 *   status   int     status HTTP sugerido para a resposta (200, 404 não encontrado, 502 serviços fora)
 *   fonte    string  'ReceitaWS' ou 'BrasilAPI' (com ok)
 *   dados    array   os campos normalizados (com ok), iguais nas duas fontes
 *   mensagem string  texto para o usuário (sem ok)
 *   detalhes array   o que cada serviço respondeu (sem ok), para o log
 */
class Consulta_cnpj {

    const TEMPO_LIMITE = 12;   // segundos, por serviço
    const TEMPO_CONEXAO = 5;

    public function consultar($cnpj)
    {
        $cnpj = preg_replace('/\D/', '', (string) $cnpj);

        $receitaws = $this->receitaws($cnpj);
        if ($receitaws['ok']) {
            return array('ok' => true, 'status' => 200, 'fonte' => 'ReceitaWS', 'dados' => $receitaws['dados']);
        }

        $brasilapi = $this->brasilapi($cnpj);
        if ($brasilapi['ok']) {
            return array('ok' => true, 'status' => 200, 'fonte' => 'BrasilAPI', 'dados' => $brasilapi['dados']);
        }

        $detalhes = array('ReceitaWS: ' . $receitaws['erro'], 'BrasilAPI: ' . $brasilapi['erro']);
        // A BrasilAPI responde 404 só quando o CNPJ não existe; a ReceitaWS também diz isso, mas com HTTP 200 e status ERROR.
        if ($brasilapi['http'] === 404) {
            return array('ok' => false, 'status' => 404, 'mensagem' => 'CNPJ não encontrado na Receita Federal. Confira o número ou preencha os dados manualmente.', 'detalhes' => $detalhes);
        }
        return array('ok' => false, 'status' => 502, 'mensagem' => 'Não foi possível consultar a Receita Federal agora. Tente de novo em instantes ou preencha os dados manualmente.', 'detalhes' => $detalhes);
    }

    /** 1a tentativa. A ReceitaWS responde status ERROR com a mensagem (CNPJ inválido, não encontrado, excesso de consultas). */
    private function receitaws($cnpj)
    {
        $r = $this->obter('https://www.receitaws.com.br/v1/cnpj/' . $cnpj);
        if ($r['erro'] !== '') {
            return array('ok' => false, 'erro' => $r['erro'], 'http' => $r['http']);
        }
        $json = json_decode($r['corpo'], true);
        if (!is_array($json)) {
            return array('ok' => false, 'erro' => 'resposta que não é JSON (HTTP ' . $r['http'] . ')', 'http' => $r['http']);
        }
        if (strtoupper($this->texto($json, 'status')) === 'ERROR') {
            return array('ok' => false, 'erro' => $this->texto($json, 'message') !== '' ? $this->texto($json, 'message') : 'status ERROR', 'http' => $r['http']);
        }
        if ($this->texto($json, 'nome') === '') {
            return array('ok' => false, 'erro' => 'resposta sem razão social', 'http' => $r['http']);
        }
        return array('ok' => true, 'dados' => $this->normalizar_receitaws($json, $cnpj));
    }

    /** Reserva: BrasilAPI (https://brasilapi.com.br/docs#tag/CNPJ). */
    private function brasilapi($cnpj)
    {
        $r = $this->obter('https://brasilapi.com.br/api/cnpj/v1/' . $cnpj);
        if ($r['erro'] !== '') {
            return array('ok' => false, 'erro' => $r['erro'], 'http' => $r['http']);
        }
        $json = json_decode($r['corpo'], true);
        if (!is_array($json)) {
            return array('ok' => false, 'erro' => 'resposta que não é JSON (HTTP ' . $r['http'] . ')', 'http' => $r['http']);
        }
        if ($r['http'] >= 400) {
            return array('ok' => false, 'erro' => $this->texto($json, 'message') !== '' ? $this->texto($json, 'message') : 'HTTP ' . $r['http'], 'http' => $r['http']);
        }
        if ($this->texto($json, 'razao_social') === '') {
            return array('ok' => false, 'erro' => 'resposta sem razão social', 'http' => $r['http']);
        }
        return array('ok' => true, 'dados' => $this->normalizar_brasilapi($json, $cnpj));
    }

    /** Campos da ReceitaWS no formato único da consulta. */
    public function normalizar_receitaws($j, $cnpj)
    {
        $atividade = isset($j['atividade_principal'][0]) && is_array($j['atividade_principal'][0]) ? $j['atividade_principal'][0] : array();
        $cnae = isset($atividade['code']) ? preg_replace('/\D/', '', (string) $atividade['code']) : '';
        $razao = $this->texto($j, 'nome');
        $fantasia = $this->texto($j, 'fantasia');
        return $this->montar(array(
            'cnpj' => $cnpj,
            'razao_social' => $razao,
            'fantasia' => $fantasia,
            'situacao' => $this->texto($j, 'situacao'),
            'motivo_situacao' => $this->texto($j, 'motivo_situacao'),
            'abertura' => $this->texto($j, 'abertura'),
            'tipo' => $this->texto($j, 'tipo'),
            'logradouro' => $this->texto($j, 'logradouro'),
            'numero' => $this->texto($j, 'numero'),
            'complemento' => $this->texto($j, 'complemento'),
            'bairro' => $this->texto($j, 'bairro'),
            'cidade' => $this->texto($j, 'municipio'),
            'uf' => $this->texto($j, 'uf'),
            'cep' => $this->texto($j, 'cep'),
            // A ReceitaWS pode trazer dois telefones separados por " / ": vale o primeiro
            'telefone' => $this->primeiro_telefone($this->texto($j, 'telefone')),
            'email' => $this->texto($j, 'email'),
            'cnae' => $cnae,
            'cnae_descricao' => isset($atividade['text']) ? trim((string) $atividade['text']) : '',
            'codigo_ibge' => '',
        ));
    }

    /** Campos da BrasilAPI no formato único da consulta (mesmo mapeamento do SAX desktop). */
    public function normalizar_brasilapi($j, $cnpj)
    {
        $telefone = $this->telefone_formatado($this->texto($j, 'ddd_telefone_1'));
        if ($telefone === '') {
            $telefone = $this->telefone_formatado($this->texto($j, 'ddd_telefone_2'));
        }
        return $this->montar(array(
            'cnpj' => $cnpj,
            'razao_social' => $this->texto($j, 'razao_social'),
            'fantasia' => $this->texto($j, 'nome_fantasia'),
            'situacao' => $this->texto($j, 'descricao_situacao_cadastral'),
            'motivo_situacao' => $this->texto($j, 'descricao_motivo_situacao_cadastral'),
            'abertura' => $this->data_br($this->texto($j, 'data_inicio_atividade')),
            'tipo' => $this->texto($j, 'descricao_identificador_matriz_filial'),
            // A ReceitaWS traz o tipo junto do logradouro (RUA TEOFILO...); a BrasilAPI separa
            'logradouro' => trim($this->texto($j, 'descricao_tipo_de_logradouro') . ' ' . $this->texto($j, 'logradouro')),
            'numero' => $this->texto($j, 'numero'),
            'complemento' => $this->texto($j, 'complemento'),
            'bairro' => $this->texto($j, 'bairro'),
            'cidade' => $this->texto($j, 'municipio'),
            'uf' => $this->texto($j, 'uf'),
            'cep' => $this->texto($j, 'cep'),
            'telefone' => $telefone,
            'email' => $this->texto($j, 'email'),
            'cnae' => preg_replace('/\D/', '', $this->texto($j, 'cnae_fiscal')),
            'cnae_descricao' => $this->texto($j, 'cnae_fiscal_descricao'),
            'codigo_ibge' => $this->texto($j, 'codigo_municipio_ibge'),
        ));
    }

    /** Aplica o formato e os limites dos campos do cadastro de filial (razão 80, fantasia 150, número 10, telefone 15). */
    private function montar($d)
    {
        $cep = preg_replace('/\D/', '', $d['cep']);
        $d['cep'] = strlen($cep) === 8 ? substr($cep, 0, 5) . '-' . substr($cep, 5) : $d['cep'];
        $d['email'] = strtolower($d['email']);
        // Sem nome fantasia na Receita, o cadastro usa a razão social (é o nome que aparece nas telas e nos chamados)
        if ($d['fantasia'] === '') {
            $d['fantasia'] = $d['razao_social'];
        }
        $d['razao_social'] = $this->cortar($d['razao_social'], 80);
        $d['fantasia'] = $this->cortar($d['fantasia'], 150);
        $d['numero'] = $this->cortar($d['numero'], 10);
        $d['telefone'] = $this->cortar($d['telefone'], 15);
        $d['email'] = $this->cortar($d['email'], 150);
        $cnae = $d['cnae'];
        $d['cnae_formatado'] = strlen($cnae) === 7 ? substr($cnae, 0, 2) . '.' . substr($cnae, 2, 2) . '-' . substr($cnae, 4, 1) . '-' . substr($cnae, 5, 2) : $cnae;
        return $d;
    }

    /** GET com tempo limite. Devolve http, corpo e erro ('' quando a chamada em si funcionou). */
    private function obter($url)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::TEMPO_CONEXAO);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TEMPO_LIMITE);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));
        curl_setopt($ch, CURLOPT_USERAGENT, 'MaestriaTech-Portal/1.0');
        $corpo = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = $corpo === false ? curl_error($ch) : '';
        curl_close($ch);
        return array('http' => $http, 'corpo' => $corpo === false ? '' : (string) $corpo, 'erro' => $erro !== '' ? $erro : ($corpo === false ? 'sem resposta' : ''));
    }

    /** Texto de um campo do JSON: ausente, null ou não escalar vira vazio. */
    private function texto($j, $chave)
    {
        return isset($j[$chave]) && is_scalar($j[$chave]) ? trim((string) $j[$chave]) : '';
    }

    private function cortar($texto, $limite)
    {
        return function_exists('mb_substr') ? mb_substr($texto, 0, $limite, 'UTF-8') : substr($texto, 0, $limite);
    }

    private function primeiro_telefone($texto)
    {
        $partes = explode('/', $texto);
        return trim($partes[0]);
    }

    /** 4198130414 -> (41) 9813-0414; 11 dígitos -> (41) 99813-0414; zeros ou vazio -> ''. */
    private function telefone_formatado($telefone)
    {
        $d = preg_replace('/\D/', '', $telefone);
        if ($d === '' || (int) $d === 0) {
            return '';
        }
        if (strlen($d) === 10) {
            return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 4) . '-' . substr($d, 6, 4);
        }
        if (strlen($d) === 11) {
            return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7, 4);
        }
        return $d;
    }

    /** 2025-01-13 -> 13/01/2025 (mesmo formato da ReceitaWS). */
    private function data_br($data)
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : $data;
    }
}
