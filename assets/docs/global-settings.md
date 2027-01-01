# システム設定の拡張

新しいシステム設定を追加する際の手順。

## 1. デフォルト値の定義

`manager/includes/default.config.php` に追加:

```php
'new_setting_name' => 'default_value',
```

新しい設定は原則ここに足す（既定値の正本は `default.config.php` の 1 か所。読み込み時に補われるので、インストールやアップデートで行を足さない。管理画面でシステム設定を保存したときは、画面に無いキーも含めて、既定値が DB に書かれる）。

言語ごとに文面が違うもの（`site_slogan`・`site_unavailable_message`・`emailsubject`・`websignupemail_message`・`webpwdreminder_message`）は `default.config.php` に置けない。インストールと、既存のサイトを上げる手順（`EvoSetup::seedLanguageTexts()`。Web のインストーラー・アップデーターと CLI の `migrate` が呼ぶ）が、`system_settings` に行が無いときだけ、そのサイトの管理画面の言語ファイルの文面を入れる（設定を保存しなくてよい。既にある行は、空にしたものも書き換えない）。設定名と言語キーの対応は `EvoSettingsForm::LANGUAGE_TEXT_KEYS` が正本で、設定画面の定義もこれを使う。

## 2. 言語ファイルへの追加

`manager/includes/lang/ja/settings.php` と `manager/includes/lang/en/settings.php` に追加（変更履歴やログインのように機能ごとのファイルがある機能の設定は、そのファイルに足す。`assets/docs/ui-wording.md` の「変えるときの確かめ」）:

```php
"setting_new_setting_name" => '設定名',
"setting_new_setting_name_desc" => '設定の説明文',
```

## 3. 設定画面への表示

画面は `manager/includes/settings_form.definition.inc.php`（設定の定義）を、`manager/includes/settings_form.class.inc.php` の `EvoSettingsForm` が HTML にして出す。HTML は手で書かず、定義のタブの `rows` に 1 行足す:

```php
[
    'key' => 'new_setting_name',
    'type' => 'yesno',
    'label' => lang('setting_new_setting_name'),
    'desc' => lang('setting_new_setting_name_desc'),
],
```

- `key`: 設定キー。送る欄の名前になり、値は `system_settings` の同じ名前から出る
- `type`: `static`（自動で決まる値の表示だけ。`value` に出す値を書く。欄を持たず、保存しない）・`text`・`textarea`・`radio`・`yesno`（はい／いいえ）・`enabled`（有効／無効）・`select` のほか、特別な行の型（`path`・`lang_text`・`content_types`・`template`・`password`・`checkboxes`）。`checkboxes` は複数のチェックボックスで、`options`（値 => 表示名）の各項目を `name="<キー>[]"` で出し、値は選んだ値を「,」でつないだ文字列（`allowed_days` の `"1,3,7"`。保存の処理が `name[]` の配列を「,」でつなぐ）
- `label`・`desc`: 見出しと説明。説明は行の部品の `help`（値の下の灰色の説明）に入る。言語ファイルとコードからだけ来る信頼する HTML として出る。説明の前に `<br/>` を置いたり、`<p>`・`<div>` で包んだりしない（間は `help` が取る）。説明の無い行は `desc` を書かない（`'<br/>'` だけの `desc` を書かない）。DB や環境の値を文に差し込むときは、`desc` に関数（`static function (array $values) { … }`）を書き、その中で `hsc()` する
- `options`: `radio`・`select` の `[値 => 表示]`（`select` は `[グループ名 => [値 => 表示]]` で optgroup）。DB やファイルから取る一覧（テーマ・言語・ロールなど）は関数にする（`EvoSettingsForm::themes()`・`roles()`・`languages()`）。値と表示は `hsc()` される
- `default`: 値が無い・空のときの値（文字列か関数）。`default.config.php` にあるキーには書かない（既定値の正本は `default.config.php`。画面の値はそれを下敷きにする）。`size`: `text` の maxlength（10 以下なら欄の幅を em で決める）。`maxlength`: `text` の maxlength だけを決める（既定は `size`。`0` なら属性を出さず、長さに上限を付けない）。`attr`: 欄に足す属性 `[名前 => 値]`（値は `hsc()` される）
- `after`: `text` の欄の後ろに出す文字列（単位など）。`toInput`・`fromInput`: 保存の形と欄の形が違う設定（`upload_maxsize` はバイトで保存し、欄は MB の数）の変換の関数。`toInput` は保存の値 → 欄の値、`fromInput` は欄の値 → 保存の値（読めない値は `null`）。変換は行だけに書く。保存処理（`save_settiongs()`・`saveUserSettings()`）は全部の名前を `EvoSettingsForm::storedValue($key, $value)` に通し（`fromInput` の無い名前はそのまま返る。null は保存せず今の値を残す）、差し戻しは `EvoSettingsForm::restoredValues($formValues)` でまとめて保存の形に戻す
- `rule`: `text` の値の決まり。種類と書き方は `assets/docs/request-input.md` の「値の決まりを確かめる」。保存のときに、今の値から変えた項目だけを `EvoSettingsForm::problems()` が確かめ、合わなければ何も保存せずに、入力を残して設定画面へ戻す。比べるのは欄に入力した形の値（`fromInput` を通す前）。確かめるのはシステム設定の画面だけで、ユーザー編集画面・プロフィールは、まだ確かめない
- `showIf`: `['use_browser', '1']` のように書くと、そのラジオがその値のときだけ行を出す。出し入れは `manager/actions/tool/mutate_settings/functions.js` が `data-show-if` を見て行う。プラグインが出す HTML も同じ属性を付ければ、読み込み時とラジオを切り替えたときに一緒に出し入れされる
- タブの中を小見出しで分けるときは、`sections` の section の `title` に `lang('settings_section_…')` を書く（`null` なら見出しなし）。文言は `label` と同じ信頼する HTML
- 設定でない欄（hidden など）は、`key` の行にしなければ保存されない（保存されるキーは「5. 保存されるキー」）

入力エラーで保存が止まって画面に戻ったときの打った値は、`EvoSettingsForm::systemValues()` が行に重ねるので、行ごとの対応は要らない。ただし `password` 型（`smtppw`）は伏せ字のまま。

### ユーザー編集画面・プロフィールにも出す行

ユーザーごとに変えられる設定（`user_settings` に入る）は、同じ行をユーザー編集画面（`a=11`・`a=12`）とプロフィール（`a=74`）でも描く。画面側は手書きせず、`new EvoSettingsForm(EvoSettingsForm::definition(), <そのユーザーの値>, EvoSettingsForm::storedValues(), 'user')`（プロフィールは `'profile'`）の `render()` を出す。`<そのユーザーの値>` は差し戻し込みの値、`storedValues()` はシステム設定の値（条件の判定と「システム設定に従う」の先の値）。`table.settings-table` の見た目は共通の CSS（`theme-base.css` の `.settings-table`）が決めるので、画面で `<style>` を出さない。

行の項目:

- `scope`: その行を出す画面の配列（`system`・`user`・`profile`・`web`。既定は `['system']`）。ユーザーに変えさせる行に `user`・`profile` を足す。ユーザーにしか無い設定（`manager_login_startup`）は `['user', 'profile']` だけにする。`web` は Web ユーザーの編集画面（`a=87`・`a=88`）で、値は Web ユーザーの設定（`web_user_settings`）。`new EvoSettingsForm(EvoSettingsForm::definition(), <その Web ユーザーの設定>, EvoSettingsForm::storedValues(), 'web')` で描き、描き方は user・profile と同じ（system 以外の描き方）。Web ユーザーの保存（`save_web_user.processor.php`）は `EvoSettingsForm::names('web')` の名前だけを `web_user_settings` に保存する（空の値は行を消す）。`login_home` は `['web']` だけ、`allowed_ip`・`allowed_days` は `['user', 'web']`
- `userDefault`: `true` にすると、「システム設定に従う」のチェックボックス `default_<キー>` を付ける。ユーザーの値が無いときにチェックが付き、差し戻した画面では送ったときのチェックを優先する。保存の処理（`save_user.functions.php`）は `EvoSettingsForm::userDefaultNames()` でこの行を読み、`default_<キー>` を受ける
- `userAttr`: user・profile のときだけ欄に足す属性（`attr` に重なる）
- `userValue`: user・profile の欄の値を決める関数 `function (array $values, array $stored): string`（`$values` はそのユーザーの値、`$stored` はシステム設定）。ユーザーの値が無いときにシステム設定の値を見せたいときに使う
- `userDesc`: user・profile のときの説明（`desc` の代わり）
- タブの `eventScope`: そのタブの `event` を呼ぶ画面の配列（既定は `['system']`）。エディターのタブだけ `['system', 'user', 'profile']`（`OnInterfaceSettingsRender` の欄をユーザー画面にも出す）

user・profile の描き方（システム設定との違い）:

- その scope の行だけを、システム設定と同じタブ名・小見出し・順で出す。行の無い小見出しとタブは出さない
- 条件の行（`showIf`）は、システム設定の値で初めから出すか隠すかだけを決め、切り替えはしない。小見出しの行がすべて隠れるときは小見出しと表も隠し、タブの中がすべて隠れるときはタブの見出しも隠す。行は送るために残す（JS が動かず `changed_settings` が届かないときは、保存は送られた値から作り直すので、送らないと設定が消える）
- `select` の先頭に「システム設定に従う」（値は空）を足し、空の値を `default` で補わない。`path` 型は既定値の表示とリセットの無い文字の欄になる。`options` が `null` を返すとき、システム設定は欄を出さないが、ユーザー画面は `fallbackOptions`（`which_editor` は `none`）を選択肢にして欄を残す
- 表には `class="settings-table user-scope"` が付く。文字の欄の幅は 250px で、`theme-base.css` の `.settings-table td input[type=text]` が決める（システム設定は表でなく縦並びの行で、幅は `settings-screen.css` の `.field-row--stacked` が決める。幅を変えたい行は `attr`・`userAttr` に `style` を書く）
- ユーザー画面では `functions.js` を読まないので、プラグインの出力の `data-show-if` は切り替わらない。TinyMCE 7 の表は `use_editor` が「いいえ」でも出る
- `EvoSettingsForm::names($scope)` は、その scope の画面に出す設定キー（`user` は、管理ユーザーだけの「ユーザー」タブの行 `allow_manager_access`・`allowed_parents`・`allowed_ip`・`allowed_days` を含む。`scope` を `['user']` だけにした行）。ユーザー編集画面・プロフィールの保存（`save_user.functions.php` の `allowedSettingNames()`）は、これに、画面を表示したときにプラグインのイベントの出力から取った欄の名前（セッションの `pluginSettingNames.<scope>`）を足した名前だけをユーザー設定として受ける。一覧に無い名前の行は、保存しても消さずに残す
- プラグインが JS で足した欄は、イベントの出力に無いのでユーザー設定に入らない。欄はイベントの HTML に書く
- プラグインの欄の名前に、本体のフォームの名前（`csrf_token`・`mode`・`userid` など）を使わない。イベントの出力にある名前はそのままユーザー設定として保存される

ユーザー画面のタブ構成: `a=12` は 管理画面（表示）・エディター・ファイル（ファイルピッカー・ファイルマネージャー・アップロード）、`a=74` は 管理画面（表示）・エディター。ユーザーごとに変えられない行（HTML エクスポート・スナップショット、システム全体の設定）は出ない。

## 4. 設定値の反映

- **DB に行が無い設定**: 読み込み時（`DocumentParser::getSettings()`）に `default.config.php` の値で補われる（言語ごとに文面が違うものは補われない。「1. デフォルト値の定義」を参照）。新規インストールも、設定を足した後の既存インストールも同じで、システム設定を保存しなくてよい
- **アップデーターは行を足さない**: 足すと、今後の既定の変更が届かなくなる（既定の値を書き写す目的では行を足さない）。例外は 2 つ。言語ごとに文面が違うものは、行が無いときだけ入れる（「1. デフォルト値の定義」を参照）。既定値を変更するときは、既存のサイトの動作を維持するため、設定が存在しないサイトに従来の設定値を追加するマイグレーションを置く（例: `20261213_100000_keep_relative_link_tag_url.php` の `link_tag_url`）
- 保存した値（空にした値も）は DB が優先される
- **フレンドリー URL の `.htaccess`**: フレンドリー URL は標準なので、Web のインストーラー・アップデーター（`EvoSetup::ensureHtaccess()`）が、`.htaccess` が無いときは `sample.htaccess` から置く（IIS では置かない）。既にある `.htaccess` に書き換えの規則（`RewriteEngine`）が無いときは、`sample.htaccess` の目印（`# BEGIN MODX` 〜 `# END MODX`）で囲んだ部分を末尾に足し、それより前の行は変えない。本体が書き換えるのは目印の中だけで、目印の外に利用者が書いた規則には触らない。足せない（書き込めない・`sample.htaccess` が無い）ときは、結果の画面と設定の保存で、足すよう案内する。設定の保存（`save_settings.processor.php`）でも `friendly_urls` が `1` のときに置き、既にある `.htaccess` の `RewriteBase` を合わせる（目印があればその中だけ）。どちらも `manager/includes/htaccess.class.inc.php` の `EvoHtaccess::ensure()`。CLI の `php evo.php migrate`（と `system:upgrade`）は、`--base-url` でサイトの設置場所を渡したときだけ Web のアップデーターと同じ `EvoSetup::ensureHtaccess()` を通す（アップデート待ちでなくても通す）。渡さなければ書き換えず、無い・規則が無いときに警告だけを出す（`EvoHtaccess::state()`）。配布物の名前は `sample.htaccess` のまま（上書き展開で利用者の `.htaccess` を消さないため）。規則は `<IfModule mod_rewrite.c>` で囲まない（mod_rewrite が無いときに黙って 404 に落ちると、原因に気づけないため）

## 5. 保存されるキー

システム設定の保存（`save_settings.processor.php` の `allowedSettingNames()`）は、次のキーだけを `system_settings` に書く。

- 定義の `system` の行の `key`（`EvoSettingsForm::names('system')`）と、`default.config.php` のキー、`site_id`・`settings_version`
- プラグインが `OnSiteSettingsRender`・`OnSystemSettingsRender` などで出した HTML にある欄の名前。画面を表示したときに、イベントの出力から取ってセッションの `pluginSettingNames.system` に覚える

プラグインの欄は、イベントの HTML に書く。JS であとから足した欄と、`disabled` を付けて出した欄（JS で有効にしても）は保存されない。画面の HTML に無いキーが送られたときは、保存せずに、名前をシステムログに残す（`Settings not saved because …`）。前からある行は消さない。

## システム設定の画面の組み方

画面はシェルの大きいモーダルで開く（開き方・未保存の確認は `manager-shell.md` の「モーダルで開く画面」）。保存してもモーダルは開いたままにする。画面の枠に効く設定（言語・テーマ・文字の向き・文字コード・帯の位置・ツリーの幅と開閉）を変えたときは、管理画面ごと読み直す。

同時の編集は、編集中の印でなく、保存のときの照合で防ぐ。画面を表示したときの保存値の、項目ごとのハッシュ（`EvoSettingsForm::snapshot()`。画面で扱うキーとプラグインの欄だけで、`static` の行と自動で決まる値は含めない）をセッションに控え、画面には番号（`settings_snapshot`）だけを持たせる。番号は表示ごと（タブごと）に作り、新しいものから 10 件を残す。ハッシュは画面に出る値で取り、行が無い・空の項目は画面の既定値にする（何も変えずに保存されただけの項目を、変わったと扱わない）。保存を断って出し直す画面は、断ったときの保存値の控えを引き継ぐ。保存のときに値の違う項目があれば、何も保存せずに、その項目は今の保存値、ほかの項目は入力のまま出し直し、項目名（プラグインの欄は設定キー）を知らせる。入力の誤りの理由も一緒に出す。控えが無いとき（ログインし直したなど）は、入力を残して、確かめられないことを知らせる（次の保存は通る）。`settings_snapshot` は保存せず、システムログにも残さない。

- パスワード（`smtppw`）は、変わったことだけを項目名で知らせる。打った値は残さない（その知らせも出す）
- プラグインの欄は、`evo()->config` を読んで描くものは、変わった欄に今の値、ほかの欄に入力が出る。設定を別の方法で読んで描く欄は、今の保存値が出る

システム設定は、定義のタブを大分類（`section.settings-category`。id はタブの id）、小見出しをその下の区切り（`div.settings-group`。id は `<タブの id>-<小見出しの順番>`、プラグインの欄は `<タブの id>-plugins`）にし、行を「項目名 → 説明 → 入力欄」の縦並びで出す（`manager-form-row.md` の「縦並びの行」）。はい／いいえ・有効／無効のラジオは横に並べる。ユーザー編集画面・プロフィール・Web ユーザーは、タブと表（`table.settings-table`）のまま。

- 左の一覧（`EvoSettingsForm::renderNavigation()`）は定義から作る。大分類を押すとその大分類だけを出し、小見出しを押すとその位置へ移る。選んでいるものに `aria-current` を付ける（検索中は付けない）。検索中は、当たった項目のある大分類と小見出しだけを開いて件数を添え、押すと検索を残したまま結果の中のその場所へ移る。検索を消すと、最後に選んだ大分類を出す。モーダルの狭い幅では `select`（`renderCategorySelect()`）に替える。どちらも `render()` と `renderPluginCategory()` の後に呼ぶ
- `OnSystemSettingsRender` の出力は、出力があるときだけ、最後の大分類「プラグイン」（`settingsTabPlugins`）に出す
- 最後に見ていた大分類は、`remember_last_tab` が 0 でなければ、ブラウザのセッションの間、Cookie（`evo_settings_category`）に覚える。保存で画面を描き直すときは、`remember_last_tab` が 0 でも同じ大分類を出す（モーダルを閉じたら忘れる）
- 検索は、項目名・説明・設定キー（`data-field`）・大分類・小見出しを対象に、NFKC でそろえて小文字にし、空白で区切った語をすべて含む項目を、全部の大分類から出す。条件（`showIf`）で隠れている項目に当たったら、表示させる元の項目を出し、どれを選ぶと何が表示されるかを添える（`settings_search_hint`。ラジオの `aria-describedby` と件数の知らせでも伝える。プラグインの欄の中は項目の名前を添えない）。プラグインの欄は、1 つの出力をまとめて 1 項目として、文字と欄の名前から探す
- 表示の切り替えは `navigation.js`（`manager/actions/tool/mutate_settings/`）が、大分類は `hidden` 属性、検索は `data-search-miss` 属性で行う。`data-show-if` が書き換える `style.display` とは混ぜない。項目はすべて 1 つのフォームに残るので、入力中の値は消えず、保存の内容は変わらない
- 検索欄と `select` は `name` を持たない（送らない）。`change` は本文の欄に届く前に止め、未保存の印に数えない

### 既定値に戻す

システム設定の行は、欄の値が既定値と違うときだけ、項目名のすぐ右に戻る矢印（「既定値に戻す」）を出す。押すと欄の値を戻すだけで、保存するまで反映しない。ユーザー編集画面・プロフィール・Web ユーザーには付けない。

- 行の属性 `data-default` に、欄に出る形の既定値を持つ（`toInput` がある行は、通した後の値）。`default.config.php`、行の `default`、言語ファイルの文面（`langKey`）の順に引く。`path` 型は `default.config.php` の値を `[(base_path)]` の形にしたもの（欄に添える「既定値」の表示も同じ。定義には書かない）
- 付けない行: `password`・`static` の型、押せない（`disabled`）欄、どこにも既定値が無い行、既定値が選択肢に無い行（消したテンプレートなど）、プラグインの欄
- 比べ方と戻し方は `reset.js`（`manager/actions/tool/mutate_settings/`）が欄の種類ごとに持つ。複数の選択とコンテンツタイプは、並びを比べない。戻すときは `change` を発火し、条件の行・未保存の印・テンプレートの一括変更の欄を追随させる（一括変更の選択は外す）。欄の値を JS で書き換える処理は、`input` か `change` を発火する
- ボタンは `.icon-button` に `setting-reset` を重ねる。名前（`title` と `aria-label`）は要素のプロパティの表と同じ言語キー `element_prop_reset`
- `data-default` は画面の HTML に出る。秘密になりうる値の行には既定値を付けない

## 設定画面のタブ構成

すべて `manager/includes/settings_form.definition.inc.php` に書かれている。タブの id は `settingsTab` に英語の名前を付けたもの。「末尾のイベント」は、タブの定義の `event`（`'event' => 'OnSiteSettingsRender'`）で、そのタブの末尾に出るプラグインの欄。最後の小見出しの後ろに別の表で出し、タブに小見出しがあるときだけ小見出し「プラグイン」（`settings_section_plugins`）を付ける。出力が空なら何も出さない。`OnSystemSettingsRender` だけは全タブの後ろ・表の外で呼ぶ。システム設定では、タブは大分類として出る。

| タブの id | タブ名（言語キー） | 小見出し（`settings_section_*`） | 末尾のイベント |
| --- | --- | --- | --- |
| `settingsTabUser` | ユーザー（`settings_users`）。管理ユーザーの新規（`a=11`）と編集（`a=12`）、Web ユーザーの新規（`a=87`）と編集（`a=88`）の画面だけ。プロフィールとシステム設定には出ない | なし | |
| `settingsTabSite` | サイト（`settings_site`） | 基本・公開とメンテナンス・特別なページ・API | `OnSiteSettingsRender` |
| `settingsTabFurls` | URL（`settings_url`） | 基本・フレンドリーURL | `OnFriendlyURLSettingsRender` |
| `settingsTabMail` | メール（`settings_mail`） | 送信・メールの文面 | |
| `settingsTabSecurity` | ユーザーとログイン（`settings_users_login`） | ロールとグループ・ログイン | `OnUserSettingsRender` |
| `settingsTabManager` | 管理画面（`settings_ui`） | 表示・リソースツリー・編集画面と一覧 | |
| `settingsTabResources` | リソース（`settings_resources`） | 新しいリソース・編集と保存 | |
| `settingsTabEditor` | エディター（`settings_editor`） | なし | `OnInterfaceSettingsRender` |
| `settingsTabFiles` | ファイル（`settings_files`） | ファイルピッカー・アップロード・ファイルマネージャー・エクスポートとスナップショット | `OnMiscSettingsRender` |
| `settingsTabCache` | キャッシュ（`settings_cache`） | なし | |
| `settingsTabLogs` | エラーとログ（`settings_errors_logs`） | エラー・ログ・アクセス解析 | |

- ユーザー編集画面（`a=12`）とプロフィール（`a=74`）の設定のタブも、同じ定義から同じタブ名・小見出し・順で描く（`a=12` は管理画面・エディター・ファイル、`a=74` は管理画面・エディター）。行の書き方は「3. 設定画面への表示」の「ユーザー編集画面・プロフィールにも出す行」
- 設定を足すときは、行の役割に合うタブと小見出しに置く。合うものが無ければ小見出しを足す（`settings_section_…` を日本語と英語の言語ファイルの両方に足す）
- `OnSiteSettingsRender` はサイトのタブで 1 回だけ呼ぶ。プラグインの欄は同じフォームで送られ、同じ保存の処理で `system_settings` に入る
- `showIf` の初めの表示はサーバーが行で決めるが、`functions.js` が読み込み時にも 1 回、ラジオの選択に合わせて `data-show-if` の要素を出し入れする。システム設定では、プラグインの出力（TinyMCE 7 の表など）も、`use_editor` が「いいえ」なら初めから隠れる（ユーザー画面は上の「ユーザー編集画面・プロフィールにも出す行」のとおり切り替わらない）

## 注意事項

- SQLファイルでの設定追加は不要（`default.config.php` のみで管理）
- `save_settings.processor.php` は、送られた値のうち保存してよいキー（「5. 保存されるキー」）に `default.config.php` の既定値を補い、`REPLACE INTO` で保存する
- 設定値の取得は `config('setting_name', $default)`（`evo()->config()` と同じ）を正とする。`default.config.php` にあるキーは読み込み時に既定値で補われるので `null` にならない。第 2 引数の既定値が効くのは、`default.config.php` にも無いキーだけ（無ければ `null`）。`evo()->getConfig()` は既定値が `''` の別の読み方で、同じ値を返す
- 管理画面では、設定値を `extract()` でグローバル変数にしない。`global $site_url`・`$GLOBALS['manager_theme']`・`$modx->event->getGlobalVariable('…')` では読めない。ユーザーごとの設定は重ねた後の値が返る
- プラグイン・モジュールも `evo()->config('キー')` で読む。消した `settings.inc.php`・`user_settings.inc.php` は include しない。同梱のプラグイン・モジュール（TinyMCE 7 を含む）で、これらの変数に頼るものが無いことは確かめてある

## 日時の扱い

- DB に保存する日時と、日時の比較は、本当の時刻（UNIX 時間）で行う。表示と入力だけ、`site_timezone`（システム設定の「サイトのタイムゾーン」）のタイムゾーンで、PHP が変換する
- 時差を足し引きするコードを書かない（旧 `server_offset_time` は廃止。`deprecations.md`）

## URL の扱い

- `makeUrl()` は、設定に関わらず生の URL（`&` のまま。エイリアスは `urlencode()` する）を返す。HTML に出すときは、出力の直前で `hsc()` を通す。`[~ ~]` の置き換えは本体が `&` を `&amp;` にする（旧 `xhtml_urls`「XHTML形式のURL」は廃止。`deprecations.md`）
