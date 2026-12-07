<?php
// Konfiguration der Dateinamen (im selben Ordner wie dieses Skript)
$fileContent   = __DIR__ . '/pin_content.csv';
$fileBilder    = __DIR__ . '/bilder.csv';
$fileTemplates = __DIR__ . '/templates.csv';
$fileBoards    = __DIR__ . '/boards.csv';
$fileOutput    = __DIR__ . '/pin_generator_import_' . date('Y-m-d_His') . '.csv';

// Hilfsfunktion: CSV-Trennzeichen (Komma oder Semikolon) automatisch erkennen & einlesen
function readCsvAssoc($filepath) {
    if (!file_exists($filepath)) {
        die("FEHLER: Datei nicht gefunden: $filepath\n");
    }
    $content = file_get_contents($filepath);
    // UTF-8 BOM entfernen falls vorhanden
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $lines = preg_split('/\r\n|\r|\n/', $content);
    $firstLine = $lines[0] ?? '';
    $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

    $handle = fopen('php://memory', 'r+');
    fwrite($handle, $content);
    rewind($handle);

    $headers = fgetcsv($handle, 0, $delimiter);
    $rows = [];
    while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (count($data) === 1 && trim($data[0]) === '') continue;
        $row = [];
        foreach ($headers as $i => $h) {
            $row[trim($h)] = $data[$i] ?? '';
        }
        $rows[] = $row;
    }
    fclose($handle);
    return ['headers' => $headers, 'rows' => $rows, 'delimiter' => $delimiter];
}

// Hilfsfunktion: Alte Notion-Links "(https://notion.com...)" entfernen
function cleanNotionLinks($text) {
    return trim(preg_replace('/\s*\(https:\/\/app\.notion\.com\/[^)]+\)/', '', $text));
}

// 1. Nachschlage-Tabellen laden
$bilderData = readCsvAssoc($fileBilder)['rows'];
$bilderMap = [];
foreach ($bilderData as $b) {
    $num = trim($b['Nummer']);
    $bilderMap[$num] = [
        'url' => trim($b['URL']),
        'nr3' => str_pad($num, 3, '0', STR_PAD_LEFT)
    ];
}

$templatesData = readCsvAssoc($fileTemplates)['rows'];
$templatesMap = []; // Gruppiert nach "01", "02", "06" etc.
foreach ($templatesData as $t) {
    $name = trim($t['Name']); // z.B. "t01" oder "t999"
    $key = ltrim($name, 'tT'); // "01" oder "999"
    $templatesMap[$key][] = [
        'name'       => $name,
        'farbId'     => trim($t['FarbID']),
        'templateId' => trim($t['TemplateID'])
    ];
}

$boardsData = readCsvAssoc($fileBoards)['rows'];
$boardsMap = [];
foreach ($boardsData as $bo) {
    $boardsMap[trim($bo['Name'])] = trim($bo['Board-ID']);
}

// 2. Haupttabelle laden
$contentCsv = readCsvAssoc($fileContent);
$headers    = $contentCsv['headers'];
$rows       = &$contentCsv['rows'];
$delimiter  = $contentCsv['delimiter'];

if (!in_array('Export', $headers)) {
    die("HINWEIS: Bitte lege in pin_content.csv eine Spalte namens 'Export' an und schreibe 'x' (oder 'test') in die gewünschten Zeilen.\n");
}

$exportRows = [];
$totalGenerated = 0;

foreach ($rows as &$row) {
    $exportFlag = strtolower(trim($row['Export'] ?? ''));
    if ($exportFlag !== 'x' && $exportFlag !== 'test') {
        continue;
    }
    $isTest = ($exportFlag === 'test');

    // Bild ermitteln
    $bildRaw = cleanNotionLinks($row['Bild1'] ?? '');
    if (!isset($bilderMap[$bildRaw])) {
        echo "WARNUNG: Bild '$bildRaw' nicht in bilder.csv gefunden (Zeile: {$row['Overlay']}). Übersprungen.\n";
        continue;
    }
    $imageUrl = $bilderMap[$bildRaw]['url'];
    $imgNr3   = $bilderMap[$bildRaw]['nr3'];

    // Boards ermitteln (kommagetrennt nach Bereinigung)
    $boardsRaw = cleanNotionLinks($row['Board'] ?? '');
    $boardNames = array_filter(array_map('trim', explode(',', $boardsRaw)));
    $validBoardIds = [];
    foreach ($boardNames as $bName) {
        if (isset($boardsMap[$bName])) {
            $validBoardIds[] = $boardsMap[$bName];
        } else {
            echo "WARNUNG: Board '$bName' nicht in boards.csv gefunden.\n";
        }
    }
    if (empty($validBoardIds)) {
        echo "WARNUNG: Kein gültiges Board für '{$row['Overlay']}'. Übersprungen.\n";
        continue;
    }

    // Bereits erledigte IDs einlesen
    $fertigList = array_filter(array_map('trim', explode(',', $row['fertig'] ?? '')));
    $fertigSet  = array_flip($fertigList);

    // Template-Nummern durchgehen (z.B. "01, 02, 03")
    $tplNrs = array_filter(array_map('trim', explode(',', $row['Template-Nr'] ?? '')));
    $boardIndex = 0;
    $newFertigIds = [];

    foreach ($tplNrs as $tplNr) {
        if (!isset($templatesMap[$tplNr])) {
            echo "WARNUNG: Template-Nr '$tplNr' nicht in templates.csv gefunden.\n";
            continue;
        }
        foreach ($templatesMap[$tplNr] as $tpl) {
            // ID-Schema: t01_c01_img001
            $comboId = "{$tpl['name']}_{$tpl['farbId']}_img{$imgNr3}";
            if (isset($fertigSet[$comboId])) {
                continue; // Schon erledigt -> überspringen
            }

            // Board gleichmäßig rotieren
            $selectedBoard = $validBoardIds[$boardIndex % count($validBoardIds)];
            $boardIndex++;

            // URL + UTM bauen
            $baseUrl = trim($row['URL'] ?? '');
            $utm     = trim($row['UTM-Campaign'] ?? '');
            $sep     = (strpos($baseUrl, '?') !== false) ? '&' : '?';
            $fullUrl = ($utm !== '') ? "{$baseUrl}{$sep}utm_source=pinterest&utm_medium=organic&utm_campaign=" . urlencode($utm) : $baseUrl;

            // CSV-Zeile im Pin-Generator-Format bauen
            $exportRows[] = [
                'title'          => $row['Pin-Titel'] ?? '',
                'designTitle'    => $row['Overlay'] ?? '',
                'description'    => $row['Pin-Beschreibung'] ?? '',
                'url'            => $fullUrl,
                'URLText'        => '',
                'altText'        => '',
                'templateId'     => $tpl['templateId'],
                'selectedBoards' => $selectedBoard,
                'scheduledDate'  => '',
                'image1'         => $imageUrl,
                'image2'         => '',
                'image3'         => '',
                'image4'         => '',
                'image5'         => '',
                'custom1'        => $row['Overlay-Untertitel'] ?? '',
                'custom2'        => $row['Badge'] ?? '',
                'custom3'        => ''
            ];

            $newFertigIds[] = $comboId;
            $fertigSet[$comboId] = true;
            $totalGenerated++;
        }
    }

    // Nacharbeit in pin_content.csv (nur wenn kein Testlauf)
    if (!$isTest && !empty($newFertigIds)) {
        $allFertig = array_merge($fertigList, $newFertigIds);
        $row['fertig'] = implode(', ', $allFertig);
        $row['Export'] = ''; // Markierung 'x' zurücksetzen
    }
}

if (empty($exportRows)) {
    echo "Keine neuen Pins zum Exportieren gefunden (alle Kombinationen bereits fertig oder kein 'x' in Spalte 'Export').\n";
    exit;
}

// 3. Pin-Generator-Import-CSV schreiben (immer mit Komma & UTF-8)
$outHandle = fopen($fileOutput, 'w');
fwrite($outHandle, "\xEF\xBB\xBF"); // UTF-8 BOM für saubere Umlaute
fputcsv($outHandle, array_keys($exportRows[0]), ',');
foreach ($exportRows as $eRow) {
    fputcsv($outHandle, $eRow, ',');
}
fclose($outHandle);

// 4. Aktualisierte pin_content.csv zurückspeichern
$contentHandle = fopen($fileContent, 'w');
fwrite($contentHandle, "\xEF\xBB\xBF");
fputcsv($contentHandle, $headers, $delimiter);
foreach ($rows as $r) {
    $orderedRow = [];
    foreach ($headers as $h) {
        $orderedRow[] = $r[$h] ?? '';
    }
    fputcsv($contentHandle, $orderedRow, $delimiter);
}
fclose($contentHandle);

echo "ERFOLG: $totalGenerated neue Pin-Zeilen erstellt in:\n$fileOutput\n";
?>
