IO_MFi
======

Japanese version: [README.md](README.md)

A PHP library for reading MFi (the NTT DOCOMO i-mode ringtone format, extension .mld). It requires IO_Bit.
It reads the file header, the data information part and the event list of each track into arrays (parse), and dumps them (dump), and writes them back to binary (build). It is an early prototype.
Not limited in use, free to copy and modify under the MIT license.
Please contact me if it does not work in your environment or if you want new features.

# License

MIT License

# Install

```
% composer require yoya/io_mfi
```

Run the samples at the top of the project where you installed it with Composer (IO_Bit is loaded from `vendor/autoload.php` in the current directory).

# Usage

- mfidump.php (dumps the structure)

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

  The file can also be given with `-f <file>` (`-f -` reads STDIN). With `-h`, each file header, data information entry, track header (the 8 bytes of identifier and length) and event is followed by a hex dump of its bytes.

```
% php vendor/yoya/io_mfi/sample/mfidump.php -f test.mld -h
```

- mfirebuild.php (parses, builds again and writes the result to STDOUT)

```
% php vendor/yoya/io_mfi/sample/mfirebuild.php -f test.mld > out.mld
```

- Using it from PHP (lists the time, voice, note name and length of each note)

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

# Design

| Class | Role |
|---|---|
| `IO_MFi` | The whole MFi file. `parse()`, `dump()` and `build()` |
| `IO_Bit` (separate package) | Byte and bit level reading and writing |

- `parse()` stores the result in array properties.
  - `headers`: the file header (`Identifier`, `FileLength`, `OffsetToTrack`, `DataTypeMajor`, `DataTypeMinor`, `NumberOfTrack`)
  - `datainfos`: the data information part. Each entry has `Identifer`, `Length` and `Data`
  - `tracks`: the track part. Each track has `Identifer`, `Length` and the event array `Events`
  - The key spelling `Identifer` is kept as it was.
- In data information, `Data` is the raw string for `titl`, `copy`, `prot` and `date`, a 1-byte value for `sorc`, a 2-byte value for `note` and `exst`, and a 4-byte integer for `vers`. An unknown identifier keeps its `Length` bytes as a string.
- An event has `DeltaTime` (1 byte) and `StatusInfo`.
  - A `StatusInfo` other than 0xFF is a note message. The top 2 bits are the voice and the low 6 bits the pitch (0x00 is A, 0x1B middle C, 0x3E B). `Data` is the note length.
  - When the data information `note` is 1 (MFi2), `Data2` is also read (top 6 bits velocity, low 2 bits octave shift).
  - 0xFF is an extended status. `StatusInfo2` holds its type. 0xF0, 0xF1 and 0xFF have a 2-byte length and contents (`Length`, `Data`); the others have a 1-byte `Data`.
- `dump($opts)` hex dumps the original input bytes of each element when `$opts['hexdump']` is true.
- `build()` returns the binary built from the arrays as a string.
  - `FileLength`, `OffsetToTrack`, the track `Length`, the `Length` of extended statuses 0xF0, 0xF1 and 0xFF, and the `Length` of variable size data information (`titl` and so on, unknown identifiers too) are recomputed from what is written.
  - Identifiers with a fixed size (`sorc`, `note`, `exst`, `vers`) write `Data` with that size and `Length` as read (parse does not look at this `Length` either).
  - `NumberOfTrack` is written as read.
  - Bytes that parse skipped (fewer than 6 after the last data information entry, fewer than 3 after the last event of a track, fewer than 8 after the last track) are written back as they were.
  - The `Data2` of a note event is written only when the data information `note` is 1. build throws an Exception when `note` and the presence of `Data2` disagree, when a value is out of range, or when an identifier is not 4 bytes.
  - Building without changes gives the original input byte for byte.
- `noteTable` maps a pitch value to a note name (`A`, `A+`, ... , `n/a`).
- `parse()` throws an Exception when the identifier is not `melo`, when the file length does not match the header, or when `OffsetToTrack` is less than 3. Truncated data gives an IO_Bit_Exception. mfidump.php prints the message to STDERR and exits with status 1.

# Known limitations

- The contents of extended statuses (tempo, program, tone editing 0xF0, vibrato 0xF1, device-dependent 0xFF and so on) are not interpreted; the values are kept as they are.
- `vers` is read as a 4-byte integer (the string `0200` is shown as 808595504).
- The data information `exst` is read but not used when reading events.
- Identifiers with a fixed size (`sorc`, `note`, `exst`, `vers`) are read with that size, without looking at `Length`.
- Calling `parse()` twice on the same object appends to the arrays.

# Test

```
% php -d include_path=.:../IO_Bit tests/run.php
```

IO_Bit is loaded from `vendor/` (after composer install) or include_path.

# Reference

- https://pwiki.awm.jp/~yoya/?MFi
- http://www.awm.jp/~yoya/cache/homepage2.nifty.com/cstation/mfi_1.html (the MFi file format, cached copy)

# More detail

- https://github.com/yoya/IO_MFi/wiki
