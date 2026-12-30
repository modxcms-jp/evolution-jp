<?php

if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', MODX_BASE_PATH . 'manager/includes/');
}

require_once MODX_CORE_PATH . 'modifier_syntax.class.inc.php';
require_once MODX_CORE_PATH . 'traits/modifiers.condition.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.string.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.calc.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.document.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.file.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.user.trait.php';
require_once MODX_CORE_PATH . 'traits/modifiers.misc.trait.php';

class MODIFIERS
{
    use ModifiersConditionTrait;
    use ModifiersStringTrait;
    use ModifiersCalcTrait;
    use ModifiersDocumentTrait;
    use ModifiersFileTrait;
    use ModifiersUserTrait;
    use ModifiersMiscTrait;

    // 組み込みの修飾子の名前と、処理する分類のメソッド（traits/modifiers.<分類>.trait.php）。
    // 分類の処理に case を足したときは、ここにも足す
    private const BUILTIN = [
        // condition
        'input' => 'applyConditionModifier', 'if' => 'applyConditionModifier', '=' => 'applyConditionModifier',
        'eq' => 'applyConditionModifier', 'is' => 'applyConditionModifier', 'equals' => 'applyConditionModifier',
        'neq' => 'applyConditionModifier', 'ne' => 'applyConditionModifier', 'notequals' => 'applyConditionModifier',
        'isnot' => 'applyConditionModifier', 'isnt' => 'applyConditionModifier', 'not' => 'applyConditionModifier',
        '!=' => 'applyConditionModifier', '!==' => 'applyConditionModifier', '<>' => 'applyConditionModifier',
        '==' => 'applyConditionModifier', '!<=' => 'applyConditionModifier', '!>=' => 'applyConditionModifier',
        '!<' => 'applyConditionModifier', '!>' => 'applyConditionModifier',
        '%' => 'applyConditionModifier', 'isempty' => 'applyConditionModifier', 'isntempty' => 'applyConditionModifier',
        'isnotempty' => 'applyConditionModifier', '>=' => 'applyConditionModifier', 'gte' => 'applyConditionModifier',
        'eg' => 'applyConditionModifier', 'isgte' => 'applyConditionModifier', '<=' => 'applyConditionModifier',
        'lte' => 'applyConditionModifier', 'el' => 'applyConditionModifier', 'islte' => 'applyConditionModifier',
        '>' => 'applyConditionModifier', 'gt' => 'applyConditionModifier', 'greaterthan' => 'applyConditionModifier',
        'isgreaterthan' => 'applyConditionModifier', 'isgt' => 'applyConditionModifier',
        '<' => 'applyConditionModifier', 'lt' => 'applyConditionModifier', 'lowerthan' => 'applyConditionModifier',
        'islowerthan' => 'applyConditionModifier', 'islt' => 'applyConditionModifier',
        'find' => 'applyConditionModifier', 'inarray' => 'applyConditionModifier',
        'in_array' => 'applyConditionModifier', 'in' => 'applyConditionModifier',
        'wildcard_match' => 'applyConditionModifier', 'wcard_match' => 'applyConditionModifier',
        'wildcard' => 'applyConditionModifier', 'wcard' => 'applyConditionModifier',
        'fnmatch' => 'applyConditionModifier', 'is_file' => 'applyConditionModifier',
        'is_dir' => 'applyConditionModifier', 'file_exists' => 'applyConditionModifier',
        'is_readable' => 'applyConditionModifier', 'is_writable' => 'applyConditionModifier',
        'is_image' => 'applyConditionModifier', 'regex' => 'applyConditionModifier', 'preg' => 'applyConditionModifier',
        'preg_match' => 'applyConditionModifier', 'isinrole' => 'applyConditionModifier',
        'ir' => 'applyConditionModifier', 'memberof' => 'applyConditionModifier', 'mo' => 'applyConditionModifier',
        'or' => 'applyConditionModifier', 'and' => 'applyConditionModifier', 'show' => 'applyConditionModifier',
        'this' => 'applyConditionModifier', 'then' => 'applyConditionModifier', 'else' => 'applyConditionModifier',
        'select' => 'applyConditionModifier', 'switch' => 'applyConditionModifier',
        // string
        'htmlent' => 'applyStringModifier', 'htmlentities' => 'applyStringModifier',
        'html_entity_decode' => 'applyStringModifier', 'decode_html' => 'applyStringModifier',
        'html_decode' => 'applyStringModifier', 'htmlspecialchars' => 'applyStringModifier',
        'hsc' => 'applyStringModifier', 'encode_html' => 'applyStringModifier', 'html_encode' => 'applyStringModifier',
        'esc' => 'applyStringModifier', 'escape' => 'applyStringModifier', 'sql_escape' => 'applyStringModifier',
        'encode_js' => 'applyStringModifier', 'spam_protect' => 'applyStringModifier',
        'strip_linefeeds' => 'applyStringModifier', 'strip' => 'applyStringModifier', 'notags' => 'applyStringModifier',
        'strip_tags' => 'applyStringModifier', 'remove_html' => 'applyStringModifier',
        'urlencode' => 'applyStringModifier', 'url_encode' => 'applyStringModifier',
        'encode_url' => 'applyStringModifier', 'base64_decode' => 'applyStringModifier',
        'addslashes' => 'applyStringModifier', 'urldecode' => 'applyStringModifier',
        'url_decode' => 'applyStringModifier', 'rawurlencode' => 'applyStringModifier',
        'rawurldecode' => 'applyStringModifier', 'base64_encode' => 'applyStringModifier',
        'md5' => 'applyStringModifier', 'sha1' => 'applyStringModifier', 'json_encode' => 'applyStringModifier',
        'json_decode' => 'applyStringModifier', 'lcase' => 'applyStringModifier', 'strtolower' => 'applyStringModifier',
        'lower_case' => 'applyStringModifier', 'ucase' => 'applyStringModifier', 'strtoupper' => 'applyStringModifier',
        'upper_case' => 'applyStringModifier', 'capitalize' => 'applyStringModifier', 'zenhan' => 'applyStringModifier',
        'hanzen' => 'applyStringModifier', 'str_shuffle' => 'applyStringModifier', 'shuffle' => 'applyStringModifier',
        'reverse' => 'applyStringModifier', 'strrev' => 'applyStringModifier', 'length' => 'applyStringModifier',
        'len' => 'applyStringModifier', 'strlen' => 'applyStringModifier', 'count_characters' => 'applyStringModifier',
        'count_words' => 'applyStringModifier', 'str_word_count' => 'applyStringModifier',
        'word_count' => 'applyStringModifier', 'wordcount' => 'applyStringModifier',
        'count_paragraphs' => 'applyStringModifier', 'strpos' => 'applyStringModifier',
        'wordwrap' => 'applyStringModifier', 'wrap_text' => 'applyStringModifier', 'substr' => 'applyStringModifier',
        'limit' => 'applyStringModifier', 'trim_to' => 'applyStringModifier', 'summary' => 'applyStringModifier',
        'smart_description' => 'applyStringModifier', 'smart_desc' => 'applyStringModifier',
        'replace' => 'applyStringModifier', 'str_replace' => 'applyStringModifier',
        'replace_to' => 'applyStringModifier', 'tpl' => 'applyStringModifier', 'eachtpl' => 'applyStringModifier',
        'array_pop' => 'applyStringModifier', 'array_shift' => 'applyStringModifier',
        'preg_replace' => 'applyStringModifier', 'regex_replace' => 'applyStringModifier',
        'cat' => 'applyStringModifier', 'concatenate' => 'applyStringModifier', '.' => 'applyStringModifier',
        'sprintf' => 'applyStringModifier', 'string_format' => 'applyStringModifier',
        'number_format' => 'applyStringModifier', 'money_format' => 'applyStringModifier',
        'tobool' => 'applyStringModifier', 'nl2lf' => 'applyStringModifier', 'br2nl' => 'applyStringModifier',
        'nl2br' => 'applyStringModifier', 'ltrim' => 'applyStringModifier', 'rtrim' => 'applyStringModifier',
        'trim' => 'applyStringModifier', 'ucfirst' => 'applyStringModifier', 'lcfirst' => 'applyStringModifier',
        'ucwords' => 'applyStringModifier',
        // calc
        'strftime' => 'applyCalcModifier', 'date' => 'applyCalcModifier', 'dateformat' => 'applyCalcModifier',
        'time' => 'applyCalcModifier', 'strtotime' => 'applyCalcModifier', 'toint' => 'applyCalcModifier',
        'tofloat' => 'applyCalcModifier', 'round' => 'applyCalcModifier', 'max' => 'applyCalcModifier',
        'min' => 'applyCalcModifier', 'floor' => 'applyCalcModifier', 'ceil' => 'applyCalcModifier',
        'abs' => 'applyCalcModifier', 'math' => 'applyCalcModifier', 'calc' => 'applyCalcModifier',
        'count' => 'applyCalcModifier', 'sort' => 'applyCalcModifier', 'rsort' => 'applyCalcModifier',
        // document
        'id' => 'applyDocumentModifier', 'type' => 'applyDocumentModifier', 'contenttype' => 'applyDocumentModifier',
        'pagetitle' => 'applyDocumentModifier', 'longtitle' => 'applyDocumentModifier',
        'description' => 'applyDocumentModifier', 'alias' => 'applyDocumentModifier',
        'introtext' => 'applyDocumentModifier', 'link_attributes' => 'applyDocumentModifier',
        'published' => 'applyDocumentModifier', 'pub_date' => 'applyDocumentModifier',
        'unpub_date' => 'applyDocumentModifier', 'parent' => 'applyDocumentModifier',
        'isfolder' => 'applyDocumentModifier', 'content' => 'applyDocumentModifier',
        'richtext' => 'applyDocumentModifier', 'template' => 'applyDocumentModifier',
        'menuindex' => 'applyDocumentModifier', 'searchable' => 'applyDocumentModifier',
        'cacheable' => 'applyDocumentModifier', 'createdby' => 'applyDocumentModifier',
        'createdon' => 'applyDocumentModifier', 'editedby' => 'applyDocumentModifier',
        'editedon' => 'applyDocumentModifier', 'deleted' => 'applyDocumentModifier',
        'deletedon' => 'applyDocumentModifier', 'deletedby' => 'applyDocumentModifier',
        'publishedon' => 'applyDocumentModifier', 'publishedby' => 'applyDocumentModifier',
        'menutitle' => 'applyDocumentModifier', 'donthit' => 'applyDocumentModifier',
        'privateweb' => 'applyDocumentModifier', 'privatemgr' => 'applyDocumentModifier',
        'content_dispo' => 'applyDocumentModifier', 'hidemenu' => 'applyDocumentModifier',
        'title' => 'applyDocumentModifier', 'shorttitle' => 'applyDocumentModifier',
        'templatename' => 'applyDocumentModifier', 'getfield' => 'applyDocumentModifier',
        'children' => 'applyDocumentModifier', 'childids' => 'applyDocumentModifier',
        'fullurl' => 'applyDocumentModifier', 'makeurl' => 'applyDocumentModifier',
        // file
        'getimageinfo' => 'applyFileModifier', 'imageinfo' => 'applyFileModifier',
        'file_get_contents' => 'applyFileModifier', 'readfile' => 'applyFileModifier',
        'filesize' => 'applyFileModifier',
        // user
        'username' => 'applyUserModifier', 'fullname' => 'applyUserModifier', 'role' => 'applyUserModifier',
        'email' => 'applyUserModifier', 'phone' => 'applyUserModifier', 'mobilephone' => 'applyUserModifier',
        'blocked' => 'applyUserModifier', 'blockeduntil' => 'applyUserModifier', 'blockedafter' => 'applyUserModifier',
        'logincount' => 'applyUserModifier', 'lastlogin' => 'applyUserModifier', 'thislogin' => 'applyUserModifier',
        'failedlogincount' => 'applyUserModifier', 'dob' => 'applyUserModifier', 'gender' => 'applyUserModifier',
        'country' => 'applyUserModifier', 'street' => 'applyUserModifier', 'city' => 'applyUserModifier',
        'state' => 'applyUserModifier', 'zip' => 'applyUserModifier', 'fax' => 'applyUserModifier',
        'photo' => 'applyUserModifier', 'comment' => 'applyUserModifier', 'userinfo' => 'applyUserModifier',
        'webuserinfo' => 'applyUserModifier',
        // misc
        'ifempty' => 'applyMiscModifier', '_default' => 'applyMiscModifier', 'default' => 'applyMiscModifier',
        'ifnotempty' => 'applyMiscModifier', 'datagrid' => 'applyMiscModifier', 'rotate' => 'applyMiscModifier',
        'evenodd' => 'applyMiscModifier', 'takeval' => 'applyMiscModifier', 'getimage' => 'applyMiscModifier',
        'nicesize' => 'applyMiscModifier', 'googlemap' => 'applyMiscModifier', 'googlemaps' => 'applyMiscModifier',
        'youtube' => 'applyMiscModifier', 'youtube16x9' => 'applyMiscModifier', 'setvar' => 'applyMiscModifier',
        'csstohead' => 'applyMiscModifier', 'htmltohead' => 'applyMiscModifier', 'htmltobottom' => 'applyMiscModifier',
        'jstohead' => 'applyMiscModifier', 'jstobottom' => 'applyMiscModifier', 'dummy' => 'applyMiscModifier',
    ];

    // parsePhx() が結果を覚えない修飾子。
    // ページの外（プレースホルダー・<head>・</body> の前）を書き換えるのが目的で、返す値は '' に決まっている。
    // 覚えると 2 回目に書き換えが起きない（間で上書きされたプレースホルダーを setvar で設定し直せない など）。
    // 組み込みにこの種の修飾子を足したときは、ここにも足す
    private const PHX_UNCACHEABLE_MODIFIERS = [
        'setvar',
        'csstohead',
        'htmltohead',
        'htmltobottom',
        'jstohead',
        'jstobottom',
    ];

    // PHP のチェーンで、名前の _ を省いて呼ぶときだけの別名
    private const CHAIN_ALIASES = ['encodesha1' => 'sha1'];

    // PHP のチェーンで、1 個の文字列以外の引数も受ける組み込みの修飾子。pair は 2 個の引数、list は 1 個の配列
    private const CHAIN_ARGUMENTS = [
        'replace' => 'pair', 'str_replace' => 'pair', 'preg_replace' => 'pair', 'regex_replace' => 'pair',
        'limit' => 'pair', 'trim_to' => 'pair', 'substr' => 'pair',
        'in' => 'list', 'in_array' => 'list', 'inarray' => 'list', 'select' => 'list', 'switch' => 'list',
    ];

    public $documentObject;
    public $placeholders = [];
    public $vars = [];
    public $srcValue;
    public $condition = [];
    // :show・:this・:then・:else が今の条件を使ったあとか。使ったあとに条件の修飾子を足すと、新しい条件として積み直す
    private $conditionUsed = false;
    // 最後に当てた修飾子が条件を積んだか（applyToChain() が下ろし、addCondition() が立てる）
    private $conditionAdded = false;
    // 値と、値を差し込む引数のタグを解析するか（ModifierState を参照）
    private $parseValueTags = true;
    public $condModifiers;
    // モディファイアの部品（mdf_memberof・mdf_moduser）が 1 リクエストの間だけ使う結果の控え
    public $cache = [];
    // getSnippetFromFile() がコアの部品（extenders/modifiers/）から読んだ修飾子の名前。parsePhx() が覚えてよいかの判定に使う
    private $coreModifierFiles = [];

    // getSnippetFromDB() が読んだ行。修飾子の名前と DB の名前は違うことがある（大文字・小文字、phx: の有無）
    private $snippetRows = [];

    // いま当てている修飾子のタグ（名前:修飾子）。入れ子の分を積み、展開の循環の警告に出す
    private $filterTrail = [];
    // phxFilter() の入れ子の深さ。1 がいちばん外側のタグ
    private $tagDepth = 0;

    public $key;
    public $value;
    public $opt;

    public function __construct()
    {
        // 設定は DocumentParser::loadExtension() が、この部品を読み込む前に読み込んでいる
        mb_internal_encoding(evo()->config('modx_charset', 'utf-8'));

        $this->condModifiers = '=,is,eq,equals,ne,neq,notequals,isnot,isnt,not,==,!=,!==,<>,!<=,!>=,!<,!>,%,isempty,isnotempty,isntempty,>=,gte,eg,isgte,greaterthan,>,gt,isgreaterthan,isgt,lowerthan,<,lt,<=,lte,islte,islowerthan,islt,el,find,in,inarray,in_array,fnmatch,wcard,wcard_match,wildcard,wildcard_match,is_file,is_dir,file_exists,is_readable,is_writable,is_image,regex,preg,preg_match,memberof,mo,isinrole,ir';
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（parsePhx() を参照）
    public function phxFilter($key, $value, $modifiers, $breakTags = false)
    {
        $this->filterTrail[] = mb_strimwidth("{$key}:{$modifiers}", 0, 100, '…');
        $this->tagDepth++;
        // 今の状態を引き継いで始める。値と引数の解析の間に動くスニペットには、呼び出し元の条件と参照が見える
        $state = new ModifierState();
        $this->saveState($state);
        // PHP のチェーンから呼んだ修飾子が解析したタグでも、タグの値は解析する
        $state->parseValueTags = true;
        try {
            return $this->withState($state, function () use ($key, $value, $modifiers, $breakTags) {
                return $this->applyModifiers($key, $value, $modifiers, $breakTags);
            });
        } finally {
            $this->tagDepth--;
            array_pop($this->filterTrail);
        }
    }

    private function applyModifiers($key, $value, $modifiers, $breakTags)
    {
        // 修飾子は文字列の値を受ける前提で、配列は下の strpos() などで止まる（PHP 8 は TypeError、7.4 は警告から 500）。
        // 配列（?b[]=x のようなリクエストの値、配列を入れたプレースホルダー、配列を返すスニペット）は、
        // 修飾子を当てずに空にする。修飾子の無いタグも配列は差し込まず空になるので、それとそろえる。
        // id( と id の省略形（:362）で始まる列は値を使わずに文書の項目を読むので、配列のまま当て、値も先に解析しない。
        // 括弧の中が空と評価されたときは、id 修飾子（applyDocumentModifier()）が配列なら空を返す
        if (!$this->startsWithIdModifier($modifiers)) {
            if (is_array($value)) {
                return '';
            }
            $value = $this->parseDocumentSource($value);
        }
        $this->srcValue = $value;
        $modifiers = trim($modifiers);
        $modifiers = ':' . trim($modifiers, ':');
        $modifiers = str_replace(["\r\n", "\r"], "\n", $modifiers);
        $modifiers = $this->splitEachModifiers($modifiers);

        // 引数の [+key+] の値（setModifiersVariable()）は、いちばん外側のタグの引数を読み終えるまで残す。
        // 入れ子の呼び出しで消すと、外側の残りの引数が読めない。
        // 入れ子では phx・dummy だけを足す（空のままだと parseText() が引数の [+dummy:…+] を読まない）
        if ($this->tagDepth === 1) {
            $this->placeholders = ['phx' => '', 'dummy' => ''];
        } else {
            $this->placeholders += ['phx' => '', 'dummy' => ''];
        }
        $this->condition = [];
        $this->conditionUsed = false;
        $this->vars = [];
        $this->vars['name'] = &$key;
        $value = $this->parsePhx($key, $value, $modifiers, $breakTags);
        $this->vars = [];
        return $value;
    }

    /**
     * 処理状態を $state の値にして $fn を動かす。終わったら（例外でも）、$fn のあとの値を $state に書き戻し、外側の値に戻す。
     * 入れ子の呼び出し（引数の中のタグ、修飾子として呼んだスニペットが解析したタグ）が、
     * 外側の修飾子が使っている途中の値を上書きしないようにする。
     * vars の中身は参照のまま戻るので、外側のスニペットは続けて値を書き換えられる
     */
    public function withState(ModifierState $state, callable $fn)
    {
        $outer = new ModifierState();
        $this->saveState($outer);
        $this->loadState($state);
        try {
            return $fn();
        } finally {
            $this->saveState($state);
            $this->loadState($outer);
        }
    }

    private function saveState(ModifierState $state)
    {
        $state->srcValue = $this->srcValue;
        $state->condition = $this->condition;
        $state->conditionUsed = $this->conditionUsed;
        $state->conditionAdded = $this->conditionAdded;
        $state->parseValueTags = $this->parseValueTags;
        $state->vars = $this->vars;
    }

    private function loadState(ModifierState $state)
    {
        $this->srcValue = $state->srcValue;
        $this->condition = $state->condition;
        $this->conditionUsed = $state->conditionUsed;
        $this->conditionAdded = $state->conditionAdded;
        $this->parseValueTags = $state->parseValueTags;
        $this->vars = $state->vars;
    }

    /**
     * PHP のチェーン（FilterChain）の入口。$name の修飾子を $value に 1 つ当てる。$state は当てたあとの状態に書き換わる。
     * 値・引数・名前のタグは解析しない。結果を覚える parsePhx() も通らない。決まりは assets/docs/modifiers.md
     *
     * @throws BadMethodCallException 使えない名前
     * @throws InvalidArgumentException 使えない引数
     */
    public function applyToChain(ModifierState $state, $value, $name, array $args)
    {
        $cmd = $this->resolveChainName($name);
        if (count($args) > 1 || is_array($args[0] ?? null)) {
            $args = $this->chainArguments($name, $cmd, $args);
            $run = function () use ($value, $cmd, $args) {
                return $this->runWithArguments($value, $cmd, $args);
            };
        } else {
            $opt = $this->chainOption($name, $cmd, $args[0] ?? null);
            $run = function () use ($value, $cmd, $opt) {
                return $this->runModifier('', $value, $cmd, $opt);
            };
        }

        $state->conditionAdded = false;
        $key = '';
        $state->vars['name'] = &$key;
        // 名前を積んでおくと、修飾子が解析したタグの循環の警告に出る。タグの入れ子ではないので tagDepth は増やさない
        $this->filterTrail[] = "filter():{$name}";
        try {
            $result = $this->withState($state, $run);
        } finally {
            array_pop($this->filterTrail);
        }
        return $result === null || is_scalar($result) ? (string) $result : $result;
    }

    // 組み込みの名前（小文字）→ 独自の修飾子 → _ を無視した組み込みの名前、の順に探す
    private function resolveChainName($name)
    {
        $cmd = strtolower($name);
        $loose = str_replace('_', '', $cmd);
        if ($loose === 'id' || $this->isIdShorthand($cmd)) {
            throw new BadMethodCallException(sprintf(
                '修飾子 %s は、読む項目をタグの名前で決めるので、PHP からは使えません。evo()->filter($id)->pagetitle() のように、文書の id を値にして項目の名前で読んでください。',
                $name
            ));
        }
        if ($cmd === 'encode_sha1') {
            return 'sha1';
        }
        if (isset(self::BUILTIN[$cmd])) {
            return $cmd;
        }
        if ($this->isCustomModifier($cmd)) {
            return $cmd;
        }
        foreach (self::BUILTIN as $builtin => $_) {
            if ($loose !== '' && str_replace('_', '', $builtin) === $loose) {
                return $builtin;
            }
        }
        if (isset(self::CHAIN_ALIASES[$loose])) {
            return self::CHAIN_ALIASES[$loose];
        }
        throw new BadMethodCallException(sprintf('修飾子 %s は見つかりません。', $name));
    }

    // 組み込みの処理より先に動く修飾子（スニペット・ファイル・addFilter()・チャンク）があるか
    private function isCustomModifier($cmd)
    {
        return $this->snippet_exists($cmd) || $this->chunk_exists($cmd);
    }

    // チェーンの 0 個か 1 個の引数を、タグの引数と同じ文字列にする
    private function chainOption($name, $cmd, $arg)
    {
        // この 2 つは、引数の false という文字で「しない」を表す
        if ($arg === false && in_array($cmd, ['nl2br', 'base64_decode'], true) && !$this->isCustomModifier($cmd)) {
            return 'false';
        }
        $opt = $this->chainString($name, $arg);
        if (in_array($cmd, ['math', 'calc'], true) && !$this->isCustomModifier($cmd)) {
            $this->assertMathExpression($opt);
        }
        return $opt;
    }

    // チェーンの 2 個以上の引数か配列の引数を確かめ、中の値を文字列にする
    private function chainArguments($name, $cmd, array $args)
    {
        // 独自の修飾子は引数を文字列として受けるので、組み込みが動くときだけ受ける
        $form = $this->isCustomModifier($cmd) ? '' : (self::CHAIN_ARGUMENTS[$cmd] ?? '');
        $toString = function ($arg) use ($name) {
            return $this->chainString($name, $arg);
        };
        if ($form === 'pair' && count($args) === 2) {
            return array_map($toString, $args);
        }
        if ($form === 'list' && count($args) === 1) {
            return [array_map($toString, $args[0])];
        }
        throw new InvalidArgumentException(sprintf(
            '修飾子 %s の引数の数か形が違います。使えるのは%sです。',
            $name,
            ['pair' => ' 1 個か 2 個の値', 'list' => ' 1 個の値か 1 個の配列'][$form] ?? ' 1 個までの値'
        ));
    }

    private function chainString($name, $arg)
    {
        if ($arg === null || is_scalar($arg) || (is_object($arg) && method_exists($arg, '__toString'))) {
            return (string) $arg;
        }
        throw new InvalidArgumentException(sprintf('修飾子 %s の引数に、文字列にできない値（%s）があります。', $name, gettype($arg)));
    }

    private function startsWithIdModifier($modifiers)
    {
        if (strpos($modifiers, 'id(') === 0) {
            return true;
        }
        // 先頭の修飾子の名前。/ の後ろが数字のもの（:1/5）は splitEachModifiers() が割り算として切り出すので、省略形にならない
        $cmd = trim(substr($modifiers, 0, strcspn($modifiers, ':(=')));
        return strpos($cmd, '/') === false && $this->isIdShorthand($cmd);
    }

    // 数字だけの修飾子の名前（:5 や :1/5）。id で文書を指す id 修飾子の省略形
    private function isIdShorthand($cmd)
    {
        return (bool) preg_match('@^[1-9][/0-9]*$@', $cmd);
    }

    private function syntax()
    {
        return new ModifierSyntax([$this, 'parseDocumentSource'], (int) (evo()->maxParserPasses ?: 10));
    }

    public function _getDelim($mode, $modifiers)
    {
        return $this->syntax()->getDelim($mode, $modifiers);
    }

    public function _getOpt($mode, $delim, $modifiers)
    {
        return $this->syntax()->getOpt($mode, $delim, $modifiers);
    }

    public function _getRemainModifiers($mode, $delim, $modifiers)
    {
        return $this->syntax()->getRemainModifiers($mode, $delim, $modifiers);
    }

    public function _fetchContent($string, $delim)
    {
        $len = strlen($delim);
        $string = $this->parseDocumentSource($string);
        return substr($string, strpos($string, $delim) + $len);
    }

    // 修飾子の列を名前と引数の組に分け、引数の中のタグを前の引数から順に展開する
    public function splitEachModifiers($modifiers)
    {
        $result = $this->syntax()->split($modifiers);
        foreach ($result as $i => $a) {
            $a['opt'] = $this->parseDocumentSource($a['opt']);
            $result[$i]['opt'] = evo()->parseText($a['opt'], $this->placeholders);
        }

        return $result;
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す。
    // リクエストの値（[[$_GET[...]]] など）で、:urldecode などで戻したタグを続く修飾子（:summary など）が解析しないため
    public function parsePhx($key, $value, $modifiers, $breakTags = false)
    {
        static $cache = [];
        $cacheKey = null;
        // 覚えるのは値が文字列・数などのときだけ（オブジェクトや配列は serialize() できないことがある）
        if (is_scalar($value) || $value === null) {
            // 値に本文などの長い文字列が入るので、キーには 128 ビットのハッシュを使う（32 ビットでは別の引数と重なりうる）。
            // serialize() は長さと型を含むので、名前・値・修飾子の境目がずれて同じ文字列になることもない。
            // タグの記号を崩すか・値のタグを解析するかで結果が変わるので、$breakTags と parseValueTags もキーに含める
            $cacheKey = md5(serialize([$key, $value, $modifiers, $breakTags, $this->parseValueTags]));
            if (isset($cache[$cacheKey])) {
                return $cache[$cacheKey];
            }
        }
        if (empty($modifiers)) {
            return '';
        }

        foreach ($modifiers as $m) {
            $lastKey = strtolower($m['cmd']);
        }

        $_ = explode(',', $this->condModifiers);
        if (in_array($lastKey, $_)) {
            $modifiers[] = ['cmd' => 'then', 'opt' => '1'];
            $modifiers[] = ['cmd' => 'else', 'opt' => '0'];
        }

        foreach ($modifiers as $i => $a) {
            $fstart = evo()->getMicroTime();
            $value = $this->Filter($key, $value, $a['cmd'], $a['opt']);
            if ($breakTags) {
                $value = evo()->breakTagDelimitersRecursive($value);
            }
            if (evo()->debug) {
                evo()->addLogEntry(
                    sprintf(
                        'evo()->filter->%s(:%s)',
                        __FUNCTION__,
                        $a['cmd']
                    ),
                    $fstart
                );
            }
        }
        // 覚えない組は保存しないので、上の読み出しで当たるのは覚えてよい組だけ（当たったときの判定は要らない）
        if ($cacheKey !== null && $this->isCacheablePhx($key, $modifiers)) {
            $cache[$cacheKey] = $value;
        }
        return $value;
    }

    // 結果が名前・値・修飾子だけで決まる組か。決まらない組を覚えると、同じ組の 2 回目に古い結果を返す
    private function isCacheablePhx($key, $modifiers)
    {
        // Filter() が値の代わりに今の文書の id を使う
        if ($key === 'documentObject') {
            return false;
        }
        foreach ($modifiers as $m) {
            $cmd = $m['cmd'];
            // 名前にタグを含むと、Filter() で解析するまで何の修飾子か決まらない
            if (strpos($cmd, '[') !== false || strpos($cmd, '{') !== false) {
                return false;
            }
            $opt = $m['opt'];
            $cmd = $this->normalizeCmd($cmd, $opt);
            if (in_array($cmd, self::PHX_UNCACHEABLE_MODIFIERS, true)) {
                return false;
            }
            // スニペット（DB・assets/modifiers などのファイル）を修飾子として呼ぶもの。中身は何でも書けるので、
            // 時刻・カウンター・ほかのプレースホルダーを見ると、同じ組でも結果が変わる。
            // コアの部品（extenders/modifiers/ の summary など）は値と修飾子だけで決まるので覚える
            // （組み込みの処理が includeMdfFile() で同じファイルを呼ぶ場合と扱いをそろえる）。
            // summary・addbreak は値に残ったタグを解析するが、値は phxFilter() が先に解析し切るので、
            // タグが残るのは :id(...) で始まる修飾子などに限られる。
            // Filter() で一度呼んだあとなので、snippetCache を見るだけで済む
            if ($this->snippet_exists($cmd) && !isset($this->coreModifierFiles[$cmd])) {
                return false;
            }
        }
        return true;
    }

    // Parser: modifier detection and eXtended processing if needed
    public function Filter($key, $value, $cmd, $opt = '')
    {
        if ($key === 'documentObject') {
            $value = evo()->documentIdentifier;
        }
        $cmd = $this->normalizeCmd($this->parseDocumentSource($cmd), $opt);
        $value = $this->runModifier($key, $value, $cmd, $opt);

        if ($value === null) {
            return '';
        }

        return str_replace('[+key+]', $key, $value);
    }

    // 独自のスニペット、チャンク、組み込みの順に探して当てる
    private function runModifier($key, $value, $cmd, $opt)
    {
        if ($this->snippet_exists($cmd)) {
            return $this->getValueFromPHP($key, $value, $cmd, $opt);
        }
        if ($this->chunk_exists($cmd)) {
            return strlen(trim($value)) ? $this->getValueFromHTML($key, $value, $cmd, $opt) : $value;
        }
        return $this->getValueFromPreset($key, $value, $cmd, $opt);
    }

    // 引数を文字列から切り出さずに、組み込みの修飾子を当てる（CHAIN_ARGUMENTS の修飾子。$args は chainArguments() の結果）
    private function runWithArguments($value, $cmd, array $args)
    {
        if ($this->isEmpty($cmd, $value)) {
            return '';
        }
        $this->key = '';
        $this->value = $value;
        $this->opt = $args;
        switch ($cmd) {
            case 'replace':
            case 'str_replace':
                return $this->replaceText($value, $args[0], $args[1]);
            case 'preg_replace':
            case 'regex_replace':
                return $this->replacePattern($value, $args[0], $args[1]);
            case 'limit':
            case 'trim_to':
                return $this->limitText($value, $args[0], $args[1]);
            case 'substr':
                return $this->substr($value, (int) $args[0], (int) $args[1]);
            case 'in':
            case 'in_array':
            case 'inarray':
                $this->addInCondition($value, $args[0]);
                return $value;
            case 'select':
            case 'switch':
                return $this->selectValue($value, $args[0]);
        }
        return $value;
    }

    // 修飾子の名前を Filter() で振り分ける形にそろえる。数字だけの名前（:5 や :1/5）は、id で文書を指す id 修飾子になる
    private function normalizeCmd($cmd, &$opt)
    {
        if ($this->isIdShorthand($cmd)) {
            if (strpos($cmd, '/') !== false) {
                $cmd = $this->substr($cmd, strrpos($cmd, '/') + 1);
            }
            $opt = $cmd;
            $cmd = 'id';
        }

        $cmd = strtolower($cmd);
        if ($cmd === 'encode_sha1') {
            $cmd = 'sha1';
        }
        return $cmd;
    }

    /**
     * ファイル系の修飾子が読むファイル（$isDir ならフォルダー）の実パス。読めない・許さない場所なら false。
     * サイトのルートの下（evo()->resolveSitePath() の決まり）に加え、メディアの置き場（rb_base_dir）の実体の下も読む。
     * content/ をシンボリックリンクでサイトの外へ出した構成のため（assets/docs/file-storage.md）。
     * rb_base_dir は利用者ごとの設定で変えられるので、システム設定の値だけを使う。@FILE・@INCLUDE はここを通らない
     */
    private function resolveFilePath($value, $isDir = false)
    {
        $mediaRoot = str_replace('[(base_path)]', MODX_BASE_PATH, (string)evo()->systemConfig('rb_base_dir', ''));
        return evo()->resolveSitePath($value, $isDir, $mediaRoot);
    }

    public function snippet_exists($cmd)
    {
        global $modx;

        if (!$cmd) {
            return 0;
        }

        if (isset($modx->snippetCache['phx:' . $cmd])) {
            if (!$modx->snippetCache['phx:' . $cmd]) {
                return 0;
            }
            return 1;
        }

        if (isset($modx->snippetCache[$cmd])) {
            if (!$modx->snippetCache[$cmd]) {
                return 0;
            }
            return 1;
        }

        $code = $this->getSnippetFromDB($cmd);
        if ($code) {
            require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
            $modx->snippetCache['phx:' . $cmd] = $code;
            $modx->snippetCache['phx:' . $cmd . 'Props'] = EvoElementProperties::runtimeValues($this->snippetRows[$cmd]);
            return 1;
        }

        $code = $this->getSnippetFromFile($cmd);
        if ($code) {
            $modx->snippetCache['phx:' . $cmd] = $code;
            $modx->snippetCache['phx:' . $cmd . 'Props'] = '';
            return 1;
        }

        $modx->snippetCache['phx:' . $cmd] = false;
        return 0;
    }

    public function chunk_exists($cmd)
    {
        if (evo()->getChunk('phx:' . $cmd)) {
            return 1;
        }

        if (evo()->getChunk($cmd) && strpos(evo()->getChunk($cmd), '[+value+]') !== false) {
            return 1;
        }

        return 0;
    }

    public function getValueFromPHP($key, $value, $cmd, $opt)
    {
        global $modx;

        $name = empty($modx->snippetCache['phx:' . $cmd]) ? $cmd : 'phx:' . $cmd;
        $code = $modx->snippetCache[$name];
        // ファイルの修飾子と addFilter() で足したものは要素ではないので、Props が無い（空の文字列のこともある）
        $properties = array_key_exists($name . 'Props', $modx->snippetCache) ? $modx->snippetCache[$name . 'Props'] : '';
        // manifest.json を読めない・requires を満たさないスニペットは動かさない
        if ($properties === null) {
            $row = $this->snippetRows[$cmd] ?? null;
            evo()->refuseElement('snippet', $row['name'] ?? $name, $row);
            return '';
        }
        $params = evo()->castBooleanParams(evo()->parseProperties($properties));

        $bufferLevel = ob_get_level();
        ob_start();
        // スニペットが参照（$this->vars['value']）で値を書き換えたかを見分けるための、元の値
        $original = $value;
        $this->setupEvalContext($value, $opt);
        // DB のスニペットは、普通に呼んだときと同じく、自分の設定値を event()->params で読める。終わったら外側の値に戻す
        $savedParams = null;
        if ($properties !== '') {
            $savedParams = evo()->event->saveParams();
            evo()->event->params = $params;
            evo()->event->callParams = [];
        }
        $completed = false;
        try {
            $return = $this->executeEvalCode($code, $cmd, $key, $value, $opt, $params);
            $msg = ob_get_contents();
            ob_end_clean();
            $completed = true;
        } finally {
            // 例外で抜けるときは、スニペットが開いたままのバッファも閉じる。呼び出し元は例外を捕まえて続けられる
            while (!$completed && ob_get_level() > $bufferLevel && ob_end_clean()) {
            }
            if ($savedParams !== null) {
                evo()->event->restoreParams($savedParams);
            }
        }

        if ($value === $original) {
            $value = $msg . $return;
        }

        return $value;
    }

    private function setupEvalContext(&$value, &$opt)
    {
        $this->vars['value'] = &$value;
        $this->vars['input'] = &$value;
        $this->vars['option'] = &$opt;
        $this->vars['options'] = &$opt;
    }

    private function executeEvalCode($code, $cmd, $key, $value, $opt, array $params)
    {
        $errorOccurred = false;

        set_error_handler(function($errno, $errstr, $errfile, $errline) use ($code, $cmd, $key, $value, $opt, &$errorOccurred) {
            $this->logEvalError($errno, $errstr, $errfile, $errline, $code, $cmd, $key, $value, $opt);
            // 非推奨と NOTICE は、ログに残すだけにして結果を使う（PHP の版を上げただけで出力が消えないように）
            if (!in_array($errno, [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE], true)) {
                $errorOccurred = true;
            }
            return true; // エラーを抑制（通常のエラーハンドラーに渡さない）
        });

        try {
            if (strpos($code, ';') !== false) {
                // evalされるコード内で使用される可能性がある変数
                global $modx;
                $options = $opt;
                $output = $value;
                $name = $key;
                // スニペットの設定値。修飾子の変数（$value・$opt など）と同じ名前のものは入れない
                extract($params, EXTR_SKIP);
                $return = @eval($code); // @ でPHP標準のエラー出力も抑制
            } else {
                $return = @call_user_func_array($code, $this->acceptedArguments($code, [$value, $opt]));
            }
        } finally {
            restore_error_handler();
        }

        // 警告（WARNING）以上のエラーが起きた場合は空文字列を返す
        if ($errorOccurred) {
            return '';
        }

        return $return;
    }

    // PHP の組み込み関数は、受け取れる数より多い引数を渡すとエラーになる
    private function acceptedArguments($function, array $args)
    {
        if (!function_exists($function)) {
            return $args;
        }
        $reflection = new ReflectionFunction($function);
        if (!$reflection->isInternal() || $reflection->isVariadic()) {
            return $args;
        }
        return array_slice($args, 0, $reflection->getNumberOfParameters());
    }

    private function logEvalError($errno, $errstr, $errfile, $errline, $code, $cmd, $key, $value, $opt)
    {
        $codeLines = explode("\n", $code);
        $errorContext = '';
        $contextRange = 3;

        $startLine = max(0, $errline - $contextRange - 1);
        $endLine = min(count($codeLines) - 1, $errline + $contextRange - 1);

        for ($i = $startLine; $i <= $endLine; $i++) {
            $lineNum = $i + 1;
            $marker = ($lineNum === $errline) ? '>>> ' : '    ';
            $errorContext .= sprintf("%s%d: %s\n", $marker, $lineNum, $codeLines[$i] ?: '');
        }

        $errorType = $this->getErrorTypeName($errno);
        $valuePreview = is_string($value) && strlen($value) > 100
            ? substr($value, 0, 100) . '...'
            : var_export($value, true);

        evo()->logEvent(
            0,
            2,
            "Modifier '{$cmd}' execution error\n\n" .
            "Error Type: {$errorType}\n" .
            "Error Message: {$errstr}\n" .
            "Error Line: {$errline}\n\n" .
            "Key: {$key}\n" .
            "Value: {$valuePreview}\n" .
            "Option: " . var_export($opt, true) . "\n\n" .
            "Code Context:\n{$errorContext}\n" .
            "Full Code:\n{$code}",
            'Modifier Execution Error'
        );
    }

    private function getErrorTypeName($errno)
    {
        $errorTypes = [
            E_ERROR => 'ERROR',
            E_WARNING => 'WARNING',
            E_PARSE => 'PARSE',
            E_NOTICE => 'NOTICE',
            E_CORE_ERROR => 'CORE_ERROR',
            E_CORE_WARNING => 'CORE_WARNING',
            E_COMPILE_ERROR => 'COMPILE_ERROR',
            E_COMPILE_WARNING => 'COMPILE_WARNING',
            E_USER_ERROR => 'USER_ERROR',
            E_USER_WARNING => 'USER_WARNING',
            E_USER_NOTICE => 'USER_NOTICE',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED => 'DEPRECATED',
            E_USER_DEPRECATED => 'USER_DEPRECATED',
        ];

        return $errorTypes[$errno] ?? 'UNKNOWN';
    }

    public function getSnippetFromDB($cmd)
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_snippets',
            sprintf('name=\'phx:%1$s\' OR name=\'%1$s\'', db()->escape($cmd)),
            '',
            1
        );
        $row = db()->getRow($rs);
        if (!$row) {
            return false;
        }

        $this->snippetRows[$cmd] = $row;
        require_once MODX_CORE_PATH . 'element_body.class.inc.php';
        return EvoElementBody::code('snippet', $row);
    }

    public function getSnippetFromFile($cmd)
    {
        $_ = [
            sprintf('%sassets/modifiers/mdf_%s.inc.php', MODX_BASE_PATH, $cmd),
            sprintf('%sassets/modifiers/%s.php', MODX_BASE_PATH, $cmd),
        ];
        // 条件系のモディファイアは組み込みの applyConditionModifier() で $this->condition に積む。
        // コアの同名ファイル（mdf_memberof.inc.php など）は真偽を返す部品なので、
        // 単独のスニペットとして動かすと条件が積まれず、then・else の条件式が空になる
        $corePath = sprintf('%sextenders/modifiers/mdf_%s.inc.php', MODX_CORE_PATH, $cmd);
        if (!in_array($cmd, explode(',', $this->condModifiers), true)) {
            $_[] = $corePath;
        }
        foreach ($_ as $mdf_path) {
            if (is_file($mdf_path)) {
                break;
            }
            $mdf_path = false;
        }

        if (empty($mdf_path)) {
            return false;
        }
        if ($mdf_path === $corePath) {
            $this->coreModifierFiles[$cmd] = true;
        }

        $code = trim(@file_get_contents($mdf_path));
        if (substr($code, 0, 5) === '<?php') {
            return substr($code, 6);
        }
        if (substr($code, 0, 2) === '<?') {
            return substr($code, 3);
        }
        if (substr($code, -2) === '?>') {
            return substr($code, 0, -2);
        }
        return $code;
    }

    public function getValueFromHTML($key, $value, $cmd, $opt)
    {
        if (evo()->getChunk('phx:' . $cmd)) {
            $html = evo()->getChunk('phx:' . $cmd);
        } elseif (evo()->getChunk($cmd) && strpos(evo()->getChunk($cmd), '[+value+]') !== false) {
            $html = evo()->getChunk($cmd);
        } else {
            return false;
        }

        return strtr($html, [
            '[+value+]' => $value, '[+output+]' => $value, '[+options+]' => $opt, '[+param+]' => $opt,
        ]);
    }

    // 引数（then・tpl など）の中の、値を差し込む記号を $value に置き換える。
    // 置き換えは 1 回だけで、差し込んだ値の中の記号（100%sale の %s など）には触れない
    private function insertValue($tpl, $value)
    {
        return strtr($tpl, ['[+value+]' => $value, '[+output+]' => $value, '{value}' => $value, '%s' => $value]);
    }

    public function isEmpty($cmd, $value)
    {
        if ($value !== '') {
            return false;
        }

        $_ = explode(
            ',',
            $this->condModifiers . ',_default,default,if,input,or,and,show,this,select,switch,then,else,id,ifempty,smart_desc,smart_description,summary'
        );
        if (in_array($cmd, $_)) {
            return false;
        }
        return true;
    }

    public function getValueFromPreset($key, $value, $cmd, $opt)
    {
        if ($this->isEmpty($cmd, $value)) {
            return '';
        }

        $this->key = $key;
        $this->value = $value;
        $this->opt = $opt;
        if (isset(self::BUILTIN[$cmd])) {
            $method = self::BUILTIN[$cmd];
            return $this->$method($key, $value, $cmd, $opt);
        }

        // If we haven't yet found the modifier, let's look elsewhere
        $_ = ['key' => $key, 'value' => $value, 'cmd' => $cmd, 'opt' => $opt];
        $_['url'] = serverv('REQUEST_URI');
        $_['ip'] = serverv('REMOTE_ADDR');
        $_['ua'] = user_agent();
        $_['docid'] = evo()->documentIdentifier;
        evo()->addLog('unparsed modifire', $_, 2);
        return $value;
    }

    public function includeMdfFile($cmd)
    {
        global $modx;
        $key = $this->key;
        $value = $this->value;
        $opt = $this->opt;
        return include(MODX_CORE_PATH . "extenders/modifiers/mdf_" . $cmd . ".inc.php");
    }

    public function parseDocumentSource($content = '')
    {
        if (strpos($content, '[') === false && strpos($content, '{') === false) {
            return $content;
        }

        // ここは値のタグを展開し切るので、展開の途中で同じ文字列に戻ると限りなく入れ子になる。戻ったら空を返す。
        // どのタグの値かはここでは分からないので、文字列そのもので見分ける
        return evo()->withExpansion(
            'text:' . md5($content),
            end($this->filterTrail) ?: '(modifier)',
            function () use ($content) {
                return $this->expandTags($content);
            }
        );
    }

    // 値のタグを展開してから加工する修飾子の部品（summary・addbreak）が使う。PHP のチェーンでは展開しない
    public function expandValueTags($value)
    {
        return $this->parseValueTags ? $this->parseDocumentSource($value) : $value;
    }

    private function expandTags($content)
    {
        global $modx;

        if (!$modx->maxParserPasses) {
            $modx->maxParserPasses = 10;
        }
        $bt = '';
        $i = 0;
        while ($bt !== $content) {
            $bt = $content;
            if ($modx->documentIdentifier && strpos($content, '[*') !== false) {
                $content = $modx->mergeDocumentContent($content);
            }
            if (strpos($content, '[(') !== false) {
                $content = $modx->mergeSettingsContent($content);
            }
            if (strpos($content, '{{') !== false) {
                $content = $modx->mergeChunkContent($content);
            }
            if (strpos($content, '[!') !== false) {
                $content = str_replace(['[!', '!]'], ['[[', ']]'], $content);
            }
            if (strpos($content, '[[') !== false) {
                $content = $modx->evalSnippets($content);
            }

            if ($content === $bt) {
                break;
            }
            if ($modx->maxParserPasses < $i) {
                break;
            }
            $i++;
        }
        return $content;
    }

    public function getDocumentObject($target = '', $field = 'pagetitle')
    {
        $target = trim($target);
        if (!$target) {
            $target = evo()->config('site_start');
        }

        if (!isset($this->documentObject[$target])) {
            $this->documentObject[$target] = evo()->getDocumentObject(
                preg_match('@^[1-9][0-9]*$@', $target) ? 'id' : 'alias',
                $target,
                'direct'
            );
        }

        // 文書が見つからない（false・空）ときは配列として読まず空を返す
        if (!is_array($this->documentObject[$target])) {
            return '';
        }

        if ($this->documentObject[$target]['publishedon'] == 0) {
            return '';
        }

        if (isset($this->documentObject[$target][$field])) {
            if (is_array($this->documentObject[$target][$field])) {
                $a = evo()->getTemplateVarOutput($field, $target);
                // TV を引けない（テンプレートに付いていない など）ときは空にする
                $this->documentObject[$target][$field] = is_array($a) ? ($a[$field] ?? '') : '';
            }
        } else {
            $this->documentObject[$target][$field] = false;
        }

        return $this->documentObject[$target][$field];
    }

    public function setPlaceholders($value = '', $key = '', $path = '')
    {
        if ($path !== '') {
            $key = $path . "." . $key;
        }
        if (is_array($value)) {
            foreach ($value as $subkey => $subval) {
                $this->setPlaceholders($subval, $subkey, $key);
            }
        } else {
            $this->setModifiersVariable($key, $value);
        }
    }

    // Sets a placeholder variable which can only be access by Modifiers
    public function setModifiersVariable($key, $value)
    {
        if ($key !== 'phx' && $key !== 'dummy') {
            $this->placeholders[$key] = $value;
        }
    }

    //mbstring
    private function substr($str, $s, $l = null)
    {
        if ($l === null) {
            $l = $this->strlen($str);
        }
        if (strpos($str, "\r") !== false) {
            $str = str_replace(["\r\n", "\r"], "\n", $str);
        }
        return mb_substr($str, $s, $l, evo()->config('modx_charset', 'utf-8'));
    }

    private function strpos($haystack, $needle, $offset = 0)
    {
        return mb_strpos(
            $haystack,
            $needle,
            $offset,
            evo()->config('modx_charset', 'utf-8')
        );
    }

    private function strlen($str)
    {
        return mb_strlen(
            str_replace("\r\n", "\n", $str),
            evo()->config('modx_charset', 'utf-8')
        );
    }

    private function strtolower($str)
    {
        return mb_strtolower($str);
    }

    private function strtoupper($str)
    {
        return mb_strtoupper($str);
    }

    private function ucfirst($str)
    {
        return mb_strtoupper(
                $this->substr(
                    $str,
                    0,
                    1
                )
            ) . $this->substr(
                $str,
                1,
                $this->strlen($str)
            );
    }

    private function lcfirst($str)
    {
        return mb_strtolower(
                $this->substr(
                    $str,
                    0,
                    1
                )
            ) . $this->substr(
                $str,
                1,
                $this->strlen($str)
            );
    }

    private function ucwords($str)
    {
        return mb_convert_case($str, MB_CASE_TITLE);
    }

    private function strrev($str)
    {
        preg_match_all('/./us', $str, $ar);
        return implode(array_reverse($ar[0]));
    }

    private function str_shuffle($str)
    {
        preg_match_all('/./us', $str, $ar);
        shuffle($ar[0]);
        return implode($ar[0]);
    }

    private function str_word_count($str)
    {
        return count(preg_split('~[^\p{L}\p{N}\']+~u', $str, -1, PREG_SPLIT_NO_EMPTY));
    }
}

// クラスはトレイトを使うので宣言の後ろで作る。$this は、このファイルを読み込んだ DocumentParser
$this->filter = new MODIFIERS;
