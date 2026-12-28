<?php

trait ModifiersFileTrait
{
    private function applyFileModifier($key, $value, $cmd, $opt)
    {
        switch ($cmd) {
            case 'getimageinfo':
            case 'imageinfo':
                $path = $this->resolveFilePath($value);
                if ($path === false) {
                    return '';
                }
                $_ = getimagesize($path);
                if (!$_ || !$_[0]) {
                    return '';
                }
                // 表示上の大きさ(Orientation 5〜8 の JPEG は幅と高さが入れ替わる)
                [$info['width'], $info['height']] = image_display_size($path, $_);
                if ($info['width'] > $info['height']) {
                    $info['aspect'] = 'landscape';
                } elseif ($info['width'] < $info['height']) {
                    $info['aspect'] = 'portrait';
                } else {
                    $info['aspect'] = 'square';
                }
                switch ($_[2]) {
                    case IMAGETYPE_GIF:
                        $info['type'] = 'gif';
                        break;
                    case IMAGETYPE_JPEG:
                        $info['type'] = 'jpg';
                        break;
                    case IMAGETYPE_PNG:
                        $info['type'] = 'png';
                        break;
                    default:
                        $info['type'] = 'unknown';
                }
                $info['attrib'] = sprintf('width="%d" height="%d"', $info['width'], $info['height']);
                switch ($opt) {
                    case 'width':
                        return $info['width'];
                    case 'height':
                        return $info['height'];
                    case 'aspect':
                        return $info['aspect'];
                    case 'type':
                        return $info['type'];
                    case 'attrib':
                        return $info['attrib'];
                    default:
                        return print_r($info, true);
                }

            case 'file_get_contents':
            case 'readfile':
                $path = $this->resolveFilePath($value);
                if ($path === false) {
                    // ファイルでない値はそのまま返す。サイトの外・管理画面の下などのファイルは読まない
                    return is_file($value) ? '' : $value;
                }
                $value = $path;
                $ext = strtolower(substr($value, -4));
                if ($ext === '.php') {
                    exit('Can not read php file');
                }
                if ($ext === '.cgi') {
                    exit('Can not read cgi file');
                }
                return file_get_contents($value);
            case 'filesize':
                if ($value == '') {
                    return '';
                }
                $filename = $value;
                // フォルダーを指定したときは、値をそのフォルダーからの相対パスとみなす
                $opt = trim($opt, '/');
                if ($opt !== '') {
                    if (strpos($filename, MODX_SITE_URL) === 0) {
                        $filename = substr($filename, strlen(MODX_SITE_URL));
                    }
                    $filename = $opt . '/' . trim($filename, '/');
                }

                $filename = $this->resolveFilePath($filename);
                if ($filename !== false) {
                    clearstatcache();
                    return filesize($filename);
                }
                return '';
        }
        return $value;
    }
}
