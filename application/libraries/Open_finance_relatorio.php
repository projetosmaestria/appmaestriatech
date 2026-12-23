<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Apuração do Open Finance em Excel e em PDF (botões da aba Apuração). $dados vem de Open_finance_model::dados_apuracao():
 * apuracao (id, iniciada_em, usuario), resumo e itens. Só monta o arquivo com o que foi gravado: nada é consultado aqui.
 */
class Open_finance_relatorio {

    private $estados = array('ativa' => 'Ativa', 'pendente' => 'Aguardando autorização', 'validacao' => 'Em validação no banco', 'revogada' => 'Revogada',
        'falha' => 'Falha na conexão', 'desligada' => 'Extrato desligado', 'nao_encontrada' => 'Não encontrada');

    public function excel($dados)
    {
        $CI =& get_instance();
        $CI->load->library('planilha_xlsx');
        $r = $dados['resumo'];
        $resumo = array(array('Apuração', 'nº ' . $dados['apuracao']['id'] . ' de ' . $dados['apuracao']['iniciada_em']), array('Feita por', $dados['apuracao']['usuario']));
        foreach ($this->totais($r) as $t) {
            $resumo[] = $t;
        }
        $unidades = array();
        $contas = array();
        foreach ($dados['itens'] as $i) {
            $documento = $this->documento($i['documento']);
            $erro = $i['resultado'] === 'erro';
            $unidades[] = array($i['unidade'], $i['pagador'], $documento, $r['grupos'][$i['resultado']]['rotulo'], $i['habilitacoes_ativas'], $erro ? '' : $i['contas_ativas'],
                $erro ? '' : $i['contas_pendentes'], $erro ? '' : $i['contas_ativas'] - $i['habilitacoes_ativas'], $this->observacao($i));
            foreach ($i['contas'] as $c) {
                $contas[] = array($i['unidade'], $i['pagador'], $documento, $c['banco'], $c['agencia'], $c['conta'], $this->estado($c));
            }
        }
        return $CI->planilha_xlsx
            ->aba('Resumo', array(array('Resumo', 45), array('Quantidade', 32)), $resumo, false)
            ->aba('Unidades', array(array('Unidade', 42), array('Pagador na TecnoSpeed', 42), array('CNPJ', 20), array('Resultado', 34), array('Pode ativar', 13), array('Contas ativas', 15),
                array('Pendentes', 13), array('Diferença', 13), array('Observação', 60)), $unidades)
            ->aba('Contas', array(array('Unidade', 42), array('Pagador na TecnoSpeed', 42), array('CNPJ', 20), array('Banco', 9), array('Agência', 12), array('Conta', 18), array('Situação', 26)), $contas)
            ->gerar();
    }

    public function pdf($dados)
    {
        // O TCPDF antigo gera avisos no PHP 8: não podem sair no meio do arquivo nem encher o log
        $nivel = error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR);
        ob_start();
        try {
            require_once APPPATH . 'third_party/tcpdf/tcpdf.php';
            $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8');
            $pdf->SetTitle('Apuração do Open Finance nº ' . $dados['apuracao']['id']);
            $pdf->setPrintHeader(false);
            $pdf->setFooterFont(array('helvetica', '', 8));
            $pdf->SetMargins(10, 10, 10);
            $pdf->SetFooterMargin(10);
            $pdf->SetAutoPageBreak(true, 14);
            $pdf->SetFont('helvetica', '', 9);
            $pdf->AddPage();
            $pdf->writeHTML($this->html_resumo($dados), true, false, true, false, '');
            foreach ($dados['resumo']['grupos'] as $codigo => $g) {
                $itens = array_filter($dados['itens'], function ($i) use ($codigo) { return $i['resultado'] === $codigo; });
                if ($itens) {
                    $pdf->writeHTML($this->html_grupo($g['rotulo'], $itens, $codigo === 'erro'), true, false, true, false, '');
                }
            }
            $conteudo = $pdf->Output('apuracao.pdf', 'S');
            unset($pdf);
        } finally {
            ob_end_clean();
            error_reporting($nivel);
        }
        return $conteudo;
    }

    // Linhas do resumo: array(rótulo, quantidade)
    private function totais($r)
    {
        $t = array(array('Unidades com habilitação de Open Finance', $r['unidades']), array('Pagadores ativos na TecnoSpeed', $r['pagadores_ativos']));
        foreach ($r['grupos'] as $g) {
            $t[] = array($g['rotulo'], $g['quantidade']);
        }
        $t[] = array('Contas que podem ser ativadas (total)', $r['permitidas']);
        $t[] = array('Contas ativas (total)', $r['contas_ativas']);
        $t[] = array('Contas pendentes de autorização (total)', $r['contas_pendentes']);
        return $t;
    }

    private function html_resumo($dados)
    {
        $a = $dados['apuracao'];
        $h = '<h1 style="font-size:15pt;">Apuração do Open Finance</h1><p>Apuração nº ' . (int) $a['id'] . ' · ' . $this->e($a['iniciada_em']) . ($a['usuario'] !== '' ? ' · ' . $this->e($a['usuario']) : '') . '</p>'
            . '<table border="0.5" cellpadding="3" style="border-color:#d2d6de;">';
        foreach ($this->totais($dados['resumo']) as $t) {
            $h .= '<tr nobr="true"><td width="90mm">' . $this->e($t[0]) . '</td><td width="25mm" align="center"><b>' . (int) $t[1] . '</b></td></tr>';
        }
        return $h . '</table>' . ($dados['resumo']['aviso'] !== '' ? '<p>' . $this->e($dados['resumo']['aviso']) . '</p>' : '');
    }

    private function html_grupo($rotulo, $itens, $erro)
    {
        $larguras = array('82mm', '34mm', '20mm', '20mm', '20mm', '101mm');
        $titulos = array('Unidade / pagador', 'CNPJ', 'Pode ativar', 'Ativas', 'Pendentes', $erro ? 'Erro na consulta' : 'Observação');
        $h = '<h3 style="font-size:11pt;">' . $this->e($rotulo) . ' (' . count($itens) . ')</h3><table border="0.5" cellpadding="3"><thead><tr style="background-color:#3c8dbc;color:#ffffff;">';
        foreach ($titulos as $k => $t) {
            $h .= '<th width="' . $larguras[$k] . '"' . ($k > 1 && $k < 5 ? ' align="center"' : '') . '><b>' . $t . '</b></th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($itens as $i) {
            $nome = '<b>' . $this->e($i['unidade'] !== '' ? $i['unidade'] : $i['pagador']) . '</b>';
            if ($i['pagador'] !== '' && $i['unidade'] !== '' && strcasecmp($i['pagador'], $i['unidade']) !== 0) {
                $nome .= '<br>' . $this->e($i['pagador']);
            }
            $celulas = array($nome, $this->documento($i['documento']), $i['habilitacoes_ativas'], $erro ? '-' : $i['contas_ativas'], $erro ? '-' : $i['contas_pendentes'], $this->e($this->observacao($i)));
            $h .= '<tr nobr="true">';
            foreach ($celulas as $k => $c) {
                $h .= '<td width="' . $larguras[$k] . '"' . ($k > 1 && $k < 5 ? ' align="center"' : '') . '>' . $c . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    private function observacao($i)
    {
        if ($i['resultado'] === 'erro') {
            return $i['erro'];
        }
        $o = array();
        if ($i['situacao'] === 'nao_cadastrado') {
            $o[] = 'CNPJ não cadastrado como pagador na TecnoSpeed';
        } elseif ($i['situacao'] === 'pagador_inativo') {
            $o[] = 'Pagador inativo na TecnoSpeed';
        }
        $dif = $i['contas_ativas'] - $i['habilitacoes_ativas'];
        if ($dif > 0) {
            $o[] = $dif . ($dif === 1 ? ' conta' : ' contas') . ' além do permitido';
        }
        // A pendente ocupa vaga: não conta no que ainda pode ativar
        if ($i['contas_pendentes'] > 0) {
            $o[] = $i['contas_pendentes'] . ($i['contas_pendentes'] === 1 ? ' pendente' : ' pendentes') . ' de autorização';
        }
        $livres = -$dif - $i['contas_pendentes'];
        if ($livres > 0) {
            $o[] = 'pode ativar mais ' . $livres . ($livres === 1 ? ' conta' : ' contas');
        }
        if ($i['unidades_qtd'] > 1) {
            $o[] = $i['unidades_qtd'] . ' unidades com este CNPJ (somadas)';
        }
        return implode('; ', $o);
    }

    private function estado($c)
    {
        $estado = isset($c['estado']) ? $c['estado'] : (!empty($c['ativa']) ? 'ativa' : 'desligada');
        return isset($this->estados[$estado]) ? $this->estados[$estado] : $estado;
    }

    private function documento($d)
    {
        if (strlen($d) === 14) {
            return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d);
        }
        return strlen($d) === 11 ? preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d) : $d;
    }

    private function e($texto)
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
    }
}
