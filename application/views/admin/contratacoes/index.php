<?php
defined('BASEPATH') OR exit('No direct script access allowed');
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content lista-page contratacoes-page">
        <?php if (!$disponivel) { ?>
            <div class="alert alert-warning">Aplique o script <code>sql/2026-12-16_contratacao_produtos.sql</code> no banco para usar esta tela.</div>
        <?php } else { ?>
        <div class="row">
            <div class="col-md-3 col-sm-6"><div class="lista-kpi"><span>Clientes</span><strong id="kpi-clientes">—</strong><small>com produto vigente</small></div></div>
            <div class="col-md-3 col-sm-6"><div class="lista-kpi"><span>Produtos vigentes</span><strong id="kpi-produtos">—</strong><small>somando todos os clientes</small></div></div>
            <div class="col-md-3 col-sm-6"><div class="lista-kpi"><span>Licença + implantação</span><strong id="kpi-unico">—</strong><small>dos produtos vigentes</small></div></div>
            <div class="col-md-3 col-sm-6"><div class="lista-kpi"><span>Manutenção mensal</span><strong id="kpi-manut">—</strong><small>dos produtos vigentes</small></div></div>
        </div>

        <div class="box">
            <div class="box-header with-border lista-toolbar">
                <div class="input-group lista-busca">
                    <input type="search" id="ct-q" class="form-control" placeholder="Buscar cliente, CNPJ ou produto...">
                    <span class="input-group-addon"><i class="fa fa-search"></i></span>
                </div>
                <select id="ct-situacao" class="form-control lista-filtro">
                    <option value="">Todas as situações</option>
                    <option value="ativas">Vigentes e vencendo</option>
                    <option value="vencendo">Vencendo (30 dias)</option>
                    <option value="vencida">Vencidas</option>
                    <option value="desabilitada">Desabilitadas</option>
                </select>
                <select id="ct-produto" class="form-control lista-filtro">
                    <option value="">Todos os produtos</option>
                    <?php foreach ($produtos_filtro as $produto) { ?><option value="<?php echo (int) $produto->id ?>"><?php echo html_escape($produto->nome) ?></option><?php } ?>
                </select>
                <select id="ct-origem" class="form-control lista-filtro">
                    <option value="">Qualquer origem</option>
                    <option value="cliente">Contratado pelo cliente</option>
                    <option value="equipe">Cadastrado pela equipe</option>
                </select>
                <button type="button" class="btn btn-default" id="ct-expandir" title="Expandir ou recolher todos"><i class="fa fa-expand"></i></button>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table lista-tabela" id="ct-tabela">
                    <thead>
                        <tr>
                            <th style="width:28px;"></th>
                            <th>Cliente</th>
                            <th>CNPJ</th>
                            <th class="text-center">Produtos</th>
                            <th class="text-right">Licença</th>
                            <th class="text-right">Manutenção (mensal)</th>
                            <th class="text-right">Implantação</th>
                            <th class="text-right">Total</th>
                            <th>Vigência</th>
                            <th>Situação</th>
                        </tr>
                    </thead>
                    <tbody id="ct-corpo"><tr><td colspan="10" class="text-center text-muted" style="padding:24px;"><i class="fa fa-spinner fa-spin"></i> Carregando...</td></tr></tbody>
                </table>
                <div class="lista-vazio" id="ct-vazio" style="display:none;">Nenhum cliente encontrado.</div>
            </div>
            <div class="box-footer text-muted small" id="ct-rodape"></div>
        </div>
        <?php } ?>
    </section>
</div>

<?php $this->load->view('admin/_partials/lista_estilos'); ?>
<style type="text/css">
    .contratacoes-page .ct-cliente { cursor: pointer; }
    .contratacoes-page .ct-cliente:hover { background: #f7f9fb; }
    .contratacoes-page .ct-seta { color: #999; transition: transform .15s; }
    .contratacoes-page .ct-cliente.aberto .ct-seta { transform: rotate(90deg); color: #3c8dbc; }
    .contratacoes-page .ct-detalhe > td { background: #f9fafb; padding: 0 !important; border-top: 0 !important; }
    .contratacoes-page .ct-itens { margin: 0; background: transparent; }
    .contratacoes-page .ct-itens th { font-size: 11px; text-transform: uppercase; color: #888; font-weight: 600; border-top: 0 !important; }
    .contratacoes-page .ct-itens td { vertical-align: middle !important; }
    .contratacoes-page .ct-itens .ct-inativo td { color: #999; }
    .contratacoes-page .ct-itens tfoot td { font-weight: 700; border-top: 2px solid #d2d6de !important; }
    .contratacoes-page .ct-sub { display: block; font-size: 12px; color: #888; }
    .contratacoes-page .ct-tabelaval { color: #999; cursor: help; }
</style>
<script type="text/javascript">
    window.addEventListener('load', function() {
        if (!$('#ct-corpo').length) { return; }
        var dados = [];
        var hoje = '';
        var abertos = {};

        function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }
        function moeda(v) { return Number(v || 0).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'}); }
        function dataBr(iso) { if (!iso) { return '—'; } var p = String(iso).split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
        function ativa(p) { return p.situacao === 'vigente' || p.situacao === 'vencendo'; }
        // Valores do produto: os contratados; sem eles (cadastro da equipe), o valor de tabela, indicado com *.
        function valores(p) { return p.valores_contratados || p.valores_tabela; }
        function total(v) { return v.licenca + v.manutencao + v.implantacao; }
        var rotuloSituacao = {
            vigente: ['success', 'Vigente'], vencendo: ['warning', 'Vencendo'], vencida: ['danger', 'Vencida'], desabilitada: ['default', 'Desabilitada']
        };
        function selo(situacao) { var s = rotuloSituacao[situacao] || ['default', situacao]; return '<span class="label label-' + s[0] + '">' + s[1] + '</span>'; }

        function passa(p) {
            var sit = $('#ct-situacao').val(), prod = $('#ct-produto').val(), org = $('#ct-origem').val();
            if (sit === 'ativas' && !ativa(p)) { return false; }
            if (sit && sit !== 'ativas' && p.situacao !== sit) { return false; }
            if (prod && String(p.produto_id) !== prod) { return false; }
            if (org && p.origem !== org) { return false; }
            return true;
        }

        function resumo(produtos) {
            var r = {ativos: 0, licenca: 0, manutencao: 0, implantacao: 0, fim: null, situacao: null};
            produtos.forEach(function(p) {
                if (ativa(p)) {
                    var v = valores(p);
                    r.ativos++; r.licenca += v.licenca; r.manutencao += v.manutencao; r.implantacao += v.implantacao;
                    if (r.fim === null || p.fim < r.fim) { r.fim = p.fim; }
                }
            });
            ['vencendo', 'vigente', 'vencida', 'desabilitada'].some(function(s) {
                return produtos.some(function(p) { return p.situacao === s; }) && (r.situacao = s);
            });
            return r;
        }

        function linhasProdutos(produtos) {
            var soma = {licenca: 0, manutencao: 0, implantacao: 0};
            var html = '<table class="table ct-itens"><thead><tr><th>Produto</th><th>Origem</th><th>Período de vigência</th><th>Situação</th>' +
                '<th class="text-right">Licença</th><th class="text-right">Manutenção (mensal)</th><th class="text-right">Implantação</th><th class="text-right">Total</th></tr></thead><tbody>';
            produtos.forEach(function(p) {
                var v = valores(p), tabela = !p.valores_contratados, ok = ativa(p);
                if (ok) { soma.licenca += v.licenca; soma.manutencao += v.manutencao; soma.implantacao += v.implantacao; }
                var mark = tabela ? ' <span class="ct-tabelaval" title="Habilitação cadastrada pela equipe: mostra o valor de tabela atual do produto">*</span>' : '';
                var dias = p.situacao === 'desabilitada' ? '' : (p.dias_restantes >= 0 ? p.dias_restantes + ' dia(s) restantes' : 'venceu há ' + Math.abs(p.dias_restantes) + ' dia(s)');
                html += '<tr class="' + (ok ? '' : 'ct-inativo') + '">' +
                    '<td><strong>' + esc(p.produto) + '</strong>' + (p.demonstracao ? ' <span class="label label-info">demonstração</span>' : '') + '<span class="ct-sub">' + esc(p.aplicacao) + '</span></td>' +
                    '<td>' + (p.origem === 'cliente' ? 'Cliente' : 'Equipe') + (p.contratado_por ? '<span class="ct-sub">' + esc(p.contratado_por) + '</span>' : '') + '</td>' +
                    '<td class="text-nowrap">' + dataBr(p.inicio) + ' a ' + dataBr(p.fim) + '<span class="ct-sub">' + esc(dias) + '</span></td>' +
                    '<td>' + selo(p.situacao) + '</td>' +
                    '<td class="text-right text-nowrap">' + moeda(v.licenca) + mark + '</td>' +
                    '<td class="text-right text-nowrap">' + moeda(v.manutencao) + '</td>' +
                    '<td class="text-right text-nowrap">' + moeda(v.implantacao) + '</td>' +
                    '<td class="text-right text-nowrap"><strong>' + moeda(total(v)) + '</strong></td></tr>';
            });
            html += '</tbody><tfoot><tr><td colspan="4" class="text-right">Total dos produtos vigentes</td>' +
                '<td class="text-right text-nowrap">' + moeda(soma.licenca) + '</td><td class="text-right text-nowrap">' + moeda(soma.manutencao) + '</td>' +
                '<td class="text-right text-nowrap">' + moeda(soma.implantacao) + '</td><td class="text-right text-nowrap">' + moeda(soma.licenca + soma.manutencao + soma.implantacao) + '</td></tr></tfoot></table>';
            return html;
        }

        function desenhar() {
            var termo = $.trim($('#ct-q').val() || '').toLowerCase();
            var html = '', exibidos = 0, k = {clientes: 0, produtos: 0, unico: 0, manut: 0};
            dados.forEach(function(c) {
                var produtos = c.produtos.filter(passa);
                if (!produtos.length) { return; }
                if (termo) {
                    var texto = (c.unidade + ' ' + c.razao_social + ' ' + c.cnpj + ' ' + produtos.map(function(p) { return p.produto; }).join(' ')).toLowerCase();
                    var soDigitos = /^[\d.\/\-\s]+$/.test(termo) ? termo.replace(/\D/g, '') : '';
                    if (texto.indexOf(termo) === -1 && !(soDigitos && texto.indexOf(soDigitos) > -1)) { return; }
                }
                var r = resumo(produtos);
                exibidos++;
                if (r.ativos) { k.clientes++; k.produtos += r.ativos; k.unico += r.licenca + r.implantacao; k.manut += r.manutencao; }
                var aberto = !!abertos[c.id];
                var cnpj = String(c.cnpj || '');
                if (cnpj.length === 14) { cnpj = cnpj.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5'); }
                html += '<tr class="ct-cliente' + (aberto ? ' aberto' : '') + '" data-id="' + c.id + '">' +
                    '<td><i class="fa fa-chevron-right ct-seta"></i></td>' +
                    '<td><div class="lista-nome">' + esc(c.unidade) + '</div>' + (c.razao_social && c.razao_social !== c.unidade ? '<div class="lista-detalhe">' + esc(c.razao_social) + '</div>' : '') + '</td>' +
                    '<td class="text-nowrap">' + esc(cnpj) + '</td>' +
                    '<td class="text-center">' + r.ativos + (r.ativos !== produtos.length ? ' <span class="text-muted">/ ' + produtos.length + '</span>' : '') + '</td>' +
                    '<td class="text-right text-nowrap">' + moeda(r.licenca) + '</td><td class="text-right text-nowrap">' + moeda(r.manutencao) + '</td>' +
                    '<td class="text-right text-nowrap">' + moeda(r.implantacao) + '</td><td class="text-right text-nowrap"><strong>' + moeda(r.licenca + r.manutencao + r.implantacao) + '</strong></td>' +
                    '<td class="text-nowrap">' + (r.fim ? 'até ' + dataBr(r.fim) : '<span class="text-muted">—</span>') + '</td>' +
                    '<td>' + selo(r.situacao) + '</td></tr>';
                if (aberto) { html += '<tr class="ct-detalhe" data-id="' + c.id + '"><td colspan="10">' + linhasProdutos(produtos) + '</td></tr>'; }
            });
            $('#ct-corpo').html(html);
            $('#ct-vazio').toggle(exibidos === 0);
            $('#kpi-clientes').text(k.clientes); $('#kpi-produtos').text(k.produtos);
            $('#kpi-unico').text(moeda(k.unico)); $('#kpi-manut').text(moeda(k.manut));
            $('#ct-rodape').text(exibidos + ' cliente(s) exibido(s). Totais e KPIs consideram só os produtos vigentes (vigente e vencendo). * = valor de tabela do produto, em habilitações cadastradas pela equipe.');
        }

        $('#ct-corpo').on('click', '.ct-cliente', function() {
            var id = $(this).data('id');
            if (abertos[id]) { delete abertos[id]; } else { abertos[id] = true; }
            desenhar();
        });
        var todosAbertos = false;
        $('#ct-expandir').on('click', function() {
            todosAbertos = !todosAbertos;
            abertos = {};
            if (todosAbertos) { dados.forEach(function(c) { abertos[c.id] = true; }); }
            desenhar();
        });
        $('#ct-q').on('input', desenhar);
        $('#ct-situacao, #ct-produto, #ct-origem').on('change', desenhar);

        $.getJSON('<?php echo base_url('contratacoes/dados') ?>').done(function(res) {
            dados = res.clientes || [];
            hoje = res.hoje;
            desenhar();
            if (res.truncado) { $('#ct-rodape').prepend('<span class="text-red">Mostrando só os primeiros ' + dados.length + ' de ' + res.total + ' clientes. </span>'); }
        }).fail(function(xhr) {
            $('#ct-corpo').html('<tr><td colspan="10" class="text-center text-red" style="padding:24px;">' + esc((xhr.responseJSON && xhr.responseJSON.msg) || 'Não foi possível carregar os dados.') + '</td></tr>');
        });
    });
</script>
