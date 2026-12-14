<?php
// SimpleXLSX v1.0.18 - Minimal zero-dependency XLSX reader
// Dual-licensed under MIT and CC0. https://github.com/shuchkin/simplexlsx

class SimpleXLSX {
    public static $debug = false;
    protected $workbook;
    protected $sheets = [];
    protected $sheetNames = [];
    protected $sharedstrings = [];
    protected $error = false;

    public function __construct($filename = null, $is_data = null) {
        if ($filename) {
            $this->parse($filename, $is_data);
        }
    }

    public static function parse($filename, $is_data = false) {
        $xlsx = new self();
        return $xlsx->parseFile($filename, $is_data) ? $xlsx : false;
    }

    public static function parseError() {
        return self::$debug;
    }

    public function rows($sheet_id = 0) {
        if (!isset($this->sheets[$sheet_id])) {
            return false;
        }
        return $this->sheets[$sheet_id];
    }

    public function parseFile($filename, $is_data = false) {
        if (!class_exists('ZipArchive')) {
            $this->error = 'ZipArchive class not found (ext-zip required)';
            return false;
        }
        $zip = new ZipArchive();
        $status = $is_data ? $zip->open('data:application/zip;base64,' . base64_encode($filename)) : $zip->open($filename);
        if ($status !== true) {
            $this->error = 'Could not open ZIP file: error ' . $status;
            return false;
        }

        // Read sharedStrings
        if (($index = $zip->locateName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($zip->getFromIndex($index));
            if ($xml && isset($xml->si)) {
                foreach ($xml->si as $val) {
                    if (isset($val->t)) {
                        $this->sharedstrings[] = (string)$val->t;
                    } elseif (isset($val->r)) {
                        $text = '';
                        foreach ($val->r as $r) {
                            $text .= (string)$r->t;
                        }
                        $this->sharedstrings[] = $text;
                    } else {
                        $this->sharedstrings[] = '';
                    }
                }
            }
        }

        // Read sheet names
        if (($index = $zip->locateName('xl/workbook.xml')) !== false) {
            $xml = simplexml_load_string($zip->getFromIndex($index));
            if ($xml && isset($xml->sheets->sheet)) {
                foreach ($xml->sheets->sheet as $s) {
                    $this->sheetNames[] = (string)$s['name'];
                }
            }
        }

        // Read sheet1.xml
        $sheetFiles = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('/xl\/worksheets\/sheet\d+\.xml/i', $name)) {
                $sheetFiles[] = $name;
            }
        }
        sort($sheetFiles);

        if (empty($sheetFiles)) {
            // fallback
            if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
                $sheetFiles[] = 'xl/worksheets/sheet1.xml';
            }
        }

        foreach ($sheetFiles as $sFile) {
            $rows = [];
            $xml = simplexml_load_string($zip->getFromName($sFile));
            if ($xml && isset($xml->sheetData->row)) {
                foreach ($xml->sheetData->row as $r) {
                    $row = [];
                    $curCol = 0;
                    foreach ($r->c as $c) {
                        $rAttr = (string)$c['r'];
                        // calculate column index from cell name (e.g. A1, B1, AA1)
                        if (preg_match('/^([A-Z]+)(\d+)$/', $rAttr, $matches)) {
                            $colStr = $matches[1];
                            $colIdx = 0;
                            for ($l = 0; $l < strlen($colStr); $l++) {
                                $colIdx = $colIdx * 26 + (ord($colStr[$l]) - 64);
                            }
                            $colIdx--; // 0-indexed
                            while ($curCol < $colIdx) {
                                $row[] = '';
                                $curCol++;
                            }
                        }

                        $type = (string)$c['t'];
                        $val = (string)$c->v;

                        if ($type === 's') { // shared string
                            $val = isset($this->sharedstrings[(int)$val]) ? $this->sharedstrings[(int)$val] : '';
                        } elseif ($type === 'inlineStr') {
                            $val = isset($c->is->t) ? (string)$c->is->t : '';
                        }
                        $row[] = $val;
                        $curCol++;
                    }
                    $rows[] = $row;
                }
            }
            $this->sheets[] = $rows;
        }

        $zip->close();
        return true;
    }
}
