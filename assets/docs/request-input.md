# リクエスト値の取り出し方

ブラウザが送ってくる値（URL のクエリの GET と、フォームの送信内容の POST）の取り出し方の決まり。`$_GET` / `$_POST` / `$_REQUEST` には直接触らず、`manager/includes/helpers.php` のヘルパーを通す。

## 2 種類のヘルパー

| 種類 | 関数 | 返すもの |
| --- | --- | --- |
| 生の値 | `getv()` / `postv()` / `anyv()` | 値を変換せずに返す。キーを省略すると全件の配列 |
| 型つきの値 | `*_intvar()` / `*_uintvar()` / `*_strvar()` / `*_textvar()` / `*_boolvar()` / `*_choicevar()` / `*_idsvar()` | 決まった型の値だけ。それ以外は既定値 |

型が決まっている値は、型つきのヘルパーで取り出す。生の値を取り出したあとに `(int)`・`intval()`・`preg_match()`・`is_numeric()` などで自分で確かめる書き方は使わない（0 や負の数が意味を持つ値は、0 以上なら `*_uintvar()` で読む。負の数まで受ける値は、型つきでまだ読めないので除く。下の「`*_intvar()` と `*_uintvar()` の範囲」を参照）。リクエストは配列や空の値も送れるので、生の値を文字列関数や `count()` に直接渡すと、PHP 8 以降で警告や TypeError になる。

## リクエスト値のほかのスーパーグローバル

| 読むもの | ヘルパー |
| --- | --- |
| `$_SERVER` | `serverv($key, $default)` |
| `$_COOKIE` | `cookiev($key, $default)` |
| `$_SESSION` | `sessionv($key, $default)`（読み取り）/ `sessionv('*key', $value)`（書き込み） |
| リクエストメソッドの判定 | `is_post()` / `is_get()` |

## 受け取り元の選び方

値が届く場所（送り手）で選ぶ。リクエストのメソッドでは選ばない。URL のクエリに載る値は `get_` / `getv()`、フォームや `fetch` の本文に載る値は `post_` / `postv()`。

| 接頭辞 | 受け取り元 | 生の値 | 対応する `$_` |
| --- | --- | --- | --- |
| `get_` | GET（URL のクエリ）だけ | `getv()` | `$_GET` |
| `post_` | POST（本文）だけ | `postv()` | `$_POST` |
| `any_` | GET と POST の両方 | `anyv()` | `$_REQUEST`（GET と POST だけ。cookie は読まない。cookie は `cookiev()`） |

### 値の置き場所で選ぶ

POST のリクエストでも、送り先の URL にクエリがあれば、その値は `$_GET` に入る。次の送り方では、状態を変える操作でも `id` などはクエリで届くので `get_` で読む。

- JS の `EvoCsrf.post(url)`（パラメータは `url` のクエリに残し、本文は CSRF トークンだけ）と、`data-evo-post` の `href` / `data-href`
- ボタンの `formaction="index.php?a=121&op=…"` のクエリ
- `action` を書かないフォーム（今の画面の URL へ送るので、URL のクエリは GET、欄の値は POST）

送り手を調べるときは、画面の番号（`a=<番号>`）とキーの名前を `manager`・`assets`・`install` の `*.php`・`*.tpl`・`*.js` で探し、リンク・フォーム（`method`・`action`・`formaction`）・JS（`fetch`・`EvoCsrf.post`・`EvoShell.go`）・リダイレクトのどれで届くかを見る。

### `any_` / `anyv()` を残してよいのは次の 5 つだけ

どれにも当てはまらない値は、`get_` か `post_` に絞る。

| 記号 | 値 | 例 |
| --- | --- | --- |
| K1 | 入口の振り分けと、どの画面でも読む共通の値 | `manager/index.php` の `a`、`manager/includes/accesscontrol.inc.php` の `id` |
| K2 | 同じ処理が、クエリで届く入口と本文で届く入口の両方を持つもの | 文書の編集画面の `id`・`pid`・`newtemplate`（リンクと、テンプレートの切り替えで自分自身へ送るフォーム）、アクセス権の処理の `operation` |
| K3 | 守りの判定（この要求は守る対象か）。処理が読む場所を必ず含む広さで読む | `manager/includes/csrf_token.php` の `isCsrfProtectedAction()` |
| K4 | 入口を本体の外（サイトのテンプレート・モジュール・プラグイン）が決めるもの | テンプレートの `[[$_REQUEST[...]]]` のタグ、Ditto の request extender、公開側のスニペットのフォームの値、モジュールの実行（`a=112`）の `id` |
| K5 | API の作りとして、読む操作は GET、書く操作は POST で同じ名前を送るもの | ファイルブラウザ（`manager/media/browser/evo/`）の `scope`・`action`・`type` |

守りの判定（K3）は処理より狭く読まない（処理より狭く読むと守りを抜けられる）。値が無いと対象が広がる処理（`id` が無いとゴミ箱を全件消す完全な削除など）の値も、読む場所を狭めない。

### 画面で振り分けの番号 `a` を読み直さない

画面の側で `a` を読み直さず、`manager/index.php` が決めた `manager()->action`（`a` が正の整数ならその int）を使う。振り分けと画面で値の読み方が食い違うと、権限の判定が働かなくなる。

### 公開側の無害化

公開側では、`sanitize_gpc` が有効なとき起動時に `$_GET`・`$_REQUEST` を無害化するが、`$_POST` は無害化しない。`any_` / `anyv()` は無害化した値を返すので、公開側の値を `any_` から `post_` に絞ると、`[[` や `<script` を含む値が無害化されずに届く。出力やタグの解析に使わない値（int や選択肢として読むもの）だけを `post_` に絞る。管理画面では起動時の無害化が動かないので、絞っても値は変わらない。

### 実装の補足

`anyv()` は `$_GET` と `$_POST` を、php.ini-production（`request_order = "GP"`）の `$_REQUEST` と同じ形にまとめて読む（同じ名前は POST を優先し、配列は入れ子までまとめる）。`$_REQUEST` は php.ini の設定（`request_order` / `variables_order`）次第で cookie を含むので、本体では読まない。フロントで起動時に `$_REQUEST` を無害化した（システム設定 `sanitize_gpc`）リクエストでは、`anyv()` が返す値も同じ処理で無害化する。`$_POST` 自体は無害化しないので、`postv()` と `post_*()` は生の値を返す。変換の本体は受け取り元に依らない `to_*()` にあり、`get_` などは `to_*(getv($key), ...)` のように呼ぶだけ。

`abort_if_invalid_id($value, $required = false)` は確かめる値を受け取る。受け取り元は呼び出し側で選ぶ（`abort_if_invalid_id(getv('id'), true)`）。確かめる値と使う値を同じ受け取り元にそろえる。

## 型つきヘルパーの戻り値

`*` は `get_` / `post_` / `any_` のいずれか。

| 関数 | 戻り値 |
| --- | --- |
| `*_intvar($key)` | 正の整数なら int。それ以外（数字以外を含む・0・負数・配列・空）は 0 |
| `*_uintvar($key, $default = null)` | 0 以上の整数なら int（先頭のゼロも受ける。`'02'` は 2、`'0'` は 0）。それ以外（負数・符号・小数・空白・指数・空・配列、先頭のゼロを除いて PHP_INT_MAX を超える）は `$default`。既定値が null なので、「読めない」と「0」を呼び出し側で区別できる |
| `*_strvar($key, $default = '')` | 空でない文字列ならそのまま。それ以外（無い・空文字・配列）は `$default` |
| `*_textvar($key, $default = null)` | 文字列ならそのまま（空・空白だけでも加工しない）。それ以外（無い・配列）は `$default`。空を既定値にする `*_strvar()` と違い、空も値として受ける |
| `*_boolvar($key, $default = false)` | `'1'`・`'on'`・`'true'`・`'yes'` なら true、`'0'`・`'off'`・`'false'`・`'no'` なら false。それ以外は `$default` |
| `*_choicevar($key, array $choices, $default)` | 文字列として `$choices` のいずれかと一致したら、その要素（`$choices` の側の型）。それ以外は `$default` |
| `*_idsvar($key)` | id の int の配列。配列でもカンマ区切りの文字列でも受ける（文字列は、カンマで分けた各要素の前後の空白を除く）。各要素を `to_intvar()` に通して 0 を除き、重複を除く。読めない要素は黙って捨てる。それ以外は `[]` |

### `*_intvar()` と `*_uintvar()` の範囲

`*_intvar()` は正の整数だけを読み、読めなければ 0 を返す（id 向け）。`*_uintvar()` は 0 も値として読み、読めなければ `$default`（null）を返す（並び順・ページ送りなど）。負の数が意味を持つ値（並びのずれなど）は、型つきのヘルパーでまだ読めないので、今の書き方を残す。

### `*_idsvar()` の注意

- 読めない要素は黙って捨てる。1 つでも不正なら全体を拒否したい処理（移動・削除など。例: `manager/processors/document/move_document.processor.php`）は、`*_idsvar()` に置き換えずに今の書き方を残すか、元の要素数と戻り値の要素数を比べて確かめる。

### 先頭のゼロに意味がある数値と「ID,印」の形

- 先頭のゼロを受けたい数値（Ditto の年・月・日・ページ送りの `month=02` など）は、`*_intvar()` では読めない（先頭のゼロを受けない）。`*_uintvar()` で読む。先頭のゼロも含めた桁数に上限があるときは、`*_strvar()` で取り出して `strlen()` で確かめてから `to_uintvar()` に通す。
- 「ID,印」の形（`document_groups[]` の `1,new` など）で送られる項目は、`*_idsvar()` に置き換えない（要素が読めずに落ちる）。各要素が文字列であることを確かめ、カンマの前を `to_intvar()` で読む。

### 空白と大文字小文字

- 大文字小文字を無視するのは `*_boolvar()` だけ。
- 前後の空白を除くのは `*_boolvar()` と、`*_idsvar()` の文字列の場合だけ。`*_idsvar()` は文字列で受けたとき、カンマで分けた各要素の前後の空白を除く（`' 3, 4 '` は `[3, 4]`、カンマを含まない `' 3 '` も `[3]`）。配列で受けた要素の空白は除かない（`id[]=%203` は読めない要素として捨てる）。
- それ以外のヘルパーは、空白も大文字小文字もそのまま扱う。

## 空の値の扱い

- 生の値は、キーがあれば空文字（`?k=`）もそのまま返す。既定値はキーが無いときだけ使う。
- 型つきは、空も形式違いも既定値にする。
- `getv()` / `postv()` / `anyv()` は同じ動きで、空の値を「無い」とはみなさない。以前の `getv()` にあった、空の値を既定値（省いたときは `null`）として返す特例はやめた。空の値を無いものとして扱いたいときは、型つきのヘルパーを使う。

## 値の決まりを確かめる

整数の範囲やメールアドレスの形など、欄の値の決まりは `EvoInputValidator::check()`（`manager/includes/input_validator.class.inc.php`）で確かめる。保存処理の中に正規表現や範囲の判定を書かない。

```php
$messages = EvoInputValidator::check([
    'email' => ['label' => lang('user_email'), 'rule' => ['type' => 'email', 'required' => true]],
], postv());
```

- 戻り値は `[欄の名前 => 知らせる文]`。空ならすべて合っている。止めて差し戻すのは、呼び出し側の保存処理が行う
- 3 つ目の引数に今の値（欄に出した形）を渡すと、変えた欄だけを確かめる。前から合わない値が入っているときに、ほかの欄の保存を止めないため
- 空は合うものとして扱う。空を許さないときだけ `'required' => true` を足す

| `type` | 合う値 |
| --- | --- |
| `int` | 9 桁までの整数。`min` は必ず書き、`max` は要るときに書く |
| `permission` | `0644`・`644` の形 |
| `email` | メールアドレス 1 件 |
| `site_url` | サイトの URL（スキームは省ける） |
| `manager_url_name` | 管理画面の URL の名前（`site-url.md`） |
| `megabytes` | MB の数。`32mb` のような単位つきも読む |

種類は、画面が必要としたときに `EvoInputRule`（`manager/includes/input_rule.class.inc.php`）と、知らせる文 `manager/includes/lang/ja/validation.php`・`manager/includes/lang/en/validation.php` に足す。欄と決まりの組は、画面ごとの定義に置く（システム設定は `settings_form.definition.inc.php` の行の `rule`）。

## 置き換えの表

| 今の書き方 | 置き換え先 |
| --- | --- |
| `preg_match('@^[1-9][0-9]*$@', getv('id')) ...` | `get_intvar('id')`（0 なら無い扱い） |
| `(int) postv('parent')` / `intval(anyv('x'))` | `post_intvar('parent')` など |
| `getv('force', 0)` を真偽として使う | `get_boolvar('force')` |
| `getv('period', 'latest')` を選択肢として使う | `get_choicevar('period', [...], 'latest')` |
| `preg_match('/\A[0-9]+\z/', post_strvar('x')) ? (int)… : …`（0 以上の整数） | `post_uintvar('x')`（読めなければ null） |
| `anyv('depid')` を id の配列として使う（送り手が本文なら） | `post_idsvar('depid')` |
| `trim(postv('q'))` / `strtolower(getv('x'))` | `trim(post_strvar('q'))` など |

注意: `getv('force', 0)` のように真偽として使っている値を `*_boolvar()` に置き換える前に、送られる値が `*_boolvar()` の戻り値の欄にある 8 つの語に収まるか確かめる。一覧に無い値（チェックボックスの独自の `value` など）は、今は真になるが、置き換え後は既定値になる。

## 生の値のまま残してよい形

- 文字列として厳密に比べるだけのもの（`postv('mode') === 'save'`）
- 値を使わず、送られたかどうか（真偽）だけを見るもの（`if (getv('submitok'))`）。送信ボタンの `value` が文言のときなど、`*_boolvar()` の 8 つの語に収まらない値はこちら
- `db()->escape()` に渡して保存するもので、配列が来たときの扱いを呼び出し側が決めているもの
  - 残してよい例: `is_array()` で先に弾いてから `db()->escape(postv('x'))` に渡す。配列のまま `db()->escape($fields)` で insert に渡す
  - 取り出し方を変える例: `sprintf("…'%s'", db()->escape(getv('x')))` のように SQL の文の中に埋め込むものは、配列が来ると警告になるので `*_strvar()` で取り出す
- 配列だけを受ける項目（`document_groups[]` のようなチェックボックスの組）。配列でないときは `[]` として扱う（`is_array()` で確かめる）
- 空で送ることに意味がある値（空と「送られなかった」を区別したいもの）は、`*_textvar()` で受ける。`*_strvar()` だと空が既定値になるため
- 文字列と配列のどちらも正しい値になる項目（テンプレート変数の値など）。生の値のまま受け、受ける側で型ごとに扱いを決める

`a` などで権限を分ける判定は、型つきで読み、当てはまらない値は拒否する（`switch` の `default` でエラー）。

`hsc()` などで出力するものは、生の値のまま渡さない。配列が来ると PHP 8 以降で警告や TypeError になるので、`*_strvar()` で取り出す（`hsc(get_strvar('q'))`）。選択状態を決めるための `==` の比較も、比べる値の型に合わせて `*_intvar()` / `*_strvar()` で取り出す。数値の比較は、値が無いときの 0 が 0 の行に一致しないよう、`get_intvar('x') && (int)$row['x'] === get_intvar('x')` の形にする。

## ヘルパーを読み込む前の処理

公開側の入口 `index.php` の先頭（キャプチャの画像を返す判定・空のセッションを消す `evo_drop_empty_front_session()`・フルページキャッシュの対象かを決める `evo_is_full_page_cache_request()`）と、キャッシュ済みのページを早く返す経路（`index.php`・`manager/includes/conditional_get.inc.php`）は、`manager/includes/helpers.php` を読み込む前に動く。クローラーなどの大量のアクセスがいちばん通る所なので、読み込むファイルを増やさないよう、ここだけはスーパーグローバル（`$_GET`・`$_POST`・`$_COOKIE`・`$_SESSION`・`$_SERVER`）を直接読む（`assets/docs/cache-mechanism.md` の「basicConfig.php とセッション名」）。ヘルパーを読み込んだあとの処理では、この資料のヘルパーを使う。

`.github/scripts/security-lint.php` の `superglobal` 規則が、`$_GET`・`$_POST`・`$_REQUEST`・`$_COOKIE` の直接の使用を検出する（`manager/`・`assets/`・`install/`・`index.php`）。ファイルごとの除外は `helpers.php`（ヘルパーの本体）だけ。上の入口の行と、起動時の無害化で参照のまま渡す行は、行末に `// security-lint: ignore 理由` を付けて抑止する。互換のために `$_REQUEST` へ書き込む行も同じ。ignore はその行のすべての規則に効く。

## 起動時の無害化で値がどう変わるか

システム設定 `sanitize_gpc` が有効なとき、起動時に `DocumentParser::sanitize_gpc()` が `$_GET`・`$_COOKIE`・`$_REQUEST` を書き換える（`$_POST` は、管理画面で文書を保存する権限が無いときだけ）。`$_SERVER` の `QUERY_STRING`・`PHP_SELF`・`HTTP_USER_AGENT`・`HTTP_REFERER` は、タグの記号を崩して `hsc()` される。

- MODX のタグの記号（`[[`・`]]`・`{{`・`}}`・`[*`・`*]` など）は、開く記号も閉じる記号も、記号のあいだに空白を入れて崩す（`]]` → ` ] ] `）。外からの値が、テンプレートに差し込まれたあとにタグとして解析されないようにするため。閉じる記号も崩すのは、値がテンプレートのタグの途中に差し込まれたときに、タグが途中で閉じるのを防ぐため
- `<script` と `&#数字;` も書き換える

JSON は記号のあいだの空白を許すので、構造としての JSON（`{"a":{"b":1}}`・`[[1,2]]`）は崩れても `json_decode()` の結果は変わらない。変わるのは、JSON の文字列の中に記号がある値（`"C++]]"`）と、値をバイト単位で比べる使い方（署名など）。生の値が要るときは、次のようにする。

- 署名つきの値などは base64 にして送る
- 公開側の POST は無害化しないので、`postv()` と `post_*()` で生の値が読める
- cookie の生の値は `serverv('HTTP_COOKIE')` から読める

## 関連

- SQL に入れる値の無害化は、型つきヘルパーの役目ではない。DB 操作の直前に `db()->escape()` か `(int)` で行う（`database.md` の「以前からある API のエスケープ」）。
- 経緯と進め方: `.agent/plans/archive/2026-11-07-typed-request-helpers.md`（Issue #1059）、`.agent/plans/archive/2026-12-07-request-source-narrowing.md`（Issue #1070。受け取り元を値の置き場所に合わせて絞る）
