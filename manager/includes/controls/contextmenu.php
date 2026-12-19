<?php

class ContextMenu
{

    public $i;
    private $html;
    private $id;
    private $width;
    private $visible;
    private static $scriptLoaded = false;

    public function __construct($id = 'cntxm', $width = 120, $visible = false)
    {
        $this->html = '';
        $this->visible = $visible ?: false;
        $this->width = is_numeric($width) ? intval($width) : 120;
        $this->id = $id;
        $this->i = 0;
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
        $action = " onmouseover=\"this.className='cntxMnuItemOver';\" onmouseout=\"this.className='cntxMnuItem';\" onclick=\"{$action}; EvoContextMenu.hide('{$this->id}');\"";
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

    public function addSeparator()
    {
        $this->html .= "
            <div class='cntxMnuSeparator' role='separator'></div>
        ";
    }

    public function render()
    {
        // 部品の JS は 1 ページで 1 回だけ読む
        $script = '';
        if (!self::$scriptLoaded) {
            self::$scriptLoaded = true;
            $script = '<script src="' . hsc(manager_asset('media/script/context-menu.js')) . '"></script>';
        }
        return $script .
            "<div id='{$this->id}' class='contextMenu' role='menu' style='min-width:{$this->width}px; visibility:" . ($this->visible ? 'visible' : 'hidden') . "'>{$this->html}</div>";
    }

    public function getClientScriptObject()
    {
        return "EvoContextMenu.get('{$this->id}')";
    }
}
