# ExecPlan: API を有効にする設定と、トークンによる認証

## Purpose / Big Picture

API（`/api/v1/…`。`assets/docs/api.md`）を、サイトの管理者が有効にしたときだけ応答させる。続けて、外部のプログラムが管理画面のユーザーとして API を使うためのトークンを用意する。公開中の記事を読む API（#675）は M1 があれば作れる。記事を書く API（#676）には M2 が要る。

2026-02-14 に作った計画を、2026-12-29 に今のコードに合わせて書き直した。

## Progress

- [x] (2026-12-29) M1: 有効・無効の設定、メンテナンス中の 503、`Authorization` ヘッダーを PHP へ渡す規則
- [ ] M2: トークンの発行・取り消し・照合

## Surprises & Discoveries

- PHP を FPM で動かす Apache では、`Authorization` ヘッダーが PHP に届かない。`.htaccess` の規則に `E=HTTP_AUTHORIZATION:%{HTTP:Authorization}` を付けると、`REDIRECT_HTTP_AUTHORIZATION` で届く（`httpd:2.4` と `php:8.4-fpm` で確かめた）。`/api.php?route=…` で直接開いたときは届かない。API のための規則を `.htaccess` に足さないと決めたので（#671）、M2 では、`Authorization` に加えて、サーバーの設定が無くても届く名前のヘッダー（`X-Api-Token` など）でも受け取る形を考える
- 今ある `bearer_token`（`DocumentParser::verifyBearerToken()`）は、メンテナンス中のサイトを書き出すための使い捨ての合言葉で、10 分で切れ、サイトに 1 つしか無い

## Decision Log

- 2026-12-29 / 本人 / API は初めは無効にする。アップデートしただけのサイトに、新しい入口を開かない
- 2026-12-29 / 本人 / 管理画面の URL の変更（#672・#673）より API を先に進める
- 2026-12-29 / Claude / メンテナンス中は、管理画面にログインしていても 503 にする。セッションで結果が変わると、使う側が動きを確かめにくい
- 2026-12-29 / Claude / `bearer_token` とはまとめない。期限・数・誰の権限で動くかが違う
- 2026-12-29 / Claude / 管理画面のセッションは、API の認証に使わない。使う画面が無く、別のサイトからの送信を防ぐ仕組みが余分に要る
- 2026-12-29 / Claude / 時刻と使い捨ての値による再送の防止、独自の署名（`X-EVO-*`）は作らない。HTTPS の上のトークンで足り、使う側の手間が増える
- 2026-12-29 / Claude / 回数の制限は、読む API には付けない。公開側のページと同じ負荷で、ページにも制限は無い。トークンの照合の失敗だけを M2 で扱う

## Outcomes & Retrospective

## Context and Orientation

- `api.php`: 入口。設定を見て、ルートを選んで JSON を返す
- `manager/includes/api_router.class.inc.php`・`api_routes.inc.php`: 振り分けとルートの一覧
- `manager/includes/cookie_token.class.inc.php`: ログイン状態の維持のトークン。値の形（引くための値と、確かめる値。DB にはハッシュだけ）は M2 でも同じにする
- トークン: 外部のプログラムがパスワードの代わりに送る、長い乱数の値

## Plan of Work

M1 は設定と応答だけで、DB は変えない。M2 はトークンの表を足し、発行と取り消しを自分のプロフィールの画面と CLI に置く。M2 の細かい形（権限の範囲、期限）は、#676 の計画と一緒に本人に確かめてから始める。

## Concrete Steps

1. M1: `api.php`・`default.config.php`・`settings_form.definition.inc.php`・言語ファイル・`index.php`・`cache_sync.class.php`・`api.md`。期待: 無効のとき `/api/v1` はサイトのページ（無ければ 404）、`/api.php` は 403、メンテナンス中 503、有効のとき 200
2. M2: 着手のときに書く

## Validation and Acceptance

- 新しく入れたサイトと、上げたサイトで、`/api/v1` はサイトの 404、`/api.php` は 403（`api_disabled`）
- 設定を「有効」にして保存すると、次の要求から 200
- メンテナンスモードでは、ログインしていても 503（`site_unavailable`）

## Idempotence and Recovery

設定を「無効」に戻せば、API は応答しなくなる。M1 は DB の構造を変えない。

## Artifacts and Notes

- Issue: #674
- 順は GitHub の依存が正（親の #2060 は閉じた）
- 前の段階: `.agent/plans/archive/2026-12-29-api-router-foundation.md`（#671）
- M1 のブランチ（#671 の PR に積む。Issue に紐づけない）: feat/674-api-enable

## Interfaces and Dependencies

- システム設定 `api_enabled`（`0`・`1`。既定は `0`）
- エラーの `code`: `api_disabled`（403）・`site_unavailable`（503）
