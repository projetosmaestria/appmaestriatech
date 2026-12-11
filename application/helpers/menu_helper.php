<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if ( ! function_exists('active_link_controller'))
{
    function active_link_controller($controller)
    {
        $CI    =& get_instance();
        $class = $CI->router->fetch_class();

        return ($class == $controller) ? 'active' : NULL;
    }
}


if ( ! function_exists('active_link_function'))
{
    function active_link_function($controller)
    {
        $CI    =& get_instance();
        $class = $CI->router->fetch_method();

        return ($class == $controller) ? 'active' : NULL;
    }
}

if ( ! function_exists('construirMenuSidebar'))
{
    function construirMenuSidebar(array $menus, array &$menuFinal, $menuSuperiorId, $nivel = 0)
    {
        foreach ($menus as $menu) {
            if ($menu['pai_id'] == $menuSuperiorId) {
                $menuFinal[] = $menu;
            }
        }

        $nivel++;
     
        for ($i = 0; $i < count($menuFinal); $i++) {
            $menuFinal[$i]['sub_menus'] = [];
            $menuFinal[$i]['nivel'] = $nivel;
     
            construirMenuSidebar($menus, $menuFinal[$i]['sub_menus'], $menuFinal[$i]['id'], $nivel);
        }
    }
    
}

if ( ! function_exists('adicionarSubmenusKanban'))
{
    function adicionarSubmenusKanban(array &$menus)
    {
        foreach ($menus as $index => $menu) {
            if (strtolower(isset($menu['controlador']) ? $menu['controlador'] : '') !== 'kanban' ||
                (isset($menu['metodo']) ? $menu['metodo'] : '') !== 'index') {
                continue;
            }

            if (!isset($menus[$index]['sub_menus']) || !is_array($menus[$index]['sub_menus'])) {
                $menus[$index]['sub_menus'] = array();
            }

            $routes = array();
            foreach ($menus[$index]['sub_menus'] as $submenu) {
                $routes[] = strtolower(isset($submenu['controlador']) ? $submenu['controlador'] : '') . '/' .
                    strtolower(isset($submenu['metodo']) ? $submenu['metodo'] : '');
            }

            $submenu_defaults = array(
                'pai_id' => $menus[$index]['id'],
                'tipo' => $menus[$index]['tipo'],
                'ativo' => 1,
                'sub_menus' => array(),
                'nivel' => 2,
            );

            if (!in_array('kanban/index', $routes, true)) {
                $menus[$index]['sub_menus'][] = array_merge($submenu_defaults, array(
                    'id' => 'kanban-board',
                    'nome' => lang('menu_kanban_board'),
                    'icon_class' => '',
                    'controlador' => 'kanban',
                    'metodo' => 'index',
                    'order' => 1,
                ));
            }

            if (!in_array('kanban/planejamento', $routes, true)) {
                $menus[$index]['sub_menus'][] = array_merge($submenu_defaults, array(
                    'id' => 'kanban-planejamento',
                    'nome' => lang('menu_kanban_planejamento'),
                    'icon_class' => '',
                    'controlador' => 'kanban',
                    'metodo' => 'planejamento',
                    'order' => 2,
                ));
            }
            return;
        }
    }
}

if ( ! function_exists('getHtmlSidebar'))
{
    function getHtmlSidebar($menu, $pai_id = null, $permissoes = null){
        $CI =& get_instance();
        $is_admin = (isset($CI->ion_auth) && method_exists($CI->ion_auth, 'is_admin')) ? $CI->ion_auth->is_admin() : false;

        $has_access = false;
        if ($is_admin) {
            $has_access = true;
        } else {
            if (isset($menu["nivel"]) && $menu["nivel"] == 1) {
                $has_access = hasMenu($menu, $permissoes);
            } else {
                $ctrl = isset($menu['controlador']) ? $menu['controlador'] : '';
                $ctrl_lower = strtolower($ctrl);
                $metodo = isset($menu['metodo']) ? $menu['metodo'] : '';

                $perm_controlador = null;
                if (is_array($permissoes)) {
                    if (isset($permissoes[$ctrl]) && is_array($permissoes[$ctrl])) {
                        $perm_controlador = $permissoes[$ctrl];
                    } elseif (isset($permissoes[$ctrl_lower]) && is_array($permissoes[$ctrl_lower])) {
                        $perm_controlador = $permissoes[$ctrl_lower];
                    }
                }

                $has_method_permission = $perm_controlador !== null &&
                    !empty($metodo) &&
                    in_array($metodo, $perm_controlador);
                if ($ctrl_lower === 'kanban' && $metodo === 'planejamento' &&
                    $perm_controlador !== null && in_array('index', $perm_controlador)) {
                    $has_method_permission = true;
                }

                if ($has_method_permission) {
                    $has_access = true;
                } elseif (!empty($menu['sub_menus'])) {
                    $has_access = hasMenu($menu['sub_menus'], $permissoes, true);
                }
            }
        }

        // Mensagens: quem vê o menu são os grupos liberados nas Preferências (vale também para o admin).
        if (isset($menu['controlador']) && strtolower($menu['controlador']) === 'mensagens') {
            $CI->load->model('mensagens_model');
            $has_access = $CI->mensagens_model->tem_acesso($CI->session->userdata('user_id'), $CI->session->userdata('empresa_id'));
        }

        // Open Finance do cliente: aparece para quem está vinculado a uma empresa com a habilitação vigente do
        // SAX - OpenFinance (Habilitações > Produtos), sem permissão de grupo, e para admin, suporte, desenvolvedor, financeiro
        // e supervisor (Open_finance_contas_model::pode_acessar, a mesma regra de Extrato_bancario::pode).
        if (isset($menu['controlador']) && strtolower($menu['controlador']) === 'extrato_bancario') {
            $CI->load->model('open_finance_contas_model', 'of_contas');
            $has_access = (int) $CI->session->userdata('empresa_id') === ID_EMPRESA_OPEN_FINANCE
                && $CI->of_contas->pode_acessar((int) $CI->session->userdata('user_id'), $is_admin);
        }

        $html = "";
        if ($has_access) {
            $tem_submenus = !empty($menu['sub_menus']) && is_array($menu['sub_menus']);
            $html_sub = '';

            if ($tem_submenus) {
                foreach ($menu['sub_menus'] as $sub) {
                    $html_sub .= getHtmlSidebar($sub, $pai_id, $permissoes);
                }

                // Se for menu pai (nivel 1) e nenhum submenu gerou HTML e o pai não tiver rota direta própria, oculta o container
                if (isset($menu["nivel"]) && $menu["nivel"] == 1 && empty($html_sub) && (empty($menu['controlador']) || $menu['controlador'] == '#' || empty($menu['metodo']) || $menu['metodo'] == '#')) {
                    return '';
                }
            }

            $html = '<li><a href="';
            if (!$tem_submenus) {
                $html .= site_url($menu['controlador'] . '/' . $menu['metodo']);
            } else {
                $html .= '#';
            }
            $html .= '" id="' . $menu['id'] . '"';
            if ($pai_id == $menu['id']) {
                $html .= ' class="selectedMenuPai"';
            }
            $html .= '>';
            if (!empty($menu['icon_class'])) {
                $html .= $menu['icon_class'] . ' ';
            }
            $html .= '<span>' . $menu['nome'] . '</span>';
            if ($tem_submenus) {
                $html .= '<span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span>';
            }
            $html .= '</a>';
            if ($tem_submenus && !empty($html_sub)) {
                $html .= '<ul class="treeview-menu">';
                $html .= $html_sub;
                $html .= '</ul>';
            }
            $html .= '</li>';
        }
        return $html;
    }
}

if ( ! function_exists('hasMenu'))
{
    function hasMenu($menu, $permissoes, $submenu = false) {
        $CI =& get_instance();
        if (isset($CI->ion_auth) && method_exists($CI->ion_auth, 'is_admin') && $CI->ion_auth->is_admin()) {
            return true;
        }

        if (!is_array($permissoes)) {
            return false;
        }

        if ($submenu == false) {
            $ctrl = isset($menu['controlador']) ? $menu['controlador'] : '';
            $ctrl_lower = strtolower($ctrl);

            if (!empty($ctrl) && (array_key_exists($ctrl, $permissoes) || array_key_exists($ctrl_lower, $permissoes))) {
                return true;
            } else {
                if (!empty($menu['sub_menus']) && is_array($menu['sub_menus'])) {
                    if (hasMenu($menu['sub_menus'], $permissoes, true)) {
                        return true;
                    }
                }
                return false;
            }
        } else {
            if (is_array($menu)) {
                foreach ($menu as $item) {
                    $item_ctrl = isset($item['controlador']) ? $item['controlador'] : '';
                    $item_ctrl_lower = strtolower($item_ctrl);

                    if (!empty($item_ctrl) && (array_key_exists($item_ctrl, $permissoes) || array_key_exists($item_ctrl_lower, $permissoes))) {
                        return true;
                    }
                    if (!empty($item['sub_menus']) && is_array($item['sub_menus'])) {
                        if (hasMenu($item['sub_menus'], $permissoes, true)) {
                            return true;
                        }
                    }
                }
            }
            return false;
        }
    }
}