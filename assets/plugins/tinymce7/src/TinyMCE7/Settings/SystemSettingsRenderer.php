<?php
declare(strict_types=1);

namespace TinyMCE7\Settings;

use TinyMCE7\Config\PreferenceResolver;
use TinyMCE7\Support\Language;

final class SystemSettingsRenderer
{
    private ?PreferenceResolver $preferences;
    private Language $language;

    public function __construct(?PreferenceResolver $preferences = null, ?Language $language = null)
    {
        $this->preferences = $preferences;
        $this->language = $language ?? new Language();
    }

    public function render(): string
    {
        $isSystemSettingsScreen = $this->isSystemSettingsScreen();
        // ユーザー設定画面では、表示中の管理者ではなく編集中のユーザーの値を出す。
        // 未設定の欄は空（グローバル設定を使用）のまま保存され、user_settings に入らない
        $preferences = $this->preferences
            ?? new PreferenceResolver(null, $isSystemSettingsScreen ? null : $this->editedUserSettings());

        $toolbarPreset = $isSystemSettingsScreen
            ? $preferences->detectToolbarPreset()
            : ($preferences->detectToolbarPresetSetting() ?? '');
        $current = $preferences->detectEnterMode();
        if ($current !== 'p' && $current !== 'br') {
            $current = '';
        }
        $menubarValue = $this->visibilityValue($isSystemSettingsScreen
            ? $preferences->detectMenubarPreference()
            : $preferences->detectMenubarPreferenceSetting());
        $toolbarVisibilityValue = $this->visibilityValue($isSystemSettingsScreen
            ? $preferences->detectToolbarVisibility()
            : $preferences->detectToolbarVisibilitySetting());
        $fieldId = 'tinymce7_entermode';
        $toolbarFieldId = 'tinymce7_toolbar_preset';
        $cssSelectorsFieldId = 'tinymce7_css_selectors';

        $toolbarOptions = [];
        foreach ($preferences->toolbarPresetNames() as $name) {
            $toolbarOptions[] = ['value' => $name, 'label' => $this->t("tinymce7_toolbar_{$name}", $name)];
        }
        if (!$isSystemSettingsScreen) {
            array_unshift($toolbarOptions, ['value' => '', 'label' => lang('user_use_config')]);
        }
        $options = [
            ['value' => '', 'label' => $isSystemSettingsScreen ? $this->t('tinymce7_entermode_default', 'TinyMCE default (paragraph)') : lang('user_use_config')],
            ['value' => 'p', 'label' => $this->t('tinymce7_entermode_p', 'Insert paragraph <p>')],
            ['value' => 'br', 'label' => $this->t('tinymce7_entermode_br', 'Insert line break <br>')],
        ];

        $html = [];
        $cssUrl = site_asset(MODX_BASE_URL . 'assets/plugins/tinymce7/css/tinymce7.settings.css');
        $html[] = '<link rel="stylesheet" type="text/css" href="' . hsc($cssUrl) . '">';
        // グローバル設定では、functions.js が「リッチテキストエディターの使用」の切り替えで出し入れする
        $html[] = '<table id="editorRow_TinyMCE7" class="settings-table" data-show-if="use_editor=1">';
        $html[] = '  <tr>';
        $html[] = '    <th colspan="2" class="tinymce7-settings__header"><h4 class="tinymce7-settings__title">' . hsc($this->t('tinymce7_settings_header', 'TinyMCE 7')) . '</h4></th>';
        $html[] = '  </tr>';
        $html[] = '  <tr>';
        $html[] = '    <th><label for="' . $toolbarFieldId . '">' . hsc($this->t('tinymce7_toolbar_label', 'Toolbar layout')) . '</label></th>';
        $html[] = '    <td>';
        $html[] = '      <select name="' . $toolbarFieldId . '" id="' . $toolbarFieldId . '" class="field-fixed-width">';

        foreach ($toolbarOptions as $option) {
            $value = hsc($option['value']);
            $label = hsc($option['label']);
            $selected = ($toolbarPreset === $option['value']) ? ' selected="selected"' : '';
            $html[] = '            <option value="' . $value . '"' . $selected . '>' . $label . '</option>';
        }

        $html[] = '      </select>';
        $html[] = '      <div>' . hsc($this->t('tinymce7_toolbar_description', 'Choose the TinyMCE 7 toolbar configuration.')) . '</div>';
        $html[] = '    </td>';
        $html[] = '  </tr>';
        $html = array_merge($html, $this->visibilityRow(
            'tinymce7_toolbar',
            $toolbarVisibilityValue,
            $this->t('tinymce7_toolbar_visibility_label', 'Toolbar visibility'),
            $this->t('tinymce7_toolbar_visibility_description', 'Choose whether TinyMCE 7 displays the toolbar.'),
            $isSystemSettingsScreen
        ));
        $html = array_merge($html, $this->visibilityRow(
            'tinymce7_menubar',
            $menubarValue,
            $this->t('tinymce7_menubar_label', 'Menubar visibility'),
            $this->t('tinymce7_menubar_description', 'Choose whether TinyMCE 7 displays the menubar.'),
            $isSystemSettingsScreen
        ));
        $html[] = '  <tr>';
        $html[] = '    <th><label for="' . $fieldId . '">' . hsc($this->t('tinymce7_entermode_label', 'Enter key behavior')) . '</label></th>';
        $html[] = '    <td>';
        $html[] = '      <select name="' . $fieldId . '" id="' . $fieldId . '" class="field-fixed-width">';

        foreach ($options as $option) {
            $value = hsc($option['value']);
            $label = hsc($option['label']);
            $selected = ($current === $option['value']) ? ' selected="selected"' : '';
            $html[] = '            <option value="' . $value . '"' . $selected . '>' . $label . '</option>';
        }

        $html[] = '      </select>';
        $html[] = '      <div>' . hsc($this->t('tinymce7_entermode_description', 'Choose how TinyMCE 7 handles the Enter key.')) . '</div>';
        $html[] = '    </td>';
        $html[] = '  </tr>';

        // 編集欄の body の id・クラス、CSSスタイルセレクタ、リンクの rel、iframe の sandbox、ひな形はサイト共通の設定なので、システム設定画面だけに出す
        if ($isSystemSettingsScreen) {
            $bodyFields = [
                'tinymce7_body_id' => [
                    $this->t('tinymce7_body_id_label', 'Editor body ID'),
                    $preferences->detectBodyId(),
                    $this->t('tinymce7_body_id_description', 'ID added to the body of the editing area.'),
                ],
                'tinymce7_body_class' => [
                    $this->t('tinymce7_body_class_label', 'Editor body class'),
                    $preferences->detectBodyClass(),
                    $this->t('tinymce7_body_class_description', 'Classes added to the body of the editing area.'),
                ],
            ];
            foreach ($bodyFields as $name => [$label, $value, $description]) {
                $html[] = '  <tr>';
                $html[] = '    <th><label for="' . $name . '">' . hsc($label) . '</label></th>';
                $html[] = '    <td>';
                $html[] = '      <input type="text" name="' . $name . '" id="' . $name . '" class="field-fixed-width" style="width:400px;" value="' . hsc($value) . '">';
                $html[] = '      <div>' . hsc($description) . '</div>';
                $html[] = '    </td>';
                $html[] = '  </tr>';
            }
            $html[] = '  <tr>';
            $html[] = '    <th><label for="' . $cssSelectorsFieldId . '">' . hsc($this->t('tinymce7_css_selectors_label', 'CSS style selectors')) . '</label></th>';
            $html[] = '    <td>';
            $html[] = '      <input type="text" name="' . $cssSelectorsFieldId . '" id="' . $cssSelectorsFieldId . '" class="field-fixed-width" style="width:400px;" value="' . hsc($preferences->detectCssSelectors()) . '">';
            $html[] = '      <div>' . hsc($this->t('tinymce7_css_selectors_description', 'Classes offered in the Formats list, as "Display name=class;Display name 2=class2".')) . '</div>';
            $html[] = '    </td>';
            $html[] = '  </tr>';
            $html[] = '  <tr>';
            $html[] = '    <th><label for="tinymce7_link_rel">' . hsc($this->t('tinymce7_link_rel_label', 'Link rel')) . '</label></th>';
            $html[] = '    <td>';
            $html[] = '      <input type="text" name="tinymce7_link_rel" id="tinymce7_link_rel" class="field-fixed-width" style="width:400px;" value="' . hsc($preferences->detectLinkRel()) . '">';
            $html[] = '      <div>' . hsc($this->t('tinymce7_link_rel_description', 'Values offered in the Rel list of the link dialog, as "Display name=value;Display name 2=value2".')) . '</div>';
            $html[] = '    </td>';
            $html[] = '  </tr>';
            $sandboxValue = $preferences->detectSandboxIframes() ? '1' : '0';
            $html[] = '  <tr>';
            $html[] = '    <th><label for="tinymce7_sandbox_iframes">' . hsc($this->t('tinymce7_sandbox_iframes_label', 'iframe sandbox')) . '</label></th>';
            $html[] = '    <td>';
            $html[] = '      <select name="tinymce7_sandbox_iframes" id="tinymce7_sandbox_iframes" class="field-fixed-width">';
            foreach (['1' => $this->t('tinymce7_sandbox_iframes_on', 'Add'), '0' => $this->t('tinymce7_sandbox_iframes_off', 'Do not add')] as $value => $label) {
                $selected = ($sandboxValue === (string)$value) ? ' selected="selected"' : '';
                $html[] = '            <option value="' . $value . '"' . $selected . '>' . hsc($label) . '</option>';
            }
            $html[] = '      </select>';
            $html[] = '      <div>' . hsc($this->t('tinymce7_sandbox_iframes_description', 'Whether to add the sandbox attribute to iframes in the content.')) . '</div>';
            $html[] = '    </td>';
            $html[] = '  </tr>';
            $keepScriptsValue = $preferences->detectKeepScripts() ? '1' : '0';
            $html[] = '  <tr>';
            $html[] = '    <th><label for="tinymce7_keep_scripts">' . hsc($this->t('tinymce7_keep_scripts_label', 'script and style')) . '</label></th>';
            $html[] = '    <td>';
            $html[] = '      <select name="tinymce7_keep_scripts" id="tinymce7_keep_scripts" class="field-fixed-width">';
            foreach (['0' => $this->t('tinymce7_keep_scripts_off', 'Remove'), '1' => $this->t('tinymce7_keep_scripts_on', 'Keep')] as $value => $label) {
                $selected = ($keepScriptsValue === (string)$value) ? ' selected="selected"' : '';
                $html[] = '            <option value="' . $value . '"' . $selected . '>' . hsc($label) . '</option>';
            }
            $html[] = '      </select>';
            $html[] = '      <div>' . hsc($this->t('tinymce7_keep_scripts_description', 'Whether to keep script and style elements in the content.')) . '</div>';
            $html[] = '    </td>';
            $html[] = '  </tr>';
            $html[] = '  <tr>';
            $html[] = '    <th>' . hsc($this->t('tinymce7_template_label', 'Templates')) . '</th>';
            $html[] = '    <td>';
            $templateFields = [
                'tinymce7_template_docs' => [$this->t('tinymce7_template_docs', 'Resource IDs'), implode(',', $preferences->detectTemplateDocIds())],
                'tinymce7_template_chunks' => [$this->t('tinymce7_template_chunks', 'Chunk names'), implode(',', $preferences->detectTemplateChunkNames())],
            ];
            foreach ($templateFields as $name => [$label, $value]) {
                $html[] = '      <div class="tinymce7-settings__template"><label><span>' . hsc($label) . '</span>'
                    . '<input type="text" class="field-fixed-width" name="' . $name . '" value="' . hsc($value) . '"></label></div>';
            }
            $html[] = '      <div class="tinymce7-settings__template"><label><span>' . hsc($this->t('tinymce7_template_category', 'Chunk category')) . '</span>'
                . '<select name="tinymce7_template_category_id" class="field-fixed-width">'
                . $this->categoryOptions($preferences->detectTemplateCategoryId())
                . '</select></label></div>';
            // 前の設定（名前）が残っているときは知らせる。保存すると、この欄の空の値で前の設定が空になり、知らせも消える
            $legacyName = $preferences->detectLegacyTemplateCategoryName();
            if ($legacyName !== '') {
                $html[] = '      <input type="hidden" name="tinymce7_template_category" value="">';
                $html[] = '      <div class="tinymce7-settings__template-notice warning" role="status">'
                    . hsc(sprintf($this->t('tinymce7_template_category_legacy_notice', 'No category named "%s" was found. Please choose the category again.'), $legacyName)) . '</div>';
            }
            $html[] = '      <div>' . hsc($this->t('tinymce7_template_description', 'Content registered here can be inserted from the "Insert template" button or the Insert menu. Separate multiple IDs or names with commas. When a category is chosen, all chunks in that category are listed.')) . '</div>';
            $html[] = '    </td>';
            $html[] = '  </tr>';
        }

        $html[] = '</table>';

        return implode("\n", $html);
    }

    /**
     * カテゴリーを選ぶ option（先頭は指定なし）。保存する値はカテゴリーの id
     */
    private function categoryOptions(int $currentId): string
    {
        $html = '<option value="0">' . hsc($this->t('tinymce7_template_category_none', 'None')) . '</option>';
        $found = false;
        foreach (manager()->getCategories() as $row) {
            $isCurrent = (int)$row['id'] === $currentId;
            $found = $found || $isCurrent;
            $html .= '<option value="' . (int)$row['id'] . '"' . ($isCurrent ? ' selected="selected"' : '') . '>' . hsc($row['category']) . '</option>';
        }
        // 選んでいたカテゴリーが削除されたときは、気づけるように選んだ状態で出す
        if ($currentId > 0 && !$found) {
            $html .= '<option value="' . $currentId . '" selected="selected">'
                . hsc(sprintf($this->t('tinymce7_template_category_missing', '(Category not found #%d)'), $currentId)) . '</option>';
        }

        return $html;
    }

    private function isSystemSettingsScreen(): bool
    {
        return function_exists('manager') && (int)manager()->action === 17;
    }

    /**
     * 編集中のユーザーの設定（ユーザー編集画面 a=11/12 とプロフィール a=74 がグローバル $usersettings に用意する）
     */
    private function editedUserSettings(): array
    {
        global $usersettings;

        return is_array($usersettings) ? $usersettings : [];
    }

    private function visibilityValue(?bool $visible): string
    {
        if ($visible === null) {
            return '';
        }

        return $visible ? '1' : '0';
    }

    /**
     * 表示する・表示しないを選ぶ行。ユーザー設定画面では「グローバル設定を使用」を先頭に足す
     */
    private function visibilityRow(string $fieldId, string $current, string $label, string $description, bool $isSystemSettingsScreen): array
    {
        $options = [
            ['value' => '1', 'label' => $this->t('tinymce7_visibility_show', 'Show')],
            ['value' => '0', 'label' => $this->t('tinymce7_visibility_hide', 'Hide')],
        ];
        if (!$isSystemSettingsScreen) {
            array_unshift($options, ['value' => '', 'label' => lang('user_use_config')]);
        }

        $html = [];
        $html[] = '  <tr>';
        $html[] = '    <th><label for="' . $fieldId . '">' . hsc($label) . '</label></th>';
        $html[] = '    <td>';
        $html[] = '      <select name="' . $fieldId . '" id="' . $fieldId . '" class="field-fixed-width">';

        foreach ($options as $option) {
            $selected = ($current === $option['value']) ? ' selected="selected"' : '';
            $html[] = '            <option value="' . hsc($option['value']) . '"' . $selected . '>' . hsc($option['label']) . '</option>';
        }

        $html[] = '      </select>';
        $html[] = '      <div>' . hsc($description) . '</div>';
        $html[] = '    </td>';
        $html[] = '  </tr>';

        return $html;
    }

    private function t(string $key, string $default): string
    {
        return $this->language->translate($key, $default);
    }
}
