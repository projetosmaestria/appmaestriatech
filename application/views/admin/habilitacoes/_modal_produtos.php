<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Modal "Produtos do cliente": habilitar, alterar, desabilitar e reabilitar produtos.
// Quem inclui define window.habilAoAlterar() para atualizar a própria tela depois de cada gravação.
?>
<div id="habilModal" class="modal fade" role="dialog" aria-labelledby="habilModalTitulo">
    <div class="modal-dialog modal-lg">
        <div class="modal-content habil-modal">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="habilModalTitulo">Produtos de <span id="habil-cliente-nome"></span></h4>
                <div class="habil-modal-subtitulo" id="habil-cliente-detalhe"></div>
            </div>
            <div class="modal-body">
                <div id="habil-alerta"></div>
                <div id="habil-carregando" class="text-center text-muted habil-carregando"><i class="fa fa-spinner fa-spin"></i> Carregando produtos...</div>
                <div id="habil-conteudo" style="display:none;">
                    <div class="habil-secao">
                        <h5><span class="habil-step">1</span> Produtos do cliente <small class="text-muted" id="habil-contagem"></small></h5>
                        <div id="habil-lista"></div>
                    </div>
                    <div class="habil-secao">
                        <h5><span class="habil-step">2</span> Habilitar produto</h5>
                        <div class="row">
                            <div class="col-sm-7 form-group" style="margin-bottom:8px;">
                                <select id="habil-novo-produto" class="form-control"></select>
                            </div>
                            <div class="col-sm-5">
                                <p class="help-block" id="habil-novo-info"></p>
                            </div>
                        </div>
                        <div id="habil-novo-form"></div>
                    </div>
                    <div class="habil-secao" id="habil-contratacao" style="display:none;">
                        <h5><span class="habil-step">3</span> Token de contratação de produtos</h5>
                        <p class="help-block habil-of-info">Chave da filial para a API de produtos e contratação (<code>contratacao/produtos</code> e <code>contratacao/contratar</code>). O sistema do cliente a envia com o CNPJ desta filial.</p>
                        <div id="habil-contratacao-corpo"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Fechar</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    window.addEventListener('load', function() {
        var urlBase = '<?php echo base_url('habilitacoes') ?>/';
        var clienteAtual = null;
        // Dados do APP, token e implantação (vêm de produtos_cliente)
        var podeToken = false, implantacaoAndamento = 0, implantacaoProduto = 0, implTimer = null;
        var disponiveis = [];
        var situacoes = {
            vigente: {texto: 'Vigente', classe: 'label-success'},
            vencendo: {texto: 'Vencendo', classe: 'label-warning'},
            vencida: {texto: 'Vencida', classe: 'label-danger'},
            desabilitada: {texto: 'Desabilitada', classe: 'label-default'}
        };
        var acessos = [
            {valor: 'L', texto: 'Liberado'},
            {valor: 'C', texto: 'Consulta'},
            {valor: 'B', texto: 'Bloqueado'}
        ];

        function el(tag, classe, texto) {
            var item = $('<' + tag + '>');
            if (classe) { item.addClass(classe); }
            if (texto !== undefined && texto !== null) { item.text(texto); }
            return item;
        }

        function alerta(tipo, mensagem) {
            var caixa = $('#habil-alerta').empty();
            if (!mensagem) { return; }
            el('div', 'alert alert-' + tipo + ' habil-alerta', mensagem).prepend(
                $('<i class="fa ' + (tipo === 'success' ? 'fa-check' : 'fa-exclamation-triangle') + '"></i> ')
            ).appendTo(caixa);
        }

        function textoSituacao(item) {
            if (item.situacao === 'vencendo') {
                return item.dias === 0 ? 'Vence hoje' : 'Vence em ' + item.dias + (item.dias === 1 ? ' dia' : ' dias');
            }
            if (item.situacao === 'vencida') {
                var dias = Math.abs(item.dias);
                return 'Vencida há ' + dias + (dias === 1 ? ' dia' : ' dias');
            }
            return situacoes[item.situacao].texto;
        }

        function resumoModulos(modulos) {
            if (!modulos.length) { return 'Sem módulos'; }
            var liberados = 0, consulta = 0, usuarios = 0;
            $.each(modulos, function(i, modulo) {
                if (modulo.status === 'L') { liberados++; }
                if (modulo.status === 'C') { consulta++; }
                if (modulo.status !== 'B') { usuarios += parseInt(modulo.usuarios, 10) || 0; }
            });
            var texto = liberados + ' de ' + modulos.length + ' módulo' + (modulos.length === 1 ? '' : 's') + ' liberado' + (liberados === 1 ? '' : 's');
            if (consulta) { texto += ', ' + consulta + ' em consulta'; }
            if (usuarios) { texto += ' · ' + usuarios + ' usuário' + (usuarios === 1 ? '' : 's'); }
            return texto;
        }

        // Formulário de habilitação (novo ou existente).
        function montarFormulario(dados) {
            var form = $('<form class="habil-form" autocomplete="off"></form>');
            form.append($('<input type="hidden" name="id_habilitacao">').val(dados.id || ''));
            form.append($('<input type="hidden" name="id_cliente">').val(clienteAtual.id));
            form.append($('<input type="hidden" name="id_produto">').val(dados.id_produto));
            form.append($('<input type="hidden" name="demonstracao">').val(dados.demonstracao ? 'S' : 'N'));

            var linha = el('div', 'row');
            var tipo = el('div', 'col-sm-12 form-group').append(el('label', '', 'Tipo'));
            var grupo = el('div', 'btn-group habil-tipo');
            $.each([{valor: 'N', texto: 'Período contratado', icone: 'fa-calendar'}, {valor: 'S', texto: 'Demonstração (30 dias)', icone: 'fa-flask'}], function(i, opcao) {
                var ativo = (opcao.valor === 'S') === !!dados.demonstracao;
                $('<button type="button" class="btn btn-default btn-sm"></button>')
                    .toggleClass('active', ativo)
                    .attr('data-valor', opcao.valor)
                    .append($('<i class="fa ' + opcao.icone + '"></i>'), document.createTextNode(' ' + opcao.texto))
                    .appendTo(grupo);
            });
            tipo.append($('<div></div>').append(grupo));
            linha.append(tipo);

            var periodo = el('div', 'col-sm-8 form-group habil-periodo');
            periodo.append(el('label', '', 'Período'));
            var datas = el('div', 'habil-datas');
            $.each([['inicio', dados.inicio, 'Início'], ['fim', dados.fim, 'Fim']], function(i, campo) {
                var caixa = el('div', 'input-group date');
                caixa.append($('<input type="text" class="form-control" placeholder="dd/mm/aaaa">').attr('name', campo[0]).attr('aria-label', campo[2]).val(campo[1] || ''));
                caixa.append('<span class="input-group-addon"><i class="fa fa-calendar"></i></span>');
                datas.append(caixa);
                if (i === 0) { datas.append(el('span', 'habil-ate', 'até')); }
            });
            periodo.append(datas);
            periodo.append(el('p', 'help-block habil-periodo-ajuda'));
            linha.append(periodo);

            var contrato = el('div', 'col-sm-4 form-group');
            contrato.append(el('label', '', 'Contrato MaestriaTech'));
            contrato.append($('<input type="text" name="contrato_sax" class="form-control" inputmode="numeric" maxlength="10" placeholder="Nº do contrato">').val(dados.contrato_sax || ''));
            linha.append(contrato);
            form.append(linha);

            if (dados.modulos.length) {
                var cabecalho = el('div', 'habil-modulos-topo');
                cabecalho.append(el('strong', '', 'Módulos'));
                var atalhos = el('span', 'habil-atalhos');
                $.each(acessos, function(i, acesso) {
                    $('<a href="#" class="js-todos"></a>').attr('data-valor', acesso.valor).text(acesso.valor === 'L' ? 'liberar todos' : (acesso.valor === 'C' ? 'todos em consulta' : 'bloquear todos')).appendTo(atalhos);
                });
                cabecalho.append(atalhos);
                form.append(cabecalho);

                var tabela = $('<table class="table table-condensed habil-modulos"><thead><tr><th>Módulo</th><th style="width:110px;">Usuários</th><th style="width:270px;">Acesso</th></tr></thead><tbody></tbody></table>');
                $.each(dados.modulos, function(i, modulo) {
                    var tr = $('<tr></tr>');
                    tr.append(el('td', '', modulo.nome));
                    tr.append($('<td></td>').append(
                        $('<input type="number" min="0" max="99999" class="form-control input-sm">').attr('name', 'modulos[' + modulo.id + '][usuarios]').val(modulo.usuarios || 0)
                    ));
                    var acesso = $('<div class="btn-group btn-group-xs habil-acesso" data-toggle="buttons"></div>');
                    $.each(acessos, function(j, opcao) {
                        var marcado = (modulo.status || 'B') === opcao.valor;
                        $('<label class="btn btn-default"></label>')
                            .addClass('acesso-' + opcao.valor)
                            .toggleClass('active', marcado)
                            .append($('<input type="radio" autocomplete="off">').attr('name', 'modulos[' + modulo.id + '][status]').val(opcao.valor).prop('checked', marcado))
                            .append(document.createTextNode(' ' + opcao.texto))
                            .appendTo(acesso);
                    });
                    tr.append($('<td></td>').append(acesso));
                    tabela.find('tbody').append(tr);
                });
                form.append(tabela);
            } else {
                form.append(el('p', 'text-muted', 'Este produto não tem módulos cadastrados.'));
            }

            var rodape = el('div', 'habil-form-rodape');
            rodape.append(el('span', 'text-red habil-form-erro'));
            rodape.append($('<button type="button" class="btn btn-default btn-sm js-cancelar">Cancelar</button>'));
            rodape.append($('<button type="submit" class="btn btn-primary btn-sm"></button>').append('<i class="fa fa-check"></i> ').append(document.createTextNode(dados.id ? 'Salvar alterações' : 'Habilitar produto')));
            form.append(rodape);

            form.find('.input-group.date').datetimepicker({locale: 'pt-br', format: 'DD/MM/YYYY', showClose: true, useCurrent: false, icons: {close: 'closeText'}});
            atualizarTipo(form, dados);
            return form;
        }

        function atualizarTipo(form, dados) {
            var demo = form.find('input[name="demonstracao"]').val() === 'S';
            form.find('.habil-datas input').prop('disabled', demo);
            var ajuda = form.find('.habil-periodo-ajuda');
            if (demo && dados.id && dados.demonstracao) {
                ajuda.text('Demonstração em andamento; o período não muda ao salvar.');
            } else if (demo) {
                var fim = new Date();
                fim.setDate(fim.getDate() + 30);
                ajuda.text('Começa hoje e termina em ' + ('0' + fim.getDate()).slice(-2) + '/' + ('0' + (fim.getMonth() + 1)).slice(-2) + '/' + fim.getFullYear() + '.');
            } else {
                ajuda.text('Informe o período do contrato.');
            }
        }

        function montarCard(item) {
            var card = el('div', 'habil-card situacao-' + item.situacao);
            var topo = el('div', 'habil-card-topo');
            var titulo = el('div', 'habil-card-titulo');
            titulo.append(el('strong', '', item.produto));
            titulo.append(' ', el('span', 'label ' + situacoes[item.situacao].classe, textoSituacao(item)));
            if (item.demonstracao) { titulo.append(' ', el('span', 'label label-info', 'Demonstração')); }
            topo.append(titulo);

            var meta = [];
            if (item.inicio || item.fim) { meta.push(item.inicio + ' a ' + item.fim); }
            if (item.contrato_sax) { meta.push('Contrato MaestriaTech ' + item.contrato_sax); }
            meta.push(resumoModulos(item.modulos));
            topo.append(el('div', 'habil-card-meta', meta.join(' · ')));

            var botoes = el('div', 'habil-card-botoes');
            botoes.append($('<button type="button" class="btn btn-default btn-xs js-editar"><i class="fa fa-pencil"></i> Editar</button>'));
            if (item.situacao === 'desabilitada') {
                botoes.append($('<button type="button" class="btn btn-default btn-xs js-status" data-status="S"><i class="fa fa-undo"></i> Reabilitar</button>'));
            } else {
                botoes.append($('<button type="button" class="btn btn-default btn-xs js-status" data-status="N"><i class="fa fa-ban"></i> Desabilitar</button>'));
            }
            if (item.open_finance) {
                botoes.append($('<button type="button" class="btn btn-default btn-xs js-of-contas"><i class="fa fa-bank"></i> Contas bancárias</button>'));
                // Atalho para o token da API (fica no mesmo painel, na seção "API do Open Finance")
                botoes.append($('<button type="button" class="btn btn-default btn-xs js-of-contas" data-foco="api"><i class="fa fa-key"></i> Token da API</button>'));
            }
            botoes.append($('<button type="button" class="btn btn-default btn-xs js-app"><i class="fa fa-plug"></i> Dados do APP</button>'));
            if (item.historico.length) {
                botoes.append($('<button type="button" class="btn btn-link btn-xs js-historico"></button>').text('Histórico (' + item.historico.length + ')'));
            }
            topo.append(botoes);
            card.append(topo);

            var editar = el('div', 'habil-card-painel habil-card-editar').hide();
            card.append(editar);
            card.append(el('div', 'habil-card-painel habil-card-app').hide());
            if (item.open_finance) {
                card.append(el('div', 'habil-card-painel habil-card-of').hide());
            }

            var status = el('div', 'habil-card-painel habil-card-status').hide();
            var desabilitar = item.situacao !== 'desabilitada';
            status.append(el('label', '', desabilitar ? 'Por que desabilitar este produto?' : 'Por que reabilitar este produto?'));
            status.append($('<textarea class="form-control" rows="2" maxlength="1000"></textarea>').attr('placeholder', desabilitar ? 'Ex.: contrato encerrado em 30/09.' : 'Ex.: contrato renovado.'));
            var rodape = el('div', 'habil-form-rodape');
            rodape.append(el('span', 'text-red habil-form-erro'));
            rodape.append($('<button type="button" class="btn btn-default btn-sm js-cancelar">Cancelar</button>'));
            rodape.append($('<button type="button" class="btn btn-sm js-confirmar-status"></button>').addClass(desabilitar ? 'btn-danger' : 'btn-success').attr('data-status', desabilitar ? 'N' : 'S').text(desabilitar ? 'Desabilitar' : 'Reabilitar'));
            status.append(rodape);
            card.append(status);

            if (item.historico.length) {
                var historico = el('ul', 'habil-card-painel habil-historico').hide();
                $.each(item.historico, function(i, registro) {
                    var li = el('li');
                    li.append(el('strong', '', registro.acao), ' ', el('span', 'text-muted', (registro.usuario || 'Usuário removido') + ' · ' + registro.data));
                    li.append(el('div', '', registro.observacao));
                    historico.append(li);
                });
                card.append(historico);
            }

            card.data('item', item);
            return card;
        }

        function renderizar(dados) {
            clienteAtual = dados.cliente;
            disponiveis = dados.disponiveis;
            podeToken = !!dados.pode_token;
            implantacaoAndamento = dados.implantacao_andamento || 0;
            implantacaoProduto = dados.implantacao_produto || 0;
            montarContratacao(dados.contratacao || {ok: false});
            $('#habil-cliente-nome').text(dados.cliente.nome);
            $('#habil-cliente-detalhe').text(dados.cliente.razao_social && dados.cliente.razao_social !== dados.cliente.nome ? dados.cliente.razao_social : '');

            var lista = $('#habil-lista').empty();
            var ativos = 0;
            $.each(dados.habilitados, function(i, item) {
                if (item.situacao === 'vigente' || item.situacao === 'vencendo') { ativos++; }
                lista.append(montarCard(item));
            });
            if (!dados.habilitados.length) {
                lista.append(el('p', 'text-muted habil-vazio', 'Nenhum produto habilitado para este cliente ainda.'));
            }
            $('#habil-contagem').text(dados.habilitados.length ? '(' + ativos + ' vigente' + (ativos === 1 ? '' : 's') + ' de ' + dados.habilitados.length + ')' : '');

            var select = $('#habil-novo-produto').empty();
            select.append($('<option value="">Selecione o produto...</option>'));
            $.each(disponiveis, function(i, produto) {
                var ja = $.grep(dados.habilitados, function(item) { return item.id_produto === produto.id && (item.situacao === 'vigente' || item.situacao === 'vencendo'); }).length > 0;
                select.append($('<option></option>').val(produto.id).text(produto.nome + (ja ? ' (já vigente)' : '')));
            });
            $('#habil-novo-info').text('');
            $('#habil-novo-form').empty();
            $('#habil-carregando').hide();
            $('#habil-conteudo').show();
        }

        function carregar(idCliente, mensagem) {
            clearInterval(implTimer);
            if (!mensagem) { alerta(); }
            $('#habil-conteudo').hide();
            $('#habil-carregando').show();
            $.post(urlBase + 'produtos_cliente', {id_cliente: idCliente}, null, 'json')
                .done(function(dados) {
                    renderizar(dados);
                    if (mensagem) { alerta('success', mensagem); }
                })
                .fail(function(xhr) {
                    $('#habil-carregando').hide();
                    alerta('danger', (xhr.responseJSON && xhr.responseJSON.msg) || 'Não foi possível carregar os produtos do cliente.');
                });
        }

        function aposGravar(mensagem) {
            carregar(clienteAtual.id, mensagem);
            if (typeof window.habilAoAlterar === 'function') { window.habilAoAlterar(); }
        }

        window.habilAbrirProdutos = function(idCliente) {
            $('#habil-cliente-nome').text('');
            $('#habil-cliente-detalhe').text('');
            $('#habilModal').modal('show');
            carregar(idCliente);
        };

        var modal = $('#habilModal');

        modal.on('change', '#habil-novo-produto', function() {
            var id = parseInt($(this).val(), 10);
            var produto = $.grep(disponiveis, function(item) { return item.id === id; })[0];
            $('#habil-novo-form').empty();
            $('#habil-novo-info').text('');
            if (!produto) { return; }
            var info = [];
            if (produto.aplicacao) { info.push(produto.aplicacao); }
            if (produto.versao) { info.push('versão ' + produto.versao); }
            $('#habil-novo-info').text(info.join(' · '));
            var modulos = $.map(produto.modulos, function(modulo) { return {id: modulo.id, nome: modulo.nome, usuarios: 0, status: 'L'}; });
            $('#habil-novo-form').append(montarFormulario({id_produto: produto.id, demonstracao: false, inicio: '', fim: '', contrato_sax: '', modulos: modulos}));
        });

        modal.on('click', '.habil-tipo .btn', function() {
            var form = $(this).closest('form');
            $(this).addClass('active').siblings().removeClass('active');
            form.find('input[name="demonstracao"]').val($(this).data('valor'));
            var card = form.closest('.habil-card');
            atualizarTipo(form, card.length ? card.data('item') : {});
        });

        modal.on('click', '.js-todos', function(event) {
            event.preventDefault();
            var valor = $(this).data('valor');
            $(this).closest('form').find('.habil-acesso').each(function() {
                $(this).find('label').removeClass('active').find('input').prop('checked', false);
                $(this).find('input[value="' + valor + '"]').prop('checked', true).parent().addClass('active');
            });
        });

        modal.on('click', '.js-editar', function() {
            var card = $(this).closest('.habil-card');
            var painel = card.find('.habil-card-editar');
            card.find('.habil-card-status, .habil-historico, .habil-card-of, .habil-card-app').hide();
            if (painel.is(':visible')) { painel.hide(); return; }
            painel.empty().append(montarFormulario(card.data('item'))).show();
        });

        modal.on('click', '.js-status', function() {
            var card = $(this).closest('.habil-card');
            card.find('.habil-card-editar, .habil-historico, .habil-card-of, .habil-card-app').hide();
            card.find('.habil-card-status').toggle().find('textarea').focus();
        });

        modal.on('click', '.js-historico', function() {
            var card = $(this).closest('.habil-card');
            card.find('.habil-card-editar, .habil-card-status, .habil-card-of, .habil-card-app').hide();
            card.find('.habil-historico').toggle();
        });

        modal.on('click', '.js-cancelar', function() {
            var painel = $(this).closest('.habil-card-painel');
            if (painel.length) { painel.hide(); return; }
            $('#habil-novo-produto').val('').trigger('change');
        });

        modal.on('submit', '.habil-form', function(event) {
            event.preventDefault();
            var form = $(this);
            var erro = form.find('.habil-form-erro').text('');
            if (form.find('input[name="demonstracao"]').val() !== 'S') {
                var inicio = form.find('input[name="inicio"]').val(), fim = form.find('input[name="fim"]').val();
                if (!/^\d{2}\/\d{2}\/\d{4}$/.test(inicio) || !/^\d{2}\/\d{2}\/\d{4}$/.test(fim)) {
                    erro.text('Informe o início e o fim do período.');
                    return;
                }
                if (fim.split('/').reverse().join('') < inicio.split('/').reverse().join('')) {
                    erro.text('O fim precisa ser igual ou posterior ao início.');
                    return;
                }
            }
            var botao = form.find('button[type="submit"]').prop('disabled', true);
            $.post(urlBase + 'salvar_habilitacao', form.serialize(), null, 'json')
                .done(function(resposta) { aposGravar(resposta.msg); })
                .fail(function(xhr) {
                    erro.text((xhr.responseJSON && xhr.responseJSON.msg) || 'Não foi possível salvar. Tente novamente.');
                    botao.prop('disabled', false);
                });
        });

        modal.on('click', '.js-confirmar-status', function() {
            var botao = $(this);
            var card = botao.closest('.habil-card');
            var justificativa = $.trim(card.find('.habil-card-status textarea').val());
            var erro = card.find('.habil-card-status .habil-form-erro').text('');
            if (!justificativa) {
                erro.text('Informe a justificativa.');
                return;
            }
            botao.prop('disabled', true);
            $.post(urlBase + 'alterar_status', {id_habilitacao: card.data('item').id, status: botao.data('status'), justificativa: justificativa}, null, 'json')
                .done(function(resposta) { aposGravar(resposta.msg); })
                .fail(function(xhr) {
                    erro.text((xhr.responseJSON && xhr.responseJSON.msg) || 'Não foi possível alterar. Tente novamente.');
                    botao.prop('disabled', false);
                });
        });


        /* ---------------- Dados do APP, token da API e implantação (antes no cadastro da filial) ---------------- */

        function msgErro(xhr, padrao) {
            var r = xhr && xhr.responseJSON;
            return (r && (r.mensagem || r.msg)) || padrao;
        }

        function campoApp(col, nome, rotulo, valor, atributos, ativo) {
            var grupo = el('div', col + ' form-group');
            grupo.append(el('label', '', rotulo));
            var input = $('<input type="text" class="form-control input-sm" autocomplete="off">').attr('name', nome).val(valor || '').prop('disabled', !ativo);
            if (atributos) { input.attr(atributos); }
            return grupo.append(input);
        }

        function montarApp(item) {
            var ativa = item.situacao !== 'desabilitada';
            var inst = !!item.instalavel;
            var painel = $('<div></div>');
            var form = $('<form class="habil-app-form" autocomplete="off"></form>');
            form.append(el('div', 'habil-of-subtitulo', 'Dados do APP / API'));
            form.append(el('p', 'text-muted habil-of-info', inst
                ? 'Produto do sistema (marcado em Produtos > Permite instalar o sistema): API única (https://api.maestriatech.com.br), com o prefixo do banco e o IP do servidor do cliente.'
                : 'URL do node e token da API deste produto.'));
            // Campos numa linha só: instalável = token, prefixo e IP; comum = URL do node e token (o token só para admin/dev)
            var campos = [];
            if (!inst) { campos.push(['url_node', 'URL do node', item.url_node, {maxlength: 255, placeholder: 'https://...'}]); }
            if (podeToken) { campos.push(['token_api', 'Token da API', item.token_api, {maxlength: 255, placeholder: 'Clique em Gerar token da API'}]); }
            if (inst) {
                campos.push(['prefixo_banco', 'Prefixo do banco', item.prefixo_banco, {maxlength: 50}]);
                campos.push(['ip_servidor', 'IP do servidor de banco', item.ip_servidor, {maxlength: 45, placeholder: '127.0.0.1'}]);
            }
            var linha = el('div', 'row');
            $.each(campos, function(i, c) { linha.append(campoApp('col-sm-' + (12 / campos.length), c[0], c[1], c[2], c[3], ativa)); });
            form.append(linha);
            var rodape = el('div', 'habil-form-rodape');
            rodape.append(el('span', 'text-red habil-form-erro'));
            var gerencia = podeToken && ativa;
            if (gerencia) {
                rodape.append($('<button type="button" class="btn btn-default btn-sm js-app-token"></button>')
                    .attr('title', inst ? 'Gera no banco do cliente o token da API, ativo e com tudo liberado' : 'Gera um token novo (substitui o anterior na hora)')
                    .append('<i class="fa fa-key"></i> ').append(document.createTextNode(item.token_api ? 'Gerar novo token' : 'Gerar token da API')));
                if (inst && implantacaoAndamento && implantacaoProduto === item.id_produto) {
                    rodape.append($('<button type="button" class="btn btn-default btn-sm js-app-implantar"><i class="fa fa-database"></i> Acompanhar implantação</button>'));
                } else if (inst && !item.prefixo_banco && clienteAtual.pj) {
                    rodape.append($('<button type="button" class="btn btn-success btn-sm js-app-implantar" title="Cria a base do cliente no servidor e grava prefixo, IP e token"><i class="fa fa-database"></i> Implantar base</button>'));
                }
            }
            if (ativa) {
                rodape.append($('<button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-check"></i> Salvar dados do APP</button>'));
            } else {
                rodape.append(el('span', 'text-muted habil-of-info', 'Produto desabilitado: reabilite para alterar os dados do APP.'));
            }
            form.append(rodape);
            painel.append(form);
            if (gerencia && inst) {
                painel.append(montarToken(item).hide());
                painel.append(montarImplantar().hide());
            }
            return painel;
        }

        function montarToken(item) {
            var caixa = el('div', 'habil-app-sub habil-app-token');
            caixa.append(el('div', 'habil-of-subtitulo').append('<i class="fa fa-key"></i> ').append(document.createTextNode('Gerar token da API no banco do cliente')));
            caixa.append($('<p class="text-muted habil-of-info"></p>').html('Grava no banco do cliente (<code>prefixo_principal.parametro_api_sax</code>) um token novo, ativo e com tudo liberado: todas as empresas, marcas, fornecedores, setores e permissões.'));
            var linha = el('div', 'row');
            linha.append(campoApp('col-sm-6', 'tok_prefixo', 'Prefixo do banco *', '', {maxlength: 40, placeholder: 'ex.: cliente'}, true));
            linha.append(campoApp('col-sm-6', 'tok_ip', 'IP do servidor de banco *', '', {maxlength: 45, placeholder: '192.168.0.10'}, true));
            caixa.append(linha);
            caixa.append(el('div', 'alert alert-warning habil-of-alerta habil-tok-substituir', 'Este cliente já tem um token. O novo passa a valer no sistema; o anterior continua no banco do cliente (pode estar em uso por outra integração).').hide());
            var rodape = el('div', 'habil-form-rodape');
            rodape.append(el('span', 'text-red habil-form-erro'));
            rodape.append($('<button type="button" class="btn btn-default btn-sm js-sub-fechar">Cancelar</button>'));
            rodape.append($('<button type="button" class="btn btn-primary btn-sm js-tok-gerar"><i class="fa fa-key"></i> Gerar token</button>'));
            return caixa.append(rodape);
        }

        function montarImplantar() {
            var caixa = el('div', 'habil-app-sub habil-app-implantar');
            caixa.append(el('div', 'habil-of-subtitulo').append('<i class="fa fa-database"></i> ').append(document.createTextNode('Implantar base do sistema')));
            var form = el('div', 'habil-impl-form');
            form.append(el('p', 'text-muted habil-of-info', 'Cria os bancos do cliente no servidor informado, cadastra a empresa (dados da filial) e o supervisor, e grava o prefixo, o IP e o token da API na habilitação. Não pode ser desfeito por aqui.'));
            var l1 = el('div', 'row');
            l1.append(campoApp('col-sm-6', 'impl_prefixo', 'Prefixo do banco *', '', {maxlength: 30, placeholder: 'ex.: clientenovo'}, true));
            l1.append(campoApp('col-sm-6', 'impl_ip', 'IP do servidor de banco *', '', {maxlength: 45, placeholder: '192.168.0.10'}, true));
            form.append(l1);
            var l2 = el('div', 'row');
            l2.append(el('div', 'col-sm-4 form-group').append(el('label', '', 'Regime tributário *')).append('<select name="impl_regime" class="form-control input-sm"><option value=""></option><option value="S">Simples Nacional</option><option value="N">Regime normal (Presumido/Real)</option></select>'));
            l2.append(campoApp('col-sm-4', 'impl_ie', 'Inscrição estadual', '', {maxlength: 20}, true));
            l2.append(campoApp('col-sm-4', 'impl_cnae', 'CNAE', '', {maxlength: 12}, true));
            form.append(l2);
            var l3 = el('div', 'row');
            l3.append(campoApp('col-sm-4', 'impl_ibge', 'Código IBGE do município', '', {maxlength: 7, inputmode: 'numeric'}, true));
            l3.append(campoApp('col-sm-8', 'impl_complemento', 'Complemento do endereço', '', {maxlength: 60}, true));
            form.append(l3);
            form.append($('<h5><strong>Supervisor</strong> <small>(primeiro usuário da empresa)</small></h5>'));
            var l4 = el('div', 'row');
            l4.append(campoApp('col-sm-6', 'impl_sup_nome', 'Nome *', '', {maxlength: 50}, true));
            l4.append(campoApp('col-sm-6', 'impl_sup_email', 'E-mail *', '', {maxlength: 50, type: 'email'}, true));
            form.append(l4);
            var l5 = el('div', 'row');
            l5.append(campoApp('col-sm-6', 'impl_sup_apelido', 'Login (opcional)', '', {maxlength: 20, placeholder: 'em branco: a parte do e-mail antes do @'}, true));
            l5.append(campoApp('col-sm-6', 'impl_sup_senha', 'Senha provisória *', '', {type: 'password', autocomplete: 'new-password', placeholder: '8+ caracteres, letras e números'}, true));
            form.append(l5);
            var rodape = el('div', 'habil-form-rodape');
            rodape.append(el('span', 'text-red habil-form-erro'));
            rodape.append($('<button type="button" class="btn btn-default btn-sm js-sub-fechar">Cancelar</button>'));
            rodape.append($('<button type="button" class="btn btn-success btn-sm js-impl-iniciar"><i class="fa fa-play"></i> Implantar</button>'));
            form.append(rodape);
            caixa.append(form);
            var andamento = el('div', 'habil-impl-andamento').hide();
            andamento.append(el('p').append(el('strong', 'habil-impl-situacao', 'Aguardando...')));
            andamento.append(el('ul', 'list-unstyled habil-impl-etapas'));
            andamento.append(el('div', 'alert alert-warning habil-of-alerta habil-impl-avisos').hide());
            andamento.append(el('div', 'alert alert-danger habil-of-alerta habil-impl-falha').hide());
            caixa.append(andamento);
            return caixa;
        }

        var iconesImpl = {aguardando: 'fa-circle-o text-muted', executando: 'fa-spinner fa-spin text-blue', ok: 'fa-check text-green', aviso: 'fa-exclamation-triangle text-yellow', ignorado: 'fa-minus text-muted', erro: 'fa-times text-red'};
        function acompanharImplantacao(caixa, id) {
            caixa.find('.habil-impl-form').hide();
            caixa.find('.habil-impl-andamento').show();
            var consultar = function() {
                $.getJSON(urlBase + 'implantacao_saxweb_status/' + id).done(function(r) {
                    var etapas = caixa.find('.habil-impl-etapas').empty();
                    $.each(r.etapas || [], function(i, e) {
                        etapas.append($('<li>').append($('<i class="fa fa-fw">').addClass(iconesImpl[e.situacao] || 'fa-circle-o')).append(' ').append(document.createTextNode(e.nome + (e.detalhe ? ' — ' + e.detalhe : ''))));
                    });
                    var rotulo = {aguardando: 'Aguardando...', executando: 'Implantando...', concluido: 'Concluída', erro: 'Falhou'}[r.situacao] || r.situacao;
                    caixa.find('.habil-impl-situacao').text(rotulo + (r.prefixo ? ' (' + r.prefixo + ')' : ''));
                    caixa.find('.habil-impl-avisos').toggle(!!(r.avisos && r.avisos.length)).text((r.avisos || []).join(' | '));
                    if (r.situacao === 'erro') {
                        clearInterval(implTimer);
                        caixa.find('.habil-impl-falha').text(r.erro || 'A implantação falhou.').show();
                    } else if (r.situacao === 'concluido' && r.aplicada) {
                        clearInterval(implTimer);
                        aposGravar('Base implantada. Login do supervisor: ' + (r.login || '') + ' (senha provisória informada; ele troca no primeiro acesso). Prefixo, IP e token da API gravados na habilitação do produto.');
                    }
                });
            };
            clearInterval(implTimer);
            consultar();
            implTimer = setInterval(consultar, 4000);
        }

        modal.on('click', '.js-app', function() {
            var card = $(this).closest('.habil-card');
            var painel = card.find('.habil-card-app');
            card.find('.habil-card-editar, .habil-card-status, .habil-historico, .habil-card-of').hide();
            if (painel.is(':visible')) { painel.hide(); return; }
            painel.empty().append(montarApp(card.data('item'))).show();
        });

        modal.on('submit', '.habil-app-form', function(event) {
            event.preventDefault();
            var form = $(this);
            var item = form.closest('.habil-card').data('item');
            var erro = form.find('.habil-form-erro').text('');
            var botao = form.find('button[type="submit"]').prop('disabled', true);
            var dados = {id_habilitacao: item.id};
            form.find('input[name]').each(function() { dados[this.name] = $(this).val(); });
            $.post(urlBase + 'salvar_dados_app', dados, null, 'json')
                .done(function(r) { aposGravar(r.msg); })
                .fail(function(xhr) {
                    erro.text(msgErro(xhr, 'Não foi possível salvar os dados do APP.'));
                    botao.prop('disabled', false);
                });
        });

        modal.on('click', '.js-sub-fechar', function() {
            $(this).closest('.habil-app-sub').hide();
        });

        function avisarToken(texto) {
            aposGravar('Token da API gerado e gravado.');
            if (window.Swal) {
                Swal.fire({icon: 'success', title: 'Token gerado com sucesso', text: texto, confirmButtonText: 'OK'});
            } else {
                alert(texto);
            }
        }

        modal.on('click', '.js-app-token', function() {
            var botao = $(this);
            var card = botao.closest('.habil-card');
            var item = card.data('item');
            var form = card.find('.habil-app-form');
            if (!item.instalavel) {
                // Produto comum: token aleatório gravado direto na habilitação (substitui o anterior na hora)
                var erro = form.find('.habil-form-erro').text('');
                if ($.trim(form.find('input[name="token_api"]').val()) !== '' && !window.confirm('Já existe um token cadastrado para esta unidade. Gerar um novo token substituirá o anterior imediatamente. Deseja continuar?')) { return; }
                botao.prop('disabled', true);
                $.post(urlBase + 'gerar_token_api', {id_habilitacao: item.id}, null, 'json')
                    .done(function(r) {
                        if (!r || !r.ok) { erro.text((r && r.mensagem) || 'Não foi possível gerar o token.'); botao.prop('disabled', false); return; }
                        avisarToken('O token da API de ' + item.produto + ' foi gerado e gravado nos Dados do APP. O anterior deixou de valer.');
                    })
                    .fail(function(xhr) { erro.text(msgErro(xhr, 'Não foi possível gerar o token.')); botao.prop('disabled', false); });
                return;
            }
            var caixa = card.find('.habil-app-token');
            card.find('.habil-app-implantar').hide();
            caixa.find('input[name="tok_prefixo"]').val($.trim(form.find('input[name="prefixo_banco"]').val()));
            caixa.find('input[name="tok_ip"]').val($.trim(form.find('input[name="ip_servidor"]').val()));
            caixa.find('.habil-tok-substituir').toggle($.trim(form.find('input[name="token_api"]').val()) !== '');
            caixa.find('.habil-form-erro').text('');
            caixa.show();
        });

        modal.on('click', '.js-tok-gerar', function() {
            var botao = $(this);
            var caixa = botao.closest('.habil-app-token');
            var item = caixa.closest('.habil-card').data('item');
            var erro = caixa.find('.habil-form-erro').text('');
            var prefixo = $.trim(caixa.find('input[name="tok_prefixo"]').val());
            var ip = $.trim(caixa.find('input[name="tok_ip"]').val());
            // Prefixo e IP obrigatórios: o token é gravado no banco do cliente
            var faltam = [];
            if (!prefixo) { faltam.push('o prefixo do banco'); }
            if (!ip) { faltam.push('o IP do servidor de banco'); }
            if (faltam.length) { erro.text('Informe ' + faltam.join(' e ') + '.'); return; }
            botao.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Gerando...');
            $.post(urlBase + 'gerar_token_api', {id_habilitacao: item.id, prefixo: prefixo, ip: ip}, null, 'json')
                .done(function(r) {
                    if (!r || !r.ok) { erro.text((r && r.mensagem) || 'Não foi possível gerar o token.'); return; }
                    // O servidor já gravou token, prefixo e IP na habilitação: recarrega os cards
                    avisarToken('O token da API foi gerado no banco do cliente e gravado nos Dados do APP de ' + item.produto + ' (prefixo ' + r.prefixo + ', IP ' + r.ip + ').');
                })
                .fail(function(xhr) { erro.text(msgErro(xhr, 'Não foi possível gerar o token.')); })
                .always(function() { botao.prop('disabled', false).html('<i class="fa fa-key"></i> Gerar token'); });
        });

        modal.on('click', '.js-app-implantar', function() {
            var card = $(this).closest('.habil-card');
            var item = card.data('item');
            var caixa = card.find('.habil-app-implantar');
            card.find('.habil-app-token').hide();
            caixa.find('.habil-form-erro').text('');
            caixa.show();
            if (implantacaoAndamento && implantacaoProduto === item.id_produto) { acompanharImplantacao(caixa, implantacaoAndamento); }
        });

        modal.on('click', '.js-impl-iniciar', function() {
            var botao = $(this);
            var caixa = botao.closest('.habil-app-implantar');
            var item = caixa.closest('.habil-card').data('item');
            var erro = caixa.find('.habil-impl-form .habil-form-erro').text('');
            var valor = function(nome) { return caixa.find('[name="' + nome + '"]').val(); };
            botao.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Enviando...');
            $.post(urlBase + 'implantar_saxweb', {
                id_habilitacao: item.id,
                prefixo: valor('impl_prefixo'), ip: valor('impl_ip'), regime: valor('impl_regime'),
                inscricao_estadual: valor('impl_ie'), cnae: valor('impl_cnae'), codigo_ibge: valor('impl_ibge'), complemento: valor('impl_complemento'),
                supervisor_nome: valor('impl_sup_nome'), supervisor_email: valor('impl_sup_email'), supervisor_apelido: valor('impl_sup_apelido'), supervisor_senha: valor('impl_sup_senha')
            }, null, 'json').done(function(r) {
                caixa.find('[name="impl_sup_senha"]').val('');
                if (r && r.ok) { implantacaoAndamento = r.implantacao_id; implantacaoProduto = item.id_produto; acompanharImplantacao(caixa, r.implantacao_id); } else { erro.text((r && r.mensagem) || 'Não foi possível iniciar.'); }
            }).fail(function(xhr) {
                var r = xhr.responseJSON;
                if (r && r.implantacao_id) { implantacaoAndamento = r.implantacao_id; implantacaoProduto = item.id_produto; }
                erro.text(msgErro(xhr, 'Não foi possível iniciar a implantação.'));
            }).always(function() { botao.prop('disabled', false).html('<i class="fa fa-play"></i> Implantar'); });
        });

        modal.on('hidden.bs.modal', function() { clearInterval(implTimer); });

        /* ---------------- Token de contratação de produtos da filial (admin e desenvolvedor) ---------------- */

        function montarContratacao(c) {
            var secao = $('#habil-contratacao').toggle(!!c.ok);
            var corpo = $('#habil-contratacao-corpo').empty();
            if (!c.ok) { return; }
            var situacao = el('p', 'habil-contratacao-situacao');
            if (c.ativo) {
                situacao.append(el('span', 'label label-success', 'Ativo'), ' começa com ', el('code', '', c.prefixo + '…'), document.createTextNode(', gerado em ' + c.gerado_em + '.'));
            } else {
                situacao.append(el('span', 'label label-default', 'Sem token'), document.createTextNode(' a filial ainda não pode consultar nem contratar produtos pela API.'));
            }
            corpo.append(situacao);
            var novo = el('div', 'input-group input-group-sm habil-contratacao-novo').hide();
            novo.append('<input type="text" class="form-control" readonly autocomplete="off">');
            novo.append($('<span class="input-group-btn"></span>').append($('<button type="button" class="btn btn-default js-ct-copiar" title="Copiar token"><i class="fa fa-copy"></i> Copiar</button>')));
            corpo.append(novo);
            corpo.append(el('p', 'text-green habil-of-info habil-contratacao-aviso', 'Token gerado. Copie agora: por segurança, ele não será mostrado de novo.').hide());
            var botoes = el('div', 'habil-of-l1');
            botoes.append($('<button type="button" class="btn btn-primary btn-xs js-ct-gerar"></button>').attr('data-ativo', c.ativo ? '1' : '0').append('<i class="fa fa-key"></i> ').append(document.createTextNode(c.ativo ? 'Gerar novo token' : 'Gerar token')));
            if (c.ativo) { botoes.append($('<button type="button" class="btn btn-default btn-xs js-ct-revogar"><i class="fa fa-ban"></i> Revogar</button>')); }
            corpo.append(botoes);
            secao.show();
        }

        modal.on('click', '.js-ct-gerar', function() {
            var botao = $(this);
            if (String(botao.data('ativo')) === '1' && !window.confirm('Já existe um token para esta filial. Gerar um novo invalida o anterior na hora. Continuar?')) { return; }
            botao.prop('disabled', true);
            $.post(urlBase + 'gerar_token_contratacao', {id_cliente: clienteAtual.id}, null, 'json')
                .done(function(r) {
                    if (!r || !r.ok || !r.token) { alerta('danger', (r && r.mensagem) || 'Não foi possível gerar o token.'); return; }
                    montarContratacao({ok: true, ativo: true, prefixo: r.token.substr(0, 8), gerado_em: 'agora'});
                    var corpo = $('#habil-contratacao-corpo');
                    corpo.find('.habil-contratacao-novo').show().find('input').val(r.token);
                    corpo.find('.habil-contratacao-aviso').show();
                })
                .fail(function(xhr) { alerta('danger', msgErro(xhr, 'Não foi possível gerar o token.')); })
                .always(function() { botao.prop('disabled', false); });
        });

        modal.on('click', '.js-ct-revogar', function() {
            var botao = $(this);
            if (!window.confirm('Revogar o token de contratação? O sistema do cliente perde o acesso à API na hora.')) { return; }
            botao.prop('disabled', true);
            $.post(urlBase + 'revogar_token_contratacao', {id_cliente: clienteAtual.id}, null, 'json')
                .done(function(r) { if (r && r.ok) { montarContratacao({ok: true, ativo: false}); } })
                .fail(function(xhr) { alerta('danger', msgErro(xhr, 'Não foi possível revogar o token.')); })
                .always(function() { botao.prop('disabled', false); });
        });

        modal.on('click', '.js-ct-copiar', function() {
            var campo = $(this).closest('.input-group').find('input')[0];
            campo.select();
            if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(campo.value); } else { document.execCommand('copy'); }
            $(this).find('i').attr('class', 'fa fa-check');
        });

        /* ---------------- Open Finance: contas bancárias do cliente (chamado 52445) ---------------- */

        function ofErro(xhr, padrao) { return (xhr.responseJSON && xhr.responseJSON.msg) || padrao; }

        function ofCarregar(painel, mensagem, tipo) {
            painel.empty().append(el('div', 'text-muted', 'Carregando contas...').prepend('<i class="fa fa-spinner fa-spin"></i> '));
            $.post(urlBase + 'open_finance_contas', {id_cliente: clienteAtual.id}, null, 'json')
                .done(function(r) { ofMontar(painel, r, mensagem, tipo); ofFocar(painel); })
                .fail(function(xhr) { painel.empty().append(el('div', 'text-red', ofErro(xhr, 'Não foi possível carregar as contas.'))); });
        }

        // Aberto pelo botão "Token da API": leva até a seção da API
        function ofFocar(painel) {
            var api = painel.find('.habil-of-api');
            if (painel.data('foco') === 'api' && api.length) { api[0].scrollIntoView({block: 'nearest'}); }
        }

        function ofMontar(painel, r, mensagem, tipo) {
            painel.empty();
            if (mensagem) { painel.append(el('div', 'alert alert-' + (tipo || 'success') + ' habil-of-alerta', mensagem)); }
            var topo = el('div', 'habil-of-topo');
            topo.append(el('strong', '', 'Contas bancárias no Open Finance'));
            topo.append(el('span', 'text-muted', ' · ' + r.ativas_grupo + ' de ' + r.limite + ' conta(s) em uso' + (r.unidades_grupo > 1 ? ' (matriz e filiais)' : '')
                + (r.saxweb ? ' + contas do MaestriaTech ERP' : '')));
            if (r.saxweb) {
                topo.append($('<a href="#" class="js-of-uso"> conferir com o ERP</a>'));
            }
            painel.append(topo);
            // API do Open Finance (api/open_finance/*): outro sistema usa o CNPJ e o token para cadastrar a conta e buscar o extrato.
            // Sempre visível no SAX - OpenFinance: sem token (ou com falha ao criar), a opção de gerar continua aqui.
            var api = el('div', 'habil-of-api');
            api.append(el('div', 'habil-of-subtitulo', 'API do Open Finance (outros sistemas)'));
            api.append(el('div', 'text-muted habil-of-info', 'POST ' + r.api_url + ' · X-Cnpj: ' + r.api_cnpj));
            var l = el('div', 'habil-of-l1');
            if (r.api_token) {
                l.append(el('code', '', 'X-Token: ' + r.api_token.substr(0, 6) + '…' + r.api_token.substr(-4)));
                l.append($('<a href="#" class="js-of-copiar"></a>').attr('data-link', r.api_token).append('<i class="fa fa-copy"></i> ').append(document.createTextNode('Copiar token')));
                l.append($('<button type="button" class="btn btn-default btn-xs js-of-token"><i class="fa fa-refresh"></i> Gerar novo</button>'));
            } else {
                l.append(el('span', 'text-muted', 'Nenhum token gerado para esta unidade.'));
                l.append($('<button type="button" class="btn btn-primary btn-xs js-of-token" data-primeiro="1"><i class="fa fa-key"></i> Gerar token</button>'));
            }
            api.append(l);
            if (r.api_token_erro) {
                api.append(el('div', 'text-red habil-of-info', r.api_token_erro));
            }
            painel.append(api);
            if (r.limite <= 0) {
                painel.append(el('p', 'text-red', 'Sem quantidade liberada: informe a quantidade de contas no módulo OpenFinance (Editar) com a habilitação vigente.'));
            }
            var lista = el('div', 'habil-of-lista');
            if (!r.contas.length) { lista.append(el('p', 'text-muted', 'Nenhuma conta cadastrada.')); }
            $.each(r.contas, function(i, c) {
                var linha = el('div', 'habil-of-conta' + (c.situacao === 'A' ? '' : ' is-inativa'));
                var l1 = el('div', 'habil-of-l1');
                l1.append(el('strong', 'habil-of-dados', (c.apelido ? c.apelido + ' · ' : '') + 'Banco ' + c.banco + ' · Ag. ' + c.agencia + ' · Conta ' + c.conta));
                var rotulo = c.situacao !== 'A' ? ['label-default', 'Inativa'] : (c.sinc_situacao === 'E' ? ['label-danger', 'Erro na busca'] : (c.liberada ? ['label-success', 'Liberada'] : ['label-warning', 'Banco: ' + c.situacao_banco]));
                l1.append(el('span', 'label ' + rotulo[0], rotulo[1]));
                l1.append($('<button type="button" class="btn btn-xs js-of-situacao"></button>').addClass(c.situacao === 'A' ? 'btn-default' : 'btn-success')
                    .attr({'data-id': c.id, 'data-situacao': c.situacao === 'A' ? 'I' : 'A'}).text(c.situacao === 'A' ? 'Inativar' : 'Reativar'));
                linha.append(l1);
                var info = ['Titular ' + c.titular];
                if (c.sinc_mensagem) { info.push(c.sinc_mensagem + (c.ultima_sinc ? ' (' + c.ultima_sinc + ')' : '')); }
                if (c.saldo) { info.push('Saldo R$ ' + c.saldo); }
                if (c.ultima_transacao) { info.push('Última transação ' + c.ultima_transacao); }
                info.push('Cadastrada em ' + c.criada_em + (c.alterada_por ? ' por ' + c.alterada_por : ''));
                linha.append(el('div', 'text-muted habil-of-info', info.join(' · ')));
                if (c.situacao === 'A' && !c.liberada && c.link_conector) {
                    linha.append($('<a href="#" class="js-of-copiar"></a>').attr('data-link', c.link_conector).append('<i class="fa fa-copy"></i> ').append(document.createTextNode('Copiar link do conector (envie ao titular para o consentimento no banco)')));
                }
                lista.append(linha);
            });
            painel.append(lista);

            if (r.limite > 0) {
                var form = $('<form class="habil-of-form" autocomplete="off"></form>');
                form.append(el('div', 'habil-of-subtitulo', 'Adicionar conta'));
                var linha1 = el('div', 'row');
                linha1.append(el('div', 'col-sm-6 form-group').append(el('label', '', 'Nome da conta para o cliente')).append($('<input type="text" name="apelido" class="form-control input-sm" maxlength="100" placeholder="Ex.: Itaú movimento">')));
                linha1.append(el('div', 'col-sm-6 form-group').append(el('label', '', 'CNPJ/CPF do titular')).append($('<input type="text" name="cnpj_pagador" class="form-control input-sm" maxlength="18" placeholder="Em branco: o do cliente">')));
                form.append(linha1);
                var linha2 = el('div', 'row');
                linha2.append(el('div', 'col-sm-2 form-group').append(el('label', '', 'Banco *')).append($('<input type="text" name="banco" class="form-control input-sm" maxlength="3" placeholder="341">')));
                linha2.append(el('div', 'col-sm-3 form-group').append(el('label', '', 'Agência *')).append($('<input type="text" name="agencia" class="form-control input-sm" maxlength="10">')));
                linha2.append(el('div', 'col-sm-2 form-group').append(el('label', '', 'Dígito')).append($('<input type="text" name="agencia_digito" class="form-control input-sm" maxlength="2">')));
                linha2.append(el('div', 'col-sm-3 form-group').append(el('label', '', 'Conta *')).append($('<input type="text" name="conta" class="form-control input-sm" maxlength="20">')));
                linha2.append(el('div', 'col-sm-2 form-group').append(el('label', '', 'Dígito')).append($('<input type="text" name="conta_digito" class="form-control input-sm" maxlength="2">')));
                form.append(linha2);
                var rodape = el('div', 'habil-form-rodape');
                rodape.append(el('span', 'text-red habil-form-erro'));
                rodape.append($('<button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-plus"></i> Cadastrar na TecnoSpeed</button>'));
                form.append(rodape);
                painel.append(form);
            }
        }

        modal.on('click', '.js-of-contas', function() {
            var card = $(this).closest('.habil-card');
            var painel = card.find('.habil-card-of');
            var foco = $(this).data('foco') || '';
            card.find('.habil-card-editar, .habil-card-status, .habil-historico').hide();
            // O mesmo botão fecha o painel; o outro (contas / token) só leva até a seção dele
            var visivel = painel.is(':visible');
            if (visivel && painel.data('foco') === foco) { painel.hide(); return; }
            painel.data('foco', foco).show();
            if (visivel) { ofFocar(painel); return; }
            ofCarregar(painel);
        });

        modal.on('submit', '.habil-of-form', function(event) {
            event.preventDefault();
            var form = $(this);
            var painel = form.closest('.habil-card-of');
            var erro = form.find('.habil-form-erro').text('Cadastrando na TecnoSpeed...');
            var botao = form.find('button[type="submit"]').prop('disabled', true);
            $.post(urlBase + 'open_finance_incluir', form.serialize() + '&id_cliente=' + encodeURIComponent(clienteAtual.id), null, 'json')
                .done(function(r) {
                    ofCarregar(painel, r.msg + (r.link_conector ? ' Link do conector: ' + r.link_conector : ''));
                })
                .fail(function(xhr) {
                    erro.text(ofErro(xhr, 'Não foi possível cadastrar a conta.'));
                    botao.prop('disabled', false);
                });
        });

        modal.on('click', '.js-of-situacao', function() {
            var botao = $(this);
            var painel = botao.closest('.habil-card-of');
            if (botao.data('situacao') === 'I' && !window.confirm('Inativar esta conta? A vaga fica livre, o extrato deixa de ser buscado e o cliente não vê mais a conta.')) { return; }
            botao.prop('disabled', true);
            $.post(urlBase + 'open_finance_situacao', {id: botao.data('id'), situacao: botao.data('situacao')}, null, 'json')
                .done(function(r) { ofCarregar(painel, r.msg); })
                .fail(function(xhr) { ofCarregar(painel, ofErro(xhr, 'Não foi possível alterar a conta.'), 'danger'); });
        });

        modal.on('click', '.js-of-token', function() {
            var botao = $(this);
            var painel = botao.closest('.habil-card-of');
            var primeiro = String(botao.data('primeiro')) === '1';
            if (!primeiro && !window.confirm('Gerar outro token da API do Open Finance? O atual para de valer na hora e o sistema que usa a API precisa receber o novo.')) { return; }
            botao.prop('disabled', true);
            $.post(urlBase + 'open_finance_token', {id_cliente: clienteAtual.id}, null, 'json')
                .done(function(r) { ofCarregar(painel, primeiro ? 'Token gerado. Passe o CNPJ e o token ao sistema que vai usar a API.' : r.msg); })
                .fail(function(xhr) { ofCarregar(painel, ofErro(xhr, 'Não foi possível gerar o token.'), 'danger'); });
        });

        modal.on('click', '.js-of-uso', function(event) {
            event.preventDefault();
            var link = $(this).text(' conferindo...');
            var painel = link.closest('.habil-card-of');
            $.post(urlBase + 'open_finance_uso', {id_cliente: clienteAtual.id}, null, 'json')
                .done(function(r) {
                    var u = r.uso;
                    ofCarregar(painel, 'Em uso: ' + u.usadas + ' de ' + u.limite + ' conta(s): ' + u.aqui + ' aqui e ' + u.erp + ' no MaestriaTech ERP.'
                        + (u.falha ? ' Não foi possível consultar tudo na TecnoSpeed (' + u.falha + ').' : ''), u.usadas > u.limite || u.falha ? 'warning' : 'info');
                })
                .fail(function(xhr) { ofCarregar(painel, ofErro(xhr, 'Não foi possível conferir o uso.'), 'danger'); });
        });

        modal.on('click', '.js-of-copiar', function(event) {
            event.preventDefault();
            var campo = $('<textarea>').val($(this).data('link')).css({position: 'fixed', left: '-9999px'}).appendTo('body');
            campo[0].select();
            try { document.execCommand('copy'); } catch (e) { /* sem suporte */ }
            campo.remove();
            $(this).find('i').attr('class', 'fa fa-check');
        });

        $(document).on('click', '.js-gerenciar-produtos', function() {
            window.habilAbrirProdutos($(this).data('cliente'));
        });
    });
</script>
<style type="text/css">
    .habil-modal .modal-title { font-weight: 600; }
    .habil-modal-subtitulo { color: #777; font-size: 12px; margin-top: 2px; }
    .habil-carregando { padding: 30px 0; }
    .habil-alerta { margin-bottom: 12px; }
    .habil-secao { padding: 12px 0; border-top: 1px solid #f0f2f4; }
    .habil-secao:first-of-type { border-top: 0; padding-top: 0; }
    .habil-secao h5 { margin: 0 0 10px; font-weight: 600; font-size: 14px; }
    .habil-step { display: inline-block; width: 22px; height: 22px; line-height: 22px; margin-right: 4px; border-radius: 50%; background: #3c8dbc; color: #fff; text-align: center; font-size: 12px; }
    .habil-vazio { margin: 0; }
    .habil-card { border: 1px solid #d2d6de; border-left: 4px solid #00a65a; border-radius: 4px; margin-bottom: 8px; background: #fff; }
    .habil-card.situacao-vencendo { border-left-color: #f39c12; }
    .habil-card.situacao-vencida { border-left-color: #dd4b39; }
    .habil-card.situacao-desabilitada { border-left-color: #b5bbc8; background: #fafafa; }
    .habil-card-topo { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding: 9px 12px; }
    .habil-card-titulo { flex: 1 1 260px; }
    .habil-card-titulo strong { font-size: 14px; }
    .habil-card-meta { flex: 1 1 100%; order: 3; color: #666; font-size: 12px; }
    .habil-card-botoes { display: flex; gap: 4px; }
    .habil-card-painel { border-top: 1px solid #eef0f2; padding: 10px 12px; }
    .habil-historico { list-style: none; margin: 0; font-size: 12px; }
    .habil-historico li { padding: 4px 0; border-bottom: 1px dashed #eee; }
    .habil-historico li:last-child { border-bottom: 0; }
    .habil-form label { font-weight: 600; }
    .habil-datas { display: flex; align-items: center; gap: 6px; }
    .habil-datas .input-group { flex: 1 1 0; }
    .habil-ate { color: #777; }
    .habil-tipo .btn.active { background: #eaf2f8; border-color: #3c8dbc; box-shadow: none; }
    .habil-modulos-topo { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; margin-bottom: 4px; }
    .habil-atalhos a { margin-left: 10px; font-size: 12px; }
    .habil-modulos > tbody > tr > td { vertical-align: middle; border-top: 0; border-bottom: 1px solid #eef0f2; }
    .habil-modulos .input-sm { width: 90px; }
    .habil-acesso .btn.active.acesso-L { background: #00a65a; border-color: #008d4c; color: #fff; }
    .habil-acesso .btn.active.acesso-C { background: #3c8dbc; border-color: #367fa9; color: #fff; }
    .habil-acesso .btn.active.acesso-B { background: #dd4b39; border-color: #d73925; color: #fff; }
    .habil-form-rodape { display: flex; justify-content: flex-end; align-items: center; gap: 6px; margin-top: 8px; }
    .habil-form-erro { margin-right: auto; font-size: 12px; }
    .habil-of-topo { margin-bottom: 8px; }
    .habil-of-conta { padding: 6px 0; border-bottom: 1px dashed #eee; }
    .habil-of-conta.is-inativa .habil-of-dados { color: #999; text-decoration: line-through; }
    .habil-of-l1 { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
    .habil-of-l1 .btn { margin-left: auto; }
    .habil-of-info { font-size: 12px; }
    .habil-of-api { margin-bottom: 8px; padding: 6px 8px; background: #f7f9fb; border: 1px solid #eef0f2; border-radius: 3px; }
    .habil-of-api .habil-of-subtitulo { margin-bottom: 2px; }
    .habil-of-form { margin-top: 10px; padding-top: 8px; border-top: 1px solid #eef0f2; }
    .habil-of-subtitulo { font-weight: 600; margin-bottom: 6px; }
    .habil-of-alerta { margin-bottom: 8px; padding: 8px 12px; word-break: break-all; }
    .habil-app-form .form-group { margin-bottom: 8px; }
    .habil-app-form label, .habil-app-sub label { font-weight: 600; font-size: 12px; }
    .habil-app-sub { margin-top: 10px; padding: 10px 12px; background: #f7f9fb; border: 1px solid #e3e8ee; border-radius: 4px; }
    .habil-app-sub .form-group { margin-bottom: 8px; }
    .habil-impl-etapas { margin-bottom: 8px; font-size: 12px; }
    .habil-contratacao-situacao { margin-bottom: 8px; }
    .habil-contratacao-novo { max-width: 520px; margin-bottom: 6px; }
</style>
