<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Formulário compartilhado entre criação ($modo = 'create') e edição ($modo = 'edit') de produto.
$editando = $modo === 'edit';
$erro = function ($campo) {
    return form_error($campo) !== '' ? ' has-error' : '';
};
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content cadastro-form">
        <?php if (isset($message)) { echo $message; } ?>
        <?php echo form_open_multipart(current_url(), array('id' => 'form-produto')); ?>
        <div class="row">
            <div class="col-md-8">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">1</span>Identificação</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-sm-7 form-group<?php echo $erro('nome') ?>">
                                <label for="nome">Nome <span class="text-red">*</span></label>
                                <input type="text" id="nome" name="nome" class="form-control" maxlength="255" value="<?php echo html_escape($valores['nome']) ?>">
                            </div>
                            <div class="col-sm-5 form-group<?php echo $erro('aplicacao') ?>">
                                <label for="aplicacao">Aplicação <span class="text-red">*</span></label>
                                <input type="text" id="aplicacao" name="aplicacao" class="form-control" maxlength="100" list="aplicacoes-usadas" placeholder="Ex.: Delphi, PHP/MySQL, Aplicativo" value="<?php echo html_escape($valores['aplicacao']) ?>">
                                <datalist id="aplicacoes-usadas">
                                    <?php foreach ($aplicacoes as $aplicacao) { ?><option value="<?php echo html_escape($aplicacao) ?>"></option><?php } ?>
                                </datalist>
                                <p class="help-block">Plataforma ou tecnologia do produto.</p>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Status <span class="text-red">*</span></label>
                            <div>
                                <div class="btn-group cadastro-segmentos" data-toggle="buttons">
                                    <label class="btn btn-default <?php echo $valores['status'] === 'S' ? 'active' : '' ?>"><input type="radio" name="status" value="S" autocomplete="off" <?php echo $valores['status'] === 'S' ? 'checked' : '' ?>><i class="fa fa-check text-green"></i> Ativo</label>
                                    <label class="btn btn-default <?php echo $valores['status'] === 'N' ? 'active' : '' ?>"><input type="radio" name="status" value="N" autocomplete="off" <?php echo $valores['status'] === 'N' ? 'checked' : '' ?>><i class="fa fa-ban text-muted"></i> Inativo</label>
                                </div>
                            </div>
                            <p class="help-block">Produto inativo não aparece para novas habilitações nem na abertura de chamados.</p>
                        </div>
                        <div class="form-group">
                            <div class="checkbox">
                                <label>
                                    <input type="checkbox" name="instala_sistema" value="S" <?php echo $valores['instala_sistema'] === 'S' ? 'checked' : '' ?>>
                                    <strong>Permite instalar o sistema</strong> (implantar a base do cliente)
                                </label>
                            </div>
                            <p class="help-block">Só um produto pode ser o do sistema: marcar este tira a marca do atual (e o atual não pode ser desmarcado sem marcar outro). É a habilitação deste produto que o login e o app consultam (prefixo do banco, IP e token da API). Marcado, a edição da filial mostra o botão "Implantar base" nela: cria os bancos do cliente, a empresa e o supervisor pela API.</p>
                        </div>
                    </div>
                </div>
                <?php if (!empty($contratacao_ok)) { ?>
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">2</span>Contratação pelo cliente</h3>
                    </div>
                    <div class="box-body">
                        <div class="form-group">
                            <div class="checkbox">
                                <label>
                                    <input type="checkbox" name="contratavel" value="S" <?php echo $valores['contratavel'] === 'S' ? 'checked' : '' ?>>
                                    <strong>Pode ser contratado pelo cliente</strong> (aparece na API de produtos e pode ser contratado pela API)
                                </label>
                            </div>
                            <p class="help-block">Só produto ativo e que não seja o do sistema. Ao contratar, o produto é habilitado para a filial por 12 meses, com todos os módulos ativos liberados.</p>
                        </div>
                        <div class="row">
                            <?php foreach (array('valor_licenca' => 'Licença', 'valor_manutencao' => 'Manutenção (mensal)', 'valor_implantacao' => 'Implantação') as $campo => $rotulo) { ?>
                                <div class="col-sm-4 form-group<?php echo $erro($campo) ?>">
                                    <label for="<?php echo $campo ?>"><?php echo $rotulo ?> (R$)</label>
                                    <input type="text" id="<?php echo $campo ?>" name="<?php echo $campo ?>" class="form-control text-right js-moeda" inputmode="decimal" maxlength="14" value="<?php echo html_escape($valores[$campo]) ?>">
                                </div>
                            <?php } ?>
                        </div>
                        <p class="help-block">Valores cobrados na contratação. O financeiro cobra pelo contrato SAX; o valor contratado fica registrado na habilitação.</p>
                    </div>
                </div>
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">3</span>E-mail enviado ao contratar</h3>
                    </div>
                    <div class="box-body">
                        <p class="help-block" style="margin-top:0;">Enviado ao contato da filial (e-mail cadastrado na unidade) quando o cliente contrata este produto. Vazio: vai um texto padrão.</p>
                        <div class="form-group<?php echo $erro('email_assunto') ?>">
                            <label for="email_assunto">Assunto</label>
                            <input type="text" id="email_assunto" name="email_assunto" class="form-control" maxlength="200" placeholder="Ex.: Sua contratação do {produto}" value="<?php echo html_escape($valores['email_assunto']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="email_corpo">Corpo do e-mail (HTML)</label>
                            <textarea id="email_corpo" name="email_corpo" class="form-control" rows="10"><?php echo html_escape($valores['email_corpo']) ?></textarea>
                            <p class="help-block">Aceita links e formatação. Marcadores: <code>{cliente}</code> <code>{razao_social}</code> <code>{produto}</code> <code>{aplicacao}</code> <code>{inicio}</code> <code>{fim}</code> <code>{valor_licenca}</code> <code>{valor_manutencao}</code> <code>{valor_implantacao}</code> <code>{contratante}</code></p>
                        </div>
                        <div class="form-group">
                            <label>Anexos <small class="text-muted">(manual do produto etc.; até 10 MB cada e 15 MB no total)</small></label>
                            <?php if ($anexos) { ?>
                                <ul class="list-unstyled" id="lista-anexos">
                                    <?php foreach ($anexos as $anexo) { ?>
                                        <li data-id="<?php echo (int) $anexo->id ?>" style="margin-bottom:4px;">
                                            <i class="fa fa-paperclip"></i>
                                            <a href="<?php echo base_url('produtos/anexo/' . (int) $anexo->id) ?>"><?php echo html_escape($anexo->nome_original) ?></a>
                                            <small class="text-muted">(<?php echo number_format($anexo->tamanho / 1024, 0, ',', '.') ?> KB)</small>
                                            <a href="#" class="text-red js-remover-anexo" title="Remover anexo"><i class="fa fa-times"></i></a>
                                        </li>
                                    <?php } ?>
                                </ul>
                            <?php } ?>
                            <input type="file" name="anexos[]" id="anexos" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.txt,.png,.jpg,.jpeg">
                            <p class="help-block">Os arquivos são gravados ao salvar o produto.</p>
                        </div>
                    </div>
                </div>
                <?php } ?>
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">4</span>Descrição <small class="text-muted">(opcional)</small></h3>
                    </div>
                    <div class="box-body">
                        <textarea id="descricao" name="descricao" class="form-control" rows="5" placeholder="O que o produto faz e para quem."><?php echo html_escape($valores['descricao']) ?></textarea>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="sticky-column">
                    <div class="box box-default cadastro-resumo">
                        <div class="box-header with-border">
                            <h3 class="box-title"><i class="fa fa-list-alt"></i> Resumo</h3>
                        </div>
                        <div class="box-body">
                            <dl>
                                <dt>Produto</dt><dd id="resumo-nome"></dd>
                                <dt>Aplicação</dt><dd id="resumo-aplicacao"></dd>
                                <?php if ($editando && $uso) { ?>
                                    <dt>Versão publicada</dt><dd><?php echo $uso->versao ? html_escape($uso->versao) : '<span class="text-muted">—</span>' ?></dd>
                                    <dt>Módulos ativos</dt><dd><?php echo (int) $uso->modulos ?><?php if ($can_modulos) { ?> · <a href="<?php echo base_url('produtos_modulos?produto=' . (int) $produto->id) ?>">ver módulos</a><?php } ?></dd>
                                    <dt>Clientes com habilitação vigente</dt><dd><?php echo (int) $uso->clientes ?></dd>
                                <?php } ?>
                            </dl>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary btn-block"><i class="fa fa-check"></i> <?php echo $editando ? 'Salvar alterações' : 'Criar produto' ?></button>
                            <?php echo anchor('produtos', lang('actions_cancel'), array('class' => 'btn btn-default btn-block')); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </section>
</div>
<script type="text/javascript">
    window.addEventListener('load', function() {
        function espelhar(campo, destino) {
            $(campo).on('input', function() {
                var valor = $.trim($(this).val());
                $(destino).text(valor || 'Não informado').toggleClass('is-empty', !valor);
            }).trigger('input');
        }
        espelhar('#nome', '#resumo-nome');
        espelhar('#aplicacao', '#resumo-aplicacao');
        if ($.fn.maskMoney) {
            $('.js-moeda').maskMoney({thousands: '.', decimal: ',', allowZero: true});
        }
        if (window.CKEDITOR && $('#email_corpo').length) {
            CKEDITOR.replace('email_corpo', {allowedContent: true, height: 280});
        }
        $('#lista-anexos').on('click', '.js-remover-anexo', function(event) {
            event.preventDefault();
            var item = $(this).closest('li');
            if (!window.confirm('Remover este anexo do e-mail?')) { return; }
            $.post('<?php echo base_url('produtos/remover_anexo') ?>', {id: item.data('id')}).done(function(res) {
                if (res && res.ok) { item.remove(); } else { avisoSwal((res && res.mensagem) || 'Não foi possível remover o anexo.', 'error'); }
            }).fail(function() { avisoSwal('Não foi possível remover o anexo.', 'error'); });
        });
    });
</script>
<?php $this->load->view('admin/_partials/cadastro_estilos'); ?>
