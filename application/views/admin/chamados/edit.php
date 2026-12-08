<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$field_error_class = function ($field) {
    return form_error($field) !== '' ? ' has-error' : '';
};
$required_mark = ' <span class="text-red">*</span>';
$anexo_config = get_upload_config();
$anexo_retencao = get_chamado_anexo_retencao();
$anexo_tipos = explode('|', $anexo_config['allowed_types']);
$anexo_max_kb = (int) $anexo_config['max_size'];
$anexos_existentes = isset($anexos_existentes) ? $anexos_existentes : array();
$redirect_param = (string) $this->input->get('redirect', true);
$cancel_url = $redirect_param !== '' && preg_match('~^[a-z0-9_/-]+$~i', $redirect_param)
    ? $redirect_param
    : 'chamados/details/' . (int) $chamado->id;
?>
<style>
    .chamado-create .box { border-top-width: 3px; }
    .chamado-create .box-header .box-title { font-size: 16px; }
    .chamado-create .step-number {
        display: inline-block; width: 24px; height: 24px; line-height: 24px; margin-right: 6px;
        border-radius: 50%; background: #3c8dbc; color: #fff; text-align: center; font-size: 13px; font-weight: 600;
    }
    .chamado-create .box-header .box-subtitle { display: block; margin: 4px 0 0 30px; color: #777; font-size: 12px; }
    .chamado-create .form-group label { font-weight: 600; }
    .chamado-create .help-block { margin-bottom: 0; font-size: 12px; }
    .chamado-create #desc { min-height: 220px; resize: vertical; }
    .chamado-create #titulo { font-size: 15px; }
    .chamado-create .fstElement { width: 100%; }
    .chamado-summary dl { margin-bottom: 0; }
    .chamado-summary dt { color: #777; font-weight: 400; font-size: 12px; }
    .chamado-summary dd { margin-bottom: 8px; font-weight: 600; word-break: break-word; }
    .chamado-summary dd.is-empty { color: #bbb; font-weight: 400; font-style: italic; }
    .chamado-summary .progress { height: 8px; margin-bottom: 6px; }
    .chamado-summary .pending-list { margin: 8px 0 0; padding-left: 18px; font-size: 12px; color: #a94442; }
    .chamado-edit-heading { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 15px; }
    .chamado-edit-heading .chamado-number { font-size: 18px; font-weight: 700; color: #777; }
    .chamado-edit-heading .chamado-edit-title { font-size: 18px; font-weight: 600; }
    .anexo-dropzone {
        display: block; padding: 22px 16px; border: 2px dashed #c9d3dd; border-radius: 6px;
        background: #f9fbfc; color: #667; text-align: center; cursor: pointer; font-weight: 400 !important;
        transition: border-color .15s, background .15s;
    }
    .anexo-dropzone:hover, .anexo-dropzone.is-dragover { border-color: #3c8dbc; background: #eef5fa; }
    .anexo-dropzone .fa { display: block; margin-bottom: 6px; font-size: 26px; color: #3c8dbc; }
    .anexo-dropzone strong { color: #3c8dbc; }
    .anexo-list { margin: 10px 0 0; padding: 0; list-style: none; }
    .anexo-list li {
        display: flex; align-items: center; gap: 8px; padding: 6px 8px; border: 1px solid #eee;
        border-radius: 4px; margin-bottom: 4px;
    }
    .anexo-list li.is-invalid { border-color: #f2c6c6; background: #fdf3f3; }
    .anexo-list .anexo-nome { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .anexo-list .anexo-info { color: #888; font-size: 12px; white-space: nowrap; }
    .anexo-list li.is-invalid .anexo-info { color: #a94442; }
    .anexo-existentes { margin: 0 0 12px; }
    .anexo-existentes-title { font-size: 12px; color: #777; margin-bottom: 6px; }
    @media (min-width: 992px) {
        .chamado-create .sticky-column { position: sticky; top: 60px; }
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content chamado-create">
        <?php if (isset($message)) { echo $message; } ?>

        <div class="chamado-edit-heading">
            <span class="chamado-number">#<?php echo (int) $chamado->id ?></span>
            <span class="chamado-edit-title"><?php echo html_escape($chamado->titulo) ?></span>
            <span class="label label-default"><?php echo html_escape($chamado->status) ?></span>
            <a href="<?php echo base_url('chamados/details/' . (int) $chamado->id) ?>" class="btn btn-default btn-sm"><i class="fa fa-arrow-left"></i> Voltar para o chamado</a>
        </div>

        <?php echo form_open_multipart(current_url(), array('id' => 'form-edit_chamados')); ?>
        <input type="hidden" name="base_url" id="base_url" value="<?php echo base_url() ?>">
        <input type="hidden" name="redirect" id="redirect" value="<?php echo html_escape($redirect_param) ?>">

        <?php if ($is_full_create == true) { ?>
            <div style="display: none;">
                <?php echo form_dropdown($quadro); ?>
            </div>
        <?php } ?>

        <div class="row">
            <div class="col-md-8">

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">1</span>Cliente e produto</h3>
                        <span class="box-subtitle">Para quem é o chamado e em qual parte do sistema está a demanda.</span>
                    </div>
                    <div class="box-body">
                        <div class="form-group<?php echo $field_error_class('unidade'); ?>">
                            <label for="unidade">Cliente (unidade)<?php echo $required_mark; ?></label>
                            <?php echo form_dropdown($unidade); ?>
                        </div>
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group<?php echo $field_error_class('produto'); ?>">
                                    <label for="produto"><?php echo lang('chamados_produto') . $required_mark; ?></label>
                                    <?php echo form_dropdown($produto); ?>
                                    <p class="help-block">Lista os produtos habilitados para o cliente.</p>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group<?php echo $field_error_class('modulo'); ?>">
                                    <label for="modulo"><?php echo lang('chamados_modulo') . $required_mark; ?></label>
                                    <?php echo form_dropdown($modulo); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">2</span>Classificação</h3>
                        <span class="box-subtitle">Define o tipo de atendimento e o esforço esperado.</span>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-sm-4">
                                <div class="form-group<?php echo $field_error_class('categoria'); ?>">
                                    <label for="categoria"><?php echo lang('chamados_categoria') . $required_mark; ?></label>
                                    <?php echo form_dropdown($categoria); ?>
                                </div>
                            </div>
                            <div class="col-sm-5">
                                <div class="form-group<?php echo $field_error_class('tipo_servico'); ?>">
                                    <label for="tipo_servico"><?php echo lang('chamados_tipo_servico') . $required_mark; ?></label>
                                    <?php echo form_dropdown($tipo_servico); ?>
                                </div>
                            </div>
                            <div class="col-sm-3">
                                <div class="form-group<?php echo $field_error_class('nivel'); ?>">
                                    <label for="nivel"><?php echo lang('chamados_nivel') . $required_mark; ?></label>
                                    <?php echo form_dropdown($nivel); ?>
                                    <p class="help-block" id="nivel-estimativa">Sugerido pelo tipo de serviço.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">3</span>Descrição da demanda</h3>
                        <span class="box-subtitle">Quanto mais claro, mais rápido o atendimento.</span>
                    </div>
                    <div class="box-body">
                        <div class="form-group<?php echo $field_error_class('titulo'); ?>">
                            <label for="titulo"><?php echo lang('chamados_titulo') . $required_mark; ?></label>
                            <?php echo form_input(array_merge($titulo, array('autocomplete' => 'off'))); ?>
                        </div>
                        <div class="form-group<?php echo $field_error_class('desc'); ?>">
                            <label for="desc"><?php echo lang('chamados_desc') . $required_mark; ?></label>
                            <?php echo form_textarea(array_merge($desc, array('rows' => 10))); ?>
                            <p class="help-block">Trocar a categoria não apaga a descrição já escrita.</p>
                        </div>
                    </div>
                </div>

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">4</span>Anexos <small class="text-muted">(opcional)</small></h3>
                        <span class="box-subtitle">Os arquivos já enviados continuam no chamado; adicione outros se precisar.</span>
                    </div>
                    <div class="box-body">
                        <?php if ($anexos_existentes) { ?>
                            <div class="anexo-existentes">
                                <div class="anexo-existentes-title"><?php echo count($anexos_existentes) ?> arquivo<?php echo count($anexos_existentes) === 1 ? '' : 's' ?> no chamado</div>
                                <ul class="anexo-list">
                                    <?php foreach ($anexos_existentes as $anexo) {
                                        $info_anexo = chamado_anexo_info($anexo->anexo, $anexo->created);
                                    ?>
                                        <li>
                                            <i class="fa <?php echo !$info_anexo['existe'] ? 'fa-ban text-muted' : ($info_anexo['eh_video'] ? 'fa-file-video-o text-primary' : 'fa-file-o text-muted'); ?>"></i>
                                            <?php if ($info_anexo['existe']) { ?>
                                                <a class="anexo-nome" href="<?php echo base_url('upload/anexo/' . rawurlencode($anexo->anexo)) ?>" target="_blank" title="<?php echo html_escape($anexo->anexo) ?>"><?php echo html_escape($anexo->anexo) ?></a>
                                                <span class="anexo-info"<?php echo $info_anexo['temporario'] ? ' style="color:#b26a00;"' : ''; ?>>
                                                    <?php echo $anexo->created ? date('d/m/Y', strtotime($anexo->created)) : '' ?>
                                                    <?php if ($info_anexo['temporario'] && $info_anexo['expira_em']) { ?>
                                                        · expira em <?php echo date('d/m/Y', $info_anexo['expira_em']); ?>
                                                    <?php } ?>
                                                </span>
                                            <?php } else { ?>
                                                <span class="anexo-nome text-muted" style="text-decoration:line-through;" title="<?php echo html_escape($anexo->anexo) ?>"><?php echo html_escape($anexo->anexo) ?></span>
                                                <span class="anexo-info">removido após <?php echo (int) $info_anexo['retencao_dias']; ?> dias (&gt; <?php echo (int) $info_anexo['retencao_mb']; ?> MB)</span>
                                            <?php } ?>
                                        </li>
                                    <?php } ?>
                                </ul>
                            </div>
                        <?php } ?>
                        <label class="anexo-dropzone" for="anexo" id="anexo-dropzone">
                            <i class="fa fa-cloud-upload"></i>
                            Arraste novos arquivos aqui ou <strong>clique para selecionar</strong>
                            <input type="file" name="anexo[]" id="anexo" multiple class="hidden"
                                   accept="<?php echo html_escape('.' . implode(',.', $anexo_tipos)); ?>">
                        </label>
                        <p class="help-block">
                            Até <?php echo $anexo_max_kb / 1024; ?> MB por arquivo (incluindo vídeos).
                            <span style="color:#b26a00;"><i class="fa fa-clock-o"></i> Arquivos maiores que <?php echo (int) $anexo_retencao['limite_mb']; ?> MB são excluídos automaticamente do servidor após <?php echo (int) $anexo_retencao['dias']; ?> dias.</span><br>
                            Formatos: <?php echo html_escape(implode(', ', $anexo_tipos)); ?>.
                        </p>
                        <ul class="anexo-list" id="anexo-list"></ul>
                    </div>
                </div>

            </div>

            <div class="col-md-4">
                <div class="sticky-column">

                    <?php if ($is_full_create == true) { ?>
                        <div class="box box-success">
                            <div class="box-header with-border">
                                <h3 class="box-title"><i class="fa fa-users"></i> Atribuição</h3>
                            </div>
                            <div class="box-body">
                                <div class="form-group<?php echo $field_error_class('prioridade'); ?>">
                                    <label for="prioridade"><?php echo lang('chamados_prioridade') . $required_mark; ?></label>
                                    <?php echo form_dropdown($prioridade); ?>
                                </div>
                                <?php if (@$dono): ?>
                                    <div class="form-group<?php echo $field_error_class('dono'); ?>">
                                        <label for="dono">Solicitante</label>
                                        <?php echo form_dropdown($dono); ?>
                                        <p class="help-block">Usuário do cliente que pediu o chamado.</p>
                                    </div>
                                <?php endif ?>
                                <div class="form-group<?php echo $field_error_class('responsavel'); ?>">
                                    <label for="responsavel"><?php echo lang('chamados_responsavel') . $required_mark; ?></label>
                                    <?php echo form_dropdown($responsavel); ?>
                                </div>
                                <div class="form-group">
                                    <label for="desenvolvedor">Programador</label>
                                    <?php echo form_dropdown($desenvolvedor); ?>
                                    <p class="help-block">Com programador, o chamado aberto ou em andamento aparece na lista dele no planejamento.</p>
                                </div>
                            </div>
                        </div>
                    <?php } ?>

                    <div class="box box-default">
                        <div class="box-header with-border">
                            <h3 class="box-title"><i class="fa fa-link"></i> Acompanhamento</h3>
                            <div class="box-tools pull-right">
                                <button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-minus"></i></button>
                            </div>
                        </div>
                        <div class="box-body">
                            <div class="form-group">
                                <label for="interessados"><?php echo lang('chamados_interessados'); ?></label>
                                <?php echo form_dropdown($interessados); ?>
                                <p class="help-block">Recebem os e-mails do chamado. Clique para adicionar; use o × da badge para remover.</p>
                            </div>
                            <div class="form-group">
                                <label for="referencia">Chamado relacionado</label>
                                <?php echo form_dropdown($referencia); ?>
                                <p class="help-block">Use quando a demanda continua ou depende de outro chamado aberto.</p>
                            </div>
                            <div class="form-group">
                                <label for="plano_acao"><?php echo lang('plano_acao'); ?></label>
                                <?php echo form_dropdown($plano_acao); ?>
                            </div>
                        </div>
                    </div>

                    <div class="box box-default chamado-summary">
                        <div class="box-header with-border">
                            <h3 class="box-title"><i class="fa fa-list-alt"></i> Resumo</h3>
                        </div>
                        <div class="box-body">
                            <div class="progress"><div class="progress-bar progress-bar-success" id="chamado-progress" style="width: 0%"></div></div>
                            <small class="text-muted" id="chamado-progress-label"></small>
                            <ul class="pending-list" id="chamado-pending"></ul>
                            <hr>
                            <dl>
                                <dt>Cliente</dt><dd data-summary="unidade"></dd>
                                <dt>Produto / módulo</dt><dd data-summary="produto,modulo"></dd>
                                <dt>Categoria / serviço</dt><dd data-summary="categoria,tipo_servico"></dd>
                                <dt>Nível</dt><dd data-summary="nivel"></dd>
                                <dt>Anexos</dt><dd id="summary-anexos"></dd>
                                <?php if ($is_full_create == true) { ?>
                                    <dt>Prioridade</dt><dd data-summary="prioridade"></dd>
                                    <dt>Responsável / programador</dt><dd data-summary="responsavel,desenvolvedor"></dd>
                                <?php } ?>
                            </dl>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary btn-flat btn-block" id="btn-salvar-chamado">
                                <i class="fa fa-check"></i> Salvar alterações
                            </button>
                            <?php echo anchor($cancel_url, lang('actions_cancel'), array('class' => 'btn btn-default btn-flat btn-block')); ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </section>
</div>
<script type="text/javascript">
    window.onload = function() {
        $('.multipleSelect').fastselect();
        $('#interessados').tagSelect({ placeholder: 'Clique ou digite um nome para adicionar' });

        var $form = $('#form-edit_chamados');
        var required = <?php echo json_encode(array_merge(
            array(
                'unidade' => 'Cliente',
                'produto' => 'Produto',
                'modulo' => 'Módulo',
                'categoria' => 'Categoria',
                'tipo_servico' => 'Tipo de serviço',
                'nivel' => 'Nível',
                'titulo' => 'Título',
                'desc' => 'Descrição',
            ),
            $is_full_create == true ? array('prioridade' => 'Prioridade', 'responsavel' => 'Responsável') : array()
        ), JSON_UNESCAPED_UNICODE); ?>;
        var levelHours = {'nível 1': 2, 'nível 2': 4, 'nível 3': 8, 'nível 4': 16};
        var existingAttachments = <?php echo (int) count($anexos_existentes); ?>;

        function selectedText(id) {
            var $field = $('#' + id);
            if (!$field.length || !$field.val()) {
                return '';
            }
            return $.trim($field.find('option:selected').text());
        }

        function updateSummary() {
            $('[data-summary]').each(function() {
                var parts = $.map($(this).data('summary').split(','), function(id) {
                    return selectedText(id) || null;
                });
                $(this).text(parts.length ? parts.join(' / ') : 'Não informado').toggleClass('is-empty', !parts.length);
            });

            var pending = [];
            $.each(required, function(id, label) {
                if (!$.trim($('#' + id).val() || '')) {
                    pending.push(label);
                }
            });
            var total = Object.keys(required).length;
            var done = total - pending.length;
            $('#chamado-progress').css('width', Math.round(done / total * 100) + '%');
            $('#chamado-progress-label').text(pending.length
                ? done + ' de ' + total + ' campos obrigatórios preenchidos'
                : 'Tudo pronto para salvar.');
            $('#chamado-pending').html($.map(pending, function(label) {
                return $('<li>').text(label).prop('outerHTML');
            }).join(''));

            var hours = levelHours[selectedText('nivel').toLowerCase()];
            $('#nivel-estimativa').text(hours ? 'Estimativa: ' + hours + 'h de esforço.' : 'Sugerido pelo tipo de serviço.');
        }

        // Na edição, trocar a categoria não pode substituir a descrição já escrita pelo modelo da categoria.
        var savedDescription = null;
        $('#categoria').on('change', function() {
            savedDescription = $('#desc').val();
        });
        $(document).ajaxSuccess(function(event, xhr, settings) {
            // O ajaxSuccess global roda depois do callback do funcoes.js que troca a descrição.
            if (settings.url.indexOf('chamados/get_servicos') === -1) {
                return;
            }
            if (savedDescription && $.trim(savedDescription) !== '') {
                $('#desc').val(savedDescription);
            }
            savedDescription = null;
        });

        $form.on('change keyup', 'select, input, textarea', updateSummary);
        // Os selects são recarregados via AJAX ao trocar o campo anterior da cascata.
        $(document).ajaxComplete(updateSummary);
        updateSummary();

        var anexoInput = document.getElementById('anexo');
        var anexoTipos = <?php echo json_encode($anexo_tipos); ?>;
        var anexoMaxBytes = <?php echo $anexo_max_kb * 1024; ?>;
        var anexoRetencaoBytes = <?php echo (int) $anexo_retencao['limite_bytes']; ?>;
        var anexoRetencaoDias = <?php echo (int) $anexo_retencao['dias']; ?>;
        var anexoVideoExts = <?php echo json_encode($anexo_retencao['video_exts']); ?>;
        var anexoFiles = [];

        function formatSize(bytes) {
            return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
        }

        function isVideoFile(file) {
            var ext = file.name.indexOf('.') !== -1 ? file.name.split('.').pop().toLowerCase() : '';
            return anexoVideoExts.indexOf(ext) !== -1;
        }

        function anexoProblem(file) {
            var ext = file.name.split('.').pop().toLowerCase();
            if (file.name.indexOf('.') === -1 || anexoTipos.indexOf(ext) === -1) {
                return 'Formato não permitido';
            }
            if (file.size > anexoMaxBytes) {
                return 'Maior que ' + formatSize(anexoMaxBytes);
            }
            return '';
        }

        function syncAnexos() {
            var transfer = new DataTransfer();
            var $list = $('#anexo-list').empty();
            var validCount = 0;
            $.each(anexoFiles, function(index, file) {
                var problem = anexoProblem(file);
                if (!problem) {
                    transfer.items.add(file);
                    validCount++;
                }
                var isTemp = !problem && file.size > anexoRetencaoBytes;
                var infoText = problem || (formatSize(file.size) + (isTemp ? ' · expira em ' + anexoRetencaoDias + ' dias' : ''));
                var iconClass = problem ? 'fa-exclamation-triangle text-red' : (isVideoFile(file) ? 'fa-file-video-o text-primary' : 'fa-file-o text-muted');
                var $info = $('<span class="anexo-info">').text(infoText);
                if (isTemp) {
                    $info.css('color', '#b26a00');
                }
                $('<li>').toggleClass('is-invalid', !!problem)
                    .append($('<i class="fa">').addClass(iconClass))
                    .append($('<span class="anexo-nome">').text(file.name).attr('title', file.name))
                    .append($info)
                    .append($('<button type="button" class="btn btn-box-tool" title="Remover">')
                        .html('<i class="fa fa-times"></i>')
                        .on('click', function() {
                            anexoFiles.splice(index, 1);
                            syncAnexos();
                        }))
                    .appendTo($list);
            });
            // Só os arquivos válidos vão no envio; os inválidos ficam listados para o usuário ver o motivo.
            anexoInput.files = transfer.files;
            var parts = [];
            if (existingAttachments) {
                parts.push(existingAttachments + ' no chamado');
            }
            if (validCount) {
                parts.push(validCount + (validCount === 1 ? ' novo' : ' novos'));
            }
            $('#summary-anexos').text(parts.length ? parts.join(' + ') : 'Nenhum').toggleClass('is-empty', !parts.length);
        }

        function addAnexos(fileList) {
            $.each(fileList, function(i, file) {
                var duplicated = anexoFiles.some(function(current) {
                    return current.name === file.name && current.size === file.size;
                });
                if (!duplicated) {
                    anexoFiles.push(file);
                }
            });
            syncAnexos();
        }

        $(anexoInput).on('change', function() {
            // Cada nova seleção substitui this.files; somamos à lista e syncAnexos regrava o input.
            addAnexos(Array.prototype.slice.call(this.files));
        });
        $('#anexo-dropzone')
            .on('dragenter dragover', function(e) {
                e.preventDefault();
                $(this).addClass('is-dragover');
            })
            .on('dragleave drop', function(e) {
                e.preventDefault();
                $(this).removeClass('is-dragover');
                if (e.type === 'drop' && e.originalEvent.dataTransfer.files.length) {
                    addAnexos(e.originalEvent.dataTransfer.files);
                }
            });
        syncAnexos();

        $form.on('submit', function(e) {
            var pending = $.grep(Object.keys(required), function(id) {
                return !$.trim($('#' + id).val() || '');
            });
            if (pending.length && anexoFiles.length) {
                // Se o servidor recusar o formulário, o navegador descarta os arquivos escolhidos.
                e.preventDefault();
                $('#chamado-pending').closest('.box')[0].scrollIntoView({behavior: 'smooth'});
                $('#chamado-progress-label').html('<span class="text-red">Preencha os campos obrigatórios antes de enviar os anexos.</span>');
                return;
            }
            $('#btn-salvar-chamado').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Salvando...');
        });
    };
</script>
