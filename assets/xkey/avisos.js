/**
 * Avisos do sistema em SweetAlert2, no lugar do alert() do navegador.
 *
 * avisoSwal('Selecione um usuário.');                 // aviso (padrão)
 * avisoSwal('Não foi possível salvar.', 'error');     // falha
 * avisoSwal('Registro salvo.', 'success');            // sucesso
 *
 * O texto entra como texto puro (nunca como HTML) e respeita as quebras de linha (\n).
 * Diferente do alert(), não para a execução: o que precisa esperar o OK vai no .then() do retorno.
 */
(function(window) {
    var TITULOS = { success: 'Tudo certo', error: 'Não foi possível concluir', warning: 'Atenção', info: 'Informação' };

    window.avisoSwal = function(texto, tipo, titulo) {
        tipo = TITULOS[tipo] ? tipo : 'warning';
        texto = texto ? String(texto) : 'Não foi possível concluir a operação. Tente novamente.';

        // SweetAlert2 não carregou (CDN fora do ar): o aviso não pode se perder
        if (!window.Swal) {
            window.alert(texto);
            return Promise.resolve();
        }

        // O modal do Bootstrap 3 puxa o foco de volta para ele: sem isto, o Esc fecharia o modal e não o aviso
        if (window.jQuery) { window.jQuery(document).off('focusin.bs.modal'); }

        return window.Swal.fire({
            icon: tipo,
            title: titulo || TITULOS[tipo],
            text: texto,
            confirmButtonText: 'OK',
            confirmButtonColor: '#3c8dbc',
            heightAuto: false,
            customClass: { container: 'aviso-swal' }
        });
    };

    // Erro interno das tabelas (DataTables), que por padrão também sai no alert() do navegador
    if (window.jQuery && window.jQuery.fn.dataTable) {
        window.jQuery.fn.dataTable.ext.errMode = function(settings, codigo, mensagem) {
            window.avisoSwal(mensagem, 'error');
        };
    }
})(window);
