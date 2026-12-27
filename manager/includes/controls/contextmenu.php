<?php

/**
 * 共通のメニュー。popover（popover="manual"）で開く。部品の JS は manager/media/script/context-menu.js の EvoContextMenu。
 * - 右クリック・行のアイコン用: addItem()・addItems() で項目を足し、render() の出力を画面に置く。画面の JS が EvoContextMenu.bindRows() か
 *   EvoContextMenu.open() で開く
 * - ボタン用（右上のユーザーのメニューなど）: forButton() を呼び、addLink()・beginGroup()・addLabel()・addSeparator() で足す。
 *   ボタンには buttonAttributes() の属性を付ける。横に開く子のメニューは addSubmenu()、その中の 1 つを選ぶ項目は addChoice()
 */
class ContextMenu
{

    public $i;
    private $html;
    private $id;
    private $width;
    private $forButton = false;
    private static $assetsLoaded = false;

    public function __construct($id = 'cntxm', $width = 120)
    {
        $this->html = '';
        $this->width = is_numeric($width) ? intval($width) : 120;
        $this->id = $id;
        $this->i = 0;
    }

    /**
     * 部品の JS・CSS を、すでに出したものとして印を立てる（header.inc.php が全体のページで呼ぶ。render() は出さない）
     */
    public static function markAssetsLoaded()
    {
        self::$assetsLoaded = true;
    }

    /**
     * ボタンで開くメニューにする（開き方は EvoContextMenu の data-menu-button）
     */
    public function forButton()
    {
        $this->forButton = true;
        return $this;
    }

    /**
     * ボタンに付ける属性（開閉・読み上げ用）。値は出力の直前にエスケープする
     */
    public function buttonAttributes()
    {
        return 'data-menu-button="' . hsc($this->id) . '" aria-haspopup="menu" aria-expanded="false" aria-controls="' . hsc($this->id) . '"';
    }

    /**
     * $key を渡すと、項目に data-menu-item="$key" を付ける（開くときに、対象の状態で項目を出し分けるための印。
     * リソースの行メニューでは DocumentMenu のキー。context-menu.js の EvoContextMenu.applyState() が使う）
     */
    public function addItem($text, $action = "", $img = "", $disabled = 0, $key = '')
    {
        if (!$img) {
            $img = config('base_url') . style('tx');
        }
        if (substr($action, 0, 3) == "js:") {
            $action = substr($action, 3);
        } elseif (substr($action, 0, 3) == "hl:") {
            $action = "EvoShell.go('" . substr($action, 3) . "')";
        } else {
            $action = "EvoShell.go('{$action}')";
        }
        $action = " onmouseover=\"this.className='cntxMnuItemOver';\" onmouseout=\"this.className='cntxMnuItem';\" onclick=\"EvoContextMenu.hide('{$this->id}'); {$action};\"";
        if ($disabled) {
            $action = "";
        }
        $keyAttr = (string) $key !== '' ? " data-menu-item='" . hsc((string) $key) . "'" : '';
        $disabledAttr = $disabled ? " aria-disabled='true'" : '';
        $this->html .= "
            <div class='" . ($disabled ? "cntxMnuItemDisabled" : "cntxMnuItem") . "' role='menuitem' tabindex='-1'{$disabledAttr}{$keyAttr} {$action}>
                <img src='{$img}' align='absmiddle' />&nbsp;{$text}
            </div>
        ";
        $this->i++;
    }

    /**
     * 項目の配列（key・text・icon・separator）をまとめて足す。項目は $handler('<key>') を呼ぶ
     *
     * @param array[] $items DocumentMenu::items() と同じ形（key は呼び出し側が決める固定の文字列）
     * @param string $handler 項目を選んだときに呼ぶ JS の関数（キーを 1 つ受ける）
     */
    public function addItems(array $items, string $handler)
    {
        foreach ($items as $item) {
            if ($item['separator']) {
                $this->addSeparator();
            }
            $this->addItem($item['text'], sprintf("js:%s('%s')", $handler, $item['key']), $item['icon'], 0, $item['key']);
        }
    }

    /**
     * ボタンで開くメニューのリンクの項目。$text・$href と $attributes の値は文字として受けて、ここでエスケープする。
     *
     * @param array $attributes 足す属性（名前 => 値）。押すと POST する data-evo-post など（csrf.js）
     */
    public function addLink($text, $href, array $attributes = [])
    {
        $this->html .= sprintf(
            '<a class="cntxMnuItem" role="menuitem" tabindex="-1" href="%s"%s>%s</a>',
            hsc($href),
            $this->attributes($attributes),
            hsc($text)
        );
        $this->i++;
    }

    /**
     * 1 つを選ぶ項目（今の値に印が付く）。押してもメニューは閉じない。押したときの処理は、$attributes の data 属性を画面の JS が見て行う
     */
    public function addChoice($text, bool $checked, array $attributes = [])
    {
        $this->html .= sprintf(
            '<div class="cntxMnuItem cntxMnuChoice" role="menuitemradio" tabindex="-1" aria-checked="%s"%s>%s</div>',
            $checked ? 'true' : 'false',
            $this->attributes($attributes),
            hsc($text)
        );
        $this->i++;
    }

    /**
     * 横に開く子のメニュー $submenu を開く項目。子は 1 段だけ。$attributes は子のメニューの要素に足す
     */
    public function addSubmenu($text, ContextMenu $submenu, array $attributes = [])
    {
        $id = hsc($submenu->id);
        $this->html .= sprintf(
            '<div class="cntxMnuItem cntxMnuParent" role="menuitem" tabindex="-1" aria-haspopup="menu" aria-expanded="false" aria-controls="%s">%s</div>',
            $id,
            hsc($text)
        );
        $this->html .= sprintf(
            '<div id="%s" class="contextMenu" role="menu" popover="manual" aria-label="%s" style="min-width:%dpx"%s>%s</div>',
            $id,
            hsc($text),
            $submenu->width,
            $this->attributes($attributes),
            $submenu->html
        );
        $this->i++;
    }

    private function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . hsc($value) . '"';
        }
        return $html;
    }

    /**
     * ボタンで開くメニューの、項目のまとまり。$label は読み上げ用の名前で、画面には出ない。endGroup() で閉じる
     */
    public function beginGroup($label = '')
    {
        $this->html .= '<div role="group"' . ($label !== '' ? ' aria-label="' . hsc($label) . '"' : '') . '>';
    }

    public function endGroup()
    {
        $this->html .= '</div>';
    }

    /**
     * 押せない行（バージョンの表示など）。$title はホバーで出す説明
     */
    public function addLabel($text, $title = '')
    {
        $this->html .= sprintf(
            '<div class="cntxMnuLabel" role="none"%s>%s</div>',
            $title !== '' ? ' title="' . hsc($title) . '"' : '',
            hsc($text)
        );
    }

    /**
     * メニューの見出し（選んだ対象の名前など）。文字は開くときに JS が .cntxMnuTitle の textContent へ入れる。
     * 項目の出し分け（EvoContextMenu.applyState()）は、見出しを項目に数えない
     */
    public function addTitle()
    {
        $this->html .= "<div class='cntxMnuTitle' role='none'>&nbsp;</div>";
    }

    public function addSeparator()
    {
        $this->html .= "
            <div class='cntxMnuSeparator' role='separator'></div>
        ";
    }

    public function render()
    {
        // 部品の JS・CSS は、header.inc.php を通る全体のページ（markAssetsLoaded()）と、断片の応答（読み込み済みのページに差し込まれる）では出さない。
        // header.inc.php を通らないモジュール（完全な HTML を出すもの）では、1 ページで 1 回だけ出す。JS は二重に読んでも 1 回だけ登録する
        $assets = '';
        if (!self::$assetsLoaded && !evoIsPaneResponse()) {
            self::$assetsLoaded = true;
            $assets = '<link rel="stylesheet" type="text/css" href="' . hsc(manager_asset('media/style/common/context-menu.css')) . '" />'
                . '<script src="' . hsc(manager_asset('media/script/context-menu.js')) . '"></script>';
        }
        $button = $this->forButton ? ' data-menu-below' : '';
        return $assets . "<div id='" . hsc($this->id) . "' class='contextMenu' role='menu' popover='manual'{$button} style='min-width:{$this->width}px'>{$this->html}</div>";
    }

    public function getClientScriptObject()
    {
        return "EvoContextMenu.get('{$this->id}')";
    }
}
