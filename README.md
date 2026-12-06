IO_MFi
======

English version: [README.en.md](README.en.md)

MFi (NTT ドコモの i モードの着信メロディ、拡張子 .mld) を読む為の PHP ライブラリです。IO_Bit が必要です。
ファイルヘッダ部、データインフォメーション部、トラック部のイベント列を配列に読み込み (parse)、ダンプし (dump)、バイナリに書き戻し (build) ます。初期の試作です。
利用に制限はかけません。コピーも改変もご自由にどうぞ。MIT ライセンスにしました。
自分の環境だと動かないとか、機能が欲しいとかいった要望があれば連絡下さい。

# License

MIT License

# Install

```
% composer require yoya/io_mfi
```

サンプルは、Composer で入れたプロジェクトのトップで動かして下さい (IO_Bit をカレントディレクトリの `vendor/autoload.php` から読みます)。

# Usage

- mfidump.php (構造のダンプ)

```
% php vendor/yoya/io_mfi/sample/mfidump.php test.mld
Header Part:
  Identifier: melo
  FileLength: 66
  OffsetToTrack: 28
  DataTypeMajor: 2 (music data MFi2)
  DataTypeMinor: 1 (whole)
  NumberOfTrack: 1
Data Information Part:
  [0] titl (len:4) Data: test
  [1] sorc (len:1) Data: 0
  [2] note (len:2) Data: 1
Track Part
  [0]
    Identifer: trac
    Length: 28
    Event:
      [0]  DeltaTime: 0  StatusInfo: 255  195  Data: 120
      [1]  DeltaTime: 0  StatusInfo: 255  224  Data: 0
      [2]  DeltaTime: 0  StatusInfo: 255  226  Data: 63
      [3]  DeltaTime: 0  StatusInfo: 27  Data: 48 252
             Voice: 0  Note: 27(C)  Length:48
             Velocity: 63  OctaveShift: 0
(omit)
      [6]  DeltaTime: 48  StatusInfo: 255  223  Data: 0
```

  `-f <file>` でもファイルを指定できます (`-f -` で標準入力)。`-h` を付けると、ファイルヘッダ、データインフォメーションの各エントリ、各トラックのヘッダ (識別子と長さの 8 バイト)、各イベントのバイト列を 16 進ダンプで添えます。

```
% php vendor/yoya/io_mfi/sample/mfidump.php -f test.mld -h
```

- mfirebuild.php (parse して build し直したものを標準出力に出す)

```
% php vendor/yoya/io_mfi/sample/mfirebuild.php -f test.mld > out.mld
```

- PHP から使う例 (ノートの時刻・ボイス・音名・長さを並べる)

```php
<?php
require 'vendor/autoload.php';

$mfi = new IO_MFi();
$mfi->parse(file_get_contents('test.mld'));
echo "Tracks: ".$mfi->headers['NumberOfTrack'].PHP_EOL;

foreach ($mfi->tracks as $track) {
    $time = 0;
    foreach ($track['Events'] as $event) {
        $time += $event['DeltaTime'];
        if ($event['StatusInfo'] != 0xFF) { // note message
            $note = $event['StatusInfo'] & 0x3F;
            echo "time:$time voice:".($event['StatusInfo'] >> 6)." note:".$mfi->noteTable[$note]." length:".$event['Data'].PHP_EOL;
        }
    }
}
```

```
% php notes.php
Tracks: 1
time:0 voice:0 note:C length:48
time:48 voice:0 note:D length:48
time:96 voice:0 note:E length:48
```

# 設計概要

| クラス | 役割 |
|---|---|
| `IO_MFi` | MFi 全体。`parse()`、`dump()`、`build()` |
| `IO_Bit` (別パッケージ) | バイト・ビット単位の読み書き |

- `parse()` の結果は配列のプロパティに入ります。
  - `headers`: ファイルヘッダ部 (`Identifier`, `FileLength`, `OffsetToTrack`, `DataTypeMajor`, `DataTypeMinor`, `NumberOfTrack`)
  - `datainfos`: データインフォメーション部。1 つずつ `Identifer`, `Length`, `Data` を持ちます
  - `tracks`: トラック部。1 つずつ `Identifer`, `Length` と、イベントの配列 `Events` を持ちます
  - キーの綴り `Identifer` は元のままです。
- データインフォメーションの `Data` は、`titl`, `copy`, `prot`, `date` が文字列のまま、`sorc` が 1 バイト、`note`, `exst` が 2 バイト、`vers` が 4 バイトの整数です。知らない識別子は、長さの分を文字列で持ちます。
- イベントは `DeltaTime` (1 バイト) と `StatusInfo` を持ちます。
  - `StatusInfo` が 0xFF 以外はノートメッセージです。上位 2 ビットがボイス、下位 6 ビットが音程 (0x00 が A、0x1B が真ん中の C、0x3E が B)。`Data` が音の長さです。
  - データインフォメーションの `note` が 1 のとき (MFi2) は、`Data2` (上位 6 ビットが音の強さ、下位 2 ビットがオクターブシフト) も読みます。
  - 0xFF は拡張ステータスです。`StatusInfo2` に種類が入り、0xF0, 0xF1, 0xFF は 2 バイトの長さと中身 (`Length`, `Data`)、それ以外は 1 バイトの `Data` です。
- `dump($opts)` は `$opts['hexdump']` が真のとき、要素ごとに元の入力のバイト列を 16 進ダンプします。
- `build()` は配列からバイナリを文字列で返します。
  - `FileLength`、`OffsetToTrack`、トラックの `Length`、拡張ステータス 0xF0, 0xF1, 0xFF の `Length`、可変長のデータインフォメーション (`titl` など、知らない識別子も) の `Length` は、書いた中身から計算し直します。
  - 決まった長さの識別子 (`sorc`, `note`, `exst`, `vers`) は決まった長さで `Data` を書き、`Length` は読んだ値のまま書きます (parse もこの `Length` を見ないため)。
  - `NumberOfTrack` は読んだ値のまま書きます。
  - parse が読み飛ばしたバイト (最後のデータインフォメーションの後の 6 バイト未満、トラックの最後のイベントの後の 3 バイト未満、最後のトラックの後の 8 バイト未満) は、元のまま書き戻します。
  - ノートイベントの `Data2` は、データインフォメーションの `note` が 1 のときだけ書きます。`note` と `Data2` の有無が食い違うとき、値が範囲外のとき、識別子が 4 バイトでないときは Exception を投げます。
  - 変更しないで build すると、元の入力とバイト単位で一致します。
- `noteTable` は音程の値から音名 (`A`, `A+`, ... , `n/a`) を引く表です。
- 識別子が `melo` でない、ファイル長がヘッダと合わない、`OffsetToTrack` が 3 より小さいとき、`parse()` は Exception を投げます。データが途中で切れているときは IO_Bit_Exception です。mfidump.php はメッセージを STDERR に出し、終了コード 1 で終わります。

# 既知の制限

- 拡張ステータスの中身 (テンポ、音色、音色編集 0xF0、ビブラート 0xF1、機種依存 0xFF など) は解釈せず、値をそのまま持ちます。
- `vers` は 4 バイトの整数として読みます (中身が文字列 `0200` なら 808595504 と表示されます)。
- データインフォメーションの `exst` は読むだけで、イベントの読み方には使いません。
- 決まった長さの識別子 (`sorc`, `note`, `exst`, `vers`) は `Length` を見ずに決まった長さで読みます。
- 同じオブジェクトで `parse()` を 2 回呼ぶと、配列に追記されます。

# Test

```
% php -d include_path=.:../IO_Bit tests/run.php
```

IO_Bit は `vendor/` (composer install した場合) か include_path から読みます。

# Reference

- https://pwiki.awm.jp/~yoya/?MFi
- http://www.awm.jp/~yoya/cache/homepage2.nifty.com/cstation/mfi_1.html (MFi のファイルフォーマット。キャッシュ)

# More detail

- https://github.com/yoya/IO_MFi/wiki

## IO_Bit の利用箇所

ヘッダやチャンクの長さの読み込みに `getUI16BE()` や `getUI32BE()` を使います。

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
