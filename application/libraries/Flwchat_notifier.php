<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Envia modelos de mensagem aprovados pela Meta pelo canal oficial do FLW Chat.
 */
class Flwchat_notifier {

    // A Meta recusa variáveis com quebra de linha, tabulação ou mais de 4 espaços seguidos.
    const MAX_PARAM_LENGTH = 250;

    // Atendimento iniciado mais de 5 minutos antes da mensagem já existia: não foi este envio que o abriu.
    const SESSION_TOLERANCE = 300;

    private $url;
    private $core_url;
    private $token;
    private $canal;
    private $last_error = '';
    private $last_message_id = '';
    private $last_session_id = '';
    private $last_message_time = 0;
    private $last_session_result = '';

    public function __construct()
    {
        $CI =& get_instance();
        $CI->config->load('flwchat', true);
        $this->url = rtrim($CI->config->item('flwchat_url', 'flwchat'), '/');
        // Contatos ficam em /core, no mesmo endereço do /chat.
        $this->core_url = preg_replace('#/chat$#', '', $this->url) . '/core';
        $this->token = $CI->config->item('flwchat_token', 'flwchat');
        $this->canal = preg_replace('/\D/', '', $CI->config->item('flwchat_canal', 'flwchat'));
    }

    public function is_configured()
    {
        return $this->token !== '' && $this->canal !== '';
    }

    public function last_error()
    {
        return $this->last_error;
    }

    public function last_message_id()
    {
        return $this->last_message_id;
    }

    /** O que aconteceu com o atendimento no último send_template_and_close(), para o registro no chamado. */
    public function last_session_result()
    {
        return $this->last_session_result;
    }

    /**
     * Converte o celular cadastrado para 55 + DDD + número. Retorna '' se não for um celular válido.
     */
    public static function normalize_phone($phone)
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        $digits = ltrim($digits, '0');
        if (strlen($digits) === 10 || strlen($digits) === 11) {
            $digits = '55' . $digits;
        }
        if (strlen($digits) < 12 || strlen($digits) > 13 || substr($digits, 0, 2) !== '55') {
            return '';
        }
        return $digits;
    }

    public static function clean_param($value)
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
        if (mb_strlen($value, 'UTF-8') > self::MAX_PARAM_LENGTH) {
            $value = rtrim(mb_substr($value, 0, self::MAX_PARAM_LENGTH - 1, 'UTF-8')) . '…';
        }
        return $value !== '' ? $value : '-';
    }

    /**
     * @param string $to         Celular já normalizado (normalize_phone).
     * @param string $template_id Id do modelo no FLW Chat.
     * @param array  $parameters  Variáveis do modelo, com a chave igual ao nome no FLW Chat (ex.: [NOME]).
     */
    public function send_template($to, $template_id, $parameters, $sender_id = null)
    {
        $this->last_error = '';
        $this->last_message_id = '';
        $this->last_session_id = '';
        $this->last_message_time = time();
        if (!$this->is_configured() || $template_id === '') {
            $this->last_error = 'Integração com o WhatsApp não configurada.';
            return false;
        }

        $clean = array();
        foreach ($parameters as $name => $value) {
            $clean[$name] = self::clean_param($value);
        }
        $payload = array(
            'to' => $to,
            'from' => $this->canal,
            'templateId' => $template_id,
            'parameters' => $clean,
        );
        if ($sender_id !== null) {
            $payload['senderId'] = (string) $sender_id;
        }

        list($status, $response, $body, $curl_error) = $this->request('POST', $this->url . '/v1/send/template', $payload, 15);

        if ($body === false) {
            $this->last_error = 'Falha de conexão com o FLW Chat: ' . $curl_error;
            return false;
        }

        if ($status < 200 || $status >= 300) {
            $detail = '';
            if (is_array($response)) {
                foreach (array('detail', 'title', 'text', 'error') as $key) {
                    if (!empty($response[$key]) && is_string($response[$key])) {
                        $detail = $response[$key];
                        break;
                    }
                }
            }
            $this->last_error = 'FLW Chat respondeu HTTP ' . $status . ': ' . ($detail !== '' ? $detail : substr((string) $body, 0, 300));
            return false;
        }
        if (is_array($response) && isset($response['status']) && $response['status'] === 'FAILED') {
            $this->last_error = 'FLW Chat recusou a mensagem: ' .
                (!empty($response['failedReason']) ? $response['failedReason'] : 'motivo não informado');
            return false;
        }

        $this->last_message_id = is_array($response) && !empty($response['id']) ? $response['id'] : '';
        $this->last_session_id = is_array($response) && !empty($response['sessionId']) ? $response['sessionId'] : '';
        $created = is_array($response) && !empty($response['createdAt']) ? strtotime($response['createdAt']) : false;
        if ($created) {
            $this->last_message_time = $created;
        }
        return true;
    }

    /**
     * Envia o modelo cuidando do atendimento (conversa) do contato:
     * - com atendimento aberto, a mensagem entra nele e ele continua aberto, com quem está atendendo;
     * - sem atendimento aberto, o envio inicia um, que é concluído em seguida.
     * Na dúvida (consulta indisponível), envia e não conclui, para nunca encerrar a conversa de um atendente.
     * O retorno é só o do envio; o que houve com o atendimento fica em last_session_result().
     */
    public function send_template_and_close($to, $template_id, $parameters, $sender_id = null)
    {
        $this->last_session_result = '';
        $open = $this->is_configured() && $template_id !== '' ? $this->open_sessions($to) : array();
        if (!$this->send_template($to, $template_id, $parameters, $sender_id)) {
            return false;
        }
        if ($open === null) {
            $this->last_session_result = 'O atendimento não foi concluído: não foi possível consultar no XKEYchat se já havia um aberto.';
            return true;
        }

        $session_id = $this->sent_session_id();
        if ($session_id === '') {
            $this->last_session_result = 'O atendimento não foi concluído: o XKEYchat não informou em qual atendimento a mensagem entrou.';
        } elseif (in_array($session_id, $open, true)) {
            $this->last_session_result = 'O atendimento que já estava aberto continua aberto.';
        } else {
            $this->last_session_result = $this->close_session($session_id);
        }
        return true;
    }

    /**
     * Ids dos atendimentos não concluídos do contato. Contato inexistente = nenhum. null = não deu para consultar.
     */
    private function open_sessions($phone)
    {
        list($status, $contact) = $this->request('GET', $this->core_url . '/v1/contact/phonenumber/' . rawurlencode($phone));
        if ($status < 200 || $status >= 300) {
            // Contato inexistente vem como HTTP 500 com o texto "Contato não encontrado".
            $text = is_array($contact) && isset($contact['text']) && is_string($contact['text']) ? $contact['text'] : '';
            if ($status === 404 || mb_stripos($text, 'contato não encontrado', 0, 'UTF-8') !== false) {
                return array();
            }
            log_message('error', 'FLW Chat: consulta do contato respondeu HTTP ' . $status);
            return null;
        }
        if (!is_array($contact) || empty($contact['id'])) {
            return $status === 204 ? array() : null;
        }

        list($status, $page) = $this->request('GET', $this->url . '/v2/session?PageSize=100&ContactId=' . rawurlencode($contact['id']) .
            '&Status=STARTED&Status=PENDING&Status=IN_PROGRESS&Status=HIDDEN');
        if ($status < 200 || $status >= 300 || !is_array($page) || !isset($page['items']) || !is_array($page['items'])) {
            log_message('error', 'FLW Chat: consulta dos atendimentos respondeu HTTP ' . $status);
            return null;
        }
        $ids = array();
        foreach ($page['items'] as $session) {
            if (!empty($session['id']) && (!isset($session['status']) || $session['status'] !== 'COMPLETED')) {
                $ids[] = $session['id'];
            }
        }
        return $ids;
    }

    /** Atendimento em que a mensagem entrou: na resposta do envio ou, quando ela ainda não traz, na própria mensagem. */
    private function sent_session_id()
    {
        for ($try = 0; $this->last_session_id === '' && $this->last_message_id !== '' && $try < 3; $try++) {
            usleep(700000);
            list($status, $message) = $this->request('GET', $this->url . '/v1/message/' . rawurlencode($this->last_message_id));
            if ($status >= 200 && $status < 300 && is_array($message) && !empty($message['sessionId'])) {
                $this->last_session_id = $message['sessionId'];
            }
        }
        return $this->last_session_id;
    }

    /** Conclui o atendimento aberto pelo envio, sem pesquisa de satisfação, e devolve o texto do resultado. */
    private function close_session($session_id)
    {
        $url = '/session/' . rawurlencode($session_id);
        list($status, $session) = $this->request('GET', $this->url . '/v2' . $url);
        if ($status < 200 || $status >= 300 || !is_array($session)) {
            log_message('error', 'FLW Chat: consulta do atendimento respondeu HTTP ' . $status);
            return 'O atendimento não foi concluído: não foi possível consultá-lo no XKEYchat.';
        }
        if (isset($session['status']) && $session['status'] === 'COMPLETED') {
            return 'Atendimento concluído.';
        }
        $start = !empty($session['startAt']) ? strtotime($session['startAt']) : 0;
        if ($start && $start < $this->last_message_time - self::SESSION_TOLERANCE) {
            return 'O atendimento que já estava aberto continua aberto.';
        }
        $last_in = !empty($session['lastMessageIn']) ? strtotime($session['lastMessageIn']) : 0;
        if ($last_in && $last_in >= $start) {
            return 'O atendimento não foi concluído: o cliente já escreveu nele.';
        }

        // A resposta do cliente depois da conclusão abre um atendimento novo.
        list($status) = $this->request('PUT', $this->url . '/v1' . $url . '/complete', array(
            'reactivateOnNewMessage' => false,
            'stopBotInExecution' => true,
            'csatSurveyRule' => 'NEVER',
        ));
        if ($status < 200 || $status >= 300) {
            log_message('error', 'FLW Chat: conclusão do atendimento respondeu HTTP ' . $status);
            return 'O atendimento não foi concluído: o XKEYchat respondeu HTTP ' . $status . '.';
        }
        return 'Atendimento concluído.';
    }

    /** @return array status HTTP (0 = sem resposta), JSON decodificado, corpo (false = falha de conexão) e erro da conexão. */
    private function request($method, $url, $payload = null, $timeout = 8)
    {
        $headers = array('Authorization: Bearer ' . $this->token, 'Accept: application/json');
        $options = array(
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
        );
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($payload);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        $curl = curl_init($url);
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        return array($body === false ? 0 : $status, $body === false ? null : json_decode($body, true), $body, $error);
    }
}
