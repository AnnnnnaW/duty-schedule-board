# Duty Schedule Board

「今日は誰が担当？」をサイトに出すための WordPress プラグインです。管理画面の月間カレンダーで担当者を登録し、ショートコードで本日分・月間分を表示します。

病院向けに作ったものを汎用化したので、クリニック（午前・午後の担当医）だけでなく、店舗のシフト、教室の担当講師、当番表などにも使えます。**「担当者」「カテゴリー」「午前／午後」といった呼び方はすべて設定画面から変更できます。**

- バージョン: 2.1.0
- 必要環境: WordPress 5.8+ / PHP 7.4+
- ライセンス: GPL-2.0-or-later

## できること

- 月間カレンダーで、日ごと・枠ごとに担当者を登録（**1枠に何人でも**、追加した順に表示）
- 1日を **午前・午後の2枠** に分けるか、**1日1枠** にするかを選べる
- 枠ごとの「休み」フラグと備考（例：予約のみ、10:00〜）
- 曜日で一括入力／前月からコピー／月ごとクリア
- ショートコード4種＋テーマからのテンプレート上書き
- 日本語・英語同梱（翻訳対応済み）

## インストール

1. 「プラグイン > 新規追加 > プラグインのアップロード」から zip をアップロード
2. 有効化（スケジュール用テーブル `{prefix}dutysched_slots` が自動作成されます）
3. 「担当スケジュール > 担当者」に人を登録
4. 「担当スケジュール > カレンダー」で入力して保存
5. 固定ページに `[duty_today]` を貼る

## ショートコード

| ショートコード | 表示内容 |
|---|---|
| `[duty_today]` | 本日分を枠ごとに1行 |
| `[duty_today template="inline"]` | 本日分を1行で（ヘッダー帯向き） |
| `[duty_today template="single"]` | 午前・午後で分けず、本日の担当をまとめて表示 |
| `[duty_calendar]` | 今月のカレンダー（前月・翌月の切り替え付き） |
| `[duty_calendar month="2026-09" nav="no"]` | 指定月だけを月送りなしで表示 |

### `[duty_today]` の属性

| 属性 | 初期値 | 説明 |
|---|---|---|
| `template` | default | `default` / `inline` / `single` |
| `title` | 設定画面の値 | 空 `""` で見出し非表示 |
| `show_date` | yes | `no` で日付非表示 |
| `date_format` | 設定画面の値 | PHPの日付書式 |
| `date` | （本日） | `2026-09-01` などで特定日を表示 |
| `with_role` | yes | `no` で肩書きを付けない |
| `separator` | 設定画面の値 | 複数名の区切り |
| `empty_text` / `closed_text` | 設定画面の値 | このショートコードだけ上書き |
| `class` | — | 外側要素に追加するCSSクラス |

### `[duty_calendar]` の属性

| 属性 | 初期値 | 説明 |
|---|---|---|
| `month` | （今月） | `2026-09` で固定表示（指定すると月送りは自動でオフ） |
| `nav` | yes | 前月・翌月リンクの表示 |
| `show_note` | yes | セル内の備考表示 |
| `with_role` | yes | 肩書きの有無 |
| `caption` | — | 表のキャプション |
| `class` | — | 追加CSSクラス |

## デザインの変更

テンプレートをテーマにコピーして編集できます（プラグイン更新で上書きされません）。

```
wp-content/themes/<theme>/duty-schedule-board/today-default.php
wp-content/themes/<theme>/duty-schedule-board/today-inline.php
wp-content/themes/<theme>/duty-schedule-board/today-single.php
wp-content/themes/<theme>/duty-schedule-board/calendar-month.php
```

CSSクラスはすべて `.dsb-` 始まりです。同梱CSSは設定画面でオフにできるほか、次のフィルターでも止められます。

```php
add_filter( 'dutysched_enqueue_front_style', '__return_false' );
```

## 自動更新（GitHub Releases）

WordPress は「wp.org から入れたプラグイン」しか自動更新できないため、自サイト／GitHub 配布の場合は更新の取得元を教える必要があります。**リポジトリを設定したときだけ**有効になります。

### 1. 設置先のサイトで更新元を指定

`wp-config.php` に1行追加します。

```php
define( 'DUTYSCHED_UPDATE_REPO', 'your-name/duty-schedule-board' );
```

非公開リポジトリの場合は、`repo` 読み取り権限のトークンも追加します。

```php
define( 'DUTYSCHED_UPDATE_TOKEN', 'ghp_xxxxxxxxxxxx' );
```

これだけで、通常どおり「プラグイン」画面に更新通知が出て、「更新」ボタンで最新版が入ります。取得結果は6時間キャッシュされ、設定画面の「更新」欄に現在／最新バージョンと「今すぐ確認」ボタンが出ます。

### 2. リリースの出し方

```bash
# 1. バージョンを3か所そろえる
#    duty-schedule-board.php の Version:
#    readme.txt の Stable tag:
#    README.md のバージョン表記
# 2. コミットしてタグを打つ
git commit -am "Release 2.1.0"
git tag v2.1.0
git push origin main --tags
```

タグを push すると GitHub Actions（`.github/workflows/release.yml`）が動き、

1. タグとプラグインヘッダー／readme.txt のバージョン一致をチェック
2. 全PHPファイルの構文チェック
3. 開発用ファイルを除いた `duty-schedule-board.zip` をビルド
4. リリースを作成して zip を添付

まで自動で行います。更新チェッカーはこの添付zipを優先的に取得します（無ければソースアーカイブにフォールバック）。

手元でzipだけ作りたいときは `bash bin/build-zip.sh` → `dist/duty-schedule-board.zip`。

### wp.org に出すときは外すこと

公式ディレクトリのプラグインは自前更新が禁止されています。申請前に次の2つを削除してください。

- `includes/class-duty-sched-updater.php`
- `duty-schedule-board.php` 内の `require_once ... class-duty-sched-updater.php`（と `Duty_Sched_Updater::init()` の呼び出し）

呼び出しは `class_exists()` で保護してあるので、ファイルを消して require を消すだけで動きます。

## フィルター

| フック | 用途 |
|---|---|
| `dutysched_settings` | 設定値を差し替える |
| `dutysched_capability` | 編集に必要な権限（初期値 `edit_others_posts`） |
| `dutysched_staff_display_name` | 表示名の組み立てを変える |
| `dutysched_today_args` / `dutysched_calendar_args` | テンプレートに渡すデータを加工 |
| `dutysched_locate_template` | テンプレートの探索先を変える |
| `dutysched_enqueue_front_style` | 同梱CSSの読み込み可否 |
| `dutysched_update_repo` / `dutysched_update_token` | 更新元リポジトリとトークン（定数の代わりに使える） |

## データ

- スケジュール：`{prefix}dutysched_slots`（`slot_date` × `period` でユニーク、担当者は `staff_ids` にカンマ区切り）
- 担当者：カスタム投稿タイプ `dutysched_staff`
- カテゴリー：タクソノミー `dutysched_group`
- 設定：オプション `dutysched_settings`
- 削除時にすべて消えます。残す場合は wp-config.php に `define( 'DUTYSCHED_KEEP_DATA_ON_UNINSTALL', true );`

## Clinic Schedule 1.x からの移行

有効化すると、旧プラグインの医師（`cs_doctor`）とスケジュール（`{prefix}cs_schedule`）を自動でコピーします。旧データは削除せず残すので、元に戻すこともできます。`[today_doctors]` は `[duty_today]` のエイリアスとして引き続き動作します。

**注意：CSSクラス名が `.cs-` から `.dsb-` に変わりました。** テーマ側で旧クラスを指定していた場合は書き換えてください。

## ファイル構成

```
duty-schedule-board/
├── duty-schedule-board.php       読み込み・初期化
├── uninstall.php                 削除時のクリーンアップ
├── readme.txt                    WordPress.org 形式
├── includes/
│   ├── class-duty-sched-install.php     テーブル作成・旧版からの移行
│   ├── class-duty-sched-settings.php    設定値
│   ├── class-duty-sched-staff.php       担当者CPT・カテゴリー
│   ├── class-duty-sched-data.php        データの読み書き
│   ├── class-duty-sched-template.php    テンプレート読み込み
│   ├── class-duty-sched-admin.php       管理画面（カレンダー・設定・使い方）
│   ├── class-duty-sched-shortcodes.php  ショートコード
│   └── class-duty-sched-updater.php     GitHub Releases からの自動更新（wp.org申請時は削除）
├── templates/                    上書き可能なテンプレート
├── assets/css, assets/js
├── languages/                    .pot と日本語翻訳
├── bin/build-zip.sh              配布用zipのビルド
└── .github/workflows/release.yml タグ push でリリースを自動作成
```
