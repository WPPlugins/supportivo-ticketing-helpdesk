<?php
defined('ABSPATH') || exit;

class Supportivo_Template_Loader {

    /**
     * Path of a template, first found in this order:
     * 1. the active (child) theme: {stylesheet dir}/supportivo/{template}
     * 2. the parent theme:         {template dir}/supportivo/{template}
     * 3. the plugin: templates/{template}, or the path the
     *    supportivo_template_path filter returns (premium templates).
     */
    public static function locate(string $template): string {

        $template = ltrim($template, '/');

        $theme_dirs = array_unique([get_stylesheet_directory(), get_template_directory()]);
        foreach ($theme_dirs as $dir) {
            $theme_path = $dir . '/supportivo/' . $template;
            if (file_exists($theme_path)) {
                return $theme_path;
            }
        }

        return (string) apply_filters('supportivo_template_path', SUPPORTIVO_PATH . 'templates/' . $template, $template);
    }

    public static function render($template, $vars = []) {

        $template = ltrim($template, '/');
        $path     = self::locate($template);

        if (file_exists($path)) {
            ob_start();
            extract($vars, EXTR_SKIP);
            include $path;
            return ob_get_clean();
        }

        /* translators: %s: template file name */
        return sprintf(esc_html__('Template not found: %s', 'supportivo-ticketing-helpdesk'), esc_html($template));
    }
}
