<?php
/*
 * generate the synthetic test data in this directory (MFi .mld, built from the spec)
 * usage: php tests/data/make.php
 *   every run writes the same bytes.
 */

$dir = dirname(__FILE__);

function info($id, $data) {
    return $id.pack('n', strlen($data)).$data;
}

function trac($body) {
    return "trac".pack('N', strlen($body)).$body;
}

// header: FileLength (after itself), OffsetToTrack (type, track count and infos)
function mfi($infos, $tracks, $major, $minor) {
    $di = implode('', $infos);
    $body = pack('n', strlen($di) + 3).chr($major).chr($minor).chr(count($tracks)).$di.implode('', $tracks);
    return "melo".pack('N', strlen($body)).$body;
}

$files = array();

/*
 * mfi1.mld: MFi (major 1, minor 1 whole), every data information chunk
 * with its fixed size, an unknown one (odd size), two tracks with notes
 * on voice 0-3, extended status (tempo, F0 with odd length data, End of Track).
 */
$infos = array(info('titl', 'Test Song'),
               info('sorc', "\x01"),
               info('vers', '0300'),
               info('date', '20261128'),
               info('copy', 'yoya'),
               info('prot', 'none'),
               info('exst', "\x00\x02"),
               info('supt', 'odd'));
$track0 = "\x00\xFF\xC3\x78"           // tempo (extended status 0xC3), 120
        . "\x00\x1B\x30"               // voice 0, note 0x1B (C), length 0x30
        . "\x30\x5D\x18"               // voice 1, note 0x1D (D)
        . "\x18\x9F\x18"               // voice 2, note 0x1F (E)
        . "\x18\xFE\x60"               // voice 3, note 0x3E (B)
        . "\x00\xFF\xF0\x00\x03\x01\x02\x03" // extended F0, 3 byte data
        . "\x60\xFF\xDF\x00";          // End of Track
$track1 = "\x00\x00\x10"               // voice 0, note 0x00 (A)
        . "\x10\x3F\x10"               // voice 0, 0x3F (n/a)
        . "\x10\xFF\xDF\x00";          // End of Track
$files['mfi1.mld'] = mfi($infos, array(trac($track0), trac($track1)), 1, 1);

/*
 * mfi2.mld: MFi2 (major 2, minor 0), note length info 1: every note
 * event has the second data byte (velocity << 2 | octave shift);
 * extended F1 with empty data, FF with data, an unknown extended status.
 */
$infos = array(info('titl', 'MFi2'),
               info('note', "\x00\x01"),
               info('sorc', "\x00"));
$track0 = "\x00\x1B\x30\xFD"           // voice 0, C, length 0x30, velocity 63, octave shift 1
        . "\x30\x5B\x30\x82"           // voice 1, C, velocity 32, octave shift 2
        . "\x00\xFF\xF1\x00\x00"       // extended F1, empty data
        . "\x00\xFF\xFF\x00\x02\xAA\xBB" // extended FF, 2 byte data
        . "\x00\xFF\xB0\x05"           // extended status B0, 1 byte data
        . "\x30\xFF\xDF\x00";          // End of Track
$files['mfi2.mld'] = mfi($infos, array(trac($track0)), 2, 0);

/*
 * broken inputs
 */
$m1 = $files['mfi1.mld'];
// cut: FileLength no longer matches
$files['truncated.mld'] = substr($m1, 0, 40);
// FileLength matches, the last track is cut (its Length is larger than the rest)
$cut = substr($m1, 0, strlen($m1) - 4);
$files['truncated_track.mld'] = substr($cut, 0, 4).pack('N', strlen($cut) - 8).substr($cut, 8);
// OffsetToTrack past the end of the file
$files['bad_offset.mld'] = substr($m1, 0, 8).pack('n', 0xFFFF).substr($m1, 10);

foreach ($files as $name => $data) {
    file_put_contents("$dir/$name", $data);
}
