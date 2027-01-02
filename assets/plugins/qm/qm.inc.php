<?php

/**
 * QuickManager+
 *
 * @author      Mikko Lammi, www.maagit.fi
 * @license     GNU General Public License (GPL), http://www.gnu.org/copyleft/gpl.html
 * @version     1.5.7 updated 12/01/2011
 */

class Qm
{
    public $modx;
    // 使わない。旧版（1.5.6 まで）のプラグインのコードが代入するため、宣言だけ残す
    public $jqpath = '';
    public $loadtb;
    public $tbwidth;
    public $tbheight;
    public $hidefields;
    public $hidetabs;
    public $hidesections;
    public $addbutton;
    public $tpltype;
    public $tplid;
    public $custombutton;
    public $managerbutton;
    public $logout;
    public $autohide;
    public $editbuttons;
    public $editbclass;
    public $newbuttons;
    public $newbclass;
    public $tvbuttons;
    public $tvbclass;
    public $aliases = [];
    public $parents = [];
    /** 入口の守りのログを 1 回の要求でプラグインごとに 1 件にするための控え（Run() はイベントごとに呼ばれる） */
    private static $refused = [];

    public function __construct() {
        global $modx;
        $modx->loadExtension('ManagerAPI');
    }

    private function tv_buttons()
    {
        global $modx;
        if (!evo()->isFrontend()) {
            return;
        }
        // Replace [*#tv*] with QM+ edit TV button placeholders
        if (event()->param('tvbuttons') != 'true') {
            return;
        }
        if (event()->name !== 'OnParseDocument') {
            return;
        }
        $output = &$modx->documentOutput;
        if (strpos($output, '[*#') === false) {
            return;
        }

        $m = evo()->getTagsFromContent(
            $output,
            '[*#',
            '*]'
        );
        if (!$m) {
            return;
        }
        foreach ($m[1] as $i => $v) {
            $output = str_replace(
                $m[0][$i],
                sprintf(
                    '<!-- %s %s -->%s',
                    event()->param('tvbclass'),
                    (strpos($v, ':') !== false) ? substr($v, 0, strpos($v, ':')) : $v,
                    $m[0][$i]
                ),
                $output
            );
        }
    }

    private function init()
    {
        global $modx;
        if (get_intvar('a') === 83) {
            return;
        }

        $params = event()->params;
        if ($this->config('disabled')) {
            $arr = explode(',', $this->config('disabled'));
            if (in_array(evo()->documentIdentifier, $arr)) {
                return false;
            }
        }

        // Get plugin parameters
        $names = [
            'loadtb', 'tbwidth', 'tbheight',
            'hidefields', 'hidetabs', 'hidesections', 'addbutton', 'tpltype', 'tplid',
            'custombutton', 'managerbutton', 'logout', 'autohide',
            'editbuttons', 'editbclass', 'newbuttons', 'newbclass', 'tvbuttons', 'tvbclass'
        ];
        foreach ($names as $name) {
            $this->$name = $params[$name] ?? '';
        }
        $version = $params['version'] ?? null;
        if (!isset($version) || version_compare($version, '1.5.5r5', '<')) {
            $modx->documentOutput = 'QuickManagerをアップデートしてください。';
            return false;
        }

        // Includes
        include_once(MODX_BASE_PATH . 'assets/plugins/qm/mcc.class.php');
        return true;
    }

    // 引数の既定値は manifest.json の default が渡す。渡っていなければ、プロパティに既定値の無い行（manifest.json に結びつかない行）から読んでいる
    private function hasBundledDefaults()
    {
        if (array_key_exists('tbwidth', (array) event()->params)) {
            return true;
        }
        $plugin = (string) event()->activePlugin;
        if (empty(self::$refused[$plugin])) {
            self::$refused[$plugin] = true;
            evo()->logEvent(
                0,
                3,
                '同梱の QuickManager+ の既定値が渡っていません。プロパティに既定値の無い行から同梱のファイルを読んでいます。',
                'QuickManager+',
                ['plugin' => $plugin]
            );
        }
        return false;
    }

    function Run()
    {
        if (!$this->hasBundledDefaults()) {
            return;
        }

        $this->tv_buttons();

        $rs = $this->init();
        if (!$rs) {
            return;
        }
        // Include MODx manager language file
        global $_lang;

        // Get manager language
        $manager_language = config('manager_language');

        // Get event
        $e = &evo()->event;

        // Run plugin based on event
        switch ($e->name) {
            case 'OnDocFormSave':
                include 'inc/on_doc_form_save.php';
                break;
            case 'OnWebPagePrerender':
                include 'inc/on_web_page_prerender.php';
                break;
            case 'OnDocFormPrerender':
                include 'inc/on_doc_form_prerender.php';
                break;
            case 'OnManagerLogout': // Where to logout
                include 'inc/on_manager_logout.php';
                break;
        }
    }

    public function conf($key, $default = null)
    {
        $conf = evo()->event->params;
        if (!isset($conf[$key])) {
            $keys = ['hidetabs', 'hidesections', 'tplid', 'custombutton'];
            if (in_array($key, $keys)) {
                return '';
            }
            return $default;
        }
        return $conf[$key];
    }

    function checkAccess()
    {
        if (empty(evo()->documentIdentifier)) {
            return false;
        }
        // 管理画面の編集画面で開ける文書か。判定の正は ManagerAPI（#1338・#1360）
        return manager()->canOpenDocumentEditor(evo()->documentIdentifier);
    }

    //_____________________________________________________
    function getParents($id, $path = '')
    {
        if (!$this->aliases) {
            $qh = db()->select(
                "id, IF(alias='', id, alias) AS alias, parent",
                '[+prefix+]site_content'
            );
            if ($qh && db()->count($qh) > 0) {
                while ($row = db()->getRow($qh)) {
                    $this->aliases[$row['id']] = $row['alias'];
                    $this->parents[$row['id']] = $row['parent'];
                }
            }
        }
        if (isset($this->aliases[$id])) {
            $path = $this->aliases[$id] . ($path != '' ? '/' : '') . $path;
            return $this->getParents($this->parents[$id], $path);
        }
        return $path;
    }

    // Create TV buttons if user has permissions to TV
    //_____________________________________________________
    function createTvButtons($matches)
    {
        $docID = evo()->documentIdentifier;

        // Get TV caption for button title
        // built-in fields (pagetitle etc.) have no caption, unknown names return false
        $tv = evo()->getTemplateVar($matches[1]);
        $caption = is_array($tv) ? ($tv['caption'] ?? '') : '';

        // If caption is empty this must be a "build-in-tv-field" like pagetitle etc.
        if ($caption == '') {
            $access = true;
            $caption = $this->getDefaultTvCaption($matches[1]);
        } else {
            $access = $this->checkTvAccess($tv['id'] ?? 0);
        }

        // Return TV button link if access
        if ($access && $caption != '') {
            return sprintf(
                '<span class="%s"><a class="colorbox" href="%sindex.php?id=%s&amp;quickmanagertv=1&amp;tvname=%s"><span>%s</span></a></span>',
                hsc($this->tvbclass),
                MODX_SITE_URL,
                $docID,
                urlencode($matches[1]),
                hsc($caption)
            );
        }
        return '';
    }

    // Check user access to TV
    //_____________________________________________________
    function checkTvAccess($tvId)
    {
        // 文書グループの判定は ManagerAPI が正（#1338）
        return manager()->canAccessTmplvar($tvId);
    }

    // Get default TV ("build-in" TVs) captions
    //_____________________________________________________
    public function getDefaultTvCaption($name)
    {
        global $_lang;
        switch ($name) {
            case 'pagetitle':
                return $_lang['resource_title'];
            case 'longtitle':
                return $_lang['long_title'];
            case 'description':
                return $_lang['resource_description'];
            case 'content':
                return $_lang['resource_content'];
            case 'menutitle':
                return $_lang['resource_opt_menu_title'];
            case 'introtext':
                return $_lang['resource_summary'];
        }
        return '';
    }

    public function getField($field_name, $docid)
    {
        $doc = evo()->getDocumentObject('id', $docid);
        if (!$doc) {
            return false;
        }
        $field = array_get($doc, $field_name);
        if (is_array($field)) {
            // template variable: the document object has no elements / default_text / description
            if (empty($field['tvid'])) {
                return false;
            }
            $def = db()->getRow(db()->select(
                'id, name, type, caption, description, default_text, elements',
                '[+prefix+]site_tmplvars',
                where('id', '=', (int)$field['tvid'])
            ));
            if (!$def) {
                return false;
            }
            return [
                'tvid' => $def['id'],
                'name' => $def['name'],
                'type' => $def['type'],
                'caption' => $def['caption'],
                'description' => $def['description'],
                'default_text' => $def['default_text'],
                'elements' => $def['elements'],
                'value' => $field['value'] ?? ''
            ];
        }
        // only the built-in fields QM+ can edit
        if ($this->formType($doc, $field_name) === null) {
            return false;
        }
        return [
            'type' => $this->formType($doc, $field_name),
            'default_text' => '',
            'elements' => '',
            'value' => array_get($doc, $field_name),
            'access' => true,
            'caption' => $this->caption($field_name)
        ];
    }

    private function formType($doc, $field_name)
    {
        switch ($field_name) {
            case 'pagetitle':
            case 'longtitle':
            case 'menutitle':
                return 'text';
            case 'description':
            case 'introtext':
                return 'textarea';
            case 'content':
                return (config('use_editor') && doc('richtext')) ? 'richtext' : 'textarea';
        }
        return null;
    }

    private function caption($field_name)
    {
        switch ($field_name) {
            case 'pagetitle':
            case 'longtitle':
            case 'description':
            case 'content':
            case 'menutitle':
            case 'introtext':
                return $this->getDefaultTvCaption($field_name);
        }
        return null;
    }
    // Check that a document isn't locked for editing
    //_____________________________________________________
    function checkLocked()
    {
        $result = db()->select(
            'internalKey',
            '[+prefix+]active_users',
            [
                where('action', 27),
                and_where('internalKey', '!=', sessionv('mgrInternalKey')),
                and_where('id', evo()->documentIdentifier)
            ]
        );

        if (!db()->count($result)) {
            return false;
        }

        return true;
    }

    function setLocked($locked)
    {
        if ($locked == 1) {
            $fields['id'] = evo()->documentIdentifier;
            $fields['action'] = 27;
        } else {
            $fields['id'] = 0;
            $fields['action'] = 2;
        }
        db()->update(
            $fields,
            '[+prefix+]active_users',
            where('internalKey', '=', sessionv('mgrInternalKey'))
        );
    }

    // Save TV
    //_____________________________________________________
    function saveTv($tvName, $tvId = 0)
    {
        $tvId = (int)$tvId;
        $tvContent = postv('tv' . $tvId, postv('tv' . $tvName, ''));

        $tmp = ['mode' => 'upd', 'id' => evo()->documentIdentifier];
        evo()->invokeEvent('OnBeforeDocFormSave', $tmp);

        if (is_array($tvContent)) {
            $tvContent = implode('||', $tvContent);
        }
        if ($tvId || $tvName !== '') {
            $tvType = $tvId
                ? db()->getValue(db()->select('type', '[+prefix+]site_tmplvars', "id='" . (int)$tvId . "'"))
                : db()->getValue(db()->select('type', '[+prefix+]site_tmplvars', "name='" . db()->escape($tvName) . "'"));
            if ($tvType === 'url') {
                $tvContent = normalize_url_tv_value(
                    $tvContent,
                    post_choicevar(
                        'tv' . $tvId . '_prefix',
                        tv_url_prefixes(),
                        post_choicevar('tv' . $tvName . '_prefix', tv_url_prefixes(), '--')
                    )
                );
            }
        }

        // Save TV
        if ($tvId) {
            db()->select(
                'id',
                '[+prefix+]site_tmplvar_contentvalues',
                [
                    where('tmplvarid', '=', $tvId),
                    and_where('contentid', '=', evo()->documentIdentifier)
                ]
            );
            if (db()->count()) {
                $result = db()->update(
                    ['value' => db()->escape($tvContent)],
                    '[+prefix+]site_tmplvar_contentvalues',
                    [
                        where('tmplvarid', $tvId),
                        and_where('contentid', evo()->documentIdentifier)
                    ]
                );
            } else {
                $result = db()->insert(
                    [
                        'tmplvarid' => $tvId,
                        'contentid' => evo()->documentIdentifier,
                        'value' => db()->escape($tvContent)
                    ],
                    '[+prefix+]site_tmplvar_contentvalues'
                );
            }
        } else {
            $result = db()->update(
                [
                    db()->escape($tvName) => db()->escape($tvContent)
                ],
                '[+prefix+]site_content',
                where('id', '=', evo()->documentIdentifier)
            );
        }
        if (!$result) {
            evo()->logEvent(
                0,
                0,
                sprintf(
                    '<p>Save failed!</p><strong>SQL:</strong><pre>%s</pre>',
                    db()->lastQuery()
                ),
                'QuickManager+'
            );
            return;
        }
        db()->update(
            ['editedon' => request_time(), 'editedby' => sessionv('mgrInternalKey')],
            '[+prefix+]site_content',
            where('id', evo()->documentIdentifier)
        );
        $tmp = ['mode' => 'upd', 'id' => evo()->documentIdentifier];
        evo()->invokeEvent('OnDocFormSave', $tmp);
        evo()->clearCache();
    }

    public function pickerHtml(bool $withPreview)
    {
        return parseText(
            ($withPreview ? file_get_contents(__DIR__ . '/js/preview_img.tpl') : '')
            . file_get_contents(__DIR__ . '/js/picker.tpl'),
            [
                'manager_path' => evo()->getManagerPath()
            ]
        );
    }

    private function config($key, $default = null)
    {
        $conf = evo()->event->params;
        if (!isset($conf[$key])) {
            return $default;
        }
        if ($conf[$key] === 'true') {
            $conf[$key] = true;
        }
        if ($conf[$key] === 'false') {
            $conf[$key] = false;
        }
        return $conf[$key];
    }
}
