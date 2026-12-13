<?php
  /*
   http://www.omnibase.net/smf/
   http://sfkonu.vni.jp/sbcsoft/mgame/mldtest.html
   */

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Bit.php';
}

class IO_MFi {
    var $headers = array();
    var $datainfos = array();
    var $tracks = array(); // or into datainfo ? what?
    // layout of the input, for dump -h and build (not part of the parse result arrays)
    var $_bitio = null;          // IO_Bit of the whole input
    var $_headerSize = 13;
    var $_datainfoRanges = array(); // [idx] => array(offset, length)
    var $_datainfoRest = '';     // bytes after the last data information entry (skipped by parse)
    var $_trackRanges = array(); // [idx] => array(offset, length) of the track header (8 bytes)
    var $_eventRanges = array(); // [track idx][event idx] => array(offset, length)
    var $_trackRest = array();   // [track idx] => bytes after the last event (skipped by parse)
    var $_trailing = '';         // bytes after the last track (skipped by parse)
    var $noteTable = Array(
        'A', 'A+', 'B', 'C', 'C+', 'D', 'D+', 'E', 'F', 'F+', 'G', 'G+',
        'A', 'A+', 'B', 'C', 'C+', 'D', 'D+', 'E', 'F', 'F+', 'G', 'G+',
        'A', 'A+', 'B', 'C', 'C+', 'D', 'D+', 'E', 'F', 'F+', 'G', 'G+',
        'A', 'A+', 'B', 'C', 'C+', 'D', 'D+', 'E', 'F', 'F+', 'G', 'G+',
        'A', 'A+', 'B', 'C', 'C+', 'D', 'D+', 'E', 'F', 'F+', 'G', 'G+',
        'A', 'A+', 'B', 'n/a'
        );
    
    function parse($mfidata) {
        $this->headers = array();
        $this->datainfos = array();
        $this->tracks = array();
        $this->_datainfoRanges = array();
        $this->_trackRanges = array();
        $this->_eventRanges = array();
        $this->_trackRest = array();
        $reader = new IO_Bit();
        $reader->input($mfidata);
        $this->_bitio = $reader;
        // Header Part
        $identifier = $reader->getData(4);
        if ($identifier != 'melo') {
            throw new Exception("Identifer($identifier) is not melo");
        }
        $this->headers['Identifier'] = $identifier;
        $fileLength = $reader->getUI32BE();
        $realFileLength = strlen($mfidata);
        if ($fileLength != $realFileLength - 8) {
            throw new Exception("FileLength($fileLength) is not real FileLength($realFileLength) - 8");
        }
        $this->headers['FileLength'] = $fileLength;
        $offsetToTrack = $reader->getUI16BE();
        if ($offsetToTrack < 3) {
            throw new Exception("OffsetToTrack($offsetToTrack) is less than 3");
        }
        $this->headers['OffsetToTrack'] = $offsetToTrack;
        $this->headers['DataTypeMajor'] = $reader->getUI8();
        $this->headers['DataTypeMinor'] = $reader->getUI8();
        $this->headers['NumberOfTrack'] = $reader->getUI8();
        // Data Information Part
        $reader_di = new IO_Bit();
        $diOffset = 13;
        $diBody = $reader->getData($offsetToTrack - 3);
        $reader_di->input($diBody);
        $note_message_length_info = 0;
        while ($reader_di->hasNextData(6)) {
            list($infoOffset) = $reader_di->getOffset();
            $info = array();
            $identifer = $reader_di->getData(4);
            $length = $reader_di->getUI16BE();
            $info['Identifer'] = $identifer;
            $info['Length'] = $length;
            switch($identifer) {
            case 'titl':
            case 'copy':
            case 'prot':
            case 'date':
                $data = $reader_di->getData($length);
                break;
            case 'sorc':
                $data = $reader_di->getUI8($length);
                break;
            case 'note':
            case 'exst':
                $data = $reader_di->getUI16BE($length);
                if ($identifer == 'note') {
                    $note_message_length_info = $data;
                }
                break;
            case 'vers':
                $data = $reader_di->getUI32BE($length);
                break;
            default: // unknown identifier
                $data = $reader_di->getData($length);
                break;
            }
            $info['Data'] = $data;
            $this->datainfos []= $info;
            list($infoEnd) = $reader_di->getOffset();
            $this->_datainfoRanges[count($this->datainfos) - 1] = array($diOffset + $infoOffset, $infoEnd - $infoOffset);
        }
        list($infoEnd) = $reader_di->getOffset();
        $this->_datainfoRest = (string) substr($diBody, $infoEnd);
        // Track Part
        while ($reader->hasNextData(8)) {
            $trackIdx = count($this->tracks);
            list($trackOffset) = $reader->getOffset();
            $this->_trackRanges[$trackIdx] = array($trackOffset, 8);
            $this->_eventRanges[$trackIdx] = array();
            $track = array();
            $track['Identifer'] = $reader->getData(4);
            $length = $reader->getUI32BE();
            $track['Length'] = $length;
            $reader_ev = new IO_Bit();
            $trackBody = $reader->getData($length);
            $reader_ev->input($trackBody);
            $track['Events'] = array();
            while ($reader_ev->hasNextData(3)) {
                list($eventOffset) = $reader_ev->getOffset();
                $event = array();
                $event['DeltaTime'] = $reader_ev->getUI8();
                $statusInfo = $reader_ev->getUI8();
                $event['StatusInfo'] = $statusInfo;
                switch ($statusInfo) {
                  default:
                    $event['Data'] = $reader_ev->getUI8();
                    if ( $note_message_length_info == 1) { // MFi2
                        $event['Data2'] = $reader_ev->getUI8();
                    }
                    break;
                  case 0xFF:
                    $statusInfo2 = $reader_ev->getUI8();
                    $event['StatusInfo2'] = $statusInfo2;
                    switch($statusInfo2) {
                      default:
                        $event['Data'] = $reader_ev->getUI8();
                        break;
                      case 0xF0:
                      case 0xF1:
                      case 0xFF:
                        $length = $reader_ev->getUI16BE();
                        $event['Length'] = $length;
                        $event['Data'] = $reader_ev->getData($length);
                        break;
                    }
                }
                $track['Events'][] = $event;
                list($eventEnd) = $reader_ev->getOffset();
                $this->_eventRanges[$trackIdx][] = array($trackOffset + 8 + $eventOffset, $eventEnd - $eventOffset);
            }
            list($eventEnd) = $reader_ev->getOffset();
            $this->_trackRest[$trackIdx] = (string) substr($trackBody, $eventEnd);
            $this->tracks []= $track;
        }
        list($trackEnd) = $reader->getOffset();
        $this->_trailing = (string) substr($mfidata, $trackEnd);
    }
    function dump($opts = array()) {
        $hexdump = ! empty($opts['hexdump']);
        echo "Header Part:\n";
        foreach ($this->headers as $key => $value) {
            echo "  $key: $value";
            switch ($key) {
              case 'DataTypeMajor':
                switch ($value) {
                  case 1:
                    echo " (melo data)";
                    break;
                  case 2:
                    echo " (music data MFi2)";
                    break;
                }
                break;
              case 'DataTypeMinor':
                switch ($value) {
                  case 0:
                    echo " (music data)";
                    break;
                  case 1:
                    echo " (whole)";
                    break;
                  case 2:
                    echo " (partial)";
                    break;
                }
                break;
            }
            echo "\n";
        }
        if ($hexdump) {
            $this->hexdumpRange(array(0, $this->_headerSize));
        }
        echo "Data Information Part:\n";
        foreach ($this->datainfos as $idx => $datainfo) {
            echo "  [$idx] ".$datainfo['Identifer']." (len:".$datainfo['Length'].") Data: ".$datainfo['Data']."\n";
            if ($hexdump && isset($this->_datainfoRanges[$idx])) {
                $this->hexdumpRange($this->_datainfoRanges[$idx]);
            }
        }
        echo "Track Part\n";
        foreach ($this->tracks as $track_idx => $track) {
            echo "  [$track_idx]\n";
            foreach ($track as $key => $value) {
                if ($key !== 'Events') {
                    echo "    $key: $value\n";
                } else {
                    if ($hexdump && isset($this->_trackRanges[$track_idx])) {
                        $this->hexdumpRange($this->_trackRanges[$track_idx]);
                    }
                    echo "    Event:\n";
                    foreach ($track[$key] as $event_idx => $event) {
                        echo "      [$event_idx]";
                        echo "  DeltaTime: ".$event['DeltaTime'];
                        echo "  StatusInfo: ".$event['StatusInfo'];
                        if (isset($event['StatusInfo2'])) {
                            echo "  ".$event['StatusInfo2'];
                        }
                        echo "  Data: ".$event['Data'];
                        if (isset($event['Data2'])) {
                            echo " ".$event['Data2'];
                        }
                        echo "\n";
                        if ($event['StatusInfo'] != 0xFF) {
                            // Basical Status
                            $status = $event['StatusInfo'];
                            $voice = $status >> 6;
                            $note = $status & 0x3f;
                            $noteStr = $this->noteTable[$note];
                            $noteLength = $event['Data'];
                            echo "             Voice: $voice  Note: $note($noteStr)  Length:$noteLength\n";
                            if (isset($event['Data2'])) {
                                $data2 = $event['Data2'];
                                $velocity = $data2 >> 2;
                                $octaveShift = $data2 & 0x3;
                                echo "             Velocity: $velocity  OctaveShift: $octaveShift\n";
                            }
                        } else {
                            // Extended Status
                        }
                        if ($hexdump && isset($this->_eventRanges[$track_idx][$event_idx])) {
                            $this->hexdumpRange($this->_eventRanges[$track_idx][$event_idx]);
                        }
                    }
                }
            }
        }
    }
    function hexdumpRange($range) {
        $this->_bitio->hexdump($range[0], $range[1]);
    }
    /*
     * build: write the parsed arrays back to a binary string.
     *   FileLength, OffsetToTrack, the Length of variable size data
     *   information entries, track Length and extended event Length are
     *   recomputed. Bytes the parser skipped (after the last data
     *   information entry, after the last event of a track, after the
     *   last track) are written back as they were read.
     */
    function build($opts = array()) {
        $di = new IO_Bit();
        $noteInfo = 0;
        foreach ($this->datainfos as $idx => $info) {
            $id = $info['Identifer'];
            $data = $info['Data'];
            $this->checkId($id, "datainfo[$idx]");
            $di->putData($id);
            switch ($id) {
              case 'sorc':
                // fixed size: parse reads 1 byte whatever the Length says
                $di->putUI16BE($this->checkInt($info['Length'], 0xFFFF, "datainfo[$idx] Length"));
                $di->putUI8($this->checkInt($data, 0xFF, "datainfo[$idx] sorc"));
                break;
              case 'note':
              case 'exst':
                $di->putUI16BE($this->checkInt($info['Length'], 0xFFFF, "datainfo[$idx] Length"));
                $di->putUI16BE($this->checkInt($data, 0xFFFF, "datainfo[$idx] $id"));
                if ($id == 'note') {
                    $noteInfo = $data;
                }
                break;
              case 'vers':
                $di->putUI16BE($this->checkInt($info['Length'], 0xFFFF, "datainfo[$idx] Length"));
                $di->putUI32BE($this->checkInt($data, 0xFFFFFFFF, "datainfo[$idx] vers"));
                break;
              default:
                $data = (string) $data;
                $di->putUI16BE($this->checkInt(strlen($data), 0xFFFF, "datainfo[$idx] $id length"));
                $di->putData($data);
                break;
            }
        }
        $di->putData($this->_datainfoRest);
        $diData = $di->output();

        $tr = new IO_Bit();
        foreach ($this->tracks as $tidx => $track) {
            $ev = new IO_Bit();
            foreach ($track['Events'] as $eidx => $event) {
                $where = "track[$tidx] event[$eidx]";
                $ev->putUI8($this->checkInt($event['DeltaTime'], 0xFF, "$where DeltaTime"));
                $status = $this->checkInt($event['StatusInfo'], 0xFF, "$where StatusInfo");
                $ev->putUI8($status);
                if ($status != 0xFF) {
                    $ev->putUI8($this->checkInt($event['Data'], 0xFF, "$where Data"));
                    if ($noteInfo == 1) {
                        if (! isset($event['Data2'])) {
                            throw new Exception("$where: Data2 is required (note info is 1)");
                        }
                        $ev->putUI8($this->checkInt($event['Data2'], 0xFF, "$where Data2"));
                    } else if (isset($event['Data2'])) {
                        throw new Exception("$where: Data2 is not allowed (note info is not 1)");
                    }
                    continue;
                }
                $status2 = $this->checkInt($event['StatusInfo2'], 0xFF, "$where StatusInfo2");
                $ev->putUI8($status2);
                switch ($status2) {
                  case 0xF0:
                  case 0xF1:
                  case 0xFF:
                    $data = (string) $event['Data'];
                    $ev->putUI16BE($this->checkInt(strlen($data), 0xFFFF, "$where Data length"));
                    $ev->putData($data);
                    break;
                  default:
                    $ev->putUI8($this->checkInt($event['Data'], 0xFF, "$where Data"));
                    break;
                }
            }
            if (isset($this->_trackRest[$tidx])) {
                $ev->putData($this->_trackRest[$tidx]);
            }
            $evData = $ev->output();
            $this->checkId($track['Identifer'], "track[$tidx]");
            $tr->putData($track['Identifer']);
            $tr->putUI32BE(strlen($evData));
            $tr->putData($evData);
        }
        $tr->putData($this->_trailing);
        $trData = $tr->output();

        $h = $this->headers;
        $body = new IO_Bit();
        $body->putUI16BE($this->checkInt(3 + strlen($diData), 0xFFFF, "OffsetToTrack"));
        $body->putUI8($this->checkInt($h['DataTypeMajor'], 0xFF, "DataTypeMajor"));
        $body->putUI8($this->checkInt($h['DataTypeMinor'], 0xFF, "DataTypeMinor"));
        $body->putUI8($this->checkInt($h['NumberOfTrack'], 0xFF, "NumberOfTrack"));
        $body->putData($diData);
        $body->putData($trData);
        $bodyData = $body->output();

        $this->checkId($h['Identifier'], "header");
        $writer = new IO_Bit();
        $writer->putData($h['Identifier']);
        $writer->putUI32BE(strlen($bodyData));
        $writer->putData($bodyData);
        return $writer->output();
    }
    function checkId($id, $where) {
        if (! is_string($id) || strlen($id) != 4) {
            throw new Exception("$where: identifier must be 4 bytes");
        }
    }
    function checkInt($value, $max, $where) {
        if (! is_int($value) || $value < 0 || $value > $max) {
            throw new Exception("$where: ".var_export($value, true)." is not an integer in 0..$max");
        }
        return $value;
    }
}
