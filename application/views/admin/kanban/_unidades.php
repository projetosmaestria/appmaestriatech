<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Filtro de unidades do Kanban: lista de marcação com busca (kanban.js), no lugar das etiquetas que aumentavam o campo.
// $filtro: name, options (id => nome; '' = todas) e selected, montados em Kanban::index. O estilo kc-* está em _colunas.
$marcadas = array_map('strval', (array) $filtro['selected']);
$primeiras = $demais = array();
foreach ($filtro['options'] as $id => $nome) {
    if ((string) $id === '') continue;
    if (in_array((string) $id, $marcadas, true)) $primeiras[$id] = $nome; else $demais[$id] = $nome;
}
?>
<div class="form-group kanban-colunas">
  <label for="ku_botao">Unidades</label>
  <div class="dropdown" id="kanban_unidades">
    <button type="button" id="ku_botao" class="form-control kc-botao" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
      <span class="kc-resumo"><?php echo !$primeiras ? 'Todas' : (count($primeiras) === 1 ? html_escape(reset($primeiras)) : count($primeiras) . ' unidades') ?></span>
      <span class="caret"></span>
    </button>
    <div class="dropdown-menu kc-menu" aria-labelledby="ku_botao">
      <div class="kc-busca"><input type="text" class="form-control input-sm" placeholder="Buscar unidade" aria-label="Buscar unidade" autocomplete="off"></div>
      <div class="kc-lista">
        <?php foreach ($primeiras + $demais as $id => $nome) { ?>
          <label class="kc-opcao">
            <input type="checkbox" name="<?php echo html_escape($filtro['name']) ?>" value="<?php echo html_escape($id) ?>"<?php echo isset($primeiras[$id]) ? ' checked' : '' ?>>
            <span class="kc-nome"><?php echo html_escape($nome) ?></span>
          </label>
        <?php } ?>
        <div class="kc-vazio text-muted" style="display: none;">Nenhuma unidade encontrada</div>
      </div>
      <div class="kc-rodape">
        <button type="button" class="btn btn-link btn-sm kc-padrao">Desmarcar todas</button>
        <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
      </div>
    </div>
  </div>
</div>
