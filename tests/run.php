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

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
