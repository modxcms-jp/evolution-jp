<?php

// SystemEvent Class
class SystemEvent
{
    public $name;
    public $_propagate;
    public $_output;
    public $_globalVariables;
    public $activated;
    public $activePlugin;
    public $params = [];
    /** 今の要素を呼び出した側が書いた引数だけ（既定値・サイトの設定値・プリセットを含まない。値は書かれたまま）。入れた側が戻す */
    public $callParams = [];
    public $vars = [];
    public $cm = null;
    public $SystemAlertMsgQueque;
    public $returnedValues;

    public function __construct($name = '')
    {
        $this->_resetEventObject();
        $this->name = $name;
        $this->activePlugin = '';
    }

    // used for displaying a message to the user
    public function alert($msg)
    {
        if ($msg == '' || !is_array($this->SystemAlertMsgQueque)) {
            return;
        }
        $alert = [];
        // アラートは HTML として表示されるので、プラグイン名・イベント名は文字として扱う
        // （$msg は呼び出し側が組み立てた HTML を受け取る前提。差し込む値は呼び出し側でエスケープする）
        if ($this->name && $this->activePlugin) {
            $alert[] = sprintf(
                '<div><b>%s</b> - <span style="color:maroon;">%s</span></div>',
                hsc($this->activePlugin),
                hsc($this->name)
            );
        }
        $alert[] = sprintf('<div style="margin-left:10px;margin-top:3px;">%s</div>', $msg);
        $this->SystemAlertMsgQueque[] = implode('', $alert);
    }

    // used for rendering an out on the screen
    public function output($msg)
    {
        if (!is_object($this->cm)) {
            return;
        }
        $this->cm->addOutput($msg);
    }

    // get global variables
    public function getGlobalVariable($key)
    {
        if (isset($GLOBALS[$key])) {
            return $GLOBALS[$key];
        }
        return false;
    }

    // set global variables
    public function setGlobalVariable($key, $val, $now = 0)
    {
        if (!isset($GLOBALS[$key])) {
            return false;
        }
        if ($now === 1 || $now === 'now') {
            $GLOBALS[$key] = $val;
        } else {
            $this->_globalVariables[$key] = $val;
        }
        return true;
    }

    // set all global variables
    public function setAllGlobalVariables()
    {
        if (empty($this->_globalVariables)) {
            return false;
        }
        foreach ($this->_globalVariables as $key => $val) {
            $GLOBALS[$key] = $val;
        }
        return true;
    }

    public function stopPropagation()
    {
        $this->_propagate = false;
    }

    /** 要素に入る前の params・callParams を返す。要素から出るときに restoreParams() へ渡して戻す */
    public function saveParams()
    {
        return ['params' => $this->params, 'callParams' => $this->callParams];
    }

    public function restoreParams(array $saved)
    {
        $this->params = $saved['params'];
        $this->callParams = $saved['callParams'];
    }

    /**
     * イベントを呼び出す前の状態を返す。プラグインの中から別のイベントを呼んだあとに、restoreState() へ渡して外側の状態に戻す。
     * returnedValues は含めない。呼び出した側が、プラグインの入れた値を invokeEvent() のあとに読む場所のため
     */
    public function saveState()
    {
        return $this->saveParams() + [
            'name' => $this->name,
            'activePlugin' => $this->activePlugin,
            'propagate' => $this->_propagate,
            'output' => $this->_output,
            'globalVariables' => $this->_globalVariables,
        ];
    }

    public function restoreState(array $saved)
    {
        $this->restoreParams($saved);
        $this->name = $saved['name'];
        $this->activePlugin = $saved['activePlugin'];
        $this->_propagate = $saved['propagate'];
        $this->_output = $saved['output'];
        $this->_globalVariables = $saved['globalVariables'];
    }

    public function _resetEventObject()
    {
        unset ($this->returnedValues);
        $this->_output = '';
        $this->_globalVariables = [];
        $this->_propagate = true;
        $this->activated = false;
        $this->params = [];
    }

    public function getParam($key, $default = null)
    {
        if (!isset($this->params[$key])) {
            return $default;
        }
        if (strtolower($this->params[$key]) === 'false') {
            $this->params[$key] = false;
        }
        return $this->params[$key];
    }

    public function setParam($key, $value)
    {
        $this->params[$key] = $value;
    }

    public function param($key, $default = null)
    {
        return array_get($this->params ?? [], $key, $default);
    }
}
