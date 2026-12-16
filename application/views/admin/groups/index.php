<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$total_usuarios = 0;
$sem_permissao = 0;
foreach ($groups as $grupo) {
    $total_usuarios += (int) $grupo->usuarios_ativos;
    if (!$grupo->telas) { $sem_permissao++; }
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
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Grupos</span><strong><?php echo count($groups) ?></strong><small>nesta empresa</small></div></div>
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Usuários ativos</span><strong class="text-green"><?php echo $total_usuarios ?></strong><small>somando os membros de cada grupo</small></div></div>
            <div class="col-md-4 col-sm-6"><div class="lista-kpi"><span>Sem permissão</span><strong class="<?php echo $sem_permissao ? 'text-yellow' : 'text-muted' ?>"><?php echo $sem_permissao ?></strong><small>grupos que não acessam nenhuma tela</small></div></div>
        </div>

        <div class="box">
            <div class="box-header with-border lista-toolbar">
                <?php if ($can_create) { ?>
                    <?php echo anchor('groups/create', '<i class="fa fa-plus"></i> ' . lang('groups_create'), array('class' => 'btn btn-primary')); ?>
                <?php } ?>
                <div class="input-group lista-busca">
                    <input type="search" id="lista-q" class="form-control" placeholder="Buscar grupo...">
                    <span class="input-group-addon"><i class="fa fa-search"></i></span>
                </div>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table lista-tabela" id="lista-tabela">
                    <thead>
                        <tr>
                            <th>Grupo</th>
                            <th>Membros ativos</th>
                            <th>Permissões</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($groups as $grupo) { ?>
                            <?php $grupo_inativo = isset($grupo->ativo) && $grupo->ativo === 'N'; ?>
                            <tr class="<?php echo $grupo->telas && !$grupo_inativo ? 'is-ativo' : 'is-inativo' ?>" data-busca="<?php echo html_escape(mb_strtolower($grupo->name . ' ' . $grupo->description, 'UTF-8')) ?>">
                                <td>
                                    <span class="label" style="background: <?php echo html_escape($grupo->bgcolor) ?>;"><?php echo html_escape($grupo->name) ?></span>
                                    <?php if ($grupo->papel) { ?><span class="lista-chip"><?php echo $grupo->papel ?></span><?php } ?>
                                    <?php if ($grupo_inativo) { ?><span class="label label-default" title="Os membros não recebem as permissões deste grupo">Inativo</span><?php } ?>
                                    <?php if ($grupo->limited) { ?><span class="lista-chip" title="Os membros veem apenas os registros ligados a eles"><i class="fa fa-lock"></i> Limitado</span><?php } ?>
                                    <?php if ($grupo->description !== '') { ?><div class="lista-detalhe"><?php echo html_escape($grupo->description) ?></div><?php } ?>
                                </td>
                                <td>
                                    <?php echo (int) $grupo->usuarios_ativos ?>
                                    <?php if ($grupo->usuarios > $grupo->usuarios_ativos) { ?><span class="lista-detalhe">+ <?php echo (int) ($grupo->usuarios - $grupo->usuarios_ativos) ?> inativos</span><?php } ?>
                                </td>
                                <td>
                                    <?php if ($grupo->telas) { ?>
                                        <?php echo (int) $grupo->telas ?> tela<?php echo $grupo->telas == 1 ? '' : 's' ?>
                                        <span class="lista-detalhe">· <?php echo (int) $grupo->acoes ?> aç<?php echo $grupo->acoes == 1 ? 'ão' : 'ões' ?></span>
                                    <?php } else { ?>
                                        <span class="text-yellow">Nenhuma</span>
                                    <?php } ?>
                                </td>
                                <td class="lista-acoes">
                                    <?php if ($can_edit) { ?>
                                        <?php echo anchor('groups/edit/' . (int) $grupo->id, '<i class="fa fa-pencil"></i> Editar', array('class' => 'btn btn-default btn-sm')); ?>
                                    <?php } ?>
                                    <?php if ($can_delete) {
                                        $membros = (int) $grupo->usuarios;
                                        $botoes = array();
                                        if ($grupo_inativo) {
                                            $botoes[] = array('reativar', 'fa-undo', 'Reativar', 'Reativar o grupo? Os membros voltam a ter as permissões dele.');
                                        } elseif ($tem_ativo) {
                                            $botoes[] = array('inativar', 'fa-ban', 'Inativar', 'Inativar o grupo? ' . ($membros ? 'Os ' . $membros . ' membros deixam de ter as permissões dele.' : 'Ele não tem membros.'));
                                        }
                                        $botoes[] = array('excluir', 'fa-trash', 'Excluir', 'Excluir o grupo de vez? Só é possível sem membros nem outros vínculos.');
                                    ?>
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-expanded="false" title="Inativar / Excluir"><i class="fa fa-ellipsis-v"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-right" role="menu">
                                                <?php foreach ($botoes as $b) { ?>
                                                    <li><a href="#" class="js-situacao" data-acao="<?php echo $b[0] ?>" data-id="<?php echo (int) $grupo->id ?>" data-confirmar="<?php echo html_escape($b[3]) ?>"><i class="fa <?php echo $b[1] ?><?php echo $b[0] === 'excluir' ? ' text-red' : '' ?>"></i> <?php echo $b[2] ?></a></li>
                                                <?php } ?>
                                            </ul>
                                        </div>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <div class="lista-vazio" id="lista-vazio" style="display:none;">Nenhum grupo encontrado.</div>
            </div>
        </div>
    </section>
</div>

<?php if (!empty($can_delete)) { ?>
    <?php echo form_open('groups/situacao', array('id' => 'form-situacao', 'style' => 'display:none;')); ?>
        <input type="hidden" name="nonce" value="<?php echo html_escape($nonce) ?>">
        <input type="hidden" name="acao" id="situacao-acao">
        <input type="hidden" name="id" id="situacao-id">
    <?php echo form_close(); ?>
    <script type="text/javascript">
        $(function() {
            // Inativar / Reativar / Excluir: confirma e envia por POST.
            $('#lista-tabela').on('click', '.js-situacao', function(event) {
                event.preventDefault();
                if (!window.confirm($(this).data('confirmar'))) { return; }
                $('#situacao-acao').val($(this).data('acao'));
                $('#situacao-id').val($(this).data('id'));
                $('#form-situacao').submit();
            });
        });
    </script>
<?php } ?>
<?php $this->load->view('admin/_partials/lista_filtro_local'); ?>
<?php $this->load->view('admin/_partials/lista_estilos'); ?>
