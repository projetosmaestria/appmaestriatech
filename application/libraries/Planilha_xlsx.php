<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gera um arquivo .xlsx simples (várias abas, cabeçalho fixo com filtro, texto e número), sem extensão do PHP nem PHPExcel,
 * que não roda no PHP 8. Uso: aba($nome, $colunas, $linhas) para cada aba e gerar(), que devolve o conteúdo do arquivo.
 */
class Planilha_xlsx {

    private $abas = array();

    /**
     * $colunas: array(array(título, largura)). $linhas: arrays com os valores na ordem das colunas; int e float viram
     * número, o resto é texto (nunca fórmula). $filtro: cabeçalho com filtro.
     */
    public function aba($nome, $colunas, $linhas, $filtro = true)
    {
        $this->abas[] = array('nome' => mb_substr(preg_replace('#[\\\\/?*\[\]:]#', ' ', $nome), 0, 31, 'UTF-8'), 'colunas' => $colunas, 'linhas' => $linhas, 'filtro' => $filtro);
        return $this;
    }

    public function gerar()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $principal = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relacoes = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pacote = 'http://schemas.openxmlformats.org/package/2006/';
        $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $tipos = $abas = $rels = $nomes = '';
        $arquivos = array();
        foreach ($this->abas as $i => $a) {
            $n = $i + 1;
            $tipos .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="' . $tipo . 'worksheet+xml"/>';
            $abas .= '<sheet name="' . $this->escapar($a['nome']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="' . $relacoes . '/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            if ($a['filtro']) {
                // O Excel guarda a área do filtro também como nome oculto da aba
                $nomes .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . $this->escapar(str_replace("'", "''", $a['nome'])) . '\'!$A$1:$'
                    . $this->letra(count($a['colunas']) - 1) . '$' . (count($a['linhas']) + 1) . '</definedName>';
            }
            $arquivos['xl/worksheets/sheet' . $n . '.xml'] = $xml . $this->conteudo($a, $principal);
        }
        $estilos = '<styleSheet xmlns="' . $principal . '"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF3C8DBC"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $arquivos = array(
            '[Content_Types].xml' => $xml . '<Types xmlns="' . $pacote . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . $tipo . 'sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $tipo . 'styles+xml"/>' . $tipos . '</Types>',
            '_rels/.rels' => $xml . '<Relationships xmlns="' . $pacote . 'relationships"><Relationship Id="rId1" Type="' . $relacoes . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $xml . '<workbook xmlns="' . $principal . '" xmlns:r="' . $relacoes . '"><sheets>' . $abas . '</sheets>' . ($nomes !== '' ? '<definedNames>' . $nomes . '</definedNames>' : '') . '</workbook>',
            'xl/_rels/workbook.xml.rels' => $xml . '<Relationships xmlns="' . $pacote . 'relationships">' . $rels . '<Relationship Id="rIdEstilos" Type="' . $relacoes . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $xml . $estilos,
        ) + $arquivos;
        return $this->compactar($arquivos);
    }

    private function conteudo($a, $principal)
    {
        $s = '<worksheet xmlns="' . $principal . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        $titulos = array();
        foreach ($a['colunas'] as $i => $c) {
            $s .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (int) $c[1] . '" customWidth="1"/>';
            $titulos[] = $c[0];
        }
        $s .= '</cols><sheetData>' . $this->linha(1, $titulos, 1);
        foreach (array_values($a['linhas']) as $i => $l) {
            $s .= $this->linha($i + 2, $l, 0);
        }
        $s .= '</sheetData>';
        if ($a['filtro']) {
            $s .= '<autoFilter ref="A1:' . $this->letra(count($a['colunas']) - 1) . (count($a['linhas']) + 1) . '"/>';
        }
        return $s . '</worksheet>';
    }

    private function linha($n, $valores, $estilo)
    {
        $s = '<row r="' . $n . '">';
        foreach (array_values($valores) as $i => $v) {
            $ref = 'r="' . $this->letra($i) . $n . '"' . ($estilo ? ' s="' . $estilo . '"' : '');
            if (is_int($v) || is_float($v)) {
                $s .= '<c ' . $ref . '><v>' . str_replace(',', '.', (string) $v) . '</v></c>';
            } elseif ((string) $v !== '') {
                $s .= '<c ' . $ref . ' t="inlineStr"><is><t xml:space="preserve">' . $this->escapar($v) . '</t></is></c>';
            }
        }
        return $s . '</row>';
    }

    private function letra($i)
    {
        return ($i >= 26 ? chr(64 + (int) floor($i / 26)) : '') . chr(65 + $i % 26);
    }

    // Sem os caracteres de controle, que o Excel recusa
    private function escapar($texto)
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $texto), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // Arquivo ZIP com cada parte comprimida (deflate); nomes só com ASCII
    private function compactar($arquivos)
    {
        $dados = '';
        $indice = '';
        $data = ((date('Y') - 1980) << 9) | (date('n') << 5) | date('j');
        $hora = (date('G') << 11) | ((int) date('i') << 5) | ((int) date('s') >> 1);
        foreach ($arquivos as $nome => $conteudo) {
            $comprimido = gzdeflate($conteudo);
            $comum = pack('vvvvvVVVvv', 20, 0, 8, $hora, $data, crc32($conteudo), strlen($comprimido), strlen($conteudo), strlen($nome), 0);
            $indice .= "PK\x01\x02" . pack('v', 20) . $comum . pack('vvvVV', 0, 0, 0, 0, strlen($dados)) . $nome;
            $dados .= "PK\x03\x04" . $comum . $nome . $comprimido;
        }
        return $dados . $indice . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($arquivos), count($arquivos), strlen($indice), strlen($dados), 0);
    }
}
