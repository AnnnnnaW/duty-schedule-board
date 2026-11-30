# Duty Schedule Board

「今日は誰が担当？」をサイトに出すための WordPress プラグインです。管理画面の月間カレンダーで担当者を登録し、ショートコードで本日分・月間分を表示します。

病院向けに作ったものを汎用化したので、クリニック（午前・午後の担当医）だけでなく、店舗のシフト、教室の担当講師、当番表などにも使えます。**「担当者」「カテゴリー」「午前／午後」といった呼び方はすべて設定画面から変更できます。**

- バージョン: 2.2.0
- 必要環境: WordPress 5.8+ / PHP 7.4+
- ライセンス: GPL-2.0-or-later

## できること

- 月間カレンダーで、日ごと・枠ごとに担当者を登録（**1枠に何人でも**、追加した順に表示）
- 1日を **午前・午後の2枠** に分けるか、**1日1枠** にするかを選べる
- 枠ごとの「休み」フラグと備考（例：予約のみ、10:00〜）
- **繰り返し設定**：毎週／隔週／3・4週ごと／毎月第n週・最終週 を「何年何月何日まで」または「終わりなし」で登録。先の月も自動で埋まるので毎月の作業は不要
- カレンダーで手動設定した日は、後から繰り返し設定を追加・変更しても**常に手動の内容が優先**（自分で「繰り返しに戻す」まで残る）
- 繰り返し設定は「午前/午後」「1日1枠」どちらのモードでも表示される（モードを切り替えても消えない）
- 繰り返し設定の一覧に「今後、手動で変更した日」の数を表示（その日は繰り返しの編集が反映されない）
- 既定のカレンダーは削除不可（`calendar=""` なしのショートコードが別の院を表示し始めるのを防ぐ）
- 月ごとに管理画面で「この月をサイトに公開」を押すまでサイトに出ない（院ごと）。翌月は公開まで非表示、未公開のまま月が替わると担当表の代わりに「この月の担当表は準備中です。」（文言は設定で変更可、`pending_text=""` でも上書き可）。未公開の今月はダッシュボードに警告。2.1.0 からの更新時は今月を自動で公開済みにする。設定でオフ可
- 上書き用テンプレートに `calendar-pending.php` / `today-pending.php` を追加
- 診療科（カテゴリー）ごとに色を設定でき、名前をその淡い色で囲んで横に並べる（設定で「名前の左に色の帯・1行1人」にも切替）＋カレンダーの下に凡例（上にも切替可）。複数の科に属する人は「色に使う科」を選べる
- 担当者に紹介ページのURLを設定すると、サイト上の名前がリンクになる
- **曜日ごとの設定**（院ごと）：毎週休診の曜日、曜日 × 午前/午後の診療時間、マスの色を一度設定すればずっと使われる。時間はPCでは曜日名の下に「午前：8:30〜11:30」の形で、スマホでは各日の午前/午後の下に表示。毎週休診の曜日も1日だけ診療にできる（日付ダイアログで担当者を入れる）
- 担当者ごとの診療時間（「院長は火曜午後 16:30〜19:30」など）を担当者の編集画面で**院ごとに**設定すると、その院の担当日に名前の下へ表示（両院に出る院長も院ごとに別の時間を持てる）
- 特定の日だけマスの色を変える／色なしにする（日付ダイアログ）。色を付けた休診日はグレーではなくその色
- 月ごとのお知らせ（例：年末年始の休診）を月の編集画面で入力すると、その月のカレンダーの下に表示
- 管理画面の月表示に「印刷」ボタン：サイトと同じ見た目でA4横1枚に印刷（PDF保存も可）。入りきらない月は自動で縮小して1枚に収める。今日の強調はなし
- 担当者の並びは常に「順序」どおり（日付ごとに手で入れた日も）
- サイトの月間カレンダーに文字サイズ S/M/L のボタン（選んだサイズは端末に記憶。初期サイズとボタンの有無は設定画面）
- 午前だけ入っている日は午後の行を出さない（設定でオフ可。両方空の日は従来どおり）
- 休みの日はグレー表示（丸一日休みはマスごと、半日休みはその枠だけ）
- サイトの月間カレンダーは担当者を1行1人で表示。スマホ（幅600px以下）では日付の縦一覧に切り替わる
- 繰り返し設定の変更は「○月○日以降だけ」を選べる（過去のカレンダーはそのまま残る）。「この日以降をやめる」も可
- カレンダーの日付をクリックして、その日だけ変更（繰り返しより優先、「繰り返しに戻す」で元通り）。スマホでは日付の一覧表示
- **複数カレンダー**（院・店舗ごとなど）。担当者は共通、ショートコードの `calendar="slug"` で切り替え
- 前月からコピー／月ごとクリア
- ショートコード4種＋テーマからのテンプレート上書き
- 日本語・英語同梱（翻訳対応済み）

## インストール

1. 「プラグイン > 新規追加 > プラグインのアップロード」から zip をアップロード
2. 有効化（スケジュール用テーブル `{prefix}dutysched_slots` が自動作成されます）
3. 「担当スケジュール > 担当者」に人を登録
4. 「担当スケジュール > 繰り返し設定」でいつものパターンを登録し、「カレンダー」で特定の日だけ調整
5. 固定ページに `[duty_today]` を貼る

## ショートコード

| ショートコード | 表示内容 |
|---|---|
| `[duty_today]` | 本日分を枠ごとに1行 |
| `[duty_today template="inline"]` | 本日分を1行で（ヘッダー帯向き） |
| `[duty_today template="single"]` | 午前・午後で分けず、本日の担当をまとめて表示 |
| `[duty_calendar]` | 今月のカレンダー（前月・翌月の切り替え付き） |
| `[duty_calendar month="2026-09" nav="no"]` | 指定月だけを月送りなしで表示 |
| `[duty_today calendar="hiratsuka"]` | 別のカレンダーを表示（両ショートコード共通） |

### `[duty_today]` の属性

| 属性 | 初期値 | 説明 |
|---|---|---|
| `calendar` | （既定のカレンダー） | 表示するカレンダーのスラッグまたはID |
| `template` | default | `default` / `inline` / `single` |
| `title` | 設定画面の値 | 空 `""` で見出し非表示 |
| `show_date` | yes | `no` で日付非表示 |
| `date_format` | 設定画面の値 | PHPの日付書式 |
| `date` | （本日） | `2026-09-01` などで特定日を表示 |
| `with_role` | yes | `no` で肩書きを付けない |
| `separator` | 設定画面の値 | 複数名の区切り |
| `empty_text` / `closed_text` | 設定画面の値 | このショートコードだけ上書き |
| `class` | — | 外側要素に追加するCSSクラス |
| `hide_empty` | 設定値 | `yes`/`no`。入っている枠だけ表示するか |
| `name_style` | 設定値 | `pill`（名前を診療科の淡い色で囲む）/ `band`（名前の左に色の帯） |

### `[duty_calendar]` の属性

| 属性 | 初期値 | 説明 |
|---|---|---|
| `calendar` | （既定のカレンダー） | スラッグまたはID。既定以外はアンカーが `#dutysched-calendar-{slug}` |
| `month` | （今月） | `2026-09` で固定表示（指定すると月送りは自動でオフ） |
| `nav` | yes | 前月・翌月リンクの表示 |
| `hide_empty` | 設定値 | `yes`/`no`。入っている枠だけ表示するか |
| `legend` | yes | 色の凡例を出すか |
| `legend_position` | 設定値 | 凡例の位置 `below`（カレンダーの下・右寄せ）/ `above` |
| `name_style` | 設定値 | `pill`（名前を淡い色で囲んで横に並べる）/ `band`（名前の左に帯、1行1人） |
| `font_switcher` | 設定値 | 文字サイズボタンを出すか |
| `font_size` | 設定値 | 初期の文字サイズ `s`/`m`/`l` |
| `months_ahead` | 1 | 訪問者が見られる範囲。今月から何か月先まで（初期値は今月と翌月だけ。過去の月には戻れない）。さらに「公開」していない月の手前で止まる。`month` を指定した場合は制限しない |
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

**2.2.0 で `calendar-month.php` を上書きしている場合**：外側の `id` を `$args['anchor']` にしてください（既定以外のカレンダーは `dutysched-calendar-{slug}`）。固定の `id="dutysched-calendar"` のままだと、平塚院など既定以外のカレンダーで月送り後にカレンダー位置へジャンプしません。

管理画面の月表示は「前月〜12か月先」まで（フィルター `dutysched_admin_month_range` で `array( 戻れる月数, 進める月数 )` を変更可）。

月送りのURLパラメータは、既定のカレンダーが `dutysched_month`、それ以外が `dutysched_month_{slug}` です（カレンダーごとに独立して動きます）。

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

これだけで、通常どおり「プラグイン」画面に更新通知が出て、「更新」ボタンで最新版が入ります。取得結果は6時間キャッシュされ、設定画面の「更新」欄に現在／最新バージョンと「今すぐ確認」ボタンが出ます（未設定のときはバージョンだけ表示）。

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

- カレンダー：オプション `dutysched_calendars`（＋既定ID `dutysched_default_calendar`）
- その日だけの入力：`{prefix}dutysched_slots`（`calendar_id` × `slot_date` × `period` でユニーク、担当者は `staff_ids` にカンマ区切り）。繰り返し設定と同じ内容は保存しない
- 繰り返し設定：`{prefix}dutysched_rules`（規則だけを保存し、表示のたびに日付を計算）
- 担当者を出すカレンダーの絞り込み：投稿メタ `_dutysched_calendars`（空＝全カレンダー）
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
│   ├── class-duty-sched-calendars.php   カレンダー（複数）
│   ├── class-duty-sched-rules.php       繰り返し設定の保存と展開
│   ├── class-duty-sched-staff.php       担当者CPT・カテゴリー
│   ├── class-duty-sched-data.php        データの読み書き
│   ├── class-duty-sched-template.php    テンプレート読み込み
│   ├── admin/
│   │   ├── class-duty-sched-admin.php            メニュー・アセット・画面共通の部品
│   │   ├── class-duty-sched-admin-calendar.php   月表示（日付クリックで1日ずつ編集）
│   │   ├── class-duty-sched-admin-rules.php      繰り返し設定
│   │   ├── class-duty-sched-admin-calendars.php  カレンダー管理
│   │   ├── class-duty-sched-admin-settings.php   設定・更新
│   │   └── class-duty-sched-admin-help.php       使い方
│   ├── class-duty-sched-shortcodes.php  ショートコード
│   └── class-duty-sched-updater.php     GitHub Releases からの自動更新（wp.org申請時は削除）
├── templates/                    上書き可能なテンプレート
├── assets/css, assets/js
├── languages/                    .pot と日本語翻訳
├── tests/                        テスト（配布zipには含まれない）。サイトの入力を全部消すので捨てサイト専用
│   ├── run-2.2.php               基本動作  ┐ wp --exec="define( 'DUTYSCHED_ALLOW_DESTRUCTIVE_TESTS', true );"
│   ├── run-edge.php              境界値    │    eval-file tests/<file>.php
│   ├── run-scenarios.php         登録パターン（1か月分を実際の入力どおりに登録し、毎日の表示を確認）┘
│   ├── http-fixture.php          http-tests.js 用にサイトを準備（wp eval-file で実行）
│   └── http-tests.js             管理画面への実リクエスト・画面からの登録（Playwright）
├── bin/build-zip.sh              配布用zipのビルド
└── .github/workflows/release.yml タグ push でリリースを自動作成
```
