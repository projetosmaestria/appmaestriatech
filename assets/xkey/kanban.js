var myTimer = 0;
var kanban_arrastando = false;
$(document).ready(function(){

	iniciar_atalhos_kanban();
	iniciar_colunas_kanban();
	iniciar_unidades_kanban();
	iniciar_modal_chamado();
	iniciar_limite_colunas();

	var origem = null;
	// Mudança recusada: o card volta para o lugar de onde saiu.
	function devolver_card($card, de) {
		if(de.$proximo.length)
			$card.insertBefore(de.$proximo);
		else
			$card.appendTo(de.$coluna);
		atualizar_contadores_colunas();
	}

	// O card inteiro é a alça de arraste (o layout novo não tem mais .box-header, usado como handle no footer)
	$(".connectedSortable").sortable({
	    handle: false,
	    // Card escondido pelo limite da coluna não entra no cálculo do arraste
	    items: '> .kanban-task:visible',
	    connectWith: '.connectedSortable',
	    cursor: 'grabbing',
	    start: function(evento, ui) {
	        kanban_arrastando = true;
	        origem = { $coluna: ui.item.parent(), $proximo: ui.item.nextAll('.kanban-task:not(.ui-sortable-placeholder)').first() };
	    },
	    stop: function(ui, event){
	        // O clique do fim do arraste chega logo depois e não pode abrir o chamado
	        setTimeout(function() { kanban_arrastando = false; }, 200);
	        // Solto abaixo dos cards à mostra: a coluna abre até ele aparecer.
	        var $destino = event.item.parent();
	        $destino.data('limite', Math.max($destino.data('limite') || KANBAN_CARDS, Math.ceil((event.item.index() + 1) / KANBAN_CARDS) * KANBAN_CARDS));
	        atualizar_contadores_colunas();

	        $('html, body').css('cursor', 'wait');

	        var $card = event.item;
	        var de = origem;
	        var quadro = $('#quadro_id').val();

	        $.ajax({
	            url: $('#base_url').val() + 'kanban/alterar_status_tarefa',
	            type: 'POST',
	            dataType: 'json',
	            data: {
	                quadro: quadro,
	                coluna: $card.parent().attr('data-coluna'),
	                origem: de.$coluna.attr('data-coluna'),
	                tarefa: $card.attr('data-tarefa'),
	                pos: $card.index(),
	                usuario: $('input[name="usuario[' + quadro + ']"]').val()
	            }
	        }).done(function(r) {
	            if(r.erro) {
	                devolver_card($card, de);
	                avisoSwal(r.data, 'error');
	            }
	        }).fail(function() {
	            devolver_card($card, de);
	            avisoSwal('Não foi possível alterar o status do chamado. Tente de novo.', 'error');
	        }).always(function() {
	            $('html, body').css('cursor', 'auto');
	        });
	    }
	});

});

// Cada coluna começa com 5 cards; "Mostrar +" e "Mostrar -" acrescentam e tiram 5 por vez.
var KANBAN_CARDS = 5;
function limitar_coluna($coluna) {
	var $cards = $coluna.children('.kanban-task');
	var limite = $coluna.data('limite') || KANBAN_CARDS;
	$cards.each(function(i) { $(this).toggle(i < limite); });
	$coluna.addClass('limitada');

	var $botoes = $coluna.siblings('.kanban-mostrar');
	if(!$botoes.length) {
		$botoes = $('<div class="kanban-mostrar">')
			.append('<button type="button" class="btn btn-default btn-xs" data-passo="-1">Mostrar -</button>')
			.append('<button type="button" class="btn btn-default btn-xs" data-passo="1">Mostrar +</button>')
			.insertAfter($coluna);
	}
	$botoes.find('[data-passo="-1"]').toggle(limite > KANBAN_CARDS && $cards.length > KANBAN_CARDS);
	$botoes.find('[data-passo="1"]').toggle($cards.length > limite).attr('title', 'Mostrando ' + Math.min(limite, $cards.length) + ' de ' + $cards.length);
}

function iniciar_limite_colunas() {
	$('.connectedSortable').each(function() { limitar_coluna($(this)); });
	$('.quadros').on('click', '.kanban-mostrar button', function() {
		var $coluna = $(this).parent().siblings('.connectedSortable');
		$coluna.data('limite', ($coluna.data('limite') || KANBAN_CARDS) + Number($(this).data('passo')) * KANBAN_CARDS);
		limitar_coluna($coluna);
	});
}

// Atualiza os cards pelo que está gravado, sem recarregar a página: mantém a rolagem e as colunas abertas em "Mostrar +".
var kanban_sincronizacao = 0;
function sincronizar_colunas() {
	var numero = ++kanban_sincronizacao;
	function recarregar() { window.location.reload(); }

	$.ajax({ url: window.location.href.split('#')[0], type: 'GET', dataType: 'html', cache: false }).done(function(html) {
		if(numero != kanban_sincronizacao)
			return;
		if(kanban_arrastando) {
			setTimeout(sincronizar_colunas, 1000);
			return;
		}
		var $novo = $(new DOMParser().parseFromString(html, 'text/html'));
		var $colunas = $('.connectedSortable');
		// Sessão encerrada ou colunas diferentes: só a página inteira resolve.
		if(!$colunas.length || $novo.find('.connectedSortable').length != $colunas.length)
			return recarregar();

		$colunas.each(function() {
			$(this).empty().append($novo.find('.connectedSortable[data-coluna="' + $(this).attr('data-coluna') + '"]').children('.kanban-task'));
		});
		atualizar_contadores_colunas();
		if(!sincronizar_atrasados($novo.find('#kanban_atrasados')))
			recarregar();
	}).fail(recarregar);
}

// Tira da lista de atrasados quem saiu dela. Devolve false quando entrou alguém novo (os botões da linha são ligados ao abrir a página).
function sincronizar_atrasados($novo) {
	var $painel = $('#kanban_atrasados');
	var linhas = {};
	$novo.find('tbody tr').each(function() { linhas[$(this).find('a').first().attr('href')] = $(this).children(); });
	$painel.find('tbody tr').each(function() {
		var $celulas = linhas[$(this).find('a').first().attr('href')];
		if(!$celulas)
			$(this).remove();
		else
			$(this).children().eq(2).text($celulas.eq(2).text());
	});
	var total = $painel.find('tbody tr').length;
	$painel.find('.box-tools .label').text(total);
	$painel.toggle(total > 0);
	return total == $novo.find('tbody tr').length;
}

function atualizar_contadores_colunas() {
	$('.quadros .card-row').each(function() {
		var total = $(this).find('.connectedSortable > .kanban-task').length;
		$(this).find('.kanban-column-count').text(total);
		$(this).find('.kanban-column-empty').toggle(total == 0);
	});
	$('.connectedSortable').each(function() { limitar_coluna($(this)); });
}

// Colunas à mostra: a escolha é gravada por usuário e vale ao aplicar (ou ao filtrar com a escolha alterada).
function iniciar_colunas_kanban() {
	var $colunas = $('#kanban_colunas');
	if(!$colunas.length)
		return;

	var $form = $colunas.closest('form');
	var $opcoes = $colunas.find('input[type="checkbox"]');
	var salvando = false;

	function marcadas() {
		return $opcoes.filter(':checked').map(function() { return this.value; }).get();
	}

	function atualizar_resumo() {
		$colunas.find('.kc-resumo').text(marcadas().length + ' de ' + $opcoes.length + ' colunas');
	}

	var salvas = marcadas().join(',');

	$colunas.find('.kc-menu').on('click', function(e) { e.stopPropagation(); });
	$opcoes.on('change', atualizar_resumo);

	$colunas.find('.kc-padrao').on('click', function() {
		var padrao = String($colunas.data('padrao')).split(',');
		$opcoes.each(function() { this.checked = $.inArray(this.value, padrao) >= 0; });
		atualizar_resumo();
	});

	$form.on('submit', function(e) {
		var escolha = marcadas();
		if(escolha.join(',') == salvas)
			return;

		e.preventDefault();
		if(salvando)
			return;
		if(!escolha.length) {
			avisoSwal('Escolha pelo menos uma coluna.');
			return;
		}

		salvando = true;
		$.ajax({
			url: $('#base_url').val() + 'kanban/salvar_colunas',
			type: 'POST',
			dataType: 'json',
			data: { quadro: $colunas.data('quadro'), colunas: escolha }
		}).done(function(r) {
			if(r.erro) {
				avisoSwal(r.data, 'error');
				return;
			}
			salvas = escolha.join(',');
			$form[0].submit();
		}).fail(function() {
			avisoSwal('Não foi possível salvar as colunas. Tente de novo.', 'error');
		}).always(function() { salvando = false; });
	});
}

// Filtro de unidades: busca na lista e resumo do que está marcado. Sem nenhuma marcada, mostra todas.
function iniciar_unidades_kanban() {
	var $unidades = $('#kanban_unidades');
	if(!$unidades.length)
		return;

	var $busca = $unidades.find('.kc-busca input');
	var $opcoes = $unidades.find('.kc-opcao');

	function normalizar(texto) {
		texto = String(texto).toLowerCase();
		return texto.normalize ? texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : texto;
	}

	function atualizar_resumo() {
		var $marcadas = $opcoes.has('input:checked');
		$unidades.find('.kc-resumo').text(!$marcadas.length ? 'Todas' : ($marcadas.length == 1 ? $.trim($marcadas.text()) : $marcadas.length + ' unidades'));
	}

	function buscar() {
		var texto = normalizar($.trim($busca.val()));
		var achou = 0;
		$opcoes.each(function() {
			var mostra = normalizar($(this).text()).indexOf(texto) >= 0;
			$(this).toggle(mostra);
			achou += mostra ? 1 : 0;
		});
		$unidades.find('.kc-vazio').toggle(!achou);
	}

	$unidades.find('.kc-menu').on('click', function(e) { e.stopPropagation(); });
	$unidades.on('shown.bs.dropdown', function() { $busca.val(''); buscar(); $busca.focus(); });
	$opcoes.on('change', 'input', atualizar_resumo);
	$busca.on('input', buscar).on('keydown', function(e) {
		if(e.which == 13)
			e.preventDefault();
	});
	$unidades.find('.kc-padrao').on('click', function() {
		$opcoes.find('input').prop('checked', false);
		atualizar_resumo();
	});
}

// "Kanban" nas telas de Métricas e Planejamento volta para o quadro e os filtros que estavam abertos nesta aba.
function iniciar_atalhos_kanban() {
	var $atalhos = $('.kanban-atalhos');
	if(!$atalhos.length)
		return;

	var chave = 'kanban_url_' + $atalhos.data('usuario');
	var $kanban = $atalhos.find('[data-tela="kanban"]');
	try {
		if($atalhos.data('atual') == 'kanban') {
			sessionStorage.setItem(chave, window.location.search);
		} else if(sessionStorage.getItem(chave)) {
			$kanban.attr('href', $kanban.attr('href') + sessionStorage.getItem(chave));
		}
	} catch(e) { /* sem sessionStorage: abre o quadro padrão */ }
}

/*
 * Modal do chamado. Os dados vêm de kanban/q_geral; responder, anexar e mudar o status usam as ações da tela do
 * chamado (chamados/dialogo, anexo e status) com ?retorno_json=1. Textos entram sempre por .text().
 */
function iniciar_modal_chamado() {
	var $modal = $('#detalhesTarefaModal');
	if(!$modal.length)
		return;

	var base = $('#base_url').val();
	var CORES_STATUS = { 'aberto': '#008000', 'fazendo': '#0087ff', 'retorno': '#3c8dbc', 'sugestão de desenvolvimento': '#605ca8', 'implantação': '#00c0ef' };
	var pedido = 0;
	var atual = null;
	var enviando = false;
	var recarregar_quadro = false;
	var salvando_andamento = false;
	var fechar_sem_perguntar = false;

	// O card inteiro abre o chamado; os ícones de detalhes e edição continuam com os links deles.
	$('.kanban').on('click', '.kanban-task', function(e) {
		if(kanban_arrastando)
			return;
		var $link = $(e.target).closest('a');
		if($link.length && !$link.hasClass('detalhesTarefa'))
			return;
		e.preventDefault();
		abrir($(this).attr('data-tarefa'));
	});

	function abrir(id) {
		atual = null;
		recarregar_quadro = false;
		fechar_sem_perguntar = false;
		$('#km_badges, #km_caminho, #km_aberto').empty();
		$('#km_titulo').text('Chamado #' + id);
		$('#km_abrir').attr('href', base + 'chamados/details/' + id);
		$('#km_editar').attr('href', base + 'chamados/edit/' + id + '?redirect=kanban').hide();
		$modal.find('.modal-header').css('border-top-color', '');
		$('#km_conteudo').hide();
		$('#km_carregando').show();
		$modal.find('a[href="#km_aba_conversa"]').tab('show');
		$modal.modal('show');
		carregar(id, true);
	}

	function carregar(id, completo) {
		var numero = ++pedido;
		$.ajax({ url: base + 'kanban/q_geral', type: 'POST', dataType: 'json', data: { id: id } })
			.done(function(r) {
				if(numero != pedido)
					return;
				if(!r || r.erro) {
					falha_ao_abrir(r && r.data);
					return;
				}
				atual = r.data;
				preencher(completo);
			})
			.fail(function() {
				if(numero == pedido)
					falha_ao_abrir();
			});
	}

	function falha_ao_abrir(texto) {
		avisoSwal(texto || 'Não foi possível carregar o chamado. Atualize a página e tente de novo.', 'error');
		if(!atual) {
			fechar_sem_perguntar = true;
			$modal.modal('hide');
		}
	}

	function preencher_etiquetas() {
		var c = atual.chamado;
		var cor = CORES_STATUS[String(c.status || '').toLowerCase()] || '#5f5f5f';

		$modal.find('.modal-header').css('border-top-color', cor);
		$('#km_badges').empty()
			.append($('<span class="km-numero">').text('#' + c.id))
			.append($('<span class="label">').css('background-color', cor).text(c.status))
			.append($('<span class="label">').addClass(String(c.prioridade).toLowerCase() == 'alta' ? 'label-danger' : 'label-default').text('Prioridade ' + c.prioridade))
			.append(c.nivel ? $('<span class="label label-default">').text(c.nivel) : null)
			.append(c.atrasado ? $('<span class="label label-danger">').append('<i class="fa fa-clock-o"></i> Atrasado') : null);
	}

	// completo: abertura do chamado. Depois de uma ação, atualiza os dados sem apagar a resposta nem mexer no cronômetro.
	function preencher(completo) {
		var c = atual.chamado;
		preencher_etiquetas();
		$('#km_titulo').text(c.titulo);
		$('#km_caminho').text(c.caminho.join('  ›  '));
		$('#km_aberto').text(c.unidade + ' · aberto por ' + (c.dono || '—') + ' em ' + c.criado);
		$('#km_editar').toggle(atual.pode.editar);

		preencher_opcoes($('#km_status'), atual.status_opcoes, c.status_id, atual.pode.status, 'Você não tem permissão para alterar o status');
		preencher_opcoes($('#km_prioridade'), atual.prioridade_opcoes, c.prioridade_id, atual.pode.prioridade, 'Só o solicitante, o responsável e o programador do chamado alteram a prioridade');
		preencher_lista($('#km_pessoas'), [['Responsável', c.responsavel], ['Programador', c.desenvolvedor], ['Solicitante', c.dono], ['Unidade', c.unidade]]);
		preencher_lista($('#km_prazos'), [['Previsão', c.previsao || 'Sem previsão', c.atrasado], ['Início', c.inicio], ['Finalização', c.finalizacao], ['Esforço apontado', c.esforco + 'h'], ['Projeto', c.projeto]]);

		$('#km_carregando').hide();
		$('#km_conteudo').show();

		if(completo) {
			$('#chamado_id').val(c.id);
			$('#km_descricao').removeClass('aberta');
			com_links($('#km_descricao').empty(), c.descricao || 'Sem descrição.');
			$('#km_descricao_mais').text('Mostrar tudo');
			preparar_resposta();
			preparar_apontamento();
			medir_descricao();
		}

		// Por último: a divisão em páginas depende da altura do restante do modal.
		preencher_conversa();
		preencher_anexos();
		preencher_historico();
	}

	// Só mede com o modal visível: o "Mostrar tudo" aparece quando o texto passa da altura.
	function medir_descricao() {
		var el = document.getElementById('km_descricao');
		if(!$(el).hasClass('aberta'))
			$('#km_descricao_mais').toggle(el.scrollHeight > el.clientHeight + 4);
	}
	$modal.on('shown.bs.modal', medir_descricao);
	$('#km_descricao_mais').on('click', function() {
		var aberta = $('#km_descricao').toggleClass('aberta').hasClass('aberta');
		$(this).text(aberta ? 'Mostrar menos' : 'Mostrar tudo');
	});

	function preencher_opcoes($select, opcoes, valor, pode, motivo) {
		$select.empty();
		$.each(opcoes, function(i, o) {
			$('<option>').val(o.id).text(o.nome).appendTo($select);
		});
		$select.val(valor).prop('disabled', !pode).attr('title', pode ? '' : motivo);
	}

	function preencher_lista($dl, itens) {
		$dl.empty();
		$.each(itens, function(i, item) {
			$dl.append($('<dt>').text(item[0])).append($('<dd>').toggleClass('text-red', !!item[2]).text(item[1] || '—'));
		});
	}

	// Texto puro com os endereços clicáveis.
	function com_links($destino, texto) {
		$.each(String(texto).split(/(https?:\/\/[^\s<>"]+)/i), function(i, parte) {
			if(i % 2)
				$destino.append($('<a target="_blank" rel="noopener">').attr('href', parte).text(parte));
			else if(parte)
				$destino.append(document.createTextNode(parte));
		});
		return $destino;
	}

	function elemento_arquivo(arquivo) {
		if(arquivo.removido)
			return $('<span class="km-arquivo removido" title="Arquivo removido do servidor depois do prazo">').text(arquivo.nome);
		if(arquivo.tipo == 'imagem') {
			return $('<a class="km-miniatura" target="_blank" rel="noopener">').attr({ href: arquivo.url, title: arquivo.nome })
				.append($('<img loading="lazy">').attr({ src: arquivo.url, alt: arquivo.nome }));
		}
		var $link = $('<a class="km-arquivo" target="_blank" download>').attr({ href: arquivo.url, title: arquivo.nome })
			.append('<i class="fa fa-download"></i> ').append(document.createTextNode(arquivo.nome + (arquivo.expira ? ' (até ' + arquivo.expira + ')' : '')));
		return arquivo.tipo == 'video' ? $('<video controls preload="metadata">').attr('src', arquivo.url).add($link) : $link;
	}

	/* ---- Paginação das abas: a lista não passa do fim da coluna lateral (Prazos e esforço) ---- */

	var ALTURA_MINIMA = 240, ALTURA_COLUNA_UNICA = 480, ALTURA_PAGINADOR = 40;

	function montar_aba(id, itens, vazio) {
		var $aba = $('#' + id).empty();
		if(!itens.length) {
			$aba.append($('<p class="km-vazio">').text(vazio));
			return;
		}
		$('<div class="km-lista">').append(itens).appendTo($aba);
		$('<div class="km-paginador">')
			.append('<button type="button" class="btn btn-default btn-xs" data-passo="-1"><i class="fa fa-chevron-left"></i> Anterior</button>')
			.append('<span></span>')
			.append('<button type="button" class="btn btn-default btn-xs" data-passo="1">Próxima <i class="fa fa-chevron-right"></i></button>')
			.hide().appendTo($aba);
		$aba.data('inicio', 0);
		paginar($aba);
	}

	function altura_disponivel($aba) {
		if($('#km_conteudo').css('flex-direction') == 'column')
			return ALTURA_COLUNA_UNICA;
		var fim = $modal.find('.km-lateral .km-cartao').last()[0].getBoundingClientRect().bottom;
		return Math.max(ALTURA_MINIMA, Math.floor(fim - $aba[0].getBoundingClientRect().top));
	}

	// Divide pela altura real de cada item. Só mede a aba à mostra; as outras são divididas ao abrir.
	function paginar($aba) {
		var $itens = $aba.find('.km-item');
		if(!$itens.length || !$aba.is(':visible'))
			return;

		$itens.show().find('.km-balao').css({ maxHeight: '', overflowY: '' });
		$itens.children('.km-dia').show();
		var medidas = $itens.map(function() {
			var $dia = $(this).children('.km-dia');
			var altura_dia = $dia.length ? $dia.outerHeight(true) : 0;
			return { altura: this.offsetHeight - altura_dia, dia: $dia.text(), altura_dia: altura_dia };
		}).get();

		function dividir(limite) {
			var paginas = [], usado = 0;
			$.each(medidas, function(i, m) {
				var altura = m.altura + (i && medidas[i - 1].dia == m.dia ? 0 : m.altura_dia);
				if(!i || usado + altura > limite) {
					paginas.push(i);
					usado = m.altura + m.altura_dia;
				} else {
					usado += altura;
				}
			});
			return paginas;
		}

		var limite = altura_disponivel($aba);
		var paginas = dividir(limite);
		if(paginas.length > 1) {
			limite -= ALTURA_PAGINADOR;
			paginas = dividir(limite);
		}

		// Mensagem mais alta que a página inteira: rola dentro do próprio balão.
		$.each(medidas, function(i, m) {
			if(m.altura + m.altura_dia > limite)
				$itens.eq(i).find('.km-balao').css({ maxHeight: limite - m.altura_dia - 12, overflowY: 'auto' });
		});

		$aba.data({ paginas: paginas, medidas: medidas });
		// Altura fixa: os botões não mudam de lugar de uma página para a outra.
		$aba.find('.km-lista').css('min-height', paginas.length > 1 ? limite : '');
		mostrar_pagina($aba);
	}

	// A página é a que contém o item 'inicio': ao redividir, a pessoa continua no trecho que estava lendo.
	function mostrar_pagina($aba) {
		var paginas = $aba.data('paginas'), medidas = $aba.data('medidas'), inicio = $aba.data('inicio');
		var atual = 0;
		$.each(paginas, function(p, primeiro) { if(primeiro <= inicio) atual = p; });
		var de = paginas[atual], ate = atual + 1 < paginas.length ? paginas[atual + 1] : medidas.length;

		$aba.find('.km-item').each(function(i) {
			var mostra = i >= de && i < ate;
			$(this).toggle(mostra).children('.km-dia').toggle(i == de || !i || medidas[i - 1].dia != medidas[i].dia);
			if(!mostra)
				$(this).find('video').each(function() { this.pause(); });
		});

		$aba.data('pagina', atual);
		var $paginador = $aba.find('.km-paginador').toggle(paginas.length > 1);
		$paginador.find('span').text('Página ' + (atual + 1) + ' de ' + paginas.length);
		$paginador.find('[data-passo="-1"]').prop('disabled', atual == 0);
		$paginador.find('[data-passo="1"]').prop('disabled', atual == paginas.length - 1);
	}

	$modal.on('click', '.km-paginador button', function() {
		var $aba = $(this).closest('.tab-pane');
		$aba.data('inicio', $aba.data('paginas')[$aba.data('pagina') + Number($(this).data('passo'))]);
		mostrar_pagina($aba);
	});

	function paginar_aba_aberta() {
		paginar($modal.find('.tab-pane.active'));
	}
	$modal.on('shown.bs.tab', paginar_aba_aberta);
	// O espaço muda ao abrir o modal, expandir a descrição, anexar arquivos, aumentar a resposta ou redimensionar a tela.
	if(window.ResizeObserver) {
		var observador = new ResizeObserver(paginar_aba_aberta);
		$modal.find('.km-secao, #km_resposta, .km-lateral').each(function() { observador.observe(this); });
	} else {
		$modal.on('shown.bs.modal', paginar_aba_aberta);
	}

	function preencher_conversa() {
		$('#km_qtd_conversa').text(atual.conversa.length);
		montar_aba('km_aba_conversa', $.map(atual.conversa, function(m) {
			var $avatar = $('<div class="km-avatar">').attr('title', m.autor);
			if(m.foto)
				$avatar.append($('<img alt="">').attr('src', m.foto));
			else
				$avatar.text(m.iniciais);

			var $balao = $('<div class="km-balao">').append($('<div class="km-balao-topo">')
				.append($('<strong>').text(m.autor))
				.append($('<small>').text(m.solicitante ? 'Solicitante' : 'Equipe'))
				.append(m.interno ? '<span class="label label-warning"><i class="fa fa-lock"></i> Interno</span>' : null)
				.append($('<small class="km-hora">').text(m.hora)));
			if(m.texto)
				$balao.append(com_links($('<div class="km-texto">'), m.texto));
			if(m.arquivos.length)
				$balao.append($('<div class="km-arquivos">').append($.map(m.arquivos, function(a) { return elemento_arquivo(a).get(); })));

			return $('<div class="km-item">')
				.append($('<div class="km-dia">').append($('<span>').text(m.dia)))
				.append($('<div class="km-msg">').toggleClass('do-solicitante', m.solicitante).toggleClass('is-internal', m.interno).append($avatar, $balao));
		}), 'Nenhuma resposta ainda.');
	}

	function preencher_anexos() {
		var itens = [];
		$.each(atual.conversa, function(i, m) {
			$.each(m.arquivos, function(j, a) {
				itens.push($('<div class="km-item km-linha">')
					.append($('<div>')
						.append(a.removido ? $('<span class="text-muted">').text(a.nome + ' (removido)') : $('<a target="_blank" rel="noopener">').attr('href', a.url).text(a.nome))
						.append($('<br>')).append($('<small>').text(m.autor + ' · ' + m.dia + ' ' + m.hora + (m.interno ? ' · Interno' : ''))))
					.append(a.removido ? null : $('<a class="btn btn-default btn-xs" download title="Baixar"><i class="fa fa-download"></i></a>').attr('href', a.url)));
			});
		});
		$('#km_qtd_anexos').text(itens.length);
		montar_aba('km_aba_anexos', itens, 'Nenhum anexo.');
	}

	function preencher_historico() {
		$('#km_qtd_historico').text(atual.historico.length);
		montar_aba('km_aba_historico', $.map(atual.historico, function(h) {
			return $('<div class="km-item km-linha">').append($('<div>')
				.append($('<strong>').text(h.status)).append($('<br>'))
				.append($('<small>').text((h.responsavel || '—') + (h.obs ? ' · ' + h.obs : '')))).append($('<small>').text(h.data));
		}), 'Nenhuma mudança de status registrada.');
	}

	/* ---- Resposta com anexos ---- */

	// Mesmos limites da tela do chamado (functions_helper.php): arquivo grande fica só alguns dias no servidor.
	function config_anexos() {
		var $c = $('#anexo_config');
		var max_kb = parseInt($c.data('max-kb'), 10);
		return {
			tipos: String($c.data('tipos')).toLowerCase().split('|'), max_mb: Math.round(max_kb / 1024), max_bytes: max_kb * 1024,
			retencao_bytes: parseInt($c.data('retencao-bytes'), 10), retencao_dias: $c.data('retencao-dias'), video_exts: ['mp4', 'webm', 'mov', 'avi', 'mkv', 'm4v', 'wmv', 'mpeg', 'mpg', '3gp', 'ogv']
		};
	}

	function arquivos_escolhidos() {
		var input = document.getElementById('km_anexo');
		return input ? Array.prototype.slice.call(input.files) : [];
	}

	function resposta_pendente() {
		return $('#km_form').length > 0 && ($.trim($('#km_texto').val()) !== '' || arquivos_escolhidos().length > 0);
	}

	function atualizar_envio() {
		var pode_enviar = arquivos_escolhidos().length > 0 || (atual.pode.dialogo && $.trim($('#km_texto').val()) !== '');
		$('#km_enviar').prop('disabled', enviando || !pode_enviar);
		var interno = $('#km_interno').is(':checked');
		$('#km_form').toggleClass('is-internal', interno);
		$('#km_destino').text(interno ? 'Só a equipe vê' : 'O solicitante vê e recebe por e-mail');
	}

	function preparar_resposta() {
		var pode = atual.pode;
		$('#km_resposta').empty();
		if(!pode.dialogo && !pode.anexo)
			return;

		$('#km_resposta').html($('#km_resposta_modelo').html());
		$('#km_form .km-interno').toggle(pode.interno);
		if(!pode.dialogo)
			$('#km_texto').attr('placeholder', 'Descrição dos arquivos (opcional)');
		if(pode.anexo) {
			iniciarUploaderAnexos({ cfg: config_anexos(), inputId: 'km_anexo', listaSelector: '#km_arquivos', dropSelector: '#km_form', formSelector: '#km_form', obrigatorio: false });
			// A cor de destaque do arraste é da função; ao soltar, volta a valer a do modal (interno, modo escuro).
			$('#km_form').on('dragleave drop', function() { $(this).css({ borderColor: '', background: '' }); atualizar_envio(); });
			$('#km_anexo').on('change', atualizar_envio);
			$('#km_arquivos').on('click', 'button', function() { setTimeout(atualizar_envio, 0); });
			$('#km_texto').on('paste', colar_print);
		} else {
			$('#km_form .km-anexar').hide();
		}
		$('#km_texto').on('input', atualizar_envio);
		$('#km_interno').on('change', atualizar_envio);
		$('#km_form').on('submit', enviar_resposta);
		atualizar_envio();
	}

	// Print colado (Ctrl+V) no texto entra como anexo.
	function colar_print(e) {
		var dados = e.originalEvent.clipboardData;
		if(!dados || typeof DataTransfer === 'undefined' || dados.getData('text/plain'))
			return;
		var transfer = new DataTransfer();
		$.each(dados.files || [], function(i, arquivo) {
			var extensao = (arquivo.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
			transfer.items.add(arquivo.type.indexOf('image/') === 0 ? new File([arquivo], 'print-' + Date.now() + '-' + i + '.' + extensao, { type: arquivo.type }) : arquivo);
		});
		if(!transfer.files.length)
			return;
		e.preventDefault();
		document.getElementById('km_anexo').files = transfer.files;
		$('#km_anexo').trigger('change');
	}

	function enviar_resposta(e) {
		e.preventDefault();
		if(enviando || !resposta_pendente())
			return;
		// Acima do post_max_size o PHP descarta o envio inteiro.
		var limite = parseInt($('#anexo_config').data('post-max'), 10) || 0;
		var total = 0;
		$.each(arquivos_escolhidos(), function(i, arquivo) { total += arquivo.size; });
		if(limite && total > limite) {
			avisoSwal('Os arquivos passam do limite de um envio (' + Math.floor(limite / 1048576) + ' MB). Envie em mais de uma vez.');
			return;
		}

		var id = atual.chamado.id;
		var arquivos = arquivos_escolhidos();
		var texto = $.trim($('#km_texto').val());
		var dados = new FormData();
		if($('#km_interno').is(':checked'))
			dados.append('interno', '1');
		// Com arquivos, o texto vai como descrição do anexo: fica uma mensagem só na conversa e um só e-mail.
		dados.append(arquivos.length ? 'anexo_desc' : 'dialogo', texto);
		$.each(arquivos, function(i, arquivo) { dados.append('anexo[]', arquivo, arquivo.name); });

		enviando = true;
		$('#km_form').find('textarea, input').prop('disabled', true);
		$('#km_enviar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> <span>Enviando...</span>');

		$.ajax({
			url: base + 'chamados/' + (arquivos.length ? 'anexo' : 'dialogo') + '/' + id + '?retorno_json=1',
			type: 'POST', data: dados, dataType: 'json', processData: false, contentType: false,
			xhr: function() {
				var xhr = $.ajaxSettings.xhr();
				if(arquivos.length && xhr.upload) {
					xhr.upload.addEventListener('progress', function(ev) {
						if(ev.lengthComputable)
							$('#km_enviar span').text('Enviando ' + Math.round(ev.loaded / ev.total * 100) + '%');
					});
				}
				return xhr;
			}
		}).always(function() {
			enviando = false;
			$('#km_form').find('textarea, input').prop('disabled', false);
			$('#km_enviar').html('<i class="fa fa-paper-plane"></i> Enviar');
			atualizar_envio();
		}).done(function(r) {
			if(!r || r.erro) {
				avisoSwal((r && r.data) || 'Não foi possível enviar a resposta.', 'error');
				return;
			}
			if(r.parcial)
				avisoSwal(r.data, 'warning');
			else
				avisoSwal(r.data, 'success');
			preparar_resposta();
			$modal.find('a[href="#km_aba_conversa"]').tab('show');
			carregar(id, false);
		}).fail(function() {
			avisoSwal('Não foi possível confirmar o envio. Abra o chamado de novo e confira a conversa antes de reenviar.', 'error');
		});
	}

	/* ---- Status e prioridade ---- */

	// A tela muda e avisa na hora, sem esperar o servidor. Se ele recusar, o erro substitui o aviso e volta o que está gravado.
	function salvar_andamento(url, dados, novo, texto) {
		var chamado = atual.chamado, id = chamado.id;
		var antes = $.extend({}, chamado);
		$.extend(chamado, novo);
		salvando_andamento = true;
		$('#km_status, #km_prioridade').prop('disabled', true);
		preencher_etiquetas();
		recarregar_quadro = true;
		// OK no aviso fecha o chamado e volta para o quadro já atualizado.
		avisoSwal(texto, 'success').then(function(escolha) {
			if((!escolha || escolha.isConfirmed) && atual && atual.chamado === chamado)
				$modal.modal('hide');
		});

		function desfazer(motivo) {
			$.extend(chamado, antes);
			if(atual && atual.chamado === chamado) {
				preencher_etiquetas();
				$('#km_status').val(chamado.status_id);
				$('#km_prioridade').val(chamado.prioridade_id);
			}
			avisoSwal(motivo || 'Não foi possível salvar a alteração.', 'error');
		}

		$.ajax({ url: base + url, type: 'POST', data: dados, dataType: 'text' }).done(function(resposta) {
			var r = null;
			try { r = resposta ? $.parseJSON(resposta) : { erro: false }; } catch(e) { /* resposta fora do formato: trata como erro */ }
			if(!r || r.erro)
				desfazer(r && r.data);
		}).fail(function() {
			desfazer();
		}).always(function() {
			salvando_andamento = false;
			// Relê do servidor: mostra o que ficou gravado, inclusive quando a mudança foi recusada.
			if($modal.hasClass('in') && atual && atual.chamado.id == id)
				carregar(id, false);
			else
				sincronizar_colunas();
		});
	}

	// O card vai na hora para a coluna do status; quando a gravação termina, as colunas são conferidas com o servidor.
	function atualizar_quadro() {
		if(!recarregar_quadro || !atual)
			return;
		recarregar_quadro = false;
		var $card = $('.kanban-task[data-tarefa="' + atual.chamado.id + '"]');
		var $destino = $('.connectedSortable[data-status="' + atual.chamado.status_id + '"]').first();
		if($destino.length && !$card.parent().is($destino)) {
			$card.appendTo($destino);
			atualizar_contadores_colunas();
		}
		if(!salvando_andamento)
			sincronizar_colunas();
	}

	$('#km_status').on('change', function() {
		var novo = this.value;
		var opcao = $.grep(atual.status_opcoes, function(o) { return o.id == novo; })[0];
		salvar_andamento('chamados/status?retorno_json=1', { chamado_id: atual.chamado.id, status: novo }, { status_id: opcao.id, status: opcao.nome }, 'Status alterado.');
	});
	$('#km_prioridade').on('change', function() {
		var nova = this.value;
		var opcao = $.grep(atual.prioridade_opcoes, function(o) { return o.id == nova; })[0];
		salvar_andamento('chamados/alterar_prioridade', { chamado_id: atual.chamado.id, prioridade: nova }, { prioridade_id: opcao.id, prioridade: opcao.nome }, 'Prioridade alterada.');
	});

	/* ---- Apontamento (startApontamento/stopApontamento ficam em funcoes.js) ---- */

	function parar_relogio() {
		if(myTimer) {
			window.clearInterval(myTimer);
			myTimer = 0;
			$modal.find('.duration-clock').countimer('destroy');
		}
		$modal.find('.duration-clock').text('00:00:00');
		$modal.find('.progress-bar').css('width', '0%').attr('aria-valuenow', 0);
		$modal.find('.inicio-apontamento').hide();
	}

	function preparar_apontamento() {
		var a = atual.apontamento;
		var $botao = $('#km_timer_botao').empty();
		var $aviso = $('#km_apontamento_aviso').empty().hide();
		parar_relogio();
		$('#km_apontamento').toggle(atual.pode.apontar);
		$('#apontamento_id').val(a.id || '');
		$('#obs_apontamento').val('').prop('readonly', !a.id);

		if(a.id) {
			$botao.html('<a class="btn btn-app" onclick="stopApontamento()"><i class="fa fa-stop"></i> Parar</a>');
			$modal.find('.inicio-apontamento-span').text(a.inicio);
			$modal.find('.inicio-apontamento').show();
			$modal.find('.duration-clock').countimer({
				initHours: Math.floor(a.segundos / 3600), initMinutes: Math.floor(a.segundos % 3600 / 60), initSeconds: a.segundos % 60
			});
			var segundos = a.segundos % 60;
			myTimer = window.setInterval(function() {
				segundos = (segundos + 1) % 60;
				$modal.find('.progress-bar').css('width', (segundos / 60 * 100) + '%');
			}, 1000);
		} else if(a.outro_chamado) {
			$botao.html('<button type="button" class="btn btn-app" disabled><i class="fa fa-play"></i> Iniciar</button>');
			$aviso.append('Você tem um apontamento aberto no ')
				.append($('<a target="_blank">').attr('href', base + 'chamados/details/' + a.outro_chamado).text('chamado #' + a.outro_chamado))
				.append('. Pare-o antes de iniciar outro.').show();
		} else {
			$botao.html('<a class="btn btn-app" onclick="startApontamento()"><i class="fa fa-play"></i> Iniciar</a>');
		}
	}

	/* ---- Fechar ---- */

	$modal.on('hide.bs.modal', function(e) {
		if(e.target !== this || fechar_sem_perguntar)
			return;
		if(enviando) {
			e.preventDefault();
			return;
		}
		if(resposta_pendente()) {
			e.preventDefault();
			if(!window.Swal) {
				if(window.confirm('A resposta ainda não foi enviada. Fechar e descartar?')) {
					fechar_sem_perguntar = true;
					setTimeout(function() { $modal.modal('hide'); }, 0);
				}
				return;
			}
			$(document).off('focusin.bs.modal');
			Swal.fire({
				icon: 'warning', title: 'Descartar a resposta?', text: 'O texto e os arquivos ainda não foram enviados.', heightAuto: false,
				showCancelButton: true, confirmButtonText: 'Descartar', cancelButtonText: 'Continuar escrevendo', confirmButtonColor: '#dd4b39',
				customClass: { container: 'aviso-swal' }
			}).then(function(escolha) {
				if(escolha.isConfirmed) {
					fechar_sem_perguntar = true;
					$modal.modal('hide');
				}
			});
		}
	});

	$modal.on('hidden.bs.modal', function(e) {
		if(e.target !== this)
			return;
		pedido++;
		parar_relogio();
		$('#km_resposta').empty();
		atualizar_quadro();
	});
}
