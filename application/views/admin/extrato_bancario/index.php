<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Extrato bancário (chamado 52445): extrato das contas do cliente no Open Finance, trazido pela rotina automática do
// Xkey Chamados. Dados por AJAX (dados), no DOM só por .text().
// Usuário com acesso a mais de uma unidade: filtro por unidade antes da conta ($unidades vem do controller).
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content eb-page">
        <?php if (!empty($message)) { echo $message; } ?>

        <div class="eb-topo">
        <?php if ($pode_logs) { ?>
            <nav class="eb-abas">
                <a href="#" class="is-ativa" data-aba="extrato"><i class="fa fa-bank"></i> Extrato</a>
                <a href="#" data-aba="revogado"><i class="fa fa-ban"></i> Revogado</a>
                <a href="#" data-aba="logs"><i class="fa fa-list-alt"></i> Logs</a>
            </nav>
        <?php } ?>
        </div>

        <div id="eb-aba-extrato">
        <?php // Com unidade para escolher, os filtros aparecem mesmo sem nenhuma conta (todas revogadas, por exemplo)
        $mostra_extrato = $contas || $unidades; ?>
        <?php if (!$mostra_extrato) { ?>
            <div class="box">
                <div class="box-body eb-vazio">
                    <i class="fa fa-bank fa-2x"></i>
                    <p>Nenhuma conta bancária no Open Finance para o seu usuário.</p>
                    <p class="eb-sub">Para ver o extrato aqui, fale com a MaestriaTech: a conta é configurada pela equipe da MaestriaTech, dentro da quantidade de contas contratada.</p>
                    <p class="eb-sub">Conta com a autorização revogada volta a aparecer aqui depois que o titular autorizar de novo no banco.</p>
                </div>
            </div>
        <?php } else { ?>
            <div class="box">
                <div class="box-header with-border eb-toolbar">
                    <?php $com_filtro = count($unidades) > 1; ?>
                    <?php if ($com_filtro) { ?>
                        <div class="eb-combo" id="eb-unidade-combo">
                            <input type="text" id="eb-unidade-busca" class="form-control" placeholder="Digite ou escolha a unidade" autocomplete="off" title="Unidade">
                            <i class="fa fa-caret-down eb-combo-seta"></i>
                            <ul class="eb-combo-lista" id="eb-unidade-lista" style="display:none"></ul>
                        </div>
                    <?php } ?>
                    <select id="eb-conta" class="form-control eb-conta" <?php echo $com_filtro ? 'disabled' : '' ?>>
                        <?php if ($com_filtro) { ?>
                            <option value="">Selecione uma unidade</option>
                        <?php } else { ?>
                            <?php foreach ($contas as $c) { ?>
                                <option value="<?php echo (int) $c['id'] ?>"><?php echo html_escape($c['nome']) ?></option>
                            <?php } ?>
                        <?php } ?>
                    </select>
                    <label class="eb-rotulo" for="eb-inicio">De</label>
                    <input type="date" id="eb-inicio" class="form-control eb-data">
                    <label class="eb-rotulo" for="eb-fim">até</label>
                    <input type="date" id="eb-fim" class="form-control eb-data">
                    <button type="button" class="btn btn-primary" id="eb-consultar"><i class="fa fa-search"></i> Consultar</button>
                    <a href="#" class="btn btn-default" id="eb-csv"><i class="fa fa-file-excel-o"></i> Exportar</a>
                    <?php if ($pode_logs) { ?>
                        <button type="button" class="btn btn-warning" id="eb-hash" disabled title="Corrigir o hash, revogar a conexão ou gerar link novo da conta selecionada (só a equipe da MaestriaTech)"><i class="fa fa-wrench"></i> Gerenciar conexão</button>
                    <?php } ?>
                </div>
                <div class="box-body">
                    <div id="eb-aviso-revogadas"></div>
                    <div class="eb-info" id="eb-info"></div>
                    <div class="row">
                        <div class="col-md-3 col-sm-6"><div class="eb-kpi"><span>Saldo no banco</span><strong id="eb-saldo">–</strong><small id="eb-saldo-em"></small></div></div>
                        <div class="col-md-3 col-sm-6"><div class="eb-kpi"><span>Entradas no período</span><strong class="text-green" id="eb-entradas">–</strong><small>lançadas pelo banco</small></div></div>
                        <div class="col-md-3 col-sm-6"><div class="eb-kpi"><span>Saídas no período</span><strong class="text-red" id="eb-saidas">–</strong><small>lançadas pelo banco</small></div></div>
                        <div class="col-md-3 col-sm-6"><div class="eb-kpi"><span>Resultado do período</span><strong id="eb-resultado">–</strong><small>entradas menos saídas</small></div></div>
                    </div>
                    <div id="eb-alerta"></div>
                </div>
                <div class="box-body table-responsive no-padding">
                    <table class="table eb-tabela">
                        <thead>
                            <tr>
                                <th style="width:100px">Data</th>
                                <th>Descrição</th>
                                <th style="width:170px">CNPJ/CPF</th>
                                <th style="width:140px" class="text-right">Entrada</th>
                                <th style="width:140px" class="text-right">Saída</th>
                            </tr>
                        </thead>
                        <tbody id="eb-linhas"></tbody>
                    </table>
                </div>
                <div class="box-body eb-paginacao" id="eb-paginacao" style="display:none">
                    <span class="eb-sub" id="eb-pag-total"></span>
                    <label class="eb-sub eb-pag-tamanho">Linhas por página
                        <select id="eb-pag-tamanho" class="form-control input-sm">
                            <option>25</option>
                            <option selected>50</option>
                            <option>100</option>
                            <option>200</option>
                        </select>
                    </label>
                    <ul class="pagination pagination-sm" id="eb-pag-botoes"></ul>
                </div>
                <div class="box-footer eb-sub">
                    O extrato é atualizado automaticamente pelo Open Finance às 04:00, 04:30, 10:00, 10:30 e 14:00. Lançamentos <em>pendentes</em> ainda não foram
                    efetivados pelo banco e não entram nos totais.
                </div>
            </div>
        <?php } ?>
        </div>

        <?php if ($pode_logs) { ?>
            <div id="eb-aba-revogado" style="display:none">
                <div class="box">
                    <div class="box-header with-border eb-toolbar">
                        <div class="eb-combo">
                            <input type="text" id="eb-rev-unidade" class="form-control" placeholder="Todas as unidades (digite para buscar)" autocomplete="off" title="Unidade com conta revogada">
                            <i class="fa fa-caret-down eb-combo-seta"></i>
                            <ul class="eb-combo-lista" id="eb-rev-unidade-lista" style="display:none"></ul>
                        </div>
                        <input type="search" id="eb-rev-busca" class="form-control eb-conta" placeholder="Conta, CNPJ/CPF ou mensagem">
                        <button type="button" class="btn btn-default" id="eb-rev-atualizar"><i class="fa fa-refresh"></i> Atualizar</button>
                        <span class="eb-sub" id="eb-rev-total" style="margin-left:auto"></span>
                    </div>
                    <div id="eb-rev-alerta"></div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table eb-tabela">
                            <thead>
                                <tr>
                                    <th>Unidade</th>
                                    <th>Conta</th>
                                    <th style="width:150px">Titular</th>
                                    <th style="width:130px">Revogada em</th>
                                    <th style="width:150px">Revogada por</th>
                                    <th>Mensagem da TecnoSpeed</th>
                                    <th style="width:170px">Situação agora</th>
                                    <th style="width:50px"></th>
                                </tr>
                            </thead>
                            <tbody id="eb-rev-linhas"></tbody>
                        </table>
                    </div>
                    <div class="box-footer eb-sub">
                        A conta revogada sai da aba Extrato e fica aqui até o titular autorizar de novo no banco. Quando o banco libera, ela volta
                        sozinha para o Extrato.
                    </div>
                </div>
            </div>
            <div id="eb-aba-logs" style="display:none">
                <div class="box">
                    <div class="box-header with-border eb-toolbar">
                        <label class="eb-rotulo" for="eb-log-de">De</label>
                        <input type="date" id="eb-log-de" class="form-control eb-data" value="<?php echo date('Y-m-d', strtotime('-7 days')) ?>">
                        <label class="eb-rotulo" for="eb-log-ate">até</label>
                        <input type="date" id="eb-log-ate" class="form-control eb-data" value="<?php echo date('Y-m-d') ?>">
                        <select id="eb-log-origem" class="form-control eb-conta" style="min-width:200px" title="Origem">
                            <option value="">Todas as origens</option>
                            <option value="API">API (sistema do cliente pelo token)</option>
                            <option value="TECNOSPEED">TecnoSpeed (chamadas ao provedor)</option>
                            <option value="ROTINA">Rotina automática (mudanças de situação)</option>
                            <option value="CRON">Execuções da rotina (arquivo do cron)</option>
                            <option value="TELA">MaestriaTech (tela)</option>
                        </select>
                        <input type="search" id="eb-log-busca" class="form-control eb-conta" placeholder="CNPJ/CPF, conta, cliente ou mensagem">
                        <label class="eb-rotulo" style="font-weight:normal"><input type="checkbox" id="eb-log-erros"> Só erros</label>
                        <button type="button" class="btn btn-primary" id="eb-log-filtrar"><i class="fa fa-search"></i> Filtrar</button>
                        <span class="eb-sub" id="eb-log-total" style="margin-left:auto"></span>
                    </div>
                    <div id="eb-log-alerta"></div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table eb-tabela">
                            <thead>
                                <tr>
                                    <th style="width:150px">Data/Hora</th>
                                    <th style="width:110px">Origem</th>
                                    <th style="width:210px">Ação</th>
                                    <th>Cliente / titular</th>
                                    <th>Conta</th>
                                    <th style="width:90px">Resultado</th>
                                    <th>Mensagem</th>
                                    <th style="width:50px"></th>
                                </tr>
                            </thead>
                            <tbody id="eb-log-linhas"></tbody>
                        </table>
                    </div>
                    <div class="box-footer text-center" id="eb-log-mais" style="display:none">
                        <button type="button" class="btn btn-default btn-sm"><i class="fa fa-angle-double-down"></i> Carregar mais</button>
                    </div>
                </div>
            </div>

            <div id="eb-hash-modal" class="modal fade" role="dialog" aria-labelledby="eb-hash-titulo">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="eb-hash-titulo">Gerenciar conexão</h4>
                            <div class="eb-sub" id="eb-hash-sub"></div>
                        </div>
                        <div class="modal-body">
                            <div id="eb-hash-alerta"></div>
                            <p class="eb-sub">Cada cadastro da conta na TecnoSpeed tem um hash. Se a conta foi cadastrada mais de uma vez, use o hash que tem a
                                conexão ativa: a conta passa a <b>liberada</b> e o extrato vem no próximo horário automático. "Procurar na TecnoSpeed" faz isso sozinho,
                                como no ERP.</p>
                            <div class="table-responsive">
                                <table class="table table-condensed eb-tabela">
                                    <thead><tr><th>Hash</th><th>Situação na TecnoSpeed</th><th>Origem</th><th>Visto em</th><th></th></tr></thead>
                                    <tbody id="eb-hash-linhas"></tbody>
                                </table>
                            </div>
                            <div class="eb-caixa">
                                <h5><i class="fa fa-ban"></i> Revogar a conexão</h5>
                                <p class="eb-sub">Remove a autorização atual da conta na TecnoSpeed (ex.: autorizada na conta pessoal em vez da PJ) e gera um
                                    link novo, no mesmo cadastro, para o titular autorizar de novo. Peça também ao titular para cancelar o compartilhamento
                                    no app do banco.</p>
                                <button type="button" class="btn btn-danger" id="eb-revogar"><i class="fa fa-ban"></i> Revogar conexão e gerar link novo</button>
                                <div id="eb-revogar-link" class="eb-sub" style="margin-top:8px"></div>
                                <hr>
                            </div>
                            <div class="eb-caixa" id="eb-caixa" style="display:none">
                                <h5><i class="fa fa-bank"></i> Conta da Caixa: operação</h5>
                                <p class="eb-sub">A Caixa identifica a conta pela operação junto com o número. Sem ela, o link do Open Finance mostra
                                    "Não foi possível carregar os dados da conta". Grave a operação (ex.: 003 conta corrente de empresa, 001 pessoa física):
                                    a TecnoSpeed atualiza o mesmo cadastro (sem criar outro hash) e gera o link novo para o titular autorizar.</p>
                                <div class="eb-toolbar">
                                    <input type="text" id="eb-caixa-operacao" class="form-control" style="width:140px" maxlength="4" placeholder="Operação">
                                    <button type="button" class="btn btn-default" id="eb-caixa-gravar"><i class="fa fa-refresh"></i> Gravar operação e gerar link novo</button>
                                </div>
                                <div id="eb-caixa-link" class="eb-sub" style="margin-top:8px"></div>
                                <hr>
                            </div>
                            <div class="eb-toolbar">
                                <input type="text" id="eb-hash-novo" class="form-control" style="flex:1 1 320px" placeholder="Ou cole o hash certo (accountHash da TecnoSpeed)">
                                <button type="button" class="btn btn-default" id="eb-hash-usar"><i class="fa fa-check"></i> Usar este hash</button>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Fechar</button>
                            <button type="button" class="btn btn-warning" id="eb-hash-procurar"><i class="fa fa-search"></i> Procurar na TecnoSpeed e corrigir</button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="eb-log-modal" class="modal fade" role="dialog" aria-labelledby="eb-log-modal-titulo">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="eb-log-modal-titulo"></h4>
                            <div class="eb-sub" id="eb-log-modal-sub"></div>
                        </div>
                        <div class="modal-body" id="eb-log-modal-corpo"></div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Fechar</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php } ?>
    </section>
</div>

<style>
    .eb-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .eb-conta { width: auto; min-width: 260px; max-width: 420px; }
    .eb-data { width: 160px; }
    .eb-rotulo { margin: 0; font-weight: 600; color: #555; }
    .eb-info { margin-bottom: 12px; font-size: 13px; color: #555; }
    .eb-kpi { background: #fff; border: 1px solid #e3e6ea; border-radius: 6px; padding: 12px 14px; margin-bottom: 12px; }
    .eb-kpi span { display: block; color: #777; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
    .eb-kpi strong { display: block; font-size: 22px; line-height: 1.3; }
    .eb-kpi small { color: #999; }
    .eb-tabela > thead > tr > th { border-bottom: 2px solid #d2d6de; background: #f4f6f8; }
    .eb-tabela > tbody > tr:nth-child(even) > td { background-color: #f7f9fb; }
    .eb-tabela > tbody > tr.is-pendente > td { color: #999; font-style: italic; }
    .eb-valor { text-align: right; white-space: nowrap; font-family: Consolas, monospace; }
    .eb-sub { font-size: 12px; color: #777; }
    .eb-vazio { padding: 40px !important; text-align: center; color: #777; }
    .eb-combo { position: relative; min-width: 260px; max-width: 380px; flex: 0 1 320px; }
    .eb-combo input { padding-right: 26px; }
    .eb-combo-seta { position: absolute; right: 10px; top: 10px; color: #777; pointer-events: none; }
    .eb-combo-lista { position: absolute; z-index: 1050; left: 0; right: 0; top: 100%; max-height: 280px; overflow-y: auto; margin: 2px 0 0; padding: 4px 0;
        list-style: none; background: #fff; border: 1px solid #d2d6de; border-radius: 4px; box-shadow: 0 6px 16px rgba(0, 0, 0, .15); }
    .eb-combo-lista li { padding: 6px 12px; cursor: pointer; }
    .eb-combo-lista li:hover, .eb-combo-lista li.is-ativo { background: #3c8dbc; color: #fff; }
    .eb-combo-lista li.is-vazio { color: #999; cursor: default; background: none; }
    .eb-paginacao { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; border-top: 1px solid #e3e6ea; }
    .eb-paginacao .pagination { margin: 0 0 0 auto; }
    .eb-pag-tamanho { margin: 0; font-weight: normal; }
    .eb-pag-tamanho select { display: inline-block; width: auto; margin-left: 4px; }
    .eb-caixa h5 { font-weight: 600; margin-top: 0; }
    .swal2-container { z-index: 20000 !important; }
    .eb-topo { display: flex; align-items: center; margin-bottom: 15px; }
    .eb-topo > .btn { margin-left: auto; flex-shrink: 0; }
    .eb-abas { display: flex; flex-wrap: wrap; gap: 4px; }
    .eb-abas a { padding: 8px 16px; color: #555; border-bottom: 3px solid transparent; margin-bottom: -1px; font-weight: 600; }
    .eb-abas a:hover { color: #3c8dbc; }
    .eb-abas a.is-ativa { color: #3c8dbc; border-bottom-color: #3c8dbc; }
    .eb-log-detalhe { max-height: 420px; overflow: auto; font-size: 12px; white-space: pre-wrap; word-break: break-all; }
</style>

<script type="text/javascript">
    // Select com busca por digitação: um input e uma <ul> dentro de .eb-combo.
    // o = {input, lista: seletores; itens(): [{id, nome}]; escolhido(): item ou null; aoEscolher(item ou null); vazio: texto}
    // Digitar por cima da escolha chama aoEscolher(null). O texto do input é cuidado aqui. Devolve {texto(): mostra o escolhido}.
    function ebCombo(o) {
        var $input = $(o.input);
        var $lista = $(o.lista);
        function semAcento(t) {
            return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        }
        function texto() {
            var e = o.escolhido();
            $input.val(e ? e.nome : '');
        }
        function listar(todos) {
            var termo = todos ? '' : semAcento($input.val());
            var e = o.escolhido();
            $lista.empty();
            $.each(o.itens(), function (i, u) {
                if (!termo || semAcento(u.nome).indexOf(termo) !== -1) {
                    $('<li>').text(u.nome).attr('data-id', u.id).toggleClass('is-ativo', !!e && e.id === u.id).appendTo($lista);
                }
            });
            if (!$lista.children().length) { $('<li class="is-vazio">').text(o.vazio).appendTo($lista); }
            $lista.show();
        }
        $input
            .on('focus click', function () { $(this).select(); listar(!!o.escolhido()); })
            .on('input', function () {
                if (o.escolhido()) { o.aoEscolher(null); }
                listar();
            })
            .on('keydown', function (e) {
                var $itens = $lista.find('li[data-id]');
                var $ativo = $itens.filter('.is-ativo');
                var i = $itens.index($ativo);
                if (e.which === 40 || e.which === 38) {
                    e.preventDefault();
                    i = e.which === 40 ? Math.min(i + 1, $itens.length - 1) : Math.max(i - 1, 0);
                    $itens.removeClass('is-ativo').eq(i).addClass('is-ativo');
                    var li = $itens.get(i);
                    if (li) { li.scrollIntoView({block: 'nearest'}); }
                } else if (e.which === 13) {
                    e.preventDefault();
                    var $pega = $ativo.length ? $ativo : $itens.first();
                    if ($pega.length) { $pega.trigger('mousedown'); }
                } else if (e.which === 27) {
                    $lista.hide();
                }
            })
            .on('blur', function () {
                // Texto que não é de um item: volta para o escolhido (ou vazio)
                setTimeout(function () { $lista.hide(); texto(); }, 150);
            });
        $lista.on('mousedown', 'li[data-id]', function (e) {
            e.preventDefault();
            var id = Number($(this).attr('data-id'));
            o.aoEscolher($.grep(o.itens(), function (u) { return u.id === id; })[0] || null);
            texto();
            $lista.hide();
        });
        return {texto: texto};
    }

    window.addEventListener('load', function () {
        var urlBase = '<?php echo site_url('extrato_bancario') ?>/';
        var contas = <?php echo json_encode($contas) ?>;
        if (!$('#eb-conta').length) { return; }

        function el(tag, classe, texto) {
            var $e = $('<' + tag + '>');
            if (classe) { $e.attr('class', classe); }
            if (texto !== undefined && texto !== null) { $e.text(String(texto)); }
            return $e;
        }
        function moeda(v) {
            return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
        function iso(d) {
            return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
        }
        function conta() {
            var id = Number($('#eb-conta').val());
            return $.grep(contas, function (c) { return c.id === id; })[0];
        }
        function alerta(tipo, texto) {
            var $onde = $('#eb-alerta').empty();
            if (texto) { $onde.append(el('div', 'alert alert-' + tipo, texto)); }
        }
        function parametros() {
            return {conta: $('#eb-conta').val(), inicio: $('#eb-inicio').val(), fim: $('#eb-fim').val()};
        }

        function mostrarConta() {
            var c = conta();
            var partes = [c.detalhe];
            if (!c.liberada) { partes.push('Situação: ' + c.situacao + ' (o extrato aparece depois que o banco liberar)'); }
            if (c.ultima_sinc) { partes.push('Última atualização: ' + c.ultima_sinc); }
            if (c.sincronizado_ate) { partes.push('Extrato até ' + c.sincronizado_ate); }
            $('#eb-info').text(partes.join(' · '));
            $('#eb-saldo').text(c.saldo === null ? '–' : moeda(c.saldo));
            $('#eb-saldo-em').text(c.saldo_em ? 'em ' + c.saldo_em : 'ainda não lido');
            if (c.erro) { alerta('warning', 'A última atualização automática desta conta não deu certo. O extrato abaixo mostra o que foi trazido até então; se continuar sem atualizar, fale com a MaestriaTech.'); }
        }

        // Paginação só na tela: a consulta traz o período inteiro e a tabela mostra uma página por vez
        var transacoes = [];
        var pagina = 1;
        function limparPaginacao() {
            transacoes = [];
            $('#eb-paginacao').hide();
        }
        function mostrarPagina(n) {
            var tamanho = Number($('#eb-pag-tamanho').val()) || 50;
            var paginas = Math.max(1, Math.ceil(transacoes.length / tamanho));
            pagina = Math.min(Math.max(1, n), paginas);
            var de = (pagina - 1) * tamanho;
            var $tbody = $('#eb-linhas').empty();
            $.each(transacoes.slice(de, de + tamanho), function (i, t) {
                var $tr = el('tr', t.pendente ? 'is-pendente' : '');
                $tr.append(el('td', '', t.data));
                var $d = el('td', '', t.descricao);
                if (t.documento) { $d.append(el('div', 'eb-sub', 'Documento ' + t.documento)); }
                if (t.pendente) { $d.append(document.createTextNode(' ')).append(el('span', 'label label-default', 'Pendente')); }
                $tr.append($d).append(el('td', 'eb-sub', t.contraparte));
                $tr.append(el('td', 'eb-valor text-green', t.tipo === 'C' ? moeda(t.valor) : ''));
                $tr.append(el('td', 'eb-valor text-red', t.tipo === 'D' ? moeda(t.valor) : ''));
                $tbody.append($tr);
            });

            $('#eb-pag-total').text((de + 1).toLocaleString('pt-BR') + ' a ' + Math.min(de + tamanho, transacoes.length).toLocaleString('pt-BR')
                + ' de ' + transacoes.length.toLocaleString('pt-BR') + (transacoes.length === 1 ? ' lançamento' : ' lançamentos'));
            var $botoes = $('#eb-pag-botoes').empty().toggle(paginas > 1);
            function botao(texto, destino, titulo, classe) {
                var $a = el(classe ? 'span' : 'a', '', texto).attr('title', titulo);
                if (!classe) { $a.attr({href: '#', 'data-pagina': destino}); }
                $botoes.append(el('li', classe).append($a));
            }
            botao('«', 1, 'Primeira página', pagina === 1 ? 'disabled' : '');
            botao('‹', pagina - 1, 'Página anterior', pagina === 1 ? 'disabled' : '');
            // Até 5 números, com a página atual no meio
            var primeiro = Math.max(1, Math.min(pagina - 2, paginas - 4));
            for (var p = primeiro; p <= Math.min(paginas, primeiro + 4); p++) {
                botao(p, p, 'Página ' + p + ' de ' + paginas, p === pagina ? 'active' : '');
            }
            botao('›', pagina + 1, 'Próxima página', pagina === paginas ? 'disabled' : '');
            botao('»', paginas, 'Última página (' + paginas + ')', pagina === paginas ? 'disabled' : '');
            $('#eb-paginacao').show();
        }
        $('#eb-pag-tamanho').on('change', function () { mostrarPagina(1); });
        $('#eb-pag-botoes').on('click', 'a', function (e) {
            e.preventDefault();
            mostrarPagina(Number($(this).attr('data-pagina')));
            // Volta ao começo da tabela, abaixo do menu fixo do topo
            $('html, body').scrollTop($('#eb-linhas').closest('table').offset().top - 70);
        });

        function consultar() {
            $('#eb-hash').prop('disabled', !conta());
            if (!conta()) { return; }
            mostrarConta();
            limparPaginacao();
            var $tbody = $('#eb-linhas').empty().append(el('tr').append(el('td', 'eb-vazio').attr('colspan', 5).append(el('i', 'fa fa-spinner fa-spin')).append(' Carregando...')));
            $.ajax({url: urlBase + 'dados', data: parametros(), dataType: 'json'})
                .done(function (r) {
                    $tbody.empty();
                    $('#eb-entradas').text(moeda(r.entradas));
                    $('#eb-saidas').text(moeda(r.saidas));
                    $('#eb-resultado').text(moeda(r.entradas - r.saidas)).attr('class', r.entradas - r.saidas < 0 ? 'text-red' : 'text-green');
                    if (!r.transacoes.length) {
                        $tbody.append(el('tr').append(el('td', 'eb-vazio', 'Nenhum lançamento de ' + r.inicio + ' a ' + r.fim + '.').attr('colspan', 5)));
                        return;
                    }
                    transacoes = r.transacoes;
                    mostrarPagina(1);
                })
                .fail(function (xhr) {
                    $tbody.empty();
                    alerta('danger', xhr.responseJSON && xhr.responseJSON.msg ? xhr.responseJSON.msg : 'Não foi possível carregar o extrato (a sessão pode ter expirado: recarregue a página).');
                });
        }

        var hoje = new Date();
        $('#eb-fim').val(iso(hoje));
        $('#eb-inicio').val(iso(new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate() - 30)));
        $('#eb-conta').on('change', consultar);

        // Filtro por unidade (usuário com mais de uma): digita o nome ou escolhe na lista. Sem unidade escolhida, a conta
        // fica bloqueada e nada é carregado; escolhida, o seletor de conta traz só as contas dela.
        var unidades = <?php echo json_encode(array_map(function ($id, $nome) { return array('id' => (int) $id, 'nome' => $nome); }, array_keys($unidades), array_values($unidades))) ?>;
        var comFiltro = $('#eb-unidade-combo').length > 0;
        var unidadeEscolhida = null;
        function semDados(texto) {
            limparPaginacao();
            $('#eb-hash').prop('disabled', true);
            $('#eb-info').text('');
            $('#eb-saldo, #eb-entradas, #eb-saidas, #eb-resultado').text('–').attr('class', '');
            $('#eb-saldo-em').text('');
            $('#eb-linhas').empty().append(el('tr').append(el('td', 'eb-vazio', texto).attr('colspan', 5)));
            alerta();
        }
        // Unidade com conta revogada: avisa e leva à aba Revogado já filtrada (só a equipe recebe as quantidades)
        var revogadasPorUnidade = <?php echo json_encode((object) $revogadas_por_unidade) ?>;
        function avisarRevogadas(u) {
            var $onde = $('#eb-aviso-revogadas').empty();
            var n = u ? revogadasPorUnidade[u.id] || 0 : 0;
            if (!n) { return; }
            $onde.append(el('div', 'alert alert-warning')
                .append(el('i', 'fa fa-ban')).append(document.createTextNode(n === 1 ? ' Esta unidade tem 1 conta revogada. ' : ' Esta unidade tem ' + n + ' contas revogadas. '))
                .append(el('a', 'alert-link', 'Ver na aba Revogado').attr('href', '#').on('click', function (e) {
                    e.preventDefault();
                    $(document).trigger('eb:revogadas', [u.id]);
                })));
        }
        function escolherUnidade(u) {
            unidadeEscolhida = u;
            avisarRevogadas(u);
            var $conta = $('#eb-conta').empty();
            if (!u) {
                $conta.append(el('option', '', 'Selecione uma unidade').attr('value', '')).prop('disabled', true);
                semDados('Selecione uma unidade para ver as contas e o extrato.');
                return;
            }
            $.each(contas, function (i, c) {
                if (c.unidade_id === u.id) { $conta.append(el('option', '', c.nome).attr('value', c.id)); }
            });
            if (!$conta.children().length) {
                $conta.append(el('option', '', 'Nenhuma conta nesta unidade').attr('value', '')).prop('disabled', true);
                semDados('Nenhuma conta ativa desta unidade no Open Finance. A conta é configurada pela MaestriaTech, dentro da quantidade contratada.<?php echo $pode_logs ? '' : ' Se a autorização foi revogada, ela volta quando o titular autorizar de novo no banco.' ?>');
                return;
            }
            $conta.prop('disabled', false);
            consultar();
        }
        if (comFiltro) {
            ebCombo({
                input: '#eb-unidade-busca', lista: '#eb-unidade-lista', vazio: 'Nenhuma unidade com esse nome',
                itens: function () { return unidades; }, escolhido: function () { return unidadeEscolhida; }, aoEscolher: escolherUnidade
            });
        }
        $('#eb-consultar').on('click', consultar);
        $('#eb-csv').on('click', function (e) {
            e.preventDefault();
            if (!conta()) { return; }
            window.location = urlBase + 'csv?' + $.param(parametros());
        });
        if (comFiltro) {
            escolherUnidade(null);
        } else if (!contas.length) {
            escolherUnidade(unidades[0]);
        } else {
            avisarRevogadas(unidades[0]);
            consultar();
        }
    });
</script>

<?php if ($pode_logs) { ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script type="text/javascript">
    // Aba Logs (só admin e equipe da MaestriaTech): API do token, chamadas à TecnoSpeed e rotina. Texto só por .text().
    // Espera o load: o jQuery é carregado no fim da página.
    window.addEventListener('load', function () {
        var urlLogs = '<?php echo site_url('extrato_bancario/logs') ?>';
        var carregado = false;
        var proximo = null;
        var origens = {
            API: {texto: 'API', classe: 'label-primary'},
            TECNOSPEED: {texto: 'TecnoSpeed', classe: 'label-info'},
            ROTINA: {texto: 'Rotina', classe: 'label-default'},
            CRON: {texto: 'Execução', classe: 'label-warning'},
            TELA: {texto: 'MaestriaTech', classe: 'bg-purple'}
        };
        var $linhas = $('#eb-log-linhas');

        function el(tag, classe, texto) {
            var $e = $('<' + tag + '>');
            if (classe) { $e.attr('class', classe); }
            if (texto !== undefined && texto !== null) { $e.text(String(texto)); }
            return $e;
        }
        function erroDe(xhr, padrao) {
            var r = xhr && xhr.responseJSON;
            return (r && r.msg) || padrao + ' (' + (xhr && xhr.status ? 'HTTP ' + xhr.status : 'sem resposta') + ').';
        }

        $('.eb-abas a').on('click', function (e) {
            e.preventDefault();
            var aba = $(this).attr('data-aba');
            $('.eb-abas a').removeClass('is-ativa');
            $(this).addClass('is-ativa');
            $('#eb-aba-extrato').toggle(aba === 'extrato');
            $('#eb-aba-revogado').toggle(aba === 'revogado');
            $('#eb-aba-logs').toggle(aba === 'logs');
            if (aba === 'revogado' && revogadas === null) { carregarRevogadas(); }
            if (aba === 'logs' && !carregado) { carregar(true); }
        });

        /* ---- Aba Revogado ---- */
        var revogadas = null;
        var revUnidade = null; // id da unidade filtrada
        // Só as unidades que têm conta revogada
        function unidadesRevogadas() {
            var vistas = {};
            return $.map(revogadas || [], function (c) {
                if (vistas[c.unidade_id]) { return null; }
                vistas[c.unidade_id] = true;
                return {id: c.unidade_id, nome: c.unidade};
            }).sort(function (a, b) { return a.nome.localeCompare(b.nome, 'pt-BR'); });
        }
        function revEscolhida() {
            return $.grep(unidadesRevogadas(), function (u) { return u.id === revUnidade; })[0] || null;
        }
        var comboRevogadas = ebCombo({
            input: '#eb-rev-unidade', lista: '#eb-rev-unidade-lista', vazio: 'Nenhuma unidade com conta revogada encontrada',
            itens: unidadesRevogadas, escolhido: revEscolhida,
            aoEscolher: function (u) { revUnidade = u ? u.id : null; mostrarRevogadas(); }
        });
        $(document).on('eb:revogadas', function (e, unidadeId) {
            revUnidade = unidadeId;
            $('#eb-rev-busca').val('');
            if (revogadas !== null) { comboRevogadas.texto(); mostrarRevogadas(); }
            $('.eb-abas a[data-aba=revogado]').trigger('click');
        });
        function mostrarRevogadas() {
            var termo = $.trim($('#eb-rev-busca').val()).toLowerCase();
            var digitos = termo.replace(/\D/g, '');
            var filtrada = revEscolhida();
            var lista = $.grep(revogadas || [], function (c) {
                if (filtrada && c.unidade_id !== filtrada.id) { return false; }
                var texto = [c.nome, c.detalhe, c.titular, c.mensagem, c.revogada_por].join(' ').toLowerCase();
                return !termo || texto.indexOf(termo) !== -1 || (digitos.length >= 3 && c.titular.replace(/\D/g, '').indexOf(digitos) !== -1);
            });
            var $t = $('#eb-rev-linhas').empty();
            $('#eb-rev-total').text(lista.length + (lista.length === 1 ? ' conta revogada' : ' contas revogadas'));
            if (!lista.length) {
                $t.append(el('tr').append(el('td', 'eb-vazio', termo || filtrada ? 'Nenhuma conta revogada com esse filtro.' : 'Nenhuma conta revogada.').attr('colspan', 8)));
                return;
            }
            $.each(lista, function (i, c) {
                var $tr = el('tr').append(el('td', '', c.unidade || '–'));
                var $conta = el('td', '', c.nome);
                if (c.detalhe !== c.nome) { $conta.append(el('div', 'eb-sub', c.detalhe)); }
                $tr.append($conta).append(el('td', '', c.titular || '–')).append(el('td', '', c.revogada_em || '–'));
                $tr.append(el('td', '', c.revogada_por || '–')).append(el('td', '', c.mensagem || '–'));
                $tr.append(el('td', '', c.situacao + (c.ativa ? '' : ' · inativa')));
                var $acao = el('td');
                if (c.ativa) {
                    $acao.append(el('button', 'btn btn-default btn-xs eb-rev-abrir').attr({type: 'button', 'data-id': c.id, 'data-nome': c.nome, title: 'Gerenciar conexão: corrigir hash, revogar ou gerar link novo'})
                        .append(el('i', 'fa fa-wrench')));
                }
                $t.append($tr.append($acao));
            });
        }
        function carregarRevogadas() {
            $('#eb-rev-alerta, #eb-rev-total').empty();
            $('#eb-rev-linhas').empty().append(el('tr').append(el('td', 'eb-vazio').attr('colspan', 8).append(el('i', 'fa fa-spinner fa-spin')).append(' Carregando...')));
            $.ajax({url: '<?php echo site_url('extrato_bancario/revogadas') ?>', dataType: 'json'})
                .done(function (r) { revogadas = r.contas; comboRevogadas.texto(); mostrarRevogadas(); })
                .fail(function (xhr) {
                    $('#eb-rev-linhas').empty();
                    $('#eb-rev-alerta').append(el('div', 'alert alert-danger', erroDe(xhr, 'Não foi possível carregar as contas revogadas')));
                });
        }
        $('#eb-rev-busca').on('input', mostrarRevogadas);
        $('#eb-rev-atualizar').on('click', carregarRevogadas);

        function filtros(inicio) {
            return {
                data_de: $('#eb-log-de').val(), data_ate: $('#eb-log-ate').val(), origem: $('#eb-log-origem').val(),
                busca: $.trim($('#eb-log-busca').val()), so_erros: $('#eb-log-erros').is(':checked') ? '1' : '', inicio: inicio
            };
        }
        function linha(l) {
            var $tr = el('tr');
            $tr.append(el('td', '', l.data));
            var o = origens[l.origem] || {texto: l.origem, classe: 'label-default'};
            $tr.append(el('td').append(el('span', 'label ' + o.classe, o.texto)));
            $tr.append(el('td', '', l.acao));
            var $cli = el('td').append(el('div', '', l.unidade || '–'));
            if (l.documento) { $cli.append(el('small', 'text-muted', l.documento)); }
            $tr.append($cli);
            $tr.append(el('td', '', l.conta || (l.conta_id ? '#' + l.conta_id : '–')));
            var $res = el('td').append(el('span', 'label ' + (l.sucesso ? 'label-success' : 'label-danger'), l.sucesso ? 'OK' : 'Erro'));
            if (l.http_status) { $res.append(el('small', 'text-muted', ' ' + l.http_status)); }
            $tr.append($res);
            $tr.append(el('td', l.sucesso ? '' : 'text-red', l.mensagem));
            $tr.append(el('td').append(el('button', 'btn btn-default btn-xs eb-ver-log').attr({type: 'button', 'data-id': l.id, title: 'Ver o que foi enviado e o que voltou'})
                .append(el('i', 'fa fa-eye'))));
            return $tr;
        }
        function carregar(doInicio) {
            if (doInicio) {
                $linhas.empty().append(el('tr').append(el('td', 'eb-vazio').attr('colspan', 8).append(el('i', 'fa fa-spinner fa-spin')).append(' Carregando o log...')));
            }
            $('#eb-log-alerta').empty();
            $.ajax({url: urlLogs, data: filtros(doInicio ? 0 : proximo), dataType: 'json'})
                .done(function (dados) {
                    carregado = true;
                    if (doInicio) { $linhas.empty(); }
                    $.each(dados.logs, function (i, l) { $linhas.append(linha(l)); });
                    if (doInicio && !dados.logs.length) {
                        $linhas.append(el('tr').append(el('td', 'eb-vazio', 'Nenhum registro no período com esses filtros.').attr('colspan', 8)));
                    }
                    proximo = dados.proximo;
                    $('#eb-log-mais').toggle(proximo !== null);
                    $('#eb-log-total').text(dados.total + ' registro' + (dados.total === 1 ? '' : 's'));
                })
                .fail(function (xhr) {
                    if (doInicio) { $linhas.empty(); }
                    $('#eb-log-alerta').empty().append(el('div', 'alert alert-danger', erroDe(xhr, 'Não foi possível carregar o log')));
                });
        }

        $('#eb-log-filtrar').on('click', function () { carregar(true); });
        $('#eb-log-busca').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); carregar(true); } });
        $('#eb-log-origem, #eb-log-erros').on('change', function () { carregar(true); });
        $('#eb-log-mais button').on('click', function () { carregar(false); });

        /* ---- Gerenciar conexão (hash, revogação e operação da Caixa) ---- */
        var urlHash = '<?php echo site_url('extrato_bancario') ?>/';
        var contaHash = null;
        var nomeHash = '';
        var corrigido = false;
        function alertaHash(tipo, texto) {
            var $a = $('#eb-hash-alerta').empty();
            if (texto) { $a.append(el('div', 'alert alert-' + tipo, texto)); }
        }
        function carregarHashes() {
            var $t = $('#eb-hash-linhas').empty().append(el('tr').append(el('td', 'eb-vazio').attr('colspan', 5).append(el('i', 'fa fa-spinner fa-spin')).append(' Carregando...')));
            $.ajax({url: urlHash + 'hashes', data: {conta: contaHash}, dataType: 'json'})
                .done(function (r) {
                    $t.empty();
                    $('#eb-hash-titulo').text('Gerenciar conexão: ' + r.conta.nome);
                    $('#eb-hash-sub').text(r.conta.situacao + (r.conta.mensagem ? ' · ' + r.conta.mensagem : ''));
                    $('#eb-caixa').toggle(!!r.conta.caixa);
                    if (!r.tabela) { alertaHash('warning', 'A tabela de hashes ainda não foi criada neste servidor (sql/2026-12-15_open_finance_hashes.sql): a correção funciona, mas a lista fica vazia.'); }
                    if (!r.hashes.length) {
                        $t.append(el('tr').append(el('td', 'eb-vazio', 'Hash em uso: ' + r.conta.hash + '. Nenhum outro conhecido: use "Procurar na TecnoSpeed".').attr('colspan', 5)));
                        return;
                    }
                    $.each(r.hashes, function (i, h) {
                        var $tr = el('tr');
                        var $hash = el('td').append(el('code', '', h.hash));
                        if (h.atual) { $hash.append(' ').append(el('span', 'label label-primary', 'em uso')); }
                        $hash.append(el('div', 'eb-sub', 'Ag. ' + h.agencia + ' · Conta ' + h.conta));
                        $tr.append($hash);
                        var classe = h.status === 'ATIVO' ? 'label-success' : (h.status === 'INATIVO' ? 'label-danger' : 'label-default');
                        $tr.append(el('td').append(el('span', 'label ' + classe, h.status || '?')));
                        $tr.append(el('td', 'eb-sub', h.origem));
                        $tr.append(el('td', 'eb-sub', h.conferido_em || h.criado_em));
                        var $acao = el('td');
                        if (!h.atual) {
                            $acao.append(el('button', 'btn btn-default btn-xs eb-hash-escolher', 'Usar').attr({type: 'button', 'data-hash': h.hash}));
                        }
                        $tr.append($acao);
                        $t.append($tr);
                    });
                })
                .fail(function (xhr) { $t.empty(); alertaHash('danger', erroDe(xhr, 'Não foi possível carregar os hashes')); });
        }
        // Confirmação antes de mexer na conta (Swal; sem ele, o confirm do navegador)
        function confirmar(titulo, texto, acao) {
            if (window.Swal) {
                Swal.fire({title: titulo, text: texto, icon: 'warning', showCancelButton: true, confirmButtonText: 'Sim, confirmar',
                    cancelButtonText: 'Cancelar', confirmButtonColor: '#f39c12', reverseButtons: true, focusCancel: true})
                    .then(function (r) { if (r.isConfirmed) { acao(); } });
            } else if (window.confirm(titulo + '\n\n' + texto)) {
                acao();
            }
        }
        function nomeConta() {
            return nomeHash;
        }
        function corrigir(hash) {
            confirmar('Corrigir o hash desta conta?',
                (hash ? 'A conta "' + nomeConta() + '" passa a usar o hash ' + hash + '.' : 'Procurar na TecnoSpeed o cadastro com a conexão ativa da conta "' + nomeConta() + '" e passar a usá-lo.')
                + ' A alteração fica registrada na auditoria com o seu usuário.', function () { executarCorrecao(hash); });
        }
        function executarCorrecao(hash) {
            var $b = $('#eb-hash-procurar, #eb-hash-usar, .eb-hash-escolher').prop('disabled', true);
            alertaHash('info', 'Consultando a TecnoSpeed...');
            $.ajax({url: urlHash + 'corrigir_hash', type: 'POST', data: {conta: contaHash, hash: hash || ''}, dataType: 'json', timeout: 200000})
                .done(function (r) {
                    corrigido = true;
                    alertaHash(r.liberada ? 'success' : 'warning', r.msg);
                    $('#eb-hash-novo').val('');
                    carregarHashes();
                })
                .fail(function (xhr) { alertaHash('danger', erroDe(xhr, 'Não foi possível corrigir o hash')); })
                .always(function () { $b.prop('disabled', false); });
        }
        $('#eb-hash').on('click', function () { abrirConta($('#eb-conta').val(), $('#eb-conta option:selected').text()); });
        $(document).on('click', '.eb-rev-abrir', function () { abrirConta($(this).attr('data-id'), $(this).attr('data-nome')); });
        function abrirConta(id, nome) {
            contaHash = id;
            nomeHash = nome;
            if (!contaHash) { return; }
            corrigido = false;
            alertaHash();
            $('#eb-caixa').hide();
            $('#eb-caixa-operacao').val('');
            $('#eb-caixa-link').empty();
            $('#eb-revogar-link').empty();
            $('#eb-hash-titulo').text('Gerenciar conexão: ' + nomeConta());
            $('#eb-hash-sub').text('');
            $('#eb-hash-modal').modal('show');
            carregarHashes();
        }
        $('#eb-hash-procurar').on('click', function () { corrigir(''); });
        $('#eb-hash-usar').on('click', function () {
            var hash = $.trim($('#eb-hash-novo').val());
            if (!hash) { alertaHash('warning', 'Cole o hash antes de usar.'); return; }
            corrigir(hash);
        });
        $(document).on('click', '.eb-hash-escolher', function () { corrigir($(this).attr('data-hash')); });
        $('#eb-revogar').on('click', function () {
            confirmar('Revogar a conexão desta conta?', 'A autorização atual da conta "' + nomeConta() + '" é removida na TecnoSpeed e o extrato para até o titular autorizar de novo pelo link novo. Fica registrado na auditoria com o seu usuário.', function () {
                var $b = $('#eb-revogar').prop('disabled', true);
                alertaHash('info', 'Revogando na TecnoSpeed...');
                $('#eb-revogar-link').empty();
                $.ajax({url: urlHash + 'revogar', type: 'POST', data: {conta: contaHash}, dataType: 'json', timeout: 200000})
                    .done(function (r) {
                        corrigido = true;
                        alertaHash('warning', r.msg);
                        if (r.link) {
                            $('#eb-revogar-link').append(document.createTextNode('Link novo: ')).append(el('a', '', r.link).attr({href: r.link, target: '_blank', rel: 'noopener'}));
                        }
                        carregarHashes();
                    })
                    .fail(function (xhr) { alertaHash('danger', erroDe(xhr, 'Não foi possível revogar a conexão')); })
                    .always(function () { $b.prop('disabled', false); });
            });
        });
        $('#eb-caixa-gravar').on('click', function () {
            var operacao = $.trim($('#eb-caixa-operacao').val()).replace(/\D/g, '');
            if (!operacao) { alertaHash('warning', 'Informe a operação da conta na Caixa.'); return; }
            confirmar('Gravar a operação ' + operacao + '?', 'A operação vai para o cadastro da conta "' + nomeConta() + '" na TecnoSpeed e um link novo é gerado para o titular autorizar no banco. Fica registrado na auditoria com o seu usuário.', function () {
                var $b = $('#eb-caixa-gravar').prop('disabled', true);
                alertaHash('info', 'Gravando na TecnoSpeed...');
                $('#eb-caixa-link').empty();
                $.ajax({url: urlHash + 'operacao_caixa', type: 'POST', data: {conta: contaHash, operacao: operacao}, dataType: 'json', timeout: 200000})
                    .done(function (r) {
                        corrigido = true;
                        alertaHash(r.liberada ? 'success' : 'warning', r.msg);
                        if (r.link) {
                            $('#eb-caixa-link').append(document.createTextNode('Link novo: ')).append(el('a', '', r.link).attr({href: r.link, target: '_blank', rel: 'noopener'}));
                        }
                        carregarHashes();
                    })
                    .fail(function (xhr) { alertaHash('danger', erroDe(xhr, 'Não foi possível gravar a operação')); })
                    .always(function () { $b.prop('disabled', false); });
            });
        });
        // Ao fechar depois de corrigir, recarrega a tela para a situação da conta aparecer atualizada
        $('#eb-hash-modal').on('hidden.bs.modal', function () {
            if (corrigido) { window.location.reload(); }
        });

        $(document).on('click', '.eb-ver-log', function () {
            var id = $(this).attr('data-id');
            $('#eb-log-modal-titulo').text('Log #' + id);
            $('#eb-log-modal-sub').text('');
            var $corpo = $('#eb-log-modal-corpo').empty().append(el('div', 'eb-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(' Carregando...'));
            $('#eb-log-modal').modal('show');
            $.ajax({url: urlLogs + '/' + encodeURIComponent(id), dataType: 'json'})
                .done(function (dados) {
                    var l = dados.log;
                    var o = origens[l.origem] || {texto: l.origem};
                    $('#eb-log-modal-sub').text(l.data + ' · ' + o.texto + ' · ' + l.acao);
                    var $dl = el('dl', 'dl-horizontal');
                    $.each([
                        ['Resultado', (l.sucesso ? 'OK' : 'Erro') + (l.http_status ? ' (HTTP ' + l.http_status + ')' : '')],
                        ['Mensagem', l.mensagem || '–'], ['Cliente', l.unidade || '–'], ['Titular', l.documento || '–'],
                        ['Conta', l.conta || (l.conta_id ? '#' + l.conta_id : '–')], ['Usuário', l.usuario || '–'], ['IP', l.ip || '–'],
                        ['Duração', l.duracao_ms !== null ? l.duracao_ms + ' ms' : '–']
                    ], function (i, it) { $dl.append(el('dt', '', it[0])).append(el('dd', '', it[1])); });
                    $corpo.empty().append($dl);
                    if (l.detalhe) { $corpo.append(el('h5', '', l.origem === 'CRON' ? 'Saída da execução' : 'Enviado e recebido')).append(el('pre', 'eb-log-detalhe', l.detalhe)); }
                })
                .fail(function (xhr) {
                    $corpo.empty().append(el('div', 'alert alert-danger', erroDe(xhr, 'Não foi possível abrir o registro')));
                });
        });
    });
</script>
<?php } ?>
