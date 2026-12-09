<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Formulário compartilhado entre criação ($modo = 'create') e edição ($modo = 'edit') de filial (unidade).
$editando = $modo === 'edit';
$pj = $valores['tipo'] === 'J';
$erro = function ($campo) {
    return form_error($campo) !== '' ? ' has-error' : '';
};
$campo = function ($nome, $rotulo, $obrigatorio, $atributos = '') use ($valores, $erro) {
    return '<label for="' . $nome . '">' . $rotulo . ($obrigatorio ? ' <span class="text-red">*</span>' : '') . '</label>'
        . '<input type="text" id="' . $nome . '" name="' . $nome . '" class="form-control" value="' . html_escape($valores[$nome]) . '" ' . $atributos . '>';
};
?>
<div class="content-wrapper">
    <section class="content-header">
        <?php echo $pagetitle; ?>
        <?php echo $breadcrumb; ?>
    </section>

    <section class="content cadastro-form">
        <?php if (isset($message)) { echo $message; } ?>
        <?php if ($editando) { ?>
            <div class="cadastro-heading">
                <span class="cadastro-heading-id">#<?php echo (int) $unidade->id ?></span>
                <span class="cadastro-heading-nome"><?php echo html_escape($unidade->unidade) ?></span>
                <?php echo $unidade->actived === 's' ? '<span class="label label-success">Ativa</span>' : '<span class="label label-default">Inativa</span>' ?>
            </div>
        <?php } ?>
        <?php echo form_open(current_url(), array('id' => 'form-unidade')); ?>
        <div class="row">
            <div class="col-md-8">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">1</span>Identificação</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-sm-6 form-group">
                                <label>Tipo <span class="text-red">*</span></label>
                                <div>
                                    <div class="btn-group cadastro-segmentos" data-toggle="buttons">
                                        <label class="btn btn-default <?php echo $pj ? 'active' : '' ?>"><input type="radio" name="tipo" value="J" autocomplete="off" <?php echo $pj ? 'checked' : '' ?>><i class="fa fa-building"></i> Pessoa jurídica</label>
                                        <label class="btn btn-default <?php echo !$pj ? 'active' : '' ?>"><input type="radio" name="tipo" value="F" autocomplete="off" <?php echo !$pj ? 'checked' : '' ?>><i class="fa fa-user"></i> Pessoa física</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6 form-group">
                                <label>Status <span class="text-red">*</span></label>
                                <div>
                                    <div class="btn-group cadastro-segmentos" data-toggle="buttons">
                                        <label class="btn btn-default <?php echo $valores['status'] === 's' ? 'active' : '' ?>"><input type="radio" name="status" value="s" autocomplete="off" <?php echo $valores['status'] === 's' ? 'checked' : '' ?>><i class="fa fa-check text-green"></i> Ativa</label>
                                        <label class="btn btn-default <?php echo $valores['status'] === 'n' ? 'active' : '' ?>"><input type="radio" name="status" value="n" autocomplete="off" <?php echo $valores['status'] === 'n' ? 'checked' : '' ?>><i class="fa fa-ban text-muted"></i> Inativa</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row js-pj" <?php echo $pj ? '' : 'style="display:none;"' ?>>
                            <div class="col-sm-4 form-group<?php echo $erro('cnpj') ?>"><?php echo $campo('cnpj', 'CNPJ', true, 'maxlength="18" inputmode="numeric" placeholder="00.000.000/0000-00"') ?></div>
                            <div class="col-sm-8 form-group<?php echo $erro('razao_social') ?>"><?php echo $campo('razao_social', 'Razão social', true, 'maxlength="80"') ?></div>
                            <div class="col-sm-8 form-group<?php echo $erro('fantasia') ?>"><?php echo $campo('fantasia', 'Nome fantasia', true, 'maxlength="150"') ?><p class="help-block">É o nome que aparece nas telas e nos chamados.</p></div>
                        </div>
                        <div class="row js-pf" <?php echo $pj ? 'style="display:none;"' : '' ?>>
                            <div class="col-sm-8 form-group<?php echo $erro('nome') ?>"><?php echo $campo('nome', 'Nome', true, 'maxlength="150"') ?></div>
                            <div class="col-sm-4 form-group<?php echo $erro('cpf') ?>"><?php echo $campo('cpf', 'CPF', true, 'maxlength="14" inputmode="numeric" placeholder="000.000.000-00"') ?></div>
                            <div class="col-sm-4 form-group<?php echo $erro('rg') ?>"><?php echo $campo('rg', 'RG', true, 'maxlength="20"') ?></div>
                        </div>
                        <?php if ($caracteristicas) { ?>
                            <div class="row">
                                <div class="col-sm-6 form-group" style="margin-bottom:0;">
                                    <label for="caracteristica">Característica</label>
                                    <select id="caracteristica" name="caracteristica" class="form-control">
                                        <option value="">Nenhuma</option>
                                        <?php foreach ($caracteristicas as $caracteristica) { ?>
                                            <option value="<?php echo (int) $caracteristica->id ?>" <?php echo (string) $valores['caracteristica'] === (string) $caracteristica->id ? 'selected' : '' ?>><?php echo html_escape($caracteristica->descricao) ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </div>

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">2</span>Contato</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-sm-6 form-group"><?php echo $campo('gestor', 'Gestor', false, 'maxlength="60"') ?></div>
                            <div class="col-sm-6 form-group"><?php echo $campo('responsavel', 'Responsável pelo encaminhamento', false, 'maxlength="80"') ?></div>
                        </div>
                        <div class="row">
                            <div class="col-sm-3 form-group<?php echo $erro('telefone1') ?>"><?php echo $campo('telefone1', 'Telefone', true, 'maxlength="15" inputmode="tel"') ?></div>
                            <div class="col-sm-3 form-group"><?php echo $campo('telefone2', 'Outro telefone', false, 'maxlength="15" inputmode="tel"') ?></div>
                            <div class="col-sm-6 form-group<?php echo $erro('email') ?>"><?php echo $campo('email', 'E-mail', true, 'maxlength="150" inputmode="email"') ?></div>
                        </div>
                        <div class="form-group" style="margin-bottom:0;"><?php echo $campo('site', 'Site', false, 'maxlength="150" placeholder="www.exemplo.com.br"') ?></div>
                    </div>
                </div>

                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><span class="step-number">3</span>Endereço</h3>
                        <span class="box-subtitle">Informe o CEP para preencher o restante.</span>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="col-sm-3 form-group<?php echo $erro('cep') ?>">
                                <?php echo $campo('cep', 'CEP', true, 'maxlength="9" inputmode="numeric" placeholder="00000-000"') ?>
                                <p class="help-block" id="cep-status"></p>
                            </div>
                            <div class="col-sm-7 form-group<?php echo $erro('logradouro') ?>"><?php echo $campo('logradouro', 'Logradouro', true) ?></div>
                            <div class="col-sm-2 form-group<?php echo $erro('numero') ?>"><?php echo $campo('numero', 'Número', true, 'maxlength="10"') ?></div>
                        </div>
                        <div class="row">
                            <div class="col-sm-5 form-group<?php echo $erro('bairro') ?>"><?php echo $campo('bairro', 'Bairro', true) ?></div>
                            <div class="col-sm-5 form-group<?php echo $erro('cidade') ?>"><?php echo $campo('cidade', 'Cidade', true) ?></div>
                            <div class="col-sm-2 form-group<?php echo $erro('uf') ?>">
                                <label for="uf">UF <span class="text-red">*</span></label>
                                <select id="uf" name="uf" class="form-control">
                                    <option value=""></option>
                                    <?php foreach ($ufs as $sigla => $nome_uf) { ?>
                                        <option value="<?php echo html_escape($sigla) ?>" title="<?php echo html_escape($nome_uf) ?>" <?php echo $valores['uf'] === $sigla ? 'selected' : '' ?>><?php echo html_escape($sigla) ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($editando) { ?>
                    <div class="box box-primary">
                        <div class="box-header with-border">
                            <h3 class="box-title"><span class="step-number">4</span>Dados do APP / API</h3>
                            <span class="box-subtitle">Configuração de acesso ao ERP e à API única (https://api.maestriatech.com.br): no produto Maestria, informe o prefixo do banco e gere o token da unidade. Só produtos ativos podem ser alterados.</span>
                        </div>
                        <div class="box-body table-responsive no-padding">
                            <?php if ($produtos_app) { $pode_token = !empty($pode_ver_token_api); ?>
                                <table class="table lista-tabela">
                                    <thead>
                                        <tr>
                                            <th>Produto</th>
                                            <th>API</th>
                                            <?php if ($pode_token) { ?><th>Token da API</th><?php } ?>
                                            <th>Prefixo do banco</th>
                                            <th>IP (opcional)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($produtos_app as $produto) { $bloqueado = $produto->status !== 'S'; $saxweb = (int) $produto->id_produto === ID_PRODUTO_SAXWEB; $instala = isset($produto->instala_sistema) && $produto->instala_sistema === 'S'; $tem_token = trim((string) $produto->token_api) !== ''; ?>
                                            <tr class="<?php echo $bloqueado ? 'is-inativo' : 'is-ativo' ?>">
                                                <td>
                                                    <div class="lista-nome"><?php echo html_escape($produto->nome) ?></div>
                                                    <div class="lista-detalhe"><?php echo $bloqueado ? 'Desabilitado' : 'Até ' . date('d/m/Y', strtotime($produto->periodo_fim)) ?></div>
                                                </td>
                                                <td>
                                                    <?php if ($saxweb) { ?>
                                                        <span class="text-muted small">https://api.maestriatech.com.br</span>
                                                        <div class="lista-detalhe">API única</div>
                                                    <?php } else { ?>
                                                        <input type="text" name="produtos_app[<?php echo (int) $produto->id_produto ?>][url_node]" value="<?php echo html_escape($produto->url_node) ?>" class="form-control input-sm" <?php echo $bloqueado ? 'disabled' : '' ?>>
                                                    <?php } ?>
                                                </td>
                                                <?php if ($pode_token) { ?>
                                                    <td style="min-width: 280px;">
                                                        <div class="input-group input-group-sm">
                                                            <input type="text" name="produtos_app[<?php echo (int) $produto->id_produto ?>][token_api]" value="<?php echo html_escape($produto->token_api) ?>" class="form-control js-token-api-input" autocomplete="off" placeholder="Clique em Gerar" <?php echo $bloqueado ? 'disabled' : '' ?>>
                                                            <span class="input-group-btn">
                                                                <button type="button" class="btn btn-default js-copiar-token-api" title="Copiar token" <?php echo $tem_token ? '' : 'disabled' ?>><i class="fa fa-copy"></i></button>
                                                                <button type="button" class="btn btn-primary js-gerar-token-api" data-unidade="<?php echo (int) $unidade->id ?>" data-produto="<?php echo (int) $produto->id_produto ?>" title="<?php echo $tem_token ? 'Gerar novo token (invalida o anterior)' : 'Gerar token da API' ?>" <?php echo $bloqueado ? 'disabled' : '' ?>>
                                                                    <i class="fa fa-key"></i> <?php echo $tem_token ? 'Regenerar' : 'Gerar' ?>
                                                                </button>
                                                            </span>
                                                        </div>
                                                    </td>
                                                <?php } ?>
                                                <?php if ($saxweb || $instala) { ?>
                                                    <td>
                                                        <input type="text" name="produtos_app[<?php echo (int) $produto->id_produto ?>][prefixo_banco]" value="<?php echo html_escape($produto->prefixo_banco) ?>" class="form-control input-sm" maxlength="50" autocomplete="off" <?php echo $bloqueado ? 'disabled' : '' ?>>
                                                        <?php if ($pode_token && $instala && !$bloqueado && trim((string) $produto->prefixo_banco) === '') { ?>
                                                            <button type="button" class="btn btn-success btn-xs js-implantar-saxweb" style="margin-top: 4px;" data-produto="<?php echo (int) $produto->id_produto ?>" data-nome="<?php echo html_escape($produto->nome) ?>" title="Cria a base do cliente (<?php echo html_escape($produto->nome) ?>)"><i class="fa fa-database"></i> Implantar base</button>
                                                        <?php } ?>
                                                    </td>
                                                    <td><input type="text" name="produtos_app[<?php echo (int) $produto->id_produto ?>][ip_servidor]" value="<?php echo html_escape($produto->ip_servidor) ?>" class="form-control input-sm" maxlength="45" placeholder="127.0.0.1" autocomplete="off" <?php echo $bloqueado ? 'disabled' : '' ?>></td>
                                                <?php } else { ?>
                                                    <td class="text-muted">—</td>
                                                    <td class="text-muted">—</td>
                                                <?php } ?>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            <?php } else { ?>
                                <p class="text-muted" style="padding: 10px 15px; margin: 0;">Nenhum produto habilitado para esta filial.</p>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </div>

            <div class="col-md-4">
                <div class="sticky-column">
                    <div class="box box-default cadastro-resumo">
                        <div class="box-header with-border">
                            <h3 class="box-title"><i class="fa fa-list-alt"></i> Resumo</h3>
                        </div>
                        <div class="box-body">
                            <dl>
                                <dt>Filial</dt><dd id="resumo-nome"></dd>
                                <dt>Documento</dt><dd id="resumo-documento"></dd>
                                <dt>Cidade</dt><dd id="resumo-cidade"></dd>
                                <?php if ($editando && $numeros) { ?>
                                    <dt>Produtos vigentes</dt><dd><?php echo (int) $numeros->produtos ?></dd>
                                    <dt>Usuários ativos com acesso</dt><dd><?php echo (int) $numeros->usuarios ?></dd>
                                    <dt>Chamados nos últimos 90 dias</dt><dd><?php echo (int) $numeros->chamados_90 ?></dd>
                                <?php } ?>
                            </dl>
                            <?php if ($integracoes) { ?>
                                <div class="unidade-integracoes">
                                    <div class="text-muted small">Configurações da filial</div>
                                    <?php foreach ($integracoes as $metodo => $acao) { ?>
                                        <a href="<?php echo base_url('unidades/' . $metodo . '/' . (int) $unidade->id) ?>"><i class="fa <?php echo $acao[0] ?>"></i> <?php echo html_escape($acao[1]) ?></a>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary btn-block"><i class="fa fa-check"></i> <?php echo $editando ? 'Salvar alterações' : 'Criar filial' ?></button>
                            <?php echo anchor('unidades', lang('actions_cancel'), array('class' => 'btn btn-default btn-block')); ?>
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
        var form = $('#form-unidade');

        function texto(id, valor) { $(id).text(valor || 'Não informado').toggleClass('is-empty', !valor); }
        function pj() { return form.find('input[name="tipo"]:checked').val() !== 'F'; }

        function atualizar() {
            var juridica = pj();
            $('.js-pj').toggle(juridica);
            $('.js-pf').toggle(!juridica);
            texto('#resumo-nome', $.trim($(juridica ? '#fantasia' : '#nome').val()));
            texto('#resumo-documento', $.trim($(juridica ? '#cnpj' : '#cpf').val()));
            var cidade = $.trim($('#cidade').val());
            texto('#resumo-cidade', cidade ? cidade + ($('#uf').val() ? ' / ' + $('#uf').val() : '') : '');
        }

        form.on('change', 'input[name="tipo"]', atualizar);
        form.on('input change', 'input, select', atualizar);

        // Busca o endereço pelo CEP (mesmo serviço usado antes: unidades/buscar_endereco).
        var ultimoCep = '';
        $('#cep').on('blur', function() {
            var cep = $(this).val().replace(/\D/g, '');
            if (cep.length !== 8 || cep === ultimoCep) { return; }
            ultimoCep = cep;
            $('#cep-status').text('Buscando endereço...');
            $.post('<?php echo base_url('unidades/buscar_endereco') ?>', {cep: cep})
                .done(function(resposta) {
                    var dados = null;
                    try { dados = typeof resposta === 'string' ? $.parseJSON(resposta) : resposta; } catch (e) { dados = null; }
                    var item = dados && dados[0] ? dados[0] : null;
                    if (!item) { $('#cep-status').text('CEP não encontrado; preencha o endereço.'); return; }
                    if (item.logradouro_nome) { $('#logradouro').val(item.logradouro_nome); }
                    if (item.bairro_nome) { $('#bairro').val(item.bairro_nome); }
                    if (item.cidade_nome) { $('#cidade').val(item.cidade_nome); }
                    if (item.uf) { $('#uf').val(item.uf); }
                    $('#cep-status').text('');
                    // Geração e cópia do token da API na aba Dados do APP / API (somente admin e desenvolvedor).
        form.on('click', '.js-gerar-token-api', function() {
            var btn = $(this);
            var grupo = btn.closest('.input-group');
            var input = grupo.find('.js-token-api-input');
            var btnCopiar = grupo.find('.js-copiar-token-api');
            if ($.trim(input.val()) !== '' && !window.confirm('Já existe um token cadastrado para esta unidade. Gerar um novo token substituirá o anterior imediatamente. Deseja continuar?')) {
                return;
            }
            var textoOriginal = btn.html();
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.post('<?php echo base_url('unidades/gerar_token_api') ?>', {
                unidade_id: btn.data('unidade'),
                produto_id: btn.data('produto')
            }, null, 'json')
                .done(function(res) {
                    if (res && res.ok && res.token) {
                        input.val(res.token);
                        btnCopiar.prop('disabled', false);
                        btn.html('<i class="fa fa-key"></i> Regenerar').attr('title', 'Gerar novo token (invalida o anterior)');
                    } else {
                        alert((res && res.mensagem) || 'Não foi possível gerar o token.');
                        btn.html(textoOriginal);
                    }
                })
                .fail(function(xhr) {
                    var msg = 'Não foi possível gerar o token.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.mensagem) { msg = xhr.responseJSON.mensagem; }
                    alert(msg);
                    btn.html(textoOriginal);
                })
                .always(function() {
                    btn.prop('disabled', false);
                });
        });

        form.on('click', '.js-copiar-token-api', function() {
            var btn = $(this);
            var valor = $.trim(btn.closest('.input-group').find('.js-token-api-input').val());
            if (!valor) { return; }
            var confirmar = function() {
                var html = btn.html();
                btn.html('<i class="fa fa-check text-green"></i>');
                setTimeout(function() { btn.html(html); }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(valor).then(confirmar);
            } else {
                var el = btn.closest('.input-group').find('.js-token-api-input')[0];
                el.select();
                try { document.execCommand('copy'); confirmar(); } catch (e) {}
            }
        });

        atualizar();
                    $('#numero').focus();
                })
                .fail(function() { $('#cep-status').text('Não foi possível buscar o CEP; preencha o endereço.'); });
        });

        // Geração e cópia do token da API na aba Dados do APP / API (somente admin e desenvolvedor).
        form.on('click', '.js-gerar-token-api', function() {
            var btn = $(this);
            var grupo = btn.closest('.input-group');
            var input = grupo.find('.js-token-api-input');
            var btnCopiar = grupo.find('.js-copiar-token-api');
            if ($.trim(input.val()) !== '' && !window.confirm('Já existe um token cadastrado para esta unidade. Gerar um novo token substituirá o anterior imediatamente. Deseja continuar?')) {
                return;
            }
            var textoOriginal = btn.html();
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.post('<?php echo base_url('unidades/gerar_token_api') ?>', {
                unidade_id: btn.data('unidade'),
                produto_id: btn.data('produto')
            }, null, 'json')
                .done(function(res) {
                    if (res && res.ok && res.token) {
                        input.val(res.token);
                        btnCopiar.prop('disabled', false);
                        btn.html('<i class="fa fa-key"></i> Regenerar').attr('title', 'Gerar novo token (invalida o anterior)');
                    } else {
                        alert((res && res.mensagem) || 'Não foi possível gerar o token.');
                        btn.html(textoOriginal);
                    }
                })
                .fail(function(xhr) {
                    var msg = 'Não foi possível gerar o token.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.mensagem) { msg = xhr.responseJSON.mensagem; }
                    alert(msg);
                    btn.html(textoOriginal);
                })
                .always(function() {
                    btn.prop('disabled', false);
                });
        });

        form.on('click', '.js-copiar-token-api', function() {
            var btn = $(this);
            var valor = $.trim(btn.closest('.input-group').find('.js-token-api-input').val());
            if (!valor) { return; }
            var confirmar = function() {
                var html = btn.html();
                btn.html('<i class="fa fa-check text-green"></i>');
                setTimeout(function() { btn.html(html); }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(valor).then(confirmar);
            } else {
                var el = btn.closest('.input-group').find('.js-token-api-input')[0];
                el.select();
                try { document.execCommand('copy'); confirmar(); } catch (e) {}
            }
        });

        atualizar();
    });
</script>
<?php if ($editando && !empty($pode_ver_token_api)) { ?>
<div class="modal fade" id="modal-implantar" tabindex="-1" role="dialog" data-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title"><i class="fa fa-database"></i> Implantar base: <span id="impl-produto-nome"></span></h4>
            </div>
            <div class="modal-body">
                <div id="implantar-form">
                    <p class="text-muted small">Cria os bancos do cliente no servidor informado, cadastra a empresa (dados desta filial) e o supervisor, e grava o prefixo, o IP e o token da API na habilitação. Não pode ser desfeito por aqui.</p>
                    <div class="row">
                        <div class="col-sm-6 form-group"><label for="impl-prefixo">Prefixo do banco <span class="text-red">*</span></label>
                            <input type="text" id="impl-prefixo" class="form-control" maxlength="30" placeholder="ex.: clientenovo" autocomplete="off">
                            <p class="help-block small">Minúsculas, números e _ (os bancos viram prefixo_principal etc.).</p></div>
                        <div class="col-sm-6 form-group"><label for="impl-ip">IP do servidor de banco <span class="text-red">*</span></label>
                            <input type="text" id="impl-ip" class="form-control" maxlength="45" placeholder="192.168.0.10" autocomplete="off"></div>
                    </div>
                    <div class="row">
                        <div class="col-sm-4 form-group"><label for="impl-regime">Regime tributário <span class="text-red">*</span></label>
                            <select id="impl-regime" class="form-control"><option value=""></option><option value="S">Simples Nacional</option><option value="N">Regime normal (Presumido/Real)</option></select></div>
                        <div class="col-sm-4 form-group"><label for="impl-ie">Inscrição estadual</label>
                            <input type="text" id="impl-ie" class="form-control" maxlength="20" autocomplete="off"></div>
                        <div class="col-sm-4 form-group"><label for="impl-cnae">CNAE</label>
                            <input type="text" id="impl-cnae" class="form-control" maxlength="12" autocomplete="off"></div>
                    </div>
                    <div class="row">
                        <div class="col-sm-4 form-group"><label for="impl-ibge">Código IBGE do município</label>
                            <input type="text" id="impl-ibge" class="form-control" maxlength="7" inputmode="numeric" autocomplete="off"></div>
                        <div class="col-sm-8 form-group"><label for="impl-complemento">Complemento do endereço</label>
                            <input type="text" id="impl-complemento" class="form-control" maxlength="60" autocomplete="off"></div>
                    </div>
                    <h5><strong>Supervisor</strong> <small>(primeiro usuário da empresa)</small></h5>
                    <div class="row">
                        <div class="col-sm-6 form-group"><label for="impl-sup-nome">Nome <span class="text-red">*</span></label>
                            <input type="text" id="impl-sup-nome" class="form-control" maxlength="50" autocomplete="off"></div>
                        <div class="col-sm-6 form-group"><label for="impl-sup-email">E-mail <span class="text-red">*</span></label>
                            <input type="email" id="impl-sup-email" class="form-control" maxlength="50" autocomplete="off"></div>
                    </div>
                    <div class="row">
                        <div class="col-sm-6 form-group"><label for="impl-sup-apelido">Login (opcional)</label>
                            <input type="text" id="impl-sup-apelido" class="form-control" maxlength="20" autocomplete="off">
                            <p class="help-block small">Em branco: a parte do e-mail antes do @.</p></div>
                        <div class="col-sm-6 form-group"><label for="impl-sup-senha">Senha provisória <span class="text-red">*</span></label>
                            <input type="password" id="impl-sup-senha" class="form-control" autocomplete="new-password">
                            <p class="help-block small">Mínimo de 8 caracteres, com letras e números. O supervisor troca no primeiro acesso.</p></div>
                    </div>
                    <div class="alert alert-danger" id="impl-erro" style="display:none;"></div>
                </div>
                <div id="implantar-andamento" style="display:none;">
                    <p><strong id="impl-situacao">Aguardando...</strong></p>
                    <ul class="list-unstyled" id="impl-etapas"></ul>
                    <div class="alert alert-warning" id="impl-avisos" style="display:none;"></div>
                    <div class="alert alert-danger" id="impl-falha" style="display:none;"></div>
                    <div class="alert alert-success" id="impl-sucesso" style="display:none;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" id="impl-fechar" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="impl-iniciar"><i class="fa fa-play"></i> Implantar</button>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript">
    window.addEventListener('load', function() {
        var modal = $('#modal-implantar');
        var unidadeId = <?php echo (int) $unidade->id ?>;
        var andamentoId = <?php echo !empty($implantacao_andamento) ? (int) $implantacao_andamento : 0 ?>;
        var produtoId = <?php echo !empty($implantacao_andamento_produto) ? (int) $implantacao_andamento_produto : 0 ?>;
        var timer = null;
        var icones = {aguardando: 'fa-circle-o text-muted', executando: 'fa-spinner fa-spin text-blue', ok: 'fa-check text-green', aviso: 'fa-exclamation-triangle text-yellow', ignorado: 'fa-minus text-muted', erro: 'fa-times text-red'};
        var mostrarErro = function(texto) { $('#impl-erro').text(texto).show(); };

        function acompanhar(id) {
            $('#implantar-form').hide();
            $('#implantar-andamento').show();
            $('#impl-iniciar').hide();
            $('#impl-fechar').text('Fechar').prop('disabled', false);
            var consultar = function() {
                $.getJSON('<?php echo base_url('unidades/implantacao_saxweb_status') ?>/' + id).done(function(r) {
                    var etapas = $('#impl-etapas').empty();
                    $.each(r.etapas || [], function(_, e) {
                        var li = $('<li>').append($('<i class="fa fa-fw">').addClass(icones[e.situacao] || 'fa-circle-o')).append(' ').append(document.createTextNode(e.nome + (e.detalhe ? ' — ' + e.detalhe : '')));
                        etapas.append(li);
                    });
                    var rotulo = {aguardando: 'Aguardando...', executando: 'Implantando...', concluido: 'Concluída', erro: 'Falhou'}[r.situacao] || r.situacao;
                    $('#impl-situacao').text(rotulo + (r.prefixo ? ' (' + r.prefixo + ')' : ''));
                    $('#impl-avisos').toggle(!!(r.avisos && r.avisos.length)).text((r.avisos || []).join(' | '));
                    if (r.situacao === 'erro') {
                        clearInterval(timer);
                        $('#impl-falha').text(r.erro || 'A implantação falhou.').show();
                    } else if (r.situacao === 'concluido' && r.aplicada) {
                        clearInterval(timer);
                        $('#impl-sucesso').text('Base criada. Login do supervisor: ' + (r.login || '') + ' (senha provisória informada; ele troca no primeiro acesso). Prefixo, IP e token da API gravados na habilitação. Recarregue a página para ver.').show();
                    }
                });
            };
            clearInterval(timer);
            consultar();
            timer = setInterval(consultar, 4000);
        }

        $(document).on('click', '.js-implantar-saxweb', function() {
            produtoId = $(this).data('produto');
            $('#impl-produto-nome').text($(this).data('nome'));
            if (andamentoId && $(this).data('produto') === <?php echo !empty($implantacao_andamento_produto) ? (int) $implantacao_andamento_produto : 0 ?>) { modal.modal('show'); acompanhar(andamentoId); return; }
            $('#impl-erro').hide();
            modal.modal('show');
        });

        $('#impl-iniciar').on('click', function() {
            var btn = $(this);
            $('#impl-erro').hide();
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Enviando...');
            $.post('<?php echo base_url('unidades/implantar_saxweb') ?>', {
                unidade_id: unidadeId, produto_id: produtoId,
                prefixo: $('#impl-prefixo').val(), ip: $('#impl-ip').val(), regime: $('#impl-regime').val(),
                inscricao_estadual: $('#impl-ie').val(), cnae: $('#impl-cnae').val(), codigo_ibge: $('#impl-ibge').val(), complemento: $('#impl-complemento').val(),
                supervisor_nome: $('#impl-sup-nome').val(), supervisor_email: $('#impl-sup-email').val(), supervisor_apelido: $('#impl-sup-apelido').val(), supervisor_senha: $('#impl-sup-senha').val()
            }, null, 'json').done(function(r) {
                $('#impl-sup-senha').val('');
                if (r && r.ok) { andamentoId = r.implantacao_id; acompanhar(r.implantacao_id); } else { mostrarErro((r && r.mensagem) || 'Não foi possível iniciar.'); }
            }).fail(function(xhr) {
                var r = xhr.responseJSON;
                if (r && r.implantacao_id) { andamentoId = r.implantacao_id; }
                mostrarErro((r && r.mensagem) || 'Não foi possível iniciar a implantação.');
            }).always(function() { btn.prop('disabled', false).html('<i class="fa fa-play"></i> Implantar'); });
        });

        modal.on('hidden.bs.modal', function() { clearInterval(timer); });
        if (andamentoId) {
            $('#impl-produto-nome').text($('.js-implantar-saxweb[data-produto="' + produtoId + '"]').first().data('nome') || '');
            modal.modal('show');
            acompanhar(andamentoId);
        }
    });
</script>
<?php } ?>
<?php $this->load->view('admin/_partials/cadastro_estilos'); ?>
<?php $this->load->view('admin/_partials/lista_estilos'); ?>
<style type="text/css">
    .unidade-integracoes { border-top: 1px solid #f0f0f0; padding-top: 10px; }
    .unidade-integracoes a { display: block; padding: 3px 0; }
    .unidade-integracoes .fa { width: 18px; color: #777; }
</style>
