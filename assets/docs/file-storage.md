# ファイルの置き場所とシンボリックリンク

ファイルブラウザ（`manager/media/browser/evo/`）や zip の展開、キャッシュ・エクスポート・インストーラーのフォルダ削除など、ファイルを読む・書く・消す処理のシンボリックリンクの扱い、Web から開ける場所に書いてよいもの、ログのファイルの形、ファイルの URL（`rb_base_url`）の決まり。

本体はシンボリックリンクを作らない。zip の中のリンクは普通のファイルとして書き、アップロードでもリンクは作れない。そのため、あるリンクは運用者が置いたものとして扱う。

## 決まり

1. **境界は、設定で決めたルートの実体で比べる。** ルートは `rb_base_dir`（ピッカー）と `filemanager_path`（管理モード）。ルートそのものがリンクなら、運用者が置き場所を選んだ結果としてたどる。種類のフォルダ（`rb_base_dir/images` など）は設定ではないので境界にしない。ピッカーは、種類のフォルダの実体が `rb_base_dir` の実体の中にないときは断る（`PickerScope::authorize()`、エラーコード `invalid_root`）。
2. **ルートの中のリンクは、外を指すならたどらない。** 一覧・ダウンロード・表示・コピーなどは `PathResolver` が、実体をルートの実体と比べて断る。
3. **消すときは、リンクそのものを消し、リンク先の中身を消しに行かない。** フォルダの削除は `Filesystem::deleteTree()`（`manager/includes/filesystem.class.inc.php`）で、ファイルブラウザのほか、キャッシュの削除・静的エクスポートの出力先の掃除・インストーラーの後始末もこれを使う。中へ入ってよい範囲は渡されたフォルダの実体の中だけ。`$keepRoot = true`（中身だけ消す）のときに限り、ルート自体がリンクなら決まり 1 と同じく運用者が選んだ置き場所としてたどる。
4. **書くときは、リンクを通して外へ書かない。** 書く先と親がリンクでないことを確かめる（zip の展開のぶら下がったリンクなど）。
5. **Web からそのまま開ける場所に、秘密になりうる値を書かない。** 本体が `assets/`・`content/`（URL でそのまま開ける場所）に書くファイルには、サイトの設定値・パスワード・API キーのように、利用者が秘密として入れうる値を入れない。そうした値は DB か、インストールで作られる設定ファイル（`config.inc.php`）に置く。`.htaccess` や nginx の規則で読ませない前提にしない。この CMS は非エンジニアの利用者がレンタルサーバーに置くことが多く、`.htaccess` を読まないサーバーや、規則を足せない環境では守りが効かないため（WordPress も同じ事情で、秘密は DB と `wp-config.php` に置く）。DB のスナップショット（既定は `temp/backup/`）のように、秘密を含むものをサイトのフォルダの中に置くしかないときは、URL で開かれても内容が表示されないファイルの形式にする（先頭の行で PHP の処理を終える `.php` と、推測できない名前。`backup.md` の「スナップショットのファイルの形」）。この形の付け外しは `EvoGuardedFile`（`manager/includes/guarded_file.class.inc.php`）の 1 か所にあり、DB のスナップショットとログが使う。同じ事情のファイルを足すときも、これを使う。例外は `php evo.php system:upgrade` と画面からのアップデートが残す差し替え前のファイルの控え（`temp/upgrade/<日時>-<乱数 32 桁>/backup/`）で、ファイルの形を変えず、推測できないフォルダーの名前と空の `index.html` で守る。利用者が置いた `.htpasswd`・`php.ini` のような PHP でないファイルも入るが、同じファイルは元の `manager/` にも決まった名前で置かれていて、控えのほうが見つけにくい。フォルダーを移すだけで元に戻せることを優先する。`--backup-zip` で作るサイトのファイル一式の zip（同じフォルダーの `site-files-<版>.zip`）も同じ扱いにする。秘密の値を含む設定のファイル（`config.inc.php`・`extra.config.php`・phpmailer の `config.inc.php`・`.env`。一覧は `manager/includes/upgrade_backup_zip.class.inc.php` の `EvoUpgradeBackupZip::SECRET_FILES`）は入れない（差し替えずに引き継ぐので、戻すときは今のものを使う）。PHP のソースと、利用者が置いた `.htpasswd` などは入るので、推測できないフォルダーの名前と、ファイルの権限（`0600`）で守り、`.htaccess` を前提にしない。運用者がオプションで明示したときだけ作り、取り出したらサーバーから消す前提で、コマンドがそのつど案内する。戻すときに展開の道具を選ばないよう、`.php` の形にはしない。

`temp/` は外から読ませない置き場所で、本体が `.htaccess` を置く。`.htaccess` を読まないサーバー（nginx など）では、`temp/` への外からの要求を止める規則をサイト側で足す。その規則が無いサーバーでも、DB のスナップショット（`temp/backup/`）とログ（`temp/logs/`。システムログとインストールのログ）は決まり 5 の形で守られ、キャッシュ（`temp/cache/`）は `.php` なので URL で開いても内容が表示されない。サムネイル（`temp/thumbs/`）は、`.htaccess` とサーバーの規則だけが守る。

`temp/thumbs/` には、ファイルブラウザが見せる範囲（管理モードではファイル管理のルート）の画像の縮小版が入る。サムネイルの名前は `<元ファイルのパスの md5>_<更新時刻>_v<版>` で、作り方を変えたら `ThumbnailService::CACHE_VERSION` を上げる（JPEG は EXIF の Orientation を反映して作る）。版はサムネイルの URL（`v`）にも入るので、ブラウザーのキャッシュも切り替わる。アップロードを `image_limit_width` に縮小して保存するときも、同じく向きを反映する（上限は向き反映後の幅で判定。縮小しない画像は元のファイルのまま置く）。向きの読み取りは exif 拡張が前提で、無い環境では反映しない（README の動作要件）。

## 種類ごとの置き場所

| 種類 | 置き場所 |
| --- | --- |
| メディア | `{rb_base_dir}` 配下 |
| テンプレート | `assets/templates/` |
| 一時領域 | `temp/` |

## assets/ に置くコードと素材

スニペット・プラグイン・モジュール・テンプレートなどの PHP・定義（manifest.json）・HTML の元と、ブラウザーが取りに来る CSS・JS・画像は、分けずに `assets/<種類>/<名前>/` に一緒に置く。登録のときだけ読む初期データは、その中の `install/` に置く（`element-manifest.md` の「初期データ（install/）」）。PHP を `manager/` の下へ移すことはしない。レンタルサーバーではサイトの全部が公開フォルダーに入り、移しても URL で開けることは変わらないため。場所で隠すのではなく、URL で直接開かれても困らない形で置く。

- PHP は、直接開かれても処理を始めない。クラスや関数の定義だけにするか、`MODX_BASE_PATH` が定義されていなければ終わる。CMS を通さずに開くための入口（`assets/plugins/tinymce7/link-list.php` など）は、自分で CMS を読み込み、権限を確かめる
- PHP でないファイル（manifest.json・HTML・`.tpl`・`.md`）は、中身がそのまま表示される。読まれてよいことだけを書く（決まり 5）
- 同梱の要素のフォルダーは、アップデートで上書きされる。サイトが作るファイルは、その外に置く

### サイトの自作のファイル（assets/app/）

同梱の要素に足す自作のファイルは、`assets/app/<要素のフォルダー名>/` に置く。配布物はここに何も置かず、アップデートでもここのファイルを変えない。フォルダーは、使うサイトが作る。今これを読む要素は ManagerManager だけ。

| 置くもの | 場所 | 読まれ方 |
| --- | --- | --- |
| ManagerManager の自作のウィジェット | `assets/app/managermanager/widgets/<名前>/<名前>.php` | 置くだけで読まれる。同梱と同じ名前（フォルダー名）のものは読まず、システムログに警告を残す |
| ManagerManager のルール（外部ファイル） | `assets/app/managermanager/mm_rules.inc.php` | プラグインのプロパティ「Configuration Chunk」に、このパスを入れる |

- PHP には、直接開かれたときに終わる行（`if (!defined('MODX_BASE_PATH')) exit;`）を書く。上の「assets/ に置くコードと素材」の決まりは、ここのファイルにも当てはまる
- 今までの場所（`assets/plugins/managermanager/widgets/` の自作のウィジェット、`assets/plugins/managermanager/mm_rules.inc.php`）も読む。自動では移さない。ウィジェットを移したら、前のフォルダーを消す（残っていると、前のフォルダーのほうが読まれる）

## `.env` と「.」で始まるファイル

`.env` はサイトのルート（`MODX_BASE_PATH`）に置く。多くのサイトではここが公開フォルダーなので、サーバーが止めなければ `https://example.com/.env` で中身がそのまま読める。Apache の既定で止まるのは `.ht` で始まるファイルだけ。

- **新しいサイト**: `sample.htaccess` の先頭に、`.well-known` を除く「.」で始まるファイルとフォルダーを 403 にする規則がある（`EvoHtaccess::DOTFILE_RULE` と同じ行）。インストーラーが `.htaccess` を置くときに入る
- **既存のサイト**: 本体は既存の `.htaccess` にこの規則を追加しない。サイトのルートに `.env` があり、`.htaccess` にこの行か `RewriteEngine On` の行がない（または Apache・LiteSpeed 以外の）ときは、管理画面の設定チェックが、開いて確かめる URL と追加する規則を知らせる（`settings` の権限がある人だけ）。サーバーの設定で止めているかは本体から分からないので、確かめたあとは「次からこの警告を表示しない」で非表示にする
- **Apache・LiteSpeed**: `.htaccess` の `RewriteEngine On` の次の行に追加する。フレンドリー URL の規則より前に置く。`RewriteEngine On` の行がない `.htaccess` では規則が効かないので、代わりに `sample.htaccess` の内容をすべて追加する

  ```apache
  RewriteRule (^|/)\.(?!well-known(/|$)) - [F]
  ```

- **nginx**（`.htaccess` を読まない）: `server` の中に追加する

  ```nginx
  location ~ /\.(?!well-known(?:/|$)) {
      deny all;
  }
  ```

どちらも、追加したあとに `https://<サイト>/.env` を開いて、403 か 404 になることを確かめる。規則を追加できないサーバーでは、`.env` に秘密の値（DB のパスワードなど）を書かない。DB の接続の値は `config.inc.php` に、処理で決めたい値は同じディレクトリ（`manager/includes/`）の `extra.config.php` に書ける（どちらも PHP なので、URL で開いても中身は表示されない）。

## ログのファイルの形

ログは `temp/logs/<種類>/YYYY/MM/` に、1 日 1 ファイルで置く。種類は `system`（システムログ。JSON Lines）と `install`（インストールのログ）。名前の決まりと、書く先のファイルの用意と追記は `EvoLogFile`（`manager/includes/log_file.class.inc.php`）が受け持つ。インストールのログの書き手は `EvoInstallLog`（`manager/includes/install_log.class.inc.php`。1 行の形・PHP のエラーを書く受け手）で、ファイルは `EvoLogFile` で用意する。

- ファイルの名前は `<種類>-YYYY-MM-DD.<乱数 32 桁>.php`（例 `system-2026-12-16.0f3a…c9.php`）。乱数は 16 バイトの 16 進（小文字）で、その日の最初の記録を書くときに決まり、その日のあいだは同じファイルに追記する
- 1 行目は `<?php __halt_compiler(); ?>`（`EvoGuardedFile::GUARD`）で、2 行目からが記録。URL で開かれると、PHP として何も出力せずに終わる。PHP として動かないサーバーでも、名前を推測できない
- 1 行目は、追記のたびにファイルの鍵（`flock`）を取り、ファイルが空のときだけ書く（`EvoGuardedFile::append()`）。同時に書いても 1 行目は 1 回だけで、記録の行は混ざらない。1 行目の無い `.php` は作られない
- その日のファイルを探すのは、月のフォルダの中の名前の照合（`EvoLogFile::current()`）。書くたびに `temp/logs/<種類>/.lock` の鍵を取り、その日のファイルを探す・上限なら回す・無ければ作る・追記するまでを鍵の中で行う（`EvoLogFile::append()`）。用意と追記を分けると、そのあいだに別の要求が回して書き込み中のファイルが 2 つになるため。同時の要求でも 1 日に 1 つになる。鍵の効かない置き場所で 2 つ作られたときは、名前の順で先のファイルに書き、読む側は両方を読む
- 大きさの上限（`system_log_max_bytes`。既定 100MB）を超えたファイルは `<種類>-YYYY-MM-DD.<世代>.<乱数>.php` に名前を変え（世代は 1 がいちばん新しい。乱数はそのまま）、新しいファイルを作る。世代は 10 まで残す
- 管理画面とダウンロードで見せる名前は、乱数を含まない `<種類>-YYYY-MM-DD.log`（回したファイルは `.log.<世代>`）。`EvoLogFile::displayName()` が作る。システムログの画面（a=114）の `file` の値は保存先の相対パス（乱数を含む）で、ログを見る権限のある管理者の画面と、その要求の記録（システムログの `request.url`・Web サーバーのアクセスログ）にだけ出る。管理画面のダウンロードは、1 行目を除いた JSON Lines を渡す
- 以前の形（`<種類>-YYYY-MM-DD.log` と `.log.<世代>`。1 行目なし）も、一覧・表示・検索・削除・保存日数での片付けの対象にする。ファイルの名前がどちらの形かは `EvoLogFile::parse()` だけで判定する。以前の形のファイルには追記しない
- アップデートのマイグレーション（`20261216_110000_convert_legacy_logs`）が、`temp/logs/` に残る以前の形のファイルを今の形に置き換える（`EvoLogFile::convertLegacy()`。日付・世代・時刻（mtime）・権限は元のまま）。対象は `temp/logs/system/` の `system-*` と `temp/logs/install/` の `install-*` だけで（`EvoLogFile::legacyFiles()`）、ほかのフォルダやほかの名前の `.log` は触らない。以前の形は日付から名前を推測でき、保存日数が 0（消さない）のサイトでは残り続けるため、保存日数で消えるのを待たない。置き換えられなかったファイルは `.log` のまま残り、システムログに件数の警告が残る
- `temp/logs/` には保護の `.htaccess` も置くが、守りはファイルの形が受け持つ（`.htaccess` は重ねての守り）

## エディターに貼り付けた画像の置き場所

エディター（TinyMCE 7）に貼り付けた・ドロップした画像は、ファイルピッカーの操作 `uploadPasted`（`api.php`）で `{rb_base_dir}/images/年/月/` に保存し、本文にはその URL を入れる。年・月と時刻は、サイトのタイムゾーン（`site_timezone`）での今の時刻。

- フォルダーは、無ければ 1 階層ずつ作る（`FileStore::ensureFolderPath()`）。ピッカーの「フォルダーを作る」と同じ決まりで、守る場所には作らず、同名のファイルがあれば作らない。パーミッションは `new_folder_permissions`、管理操作ログには `[picker] Created Folder` を 1 階層ずつ残す
- 名前は、名前の無い画像（スクリーンショットなど。名前が `image.拡張子`）なら、リソースの編集では `pasted-doc-{リソースID}-{連番}.拡張子`（例 `pasted-doc-12-1.png`）、チャンクの編集では `pasted-chunk-{チャンクID}-{連番}.拡張子`。連番は、そのフォルダーにある同じ種類・ID（`pasted-doc-12-*`）の連番の最大 + 1（無ければ 1）。途中の番号を消しても、その番号は使い回さない（同じ名前で別の画像になると、ブラウザーや CDN が古い画像を出すため）。いちばん大きい番号を消したときだけ、その番号がまた使われる（番号はフォルダーの中身だけで決め、別に持たない）。同時の貼り付けでも重ならないよう排他的に確保し、取り合いで負けたら次の番号で取り直す（`FileStore::savePastedFile()`）。リソース・チャンクの ID は、画面が `kind`（`doc`・`chunk`）と `id` で送る。サーバーは種類と 1 以上の整数かだけを確かめ（それ以外は 400）、ID は名前に使うだけで実在は確かめない（見えない文書の ID があるかを調べる口にしないため）。ファイルをドロップしたときなど、名前のあるファイルは元の名前のまま。同名があれば `名前(1).拡張子`（ピッカーのアップロードと同じ）
- ID の無い画面（新しいリソース・新しいチャンク）では、アップロードしない。新しいリソースは `data:` 画像をエディターに置き、保存時の変換がファイルにする。新しいチャンクは貼り付けた画像を受けない
- 拡張子（`upload_images`）・大きさ（`upload_maxsize`）・名前の無害化・`image_limit_width` による縮小・ファイルのパーミッション（`new_file_permissions`）・`OnFileBrowserUpload` の発火は、ピッカーのアップロード（`upload`）と同じ
- 画像の置き場所はこの 1 か所に決まっていて、リクエストでは変えられない。種類が `images` 以外の要求は断る
- 月のフォルダーは、保存できるファイルが 1 つ以上あるときだけ作る（拡張子・大きさの確かめ `FileStore::checkNewFile()` が通ってから）。確かめで全部はねられた要求では、空のフォルダーを作らない
- ピッカーの操作は、管理画面のセッションではロールの権限で決める。無ければ 403 `forbidden`

  | 権限 | 操作 |
  | --- | --- |
  | `file_upload`（ファイルのアップロード） | ファイルを増やす操作。`upload`・`uploadPasted`・`mkdir`・`copy`・`saveImage` の `mode=copy` |
  | `file_edit`（ファイルの変更と削除） | 今あるファイルを変える操作。`rename`・`move`・`delete`・`saveImage` の `mode=overwrite` |

  - 一覧・サムネイル・ダウンロードには、どちらも要らない。ウェブユーザーのセッション（`rb_webuser`）はロールを持たないので、増やす操作だけができ、変える操作は断る。ファイル管理（a=31）は `file_manager` だけで決め、この 2 つを見ない
  - 判定は `BrowserScope::allows()` に寄せる（ピッカーは要求のたびにロールから読み直す）。`api.php` の振り分けが操作の表の `perm` で見る（`saveImage` は `mode` が分かる操作の中）。操作を足すときは、表に `perm` を書く
  - 画面は `BrowserView::jsConfig()` の `canUpload`・`canModify` で、ボタン・右クリックのメニュー・キー・ドラッグ・画像の保存のしかたを出し分ける。TinyMCE は、`file_upload` が無いと `canUploadPasted()` が false になる
- 管理画面のエディターで、ピッカーを使えない利用者（`use_browser` が無効など）には貼り付けのアップロードを出さず、貼り付けた画像は受けない（本文に `data:` の画像が入らない）。フロントのエディターでは、貼り付けた画像を受けない
- 保存する名前は、空きを `fopen('xb')` で排他的に確保（`FileStore::createFreeFile()`）してから、その空のファイルへ書く。ファイルブラウザの copy・saveImage（別名）も同じ関数を使う

保存の処理は `manager/media/browser/evo/lib/FileStore.php` にあり、`api.php` を読み込まなくても（CLI などから）使える。範囲は `PickerScope::forType()`（セッションを見ない。種類のフォルダの実体が `rb_base_dir` の外を指すときは、範囲を作らず `[code, lang, status]` を返す）で作り、`PathResolver` と合わせて渡す。アップロードの経路は `FileStore::uploadedWriter()`（`image_limit_width` による縮小を含む）、バイト列の経路は `FileStore::bytesWriter()` で書く。バイト列の経路は縮小しない（`data:` 画像の縮小は、呼ぶ側が書く前に `EvoDataUri::resize()` で行う）。管理操作ログの `Uploaded File` は 1 回の操作でまとめて書くため、呼ぶ側が `ChangeLog::record()` で記録する（`OnFileBrowserUpload` は `saveNewFile()` が発火する）。

## data: 画像（保存時の変換・CLI）の置き場所

リソースの保存時の変換（`convert_datauri_to_file`）と CLI の `content:extract-datauri` は、本文などに入っている `<img>` の `src` の `data:` 画像（Data URI）を、貼り付けた画像と同じ `{rb_base_dir}/images/年/月/` に書く（`manager/includes/datauri_store.class.inc.php` の `EvoDataUriStore` が `FileStore` を通す。詳細は `assets/docs/datauri-conversion.md`）。

- 名前は `pasted-doc-{リソースID}-{連番}.拡張子`（例 `pasted-doc-12-1.png`）。連番は、そのフォルダで同じ ID の画像の最大の番号 + 1（1 から。拡張子は問わない。消えた番号は使い回さない）。名前の決まりは `FileStore::savePastedFile()` の 1 か所（貼り付けた画像と共通）
- 年月は、保存時の変換では保存のときのサイトの時刻、CLI ではそのリソースの更新日時（`editedon`。下書きは下書きの更新日時）
- 拡張子（`upload_images`）・大きさ・同名の連番・`OnFileBrowserUpload`・管理操作ログ（`Uploaded File`）はピッカーのアップロードと同じ。大きさの上限は、保存時の変換ではピッカーの `upload_maxsize`、CLI では 50MB（`FileStore::savePastedFile()` の `$sizeLimit`）
- 保存時の変換は、ロールにファイルのアップロードの権限（`file_upload`）が無いと変換せず、`data:` のまま残す。CLI は管理画面のセッションが無く、`PickerScope::allows()` が `file_upload` に true を返すので、変換できる
- 以前の版が書いた `content/images/datauri/{リソースID}/` のファイルは動かさず、本文のその URL も書き換えない

CLI で、バイト列を `pasted-doc-{ID}-{次の番号}.拡張子` に保存する呼び方: `$scope = PickerScope::forType($modx, $config, 'images'); if (!($scope instanceof PickerScope)) { /* 範囲を作れない */ } $resolver = new PathResolver($scope); $folder = FileStore::ensureFolderPath($resolver, $scope, $modx, FileStore::pastedFolder($timestamp)); if (isset($folder['error'])) { /* フォルダーを作れない */ } $saved = FileStore::savePastedFile($resolver, $scope, $modx, $folder['dir'], 'doc', $id, 'png', strlen($bytes), FileStore::bytesWriter($modx, $bytes)); if (isset($saved['error'])) { /* 保存できない */ }`（`$timestamp` はサイトの時刻）。

## 外の置き場所（EFS・NFS など）の使い方

ルートを丸ごと外へ向ける。次のどれかを使う。

- `content/` に外の置き場所を直にマウントする
- `content/` ごとシンボリックリンクにする
- `rb_base_dir` で外の置き場所を直に指定する

`content/images` など、種類のフォルダだけを外へのリンクにする形は使えない（ピッカーが断る）。

ページの中からメディアのファイルを読む修飾子（`:imageinfo`・`:filesize`・`:readfile` など）は、`rb_base_dir`（システム設定の値。利用者ごとの設定は使わない）の実体の下も読むので、どの形でも使える（`template-system.md` の「ファイル系の修飾子が読む場所」）。`@FILE`・`@INCLUDE` で読めるのはサイトのルートの下の実体だけで、外の置き場所のファイルは読めない。

## rb_base_url（ファイルの URL の頭）の値

`rb_base_url` には、サイトの URL からの相対パス（例 `content/`）を保存する。自サイトのホストを含む値（`http://example.com/content/`）や、設置パスから始まるパス（サブディレクトリ設置の `/sub/content/`）は、保存時と読むとき（`BrowserConfig`）に `init::normalize_rb_base_url()` で相対パスに直す。別ホスト（CDN など）の値はそのまま使う。サイトの直下は `/`。

ユーザー設定の `rb_base_url` も、保存時に同じく直す。

- 「自サイト」かは、サイトの URL（`config('site_url')`、`assets/docs/site-url.md`）のホストと比べて決める。管理画面を開いているホストと違うホストの URL（リバースプロキシの内側・トンネルなど）は、別ホストとしてそのまま残る。
- サブディレクトリ設置で、設置パスの外を指すルートからのパス（`/sub/` 設置の `/content/`）は正しく扱えない。ホスト付きの URL で書けば扱える（入力エラーにするのは #1151 の候補）。
