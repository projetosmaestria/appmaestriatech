<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$acoes_por_tela = array();
foreach ($telas as $controlador => $tela) {
    $acoes_por_tela[$controlador] = $tela['acoes'];
}
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content lista-page">
        <?php if (isset($message)) { echo $message; } ?>

        <div class="row">
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Registros</span><strong id="kpi-registros">—</strong><small>no período e filtros atuais</small></div></div>
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Usuários</span><strong id="kpi-usuarios">—</strong><small>que fizeram alterações</small></div></div>
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Telas</span><strong id="kpi-telas">—</strong><small>com alterações registradas</small></div></div>
        </div>

        <div class="box">
            <div class="box-header with-border lista-toolbar">
                <div class="auditoria-periodo">
                    <input type="date" id="aud-inicio" class="form-control" value="<?php echo $inicio_padrao ?>" title="De">
                    <span>até</span>
                    <input type="date" id="aud-fim" class="form-control" value="<?php echo $fim_padrao ?>" title="Até">
                </div>
                <select id="aud-usuario" class="form-control lista-filtro aud-filtro">
                    <option value="">Todos os usuários</option>
                    <?php foreach ($usuarios as $usuario) { ?><option value="<?php echo (int) $usuario->id ?>"><?php echo html_escape(trim($usuario->nome) !== '' ? $usuario->nome : 'Usuário #' . (int) $usuario->id) ?></option><?php } ?>
                </select>
                <select id="aud-controlador" class="form-control lista-filtro aud-filtro">
                    <option value="">Todas as telas</option>
                    <?php foreach ($telas as $controlador => $tela) { ?><option value="<?php echo html_escape($controlador) ?>"><?php echo html_escape($tela['nome']) ?></option><?php } ?>
                </select>
                <select id="aud-metodo" class="form-control lista-filtro aud-filtro" disabled>
                    <option value="">Todas as ações</option>
                </select>
                <select id="aud-acao" class="form-control lista-filtro aud-filtro">
                    <option value="">Inclusão, alteração e exclusão</option>
                    <option value="I">Só inclusões</option>
                    <option value="A">Só alterações</option>
                    <option value="E">Só exclusões</option>
                </select>
                <?php if ($filtro_registro) { ?>
                <span class="label label-primary auditoria-chip" id="aud-chip-registro">
                    Histórico de <?php echo html_escape($filtro_tabela) ?> #<?php echo (int) $filtro_registro ?>
                    <a href="#" id="aud-remover-registro" title="Remover filtro">&times;</a>
                </span>
                <?php } ?>
                <div class="input-group lista-busca">
                    <input type="search" id="aud-q" class="form-control" placeholder="Buscar nos detalhes...">
                    <span class="input-group-addon"><i class="fa fa-search"></i></span>
                </div>
                <button type="button" class="btn btn-link" id="aud-limpar"><i class="fa fa-times"></i> Limpar</button>
            </div>
            <div class="box-body table-responsive no-padding">
                <table id="aud-tabela" class="table lista-tabela" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Quando</th>
                            <th>Usuário</th>
                            <th>Tela / ação</th>
                            <th>Detalhes</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="aud-modal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title">Detalhes do registro</h4>
            </div>
            <div class="modal-body">
                <div class="auditoria-meta" id="aud-modal-meta"></div>
                <p class="auditoria-modal-titulo" id="aud-modal-titulo"></p>
                <table class="table table-bordered auditoria-campos" id="aud-modal-campos" style="display:none;">
                    <thead><tr><th style="width:20%;">Campo</th><th style="width:40%;">De</th><th style="width:40%;">Para</th></tr></thead>
                    <tbody></tbody>
                </table>
                <pre class="auditoria-obs-completa" id="aud-modal-texto"></pre>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    window.addEventListener('load', function() {
        var acoes = <?php echo json_encode($acoes_por_tela) ?>;
        var filtroRegistro = {tabela: <?php echo json_encode($filtro_tabela) ?>, registro_id: <?php echo (int) $filtro_registro ?>};
        var filtroQ = <?php echo json_encode($filtro_q) ?>;
        if (filtroQ) {
            $('#aud-q').val(filtroQ);
        }
        if (filtroRegistro.registro_id || filtroQ) {
            $('#aud-inicio').val(''); // histórico de um registro: desde o início
        }
        var numero = function(valor) { return (parseInt(valor, 10) || 0).toLocaleString('pt-BR'); };

        var tabela = $('#aud-tabela').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: '<?php echo base_url('auditorias/server_side') ?>',
                type: 'post',
                dataType: 'json',
                data: function(d) {
                    d.inicio = $('#aud-inicio').val();
                    d.fim = $('#aud-fim').val();
                    d.usuario = $('#aud-usuario').val();
                    d.controlador = $('#aud-controlador').val();
                    d.metodo = $('#aud-metodo').val();
                    d.acao = $('#aud-acao').val();
                    d.tabela = filtroRegistro.tabela;
                    d.registro_id = filtroRegistro.registro_id;
                    d.q = $('#aud-q').val();
                },
                dataSrc: function(json) {
                    if (json.resumo) {
                        $('#kpi-registros').text(numero(json.resumo.registros));
                        $('#kpi-usuarios').text(numero(json.resumo.usuarios));
                        $('#kpi-telas').text(numero(json.resumo.telas));
                    }
                    return json.data;
                }
            },
            dom: 'rtip',
            pageLength: 25,
            autoWidth: false,
            order: [[0, 'desc']],
            columns: [
                {width: '110px'},
                {orderable: false, width: '200px'},
                {orderable: false, width: '200px'},
                {orderable: false}
            ],
            oLanguage: {
                sProcessing: '<i class="fa fa-spinner fa-spin"></i> Carregando...',
                sZeroRecords: 'Nenhum registro encontrado com os filtros atuais.',
                sInfo: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                sInfoEmpty: 'Nenhum registro',
                sInfoFiltered: '(de _MAX_ no total)',
                oPaginate: {sFirst: 'Primeiro', sPrevious: 'Anterior', sNext: 'Próximo', sLast: 'Último'}
            }
        });

        function recarregar() { tabela.ajax.reload(); }

        $('#aud-controlador').on('change', function() {
            var select = $('#aud-metodo').empty().append('<option value="">Todas as ações</option>');
            var lista = acoes[$(this).val()] || {};
            $.each(lista, function(metodo, rotulo) {
                select.append($('<option></option>').val(metodo).text(rotulo));
            });
            select.prop('disabled', !$(this).val());
        });
        $('.aud-filtro, #aud-inicio, #aud-fim').on('change', recarregar);
        var espera;
        $('#aud-q').on('input', function() {
            clearTimeout(espera);
            espera = setTimeout(recarregar, 350);
        });
        $('#aud-limpar').on('click', function() {
            $('#aud-inicio').val('<?php echo $inicio_padrao ?>');
            $('#aud-fim').val('<?php echo $fim_padrao ?>');
            $('#aud-usuario, #aud-controlador, #aud-acao, #aud-q').val('');
            $('#aud-controlador').trigger('change');
            removerFiltroRegistro();
            recarregar();
        });
        function removerFiltroRegistro() {
            filtroRegistro = {tabela: '', registro_id: 0};
            $('#aud-chip-registro').remove();
        }
        $('#aud-remover-registro').on('click', function(event) {
            event.preventDefault();
            removerFiltroRegistro();
            recarregar();
        });

        // Modal: quem, quando, tela e a tabela campo a campo (tudo por .text(): o conteúdo vem dos registros alterados).
        $('#aud-tabela').on('click', '.js-aud-detalhe', function(event) {
            event.preventDefault();
            var corpo = $('#aud-modal-campos tbody').empty();
            $('#aud-modal-campos').hide();
            $('#aud-modal-meta, #aud-modal-titulo, #aud-modal-texto').text('');
            $('#aud-modal-texto').text('Carregando...').show();
            $('#aud-modal').modal('show');
            $.getJSON('<?php echo base_url('auditorias/detalhe') ?>/' + parseInt($(this).data('id'), 10)).done(function(dados) {
                var meta = [dados.quando, dados.usuario, dados.tela];
                if (dados.acao) { meta.push(dados.acao); }
                if (dados.ip) { meta.push('IP ' + dados.ip); }
                $('#aud-modal-meta').text(meta.join(' · '));
                if (dados.campos && dados.campos.length) {
                    $('#aud-modal-titulo').text(dados.titulo);
                    $.each(dados.campos, function(_, campo) {
                        var vazio = function(valor) { return valor === null || valor === '' ? '(vazio)' : valor; };
                        var linha = $('<tr></tr>');
                        linha.append($('<td></td>').text(campo.rotulo));
                        if (campo.oculto) {
                            linha.append($('<td colspan="2" class="text-muted"></td>').text('Alterado (valor não exibido)'));
                        } else {
                            linha.append($('<td class="auditoria-de"></td>').text(vazio(campo.de)));
                            linha.append($('<td class="auditoria-para"></td>').text(vazio(campo.para)));
                        }
                        corpo.append(linha);
                    });
                    $('#aud-modal-campos').show();
                    $('#aud-modal-texto').hide();
                } else {
                    $('#aud-modal-texto').text(dados.obs).show();
                }
            }).fail(function() {
                $('#aud-modal-texto').text('Não foi possível carregar o registro.').show();
            });
        });
    });
</script>
<?php $this->load->view('admin/_partials/lista_estilos'); ?>
<style type="text/css">
    .auditoria-periodo { display: flex; align-items: center; gap: 6px; }
    .auditoria-periodo .form-control { width: 150px; }
    .auditoria-periodo span { color: #777; }
    .auditoria-obs { font-size: 12px; color: #555; word-break: break-word; }
    .auditoria-obs-completa { white-space: pre-wrap; word-break: break-word; max-height: 60vh; overflow: auto; font-size: 12px; }
    .auditoria-titulo { font-weight: 600; color: #333; margin-bottom: 2px; }
    .auditoria-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 8px; font-size: 12px; }
    .auditoria-chip a { color: #fff; font-weight: bold; }
    .auditoria-meta { color: #777; font-size: 12px; margin-bottom: 8px; }
    .auditoria-modal-titulo { font-weight: 600; }
    .auditoria-campos td { white-space: pre-wrap; word-break: break-word; font-size: 12px; vertical-align: top; }
    .auditoria-campos .auditoria-de { background: #fdf1f0; }
    .auditoria-campos .auditoria-para { background: #eef8ee; }
    #aud-modal-campos { max-height: 60vh; }
</style>
