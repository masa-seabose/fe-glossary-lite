# 用語台帳向けの追加項目

マイグレーション: backend/database/migrations/2026_11_18_000001_add_import_fields_to_terms_table.php

- external_id: 掲載ID（例 FE-0001）。VARCHAR(64)、NULL許可、重複禁止。未対応の既存用語はNULLのまま保持します。空文字を未割当の代わりに保存しないでください。
- abbreviation_readings: 略称から読みへのJSONオブジェクト。例 {"DDD":"でぃーでぃーでぃー","CI":"しーあい"}。NULL許可。同じ略称が異なる用語に現れることは許可します。

Termモデルに代入可能項目とarrayキャストを追加しています。既存46用語への掲載IDの割当て、Excel取り込み、管理画面の項目追加、略称読みを使った検索は別の作業です。この変更だけでは既存データを更新しません。

適用は別途承認した環境で backend から php artisan migrate を実行します。本番では --force を付けます。ロールバックすると追加2項目の値は失われますが、既存の用語・解説・関連付けは保持します。
