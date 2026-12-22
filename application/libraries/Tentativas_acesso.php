<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tentativas de acesso com senha errada (tabela login_attempts) da equipe MaestriaTech e a limpeza delas.
 *
 * O login web conta as tentativas por e-mail E IP (Ion_auth: 5 erros, 1 hora). No "Acesso restrito" do MaestriaTech ERP isso não
 * basta: ele dá acesso total a todas as empresas, e trocar de IP zeraria a contagem. Aqui a contagem é só por e-mail,
 * de qualquer IP, com os mesmos limites do config/ion_auth.php (maximum_login_attempts e lockout_time).
 * Usam: Maestriaerp_app::empresas() e login(), e a limpeza no perfil do usuário (Users::profile).
 */
class Tentativas_acesso {

    // Equipe MaestriaTech: empresa 1 (users_groups → groups)
    const EMPRESA_EQUIPE = 1;
    // Grupos da MaestriaTech com o "Acesso restrito" do MaestriaTech ERP
    private static $grupos_restrito = array(
        1, // admin
        2, // franqueadora_suporte
        3, // desenvolvedor
    );
    // Grupos que veem e limpam as tentativas, reconhecidos pelo nome na empresa da sessão (o suporte não)
    private static $nomes_limpar = array('admin', 'administrador', 'supervisor', 'desenvolvedor');

    private $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->database();
        $this->CI->config->load('ion_auth', TRUE);
    }

    /** O usuário é da equipe MaestriaTech com acesso restrito (grupos_restrito)? Quem chama confere se está ativo. */
    public function equipe_restrita($user_id)
    {
        return $this->no_grupo_da_equipe($user_id, self::$grupos_restrito);
    }

    /**
     * Quem vê e limpa as tentativas do usuário $alvo_id: admin, Supervisor e Desenvolvedor da empresa da sessão. Para
     * alguém da equipe MaestriaTech, só esses grupos da própria MaestriaTech (o supervisor de um cliente não libera o acesso restrito).
     */
    public function pode_limpar($user_id, $empresa_id, $alvo_id)
    {
        $user_id = (int) $user_id;
        $empresa_id = (int) $empresa_id;
        if ($user_id <= 0 || $empresa_id <= 0) {
            return false;
        }
        if ($empresa_id !== self::EMPRESA_EQUIPE && $this->equipe_restrita($alvo_id)) {
            return false;
        }
        return (bool) $this->CI->db->query("SELECT 1
                FROM users_groups ug
                JOIN `groups` g ON g.id = ug.group_id
                WHERE ug.user_id = ? AND g.empresa_id = ? AND LOWER(TRIM(g.name)) IN ?
                LIMIT 1",
            array($user_id, $empresa_id, self::$nomes_limpar))->row();
    }

    /** Minutos que faltam para liberar o e-mail; 0 quando não está bloqueado. */
    public function minutos_bloqueado($email)
    {
        $limite = (int) $this->CI->config->item('maximum_login_attempts', 'ion_auth');
        $segundos = (int) $this->CI->config->item('lockout_time', 'ion_auth');
        if ($limite <= 0 || $segundos <= 0) {
            return 0;
        }
        // A tentativa que completa o limite, da mais nova para a mais antiga: quando ela vence, o acesso volta
        $linha = $this->CI->db->query("SELECT `time` AS momento FROM login_attempts
                WHERE login = ? AND `time` > ? ORDER BY `time` DESC, id DESC LIMIT 1 OFFSET " . ($limite - 1),
            array((string) $email, time() - $segundos))->row();
        return $linha ? max(1, (int) ceil(((int) $linha->momento + $segundos - time()) / 60)) : 0;
    }

    public function registrar($email)
    {
        $this->CI->db->insert('login_attempts', array(
            'ip_address' => $this->CI->input->ip_address(),
            'login' => (string) $email,
            'time' => time(),
        ));
    }

    /** Apaga as tentativas só deste e-mail, de qualquer IP. */
    public function limpar($email)
    {
        $this->CI->db->where('login', (string) $email)->delete('login_attempts');
    }

    /**
     * Uma conferência de senha por vez para o mesmo e-mail: sem a trava, várias requisições juntas passariam pela
     * contagem antes de a primeira gravar o erro. Devolve false se não conseguiu a vez em 5 segundos.
     */
    public function travar($email)
    {
        $linha = $this->CI->db->query('SELECT GET_LOCK(?, 5) AS ok', array($this->nome_trava($email)))->row();
        return $linha && (int) $linha->ok === 1;
    }

    public function liberar($email)
    {
        $this->CI->db->query('SELECT RELEASE_LOCK(?) AS ok', array($this->nome_trava($email)));
    }

    /** Aviso do bloqueio, mostrado também na tela do Acesso restrito do MaestriaTech ERP. */
    public static function aviso($minutos)
    {
        return 'Muitas tentativas com senha errada. O acesso está bloqueado por mais ' . (int) $minutos . ' minuto(s). '
            . 'Para liberar antes, peça a um admin, Supervisor ou Desenvolvedor para limpar as tentativas no seu perfil do portal MaestriaTech.';
    }

    private function nome_trava($email)
    {
        return 'tentativas_acesso:' . md5(strtolower(trim((string) $email)));
    }

    private function no_grupo_da_equipe($user_id, $grupos)
    {
        return (bool) $this->CI->db->query("SELECT 1
                FROM users_groups ug
                JOIN `groups` g ON g.id = ug.group_id
                WHERE ug.user_id = ? AND g.empresa_id = ? AND g.id IN ?
                    AND EXISTS (SELECT 1 FROM empresas_users eu WHERE eu.user_id = ug.user_id AND eu.empresa_id = g.empresa_id)
                LIMIT 1",
            array((int) $user_id, self::EMPRESA_EQUIPE, $grupos))->row();
    }
}
