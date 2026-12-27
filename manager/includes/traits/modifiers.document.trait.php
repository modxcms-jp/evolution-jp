<?php

trait ModifiersDocumentTrait
{
    private function applyDocumentModifier($key, $value, $cmd, $opt)
    {
        switch ($cmd) {
            case 'id':
                if ($opt) {
                    return $this->getDocumentObject($opt, $key);
                }
                // 括弧の中が空なら値をそのまま返すので、配列は続く修飾子に渡さず空にする
                if (is_array($value)) {
                    return '';
                }
                break;
            case 'type':
            case 'contenttype':
            case 'pagetitle':
            case 'longtitle':
            case 'description':
            case 'alias':
            case 'introtext':
            case 'link_attributes':
            case 'published':
            case 'pub_date':
            case 'unpub_date':
            case 'parent':
            case 'isfolder':
            case 'content':
            case 'richtext':
            case 'template':
            case 'menuindex':
            case 'searchable':
            case 'cacheable':
            case 'createdby':
            case 'createdon':
            case 'editedby':
            case 'editedon':
            case 'deleted':
            case 'deletedon':
            case 'deletedby':
            case 'publishedon':
            case 'publishedby':
            case 'menutitle':
            case 'donthit':
            case 'privateweb':
            case 'privatemgr':
            case 'content_dispo':
            case 'hidemenu':
                if ($cmd === 'contenttype') {
                    $cmd = 'contentType';
                }
                return $this->getDocumentObject($value, $cmd);
            case 'title':
                $pagetitle = $this->getDocumentObject($value, 'pagetitle');
                $longtitle = $this->getDocumentObject($value, 'longtitle');
                return $longtitle ? $longtitle : $pagetitle;
            case 'shorttitle':
                $pagetitle = $this->getDocumentObject($value, 'pagetitle');
                $menutitle = $this->getDocumentObject($value, 'menutitle');
                return $menutitle ? $menutitle : $pagetitle;
            case 'templatename':
                $rs = db()->select('templatename', '[+prefix+]site_templates', "id='" . $value . "'");
                $templateName = db()->getValue($rs);
                return !$templateName ? '(blank)' : $templateName;
            case 'getfield':
                if (!$opt) {
                    $opt = 'content';
                }
                return evo()->getField($opt, $value);
            case 'children':
            case 'childids':
                if ($value == '') {
                    $value = 0;
                } // 値がない場合はルートと見なす
                $published = 1;
                if ($opt == '') {
                    $opt = 'page';
                }
                $options = explode(',', $opt);
                $where = [];
                foreach ($options as $option) {
                    switch (trim($option)) {
                        case 'page':
                        case '!folder':
                        case '!isfolder':
                            $where[] = 'sc.isfolder=0';
                            break;
                        case 'folder':
                        case 'isfolder':
                            $where[] = 'sc.isfolder=1';
                            break;
                        case  'menu':
                        case  'show_menu':
                            $where[] = 'sc.hidemenu=0';
                            break;
                        case '!menu':
                        case '!show_menu':
                            $where[] = 'sc.hidemenu=1';
                            break;
                        case  'published':
                            $published = 1;
                            break;
                        case '!published':
                            $published = 0;
                            break;
                    }
                }
                $where = implode(' AND ', $where);
                $children = evo()->getDocumentChildren($value, $published, '0', 'id', $where);
                $result = [];
                foreach ((array)$children as $child) {
                    $result[] = $child['id'];
                }
                return implode(',', $result);
            case 'fullurl':
                if (!is_numeric($value)) {
                    return $value;
                }
                return evo()->makeUrl($value);
            case 'makeurl':
                if (!is_numeric($value)) {
                    return $value;
                }
                if (!$opt) {
                    $opt = 'full';
                }
                return evo()->makeUrl($value, '', '', $opt);
        }
        return $value;
    }
}
