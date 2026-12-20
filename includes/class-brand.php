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
     * The mark of the Supportivo logo, its squares, as one path (so WordPress
     * can paint the menu icon), with a view box fitted around it.
     */
    const MARK_D       = 'M532.68,86.12h13.17a3,3,0,0,1,3,3v13.39a3,3,0,0,1-3,3h-13.17a3,3,0,0,1-3-3v-13.39a3,3,0,0,1,3-3ZM543.12,65.24c-.05-.8-.21-1.580-.68-2.2-.92-1.22-2.67-1.38-4.2-1.43-3.25-.11-6.49-.22-9.74-.33-1.19-.04-2.48-.05-3.42.68-.72.55-1.090,1.43-1.33,2.31-.6,2.26-.42,4.61-.3,6.92.12,2.49,1.11,5.69-2.11,6.27-3.69.67-7.53.66-11.22.04-.52-.09-1.07-.2-1.48-.54-.66-.55-.75-1.51-.76-2.37-.02-3.03.46-6.08.08-9.09-.18-1.4-.63-2.92-1.82-3.68-.99-.64-2.26-.61-3.44-.55-3.44.16-6.88.32-10.31.48-.93.04-1.91.11-2.66.66-1.14.84-1.29,2.46-1.33,3.88-.08,2.6-.16,5.2-.25,7.8-.03,1.05-.06,2.14.36,3.11.58,1.32,1.93,2.18,3.33,2.53,3.84.96,8.27.05,12.21.38.66.06,1.37.15,1.89.56.71.56.91,1.54,1.03,2.44.3,2.25.41,4.52.34,6.79-.06,1.91-.1,4.18,1.460,5.28.91.65,2.12.67,3.24.66,2.6-.02,5.19-.03,7.79-.05,1.72,0,3.68-.13,4.76-1.47.87-1.08.86-2.59.8-3.98-.1-2.58-.19-5.17-.29-7.75-.02-.45-.03-.93.16-1.34.45-.98,1.75-1.14,2.83-1.17,3.08-.07,6.16-.14,9.230-.21,1.9-.04,4.09-.23,5.19-1.78.74-1.05.76-2.43.74-3.71-.03-2.73-.06-5.45-.09-8.18,0-.31,0-.63-.03-.95Z';
    const MARK_VIEWBOX = '480.13 53.24 76.72 60.27';
    /** The same with a little air above and below, for the 20px of the menu. */
    const MENU_VIEWBOX = '480.13 50 76.72 66';

    /** @var array|null */
    protected static $brand = null;

    /**
     * @return array{name:string, mark:array{d:string, viewBox:string}, color:string, ink:string, tile:string, links:array<string,string>}
     */
    public static function get(): array
    {
        if (self::$brand === null) {
            $defaults = [
                'name'  => 'Supportivo',
                'mark'  => ['d' => self::MARK_D, 'viewBox' => self::MARK_VIEWBOX],
                'color' => '#8c55b8', // the mark
                'ink'   => '#0f172a', // buttons
                'tile'  => '#17121f', // the box behind the mark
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

    /** The mark in its dark box (page headers, wizard). */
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
        $box = $b['mark']['viewBox'] === self::MARK_VIEWBOX ? self::MENU_VIEWBOX : $b['mark']['viewBox'];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . $box . '"><path fill="black" d="' . $b['mark']['d'] . '"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
