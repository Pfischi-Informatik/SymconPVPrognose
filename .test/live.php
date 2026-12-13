<?php

/**
 * php .test/live.php        Logik offline
 * SYMCON_API=http://<host>:3777/api/ INSTANCE=<id> ARCHIVE=<archiv-id> php .test/live.php live
 *                           echte DWD-Prognose fuer die eigene Anlage; Archiv auf Symcon nur lesend
 */

ini_set('zend.assertions', '1');
ini_set('assert.exception', '1');
date_default_timezone_set('Europe/Zurich');

// --- minimale IPS-Umgebung -------------------------------------------------
class IPSModule {}
$vars = [];
$nextId = 1;
function IPS_GetVariableIDByName($n, $p) { global $vars; foreach ($vars as $id => $v) if ($v['name'] === $n) return $id; return false; }
function IPS_CreateVariable($t) { global $vars, $nextId; $vars[$nextId] = ['name' => '', 'value' => '']; return $nextId++; }
function IPS_SetParent($id, $p) {}
function IPS_SetName($id, $n) { global $vars; $vars[$id]['name'] = $n; }
function IPS_SetInfo($id, $i) {}
function IPS_SetVariableCustomProfile($id, $p) {}
function IPS_GetVariable($id) { return ['VariableChanged' => 0]; }
function GetValue($id) { global $vars; return $vars[$id]['value']; }
function SetValue($id, $v) { global $vars; $vars[$id]['value'] = $v; }
function IPS_VariableProfileExists($n) { return true; }
function IPS_GetInstanceListByModuleID($g) { return [(int) (getenv('ARCHIVE') ?: 1)]; }
function rpc($m, ...$p) {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json',
        'content' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $m, 'params' => $p]), 'timeout' => 10]]);
    return json_decode(file_get_contents(getenv('SYMCON_API'), false, $ctx), true)['result'];
}
$archive = null; // null = live, sonst [[ts, value], ...]
function AC_GetLoggedValues($a, $id, $s, $e, $l) {
    global $archive;
    if ($archive === null) return rpc('AC_GetLoggedValues', $a, $id, $s, $e, $l);
    $r = array_values(array_filter($archive, fn($x) => $x[0] >= $s && $x[0] <= $e));
    usort($r, fn($a, $b) => $b[0] <=> $a[0]);
    return array_map(fn($x) => ['TimeStamp' => $x[0], 'Value' => $x[1]], array_slice($r, 0, $l ?: null));
}

require __DIR__ . '/../PVPrognose/module.php';
$C = 'PVPrognoseCalc';

// --- Tagesindex, auch ueber Neujahr ----------------------------------------
assert($C::dayOffset(time()) === 0);
assert($C::dayOffset(strtotime('tomorrow 01:00')) === 1);
assert($C::dayOffset(strtotime('+20 days')) === 20, 'Jahreswechsel');
assert($C::dayOffset(strtotime('yesterday 23:00')) === -1);

// --- Tagessumme aus ungerundeten Stunden -------------------------------------
$d0 = mktime(0, 0, 0);
$fc = ['daily' => [['ts' => $d0]], 'hourly' => []];
for ($h = 8; $h < 16; $h++) $fc['hourly'][] = ['ts' => $d0 + $h * 3600, 'pv_estimate' => 0.04];
assert($C::sumDaily($fc)['daily'][0]['pv_estimate'] == 0.32, 'Winterstunden unter 0.05 kWh zaehlen mit');

// --- vergangene Stunden aus altem Cache -------------------------------------
$new = ['info' => ['pvhash' => 'a'], 'daily' => [['ts' => $d0]], 'hourly' => [['ts' => $d0 + 12 * 3600, 'pv_estimate' => 1.0]]];
$old = ['info' => ['pvhash' => 'a'], 'hourly' => [['ts' => $d0 + 10 * 3600, 'pv_estimate' => 0.5], ['ts' => $d0 + 11 * 3600, 'pv_estimate' => 0.7],
    ['ts' => $d0 + 12 * 3600, 'pv_estimate' => 9.9], ['ts' => $d0 - 3600, 'pv_estimate' => 5.0]]];
$m = $C::mergeToday($new, $old, date('Ymd'));
assert(array_column($m['hourly'], 'ts') === [$d0 + 36000, $d0 + 39600, $d0 + 43200], 'nur fehlende heutige Stunden, sortiert');
assert($m['daily'][0]['pv_estimate'] == 2.2);
assert($C::mergeToday($new, null, date('Ymd')) === $new, 'ohne Cache unveraendert');
$old['info']['pvhash'] = 'b';
assert($C::mergeToday($new, $old, date('Ymd')) === $new, 'anders gerechneter Cache (z.B. Wh) wird nicht gemischt');

// --- Stundenertrag aus Tageszaehler ------------------------------------------
$archive = [[$d0 + 4, 0.0], [$d0 + 9 * 3600 + 900, 0.1], [$d0 + 11 * 3600 + 600, 0.3], [$d0 + 11 * 3600 + 3000, 0.5]];
assert($C::hourYield(11486, 1, $d0 + 10 * 3600) === 0.0, 'Stunde ohne Log: 0, nicht Tagessumme');
assert($C::hourYield(11486, 1, $d0 + 11 * 3600) === 0.4, 'Differenz zur letzten Meldung davor');
assert($C::hourYield(11486, 1, $d0 + 7 * 3600) === 0.0, 'vor erstem Wert');

// --- Korrekturfaktoren --------------------------------------------------------
$data = [];
foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $day) $data[$day][11] = ['fc_orig' => 0.5, 'ist' => 1.0, 'radi' => 200];
$data['2026-12-04'][12] = ['fc_orig' => 0.5, 'ist' => 9.0, 'radi' => 200];
$data['2026-12-05'][13] = ['fc_orig' => 0.01, 'ist' => 0.0, 'radi' => 900];
for ($i = 0; $i < 3; $i++) $data["2026-11-1$i"][14] = ['fc_orig' => 0.1, 'ist' => 5.0, 'radi' => 900];
$dm = $C::deviationMatrix($data);
assert($dm[11]['low']['deviation'] == 2.0);
assert($dm[12]['low']['deviation'] == 1, 'unter 3 Werten kein Faktor');
assert($dm[14]['high']['deviation'] == 3, 'begrenzt auf 3');
assert($C::radiationClass(800) === 'high' && $C::radiationClass(799) === 'medium');
echo "Offline OK\n";

if (($argv[1] ?? '') !== 'live') return;

// --- echte Prognose mit Konfiguration einer bestehenden Instanz ----------------
$archive = null;
$cfg = json_decode(rpc('IPS_GetConfiguration', (int) getenv('INSTANCE')), true);
$loc = json_decode($cfg['location'], true);
$PV = ['kwp' => $cfg['kwp'], 'azimuth' => $cfg['azimuth'], 'tilt' => $cfg['tilt'], 'pvtype' => $cfg['type'] == 1 ? 'D' : '',
    'efficiency' => $cfg['efficiency'], 'lon' => $loc['longitude'], 'lat' => $loc['latitude'], 'tempkoeff' => $cfg['tempkoeff'],
    'horizon' => $cfg['horizon'], 'autotune' => false, 'pv_id' => $cfg['pv_id'], 'kwh' => $cfg['kwh'],
    'obj_direction' => $cfg['obj_direction'], 'obj_distance' => $cfg['obj_distance'], 'obj_height' => $cfg['obj_height'],
    'obj_size' => $cfg['obj_size'], 'obj_effect' => $cfg['obj_effect'] / 100];
$calc = new PVPrognoseCalc($cfg['fc_type'], $cfg['dwd_station'], $PV, 99999);
$f = $calc->getForecast();
echo 'Modell ', $f['info']['model'], ', erste Stunde ', date('d.m. H:i', $f['hourly'][0]['ts']), "\n";
foreach ($f['daily'] as $d) echo date('D d.m.', $d['ts']), ': ', $d['pv_estimate'] ?? '-', " kWh\n";
// Ist-Ertrag der letzten Tage zum Vergleich
foreach (rpc('AC_GetAggregatedValues', IPS_GetInstanceListByModuleID('')[0], $cfg['pv_id'], 1, strtotime('-6 days 00:00'), time(), 0) as $a) {
    echo 'Ist ', date('D d.m.', $a['TimeStamp']), ': ', round($a['Avg'], 1), " kWh\n";
}
