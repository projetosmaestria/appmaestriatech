<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Tela Open Finance: comparação atual (TecnoSpeed x habilitações), APURADOR e histórico de apurações.
// Os dados chegam por AJAX (consultar, apurar, historico, detalhe, comparar) e entram no DOM só por .text().
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content of-page">
        <?php if (!empty($message)) { echo $message; } ?>

        <div class="of-topo">
        <nav class="of-abas">
            <a href="#" class="is-ativa" data-aba="atual"><i class="fa fa-exchange"></i> Comparação atual</a>
            <a href="#" data-aba="erros"><i class="fa fa-exclamation-triangle"></i> Erros <span class="label label-danger" id="of-erros-total" style="display:none"></span></a>
            <a href="#" data-aba="apuracao" style="display:none"><i class="fa fa-calculator"></i> Apuração</a>
            <?php if ($pode_historico) { ?>
                <a href="#" data-aba="historico"><i class="fa fa-history"></i> Histórico de apurações</a>
            <?php } ?>
        </nav>
        </div>

        <div id="of-aba-atual">
            <div class="row">
                <div class="col-md-3 col-sm-6"><a href="#" class="of-kpi" data-filtro="pagadores"><span>Pagadores ativos</span><strong class="text-light-blue" id="of-kpi-pagadores">–</strong><small>na TecnoSpeed</small></a></div>
                <div class="col-md-3 col-sm-6"><div class="of-kpi"><span>Pode ativar</span><strong class="text-purple" id="of-kpi-habilitacoes">–</strong><small id="of-kpi-habilitacoes-detalhe">contas liberadas nas habilitações</small></div></div>
                <div class="col-md-3 col-sm-6"><div class="of-kpi"><span>Contas ativas</span><strong class="text-green" id="of-kpi-contas">–</strong><small id="of-kpi-contas-detalhe">na TecnoSpeed</small></div></div>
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
                        <option value="repetidas">Com contas duplicadas</option>
                        <?php foreach ($situacoes as $codigo => $rotulo) { ?>
                            <option value="<?php echo html_escape($codigo) ?>"><?php echo html_escape($rotulo) ?></option>
                        <?php } ?>
                    </select>
                    <button type="button" class="btn btn-default" id="of-atualizar"><i class="fa fa-refresh"></i> Atualizar</button>
                    <?php if ($pode_apurar) { ?>
                        <button type="button" class="btn btn-primary" id="of-apurar" title="Consulta tudo de novo e mostra quantas unidades estão em cada situação, com Excel e PDF"><i class="fa fa-calculator"></i> APURADOR</button>
                    <?php } ?>
                    <?php if ($pode_desligar) { ?>
                        <button type="button" class="btn btn-default" id="of-lote" disabled title="Ver todas as contas sem conexão com o banco e desligar várias de uma vez"><i class="fa fa-power-off"></i> Desligar várias<span></span></button>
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
                                <th class="text-center" style="width:120px">Pode ativar</th>
                                <th class="text-center" style="width:120px">Contas ativas</th>
                                <th style="width:190px">Situação</th>
                            </tr>
                        </thead>
                        <tbody id="of-linhas">
                            <tr><td colspan="6" class="of-vazio"><i class="fa fa-spinner fa-spin"></i> Consultando a TecnoSpeed e as habilitações...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="box-footer of-legenda">
                    <strong>Pode ativar</strong>: quantas contas o cliente pode ter, somando as habilitações vigentes do SAX - OpenFinance com o módulo liberado.
                    <strong>Contas ativas</strong>: contas conectadas ao banco e com o extrato ligado na TecnoSpeed (clique no número para ver as contas do cliente; as já desligadas não aparecem).
                    <strong>Pendentes</strong>: aguardando autorização, em validação ou com falha; não estão ativas, mas ocupam vaga até autorizar, revogar ou desligar.
                    Revogadas e desligadas não ocupam vaga.
                    <strong>Duplicadas</strong>: a mesma conta bancária cadastrada mais de uma vez; cada cadastro ativo conta como uma conta.
                </div>
            </div>
        </div>

        <div id="of-aba-erros" style="display:none">
            <div class="box">
                <div class="box-body table-responsive no-padding">
                    <table class="table of-tabela">
                        <thead>
                            <tr>
                                <th>Unidade</th>
                                <th style="width:165px">CNPJ</th>
                                <th class="text-center" style="width:120px">Pode ativar</th>
                                <th>Erro na consulta</th>
                            </tr>
                        </thead>
                        <tbody id="of-erros-linhas"></tbody>
                    </table>
                </div>
                <div class="box-footer of-legenda">
                    A TecnoSpeed não devolveu os dados destas unidades na última consulta. Elas não entram na comparação, nos totais nem no
                    APURADOR; quando a consulta voltar a funcionar, a unidade volta sozinha para a comparação.
                </div>
            </div>
        </div>

        <div id="of-aba-apuracao" style="display:none">
            <div id="of-apuracao-alerta"></div>
            <div id="of-apuracao-corpo" style="display:none">
                <div class="of-toolbar of-apuracao-topo">
                    <div>
                        <div class="of-nome" id="of-apuracao-titulo"></div>
                        <div class="of-sub">Clique num cartão para ver só as unidades dele.</div>
                    </div>
                    <a class="btn btn-default" id="of-apuracao-excel"><i class="fa fa-file-excel-o text-green"></i> Excel</a>
                    <a class="btn btn-default" id="of-apuracao-pdf"><i class="fa fa-file-pdf-o text-red"></i> PDF</a>
                </div>
                <div class="of-cartoes" id="of-apuracao-cartoes"></div>
                <div class="box">
                    <div class="box-header with-border of-toolbar">
                        <div class="input-group of-busca">
                            <input type="search" id="of-apuracao-busca" class="form-control" placeholder="Buscar por pagador, CNPJ ou unidade..." autocomplete="off">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                        </div>
                        <span class="of-consultado" id="of-apuracao-totais"></span>
                    </div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table of-tabela">
                            <thead>
                                <tr>
                                    <th>Pagador</th>
                                    <th style="width:165px">CNPJ</th>
                                    <th>Unidade</th>
                                    <th class="text-center" style="width:120px">Pode ativar</th>
                                    <th class="text-center" style="width:120px">Contas ativas</th>
                                    <th style="width:230px">Resultado</th>
                                </tr>
                            </thead>
                            <tbody id="of-apuracao-linhas"></tbody>
                        </table>
                    </div>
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
                                    <th class="text-center" style="width:110px">Pode ativar</th>
                                    <th class="text-center" style="width:110px">Contas ativas</th>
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
    .of-topo { display: flex; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #d2d6de; }
    .of-topo > .btn { margin-left: auto; flex-shrink: 0; }
    .of-abas { display: flex; flex-wrap: wrap; gap: 4px; }
    .of-abas a { padding: 8px 16px; color: #555; border-bottom: 3px solid transparent; margin-bottom: -1px; font-weight: 600; }
    .of-abas a:hover { color: #3c8dbc; }
    .of-abas a.is-ativa { color: #3c8dbc; border-bottom-color: #3c8dbc; }
    .of-kpi { display: block; background: #fff; border-radius: 6px; box-shadow: 0 1px 2px rgba(0, 0, 0, .1); padding: 14px 16px; margin-bottom: 15px; color: #333; transition: box-shadow .15s; }
    a.of-kpi:hover { color: #333; box-shadow: 0 3px 10px rgba(0, 0, 0, .15); }
    .of-kpi.is-selecionado { box-shadow: 0 0 0 2px #3c8dbc; }
    .of-kpi span { display: block; color: #777; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
    .of-kpi strong { display: block; font-size: 26px; line-height: 1.2; }
    .of-kpi small { color: #999; }
    .of-cartoes { display: grid; grid-template-columns: repeat(auto-fill, minmax(215px, 1fr)); gap: 0 15px; }
    .of-apuracao-topo { margin-bottom: 15px; }
    .of-apuracao-topo > div { margin-right: auto; }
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
    .of-desligar-conta { border: 0; background: none; padding: 0 0 0 4px; color: #dd4b39; font-weight: 600; }
    .of-desligar-conta:hover { text-decoration: underline; }
    .of-contas .of-repetidas, .of-contas .of-lote-pagador { margin-right: 4px; }
    .of-tabela > tbody > tr.of-lote-grupo > td { background: #f4f6f8; }
    .of-lote-grupo.is-oculta, .of-lote-conta.is-oculta { display: none; }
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

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

        // Resultado na aba Apuração (os rótulos vêm do servidor)
        var classesResultado = {acima: 'label-danger', sem_conta: 'label-warning', pode_mais: 'label-info', em_dia: 'label-success', vencida: 'label-default', erro: 'label-danger'};
        var coresResultado = {acima: 'text-red', sem_conta: 'text-yellow', pode_mais: 'text-aqua', em_dia: 'text-green', vencida: 'text-muted', erro: 'text-red'};
        var gruposApuracao = {};
        function labelResultado(codigo) {
            return el('span', 'label ' + classesResultado[codigo], gruposApuracao[codigo] ? gruposApuracao[codigo].rotulo : codigo);
        }

        /* ---------------- grid de comparação (atual e apurações) ---------------- */

        function celulaNumero(valor, detalhe, classeExtra) {
            var $td = el('td', 'of-numero' + (classeExtra ? ' ' + classeExtra : ''), valor);
            if (detalhe) { $td.append(el('small', '', detalhe)); }
            return $td;
        }

        function linhaContas(l) {
            var $td = el('td').attr('colspan', 6);
            // As desligadas não aparecem (não contam nem ocupam vaga)
            var ligadas = $.grep(l.contas || [], function (c) { return c.estado !== 'desligada'; });
            if (!l.contas || !l.contas.length) {
                $td.append(el('span', 'of-sub', 'Nenhuma conta cadastrada para este pagador na TecnoSpeed.'));
            } else if (!ligadas.length) {
                $td.append(el('span', 'of-sub', 'Nenhuma conta ligada neste pagador.'));
            } else {
                // As da mesma conta bancária ficam juntas (grupo só vem na consulta atual)
                var contas = ligadas.sort(function (a, b) { return (a.grupo || 0) - (b.grupo || 0) || (b.ativa ? 1 : 0) - (a.ativa ? 1 : 0); });
                $.each(contas, function (i, c) {
                    var $chip = el('span', 'of-chip' + (!c.ativa ? ' is-inativa' : (c.repetida ? ' is-aviso' : '')));
                    $chip.append(el('i', 'fa ' + (c.ativa ? 'fa-check-circle' : 'fa-ban')));
                    $chip.append(document.createTextNode(' ' + textoConta(c) + ' · ' + (estadosConta[c.estado] || (c.ativa ? 'ativa' : 'inativa')) + (c.duplicada ? ' · duplicada' : '') + (c.api ? ' · da API' : '')));
                    if (desligavel(c)) {
                        $chip.append(' ').append(el('button', 'of-desligar-conta', 'Desligar').attr({type: 'button', 'data-hash': c.hash, 'data-conta': textoConta(c),
                            'data-api': c.api ? 'S' : 'N', title: 'Desligar a conta para liberar a vaga'}));
                    }
                    $td.append($chip);
                });
            }
            // Duplicadas que não contam como ativas (sem conexão): sem aviso na linha, mas ainda dá para desligar
            if (!l.contas_repetidas && $.grep(l.contas || [], function (c) { return c.duplicada; }).length) {
                $td.append(el('button', 'btn btn-default btn-xs of-repetidas', ' Ver duplicadas').attr('type', 'button').prepend(el('i', 'fa fa-clone')));
            }
            if (desligaveis(l).length > 1) {
                $td.append(el('button', 'btn btn-default btn-xs of-lote-pagador', ' Desligar várias').attr('type', 'button').prepend(el('i', 'fa fa-power-off')));
            }
            return el('tr', 'of-contas').data('item', l).hide().append($td);
        }

        var estadosConta = {ativa: 'ativa', pendente: 'aguardando autorização', validacao: 'em validação no banco', revogada: 'revogada',
            falha: 'falha na conexão', desligada: 'extrato desligado', nao_encontrada: 'não encontrada'};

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
                    $contas.text(l.na_tecnospeed || l.erro ? '–' : '0');
                }
                $tr.append(celulaNumero(l.habilitacoes_ativas, '',
                    $.inArray(l.situacao, ['sobra', 'sem_pagador', 'nao_cadastrado', 'pagador_inativo']) !== -1 ? 'is-aviso' : ''));
                // Ocupam vaga no limite até o titular autorizar (só na consulta atual)
                if (l.contas_pendentes > 0) { $contas.append(el('small', '', '+ ' + l.contas_pendentes + (l.contas_pendentes === 1 ? ' pendente' : ' pendentes'))); }
                $tr.append($contas);

                var $situacao = el('td', 'of-situacao').append(l.resultado ? labelResultado(l.resultado) : labelSituacao(l.situacao));
                if (l.contas_repetidas > 0) {
                    var unicas = l.contas_ativas - l.contas_repetidas;
                    $situacao.append(el('div', 'of-sub', l.contas_repetidas + (l.contas_repetidas === 1 ? ' cadastro duplicado' : ' cadastros duplicados')
                        + ' · ' + unicas + (unicas === 1 ? ' conta diferente' : ' contas diferentes')));
                    $situacao.append(el('button', 'btn btn-warning btn-xs of-repetidas', ' Ver duplicadas').attr('type', 'button').prepend(el('i', 'fa fa-clone')));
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
                    // Aba Apuração: cada unidade tem um só resultado
                    if (l.resultado) { mostrar = filtro === 'pagadores' ? l.na_tecnospeed : l.resultado === filtro; }
                    else if (filtro === 'divergencias') { mostrar = l.situacao !== 'ok'; }
                    else if (filtro === 'pagadores') { mostrar = l.na_tecnospeed; }
                    else if (filtro === 'repetidas') { mostrar = l.contas_repetidas > 0; }
                    else { mostrar = l.situacao === filtro; }
                }
                $tr.toggle(mostrar);
                if (!mostrar) { $tr.next('tr.of-contas').hide(); }
                if (mostrar) { visiveis++; }
            });
            $tbody.children('tr.of-sem-resultado').remove();
            if (!visiveis) {
                $tbody.append(el('tr', 'of-sem-resultado').append(el('td', 'of-vazio', 'Nenhum item para a busca ou o filtro.').attr('colspan', 6)));
            }
        }

        $(document).on('click', '.of-link-contas', function (e) {
            e.preventDefault();
            $(this).closest('tr').next('tr.of-contas').toggle();
        });

        /* ---------------- contas duplicadas ---------------- */

        var podeDesligar = <?php echo $pode_desligar ? 'true' : 'false' ?>;
        var acoes = {
            manter: {texto: 'Manter', classe: 'label-success'},
            desligar: {texto: 'Desligar', classe: 'label-danger'},
            escolher: {texto: 'Escolher', classe: 'label-warning'},
            nao_conferido: {texto: 'Não conferido', classe: 'label-default'}
        };

        $(document).on('click', '.of-repetidas', function () { abrirRepetidas($(this).closest('tr').data('item')); });

        // Confirmação pelo Swal; sem ele (CDN fora do ar), o confirm do navegador
        function confirmar(titulo, texto, acao, rotulo) {
            if (!window.Swal) {
                if (window.confirm(titulo + '\n\n' + texto)) { acao(); }
                return;
            }
            Swal.fire({title: titulo, text: texto, icon: 'warning', showCancelButton: true, confirmButtonText: rotulo || 'Sim, desligar',
                cancelButtonText: 'Cancelar', confirmButtonColor: '#dd4b39', reverseButtons: true, focusCancel: true})
                .then(function (r) { if (r.isConfirmed) { acao(); } });
        }

        /* ---------------- desligar contas sem conexão (pendente, em validação, com falha ou revogada) ---------------- */

        function textoConta(c) {
            var partes = [];
            if (c.banco) { partes.push('Banco ' + c.banco); }
            if (c.agencia) { partes.push('Ag. ' + c.agencia); }
            if (c.conta) { partes.push('C/C ' + c.conta); }
            return partes.join(' · ') || 'Conta';
        }
        function desligavel(c) { return podeDesligar && !!c.hash && c.ligada && !c.ativa && c.estado !== 'desligada'; }
        function desligaveis(l) { return $.grep(l.contas || [], desligavel); }
        function desligarContas(documento, hashes, excluir) {
            return $.ajax({url: urlBase + 'desligar_pendentes', type: 'POST', data: {documento: documento, hashes: hashes, excluir: excluir ? '1' : '0'}, dataType: 'json', timeout: 200000});
        }
        var avisoPendente = ' Se o titular ainda estiver autorizando no banco, ele terá de recomeçar pelo sistema.';
        var avisoApi = ' Conta marcada "da API" também fica inativa em Habilitações > Ver Token API.';
        var avisoExcluir = 'A TecnoSpeed não desliga contas deste banco. Excluir apaga o cadastro de vez, sem volta: para usar a conta de novo, será preciso cadastrar e o titular autorizar outra vez.';

        $(document).on('click', '.of-desligar-conta', function () {
            var $botao = $(this);
            var l = $botao.closest('tr').data('item');
            var nome = (l.pagador || l.unidade) + ' · ' + $botao.attr('data-conta');
            function enviar(excluir) {
                $botao.prop('disabled', true);
                desligarContas(l.documento, [$botao.attr('data-hash')], excluir)
                    .done(function (d) {
                        var i = d.itens[0];
                        if (i.ok) { consultar(); } else { $botao.prop('disabled', false); }
                        alerta($('#of-alerta'), i.ok ? 'success' : 'danger', i.conta + ': ' + i.texto);
                        if (i.pode_excluir && !excluir) {
                            confirmar('Excluir esta conta da TecnoSpeed?', nome + '. ' + avisoExcluir, function () { enviar(true); }, 'Sim, excluir');
                        }
                    })
                    .fail(function (xhr) { $botao.prop('disabled', false); alerta($('#of-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível desligar a conta')); });
            }
            confirmar('Desligar esta conta?', nome + ': a conta deixa de ocupar vaga.' + avisoPendente + ($botao.attr('data-api') === 'S' ? avisoApi : ''), function () { enviar(false); });
        });

        // Em lote: todos os pagadores (botão da barra) ou só um (botão na lista de contas dele)
        $('#of-lote').on('click', function () { abrirLote(linhasAtuais, 'Todos os clientes da última consulta'); });
        $(document).on('click', '.of-lote-pagador', function () {
            var l = $(this).closest('tr').data('item');
            abrirLote([l], (l.pagador || l.unidade) + ' · ' + formatarDocumento(l.documento));
        });

        function atualizarBotaoLote() {
            var n = 0;
            $.each(linhasAtuais, function (i, l) { n += desligaveis(l).length; });
            $('#of-lote').prop('disabled', !n).find('span').text(n ? ' (' + n + ')' : '');
        }

        function abrirLote(linhas, subtitulo) {
            var $corpo = $('#of-modal-corpo').empty();
            $('#of-modal-titulo').text('Desligar várias contas');
            $('#of-modal-subtitulo').text(subtitulo);
            $corpo.append(el('p', 'of-sub', 'Contas que não estão conectadas ao banco: aguardando autorização, em validação, com falha ou revogadas. '
                + 'As conectadas não aparecem aqui. Depois de desligada, a conta sai da lista do cliente e não ocupa mais vaga.'));
            var porEstado = {};
            var $tbody = el('tbody');
            $.each(linhas, function (g, l) {
                var contas = desligaveis(l);
                if (!contas.length) { return; }
                $tbody.append(el('tr', 'of-lote-grupo').attr('data-grupo', g)
                    .append(el('td', 'text-center').append(el('input', 'of-lote-todas').attr({type: 'checkbox', title: 'Marcar todas deste cliente'})))
                    .append(el('td').attr('colspan', 2).append(el('span', 'of-nome', l.pagador || l.unidade))
                        .append(el('span', 'of-sub', ' · ' + formatarDocumento(l.documento) + ' · pode ativar ' + l.habilitacoes_ativas + ' · ' + l.contas_ativas + (l.contas_ativas === 1 ? ' ativa' : ' ativas')))));
                $.each(contas, function (i, c) {
                    porEstado[c.estado] = (porEstado[c.estado] || 0) + 1;
                    $tbody.append(el('tr', 'of-lote-conta').attr({'data-grupo': g, 'data-estado': c.estado})
                        .append(el('td', 'text-center').append(el('input', 'of-lote-marca').attr({type: 'checkbox', title: 'Desligar esta conta'}).val(c.hash)))
                        .append(el('td', '', textoConta(c) + (c.duplicada ? ' · duplicada' : '') + (c.api ? ' · da API' : '')))
                        .append(el('td', '', estadosConta[c.estado] || c.estado)));
                });
            });
            if (!$tbody.children().length) {
                $corpo.append(el('div', 'alert alert-success', 'Nenhuma conta para desligar.'));
                $('#of-modal').modal('show');
                return;
            }
            var $estado = el('select', 'form-control of-filtro').attr('aria-label', 'Situação da conta').append(el('option', '', 'Todas as situações').val(''));
            $.each(porEstado, function (codigo, n) { $estado.append(el('option', '', (estadosConta[codigo] || codigo) + ' (' + n + ')').val(codigo)); });
            var $botao = el('button', 'btn btn-danger').attr({type: 'button', id: 'of-lote-desligar'});
            $corpo.append(el('div', 'of-toolbar').css('margin-bottom', '10px').append($estado).append($botao));
            var $tudo = el('input').attr({type: 'checkbox', id: 'of-lote-tudo', title: 'Marcar todas as contas da lista'});
            $corpo.append(el('div', 'table-responsive').append(el('table', 'table of-tabela').append(el('thead').append(el('tr')
                .append(el('th', 'text-center').css('width', '50px').append($tudo)).append(el('th', '', 'Conta')).append(el('th', '', 'Situação').css('width', '220px')))).append($tbody)));

            // A situação filtrada esconde e desmarca as outras: só é desligado o que está na tela
            function contas(grupo) {
                return $tbody.children('.of-lote-conta:not(.is-oculta)' + (grupo === undefined ? '' : '[data-grupo="' + grupo + '"]')).find('.of-lote-marca');
            }
            function refletir($caixa, $itens) {
                var n = $itens.filter(':checked').length;
                $caixa.prop('checked', n > 0 && n === $itens.length).prop('indeterminate', n > 0 && n < $itens.length);
                return n;
            }
            function atualizar() {
                $tbody.children('.of-lote-grupo').each(function () { refletir($(this).find('.of-lote-todas'), contas($(this).attr('data-grupo'))); });
                var n = refletir($tudo, contas());
                $botao.text(n ? 'Desligar ' + n + (n === 1 ? ' conta' : ' contas') : 'Nenhuma conta marcada').prop('disabled', !n);
            }
            $estado.on('change', function () {
                var estado = $estado.val();
                $tbody.children('.of-lote-conta').each(function () {
                    var fora = estado !== '' && $(this).attr('data-estado') !== estado;
                    $(this).toggleClass('is-oculta', fora);
                    if (fora) { $(this).find('input').prop('checked', false); }
                });
                $tbody.children('.of-lote-grupo').each(function () { $(this).toggleClass('is-oculta', !contas($(this).attr('data-grupo')).length); });
                atualizar();
            });
            $tudo.on('change', function () { contas().prop('checked', this.checked); atualizar(); });
            $tbody.on('change', '.of-lote-todas', function () { contas($(this).closest('tr').attr('data-grupo')).prop('checked', this.checked); atualizar(); });
            $tbody.on('change', '.of-lote-marca', atualizar);
            atualizar();

            $botao.on('click', function () {
                var pedidos = [];
                var total = 0;
                $tbody.children('.of-lote-grupo').each(function () {
                    var g = $(this).attr('data-grupo');
                    var hashes = contas(g).filter(':checked').map(function () { return this.value; }).get();
                    if (hashes.length) { pedidos.push({linha: linhas[g], hashes: hashes}); total += hashes.length; }
                });
                confirmar(total === 1 ? 'Desligar 1 conta?' : 'Desligar ' + total + ' contas?',
                    (pedidos.length === 1 ? 'De 1 cliente. ' : 'De ' + pedidos.length + ' clientes. ') + 'As contas marcadas deixam de ocupar vaga.' + avisoPendente + avisoApi,
                    function () { desligarLote($corpo, pedidos, total, false); });
            });
            $('#of-modal').modal('show');
        }

        // Um pedido por cliente, um depois do outro; a falha de um não interrompe os demais. As que a TecnoSpeed não deixa
        // desligar voltam num botão à parte, para excluir o cadastro
        function desligarLote($corpo, pedidos, total, excluir) {
            var feitas = 0;
            var falhas = [];
            var paraExcluir = [];
            var totalExcluir = 0;
            var $andamento = el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(el('span'));
            $corpo.empty().append($andamento);
            $('#of-modal [data-dismiss=modal]').prop('disabled', true);
            function proximo(i) {
                if (i >= pedidos.length) { terminar(); return; }
                var l = pedidos[i].linha;
                var nome = l.pagador || l.unidade;
                $andamento.find('span').text((excluir ? ' Excluindo' : ' Desligando') + ': cliente ' + (i + 1) + ' de ' + pedidos.length + ' (' + nome + ')...');
                desligarContas(l.documento, pedidos[i].hashes, excluir)
                    .done(function (d) {
                        var hashes = [];
                        feitas += d.desligados;
                        $.each(d.itens, function (k, item) {
                            if (item.ok) { return; }
                            falhas.push(nome + ' · ' + item.conta + ': ' + item.texto);
                            if (item.pode_excluir) { hashes.push(item.hash); }
                        });
                        if (hashes.length) { paraExcluir.push({linha: l, hashes: hashes}); totalExcluir += hashes.length; }
                    })
                    .fail(function (xhr) { falhas.push(nome + ' (' + pedidos[i].hashes.length + ' conta(s)): ' + mensagemErro(xhr, 'Não foi possível desligar')); })
                    .always(function () { proximo(i + 1); });
            }
            function terminar() {
                $('#of-modal [data-dismiss=modal]').prop('disabled', false);
                $corpo.empty().append(el('div', 'alert alert-' + (falhas.length ? 'warning' : 'success'), feitas + ' de ' + total + (total === 1 ? ' conta ' : ' contas ') + (excluir ? 'excluída' : 'desligada') + (total === 1 ? '.' : 's.')));
                if (falhas.length) {
                    var $lista = el('ul');
                    $.each(falhas, function (k, f) { $lista.append(el('li', '', f)); });
                    $corpo.append(el('p', 'of-nome', excluir ? 'Não excluídas:' : 'Não desligadas:')).append($lista);
                }
                if (totalExcluir && !excluir) {
                    $corpo.append(el('p', 'of-sub', avisoExcluir));
                    $corpo.append(el('button', 'btn btn-danger', 'Excluir ' + totalExcluir + (totalExcluir === 1 ? ' conta' : ' contas') + ' da TecnoSpeed').attr({type: 'button', id: 'of-lote-excluir'}).on('click', function () {
                        confirmar(totalExcluir === 1 ? 'Excluir 1 conta da TecnoSpeed?' : 'Excluir ' + totalExcluir + ' contas da TecnoSpeed?', avisoExcluir,
                            function () { desligarLote($corpo, paraExcluir, totalExcluir, true); }, 'Sim, excluir');
                    }));
                }
                consultar();
            }
            proximo(0);
        }

        function abrirRepetidas(l) {
            $('#of-modal-titulo').text('Contas duplicadas: ' + (l.pagador || l.unidade));
            $('#of-modal-subtitulo').text(formatarDocumento(l.documento) + ' · ' + 'pode ativar ' + l.habilitacoes_ativas + ' · ' + l.contas_ativas + ' ativas');
            var $corpo = $('#of-modal-corpo').empty().append(el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin'))
                .append(document.createTextNode(' Conferindo cada cadastro na TecnoSpeed (pode levar um minuto)...')));
            $('#of-modal').modal('show');
            $.ajax({url: urlBase + 'repetidas', data: {documento: l.documento}, dataType: 'json', timeout: 200000})
                .done(function (r) { mostrarRepetidas($corpo, l, r); })
                .fail(function (xhr) { $corpo.empty().append(el('div', 'alert alert-danger', mensagemErro(xhr, 'Não foi possível conferir as contas'))); });
        }

        function mostrarRepetidas($corpo, l, r) {
            $corpo.empty();
            if (!r.grupos.length) {
                $corpo.append(el('div', 'alert alert-success', 'Nenhuma conta duplicada neste pagador.'));
                return;
            }
            $corpo.append(el('p', 'of-sub', 'A tela mostra o que cada hash puxou na TecnoSpeed nos últimos ' + r.dias + ' dias. O que está puxando o extrato fica, e os outros da mesma conta '
                + 'já vêm marcados para desligar. Desligar tira o cadastro da contagem; se a TecnoSpeed não deixar desligar, ele é revogado ou excluído de vez.'));
            var $tbody = el('tbody');
            $.each(r.grupos, function (g, itens) {
                var c0 = itens[0];
                $tbody.append(el('tr').append(el('td', 'of-nome', 'Banco ' + c0.banco + ' · Ag. ' + c0.agencia + ' · C/C ' + c0.conta
                    + (c0.operacao ? ' · Operação ' + c0.operacao : '') + ' (' + itens.length + ' cadastros)').attr('colspan', 6)));
                $.each(itens, function (i, c) {
                    var livre = podeDesligar && (c.acao === 'desligar' || c.acao === 'escolher');
                    var $marca = el('input').attr({type: 'checkbox', 'data-grupo': g, title: 'Desligar este cadastro'}).val(c.hash)
                        .prop('checked', livre && c.acao === 'desligar').prop('disabled', !livre);
                    $tbody.append(el('tr').append(el('td', 'text-center').append($marca)).append(el('td', 'of-cnpj', c.hash))
                        .append(el('td').append(c.em_uso ? el('span', 'label label-primary', 'Puxando extrato') : el('span', c.puxou ? 'label label-default' : 'of-sub', c.puxou ? 'Puxou, sem conexão' : 'Não puxa'))
                            .append(el('div', 'of-sub', c.extratos + ' extrato(s) · ' + c.lancamentos + ' lançamento(s)')))
                        .append(el('td', '', c.status || 'Sem resposta'))
                        .append(el('td').append(el('span', 'label ' + acoes[c.acao].classe, acoes[c.acao].texto))).append(el('td', 'of-sub', c.motivo)));
                });
            });
            $corpo.append(el('div', 'table-responsive').append(el('table', 'table of-tabela').append(el('thead').append(el('tr')
                .append(el('th', 'text-center', 'Desligar')).append(el('th', '', 'Hash')).append(el('th', '', 'Extrato (' + r.dias + ' dias)')).append(el('th', '', 'Conexão com o banco')).append(el('th', '', 'O que fazer')).append(el('th', '', 'Motivo'))))
                .append($tbody)));
            if (!podeDesligar) { return; }
            var $botao = el('button', 'btn btn-danger').attr('type', 'button').css('margin-top', '12px').appendTo($corpo);
            function marcados() { return $tbody.find('input:checked'); }
            function atualizar() {
                var n = marcados().length;
                $botao.text(n ? 'Desligar ' + n + (n === 1 ? ' cadastro' : ' cadastros') : 'Nenhum cadastro marcado').prop('disabled', !n);
            }
            $tbody.on('change', 'input', atualizar);
            // Contas em que todos os cadastros foram marcados: pode, mas a confirmação avisa
            function contasSemCadastro() {
                return $.grep(r.grupos, function (itens, g) { return $tbody.find('input[data-grupo="' + g + '"]:not(:checked)').length === 0; }).length;
            }
            atualizar();
            $botao.on('click', function () {
                var hashes = marcados().map(function () { return this.value; }).get();
                var sem = contasSemCadastro();
                confirmar(hashes.length === 1 ? 'Desligar 1 cadastro duplicado?' : 'Desligar ' + hashes.length + ' cadastros duplicados?',
                    (l.pagador || l.unidade) + ': os cadastros marcados saem da TecnoSpeed: são desligados ou, se ela não deixar, revogados ou excluídos de vez, sem volta. Os desmarcados não mudam.'
                        + (sem ? ' ' + (sem === 1 ? '1 conta fica' : sem + ' contas ficam') + ' sem nenhum cadastro: para usar de novo, será preciso cadastrar e autorizar outra vez.' : ''),
                    function () { desligar(hashes); });
            });
            function desligar(hashes) {
                $botao.prop('disabled', true).text('Desligando...');
                $tbody.find('input').prop('disabled', true);
                $.ajax({url: urlBase + 'desligar_repetidas', type: 'POST', data: {documento: l.documento, hashes: hashes}, dataType: 'json', timeout: 200000})
                    .done(function (d) {
                        $corpo.empty().append(el('div', 'alert alert-' + (d.erro ? 'warning' : 'success'), d.msg));
                        consultar();
                    })
                    .fail(function (xhr) {
                        $corpo.empty().append(el('div', 'alert alert-danger', mensagemErro(xhr, 'Não foi possível desligar os cadastros')));
                    });
            }
        }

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
            $('#of-kpi-contas-detalhe').text('na TecnoSpeed');
            $('#of-kpi-habilitacoes').text(r.habilitacoes_ativas);
            $('#of-kpi-divergencias').text(r.divergencias);
            $('#of-kpi-divergencias-detalhe').text(r.sem_pagador ? r.sem_pagador + ' habilitada(s) sem pagador ativo' : 'para conferir');
        }

        // Aba Erros: unidades que a TecnoSpeed não respondeu. aviso = texto no lugar da lista (consultando ou falha geral)
        function mostrarErros(erros, aviso) {
            var $tbody = $('#of-erros-linhas').empty();
            $('#of-erros-total').text(erros.length).toggle(erros.length > 0);
            if (!erros.length) {
                $tbody.append(el('tr').append(el('td', 'of-vazio', aviso || 'Nenhuma unidade com erro na consulta.').attr('colspan', 4)));
                return;
            }
            $.each(erros, function (i, l) {
                var $unidade = el('td').append(el('div', 'of-nome', l.unidade || '–'));
                if (l.unidades_qtd > 1) { $unidade.append(el('div', 'of-sub', l.unidades_qtd + ' unidades com este CNPJ (somadas)')); }
                $tbody.append(el('tr', 'of-historico-linha').append($unidade).append(el('td', 'of-cnpj', formatarDocumento(l.documento)))
                    .append(celulaNumero(l.habilitacoes_ativas)).append(el('td', 'text-red', l.erro)));
            });
        }

        function mostrarComparacao(dados) {
            linhasAtuais = dados.linhas || [];
            atualizarBotaoLote();
            mostrarErros(dados.erros || []);
            mostrarResumo(dados.resumo);
            $('#of-consultado').text('Consultado em ' + dados.consultado_em);
            $linhas.empty();
            if (!linhasAtuais.length) {
                $linhas.append(el('tr').append(el('td', 'of-vazio', 'Nenhum pagador ativo na TecnoSpeed e nenhuma unidade com habilitação ativa.').attr('colspan', 6)));
                return;
            }
            $linhas.append(montarLinhas(linhasAtuais));
            aplicarFiltro();
        }

        function consultar() {
            var $botao = $('#of-atualizar').prop('disabled', true);
            alerta($('#of-alerta'));
            linhasAtuais = [];
            atualizarBotaoLote();
            mostrarErros([], 'Consultando a TecnoSpeed...');
            $linhas.empty().append(el('tr').append(el('td', 'of-vazio').attr('colspan', 6)
                .append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Consultando a TecnoSpeed e as habilitações...'))));
            $.ajax({url: urlBase + 'consultar', dataType: 'json', timeout: 200000})
                .done(mostrarComparacao)
                .fail(function (xhr) {
                    $linhas.empty().append(el('tr').append(el('td', 'of-vazio', 'Não foi possível montar a comparação.').attr('colspan', 6)));
                    mostrarErros([], 'Não foi possível montar a comparação.');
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

        /* ---------------- abas ---------------- */

        function abrirAba(aba) {
            $('.of-abas a').removeClass('is-ativa').filter('[data-aba="' + aba + '"]').addClass('is-ativa').show();
            $.each(['atual', 'erros', 'apuracao', 'historico'], function (i, a) { $('#of-aba-' + a).toggle(aba === a); });
            if (aba === 'historico' && !historicoCarregado) { carregarHistorico(true); }
        }
        $('.of-abas a').on('click', function (e) {
            e.preventDefault();
            abrirAba($(this).attr('data-aba'));
        });

        /* ---------------- aba Apuração ---------------- */

        var $apuracao = $('#of-apuracao-linhas');
        var filtroApuracao = '';

        function esperarApuracao(texto) {
            $('#of-apuracao-corpo').hide();
            $('#of-apuracao-alerta').empty().append(el('div', 'box').append(el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' ' + texto))));
            abrirAba('apuracao');
        }

        // dados: apuracao, itens e resumo gravados (de apurar ou de detalhe)
        function mostrarApuracao(dados) {
            var a = dados.apuracao;
            alerta($('#of-apuracao-alerta'));
            if (a.status !== 'C') {
                alerta($('#of-apuracao-alerta'), a.status === 'E' ? 'danger' : 'warning', 'Apuração nº ' + a.id + ' de ' + a.iniciada_em + ': '
                    + (a.status === 'E' ? 'não foi concluída. ' + (a.mensagem || 'Motivo não registrado.') : 'ainda em andamento.'));
                return;
            }
            var r = dados.resumo;
            gruposApuracao = r.grupos;
            if (r.aviso) { alerta($('#of-apuracao-alerta'), 'warning', r.aviso); }
            $('#of-apuracao-titulo').text('Apuração nº ' + a.id + ' · ' + a.iniciada_em + (a.usuario ? ' · ' + a.usuario : ''));
            $('#of-apuracao-excel').attr('href', urlBase + 'exportar_apuracao/' + a.id + '/excel');
            $('#of-apuracao-pdf').attr('href', urlBase + 'exportar_apuracao/' + a.id + '/pdf');
            $('#of-apuracao-totais').text('Pode ativar ' + r.permitidas + ' · ' + r.contas_ativas + ' ativas · ' + r.contas_pendentes + ' pendentes');
            var $cartoes = $('#of-apuracao-cartoes').empty();
            function cartao(codigo, rotulo, quantidade, detalhe, cor) {
                $cartoes.append(el('a', 'of-kpi').attr({href: '#', 'data-resultado': codigo})
                    .append(el('span', '', rotulo)).append(el('strong', quantidade ? cor : 'text-muted', quantidade)).append(el('small', '', detalhe)));
            }
            cartao('', 'Unidades', r.unidades, 'com habilitação de Open Finance', 'text-light-blue');
            cartao('pagadores', 'Pagadores ativos', r.pagadores_ativos, 'na TecnoSpeed', 'text-light-blue');
            $.each(r.grupos, function (codigo, g) { cartao(codigo, g.rotulo, g.quantidade, g.detalhe, coresResultado[codigo]); });
            $apuracao.empty().append(montarLinhas(dados.itens));
            $('#of-apuracao-busca').val('');
            filtroApuracao = '';
            filtrarApuracao();
            $('#of-apuracao-corpo').show();
        }
        function filtrarApuracao() {
            filtrarTabela($apuracao, $('#of-apuracao-busca').val(), filtroApuracao);
            $('#of-apuracao-cartoes .of-kpi').each(function () { $(this).toggleClass('is-selecionado', filtroApuracao !== '' && $(this).attr('data-resultado') === filtroApuracao); });
        }
        $('#of-apuracao-busca').on('input search', filtrarApuracao);
        $('#of-apuracao-cartoes').on('click', '.of-kpi', function (e) {
            e.preventDefault();
            var codigo = $(this).attr('data-resultado');
            filtroApuracao = filtroApuracao === codigo ? '' : codigo;
            filtrarApuracao();
        });

        // Histórico > Ver detalhes: a mesma aba, com o que foi gravado
        $(document).on('click', '.of-ver-apuracao', function () {
            esperarApuracao('Carregando a apuração...');
            $.ajax({url: urlBase + 'detalhe/' + encodeURIComponent($(this).attr('data-id')), dataType: 'json'})
                .done(mostrarApuracao)
                .fail(function (xhr) { alerta($('#of-apuracao-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível abrir a apuração')); });
        });

        // APURADOR: o servidor consulta tudo de novo, grava e devolve o resultado; o botão fica travado até a resposta.
        var apurando = false;
        $('#of-apurar').on('click', function () {
            if (apurando) { return; }
            apurando = true;
            var $botoes = $('#of-apurar, #of-atualizar').prop('disabled', true);
            esperarApuracao('Apurando: consultando a TecnoSpeed e as habilitações. Pode levar alguns minutos; não feche a página.');
            $.ajax({url: urlBase + 'apurar', type: 'POST', dataType: 'json', timeout: 200000})
                .done(function (dados) {
                    mostrarComparacao(dados);
                    mostrarApuracao(dados.resultado);
                })
                .fail(function (xhr) { alerta($('#of-apuracao-alerta'), 'danger', mensagemErro(xhr, 'Não foi possível concluir a apuração')); })
                .always(function () {
                    historicoCarregado = false;
                    apurando = false;
                    $botoes.prop('disabled', false);
                });
        });

        consultar();

        /* ---------------- histórico ---------------- */

        var $historico = $('#of-historico-linhas');
        if (!$historico.length) { return; }
        var historicoCarregado = false;
        var proximo = null;
        var apuracoes = [];

        function linhaHistorico(a) {
            var $tr = el('tr', 'of-historico-linha');
            $tr.append(el('td', 'of-nome', '#' + a.id));
            $tr.append(el('td', '', a.iniciada_em));
            $tr.append(el('td', '', a.usuario || '–'));
            var concluida = a.status === 'C';
            $tr.append(el('td', 'text-center', concluida ? a.unidades : '–'));
            $tr.append(el('td', 'text-center', concluida ? a.habilitacoes_ativas : '–'));
            $tr.append(el('td', 'text-center', concluida ? a.contas_ativas : '–'));
            $tr.append(el('td', 'text-center' + (concluida && a.divergencias ? ' text-red' : ''), concluida ? a.divergencias : '–'));
            var st = statusApuracao[a.status] || {texto: a.status, classe: 'label-default'};
            var $status = el('td').append(el('span', 'label ' + st.classe, st.texto));
            if (a.mensagem) { $status.attr('title', a.mensagem); }
            if (concluida && a.mensagem) { $status.append(el('div', 'of-sub', 'com unidades de fora')); }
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

        /* ---------------- modal: comparação de apurações ---------------- */

        var $modal = $('#of-modal');
        function abrirModal(titulo, subtitulo) {
            $('#of-modal-titulo').text(titulo);
            $('#of-modal-subtitulo').text(subtitulo || '');
            $('#of-modal-corpo').empty().append(el('div', 'of-vazio').append(el('i', 'fa fa-spinner fa-spin')).append(document.createTextNode(' Carregando...')));
            $modal.modal('show');
            return $('#of-modal-corpo');
        }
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
                        .append(el('th', 'text-center', 'Pode ativar')).append(el('th', 'text-center', 'Contas ativas')).append(el('th', '', 'Situação')).append(el('th', '', 'Mudança')))).append($tbody);
                    $.each(dados.linhas, function (i, l) {
                        var $tr = el('tr', 'of-historico-linha').attr('data-tipo', l.tipo);
                        var $nome = el('td');
                        $nome.append(el('div', 'of-nome', l.pagador || l.unidade || '–'));
                        if (l.pagador && l.unidade) { $nome.append(el('div', 'of-sub', l.unidade)); }
                        $tr.append($nome).append(el('td', 'of-cnpj', formatarDocumento(l.documento)));
                        $tr.append(deParaCelula(l, 'habilitacoes_ativas')).append(deParaCelula(l, 'contas_ativas'));
                        var $sit = el('td', 'of-situacao');
                        if (l.situacao_base && l.situacao_base !== l.situacao_atual) { $sit.append(labelSituacao(l.situacao_base)).append(el('span', 'of-sub', ' → ')); }
                        if (l.situacao_atual) { $sit.append(labelSituacao(l.situacao_atual)); }
                        $tr.append($sit);
                        var t = tiposComparacao[l.tipo];
                        $tr.append(el('td').append(el('span', 'label ' + t.classe, t.texto)));
                        $tbody.append($tr);
                    });
                    var $vazio = el('tr').append(el('td', 'of-vazio', 'Nenhuma mudança entre as duas apurações.').attr('colspan', 6));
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
                    $corpo.empty().append($r);
                    // Quem ficou fora por erro numa das apurações aparece como "Passou/Deixou de aparecer"
                    $.each([dados.base, dados.atual], function (i, a) {
                        if (a.mensagem) { $corpo.append(el('div', 'alert alert-warning', 'Apuração #' + a.id + ': ' + a.mensagem)); }
                    });
                    $corpo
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
