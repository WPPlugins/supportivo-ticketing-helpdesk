<?php
defined('ABSPATH') || exit;

class Supportivo_Template_Loader {

    public static function render($template, $vars = []) {

        $template = ltrim($template, '/');

        // Theme override
        $theme_path = get_stylesheet_directory() . '/supportivo/' . $template;
        if (file_exists($theme_path)) {
            ob_start();
            extract($vars, EXTR_SKIP);
            include $theme_path;
            return ob_get_clean();
        }

        // Plugin default
        $plugin_path = apply_filters('supportivo_template_path', SUPPORTIVO_PATH . 'templates/' . $template, $template);
        if (file_exists($plugin_path)) {
            ob_start();
            extract($vars, EXTR_SKIP);
            include $plugin_path;
            return ob_get_clean();
        }

        return sprintf(esc_html__('Template not found: %s', 'supportivo-ticketing-helpdesk'), esc_html($template));
    }
}