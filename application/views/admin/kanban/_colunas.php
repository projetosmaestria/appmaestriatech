<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Colunas do Kanban: as do quadro e, como opcionais, os status que não têm coluna. A escolha é salva por usuário
// (kanban/salvar_colunas). $quadro_id, $opcoes (Kanban::index) e $selecionadas (ids das colunas à mostra).
$total = count($opcoes['quadro']) + count($opcoes['opcionais']);
$grupos = array('quadro' => 'Colunas do quadro', 'opcionais' => 'Outros status (opcionais)');
?>
<div class="form-group kanban-colunas">
  <label for="kc_botao">Colunas</label>
  <div class="dropdown" id="kanban_colunas" data-quadro="<?php echo (int) $quadro_id ?>" data-padrao="<?php echo html_escape(implode(',', $opcoes['padrao'])) ?>">
    <button type="button" id="kc_botao" class="form-control kc-botao" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
      <span class="kc-resumo"><?php echo count($selecionadas) . ' de ' . $total ?> colunas</span>
      <span class="caret"></span>
    </button>
    <div class="dropdown-menu kc-menu" aria-labelledby="kc_botao">
      <?php foreach ($grupos as $grupo => $titulo) { if (!$opcoes[$grupo]) continue; ?>
        <div class="kc-grupo"><?php echo $titulo ?></div>
        <?php foreach ($opcoes[$grupo] as $opcao) { ?>
          <label class="kc-opcao">
            <input type="checkbox" value="<?php echo html_escape($opcao['id']) ?>"<?php echo in_array((string) $opcao['id'], $selecionadas, true) ? ' checked' : '' ?>>
            <span class="kc-cor" style="background-color: <?php echo html_escape($opcao['bg_cor']) ?>;"></span>
            <?php echo html_escape($opcao['nome']) ?>
          </label>
        <?php } ?>
      <?php } ?>
      <div class="kc-rodape">
        <button type="button" class="btn btn-link btn-sm kc-padrao">Restaurar padrão</button>
        <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
      </div>
    </div>
  </div>
</div>
<style type="text/css">
  .kanban-colunas .dropdown { width: 220px; }
  .kc-botao { display: flex; align-items: center; justify-content: space-between; text-align: left; cursor: pointer; }
  .kanban-colunas .kc-menu { left: 0 !important; right: auto !important; max-width: 90vw; min-width: 300px; padding: 0; }
  .kc-resumo { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .kc-botao .caret { flex: none; margin-left: 8px; }
  .kc-busca { padding: 8px 12px; }
  .kc-lista { max-height: 280px; overflow-y: auto; }
  .kc-nome { min-width: 0; overflow-wrap: break-word; }
  .kc-vazio { padding: 8px 12px; }
  .kc-grupo { padding: 8px 12px 4px; font-size: 11px; font-weight: 600; color: #777; }
  .kanban-filter-row label.kc-opcao { display: flex; align-items: center; margin: 0; padding: 5px 12px; font-weight: normal; cursor: pointer; }
  .kc-opcao:hover { background-color: rgba(60, 141, 188, .12); }
  .kc-opcao input[type="checkbox"] { margin: 0 8px 0 0; }
  .kc-cor { flex: none; width: 10px; height: 10px; margin-right: 6px; border-radius: 2px; }
  .kc-rodape { display: flex; align-items: center; justify-content: space-between; margin-top: 4px; padding: 8px 12px; border-top: 1px solid rgba(128, 128, 128, .3); }
  .kc-rodape .kc-padrao { padding-left: 0; }
  body.dark-mode .kc-grupo { color: #aaa; }
  body.dark-mode .kc-menu { background-color: #2b2b2b; border-color: #444; }
  /* Sem barra de rolagem: todas as colunas dividem a largura da tela e o card quebra o texto para caber. */
  .content-wrapper.kanban .quadros .card.card-row { flex: 1 1 0; width: auto; min-width: 0; }
  .content-wrapper.kanban .quadros .card.card-row .card-body { height: auto; overflow: visible; }
  .content-wrapper.kanban .quadros .card-header,
  .content-wrapper.kanban .quadros .kanban-task { overflow-wrap: break-word; word-wrap: break-word; }
<?php if (count($selecionadas) > 5) { ?>
  .content-wrapper.kanban .quadros .card.card-row { margin: 0 3px; }
  .content-wrapper.kanban .quadros .card-header { padding: 8px 6px; }
  .content-wrapper.kanban .quadros .card-title { font-size: 14px; }
  .content-wrapper.kanban .quadros .card-body { padding: 4px; }
  .content-wrapper.kanban .quadros .kanban-task { padding: 6px; }
  .content-wrapper.kanban .quadros .kanban-task-top { flex-wrap: wrap; gap: 2px 4px; }
  .content-wrapper.kanban .quadros .kanban-task-actions a { margin-left: 4px; }
  .content-wrapper.kanban .quadros .kanban-task-title { font-size: 12px; }
<?php } ?>
</style>
