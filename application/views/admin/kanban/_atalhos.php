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
<div class="btn-group kanban-atalhos" role="group" aria-label="Telas do Kanban" data-usuario="<?php echo (int) $this->session->userdata('user_id') ?>" data-atual="<?php echo html_escape($atual) ?>">
  <?php foreach ($atalhos as $chave => $atalho) { ?>
    <a href="<?php echo base_url($atalho[0]) ?>" class="btn btn-sm <?php echo $chave === $atual ? 'btn-primary active' : 'btn-default' ?>" data-tela="<?php echo $chave ?>"<?php echo $chave === $atual ? ' aria-current="page"' : '' ?>><i class="fa <?php echo $atalho[1] ?>" aria-hidden="true"></i> <?php echo $atalho[2] ?></a>
  <?php } ?>
</div>
