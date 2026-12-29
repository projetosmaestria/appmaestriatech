<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Modal do chamado no Kanban. O conteúdo é preenchido por assets/xkey/kanban.js com o retorno de kanban/q_geral.
$anexo_config = get_upload_config();
$anexo_retencao = get_chamado_anexo_retencao();
// post_max_size do PHP em bytes (ex.: 300M): limite da soma dos arquivos do mesmo envio.
$post_max = trim((string) ini_get('post_max_size'));
$unidade = $post_max !== '' ? stripos('KMG', substr($post_max, -1)) : false;
$post_max_bytes = (int) $post_max * ($unidade !== false ? pow(1024, $unidade + 1) : 1);
?>
<input type="hidden" id="anexo_config" data-tipos="<?php echo html_escape($anexo_config['allowed_types']) ?>" data-max-kb="<?php echo (int) $anexo_config['max_size'] ?>" data-post-max="<?php echo (int) $post_max_bytes ?>" data-retencao-bytes="<?php echo (int) $anexo_retencao['limite_bytes'] ?>" data-retencao-dias="<?php echo (int) $anexo_retencao['dias'] ?>">
<div class="modal fade km" id="detalhesTarefaModal" role="dialog" aria-labelledby="km_titulo">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <div class="km-topo">
          <div class="km-badges" id="km_badges"></div>
          <div class="km-links">
            <a class="btn btn-default btn-xs" id="km_abrir" target="_blank" href="#"><i class="fa fa-external-link"></i> Abrir chamado</a>
            <a class="btn btn-default btn-xs" id="km_editar" target="_blank" href="#"><i class="fa fa-pencil"></i> Editar</a>
            <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">&times;</button>
          </div>
        </div>
        <h3 class="modal-title" id="km_titulo"></h3>
        <div class="km-caminho" id="km_caminho"></div>
        <div class="km-aberto text-muted" id="km_aberto"></div>
      </div>

      <div class="modal-body">
        <input type="hidden" id="chamado_id" name="chamado_id" value="">
        <input type="hidden" id="apontamento_id" name="apontamento_id" value="">

        <div class="km-carregando" id="km_carregando"><i class="fa fa-refresh fa-spin"></i> Carregando o chamado...</div>

        <div class="km-colunas" id="km_conteudo" style="display:none;">
          <div class="km-principal">
            <div class="km-secao">
              <h4>Descrição</h4>
              <div class="km-descricao" id="km_descricao"></div>
              <button type="button" class="btn btn-link btn-xs" id="km_descricao_mais" style="display:none;">Mostrar tudo</button>
            </div>

            <div id="km_resposta"></div>

            <ul class="nav nav-tabs">
              <li class="active"><a data-toggle="tab" href="#km_aba_conversa"><i class="fa fa-comments"></i> Conversa <span class="badge" id="km_qtd_conversa">0</span></a></li>
              <li><a data-toggle="tab" href="#km_aba_anexos"><i class="fa fa-paperclip"></i> Anexos <span class="badge" id="km_qtd_anexos">0</span></a></li>
              <li><a data-toggle="tab" href="#km_aba_historico"><i class="fa fa-history"></i> Histórico <span class="badge" id="km_qtd_historico">0</span></a></li>
            </ul>
            <div class="tab-content">
              <div id="km_aba_conversa" class="tab-pane active"></div>
              <div id="km_aba_anexos" class="tab-pane"></div>
              <div id="km_aba_historico" class="tab-pane"></div>
            </div>
          </div>

          <aside class="km-lateral">
            <?php // Os nomes .btn-app, .duration-clock, .progress-bar, .inicio-apontamento e #obs_apontamento são usados por startApontamento()/stopApontamento() (funcoes.js). ?>
            <div class="km-cartao" id="km_apontamento">
              <h4><i class="fa fa-hourglass-half"></i> Apontamento</h4>
              <div class="km-timer">
                <div>
                  <div class="duration-clock">00:00:00</div>
                  <div class="inicio-apontamento" style="display:none;">Início às <span class="inicio-apontamento-span"></span></div>
                </div>
                <span id="km_timer_botao"></span>
              </div>
              <div class="progress"><div class="progress-bar progress-bar-success" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width: 0%"></div></div>
              <input type="text" class="form-control input-sm" id="obs_apontamento" name="obs_apontamento" maxlength="255" placeholder="Observação (opcional)" title="A observação é salva ao clicar em Parar" readonly>
              <p class="help-block" id="km_apontamento_aviso" style="display:none;"></p>
            </div>

            <div class="km-cartao">
              <h4><i class="fa fa-sliders"></i> Andamento</h4>
              <label for="km_status">Status</label>
              <select id="km_status" class="form-control input-sm"></select>
              <label for="km_prioridade">Prioridade</label>
              <select id="km_prioridade" class="form-control input-sm"></select>
            </div>

            <div class="km-cartao">
              <h4><i class="fa fa-users"></i> Pessoas</h4>
              <dl id="km_pessoas"></dl>
            </div>

            <div class="km-cartao">
              <h4><i class="fa fa-calendar"></i> Prazos e esforço</h4>
              <dl id="km_prazos"></dl>
            </div>
          </aside>
        </div>
      </div>
    </div>
  </div>
</div>

<script type="text/template" id="km_resposta_modelo">
  <form class="km-resposta" id="km_form" enctype="multipart/form-data">
    <textarea class="form-control" id="km_texto" rows="3" aria-label="Resposta" placeholder="Escreva uma resposta..."></textarea>
    <ul class="list-group" id="km_arquivos"></ul>
    <div class="km-resposta-acoes">
      <label class="btn btn-default btn-sm km-anexar" for="km_anexo" title="Escolha os arquivos, arraste para cá ou cole um print no texto"><i class="fa fa-paperclip"></i> Anexar <input type="file" id="km_anexo" multiple></label>
      <label class="km-interno" title="O solicitante não vê a resposta nem os arquivos, e o e-mail vai só para a equipe"><input type="checkbox" id="km_interno"> <i class="fa fa-lock"></i> Interno</label>
      <span class="km-destino text-muted" id="km_destino"></span>
      <button type="submit" class="btn btn-primary btn-sm" id="km_enviar" disabled><i class="fa fa-paper-plane"></i> Enviar</button>
    </div>
  </form>
</script>

<style type="text/css">
  .km .modal-dialog { width: 1100px; max-width: calc(100% - 20px); }
  .km .modal-content { border-radius: 6px; }
  .km .modal-header { padding: 14px 18px; border-top: 4px solid #5f5f5f; border-radius: 6px 6px 0 0; }
  .km-topo { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
  .km-badges { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
  .km-badges .km-numero { font-weight: 700; font-size: 15px; }
  .km-links { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
  .km-links .close { float: none; margin: 0 0 0 6px; font-size: 26px; }
  .km .modal-title { margin: 8px 0 4px; font-size: 20px; font-weight: 600; line-height: 1.3; word-wrap: break-word; }
  .km-caminho { font-size: 12px; color: #3c8dbc; }
  .km-aberto { font-size: 12px; margin-top: 2px; }
  .km .modal-body { padding: 16px 18px; }
  .km-carregando { padding: 60px 0; text-align: center; color: #777; }
  .km-colunas { display: flex; gap: 18px; align-items: flex-start; }
  .km-principal { flex: 1; min-width: 0; }
  .km-lateral { flex: 0 0 270px; }
  .km h4 { margin: 0 0 8px; font-size: 13px; font-weight: 700; }
  .km-secao { margin-bottom: 14px; }
  .km-descricao { max-height: 130px; overflow: hidden; line-height: 1.5; white-space: pre-wrap; word-wrap: break-word; }
  .km-descricao.aberta { max-height: none; }
  .km #km_descricao_mais { padding-left: 0; }
  .km-resposta { border: 1px solid #d2d6de; border-radius: 6px; padding: 10px; margin-bottom: 16px; background: #f9fafc; }
  .km-resposta.is-internal { background: #fff8e6; border-color: #f5d68a; }
  .km-resposta textarea { resize: vertical; }
  .km-resposta .list-group { margin: 8px 0 0; }
  .km-resposta-acoes { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 8px; }
  .km-resposta-acoes label { margin: 0; }
  .km-anexar input { display: none; }
  .km-interno { font-weight: normal; cursor: pointer; }
  .km-destino { font-size: 12px; margin-left: auto; }
  .km .tab-content { padding-top: 12px; }
  .km-vazio { padding: 14px 4px; margin: 0; color: #777; }
  .km-lista { display: flex; flex-direction: column; }
  .km-item { flex: none; }
  .km-paginador { display: flex; align-items: center; justify-content: center; gap: 12px; height: 40px; padding-top: 8px; border-top: 1px solid #e5e8eb; font-size: 12px; color: #777; }
  .km-dia { margin: 10px 0 12px; border-bottom: 1px solid #e5e8eb; line-height: 0; text-align: center; }
  .km-dia span { padding: 0 10px; background: #fff; color: #777; font-size: 12px; font-weight: 600; }
  .km-msg { display: flex; gap: 10px; margin-bottom: 12px; }
  .km-avatar { flex: 0 0 34px; height: 34px; border-radius: 50%; overflow: hidden; background: #3c8dbc; color: #fff; font-size: 12px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
  .km-avatar img { width: 100%; height: 100%; object-fit: cover; }
  .km-msg.do-solicitante .km-avatar { background: #00a65a; }
  .km-balao { flex: 1; min-width: 0; padding: 9px 12px; border: 1px solid #e5e8eb; border-radius: 6px; background: #fff; }
  .km-msg.do-solicitante .km-balao { background: #f3faf6; border-color: #cfe9da; }
  .km-msg.is-internal .km-balao { background: #fff8e6; border-color: #f5d68a; }
  .km-balao-topo { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 3px; }
  .km-balao-topo small { color: #777; }
  .km-balao-topo .km-hora { margin-left: auto; }
  .km-texto { line-height: 1.5; white-space: pre-wrap; word-wrap: break-word; }
  .km-arquivos { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px; margin-top: 6px; }
  .km-arquivo { display: inline-block; max-width: 100%; padding: 4px 10px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; border: 1px solid #d2d6de; border-radius: 4px; background: #f9fafc; font-size: 12px; }
  .km-arquivo.removido { color: #999; text-decoration: line-through; }
  .km-miniatura { display: block; width: 130px; height: 90px; border: 1px solid #d2d6de; border-radius: 4px; overflow: hidden; background: #f9fafc; }
  .km-miniatura img { width: 100%; height: 100%; object-fit: cover; }
  .km-arquivos video { width: 100%; max-width: 420px; height: 236px; background: #000; border-radius: 4px; }
  .km-linha { display: flex; gap: 10px; padding: 8px 0; border-bottom: 1px solid #e5e8eb; }
  .km-linha > div { flex: 1; min-width: 0; word-wrap: break-word; }
  .km-linha small { color: #777; }
  .km-cartao { padding: 12px; margin-bottom: 12px; border: 1px solid #e5e8eb; border-radius: 6px; background: #f9fafc; }
  .km-cartao label { margin: 0 0 3px; font-size: 12px; }
  .km-cartao select + label { margin-top: 8px; }
  .km-cartao dl { margin: 0; font-size: 12px; }
  .km-cartao dt { color: #777; font-weight: normal; }
  .km-cartao dd { margin-bottom: 7px; font-weight: 600; word-wrap: break-word; }
  .km-cartao dd:last-child { margin-bottom: 0; }
  .km-timer { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .km-timer .duration-clock { font-size: 24px; font-weight: 700; line-height: 1.1; font-variant-numeric: tabular-nums; }
  .km-timer .inicio-apontamento { font-size: 11px; color: #777; }
  .km-timer .btn-app { height: auto; min-width: 0; margin: 0; padding: 6px 12px; font-size: 12px; }
  .km-timer .btn-app > .fa { display: inline-block; font-size: 12px; }
  .km-cartao .progress { height: 4px; margin: 8px 0; }
  @media (max-width: 860px) {
    .km-colunas { flex-direction: column; }
    .km-principal, .km-lateral { flex: none; width: 100%; }
    .km-topo { flex-wrap: wrap; }
  }
  body.dark-mode .km-resposta, body.dark-mode .km-cartao, body.dark-mode .km-balao, body.dark-mode .km-arquivo, body.dark-mode .km-miniatura { background: #2d2d2d; border-color: #404040; color: #ccc; }
  body.dark-mode .km-msg.do-solicitante .km-balao { background: rgba(0, 166, 90, .12); border-color: rgba(0, 166, 90, .35); }
  body.dark-mode .km-msg.is-internal .km-balao, body.dark-mode .km-resposta.is-internal { background: rgba(243, 156, 18, .14); border-color: rgba(243, 156, 18, .4); }
  body.dark-mode #detalhesTarefaModal .modal-content { background-color: #262626; color: #ccc; }
  body.dark-mode #detalhesTarefaModal .modal-header, body.dark-mode #detalhesTarefaModal .nav-tabs { border-color: #404040; }
  body.dark-mode #detalhesTarefaModal .nav-tabs > li.active > a { background-color: #2d2d2d; border-color: #404040 #404040 transparent; color: #eee; }
  body.dark-mode #detalhesTarefaModal .nav-tabs > li:not(.active) > a:hover { background-color: #2d2d2d; border-color: transparent; }
  body.dark-mode #detalhesTarefaModal .close { color: #ccc; text-shadow: none; }
  body.dark-mode .km-dia, body.dark-mode .km-linha, body.dark-mode .km-paginador { border-color: #404040; }
  body.dark-mode .km-dia span { background: #262626; color: #aaa; }
  body.dark-mode .km-cartao dt, body.dark-mode .km-linha small, body.dark-mode .km-balao-topo small, body.dark-mode .km-timer .inicio-apontamento { color: #aaa; }
</style>
