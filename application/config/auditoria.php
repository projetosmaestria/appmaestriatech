<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Log de auditoria automático (application/core/Auditoria_registro.php).
|
| Toda inclusão, alteração e exclusão feita pelo Query Builder com usuário logado vai para a tela Auditoria, campo a
| campo. Aqui ficam só os ajustes de apresentação; tabela que não está em 'tabelas' é registrada do mesmo jeito, com o
| nome do campo traduzido por 'palavras' (descricao_curta → Descrição curta).
|
| Campo em 'campos':
|   'titulo' => 'Título'                              rótulo, valor formatado automaticamente
|   'status_id' => array('Status', 'chamado_status.descricao')   mostra o nome do registro relacionado (id → coluna)
|   'responsavel_id' => array('Responsável', 'usuario')          nome do usuário
|   'interessados' => array('Interessados', 'usuarios_serial')    lista serializada de ids de usuário
|   'interno' => array('Interno', 'sim_nao') | array('Senha', 'oculto') | array('Texto', 'html')
| 'nome' é como o registro aparece ("Chamado #123"), 'descritor' o campo que o identifica ("(Erro na nota)") e
| 'pai' o registro a que ele pertence ("Diálogo #9 em Chamado #123").
*/
$config['auditoria'] = array(

    // Tabelas técnicas (sessão, leitura, filas, notificações) e o próprio log.
    'ignorar_tabelas' => array(
        'auditorias', 'cad_clie_auditoria', 'ci_sessions', 'login_attempts',
        'chamado_notificacao', '_notificacoes', '_notificacao_leitura', 'novidades_leituras',
        'iugu_fila_execucao', 'kanban_discord_envio', 'envios_sms', 'sincronizacao_status',
        'aluno_device', 'aluno_device_historico', 'chamado_commit_git', 'kanban_tarefa_hist',
        // Cópia do cartão do kanban por usuário: refeita a cada gravação do chamado (o cartão em si é kanban_tarefa).
        'kanban_tarefa_user',
        'log_controle', '_log', 'open_finance_transacoes',
        // Log técnico do Open Finance e hashes vistos na TecnoSpeed (a troca do hash aparece em open_finance_contas)
        'open_finance_logs', 'open_finance_contas_hashes',
    ),
    // Mensagens: conversa privada (só os participantes podem ler) e muitas gravações de leitura/digitando.
    'ignorar_prefixos' => array('mensagem'),

    // Campos que mudam sozinhos ou não interessam em nenhuma tabela.
    'ignorar_campos' => array(
        'modified', 'updated_at', 'data_atualizacao', 'atualizado_por', 'last_login', 'ip_address',
        'salt', 'remember_code', 'activation_code', 'forgotten_password_code', 'forgotten_password_time',
    ),
    // Registrados só como "(alterado, valor não exibido)".
    'campos_ocultos' => '/senha|password|secret|token|api_key|apikey|chave_privada|client_secret/i',
    // Campos *_id que guardam um usuário (users.id), em qualquer tabela.
    'campos_usuario' => array(
        'user_id', 'responsavel_id', 'dono_id', 'desenvolvedor_id', 'autor_id', 'criado_por', 'usuario_id',
        'responsavel_conclusao',
    ),

    'palavras' => array(
        'descricao' => 'descrição', 'titulo' => 'título', 'observacao' => 'observação', 'obs' => 'observação',
        'inicio' => 'início', 'termino' => 'término', 'conclusao' => 'conclusão', 'responsavel' => 'responsável',
        'usuario' => 'usuário', 'user' => 'usuário', 'situacao' => 'situação', 'numero' => 'número',
        'endereco' => 'endereço', 'telefone1' => 'telefone 1', 'telefone2' => 'telefone 2', 'razao' => 'razão',
        'codigo' => 'código', 'cod' => 'código', 'periodo' => 'período', 'previsao' => 'previsão',
        'prevista' => 'prevista', 'previstas' => 'previstas', 'servico' => 'serviço', 'catalogoservico' => 'tipo de serviço',
        'modulo' => 'módulo', 'nivel' => 'nível', 'unidade' => 'unidade', 'empresa' => 'empresa', 'grupo' => 'grupo',
        'group' => 'grupo', 'acao' => 'ação', 'opcao' => 'opção', 'mes' => 'mês', 'ultimo' => 'último',
        'ultima' => 'última', 'proximo' => 'próximo', 'historico' => 'histórico', 'comentario' => 'comentário',
        'avaliacao' => 'avaliação', 'pergunta' => 'pergunta', 'esforco' => 'esforço', 'reincidencia' => 'reincidência',
        'informacao' => 'informação', 'conteudo' => 'conteúdo', 'midia' => 'mídia', 'padrao' => 'padrão',
        'active' => 'ativo', 'actived' => 'ativo', 'first' => 'nome', 'last' => 'sobrenome', 'name' => 'nome',
        'created' => 'criado em', 'on' => '', 'cobrar' => 'cobrar', 'hora' => 'hora',
    ),

    'tabelas' => array(
        'chamado' => array(
            'nome' => 'Chamado',
            'descritor' => 'titulo',
            'campos' => array(
                'titulo' => 'Título',
                'descricao' => array('Descrição', 'html'),
                'resposta' => 'Resposta',
                'protocolo' => 'Protocolo',
                'status_id' => array('Status', 'chamado_status.descricao'),
                'prioridade_id' => array('Prioridade', 'chamado_prioridade.descricao'),
                'unidade_id' => array('Cliente (unidade)', 'unidades.unidade'),
                'produto_id' => array('Produto', 'produtos.nome'),
                'modulo_id' => array('Módulo', 'modulos.nome'),
                'categoria_id' => array('Categoria', 'modulos_categoria.nome'),
                'catalogoservico_id' => array('Tipo de serviço', 'catalogo_servico.descricao'),
                'nivel_id' => array('Nível', 'nivel.descricao'),
                'plano_acao' => array('Plano de ação', 'plano_acao.desc'),
                'referencia_id' => array('Chamado de referência', 'chamado.titulo'),
                'dono_id' => array('Solicitante', 'usuario'),
                'responsavel_id' => array('Responsável', 'usuario'),
                'desenvolvedor_id' => array('Desenvolvedor', 'usuario'),
                'interessados' => array('Interessados', 'usuarios_serial'),
                'horas' => 'Horas',
                'horas_prevista' => 'Horas previstas',
                'reincidencia' => array('Reincidência', 'sim_nao'),
                'cobrar_por_hora' => array('Cobrar por hora', 'sim_nao'),
                'data_inicio' => 'Data de início',
                'data_prazo' => 'Prazo',
                'data_finalizacao' => 'Data de finalização',
                'created' => 'Aberto em',
                'contrato_sax' => 'Contrato SAX',
            ),
            'ignorar' => array('hash'),
        ),
        'chamado_dialogo' => array(
            'nome' => 'Diálogo',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'descricao' => array('Texto', 'html'),
                'responsavel_id' => array('Autor', 'usuario'),
                'interno' => array('Interno', 'sim_nao'),
                'retrabalho' => array('Retrabalho', 'sim_nao'),
                'data_envio' => 'Enviado em',
                'chamado_id' => 'Chamado',
            ),
            'ignorar' => array('data_leitura'),
        ),
        'chamado_anexo' => array(
            'nome' => 'Anexo',
            'descritor' => 'anexo',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'descricao' => array('Descrição', 'html'),
                'anexo' => 'Arquivo',
                'responsavel_id' => array('Enviado por', 'usuario'),
                'interno' => array('Interno', 'sim_nao'),
                'created' => 'Enviado em',
                'chamado_id' => 'Chamado',
            ),
        ),
        'chamado_apontamento' => array(
            'nome' => 'Apontamento de horas',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'user_id' => array('Usuário', 'usuario'),
                'data' => 'Data',
                'hora_inicio' => 'Hora de início',
                'hora_termino' => 'Hora de término',
                'esforco' => 'Esforço',
                'observacao' => array('Observação', 'html'),
                'created_at' => 'Lançado em',
                'chamado_id' => 'Chamado',
            ),
        ),
        'chamado_reagendamento' => array(
            'nome' => 'Reagendamento',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'user_id' => array('Usuário', 'usuario'),
                'data_prazo_de' => 'Prazo anterior',
                'data_prazo_para' => 'Novo prazo',
                'created' => 'Reagendado em',
                'chamado_id' => 'Chamado',
            ),
        ),
        'chamado_avaliacao' => array(
            'nome' => 'Avaliação',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'user_id' => array('Usuário', 'usuario'),
                'pergunta_id' => array('Pergunta', 'avaliacao_pergunta.descricao'),
                'resposta' => 'Nota',
                'created' => 'Avaliado em',
                'chamado_id' => 'Chamado',
            ),
        ),
        'chamados_checklists_etapas' => array(
            'nome' => 'Etapa do checklist',
            'descritor' => 'nome',
            'pai' => array('chamado_id', 'chamado'),
            'campos' => array(
                'nome' => 'Nome',
                'descricao' => array('Descrição', 'html'),
                'data_inicio' => 'Data de início',
                'data_prazo' => 'Prazo',
                'responsavel' => 'Responsável',
                'concluida' => array('Concluída', 'sim_nao'),
                'data_conclusao' => 'Concluída em',
                'responsavel_conclusao' => array('Concluída por', 'usuario'),
                'horas_previstas' => 'Horas previstas',
                'status' => array('Ativa', 'sim_nao'),
                'data_criacao' => 'Criada em',
                'chamado_id' => 'Chamado',
            ),
            'ignorar' => array('ordem'),
        ),
        'kanban_tarefa' => array(
            'nome' => 'Tarefa do kanban',
            'pai' => array('tarefa', 'chamado'),
            'campos' => array(
                'quadro' => array('Quadro', 'kanban_quadro.nome'),
                'coluna' => array('Coluna', 'kanban_quadro_coluna.nome'),
                'tarefa' => 'Chamado',
            ),
            'ignorar' => array('ordem'),
        ),
        'users' => array(
            'nome' => 'Usuário',
            'descritor' => 'email',
            'campos' => array(
                'first_name' => 'Nome',
                'last_name' => 'Sobrenome',
                'email' => 'E-mail',
                'username' => 'Login',
                'password' => array('Senha', 'oculto'),
                'active' => array('Ativo', 'sim_nao'),
                'cod_externo' => 'Código externo',
                'foto' => 'Foto',
                'is_bot' => array('Usuário de sistema', 'sim_nao'),
                'suporte_ativo' => array('Suporte ativo', 'sim_nao'),
                'created_on' => 'Criado em',
                'password_updated' => 'Senha alterada em',
            ),
            'ignorar' => array('created_on'),
        ),
        'groups' => array(
            'nome' => 'Grupo',
            'descritor' => 'name',
            'campos' => array(
                'name' => 'Nome',
                'description' => 'Descrição',
                'permissoes' => 'Permissões',
                'bgcolor' => 'Cor',
                'limited' => array('Limitado', 'sim_nao'),
                'empresa_id' => array('Empresa', 'empresas.nome'),
            ),
        ),
        'users_groups' => array(
            'nome' => 'Grupo do usuário',
            'campos' => array(
                'user_id' => array('Usuário', 'usuario'),
                'group_id' => array('Grupo', 'groups.name'),
            ),
        ),
        'user_unidade' => array(
            'nome' => 'Cliente (unidade) do usuário',
            'campos' => array(
                'user_id' => array('Usuário', 'usuario'),
                'unidade_id' => array('Cliente (unidade)', 'unidades.unidade'),
            ),
        ),
        'unidades' => array(
            'nome' => 'Cliente (unidade)',
            'descritor' => 'unidade',
            'campos' => array(
                'unidade' => 'Nome',
                'razao_social' => 'Razão social',
                'cnpj' => 'CNPJ',
                'cpf' => 'CPF',
                'rg' => 'RG',
                'email' => 'E-mail',
                'actived' => array('Ativo', 'sim_nao'),
            ),
        ),
        'plano_acao' => array(
            'nome' => 'Plano de ação',
            'descritor' => 'desc',
            'campos' => array(
                'desc' => 'Nome',
                'txt' => array('Descrição', 'html'),
                'responsavel' => array('Responsável', 'usuario'),
                'unidade_id' => array('Cliente (unidade)', 'unidades.unidade'),
            ),
        ),
    ),
);
