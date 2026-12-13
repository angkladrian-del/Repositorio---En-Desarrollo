<?php
/**
 * procesos/xlsx_engine.php - Motor ligero en PHP puro para Exportar y Leer archivos .XLSX
 * StockMaster POS Enterprise — Blindado contra Formula Injection (CWE-1236), ZIP Bombs y XXE (LIBXML_NONET).
 */

class XLSXEngine {

    /**
     * Neutraliza inyección de fórmulas de Excel/Calc (CWE-1236) anteponiendo apóstrofo
     * si una celda de texto comienza con =, +, -, @, tabulación o retorno de carro.
     */
    public static function sanitizarCeldaExcel($valor): string {
        $str = (string)$valor;
        if ($str === '') {
            return '';
        }
        $primer = $str[0];
        if (in_array($primer, ['=', '+', '-', '@', "\t", "\r"], true)) {
            if ($primer === '-' && preg_match('/^-\d+(\.\d+)?$/', $str)) {
                return $str;
            }
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Generar y descargar un archivo .XLSX binario nativo
     */
    public static function exportar($nombreArchivo, $tituloPagina, $columnas, $filas) {
        $nombreArchivo = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$nombreArchivo));
        if ($nombreArchivo === '' || $nombreArchivo === '.xlsx') {
            $nombreArchivo = 'reporte_stockmaster.xlsx';
        }
        if (substr($nombreArchivo, -5) !== '.xlsx') {
            $nombreArchivo .= '.xlsx';
        }

        $sharedStrings = [];
        $stringMap = [];

        $addString = function ($str) use (&$sharedStrings, &$stringMap) {
            $str = self::sanitizarCeldaExcel($str);
            if (!isset($stringMap[$str])) {
                $stringMap[$str] = count($sharedStrings);
                $sharedStrings[] = $str;
            }
            return $stringMap[$str];
        };

        $idxTitulo = $addString($tituloPagina);
        $idxCols   = [];
        foreach ($columnas as $col) {
            $idxCols[] = $addString($col);
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' . "\n";
        $sheetXml .= '  <sheetData>' . "\n";

        $sheetXml .= '    <row r="1" ht="35" customHeight="1">' . "\n";
        $sheetXml .= '      <c r="A1" t="s" s="1"><v>' . $idxTitulo . '</v></c>' . "\n";
        $sheetXml .= '    </row>' . "\n";

        $sheetXml .= '    <row r="3" ht="26" customHeight="1">' . "\n";
        $cLetters = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z'];
        foreach ($columnas as $cIdx => $colName) {
            $cellRef = ($cLetters[$cIdx] ?? 'A') . '3';
            $sheetXml .= '      <c r="' . $cellRef . '" t="s" s="2"><v>' . $idxCols[$cIdx] . '</v></c>' . "\n";
        }
        $sheetXml .= '    </row>' . "\n";

        $rIndex = 4;
        foreach ($filas as $filaData) {
            $sheetXml .= '    <row r="' . $rIndex . '" ht="20" customHeight="1">' . "\n";
            $cIdx = 0;
            foreach ($filaData as $val) {
                $cellRef = ($cLetters[$cIdx] ?? 'A') . $rIndex;
                if (is_numeric($val) && !is_string($val)) {
                    $sheetXml .= '      <c r="' . $cellRef . '" s="3"><v>' . $val . '</v></c>' . "\n";
                } elseif (is_numeric($val) && strpos((string)$val, '.') !== false) {
                    $sheetXml .= '      <c r="' . $cellRef . '" s="3"><v>' . floatval($val) . '</v></c>' . "\n";
                } else {
                    $sIdx = $addString($val);
                    $sheetXml .= '      <c r="' . $cellRef . '" t="s" s="3"><v>' . $sIdx . '</v></c>' . "\n";
                }
                $cIdx++;
            }
            $sheetXml .= '    </row>' . "\n";
            $rIndex++;
        }

        $sheetXml .= '  </sheetData>' . "\n";
        $sheetXml .= '</worksheet>';

        $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sharedStrings) . '" uniqueCount="' . count($sharedStrings) . '">' . "\n";
        foreach ($sharedStrings as $str) {
            $ssXml .= '  <si><t>' . htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</t></si>' . "\n";
        }
        $ssXml .= '</sst>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . "\n" .
            '  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' . "\n" .
            '  <Default Extension="xml" ContentType="application/xml"/>' . "\n" .
            '  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . "\n" .
            '  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' . "\n" .
            '  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . "\n" .
            '  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' . "\n" .
            '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . "\n" .
            '  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' . "\n" .
            '</Relationships>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . "\n" .
            '  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' . "\n" .
            '  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' . "\n" .
            '  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' . "\n" .
            '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' . "\n" .
            '  <sheets><sheet name="Inventario StockMaster" sheetId="1" r:id="rId1"/></sheets>' . "\n" .
            '</workbook>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n" .
            '  <fonts count="3">' . "\n" .
            '    <font><sz val="11"/><name val="Arial"/></font>' . "\n" .
            '    <font><b/><sz val="14"/><color rgb="FF000000"/><name val="Arial"/></font>' . "\n" .
            '    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>' . "\n" .
            '  </fonts>' . "\n" .
            '  <fills count="3">' . "\n" .
            '    <fill><patternFill patternType="none"/></fill>' . "\n" .
            '    <fill><patternFill patternType="gray125"/></fill>' . "\n" .
            '    <fill><patternFill patternType="solid"><fgColor rgb="FF1E3A4B"/><bgColor indexed="64"/></patternFill></fill>' . "\n" .
            '  </fills>' . "\n" .
            '  <borders count="1"><border><left/><right/><top/><bottom/></border></borders>' . "\n" .
            '  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' . "\n" .
            '  <cellXfs count="4">' . "\n" .
            '    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . "\n" .
            '    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"><alignment horizontal="center"/></xf>' . "\n" .
            '    <xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0"><alignment horizontal="center"/></xf>' . "\n" .
            '    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . "\n" .
            '  </cellXfs>' . "\n" .
            '</styleSheet>';

        $sysTmp = sys_get_temp_dir();
        $tempDir = (is_dir($sysTmp) && is_writable($sysTmp)) ? $sysTmp : __DIR__;
        $tempZipFile = @tempnam($tempDir, 'xlsx_');

        if (!$tempZipFile || !is_string($tempZipFile)) {
            $tempZipFile = $tempDir . '/xlsx_' . uniqid() . '_' . random_int(1000, 9999) . '.tmp';
        }

        $zipCreated = false;
        if (class_exists('ZipArchive') && !empty($tempZipFile)) {
            try {
                $zip = new ZipArchive();
                $openRes = @$zip->open($tempZipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
                if ($openRes === true) {
                    $zip->addFromString('[Content_Types].xml', $contentTypes);
                    $zip->addFromString('_rels/.rels', $rels);
                    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
                    $zip->addFromString('xl/workbook.xml', $workbook);
                    $zip->addFromString('xl/styles.xml', $styles);
                    $zip->addFromString('xl/sharedStrings.xml', $ssXml);
                    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
                    $zip->close();
                    $zipCreated = (file_exists($tempZipFile) && filesize($tempZipFile) > 0);
                }
            } catch (\Throwable $e) {
                $zipCreated = false;
            }
        }

        if (!$zipCreated) {
            $zipData = self::crearZipPuro([
                '[Content_Types].xml' => $contentTypes,
                '_rels/.rels' => $rels,
                'xl/_rels/workbook.xml.rels' => $workbookRels,
                'xl/workbook.xml' => $workbook,
                'xl/styles.xml' => $styles,
                'xl/sharedStrings.xml' => $ssXml,
                'xl/worksheets/sheet1.xml' => $sheetXml
            ]);
            @file_put_contents($tempZipFile, $zipData);
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
            header('Content-Length: ' . (file_exists($tempZipFile) ? filesize($tempZipFile) : strlen($zipData ?? '')));
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
        }

        if (file_exists($tempZipFile)) {
            readfile($tempZipFile);
            @unlink($tempZipFile);
        } elseif (isset($zipData)) {
            echo $zipData;
        }
        exit;
    }

    /**
     * Descarga forzada de la plantilla oficial Control_Inventario_Plantilla.xlsx
     */
    public static function descargarPlantillaOficial($nombreDescarga = 'Control_Inventario_Plantilla.xlsx') {
        $candidatos = [
            __DIR__ . '/../plantillas/Control_Inventario_Plantilla.xlsx',
            dirname(__DIR__) . '/plantillas/Control_Inventario_Plantilla.xlsx',
        ];

        $rutaArchivo = null;
        foreach ($candidatos as $cand) {
            if (file_exists($cand)) {
                $rutaArchivo = $cand;
                break;
            }
        }

        if (!$rutaArchivo || !file_exists($rutaArchivo)) {
            http_response_code(404);
            die("Error: No se encontró el archivo de plantilla oficial en el servidor.");
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        $nombreDescarga = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$nombreDescarga));
        if ($nombreDescarga === '' || $nombreDescarga === '.xlsx') {
            $nombreDescarga = 'Control_Inventario_Plantilla.xlsx';
        }
        if (substr($nombreDescarga, -5) !== '.xlsx') {
            $nombreDescarga .= '.xlsx';
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombreDescarga . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($rutaArchivo));

        readfile($rutaArchivo);
        exit;
    }

    /**
     * Extrae archivos XML del contenedor .XLSX con blindaje Anti-ZIP Bomb (25 MB máx., 64 entradas máx.).
     */
    private static function obtenerContenidoZip($filePath) {
        $archivos = [];
        $maxUncompressedBytes = 25 * 1024 * 1024;
        $maxEntries           = 64;
        $totalUncompressed    = 0;

        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                $numFiles = min($zip->numFiles, $maxEntries);
                for ($i = 0; $i < $numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $presupuestoRestante = $maxUncompressedBytes - $totalUncompressed;
                    if ($presupuestoRestante <= 0) {
                        break;
                    }
                    if (is_array($stat) && isset($stat['size']) && intval($stat['size']) > $presupuestoRestante) {
                        continue;
                    }
                    $name = $zip->getNameIndex($i);
                    $content = $zip->getFromIndex($i, $presupuestoRestante + 1);
                    if ($content !== false) {
                        $tamReal = strlen($content);
                        if ($tamReal > $presupuestoRestante) {
                            $zip->close();
                            return [];
                        }
                        $totalUncompressed += $tamReal;
                        $archivos[$name] = $content;
                    }
                }
                $zip->close();
                return $archivos;
            }
        }

        $data = @file_get_contents($filePath, false, null, 0, $maxUncompressedBytes);
        if (!$data) return $archivos;
        $len = strlen($data);

        $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
        if ($eocdPos !== false && $eocdPos + 22 <= $len) {
            $numEntries = min($maxEntries, unpack('v', substr($data, $eocdPos + 10, 2))[1]);
            $cdOffset = unpack('V', substr($data, $eocdPos + 16, 4))[1];

            $pos = $cdOffset;
            for ($i = 0; $i < $numEntries && $pos + 46 <= $len; $i++) {
                if (substr($data, $pos, 4) !== "\x50\x4b\x01\x02") break;

                $method = unpack('v', substr($data, $pos + 10, 2))[1];
                $compSize = unpack('V', substr($data, $pos + 20, 4))[1];
                $uncompSize = unpack('V', substr($data, $pos + 24, 4))[1];
                $nameLen = unpack('v', substr($data, $pos + 28, 2))[1];
                $extraLen = unpack('v', substr($data, $pos + 30, 2))[1];
                $commentLen = unpack('v', substr($data, $pos + 32, 2))[1];
                $localOffset = unpack('V', substr($data, $pos + 42, 4))[1];

                $name = substr($data, $pos + 46, $nameLen);
                $presupuestoRestante = $maxUncompressedBytes - $totalUncompressed;
                if ($presupuestoRestante <= 0) {
                    break;
                }

                if ($uncompSize <= $presupuestoRestante && $localOffset + 30 <= $len && substr($data, $localOffset, 4) === "\x50\x4b\x03\x04") {
                    $locNameLen = unpack('v', substr($data, $localOffset + 26, 2))[1];
                    $locExtraLen = unpack('v', substr($data, $localOffset + 28, 2))[1];
                    $contentStart = $localOffset + 30 + $locNameLen + $locExtraLen;

                    if ($contentStart + $compSize <= $len) {
                        $raw = substr($data, $contentStart, $compSize);
                        $content = false;
                        if ($method === 8) {
                            $content = @gzinflate($raw, $presupuestoRestante);
                        } elseif ($method === 0 && strlen($raw) <= $presupuestoRestante) {
                            $content = $raw;
                        }
                        if ($content !== false && !empty($name)) {
                            $totalUncompressed += strlen($content);
                            if ($totalUncompressed > $maxUncompressedBytes) {
                                break;
                            }
                            $archivos[$name] = $content;
                        }
                    }
                }

                $pos += 46 + $nameLen + $extraLen + $commentLen;
            }

            if (!empty($archivos)) {
                return $archivos;
            }
        }

        $pos = 0;
        $entradasLeidas = 0;
        while ($pos < $len && $entradasLeidas < $maxEntries) {
            $pkPos = strpos($data, "\x50\x4b\x03\x04", $pos);
            if ($pkPos === false || $pkPos + 30 > $len) break;

            $presupuestoRestante = $maxUncompressedBytes - $totalUncompressed;
            if ($presupuestoRestante <= 0) break;

            $method = unpack('v', substr($data, $pkPos + 8, 2))[1];
            $compSize = unpack('V', substr($data, $pkPos + 18, 4))[1];
            $uncompSize = unpack('V', substr($data, $pkPos + 22, 4))[1];
            $nameLen = unpack('v', substr($data, $pkPos + 26, 2))[1];
            $extraLen = unpack('v', substr($data, $pkPos + 28, 2))[1];

            $name = substr($data, $pkPos + 30, $nameLen);
            $contentStart = $pkPos + 30 + $nameLen + $extraLen;

            if ($compSize > 0 && $uncompSize <= $presupuestoRestante && $contentStart + $compSize <= $len) {
                $raw = substr($data, $contentStart, $compSize);
                $content = false;
                if ($method === 8) {
                    $content = @gzinflate($raw, $presupuestoRestante);
                } elseif ($method === 0 && strlen($raw) <= $presupuestoRestante) {
                    $content = $raw;
                }
                if ($content !== false && !empty($name)) {
                    $totalUncompressed += strlen($content);
                    if ($totalUncompressed > $maxUncompressedBytes) {
                        break;
                    }
                    $archivos[$name] = $content;
                    $entradasLeidas++;
                }
            }
            $pos = $pkPos + 4;
        }

        return $archivos;
    }

    private static function parseColIndex($cellRef) {
        preg_match('/^([A-Z]{1,3})(\d+)$/i', $cellRef, $m);
        if (!isset($m[1])) return 0;
        $letters = strtoupper($m[1]);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return min(100, max(0, $idx - 1));
    }

    public static function leerXLSX($filePath) {
        $filas = [];
        $sharedStrings = [];

        $archivos = self::obtenerContenidoZip($filePath);
        if (empty($archivos)) return $filas;

        foreach ($archivos as $name => $content) {
            if (strtolower($name) === 'xl/sharedstrings.xml') {
                $xml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
                if ($xml && isset($xml->si)) {
                    foreach ($xml->si as $val) {
                        if (isset($val->t)) {
                            $sharedStrings[] = (string)$val->t;
                        } else {
                            $tStr = '';
                            foreach ($val->r as $r) {
                                $tStr .= (string)$r->t;
                            }
                            $sharedStrings[] = $tStr;
                        }
                    }
                }
                break;
            }
        }

        foreach ($archivos as $name => $content) {
            if (preg_match('#xl/worksheets/sheet1\.xml$#i', $name)) {
                $sheetXml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
                if ($sheetXml && isset($sheetXml->sheetData->row)) {
                    $rowCount = 0;
                    foreach ($sheetXml->sheetData->row as $row) {
                        if (++$rowCount > 10000) break;
                        $rowCells = [];
                        $maxCol = 0;
                        foreach ($row->c as $cell) {
                            $v = (string)$cell->v;
                            $t = (string)$cell['t'];
                            $rRef = (string)$cell['r'];
                            $cIdx = self::parseColIndex($rRef);
                            if ($cIdx > $maxCol) $maxCol = $cIdx;

                            if ($t === 's' && isset($sharedStrings[intval($v)])) {
                                $v = $sharedStrings[intval($v)];
                            } elseif (($t === 'inlineStr' || $v === '') && isset($cell->is)) {
                                if (isset($cell->is->t)) {
                                    $v = (string)$cell->is->t;
                                } elseif (isset($cell->is->r)) {
                                    $tStr = '';
                                    foreach ($cell->is->r as $rNode) {
                                        $tStr .= (string)$rNode->t;
                                    }
                                    $v = $tStr;
                                }
                            }
                            $rowCells[$cIdx] = $v;
                        }
                        for ($i = 0; $i <= $maxCol; $i++) {
                            if (!isset($rowCells[$i])) $rowCells[$i] = '';
                        }
                        ksort($rowCells);
                        if (!empty($rowCells)) {
                            $filas[] = $rowCells;
                        }
                    }
                }
                break;
            }
        }

        return $filas;
    }

    public static function leerXLSXTodasLasHojas($filePath) {
        $hojasData = [];
        $sharedStrings = [];

        $archivos = self::obtenerContenidoZip($filePath);
        if (empty($archivos)) return $hojasData;

        foreach ($archivos as $name => $content) {
            if (strtolower($name) === 'xl/sharedstrings.xml') {
                $xml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
                if ($xml && isset($xml->si)) {
                    foreach ($xml->si as $val) {
                        if (isset($val->t)) {
                            $sharedStrings[] = (string)$val->t;
                        } else {
                            $tStr = '';
                            foreach ($val->r as $r) {
                                $tStr .= (string)$r->t;
                            }
                            $sharedStrings[] = $tStr;
                        }
                    }
                }
                break;
            }
        }

        $sheetNames = [];
        foreach ($archivos as $name => $content) {
            if (strtolower($name) === 'xl/workbook.xml') {
                $wbXml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
                if ($wbXml && isset($wbXml->sheets->sheet)) {
                    $sCount = 1;
                    foreach ($wbXml->sheets->sheet as $s) {
                        $sheetNames[$sCount] = strtolower((string)$s['name']);
                        $sCount++;
                    }
                }
                break;
            }
        }

        foreach ($archivos as $name => $content) {
            if (preg_match('#xl/worksheets/sheet(\d+)\.xml$#i', $name, $m)) {
                $numSheet = intval($m[1]);
                $sheetName = $sheetNames[$numSheet] ?? ('sheet' . $numSheet);

                $sheetXml = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
                if ($sheetXml && isset($sheetXml->sheetData->row)) {
                    $filasHoja = [];
                    $rowCount = 0;
                    foreach ($sheetXml->sheetData->row as $row) {
                        if (++$rowCount > 10000) break;
                        $rowCells = [];
                        $maxCol = 0;
                        foreach ($row->c as $cell) {
                            $v = (string)$cell->v;
                            $t = (string)$cell['t'];
                            $rRef = (string)$cell['r'];
                            $cIdx = self::parseColIndex($rRef);
                            if ($cIdx > $maxCol) $maxCol = $cIdx;

                            if ($t === 's' && isset($sharedStrings[intval($v)])) {
                                $v = $sharedStrings[intval($v)];
                            } elseif (($t === 'inlineStr' || $v === '') && isset($cell->is)) {
                                if (isset($cell->is->t)) {
                                    $v = (string)$cell->is->t;
                                } elseif (isset($cell->is->r)) {
                                    $tStr = '';
                                    foreach ($cell->is->r as $rNode) {
                                        $tStr .= (string)$rNode->t;
                                    }
                                    $v = $tStr;
                                }
                            }
                            $rowCells[$cIdx] = $v;
                        }
                        for ($i = 0; $i <= $maxCol; $i++) {
                            if (!isset($rowCells[$i])) $rowCells[$i] = '';
                        }
                        ksort($rowCells);
                        $tieneContenido = false;
                        foreach ($rowCells as $celdaVal) {
                            if (trim((string)$celdaVal) !== '') {
                                $tieneContenido = true;
                                break;
                            }
                        }
                        if ($tieneContenido) {
                            $filasHoja[] = $rowCells;
                        }
                    }
                    if (!empty($filasHoja)) {
                        $hojasData[$sheetName] = $filasHoja;
                    }
                }
            }
        }

        return $hojasData;
    }

    private static function crearZipPuro($files) {
        $data = '';
        $ctrlDir = '';
        $offset = 0;

        foreach ($files as $name => $content) {
            $uncompressedLen = strlen($content);
            $crc32 = crc32($content);
            $compressedContent = gzdeflate($content);
            $compressedLen = strlen($compressedContent);

            $header = "\x50\x4b\x03\x04\x14\x00\x00\x00\x08\x00";
            $header .= pack('v', 0);
            $header .= pack('v', 0);
            $header .= pack('V', $crc32);
            $header .= pack('V', $compressedLen);
            $header .= pack('V', $uncompressedLen);
            $header .= pack('v', strlen($name));
            $header .= pack('v', 0);
            $header .= $name;

            $data .= $header . $compressedContent;

            $cd = "\x50\x4b\x01\x02\x00\x00\x14\x00\x00\x00\x08\x00";
            $cd .= pack('v', 0);
            $cd .= pack('v', 0);
            $cd .= pack('V', $crc32);
            $cd .= pack('V', $compressedLen);
            $cd .= pack('V', $uncompressedLen);
            $cd .= pack('v', strlen($name));
            $cd .= pack('v', 0);
            $cd .= pack('v', 0);
            $cd .= pack('v', 0);
            $cd .= pack('v', 0);
            $cd .= pack('V', 0);
            $cd .= pack('V', $offset);
            $cd .= $name;

            $ctrlDir .= $cd;
            $offset = strlen($data);
        }

        $eocd = "\x50\x4b\x05\x06\x00\x00\x00\x00";
        $eocd .= pack('v', count($files));
        $eocd .= pack('v', count($files));
        $eocd .= pack('V', strlen($ctrlDir));
        $eocd .= pack('V', strlen($data));
        $eocd .= "\x00\x00";

        return $data . $ctrlDir . $eocd;
    }
}
