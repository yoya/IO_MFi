IO_MFi
======

English version: [README.en.md](README.en.md)

MFi (NTT ドコモの i モードの着信メロディ、拡張子 .mld) を読む為の PHP ライブラリです。IO_Bit が必要です。
ファイルヘッダ部、データインフォメーション部、トラック部のイベント列を配列に読み込み (parse)、ダンプし (dump) ます。
書き出し (build) はありません。初期の試作です。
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
| `IO_MFi` | MFi 全体。`parse()` と `dump()` |
| `IO_Bit` (別パッケージ) | バイト・ビット単位の読み込み |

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
- `noteTable` は音程の値から音名 (`A`, `A+`, ... , `n/a`) を引く表です。
- 識別子が `melo` でない、ファイル長がヘッダと合わない、`OffsetToTrack` が 3 より小さいとき、`parse()` は Exception を投げます。データが途中で切れているときは IO_Bit_Exception です。mfidump.php はメッセージを STDERR に出し、終了コード 1 で終わります。

# 既知の制限

- 読み込みとダンプだけです。build はありません。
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
