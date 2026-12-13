<?php
/*
 * regression tests (no dependency)
 * usage: php tests/run.php
 *   IO_Bit is loaded from vendor/ (composer install) or include_path.
 */

$root = dirname(dirname(__FILE__));
if (is_readable($root.'/vendor/autoload.php')) {
    require_once $root.'/vendor/autoload.php';
}
set_include_path($root.PATH_SEPARATOR.get_include_path());

$failed = 0;
$passed = 0;

function check($name, $expect, $actual) {
    global $failed, $passed;
    if ($expect === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL: $name".PHP_EOL;
    echo "  expect: ".var_export($expect, true).PHP_EOL;
    echo "  actual: ".var_export($actual, true).PHP_EOL;
}

// synthetic MFi
function info($id, $data) {
    return $id.pack('n', strlen($data)).$data;
}

function trac($body) {
    return "trac".pack('N', strlen($body)).$body;
}

function mfi($infos, $tracks, $major = 1, $minor = 1, $offsetDelta = 0) {
    $di = implode('', $infos);
    $body = pack('n', strlen($di) + 3 + $offsetDelta).chr($major).chr($minor).chr(count($tracks)).$di.implode('', $tracks);
    return "melo".pack('N', strlen($body)).$body;
}

// run php in a child process (for warnings, exit status and STDOUT/STDERR)
function runPHP($args, $stdin, $include_path = null, $cwd = null) {
    global $root;
    $cmd = array(PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'error_reporting='.E_ALL,
                 '-d', 'include_path='.(is_null($include_path) ? get_include_path() : $include_path));
    $cmd = implode(' ', array_map('escapeshellarg', array_merge($cmd, $args)));
    $proc = proc_open($cmd, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, is_null($cwd) ? $root : $cwd);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($proc);
    return array($status, $stdout, $stderr);
}

// parse and dump in a child process
function dumpMFi($data) {
    return runPHP(array('-r', 'require "IO/MFi.php"; $m = new IO_MFi(); $m->parse(stream_get_contents(STDIN)); $m->dump();'), $data);
}

// parse in a child process, print the exception message or the number of tracks
function parseMFi($data) {
    return runPHP(array('-r', 'require "IO/MFi.php"; $m = new IO_MFi(); try { $m->parse(stream_get_contents(STDIN)); echo "tracks:".count($m->tracks); } catch (Exception $e) { echo "Exception: ".$e->getMessage(); }'), $data);
}

// tempo, C (0x1B), rest of voice 3 with note B (0xFE), End of Track
$track = trac("\x00\xFF\xC3\x78"."\x00\x1B\x30"."\x30\xFE\x30"."\x30\xFF\xDF\x00");
$basic = mfi(array(info('titl', 'test'), info('sorc', "\x00")), array($track));

/*
 * loads and dumps without warnings (default: in a switch was "default;")
 */
list($status, $stdout, $stderr) = dumpMFi($basic);
check('dump: exit status', 0, $status);
check('dump: no warnings', '', $stderr);
check('dump: title', true, strpos($stdout, "[0] titl (len:4) Data: test") !== false);
check('dump: note C', true, strpos($stdout, "Voice: 0  Note: 27(C)  Length:48") !== false);

/*
 * note table (0x3E is B, 0x3F is n/a)
 */
list($status, $stdout, $stderr) = dumpMFi(mfi(array(), array(trac("\x00\x3E\x30"."\x00\x3F\x30"."\x00\x3C\x30"."\x30\xFF\xDF\x00"))));
check('note table: no warnings', '', $stderr);
check('note table: 0x3E', true, strpos($stdout, "Note: 62(B)") !== false);
check('note table: 0x3F', true, strpos($stdout, "Note: 63(n/a)") !== false);
check('note table: 0x3C', true, strpos($stdout, "Note: 60(A)") !== false);

/*
 * dump decodes notes of voice 3 (status 0xC0-0xFE, only 0xFF is extended status)
 */
list($status, $stdout, $stderr) = dumpMFi($basic);
check('voice 3 note 0x3E', true, strpos($stdout, "Voice: 3  Note: 62(B)  Length:48") !== false);
check('extended status not decoded as note', 2, substr_count($stdout, "Voice: "));

/*
 * DataTypeMinor labels (00h music data, 01h whole, 02h partial)
 */
list($status, $stdout, $stderr) = dumpMFi($basic);
check('minor 1: whole', true, strpos($stdout, "DataTypeMinor: 1 (whole)") !== false);
list($status, $stdout, $stderr) = dumpMFi(mfi(array(), array($track), 2, 0));
check('major 2', true, strpos($stdout, "DataTypeMajor: 2 (music data MFi2)") !== false);
check('minor 0: music data', true, strpos($stdout, "DataTypeMinor: 0 (music data)") !== false);
list($status, $stdout, $stderr) = dumpMFi(mfi(array(), array($track), 1, 2));
check('minor 2: partial', true, strpos($stdout, "DataTypeMinor: 2 (partial)") !== false);

/*
 * unknown data information chunk is skipped by its length
 */
list($status, $stdout, $stderr) = dumpMFi(mfi(array(info('supt', 'abcd'), info('titl', 'test')), array($track)));
check('unknown info: no warnings', '', $stderr);
check('unknown info: data', true, strpos($stdout, "[0] supt (len:4) Data: abcd\n") !== false);
check('unknown info: next chunk', true, strpos($stdout, "[1] titl (len:4) Data: test\n") !== false);
check('unknown info: track', true, strpos($stdout, "Note: 27(C)") !== false);

/*
 * OffsetToTrack less than 3 (the type and track count bytes) is rejected
 */
list($status, $stdout, $stderr) = parseMFi(mfi(array(info('titl', 'test')), array($track), 1, 1, -13));
check('OffsetToTrack 0', 'Exception: OffsetToTrack(0) is less than 3', $stdout);
list($status, $stdout, $stderr) = parseMFi(mfi(array(), array($track), 1, 1, -1));
check('OffsetToTrack 2', 'Exception: OffsetToTrack(2) is less than 3', $stdout);
list($status, $stdout, $stderr) = parseMFi(mfi(array(), array($track)));
check('OffsetToTrack 3', 'tracks:1', $stdout);

/*
 * identifier check message
 */
list($status, $stdout, $stderr) = parseMFi('XXXX'.substr($basic, 4));
check('not melo', 'Exception: Identifer(XXXX) is not melo', $stdout);

/*
 * Composer install: IO_Bit from vendor/autoload.php, repo not on include_path
 */
$proj = sys_get_temp_dir().'/iomfi_'.getmypid();
@mkdir($proj.'/vendor', 0777, true);
$bitdir = dirname(dirname(stream_resolve_include_path('IO/Bit.php')));
file_put_contents($proj.'/vendor/autoload.php', '<?php
spl_autoload_register(function ($class) {
    foreach ('.var_export(array($bitdir, $root), true).' as $dir) {
        $file = $dir."/".str_replace("_", "/", $class).".php";
        if (is_readable($file)) { require_once $file; return; }
    }
});
');
file_put_contents($proj.'/test.mld', $basic);
list($status, $stdout, $stderr) = runPHP(array($root.'/sample/mfidump.php', 'test.mld'), '', '.', $proj);
check('composer: sample exit status', 0, $status);
check('composer: sample output', true, strpos($stdout, "Note: 27(C)") !== false);
list($status, $stdout, $stderr) = runPHP(array('-r', 'require "vendor/autoload.php"; $m = new IO_MFi(); $m->parse(file_get_contents("test.mld")); echo count($m->tracks);'), '', '.', $proj);
check('composer: autoload', '1', $stdout);
unlink($proj.'/test.mld');
unlink($proj.'/vendor/autoload.php');
rmdir($proj.'/vendor');
rmdir($proj);

/*
 * mfidump.php: usage and parse errors
 */
list($status, $stdout, $stderr) = runPHP(array('sample/mfidump.php'), '');
check('mfidump no argument: exit status', 1, $status);
check('mfidump no argument: usage', 0, strpos($stderr, "Usage: php mfidump.php <mfi_file>"));
$tmpfile = tempnam(sys_get_temp_dir(), 'iomfi');
file_put_contents($tmpfile, 'XXXX'.substr($basic, 4));
list($status, $stdout, $stderr) = runPHP(array('sample/mfidump.php', $tmpfile), '');
unlink($tmpfile);
check('mfidump not melo: exit status', 1, $status);
check('mfidump not melo: message', "Identifer(XXXX) is not melo\n", $stderr);

/*
 * test data (tests/data/make.php): values from the MFi spec / the generator
 */
$datadir = $root.'/tests/data';
require_once 'IO/MFi.php';
$errors = array();
set_error_handler(function ($errno, $errstr) {
    global $errors;
    $errors[] = $errstr;
    return true;
});
function infoOf($mfi) {
    return array_map(function ($i) { return array($i['Identifer'], $i['Length'], $i['Data']); }, $mfi->datainfos);
}

// mfi1.mld
$data = file_get_contents("$datadir/mfi1.mld");
$mfi = new IO_MFi();
$mfi->parse($data);
check('mfi1: warnings', array(), $errors);
check('mfi1: header', array('Identifier' => 'melo', 'FileLength' => strlen($data) - 8, 'OffsetToTrack' => 3 + 83,
                            'DataTypeMajor' => 1, 'DataTypeMinor' => 1, 'NumberOfTrack' => 2), $mfi->headers);
check('mfi1: data information', array(array('titl', 9, 'Test Song'), array('sorc', 1, 1), array('vers', 4, 0x30333030),
                                      array('date', 8, '20261128'), array('copy', 4, 'yoya'), array('prot', 4, 'none'),
                                      array('exst', 2, 2), array('supt', 3, 'odd')), infoOf($mfi));
check('mfi1: tracks', array(array('trac', 28, 7), array('trac', 10, 3)),
      array_map(function ($t) { return array($t['Identifer'], $t['Length'], count($t['Events'])); }, $mfi->tracks));
$ev = $mfi->tracks[0]['Events'];
check('mfi1: tempo', array('DeltaTime' => 0, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xC3, 'Data' => 0x78), $ev[0]);
check('mfi1: note voice 0', array('DeltaTime' => 0, 'StatusInfo' => 0x1B, 'Data' => 0x30), $ev[1]);
check('mfi1: note voice 1-3', array(array(0x30, 0x5D, 0x18), array(0x18, 0x9F, 0x18), array(0x18, 0xFE, 0x60)),
      array_map(function ($e) { return array($e['DeltaTime'], $e['StatusInfo'], $e['Data']); }, array_slice($ev, 2, 3)));
check('mfi1: extended F0', array('DeltaTime' => 0, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xF0, 'Length' => 3, 'Data' => "\x01\x02\x03"), $ev[5]);
check('mfi1: end of track', array('DeltaTime' => 0x60, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xDF, 'Data' => 0), $ev[6]);
$ev = $mfi->tracks[1]['Events'];
check('mfi1: track 1', array(array(0, 0x00, 0x10), array(0x10, 0x3F, 0x10), array(0x10, 0xFF, 0)),
      array_map(function ($e) { return array($e['DeltaTime'], $e['StatusInfo'], $e['Data']); }, $ev));
check('mfi1: no second data byte without note info', false, isset($ev[0]['Data2']));

// mfi2.mld: note info 1, every note has Data2
$data = file_get_contents("$datadir/mfi2.mld");
$mfi = new IO_MFi();
$mfi->parse($data);
check('mfi2: warnings', array(), $errors);
check('mfi2: header', array('Identifier' => 'melo', 'FileLength' => strlen($data) - 8, 'OffsetToTrack' => 3 + 25,
                            'DataTypeMajor' => 2, 'DataTypeMinor' => 0, 'NumberOfTrack' => 1), $mfi->headers);
check('mfi2: data information', array(array('titl', 4, 'MFi2'), array('note', 2, 1), array('sorc', 1, 0)), infoOf($mfi));
$ev = $mfi->tracks[0]['Events'];
check('mfi2: event count', 6, count($ev));
check('mfi2: notes with Data2', array(array(0, 0x1B, 0x30, 0xFD), array(0x30, 0x5B, 0x30, 0x82)),
      array_map(function ($e) { return array($e['DeltaTime'], $e['StatusInfo'], $e['Data'], $e['Data2']); }, array_slice($ev, 0, 2)));
check('mfi2: extended F1 empty', array('DeltaTime' => 0, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xF1, 'Length' => 0, 'Data' => ''), $ev[2]);
check('mfi2: extended FF', array('DeltaTime' => 0, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xFF, 'Length' => 2, 'Data' => "\xAA\xBB"), $ev[3]);
check('mfi2: extended B0 (no Data2)', array('DeltaTime' => 0, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xB0, 'Data' => 5), $ev[4]);
check('mfi2: end of track', array('DeltaTime' => 0x30, 'StatusInfo' => 0xFF, 'StatusInfo2' => 0xDF, 'Data' => 0), $ev[5]);

// dump and sample/mfidump.php
foreach (array('mfi1.mld', 'mfi2.mld') as $name) {
    list($status, $stdout, $stderr) = runPHP(array('sample/mfidump.php', "$datadir/$name"), '');
    check("mfidump $name: exit status", 0, $status);
    check("mfidump $name: no warnings", '', $stderr);
    check("mfidump $name: header", 0, strpos($stdout, "Header Part:\n  Identifier: melo\n"));
    $out[$name] = $stdout;
}
check('dump mfi1: minor whole', true, strpos($out['mfi1.mld'], "DataTypeMinor: 1 (whole)\n") !== false);
check('dump mfi1: unknown info', true, strpos($out['mfi1.mld'], "  [7] supt (len:3) Data: odd\n") !== false);
check('dump mfi1: notes C D E B', array(true, true, true, true),
      array(strpos($out['mfi1.mld'], "Voice: 0  Note: 27(C)  Length:48\n") !== false,
            strpos($out['mfi1.mld'], "Voice: 1  Note: 29(D)  Length:24\n") !== false,
            strpos($out['mfi1.mld'], "Voice: 2  Note: 31(E)  Length:24\n") !== false,
            strpos($out['mfi1.mld'], "Voice: 3  Note: 62(B)  Length:96\n") !== false));
check('dump mfi1: note A and n/a', true, strpos($out['mfi1.mld'], "Note: 0(A)") !== false && strpos($out['mfi1.mld'], "Note: 63(n/a)") !== false);
check('dump mfi1: decoded notes', 6, substr_count($out['mfi1.mld'], "Voice: "));
check('dump mfi2: major', true, strpos($out['mfi2.mld'], "DataTypeMajor: 2 (music data MFi2)\n") !== false);
check('dump mfi2: velocity and octave shift', true, strpos($out['mfi2.mld'], "Velocity: 63  OctaveShift: 1\n") !== false
                                                 && strpos($out['mfi2.mld'], "Velocity: 32  OctaveShift: 2\n") !== false);
check('dump mfi2: Data2', true, strpos($out['mfi2.mld'], "StatusInfo: 27  Data: 48 253\n") !== false);
$errors = array();
ob_start();
$mfi->dump();
ob_end_clean();
check('dump in process: warnings', array(), $errors);

// broken input: an exception, no hang, no warning
set_time_limit(10);
foreach (array('truncated.mld' => 'FileLength(142) is not real FileLength(40) - 8',
               'truncated_track.mld' => null, 'bad_offset.mld' => null) as $name => $message) {
    $errors = array();
    $mfi = new IO_MFi();
    try {
        $mfi->parse(file_get_contents("$datadir/$name"));
        $e = null;
    } catch (Exception $e) {
    }
    check("$name: exception", true, $e instanceof Exception);
    if ($message !== null) {
        check("$name: message", $message, $e->getMessage());
    }
    check("$name: warnings", array(), $errors);
    list($status, $stdout, $stderr) = runPHP(array('sample/mfidump.php', "$datadir/$name"), '');
    check("mfidump $name: exit status", 1, $status);
}
// every prefix of mfi1.mld with FileLength fixed up: no warning; a prefix
// ending inside a track (its Length unchanged) throws
$data = file_get_contents("$datadir/mfi1.mld");
$track1 = 8 + 2 + 3 + 83 + 8 + 28;   // offset of the second trac chunk
$errors = array();
$notThrown = array();
for ($n = 8; $n < strlen($data); $n++) {
    $d = substr($data, 0, 4).pack('N', $n - 8).substr($data, 8, $n - 8);
    $mfi = new IO_MFi();
    try {
        $mfi->parse($d);
        if (($n > 8 + 2 + 3 + 83 + 8 && $n < $track1) || ($n > $track1 + 8)) {
            $notThrown[] = $n;
        }
    } catch (Exception $e) {
    }
}
check('mfi1 prefixes: warnings', array(), $errors);
check('mfi1 prefixes inside a track: exception', array(), $notThrown);
set_time_limit(0);
restore_error_handler();

/*
 * dump -h: hexdump of the file header, every data information entry,
 * every track header and every event
 */
$hexhead = "             0  1  2  3  4  5  6  7   8  9  a  b  c  d  e  f  0123456789abcdef\n";
list($status, $plain, $stderr) = runPHP(array('sample/mfidump.php', "$datadir/mfi1.mld"), '');
list($status, $withf, $stderr) = runPHP(array('sample/mfidump.php', '-f', "$datadir/mfi1.mld"), '');
check('mfidump -f: same as positional', $plain, $withf);
check('mfidump without -h: no hexdump', false, strpos($plain, $hexhead));
list($status, $stdin, $stderr) = runPHP(array('sample/mfidump.php', '-f', '-'), file_get_contents("$datadir/mfi1.mld"));
check('mfidump -f -: stdin', $plain, $stdin);
list($status, $hex, $stderr) = runPHP(array('sample/mfidump.php', '-f', "$datadir/mfi1.mld", '-h'), '');
check('mfidump -h: exit status', 0, $status);
check('mfidump -h: no warnings', '', $stderr);
check('mfidump -h: hexdump count', 1 + 8 + 2 + 10, substr_count($hex, $hexhead));
check('mfidump -h: header bytes', true, strpos($hex, "  NumberOfTrack: 2\n".$hexhead."0x00000000  6d 65 6c 6f ") !== false);
check('mfidump -h: track header bytes', true, strpos($hex, "    Length: 10\n".$hexhead) !== false);
check('mfidump -h: without hexdump lines equals plain dump', $plain,
      preg_replace('/^(             0  1  2 .*|0x[0-9a-f]{8} .*)\n/m', '', $hex));
list($status, $hex, $stderr) = runPHP(array('sample/mfidump.php', '-h', "$datadir/mfi2.mld"), '');
check('mfidump -h positional', 1 + 3 + 1 + 6, substr_count($hex, $hexhead));
$mfi = new IO_MFi();
$mfi->parse(file_get_contents("$datadir/mfi2.mld"));
ob_start();
$mfi->dump(array('hexdump' => true));
$hex = ob_get_clean();
check('dump(hexdump): event bytes', true, strpos($hex, "      [3]  DeltaTime: 0  StatusInfo: 255  255  Data: \xAA\xBB\n".$hexhead) !== false);
ob_start();
$mfi->dump();
check('dump(): no hexdump', false, strpos(ob_get_clean(), $hexhead));

/*
 * build: round trip, recomputed lengths, skipped bytes kept
 */
foreach (array('mfi1.mld', 'mfi2.mld') as $name) {
    $data = file_get_contents("$datadir/$name");
    $mfi = new IO_MFi();
    $mfi->parse($data);
    check("build $name: round trip", bin2hex($data), bin2hex($mfi->build()));
}
// bytes parse skips: after the last info (< 6), after the last event (< 3), after the last track (< 8)
$di = info('titl', 'test')."\x01\x02";
$body = pack('n', strlen($di) + 3)."\x01\x01\x01".$di.trac("\x00\x1B\x30"."\xAA\xBB")."trailer";
$odd = "melo".pack('N', strlen($body)).$body;
$mfi = new IO_MFi();
$mfi->parse($odd);
check('build skipped bytes: parsed', array(1, 1), array(count($mfi->datainfos), count($mfi->tracks[0]['Events'])));
check('build skipped bytes: round trip', bin2hex($odd), bin2hex($mfi->build()));
// edit then build
$mfi = new IO_MFi();
$mfi->parse(file_get_contents("$datadir/mfi1.mld"));
$mfi->datainfos[0]['Data'] = 'A Longer Title';
$mfi->tracks[0]['Events'][5]['Data'] = "\x01\x02\x03\x04\x05";
$mfi->tracks[1]['Events'][] = array('DeltaTime' => 0, 'StatusInfo' => 0x1B, 'Data' => 0x10);
$built = $mfi->build();
$re = new IO_MFi();
$re->parse($built);
check('build edited: header', array(strlen($built) - 8, 3 + 83 + 5), array($re->headers['FileLength'], $re->headers['OffsetToTrack']));
check('build edited: info', array('titl', 14, 'A Longer Title'), array($re->datainfos[0]['Identifer'], $re->datainfos[0]['Length'], $re->datainfos[0]['Data']));
check('build edited: track lengths', array(28 + 2, 10 + 3), array($re->tracks[0]['Length'], $re->tracks[1]['Length']));
check('build edited: extended length', array(5, "\x01\x02\x03\x04\x05"), array($re->tracks[0]['Events'][5]['Length'], $re->tracks[0]['Events'][5]['Data']));
check('build edited: rebuild', bin2hex($built), bin2hex($re->build()));
// what build cannot write: an exception
$mfi = new IO_MFi();
$mfi->parse(file_get_contents("$datadir/mfi2.mld"));
unset($mfi->tracks[0]['Events'][0]['Data2']);
try { $mfi->build(); $msg = null; } catch (Exception $e) { $msg = $e->getMessage(); }
check('build: Data2 missing', 'track[0] event[0]: Data2 is required (note info is 1)', $msg);
$mfi = new IO_MFi();
$mfi->parse(file_get_contents("$datadir/mfi1.mld"));
$mfi->tracks[0]['Events'][1]['Data'] = 256;
try { $mfi->build(); $msg = null; } catch (Exception $e) { $msg = $e->getMessage(); }
check('build: out of range', 'track[0] event[1] Data: 256 is not an integer in 0..255', $msg);

/*
 * sample/mfirebuild.php
 */
list($status, $stdout, $stderr) = runPHP(array('sample/mfirebuild.php', '-f', "$datadir/mfi1.mld"), '');
check('mfirebuild: exit status', 0, $status);
check('mfirebuild: output', bin2hex(file_get_contents("$datadir/mfi1.mld")), bin2hex($stdout));
list($status, $stdout, $stderr) = runPHP(array('sample/mfirebuild.php', '-f', '-'), $odd);
check('mfirebuild -f -', bin2hex($odd), bin2hex($stdout));
list($status, $stdout, $stderr) = runPHP(array('sample/mfirebuild.php'), '');
check('mfirebuild no -f: exit status', 1, $status);
check('mfirebuild no -f: usage', 0, strpos($stderr, "Usage: php mfirebuild.php -f <mfi_file>"));
list($status, $stdout, $stderr) = runPHP(array('sample/mfirebuild.php', '-f', "$datadir/truncated.mld"), '');
check('mfirebuild broken: exit status', 1, $status);
check('mfirebuild broken: message', "FileLength(142) is not real FileLength(40) - 8\n", $stderr);
check('mfirebuild broken: no output', '', $stdout);

// Reusing the parser must give the same output as parsing the second file alone.
$used = new IO_MFi();
$used->parse(file_get_contents(__DIR__.'/data/mfi1.mld'));
$second = file_get_contents(__DIR__.'/data/mfi2.mld');
$used->parse($second);
$fresh = new IO_MFi();
$fresh->parse($second);
check('parse twice: second file only', $fresh->build(), $used->build());

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
