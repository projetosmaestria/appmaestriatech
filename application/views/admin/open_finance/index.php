<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Tela Open Finance: comparação atual (TecnoSpeed x habilitações), APURADOR, histórico de apurações e log.
// Os dados chegam por AJAX (consultar, apurar, historico, detalhe, comparar, logs) e entram no DOM só por .text().
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content of-page">
        <?php if (!empty($message)) { echo $message; } ?>

        <?php if ($pode_historico || $pode_logs) { ?>
            <nav class="of-abas">
                <a href="#" class="is-ativa" data-aba="atual"><i class="fa fa-exchange"></i> Comparação atual</a>
                <?php if ($pode_historico) { ?><a href="#" data-aba="historico"><i class="fa fa-history"></i> Histórico de apurações</a><?php } ?>
                <?php if ($pode_logs) { ?><a href="#" data-aba="logs"><i class="fa fa-list-alt"></i> Logs</a><?php } ?>
            </nav>
        <?php } ?>

        <div id="of-aba-atual">
            <div class="row">
                <div class="col-md-3 col-sm-6"><a href="#" class="of-kpi" data-filtro="pagadores"><span>Pagadores ativos</span><strong class="text-light-blue" id="of-kpi-pagadores">–</strong><small>na TecnoSpeed</small></a></div>
                <div class="col-md-3 col-sm-6"><div class="of-kpi"><span>Contas ativas</span><strong class="text-green" id="of-kpi-contas">–</strong><small id="of-kpi-contas-detalhe">na TecnoSpeed</small></div></div>
                <div class="col-md-3 col-sm-6"><div class="of-kpi"><span>Habilitações ativas</span><strong class="text-purple" id="of-kpi-habilitacoes">–</strong><small id="of-kpi-habilitacoes-detalhe">no Xkey Chamados</small></div></div>
                <div class="col-md-3 col-sm-6"><a href="#" class="of-kpi" data-filtro="divergencias"><span>Divergências</span><strong class="text-red" id="of-kpi-divergencias">–</strong><small id="of-kpi-divergencias-detalhe">para conferir</small></a></div>
            </div>

            <div class="box">
                <div class="box-header with-border of-toolbar">
                    <div class="input-group of-busca">
                        <input type="search" id="of-busca" class="form-control" placeholder="Buscar por pagador, CNPJ ou unidade..." autocomplete="off">
                        <span class="input-group-addon"><i class="fa fa-search"></i></span>
                    </div>
                    <select id="of-filtro" class="form-control of-filtro">
                        <option value="">Todas as situações</option>
                        <option value="divergencias">Só divergências</option>
                        <option value="pagadores">Só pagadores ativos</option>
                        <?php foreach ($situacoes as $codigo => $rotulo) { ?>
                            <option value="<?php echo html_escape($codigo) ?>"><?php echo html_escape($rotulo) ?></option>
                        <?php } ?>
                    </select>
                    <button type="button" class="btn btn-default" id="of-atualizar"><i class="fa fa-refresh"></i> Atualizar</button>
                    <?php if ($pode_apurar) { ?>
                        <button type="button" class="btn btn-primary" id="of-apurar" title="Consulta a TecnoSpeed e as habilitações de novo e grava uma fotografia no histórico"><i class="fa fa-camera"></i> APURADOR</button>
                    <?php } ?>
                    <span class="of-consultado" id="of-consultado"></span>
                </div>
                <div id="of-alerta"></div>
                <div class="box-body table-responsive no-padding">
                    <table class="table of-tabela">
                        <thead>
                            <tr>
                                <th>Pagador</th>
                                <th style="width:165px">CNPJ</th>
                                <th>Unidade</th>
                                <th class="text-center" style="width:120px">Contas ativas TecnoSpeed</th>
                                <th class="text-center" style="width:110px">Habilitações Xkey</th>
                                <th class="text-center" style="width:120px">Habilitações ativas Xkey</th>
                                <th style="width:190px">Situação</th>
                            </tr>
                        </thead>
                        <tbody id="of-linhas">
                            <tr><td colspan="7" class="of-vazio"><i class="fa fa-spinner fa-spin"></i> Consultando a TecnoSpeed e as habilitações...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="box-footer of-legenda">
                    <strong>Contas ativas TecnoSpeed</strong>: contas do pagador com extrato Open Finance ativo (clique no número para ver as contas).
                    <strong>Habilitações Xkey</strong>: quantidade de contas do módulo OpenFinance em todas as habilitações do produto SAX - OpenFinance da unidade;
                    <strong>ativas</strong>: só nas habilitações vigentes com o módulo liberado. Cada unidade com habilitação é consultada
                    na TecnoSpeed pelo CNPJ, como pagador; só as contas de pagador ativo contam.
                </div>
            </div>
        </div>

        <?php if ($pode_historico) { ?>
            <div id="of-aba-historico" style="display:none">
                <div class="box">
                    <div class="box-header with-border of-toolbar">
                        <label class="of-rotulo" for="of-comparar-base">Comparar</label>
                        <select id="of-comparar-base" class="form-control of-filtro"></select>
                        <label class="of-rotulo" for="of-comparar-atual">com</label>
                        <select id="of-comparar-atual" class="form-control of-filtro"></select>
                        <button type="button" class="btn btn-default" id="of-comparar"><i class="fa fa-columns"></i> Comparar</button>
                        <button type="button" class="btn btn-default" id="of-historico-atualizar"><i class="fa fa-refresh"></i> Atualizar</button>
                        <span class="of-consultado" id="of-historico-total"></span>
                    </div>
                    <div id="of-historico-alerta"></div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table of-tabela">
                            <thead>
                                <tr>
                                    <th style="width:70px">ID</th>
                                    <th style="width:160px">Data/Hora</th>
                                    <th>Usuário</th>
                                    <th class="text-center" style="width:90px">Unidades</th>
                                    <th class="text-center" style="width:110px">Contas ativas</th>
                                    <th class="text-center" style="width:120px">Habilitações ativas</th>
                                    <th class="text-center" style="width:110px">Divergências</th>
                                    <th style="width:120px">Status</th>
                                    <th style="width:120px">Ação</th>
                                </tr>
                            </thead>
                            <tbody id="of-historico-linhas"></tbody>
                        </table>
                    </div>
                    <div class="box-footer text-center" id="of-historico-mais" style="display:none">
                        <button type="button" class="btn btn-default btn-sm"><i class="fa fa-angle-double-down"></i> Carregar mais</button>
                    </div>
                </div>
            </div>
        <?php } ?>

        <?php if ($pode_logs) { ?>
            <div id="of-aba-logs" style="display:none">
                <div class="box">
                    <div class="box-header with-border of-toolbar">
                        <label class="of-rotulo" for="of-log-de">De</label>
                        <input type="date" id="of-log-de" class="form-control of-filtro" style="min-width:140px" value="<?php echo date('Y-m-d', strtotime('-7 days')) ?>">
                        <label class="of-rotulo" for="of-log-ate">até</label>
                        <input type="date" id="of-log-ate" class="form-control of-filtro" style="min-width:140px" value="<?php echo date('Y-m-d') ?>">
                        <select id="of-log-origem" class="form-control of-filtro" title="Origem">
                            <option value="">Todas as origens</option>
                            <option value="API">API (outro sistema pelo token)</option>
                            <option value="TECNOSPEED">TecnoSpeed (chamadas ao provedor)</option>
                            <option value="ROTINA">Rotina automática</option>
                            <option value="TELA">Xkey Chamados (tela)</option>
                        </select>
                        <input type="search" id="of-log-busca" class="form-control of-busca" placeholder="CNPJ/CPF, conta, cliente ou texto da mensagem">
                        <label class="of-rotulo" style="font-weight:normal"><input type="checkbox" id="of-log-erros"> Só erros</label>
                        <button type="button" class="btn btn-primary" id="of-log-filtrar"><i class="fa fa-search"></i> Filtrar</button>
                        <span class="of-consultado" id="of-log-total"></span>
                    </div>
                    <div id="of-log-alerta"></div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table of-tabela">
                            <thead>
                                <tr>
                                    <th style="width:150px">Data/Hora</th>
                                    <th style="width:110px">Origem</th>
                                    <th style="width:200px">Ação</th>
                                    <th>Cliente / titular</th>
                                    <th>Conta</th>
                                    <th style="width:90px">Resultado</th>
                                    <th>Mensagem</th>
                                    <th style="width:70px"></th>
                                </tr>
                            </thead>
                            <tbody id="of-log-linhas"></tbody>
                        </table>
                    </div>
                    <div class="box-footer text-center" id="of-log-mais" style="display:none">
                        <button type="button" class="btn btn-default btn-sm"><i class="fa fa-angle-double-down"></i> Carregar mais</button>
                    </div>
                </div>
            </div>
        <?php } ?>
    </section>
</div>

<div id="of-modal" class="modal fade" role="dialog" aria-labelledby="of-modal-titulo">
    <div class="modal-dialog modal-lg of-modal-largo">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="of-modal-titulo"></h4>
                <div class="of-sub" id="of-modal-subtitulo"></div>
            </div>
            <div class="modal-body" id="of-modal-corpo"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Fechar</button>
            </div>
        </div>
    </div>
</div>

<style>
    .of-abas { display: flex; gap: 4px; margin-bottom: 15px; border-bottom: 1px solid #d2d6de; }
    .of-abas a { padding: 8px 16px; color: #555; border-bottom: 3px solid transparent; margin-bottom: -1px; font-weight: 600; }
    .of-abas a:hover { color: #3c8dbc; }
    .of-abas a.is-ativa { color: #3c8dbc; border-bottom-color: #3c8dbc; }
    .of-log-detalhe { max-height: 420px; overflow: auto; font-size: 12px; white-space: pre-wrap; word-break: break-all; }
    .of-kpi { display: block; background: #fff; border-radius: 6px; box-shadow: 0 1px 2px rgba(0, 0, 0, .1); padding: 14px 16px; margin-bottom: 15px; color: #333; transition: box-shadow .15s; }
    a.of-kpi:hover { color: #333; box-shadow: 0 3px 10px rgba(0, 0, 0, .15); }
    .of-kpi.is-selecionado { box-shadow: 0 0 0 2px #3c8dbc; }
    .of-kpi span { display: block; color: #777; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
    .of-kpi strong { display: block; font-size: 26px; line-height: 1.2; }
    .of-kpi small { color: #999; }
    .of-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .of-busca { flex: 1 1 260px; max-width: 420px; }
    .of-filtro { width: auto; min-width: 170px; max-width: 280px; }
    .of-rotulo { margin: 0; font-weight: 600; color: #555; }
    .of-consultado { margin-left: auto; font-size: 12px; color: #999; }
    .of-tabela { border-collapse: separate; border-spacing: 0; margin-bottom: 0; }
    .of-tabela > thead > tr > th { border-bottom: 2px solid #d2d6de; background: #f4f6f8; vertical-align: bottom; }
    .of-tabela > tbody > tr > td { vertical-align: middle; padding-top: 10px; padding-bottom: 10px; border-top: 0; border-bottom: 1px solid #d2d6de; }
    .of-tabela > tbody > tr.of-linha:nth-child(4n+3) > td, .of-tabela > tbody > tr.of-linha:nth-child(4n+3) + tr > td { background-color: #f7f9fb; }
    .of-tabela > tbody > tr.of-linha:hover > td { background-color: #eaf2f8; }
    .of-historico-linha:nth-child(even) > td { background-color: #f7f9fb; }
    .of-nome { font-weight: 600; font-size: 14px; }
    .of-sub { font-size: 12px; color: #777; }
    .of-cnpj { white-space: nowrap; font-family: Consolas, monospace; }
    .of-numero { font-size: 16px; font-weight: 700; text-align: center; }
    .of-numero small { display: block; font-size: 11px; font-weight: 400; color: #999; }
    .of-numero.is-alerta { color: #dd4b39; }
    .of-numero.is-aviso { color: #c87f0a; }
    .of-link-contas { cursor: pointer; border-bottom: 1px dashed #3c8dbc; color: inherit; }
    .of-link-contas:hover { color: #3c8dbc; text-decoration: none; }
    .of-chip { display: inline-block; margin: 2px 6px 2px 0; padding: 3px 9px; border-radius: 10px; font-size: 12px; white-space: nowrap; border: 1px solid #b7e3c8; background: #e8f6ee; color: #1d6b40; }
    .of-chip.is-inativa { background: #f0f1f3; border-color: #d2d6de; color: #777; }
    .of-chip.is-aviso { background: #fff4e0; border-color: #f5cf8e; color: #8a5a00; }
    .of-contas > td { padding-top: 0 !important; background: #fbfcfd; }
    .of-situacao .label { display: inline-block; white-space: normal; text-align: left; line-height: 1.3; font-size: 11px; padding: 3px 7px; }
    .of-vazio { padding: 30px !important; text-align: center; color: #999; }
    .of-legenda { font-size: 12px; color: #777; }
    .of-modal-largo { width: 95%; max-width: 1200px; }
    .of-resumo { display: flex; flex-wrap: wrap; gap: 8px 22px; margin-bottom: 12px; font-size: 13px; }
    .of-resumo b { font-size: 15px; }
    .of-delta { font-size: 11px; font-weight: 700; margin-left: 4px; }
    .of-delta.is-mais { color: #00a65a; }
    .of-delta.is-menos { color: #dd4b39; }
    .of-de-para { white-space: nowrap; text-align: center; }
    .of-de-para .of-sub { margin: 0 3px; }
</style>

<script type="text/javascript">
    // jQuery do tema só existe depois do rodapé: tudo roda no load.
    window.addEventListener('load', function () {
        var urlBase = '<?php echo site_url('open_finance') ?>/';
        // Rótulos de todas as situações (as antigas aparecem em apurações gravadas antes da consulta por CNPJ).
        var situacoes = <?php echo json_encode($rotulos_situacoes) ?>;
        var classesSituacao = {
            erro: 'label-danger', excedente: 'label-danger', nao_cadastrado: 'label-warning', pagador_inativo: 'label-warning',
            sobra: 'label-info', ok: 'label-success',
            sem_unidade: 'label-danger', sem_habilitacao: 'label-warning', sem_pagador: 'label-warning'
        };
        var statusApuracao = {
            P: {texto: 'Processando', classe: 'label-warning'},
            C: {texto: 'Concluída', classe: 'label-success'},
            E: {texto: 'Erro', classe: 'label-danger'}
        };
        var linhasAtuais = [];

        /* ---------------- utilitários ---------------- */

        function el(tag, classe, texto) {
            var $e = $('<' + tag + '>');
            if (classe) { $e.attr('class', classe); }
            if (texto !== undefined && texto !== null) { $e.text(String(texto)); }
            return $e;
        }
        function semAcento(t) {
            t = String(t || '').toLowerCase();
            return t.normalize ? t.normalize('NFD').replace(/[̀-ͯ]/g, '') : t;
        }
        function formatarDocumento(d) {
            d = String(d || '').replace(/\D/g, '');
            if (d.length === 14) { return d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5'); }
            if (d.length === 11) { return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4'); }
            return d;
        }
        function mensagemErro(xhr, padrao) {
            if (xhr && xhr.responseJSON && xhr.responseJSON.msg) { return xhr.responseJSON.msg; }
            if (xhr && xhr.status === 0) { return 'Sem conexão com o servidor.'; }
            return padrao + ' (a sessão pode ter expirado: recarregue a página).';
        }
        function alerta($onde, tipo, texto) {
            $onde.empty();
            if (!texto) { return; }
            var $a = el('div', 'alert alert-' + tipo + ' of-alerta');
            $a.css({margin: '10px', marginBottom: 0});
            $a.append(el('button', 'close', '×').attr({type: 'button', 'data-dismiss': 'alert'}));
            $a.append(document.createTextNode(texto));
            $onde.append($a);
        }
        function labelSituacao(codigo) {
            return el('span', 'label ' + (classesSituacao[codigo] || 'label-default'), situacoes[codigo] || codigo);
        }

        /* ---------------- grid de comparação (atual e apurações) ---------------- */

        function celulaNumero(valor, detalhe, classeExtra) {
            var $td = el('td', 'of-numero' + (classeExtra ? ' ' + classeExtra : ''), valor);
            if (detalhe) { $td.append(el('small', '', detalhe)); }
            return $td;
        }

        function linhaContas(l) {
            var $td = el('td').attr('colspan', 7);
            if (!l.contas || !l.contas.length) {
                $td.append(el('span', 'of-sub', 'Nenhuma conta cadastrada para este pagador na TecnoSpeed.'));
            } else {
                $.each(l.contas, function (i, c) {
                    var partes = [];
                    if (c.banco) { partes.push('Banco ' + c.banco); }
                    if (c.agencia) { partes.push('Ag. ' + c.agencia); }
                    if (c.conta) { partes.push('C/C ' + c.conta); }
                    var $chip = el('span', 'of-chip' + (c.ativa ? '' : ' is-inativa'));
                    $chip.append(el('i', 'fa ' + (c.ativa ? 'fa-check-circle' : 'fa-ban')));
                    $chip.append(document.createTextNode(' ' + (partes.join(' · ') || 'Conta') + (c.ativa ? ' · ativa' : ' · inativa')));
                    $td.append($chip);
                });
            }
            return el('tr', 'of-contas').hide().append($td);
        }

        // Duas linhas por item: a principal e a das contas (fechada).
        function montarLinhas(linhas) {
            var trs = [];
            $.each(linhas, function (i, l) {
                var $tr = el('tr', 'of-linha');
                $tr.data('item', l);
                $tr.attr('data-busca', semAcento([l.pagador, l.unidade, l.documento, formatarDocumento(l.documento)].join(' ')));

                var $pagador = el('td');
                // pagador_situacao só existe na consulta atual; nas apurações vale a situação gravada.
                var semCadastro = l.pagador_situacao === 'nao_cadastrado' || (!l.pagador_situacao && l.situacao === 'nao_cadastrado');
                var inativo = l.pagador_situacao === 'inativo' || (!l.pagador_situacao && l.situacao === 'pagador_inativo');
                if (l.pagador) {
                    $pagador.append(el('div', 'of-nome', l.pagador));
                }
                if (l.erro) {
                    $pagador.append(el('div', 'text-red of-sub', l.erro));
                } else if (semCadastro) {
                    $pagador.append(el('div', 'of-sub', 'CNPJ não cadastrado como pagador na TecnoSpeed'));
                } else if (inativo) {
                    $pagador.append(el('div', 'of-sub', l.detalhe || 'Pagador inativo na TecnoSpeed'));
                } else if (!l.na_tecnospeed) {
                    $pagador.append(el('div', 'of-sub', 'Sem pagador ativo na TecnoSpeed'));
                } else if (!l.pagador) {
                    $pagador.append(el('div', 'of-nome', '(sem nome na TecnoSpeed)'));
                }
                $tr.append($pagador);
                $tr.append(el('td', 'of-cnpj', formatarDocumento(l.documento)));

                var $unidade = el('td');
                if (l.unidade_id === null || l.unidade_id === undefined) {
                    $unidade.append(el('span', 'label label-danger', 'Não localizada pelo CNPJ'));
                } else {
                    $unidade.append(el('div', 'of-nome', l.unidade));
                    if (l.unidades_qtd > 1) { $unidade.append(el('div', 'of-sub', l.unidades_qtd + ' unidades com este CNPJ (somadas)')); }
                }
                $tr.append($unidade);

                var $contas = el('td', 'of-numero' + (l.situacao === 'excedente' ? ' is-alerta' : ''));
                if (l.na_tecnospeed && !l.erro) {
                    $contas.append(el('a', 'of-link-contas', l.contas_ativas).attr({href: '#', title: 'Ver as contas do pagador'}));
                } else {
                    $contas.text(l.na_tecnospeed ? '–' : '0');
                }
                if (l.contas_total !== l.contas_ativas) { $contas.append(el('small', '', 'de ' + l.contas_total + ' cadastradas')); }
                $tr.append($contas);

                $tr.append(celulaNumero(l.habilitacoes_total, l.habilitacoes_registros > 1 ? l.habilitacoes_registros + ' habilitações' : ''));
                var inativas = l.habilitacoes_total - l.habilitacoes_ativas;
                $tr.append(celulaNumero(l.habilitacoes_ativas, inativas > 0 ? inativas + ' inativa' + (inativas === 1 ? '' : 's') : '',
                    $.inArray(l.situacao, ['sobra', 'sem_pagador', 'nao_cadastrado', 'pagador_inativo']) !== -1 ? 'is-aviso' : ''));

                var $situacao = el('td', 'of-situacao').append(labelSituacao(l.situacao));
                if (inativas > 0 && l.situacao !== 'sem_habilitacao') {
                    $situacao.append(' ').append(el('span', 'label label-default', 'Habilitações inativas'));
                }
                $tr.append($situacao);
                trs.push($tr, linhaContas(l));
            });
            return trs;
        }

        function filtrarTabela($tbody, termo, filtro) {
            termo = semAcento(termo).trim();
            var soDigitos = termo.replace(/\D/g, '');
            var porDigitos = soDigitos.length >= 4 && soDigitos.length === termo.replace(/[.\/\-\s]/g, '').length;
            var visiveis = 0;
            $tbody.children('tr.of-linha').each(function () {
                var $tr = $(this);
                var l = $tr.data('item');
                var texto = $tr.attr('data-busca');
                var mostrar = termo === '' || texto.indexOf(termo) !== -1 || (porDigitos && texto.indexOf(soDigitos) !== -1);
                if (mostrar && filtro) {
                    if (filtro === 'divergencias') { mostrar = l.situacao !== 'ok'; }
                    else if (filtro === 'pagadores') { mostrar = l.na_tecnospeed; }
                    else { mostrar = l.situacao === filtro; }
                }
                $tr.toggle(mostrar);
                if (!mostrar) { $tr.next('tr.of-contas').hide(); }
                if (mostrar) { visiveis++; }
            });
            $tbody.children('tr.of-sem-resultado').remove();
            if (!visiveis) {
                $tbody.append(el('tr', 'of-sem-resultado').append(el('td', 'of-vazio', 'Nenhum item para a busca ou o filtro.').attr('colspan', 7)));
            }
        }

        $(document).on('click', '.of-link-contas', function (e) {
            e.preventDefault();
            $(this).closest('tr').next('tr.of-contas').toggle();
        });

        /* ---------------- comparação atual ---------------- */

        var $linhas = $('#of-linhas');
        var $busca = $('#of-busca');
        var $filtro = $('#of-filtro');

        function aplicarFiltro() {
            if (!linhasAtuais.length) { return; }
            filtrarTabela($linhas, $busca.val(), $filtro.val());
            $('.of-kpi[data-filtro]').removeClass('is-selecionado');
            if ($filtro.val()) { $('.of-kpi[data-filtro="' + $filtro.val() + '"]').addClass('is-selecionado'); }
        }

        function mostrarResumo(r) {
            $('#of-kpi-pagadores').text(r.pagadores_ativos);
            $('#of-kpi-contas').text(r.contas_ativas);
            $('#of-kpi-contas-detalhe').text('na TecnoSpeed, de ' + r.contas_total + ' cadastradas');
            $('#of-kpi-habilitacoes').text(r.habilitacoes_ativas);
            $('#of-kpi-habilitacoes-detalhe').text('no Xkey, de ' + r.habilitacoes_total + ' cadastradas');
            $('#of-kpi-divergencias').text(r.divergencias);
            $('#of-kpi-divergencias-detalhe').text(r.sem_pagador ? r.sem_pagador + ' habilitada(s) sem pagador ativo' : 'para conferir');
        }

        function mostrarComparacao(dados) {
            linhasAtuais = dados.linhas || [];
            mostrarResumo(dados.resumo);
            $('#of-consultado').text('Consultado em ' + dados.consultado_em);
            $linhas.empty();
            if (!linhasAtuais.length) {
                $linhas.append(el('tr').append(el('td', 'of-vazio', 'Nenhum pagador ativo na TecnoSpeed e nenhuma unidade com habilitação ativa.').attr('colspan', 7)));
                return;
            }
            $linhas.append(montarLinhas(linhasAtuais));
            aplicarFiltro();
        }

        function consultar() {
            var $botao = $('#of-atualizar').prop('disabled', true);
            alerta($('#of-alerta'));
            linhasAtuais = [];
            $linhas.empty().append(el('tr').append(el('td', 'of-vazio').attr('colspan', 7)
                .append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Consultando a TecnoSpeed e as habilitações...'))));
            $.ajax({url: urlBase + 'consultar', dataType: 'json', timeout: 200000})
                .done(mostrarComparacao)
                .fail(function (xhr) {
                    $linhas.empty().append(el('tr').append(el('td', 'of-vazio', 'Não foi possível montar a comparação.').attr('colspan', 7)));
                    alerta($('#of-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível consultar a TecnoSpeed'));
                })
                .always(function () { $botao.prop('disabled', false); });
        }

        $busca.on('input search', aplicarFiltro);
        $filtro.on('change', aplicarFiltro);
        $('#of-atualizar').on('click', consultar);
        $('.of-kpi[data-filtro]').on('click', function (e) {
            e.preventDefault();
            var filtro = $(this).attr('data-filtro');
            $filtro.val($filtro.val() === filtro ? '' : filtro);
            aplicarFiltro();
        });

        // APURADOR: o servidor consulta tudo de novo e grava; o botão fica travado até a resposta.
        var apurando = false;
        $('#of-apurar').on('click', function () {
            if (apurando) { return; }
            apurando = true;
            var $botao = $(this);
            var original = $botao.html();
            $botao.prop('disabled', true).empty().append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Apurando...'));
            $('#of-atualizar').prop('disabled', true);
            alerta($('#of-alerta'), 'info', 'Apuração em andamento: consultando a TecnoSpeed e as habilitações para gravar a fotografia. Não feche a página.');
            $.ajax({url: urlBase + 'apurar', type: 'POST', dataType: 'json', timeout: 200000})
                .done(function (dados) {
                    alerta($('#of-alerta'), 'success', dados.msg);
                    mostrarComparacao(dados);
                    historicoCarregado = false;
                })
                .fail(function (xhr) {
                    alerta($('#of-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível concluir a apuração'));
                    historicoCarregado = false;
                })
                .always(function () {
                    apurando = false;
                    $botao.prop('disabled', false).html(original);
                    $('#of-atualizar').prop('disabled', false);
                });
        });

        consultar();

        /* ---------------- histórico ---------------- */

        var $historico = $('#of-historico-linhas');
        if (!$historico.length) { return; }
        var historicoCarregado = false;
        var proximo = null;
        var apuracoes = [];

        // A troca de aba fica no script das abas (fim da página), que avisa por 'of:aba'.
        $(document).on('of:aba', function (e, aba) {
            if (aba === 'historico' && !historicoCarregado) { carregarHistorico(true); }
        });

        function linhaHistorico(a) {
            var $tr = el('tr', 'of-historico-linha');
            $tr.append(el('td', 'of-nome', '#' + a.id));
            $tr.append(el('td', '', a.iniciada_em));
            $tr.append(el('td', '', a.usuario || '–'));
            var concluida = a.status === 'C';
            $tr.append(el('td', 'text-center', concluida ? a.unidades : '–'));
            $tr.append(el('td', 'text-center', concluida ? a.contas_ativas : '–'));
            $tr.append(el('td', 'text-center', concluida ? a.habilitacoes_ativas : '–'));
            $tr.append(el('td', 'text-center' + (concluida && a.divergencias ? ' text-red' : ''), concluida ? a.divergencias : '–'));
            var st = statusApuracao[a.status] || {texto: a.status, classe: 'label-default'};
            var $status = el('td').append(el('span', 'label ' + st.classe, st.texto));
            if (a.status === 'E' && a.mensagem) { $status.attr('title', a.mensagem); }
            $tr.append($status);
            $tr.append(el('td').append(el('button', 'btn btn-default btn-xs of-ver-apuracao').attr({type: 'button', 'data-id': a.id})
                .append(el('i', 'fa fa-eye')).append(document.createTextNode(' Ver detalhes'))));
            return $tr;
        }

        function preencherSelects() {
            var concluidas = $.grep(apuracoes, function (a) { return a.status === 'C'; });
            var $base = $('#of-comparar-base');
            var $atual = $('#of-comparar-atual');
            var baseAnterior = $base.val();
            var atualAnterior = $atual.val();
            $base.empty();
            $atual.empty();
            $.each(concluidas, function (i, a) {
                var texto = '#' + a.id + ' · ' + a.iniciada_em;
                $base.append(el('option', '', texto).attr('value', a.id));
                $atual.append(el('option', '', texto).attr('value', a.id));
            });
            // Padrão: a mais recente com a anterior (ex.: hoje com ontem).
            $atual.val(atualAnterior && $atual.find('option[value="' + atualAnterior + '"]').length ? atualAnterior : (concluidas[0] ? String(concluidas[0].id) : ''));
            $base.val(baseAnterior && $base.find('option[value="' + baseAnterior + '"]').length ? baseAnterior : (concluidas[1] ? String(concluidas[1].id) : ''));
            $('#of-comparar').prop('disabled', concluidas.length < 2);
        }

        function carregarHistorico(doInicio) {
            var $mais = $('#of-historico-mais');
            if (doInicio) {
                apuracoes = [];
                $historico.empty().append(el('tr').append(el('td', 'of-vazio').attr('colspan', 9)
                    .append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Carregando as apurações...'))));
            }
            alerta($('#of-historico-alerta'));
            $.ajax({url: urlBase + 'historico', data: {inicio: doInicio ? 0 : proximo}, dataType: 'json'})
                .done(function (dados) {
                    historicoCarregado = true;
                    if (doInicio) { $historico.empty(); }
                    apuracoes = apuracoes.concat(dados.apuracoes);
                    $.each(dados.apuracoes, function (i, a) { $historico.append(linhaHistorico(a)); });
                    if (!apuracoes.length) {
                        $historico.append(el('tr').append(el('td', 'of-vazio', 'Nenhuma apuração registrada. Use o botão APURADOR na comparação atual.').attr('colspan', 9)));
                    }
                    proximo = dados.proximo;
                    $mais.toggle(proximo !== null);
                    $('#of-historico-total').text(dados.total + ' apuraç' + (dados.total === 1 ? 'ão' : 'ões'));
                    preencherSelects();
                })
                .fail(function (xhr) {
                    if (doInicio) { $historico.empty(); }
                    alerta($('#of-historico-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível carregar o histórico'));
                });
        }

        $('#of-historico-atualizar').on('click', function () { carregarHistorico(true); });
        $('#of-historico-mais button').on('click', function () { carregarHistorico(false); });

        /* ---------------- modal: detalhe e comparação ---------------- */

        var $modal = $('#of-modal');
        function abrirModal(titulo, subtitulo) {
            $('#of-modal-titulo').text(titulo);
            $('#of-modal-subtitulo').text(subtitulo || '');
            $('#of-modal-corpo').empty().append(el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Carregando...')));
            $modal.modal('show');
            return $('#of-modal-corpo');
        }
        function resumoApuracao(a) {
            var $r = el('div', 'of-resumo');
            var itens = [
                ['Pagadores ativos', a.pagadores_ativos], ['Unidades/pagadores', a.unidades], ['Contas ativas TecnoSpeed', a.contas_ativas],
                ['Habilitações Xkey', a.habilitacoes_total], ['Habilitações ativas Xkey', a.habilitacoes_ativas], ['Divergências', a.divergencias]
            ];
            $.each(itens, function (i, item) {
                $r.append(el('span').append(document.createTextNode(item[0] + ': ')).append(el('b', '', item[1])));
            });
            return $r;
        }

        $(document).on('click', '.of-ver-apuracao', function () {
            var id = $(this).attr('data-id');
            var $corpo = abrirModal('Apuração #' + id, '');
            $.ajax({url: urlBase + 'detalhe/' + encodeURIComponent(id), dataType: 'json'})
                .done(function (dados) {
                    var a = dados.apuracao;
                    var st = statusApuracao[a.status] || {texto: a.status};
                    $('#of-modal-subtitulo').text(a.iniciada_em + (a.usuario ? ' · ' + a.usuario : '') + ' · ' + st.texto +
                        ' · dados gravados no momento da apuração');
                    $corpo.empty();
                    if (a.status !== 'C') {
                        $corpo.append(el('div', 'alert alert-' + (a.status === 'E' ? 'danger' : 'warning'),
                            a.status === 'E' ? 'Apuração com erro, sem itens gravados: ' + (a.mensagem || 'motivo não registrado.') : 'Apuração ainda em andamento.'));
                        return;
                    }
                    $corpo.append(resumoApuracao(a));
                    var $busca = el('input', 'form-control').attr({type: 'search', placeholder: 'Buscar por pagador, CNPJ ou unidade...'}).css({maxWidth: '360px', marginBottom: '10px'});
                    var $tbody = el('tbody');
                    var $tabela = el('table', 'table of-tabela').append(el('thead').append(el('tr')
                        .append(el('th', '', 'Pagador')).append(el('th', '', 'CNPJ')).append(el('th', '', 'Unidade'))
                        .append(el('th', 'text-center', 'Contas ativas TecnoSpeed')).append(el('th', 'text-center', 'Habilitações Xkey'))
                        .append(el('th', 'text-center', 'Habilitações ativas Xkey')).append(el('th', '', 'Situação')))).append($tbody);
                    $tbody.append(montarLinhas(dados.itens));
                    if (!dados.itens.length) {
                        $tbody.append(el('tr').append(el('td', 'of-vazio', 'A apuração não teve pagadores nem unidades habilitadas.').attr('colspan', 7)));
                    }
                    $busca.on('input search', function () { filtrarTabela($tbody, $busca.val(), ''); });
                    $corpo.append($busca).append(el('div', 'table-responsive').append($tabela));
                })
                .fail(function (xhr) {
                    $('#of-modal-corpo').empty().append(el('div', 'alert alert-danger', mensagemErro(xhr, 'Não foi possível abrir a apuração')));
                });
        });

        function deParaCelula(l, campo) {
            var base = l[campo + '_base'];
            var atual = l[campo + '_atual'];
            var dif = l[campo + '_diferenca'];
            var $td = el('td', 'of-de-para');
            $td.append(el('span', '', base === null ? '–' : base));
            $td.append(el('span', 'of-sub', '→'));
            $td.append(el('b', '', atual === null ? '–' : atual));
            if (dif !== 0) { $td.append(el('span', 'of-delta ' + (dif > 0 ? 'is-mais' : 'is-menos'), (dif > 0 ? '+' : '') + dif)); }
            return $td;
        }
        var tiposComparacao = {
            novo: {texto: 'Passou a aparecer', classe: 'label-primary'},
            removido: {texto: 'Deixou de aparecer', classe: 'label-danger'},
            alterado: {texto: 'Mudou', classe: 'label-warning'},
            igual: {texto: 'Sem mudança', classe: 'label-default'}
        };

        $('#of-comparar').on('click', function () {
            var base = $('#of-comparar-base').val();
            var atual = $('#of-comparar-atual').val();
            if (!base || !atual || base === atual) {
                alerta($('#of-historico-alerta'), 'warning', 'Escolha duas apurações concluídas diferentes.');
                return;
            }
            var $corpo = abrirModal('Comparação de apurações', '');
            $.ajax({url: urlBase + 'comparar', data: {base: base, atual: atual}, dataType: 'json'})
                .done(function (dados) {
                    $('#of-modal-titulo').text('Apuração #' + dados.base.id + ' → #' + dados.atual.id);
                    $('#of-modal-subtitulo').text(dados.base.iniciada_em + ' → ' + dados.atual.iniciada_em + ' · dados gravados nas apurações');
                    var contagem = {novo: 0, removido: 0, alterado: 0, igual: 0};
                    $.each(dados.linhas, function (i, l) { contagem[l.tipo]++; });
                    var $r = el('div', 'of-resumo');
                    $.each(tiposComparacao, function (tipo, t) {
                        $r.append(el('span').append(el('span', 'label ' + t.classe, t.texto)).append(document.createTextNode(' ')).append(el('b', '', contagem[tipo])));
                    });
                    var $so = el('input').attr({type: 'checkbox', checked: 'checked'});
                    var $tbody = el('tbody');
                    var $tabela = el('table', 'table of-tabela').append(el('thead').append(el('tr')
                        .append(el('th', '', 'Pagador / unidade')).append(el('th', '', 'CNPJ'))
                        .append(el('th', 'text-center', 'Habilitações Xkey')).append(el('th', 'text-center', 'Habilitações ativas Xkey'))
                        .append(el('th', 'text-center', 'Contas ativas TecnoSpeed')).append(el('th', '', 'Situação')).append(el('th', '', 'Mudança')))).append($tbody);
                    $.each(dados.linhas, function (i, l) {
                        var $tr = el('tr', 'of-historico-linha').attr('data-tipo', l.tipo);
                        var $nome = el('td');
                        $nome.append(el('div', 'of-nome', l.pagador || l.unidade || '–'));
                        if (l.pagador && l.unidade) { $nome.append(el('div', 'of-sub', l.unidade)); }
                        $tr.append($nome).append(el('td', 'of-cnpj', formatarDocumento(l.documento)));
                        $tr.append(deParaCelula(l, 'habilitacoes_total')).append(deParaCelula(l, 'habilitacoes_ativas')).append(deParaCelula(l, 'contas_ativas'));
                        var $sit = el('td', 'of-situacao');
                        if (l.situacao_base && l.situacao_base !== l.situacao_atual) { $sit.append(labelSituacao(l.situacao_base)).append(el('span', 'of-sub', ' → ')); }
                        if (l.situacao_atual) { $sit.append(labelSituacao(l.situacao_atual)); }
                        $tr.append($sit);
                        var t = tiposComparacao[l.tipo];
                        $tr.append(el('td').append(el('span', 'label ' + t.classe, t.texto)));
                        $tbody.append($tr);
                    });
                    var $vazio = el('tr').append(el('td', 'of-vazio', 'Nenhuma mudança entre as duas apurações.').attr('colspan', 7));
                    $tbody.append($vazio);
                    function filtrar() {
                        var so = $so.is(':checked');
                        var visiveis = 0;
                        $tbody.children('tr[data-tipo]').each(function () {
                            var mostrar = !so || $(this).attr('data-tipo') !== 'igual';
                            $(this).toggle(mostrar);
                            if (mostrar) { visiveis++; }
                        });
                        $vazio.toggle(!visiveis);
                    }
                    $so.on('change', filtrar);
                    $corpo.empty().append($r)
                        .append(el('div', 'checkbox').append(el('label').append($so).append(document.createTextNode(' Mostrar só as unidades com mudança'))))
                        .append(el('div', 'table-responsive').append($tabela));
                    filtrar();
                })
                .fail(function (xhr) {
                    $('#of-modal-corpo').empty().append(el('div', 'alert alert-danger', mensagemErro(xhr, 'Não foi possível comparar as apurações')));
                });
        });
    });
</script>

<script type="text/javascript">
    // Abas e log do Open Finance (aba Logs: API do token, chamadas à TecnoSpeed e rotina). Texto só por .text().
    $(function () {
        $('.of-abas a').on('click', function (e) {
            e.preventDefault();
            var aba = $(this).attr('data-aba');
            $('.of-abas a').removeClass('is-ativa');
            $(this).addClass('is-ativa');
            $.each(['atual', 'historico', 'logs'], function (i, nome) { $('#of-aba-' + nome).toggle(aba === nome); });
            $(document).trigger('of:aba', [aba]);
        });

        var $linhas = $('#of-log-linhas');
        if (!$linhas.length) { return; }
        var urlLogs = '<?php echo site_url('open_finance/logs') ?>';
        var carregado = false;
        var proximo = null;
        var origens = {
            API: {texto: 'API', classe: 'label-primary'},
            TECNOSPEED: {texto: 'TecnoSpeed', classe: 'label-info'},
            ROTINA: {texto: 'Rotina', classe: 'label-default'},
            TELA: {texto: 'Xkey Chamados', classe: 'bg-purple'}
        };

        function el(tag, classe, texto) {
            var $e = $(document.createElement(tag));
            if (classe) { $e.addClass(classe); }
            if (texto !== undefined && texto !== null) { $e.text(texto); }
            return $e;
        }
        function erroDe(xhr, padrao) {
            var r = xhr && xhr.responseJSON;
            return (r && (r.msg || r.mensagem)) || padrao + ' (' + (xhr && xhr.status ? 'HTTP ' + xhr.status : 'sem resposta') + ').';
        }
        function filtros(inicio) {
            return {
                data_de: $('#of-log-de').val(), data_ate: $('#of-log-ate').val(), origem: $('#of-log-origem').val(),
                busca: $.trim($('#of-log-busca').val()), so_erros: $('#of-log-erros').is(':checked') ? '1' : '', inicio: inicio
            };
        }
        function linha(l) {
            var $tr = el('tr', 'of-historico-linha');
            $tr.append(el('td', '', l.data));
            var o = origens[l.origem] || {texto: l.origem, classe: 'label-default'};
            $tr.append(el('td').append(el('span', 'label ' + o.classe, o.texto)));
            $tr.append(el('td', '', l.acao));
            var $cli = el('td');
            $cli.append(el('div', '', l.unidade || '–'));
            if (l.documento) { $cli.append(el('small', 'text-muted', l.documento)); }
            $tr.append($cli);
            $tr.append(el('td', '', l.conta || (l.conta_id ? '#' + l.conta_id : '–')));
            var $res = el('td').append(el('span', 'label ' + (l.sucesso ? 'label-success' : 'label-danger'), l.sucesso ? 'OK' : 'Erro'));
            if (l.http_status) { $res.append(el('small', 'text-muted', ' ' + l.http_status)); }
            $tr.append($res);
            $tr.append(el('td', l.sucesso ? '' : 'text-red', l.mensagem));
            $tr.append(el('td').append(el('button', 'btn btn-default btn-xs of-ver-log').attr({type: 'button', 'data-id': l.id, title: 'Ver o que foi enviado e o que voltou'})
                .append(el('i', 'fa fa-eye'))));
            return $tr;
        }
        function carregar(doInicio) {
            if (doInicio) {
                $linhas.empty().append(el('tr').append(el('td', 'of-vazio').attr('colspan', 8)
                    .append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Carregando o log...'))));
            }
            $('#of-log-alerta').empty();
            $.ajax({url: urlLogs, data: filtros(doInicio ? 0 : proximo), dataType: 'json'})
                .done(function (dados) {
                    carregado = true;
                    if (doInicio) { $linhas.empty(); }
                    $.each(dados.logs, function (i, l) { $linhas.append(linha(l)); });
                    if (doInicio && !dados.logs.length) {
                        $linhas.append(el('tr').append(el('td', 'of-vazio', 'Nenhum registro no período com esses filtros.').attr('colspan', 8)));
                    }
                    proximo = dados.proximo;
                    $('#of-log-mais').toggle(proximo !== null);
                    $('#of-log-total').text(dados.total + ' registro' + (dados.total === 1 ? '' : 's'));
                })
                .fail(function (xhr) {
                    if (doInicio) { $linhas.empty(); }
                    $('#of-log-alerta').empty().append(el('div', 'alert alert-danger', erroDe(xhr, 'Não foi possível carregar o log')));
                });
        }

        $(document).on('of:aba', function (e, aba) {
            if (aba === 'logs' && !carregado) { carregar(true); }
        });
        $('#of-log-filtrar').on('click', function () { carregar(true); });
        $('#of-log-busca').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); carregar(true); } });
        $('#of-log-origem, #of-log-erros').on('change', function () { carregar(true); });
        $('#of-log-mais button').on('click', function () { carregar(false); });

        $(document).on('click', '.of-ver-log', function () {
            var id = $(this).attr('data-id');
            $('#of-modal-titulo').text('Log #' + id);
            $('#of-modal-subtitulo').text('');
            var $corpo = $('#of-modal-corpo').empty().append(el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Carregando...')));
            $('#of-modal').modal('show');
            $.ajax({url: urlLogs + '/' + encodeURIComponent(id), dataType: 'json'})
                .done(function (dados) {
                    var l = dados.log;
                    var o = origens[l.origem] || {texto: l.origem};
                    $('#of-modal-subtitulo').text(l.data + ' · ' + o.texto + ' · ' + l.acao);
                    var $dl = el('dl', 'dl-horizontal');
                    var itens = [
                        ['Resultado', (l.sucesso ? 'OK' : 'Erro') + (l.http_status ? ' (HTTP ' + l.http_status + ')' : '')],
                        ['Mensagem', l.mensagem || '–'], ['Cliente', l.unidade || '–'], ['Titular', l.documento || '–'],
                        ['Conta', l.conta || (l.conta_id ? '#' + l.conta_id : '–')], ['Usuário', l.usuario || '–'], ['IP', l.ip || '–'],
                        ['Duração', l.duracao_ms !== null ? l.duracao_ms + ' ms' : '–']
                    ];
                    $.each(itens, function (i, it) { $dl.append(el('dt', '', it[0])).append(el('dd', '', it[1])); });
                    $corpo.empty().append($dl);
                    if (l.detalhe) {
                        $corpo.append(el('h5', '', 'Enviado e recebido')).append(el('pre', 'of-log-detalhe', l.detalhe));
                    }
                })
                .fail(function (xhr) {
                    $corpo.empty().append(el('div', 'alert alert-danger', erroDe(xhr, 'Não foi possível abrir o registro')));
                });
        });
    });
</script>
