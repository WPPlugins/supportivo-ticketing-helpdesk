<?php
defined('ABSPATH') || exit;

/**
 * The one place for the plugin's brand in the admin: name, mark, colours
 * and links. Every admin page, the menu icon, the setup notice and the
 * wizard take them from here, so a later white-label edition changes them
 * in one place (filter 'supportivo_brand'). No white label is offered now.
 */
class Supportivo_Brand
{
    /**
     * The "S" of the Supportivo wordmark (supportivo-logo.svg, the first
     * letter of the word, unchanged), with a view box fitted around it.
     */
    const MARK_D       = 'M34.53,14.73h-4.78c-1.45,0-2.68.51-3.7,1.53-1.02,1.02-1.53,2.25-1.53,3.68,0,4.32-1.53,8-4.59,11.05-3.06,3.05-6.75,4.57-11.08,4.57h-4.78v-10.41h4.78c1.45,0,2.68-.51,3.7-1.53,1.02-1.02,1.53-2.25,1.53-3.68,0-4.31,1.53-8,4.59-11.06,3.06-3.06,6.75-4.59,11.08-4.59h4.78v10.44Z';
    const MARK_VIEWBOX = '3.57 3.79 31.46 32.27';

    /** @var array|null */
    protected static $brand = null;

    /**
     * @return array{name:string, mark:array{d:string, viewBox:string}, color:string, ink:string, links:array<string,string>}
     */
    public static function get(): array
    {
        if (self::$brand === null) {
            $defaults = [
                'name'  => 'Supportivo',
                'mark'  => ['d' => self::MARK_D, 'viewBox' => self::MARK_VIEWBOX],
                'color' => '#7a44a1', // the mark
                'ink'   => '#0f172a', // buttons and the box behind the mark
                'links' => [
                    'upgrade' => defined('SUPPORTIVO_UPGRADE_URL') ? (string) SUPPORTIVO_UPGRADE_URL : '',
                    'account' => 'https://account.codiji.com/',
                ],
            ];
            $brand = apply_filters('supportivo_brand', $defaults);
            self::$brand = is_array($brand) ? array_replace_recursive($defaults, $brand) : $defaults;
        }
        return self::$brand;
    }

    public static function name(): string
    {
        return (string) self::get()['name'];
    }

    /** The mark as inline SVG in the given colour (default: the brand colour). */
    public static function mark_svg(string $class = '', string $fill = ''): string
    {
        $b    = self::get();
        $fill = $fill !== '' ? $fill : (string) $b['color'];
        return '<svg class="' . esc_attr($class) . '" viewBox="' . esc_attr($b['mark']['viewBox']) . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path fill="' . esc_attr($fill) . '" d="' . esc_attr($b['mark']['d']) . '"/></svg>';
    }

    /** The mark in its black box (page headers, wizard). */
    public static function mark_box(string $size = ''): string
    {
        return '<span class="spv-ui-mark' . ($size !== '' ? ' spv-ui-mark--' . esc_attr($size) : '') . '">' . self::mark_svg() . '</span>';
    }

    /**
     * The menu icon: the same mark as an SVG data URI. WordPress paints it
     * in the menu's colours (svg-painter), so the fill here is a placeholder.
     */
    public static function menu_icon(): string
    {
        $b   = self::get();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $b['mark']['viewBox'] . '"><path fill="black" d="' . $b['mark']['d'] . '"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
