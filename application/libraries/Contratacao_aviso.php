<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Avisos de uma contratação de produto (controllers/Contratacao.php): notificação interna no sino para os usuários do grupo
 * admin, e-mail para os endereços da equipe (Preferências > Integração) e e-mail para o contato da filial com o assunto, o
 * corpo HTML e os anexos cadastrados no produto. Nenhuma falha daqui desfaz a contratação: tudo é registrado no log.
 */
class Contratacao_aviso
{
    private $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    // Executa os três avisos e devolve o que aconteceu com cada um (para o log e os testes).
    public function enviar($cliente, $produto, $habilitacao, $contratante)
    {
        $resultado = array('notificacao' => false, 'equipe' => 0, 'cliente' => 0);
        try {
            $resultado['notificacao'] = $this->notificar_equipe($cliente, $produto, $habilitacao, $contratante);
        } catch (Throwable $e) {
            log_message('error', 'Contratação: notificação interna falhou: ' . $e->getMessage());
        }
        try {
            $resultado['equipe'] = $this->email_equipe($cliente, $produto, $habilitacao, $contratante);
        } catch (Throwable $e) {
            log_message('error', 'Contratação: e-mail da equipe falhou: ' . $e->getMessage());
        }
        try {
            $resultado['cliente'] = $this->email_cliente($cliente, $produto, $habilitacao, $contratante);
        } catch (Throwable $e) {
            log_message('error', 'Contratação: e-mail do cliente falhou: ' . $e->getMessage());
        }
        return $resultado;
    }

    public function moeda($valor)
    {
        return 'R$ ' . number_format((float) $valor, 2, ',', '.');
    }

    private function data_br($data)
    {
        return date('d/m/Y', strtotime($data));
    }

    // Lista de e-mails válidos de um campo com vários endereços (vírgula, ponto e vírgula ou espaço).
    public function enderecos($texto)
    {
        $validos = array();
        foreach (preg_split('/[\s,;]+/', (string) $texto) as $endereco) {
            $endereco = trim($endereco);
            if ($endereco !== '' && filter_var($endereco, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($endereco), array_map('strtolower', $validos), true)) {
                $validos[] = $endereco;
            }
        }
        return $validos;
    }

    private function emails_da_equipe($empresa_id)
    {
        $this->CI->load->database();
        if (!$this->CI->db->field_exists('email_aviso_contratacao', 'admin_preferences')) {
            return array();
        }
        $linha = $this->CI->db->select('email_aviso_contratacao')->where('empresa_id', (int) $empresa_id)->get('admin_preferences')->row();
        return $linha ? $this->enderecos($linha->email_aviso_contratacao) : array();
    }

    /* ---------------------------------------------------------------------
     * Notificação interna (sino do portal)
     * ------------------------------------------------------------------- */

    private function notificar_equipe($cliente, $produto, $habilitacao, $contratante)
    {
        $db = $this->CI->db;
        $usuarios = $db->query("SELECT DISTINCT ug.user_id
                FROM admin_preferences ap
                JOIN users_groups ug ON ug.group_id = ap.grupo_admin
                JOIN users u ON u.id = ug.user_id AND u.active = 1
                JOIN empresas_users eu ON eu.user_id = u.id AND eu.empresa_id = ap.empresa_id
                WHERE ap.empresa_id = ?", array((int) $cliente->empresa_id))->result();
        if (!$usuarios) {
            return false;
        }
        $titulo = ($habilitacao['renovacao'] ? 'Produto renovado: ' : 'Produto contratado: ') . $produto->nome;
        $texto = $cliente->unidade . ' - ' . $this->moeda($habilitacao['valores']['licenca']) . ' licença, '
            . $this->moeda($habilitacao['valores']['manutencao']) . ' manutenção, ' . $this->moeda($habilitacao['valores']['implantacao'])
            . ' implantação. Vigência ' . $this->data_br($habilitacao['inicio']) . ' a ' . $this->data_br($habilitacao['fim']) . '.';
        $agora = date('Y-m-d H:i:s');
        foreach ($usuarios as $usuario) {
            $db->insert('chamado_notificacao', array(
                'user_id' => (int) $usuario->user_id,
                'empresa_id' => (int) $cliente->empresa_id,
                'chamado_id' => 0,
                'autor_id' => null,
                'tipo' => 'contratacao',
                'titulo' => substr($titulo, 0, 150),
                'texto' => substr($texto, 0, 500),
                'created_at' => $agora,
            ));
        }
        return true;
    }

    /* ---------------------------------------------------------------------
     * E-mail
     * ------------------------------------------------------------------- */

    // PHPMailer pronto com a configuração de e-mail da empresa (a mesma do Chamados); null se não houver como enviar.
    private function mailer($empresa_id)
    {
        $this->CI->load->model('ion_auth_model');
        $this->CI->load->helper('functions_helper');
        $this->CI->load->library('phpmailer_library');
        $linha = $this->CI->ion_auth_model->get_email_config((int) $empresa_id)->row();
        if ($linha && (int) $linha->test === 1) {
            $config = rowToConfigEmail($linha);
            $de_email = $linha->from_email;
            $de_nome = $linha->from_name;
        } else {
            $this->CI->config->load('ion_auth', TRUE);
            $config = $this->CI->config->item('email_config', 'ion_auth');
            $de_email = $this->CI->config->item('admin_email', 'ion_auth');
            $de_nome = $this->CI->config->item('site_title', 'ion_auth');
        }
        if (empty($config['smtp_host'])) {
            return null;
        }
        $mail = $this->CI->phpmailer_library->load();
        $mail->isSMTP();
        $mail->Host = $config['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['smtp_user'];
        $mail->Password = $config['smtp_pass'];
        $mail->SMTPSecure = 'tsl';
        $mail->Port = $config['smtp_port'];
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($de_email, $de_nome);
        $mail->isHTML(true);
        return $mail;
    }

    private function email_equipe($cliente, $produto, $habilitacao, $contratante)
    {
        $destinos = $this->emails_da_equipe($cliente->empresa_id);
        if (!$destinos) {
            return 0;
        }
        $mail = $this->mailer($cliente->empresa_id);
        if (!$mail) {
            return 0;
        }
        $v = $habilitacao['valores'];
        $linhas = array(
            'Cliente' => $cliente->unidade . ($cliente->razao_social ? ' (' . $cliente->razao_social . ')' : ''),
            'CNPJ' => $cliente->cnpj,
            'Produto' => $produto->nome . ($habilitacao['renovacao'] ? ' (renovação)' : ''),
            'Vigência' => $this->data_br($habilitacao['inicio']) . ' a ' . $this->data_br($habilitacao['fim']),
            'Licença' => $this->moeda($v['licenca']),
            'Manutenção (mensal)' => $this->moeda($v['manutencao']),
            'Implantação' => $this->moeda($v['implantacao']),
            'Contratado por' => trim($contratante['nome'] . ' ' . ($contratante['email'] !== '' ? '<' . $contratante['email'] . '>' : '')) ?: 'não informado',
            'E-mail de contato da filial' => $cliente->email !== '' ? $cliente->email : 'NÃO CADASTRADO: o cliente não recebeu o e-mail de contratação',
        );
        $html = '<p style="font-family:Arial,sans-serif;font-size:15px;"><b>Novo produto contratado pelo cliente</b></p><table cellpadding="6" cellspacing="0" style="font-family:Arial,sans-serif;font-size:14px;border-collapse:collapse;">';
        foreach ($linhas as $rotulo => $valor) {
            $html .= '<tr><td style="border-bottom:1px solid #eeeeee;color:#777777;">' . html_escape($rotulo) . '</td><td style="border-bottom:1px solid #eeeeee;"><b>' . html_escape($valor) . '</b></td></tr>';
        }
        $html .= '</table><p style="font-family:Arial,sans-serif;font-size:13px;color:#777777;">O financeiro cobra pelo contrato SAX. A habilitação já está ativa na filial.</p>';

        foreach ($destinos as $destino) {
            $mail->addAddress($destino);
        }
        $mail->Subject = ($habilitacao['renovacao'] ? 'Produto renovado: ' : 'Produto contratado: ') . $produto->nome . ' - ' . $cliente->unidade;
        $mail->Body = $html;
        $enviado = $mail->send();
        if (!$enviado) {
            log_message('error', 'Contratação: e-mail da equipe não enviado: ' . $mail->ErrorInfo);
        }
        return $enviado ? count($destinos) : 0;
    }

    // Marcadores do assunto e do corpo do e-mail do produto. $html: escapa os valores (corpo); assunto vai como texto puro.
    public function marcadores($cliente, $produto, $habilitacao, $contratante, $html)
    {
        $v = $habilitacao['valores'];
        $valores = array(
            '{cliente}' => $cliente->unidade,
            '{razao_social}' => $cliente->razao_social,
            '{produto}' => $produto->nome,
            '{aplicacao}' => $produto->aplicacao,
            '{inicio}' => $this->data_br($habilitacao['inicio']),
            '{fim}' => $this->data_br($habilitacao['fim']),
            '{valor_licenca}' => $this->moeda($v['licenca']),
            '{valor_manutencao}' => $this->moeda($v['manutencao']),
            '{valor_implantacao}' => $this->moeda($v['implantacao']),
            '{contratante}' => $contratante['nome'] !== '' ? $contratante['nome'] : $cliente->unidade,
        );
        if ($html) {
            foreach ($valores as $chave => $valor) {
                $valores[$chave] = html_escape((string) $valor);
            }
        }
        return $valores;
    }

    private function corpo_padrao()
    {
        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#333333;line-height:1.5;">'
            . '<p>Olá, {contratante}!</p>'
            . '<p>Recebemos a contratação do produto <b>{produto}</b> para <b>{cliente}</b>. Ele já está habilitado, com vigência de <b>{inicio}</b> a <b>{fim}</b>.</p>'
            . '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px;">'
            . '<tr><td style="border-bottom:1px solid #eeeeee;color:#777777;">Licença</td><td style="border-bottom:1px solid #eeeeee;"><b>{valor_licenca}</b></td></tr>'
            . '<tr><td style="border-bottom:1px solid #eeeeee;color:#777777;">Manutenção (mensal)</td><td style="border-bottom:1px solid #eeeeee;"><b>{valor_manutencao}</b></td></tr>'
            . '<tr><td style="border-bottom:1px solid #eeeeee;color:#777777;">Implantação</td><td style="border-bottom:1px solid #eeeeee;"><b>{valor_implantacao}</b></td></tr>'
            . '</table>'
            . '<p>Em breve nossa equipe entra em contato para combinar os próximos passos. Qualquer dúvida, é só responder este e-mail.</p>'
            . '<p>Equipe MaestriaTech</p></div>';
    }

    private function email_cliente($cliente, $produto, $habilitacao, $contratante)
    {
        $destinos = $this->enderecos($cliente->email);
        if (!$destinos) {
            log_message('error', 'Contratação: a filial ' . (int) $cliente->id . ' não tem e-mail de contato válido; o e-mail de contratação não foi enviado.');
            return 0;
        }
        $mail = $this->mailer($cliente->empresa_id);
        if (!$mail) {
            return 0;
        }
        $assunto_modelo = trim((string) $produto->email_assunto) !== '' ? $produto->email_assunto : 'Contratação do produto {produto}';
        $corpo_modelo = trim(strip_tags((string) $produto->email_corpo)) !== '' || stripos((string) $produto->email_corpo, '<img') !== false
            ? $produto->email_corpo : $this->corpo_padrao();

        $mail->Subject = strtr($assunto_modelo, $this->marcadores($cliente, $produto, $habilitacao, $contratante, false));
        $mail->Body = strtr($corpo_modelo, $this->marcadores($cliente, $produto, $habilitacao, $contratante, true));
        $mail->AltBody = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/tr|\/div)[^>]*>/i', "\n", $mail->Body)), ENT_QUOTES, 'UTF-8'));
        foreach ($destinos as $destino) {
            $mail->addAddress($destino);
        }
        $equipe = $this->emails_da_equipe($cliente->empresa_id);
        if ($equipe) {
            $mail->addReplyTo($equipe[0]);
        }

        if ($this->CI->db->table_exists('produtos_anexos')) {
            foreach ($this->CI->db->where('id_produto', (int) $produto->id)->order_by('id')->get('produtos_anexos')->result() as $anexo) {
                $caminho = FCPATH . 'upload/produtos_anexos/' . basename($anexo->arquivo);
                if (is_file($caminho)) {
                    $mail->addAttachment($caminho, $anexo->nome_original);
                } else {
                    log_message('error', 'Contratação: anexo ' . (int) $anexo->id . ' do produto ' . (int) $produto->id . ' não encontrado no disco.');
                }
            }
        }
        $enviado = $mail->send();
        if (!$enviado) {
            log_message('error', 'Contratação: e-mail do cliente não enviado: ' . $mail->ErrorInfo);
        }
        return $enviado ? count($destinos) : 0;
    }
}
