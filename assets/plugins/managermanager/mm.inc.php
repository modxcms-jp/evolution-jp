<?php

/**
 * ManagerManager plugin
 * @version 0.4.2
 *
 * @for MODX Evolution 1.0.x
 *
 * @author Nick Crossland - www.rckt.co.uk, DivanDesign studio - www.DivanDesign.biz
 *
 * @description Used to manipulate the display of document fields in the manager.
 *
 * @installation See /docs/install.htm
 *
 * @inspiration HideEditor plugin by Timon Reinhard and Gildas; HideManagerFields by Brett @ The Man Can!
 *
 * @license Released under the GNU General Public License: http://creativecommons.org/licenses/GPL/2.0/
 *
 * @link http://code.divandesign.biz/modx/managermanager/0.4
 *
 * @copyright 2012
 */

class MANAGERMANAGER
{
    /** サイトの自作のウィジェットを置くフォルダー。配布物は置かない（assets/docs/file-storage.md の「サイトの自作のファイル」） */
    private const SITE_WIDGETS = 'assets/app/managermanager/widgets/';

    /** 廃止したウィジェット。更新したサイトにはファイルが残る。同じ名前の、何もしない関数が utilities.inc.php にある */
    private const REMOVED_WIDGETS = ['ddgmap'];

    /** 名前の重なったウィジェットのログを 1 回の要求で 1 件にするための控え */
    private static $duplicated = [];

    /** 入口の守りのログを 1 回の要求でプラグインごとに 1 件にするための控え（run() はイベントごとに呼ばれる） */
    private static $refused = [];

    function __construct() {}

    function run()
    {
        global $modx;

        // 引数の既定値は manifest.json の default が渡す。渡っていなければ、プロパティに既定値の無い行（manifest.json に結びつかない行）から読んでいる
        if (!array_key_exists('config_chunk', (array) event()->params)) {
            $plugin = (string) event()->activePlugin;
            if (empty(self::$refused[$plugin])) {
                self::$refused[$plugin] = true;
                evo()->logEvent(
                    0,
                    3,
                    '同梱の ManagerManager の既定値が渡っていません。プロパティに既定値の無い行から同梱のファイルを読んでいます。',
                    'ManagerManager',
                    ['plugin' => $plugin]
                );
            }
            return;
        }
        extract(event()->params);
        $mm_version = '0.4.2';

        $pluginDir = MODX_BASE_PATH . 'assets/plugins/managermanager/';

        //Include Utilites
        include_once($pluginDir . 'utilities.inc.php');

        // ウィジェットのファイルは、run() の変数が見えるところで読む
        foreach ($this->widgetFiles($pluginDir . 'widgets/') as $widget_file) {
            include_once $widget_file;
        }

        // Set variables
        global $content, $default_template, $mm_current_page, $mm_fields;
        $mm_current_page = [];

        if (postv('template') !== null) {
            $mm_current_page['template'] = post_intvar('template');
        } elseif (get_intvar('newtemplate') > 0) {
            $mm_current_page['template'] = get_intvar('newtemplate');
        } elseif (isset($content['template'])) {
            $mm_current_page['template'] = (int)$content['template'];
        } else {
            $mm_current_page['template'] = (int)$default_template;
        }

        $mm_current_page['role'] = sessionv('mgrRole');

        // What are the fields we can change, and what types are they?
        $field = [
            'pagetitle' => ['input', 'pagetitle', 'pagetitle'],
            'longtitle' => ['input', 'longtitle', 'longtitle'],
            'description' => ['textarea', 'description', 'description'],
            'alias' => ['input', 'alias', 'alias'],
            'link_attributes' => ['input', 'link_attributes', 'link_attributes'],
            'menutitle' => ['input', 'menutitle', 'menutitle'],
            'menuindex' => ['input', 'menuindex', 'menuindex'],
            'show_in_menu' => ['input', 'hidemenucheck', 'hidemenu'],
            'hide_menu' => ['input', 'hidemenucheck', 'hidemenu'], // synonym for show_in_menu
            'parent' => ['input', 'parent', 'parent'],
            'is_folder' => ['input', 'isfoldercheck', 'isfolder'],
            'is_richtext' => ['input', 'richtextcheck', 'richtext'],
            'log' => ['input', 'donthitcheck', 'donthit'],
            'published' => ['input', 'publishedcheck', 'published'],
            'pub_date' => ['input', 'pub_date', 'pub_date'],
            'unpub_date' => ['input', 'unpub_date', 'unpub_date'],
            'searchable' => ['input', 'searchablecheck', 'searchable'],
            'cacheable' => ['input', 'cacheablecheck', 'cacheable'],
            'clear_cache' => ['input', 'syncsitecheck', ''],
            'weblink' => ['input', 'ta', 'content'],
            'introtext' => ['textarea', 'introtext', 'introtext'],
            'content' => ['textarea', 'ta', 'content'],
            'template' => ['select', 'template', 'template'],
            'content_type' => ['select', 'contentType', 'contentType'],
            'content_dispo' => ['select', 'content_dispo', 'content_dispo'],
            'which_editor' => ['select', 'which_editor', ''],
            'resource_type' => ['select', 'type', 'isfolder']
        ];
        foreach ($field as $k => $a) {
            $mm_fields[$k]['fieldtype'] = $a[0];
            $mm_fields[$k]['fieldname'] = $a[1];
            $mm_fields[$k]['dbname'] = $a[2];
            $mm_fields[$k]['tv'] = false;
            $mm_fields[$k]['tvtype'] = false;
        }
        unset($field);

        // Add in TVs to the list of available fields
        $all_tvs = db()->makeArray(
            db()->select(
                'name,type,id,elements',
                '[+prefix+]site_tmplvars',
                '',
                'name ASC'
            )
        );
        foreach ($all_tvs as $thisTv) {
            $n = $thisTv['name']; // What is the field name?

            // Checkboxes place an underscore in the ID, so accommodate this...
            $fieldname_suffix = '';

            switch ($thisTv['type']) { // What fieldtype is this TV type?
                case 'textarea':
                case 'rawtextarea':
                case 'textareamini':
                case 'richtext':
                    $t = 'textarea';
                    break;

                case 'dropdown':
                case 'listbox':
                    $t = 'select';
                    break;

                case 'listbox-multiple':
                    $t = 'select';
                    $fieldname_suffix = '\\\\[\\\\]';
                    break;

                case 'checkbox':
                    $t = 'input';
                    $fieldname_suffix = '\\\\[\\\\]';
                    break;

                case 'custom_tv':
                    if (strpos($thisTv['elements'], 'tvtype="text"') !== false) {
                        $t = 'input';
                    } elseif (strpos($thisTv['elements'], 'tvtype="textarea"') !== false) {
                        $t = 'textarea';
                    } elseif (strpos($thisTv['elements'], 'tvtype="select"') !== false) {
                        $t = 'select';
                    } elseif (strpos($thisTv['elements'], 'tvtype="checkbox"') !== false) {
                        $t = 'input';
                        $fieldname_suffix = '\\\\[\\\\]';
                    } elseif (strpos($thisTv['elements'], '<textarea') !== false) {
                        $t = 'textarea';
                    } elseif (strpos($thisTv['elements'], '<select') !== false) {
                        $t = 'select';
                    } elseif (strpos($thisTv['elements'], '"checkbox"') !== false) {
                        $t = 'input';
                        $fieldname_suffix = '\\\\[\\\\]';
                    } else {
                        $t = 'input';
                    }
                    break;

                case 'tags':
                    $t = 'select';
                    $fieldname_suffix = '\\\\[\\\\]';
                    break;

                default:
                    $t = 'input';
                    break;
            }

            // check if there are any name clashes between TVs and default field names? If there is, preserve the default field
            if (!isset($mm_fields[$n])) {
                $mm_fields[$n] = [
                    'fieldtype' => $t,
                    'fieldname' => sprintf('tv%s%s', $thisTv['id'], $fieldname_suffix),
                    'dbname' => '',
                    'tv' => true,
                    'tvtype' => $thisTv['type']
                ];
            }

            $mm_fields[sprintf('tv%s%s', $thisTv['id'], $fieldname_suffix)] = [
                'fieldtype' => $t,
                'fieldname' => 'tv' . $thisTv['id'] . $fieldname_suffix,
                'dbname' => '',
                'tv' => true,
                'tvtype' => $thisTv['type']
            ];
        }

        // Check the current event
        global $e;
        /**
         * Reference to the current MODX event.
         *
         * @var \DocumentParser $modx
         * @var \SystemEvent $e
         */
        $e = &$modx->event;

        // The start of adding or editing a document (before the main form)
        switch ($e->name) {
                // if it's the plugin config form, give us a copy of all the relevant values
            case 'OnPluginFormRender':
                include_once($pluginDir . 'libs/OnPluginFormRender.inc.php');
                break;

            case 'OnDocFormPrerender':
                include_once($pluginDir . 'libs/OnDocFormPrerender.inc.php');
                break;

                // The main document editing form
            case 'OnDocFormRender':
                include_once($pluginDir . 'libs/OnDocFormRender.inc.php');
                break;

            case 'OnBeforeDocFormSave':
                if (isset($doc_vars['template'])) {
                    $mm_current_page['template'] = (int)$doc_vars['template'];
                }

                $this->make_changes($config_chunk);
                break;

            case 'OnManagerMainFrameHeaderHTMLBlock':
                global $action;
                if (empty($action) && get_intvar('a')) {
                    $action = get_intvar('a');
                }
                switch ($action) {
                    case '4':
                    case '27':
                    case '72':
                    case '73':
                    case '300':
                    case '301':
                        $output = '<!-- Begin ManagerManager output -->' . "\n";
                        $e->output($output);
                        break;
                    default:
                        return;
                }

                break;
        } // end switch
    }

    /**
     * 読み込むウィジェットのファイル（<フォルダー>/<名前>/<名前>.php）。同梱のフォルダー、サイトのフォルダーの順。
     * 同梱（廃止したものを含む）と同じ名前のサイトのウィジェットは、関数の名前がぶつかるので読まず、ログで知らせる
     *
     * @return string[]
     */
    private function widgetFiles(string $bundledDir): array
    {
        $files = [];
        foreach ([$bundledDir, MODX_BASE_PATH . self::SITE_WIDGETS] as $dir) {
            foreach (is_dir($dir) ? scandir($dir) : [] as $name) {
                if (in_array($name[0], ['.', '_', '!'], true) || !is_dir($dir . $name)) {
                    continue;
                }
                if (isset($files[$name]) || in_array($name, self::REMOVED_WIDGETS, true)) {
                    if ($dir !== $bundledDir) {
                        $this->warnDuplicatedWidget($name);
                    }
                    continue;
                }
                $files[$name] = "{$dir}{$name}/{$name}.php";
            }
        }
        return array_values($files);
    }

    private function warnDuplicatedWidget(string $name): void
    {
        if (isset(self::$duplicated[$name])) {
            return;
        }
        self::$duplicated[$name] = true;
        evo()->logEvent(
            0,
            2,
            '同じ名前のウィジェットが ManagerManager にあるので、assets/app/ のウィジェットを読み込みません。assets/plugins/managermanager/widgets/ から移したものなら、前のフォルダーを消してください。別のものなら、フォルダーと関数の名前を変えてください。',
            'ManagerManager',
            ['widget' => $name, 'path' => self::SITE_WIDGETS . $name]
        );
    }

    function make_changes($chunk)
    {
        global $modx;

        if (strpos($chunk, '@FILE') === 0) {
            return evo()->atBindFile($chunk);
        }
        if (strpos($chunk, '@INCLUDE') === 0) {
            return evo()->atBindInclude($chunk);
        }
        $chunk_output = $chunk !== '' ? evo()->getChunk($chunk) : '';
        if ($chunk_output) {
            eval($chunk_output); // If there is, run it.
            return "// Getting rules from chunk: $chunk \n\n";
        }

        $files = [
            MODX_BASE_PATH . ltrim($chunk, '/'),
            str_replace('\\', '/', __DIR__) . '/mm_rules.inc.php'
        ];
        foreach ($files as $config_file) {
            if (is_file($config_file) && trim(file_get_contents($config_file))) {
                include($config_file);
                return "// Getting rules from file: $config_file \n\n";
            }
        }
        return "// No rules found \n\n";
    }
}
