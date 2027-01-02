# 管理画面のフォームの行

管理画面の編集画面で、見出し（項目名）と値（入力欄など）を並べる行（`tr`）は、部品 `EvoFieldRow`（`manager/includes/field_row.class.inc.php`）と tpl `manager/media/style/common/field_row.tpl` で出す。この部品を使う行の HTML を直す場所はこの 2 つだけ（手書きの行は、段階的に移すまで残る）。`manager()` と同じく、管理画面の初期化（`ex_managerapi.php`）が読み込む。

## 使い方

```php
echo EvoFieldRow::render([
    'field' => 'pagetitle',
    'label' => lang('resource_title'),
    'body' => $inputHtml,
    'help' => hsc_for_tpl(config('datetime_format')) . ' HH:MM:SS',
]);
```

| キー | 内容 |
| --- | --- |
| `field` | `data-field` の値。フィールドではない行は空（省略可） |
| `label` | 見出しの HTML。`span.field-title`（`data-field-part="title"`）の中に入る。名前だけを入れる。ただし、その行を選ぶチェックボックスは、名前と一緒に `label` 要素で包んで入れてよい（DocManager の TV の一括変更、モジュールの外部ファイルの行） |
| `label_extra` | 見出しのセルで、名前の後ろに置く HTML（鍵のアイコン・言語の select など）。名前の変更（ManagerManager）が `title` の中身を置き換えても消えない |
| `body` | 値のセルの HTML |
| `help` | 値の下の説明の HTML。空なら出さない。`div.form-text`（`data-field-part="help"`）で包む。`.form-text` は `--color-text-muted` の灰色で区別し、文字の大きさは本文と同じ（小さくしない） |
| `class` | 行に足す class（文書の編集画面は `mutate-field-row`） |
| `attr` | 行に足す属性 `[名前 => 値]`（`data-show-if`・`style` など）。値は部品が `hsc()` する |

- HTML を受けるキー（`label`・`label_extra`・`body`・`help`）は、呼び出し側で出力に合わせてエスケープしてから渡す（利用者の入力・DB や環境から来る値は `hsc()`）。部品は差し込んだ値を再評価しないので、値の中の `[+…+]` はそのまま出る。部品の出力を、あとで `parseText()` などのタグ解析に通す画面（文書の編集画面は大きな tpl に差し込む）は、値を `hsc_for_tpl()` で渡す（`template-system.md`）。言語ファイルとコードの定数の HTML はそのまま渡してよい。
- 値のセルの HTML が大きい行は、PHP の画面では `ob_start()` と `ob_get_clean()` で HTML を組んで `body` に渡す（`sprintf()` や heredoc で組まない）。
- 種類ごとの違いは、呼び出し側が配列で表す。部品の中に画面ごとの分岐を足さない。文書の編集画面の値のセルの `.field-inline` の包みは、呼び出し側の `renderFieldTr()`（`manager/actions/document/mutate_content/functions.php`）が行う。
- 使っている画面: 文書の編集（`renderFieldTr()` 経由）・下書きの公開・システム設定とユーザーの設定の表（`EvoSettingsForm`）・システム情報・スタイルガイド・管理ログの検索・サイトの書き出し・バックアップのスナップショット・スニペット・チャンク・プラグイン・テンプレート・モジュール・TV の編集（エレメントの 6 画面）・文書の編集画面の TV の行（`fieldsTV()`。`class` は `mutate-tv-row`）・DocManager の TV の一括変更の表（`assets/modules/docmanager/classes/dm_frontend.class.php` の `renderTemplateVarFields()`）・管理ユーザー・Web ユーザー・プロフィールの編集（プロフィールの行・パスワード・メール・名前・ログインの状態の行は、3 画面が共有する `manager/actions/permission/mutate_user/user_form_rows.php` の関数が部品で出す）・管理ユーザーと Web ユーザーの編集の「ユーザー」タブ（設定の定義）。

## 縦並びの行

`stacked` を `true` にすると、`tr` でなく、「項目名（と `label_extra`）→ 説明（`help`）→ 値」の順に縦に並べる `div.field-row.field-row--stacked` を、tpl `manager/media/style/common/field_row_stacked.tpl` で出す。使うのはシステム設定（`EvoSettingsForm` の `system`）だけ。`data-field`・`data-field-part` は表の行と同じに付くが、`help` は値の中でなく、値の前に置く。見た目は `settings-screen.css` の `.field-row--stacked` が決め、表の行の見出しの列の決まり（下の節）は当たらない。

`fieldset` を `true` にすると、daisyUI の `fieldset.d-fieldset`（tpl `manager/media/style/common/field_row_fieldset.tpl`）で出す。daisyUI の部品へ移すための形で、今使うのはスタイルガイドの見本だけ（`theme-variables.md` の「daisyUI の部品」）。表（`table`）で囲まない。

## data-field の決まり

行は `tr.field-row[data-field]`（縦並びの行は `div.field-row[data-field]`）で出る。`data-field`・`data-field-part` の決まりと、探す JS（`Evo.fieldRow()`・`Evo.fieldPart()`）は `jquery-migration.md` の「編集画面の行と data-field 属性」を正本とする。部品を使う画面すべてで同じ決まりになる。

## custom_tpl_dir

設定 `custom_tpl_dir` のフォルダに `field_row.tpl`（縦並びの行は `field_row_stacked.tpl`）があれば、部品はそれを読む。文書の画面だけでなく、部品を使うすべての画面（文書の編集画面の TV の行を含む）に効く。読む処理は `helpers.php` の `tpl_read()` で、文書の編集画面の `file_get_tpl()` も同じ関数を使う。差し替える tpl には、`data-field`・`data-field-part` と、`[+class+]`・`[+attr+]` の置き場所を書く。

## 見出しの列の幅と色

- 見出しの列の幅は、変数 `--form-label-width` で決める。編集画面は 150px（`theme-base.css` の `:root`）、見出しの長い設定の表は 200px（`.settings-table`・`.user-edit-table`・`.export-table` で上書き）の 2 つだけ。テーマでは決めない。`.field-label` と、プラグインが設定の表に足す手書きの行の見出し（`.settings-table tr:not(.field-row) > th` など）が `width` に使い、長い見出しは折り返す。画面ごとに見出しの幅や `white-space: nowrap` を足さない。
- 見出しの文字の色は、変数 `--mutate-field-title-color`（既定は `--color-warning`）の 1 つ。`.field-label`・`.field-title` に `forms.css` が当てる。

## 見出しと値の間

見出しのセルの右の間（`--space-3`）は、共通の CSS（`theme-base.css` の `.field-label`）が決める。画面ごとに `padding-right` を直書きしない。表のセルの上下・左右の余白は、1px（表のセルの既定）に変数 `--field-row-gap` を足した値（設定の表は 4px、TV の表 `.mutate-tv-table` は 2px）。画面ごとに `cellpadding`・`cellspacing` の属性や `padding` を直書きしない。

## 見出しの縦の揃えと見出しの無い行

- 見出しの 1 行目の文字は、値の 1 行目の文字に共通の CSS（`theme-base.css`）でそろえる。値が文字・チェックボックス・ラジオの行は基準線でそろえる。文字を入れる欄（入力欄・セレクト・textarea）のある行は上揃えにし、見出しの上の余白を欄の中の文字の高さに合わせる（textarea の基準線は下端なので、基準線ではそろわない）。複数行の欄でも見出しは上に来る。画面ごとに `padding-top`・`valign` を直書きしない。「文字を入れる欄」は `forms.css` の欄の高さの規則と同じ一覧にする。
- 設定の表（システム設定のプラグインの欄・ユーザーごとの設定・要素のプロパティ・プラグインの設定は `class="settings-table"`、ユーザー編集は `class="user-edit-table"`、書き出しは `class="export-table"`）は、全幅・見出しは本文と同じ大きさ（列の幅は `--form-label-width` を 200px に上書きする）・行の間に点線で、`theme-base.css` の同じ規則が決める。セルの余白は 1px に変数 `--field-row-gap`（設定の表は 4px）を足した値。ただし見出しの右は `.field-label` の `--space-3`、文字を入れる欄のある行の見出しの上は揃えの規則が決め、そこにも同じ変数が足されるので、上の揃えは崩れない。設定の表の説明（`EvoSettingsForm` の `desc`）は `help` に入る。
- 要素の「プロパティ」タブ（`EvoElementPropertiesForm::tab()`）も、ユーザーごとの設定と同じ組み方（小見出し `h3.settings-section` ごとに `table.settings-table`）で、行は `EvoFieldRow`。文字の入力欄は、画面ごとの幅も `class="field-fixed-width"` も付けない。要素の編集画面は `form#mutate` だが、`form#mutate` の欄の既定の幅（300px。`common/forms.css` の層 `evo-components`）は層の外の規則に負けるので、設定の表の規則（`.settings-table td input[type=text]`、250px）で決まり、ユーザーごとの設定と同じ幅になる。テーマは `form#mutate` の欄の幅を決めない。textarea も画面ごとの幅は直書きせず、`form#mutate` の欄の既定（300px。置き場所は `theme-variables.md` の「フォーム部品」）に従う。セレクトは中身の幅のまま。画面ごとの幅は足さない。
- 見出しの無い行（スニペットのパラメーターの表の行など）は、`label` を空にして渡し、値を入力欄の列にそろえる。部品に「見出しの無い行」の形は足さない。
- 見出しにコロンは付けない。

## 直書きの style の振り分け

画面の HTML の `style="..."` は、次のように扱う。画面専用の class を作って移し替えるだけにしない。

- 共通の規則と同じ値（`.settings-table` の幅など）は消す。
- 送信用の隠し input の `display:none` は `class="hidden"` にする。
- JS が表示を切り替える行の `display:none`、テンプレートの値で決まる値（z-index など）は残す。
- 余白は行の部品の共通の CSS で決める。余白の段は `theme-spacing.md` の変数から選ぶ。
- クリックできる要素の `cursor:pointer` は `.clickable-label` などの共通の class にする。
- 横並びのためだけの float は flex にする。回り込みの float は残す。
- 文字・色・揃えは既存の class（`.warning`・`.comment`）とテーマの変数（`theme-variables.md`）を使う。

画面ごとに決まった値がどうしても要るときは、画面専用の class を作らず、その理由を行の定義（呼び出し側）で分かる形で残す（例: `EvoSettingsForm::renderRow()` は、条件に合わず初めから隠す行だけ `attr` に `style => display:none` を渡す。`data-show-if` の JS が表示を切り替えるので、class にできない）。
