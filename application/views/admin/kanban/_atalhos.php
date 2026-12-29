<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Navegação entre as telas do Kanban. $atual: kanban | metricas | planejamento.
$pode_kanban = $this->ion_auth->is_admin() || $this->ion_auth->has_permissao('kanban', 'index');
$atalhos = array();
if ($pode_kanban) {
    $atalhos['kanban'] = array('kanban', 'fa-columns', 'Kanban');
}
if ($this->ion_auth->has_permissao('kanban', 'metricas')) {
    $atalhos['metricas'] = array('kanban/metricas', 'fa-line-chart', 'Métricas');
}
if ($pode_kanban) {
    $atalhos['planejamento'] = array('kanban/planejamento', 'fa-calendar', 'Planejamento da equipe');
}
?>
<div class="kanban-atalhos" role="group" aria-label="Telas do Kanban" data-usuario="<?php echo (int) $this->session->userdata('user_id') ?>" data-atual="<?php echo html_escape($atual) ?>">
  <?php foreach ($atalhos as $chave => $atalho) { ?>
    <a href="<?php echo base_url($atalho[0]) ?>" class="btn btn-sm btn-default<?php echo $chave === $atual ? ' km-atual' : '' ?>" data-tela="<?php echo $chave ?>"<?php echo $chave === $atual ? ' aria-current="page"' : '' ?>><i class="fa <?php echo $atalho[1] ?>" aria-hidden="true"></i> <?php echo $atalho[2] ?></a>
  <?php } ?>
</div>
<style type="text/css">
  .kanban-atalhos { display: inline-flex; flex-wrap: wrap; gap: 8px; }
  .kanban-atalhos .btn.km-atual, .kanban-atalhos .btn.km-atual:hover { background-color: #eaf4fa; border-color: #3c8dbc; color: #2b6f99; font-weight: 600; }
  body.dark-mode .kanban-atalhos .btn.km-atual, body.dark-mode .kanban-atalhos .btn.km-atual:hover { background-color: #1f3442 !important; border-color: #3c8dbc !important; color: #9fd0ea !important; }
</style>
