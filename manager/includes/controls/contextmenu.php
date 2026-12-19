<?php

/**
 * 共通のメニュー。popover で開く（部品の JS は manager/media/script/context-menu.js の EvoContextMenu）。
 * - 右クリック・行のアイコン用: addItem() で項目を足し、render() の出力を画面に置く。画面の JS が EvoContextMenu.show(id, x, y) で出す
 * - ボタン用（右上のユーザーのメニューなど）: forButton() を呼び、addLink()・addLabel()・addSeparator() で足す。
 *   ボタンには buttonAttributes() の属性を付ける（popovertarget で開閉する）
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
     * ボタンで開くメニューにする（項目は role="menuitem"。popover="auto"）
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
        $id = hsc($this->id);
        return 'popovertarget="' . $id . '" aria-haspopup="menu" aria-expanded="false" aria-controls="' . $id . '"';
    }

    /**
     * $key を渡すと、項目に data-menu-item="$key" を付ける（開くときに、対象の状態で項目を出し分けるための印。
     * リソースの行メニューでは DocumentMenu のキー。document-actions.js の EvoDocumentActions.applyMenuState() が使う）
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
        $action = " onmouseover=\"this.className='cntxMnuItemOver';\" onmouseout=\"this.className='cntxMnuItem';\" onclick=\"{$action}; EvoContextMenu.hide('{$this->id}');\"";
        if ($disabled) {
            $action = "";
        }
        $keyAttr = (string) $key !== '' ? " data-menu-item='" . hsc((string) $key) . "'" : '';
        $this->html .= "
            <div class='" . ($disabled ? "cntxMnuItemDisabled" : "cntxMnuItem") . "'{$keyAttr} {$action}>
                <img src='{$img}' align='absmiddle' />&nbsp;{$text}
            </div>
        ";
        $this->i++;
    }

    /**
     * ボタンで開くメニューのリンクの項目。$text・$href は文字として受けて、ここでエスケープする。
     * $post: true なら、押すと POST してページ全体を読み直す（ログアウトなど。data-evo-post="full"）
     */
    public function addLink($text, $href, $post = false)
    {
        $this->html .= sprintf(
            '<a class="cntxMnuItem" role="menuitem" tabindex="-1" href="%s"%s>%s</a>',
            hsc($href),
            $post ? ' data-evo-post="full"' : '',
            hsc($text)
        );
        $this->i++;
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

    public function addSeparator()
    {
        $this->html .= "
            <div class='cntxMnuSeparator' role='separator'></div>
        ";
    }

    public function render()
    {
        // 部品の JS・CSS は 1 ページで 1 回だけ出す（header.inc.php を通らないモジュールでも使えるように。JS は二重に読んでも 1 回だけ登録する）
        $assets = '';
        if (!self::$assetsLoaded) {
            self::$assetsLoaded = true;
            $assets = '<link rel="stylesheet" type="text/css" href="' . hsc(manager_asset('media/style/common/context-menu.css')) . '" />'
                . '<script src="' . hsc(manager_asset('media/script/context-menu.js')) . '"></script>';
        }
        $attrs = $this->forButton
            ? " role='menu' popover='auto' data-menu-button"
            : " popover='manual'";
        return $assets . "<div id='" . hsc($this->id) . "' class='contextMenu'{$attrs} style='min-width:{$this->width}px'>{$this->html}</div>";
    }

    public function getClientScriptObject()
    {
        return "EvoContextMenu.get('{$this->id}')";
    }
}
