<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

if($_SERVER['REQUEST_METHOD'] === 'POST'){

function apipos_localVersion($value): string{
if(!is_string($value) || !preg_match('/\A(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?(Z)?\z/', $value, $m)) throw new DomainException('Invalid version.');
$normalized = $m[1] . ' ' . $m[2] . '.' . str_pad($m[3] ?? '', 6, '0');

if($normalized === '0000-00-00 00:00:00.000000' && empty($m[4])) return $normalized;

$local = new DateTimeZone('America/Lima');
$dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $normalized, !empty($m[4]) ? new DateTimeZone('UTC') : $local);
$errors = DateTimeImmutable::getLastErrors();

if(!$dt || ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) || $dt->format('Y-m-d H:i:s.u') !== $normalized) throw new DomainException('Invalid version.');

return $dt->setTimezone($local)->format('Y-m-d H:i:s.u');
}

if(!isset($_POST['setWindows'])){
echo json_encode(['success' => false, 'message' => 'Param Error.']);
exit;
}

$apipos_windows = is_string($_POST['setWindows']) ? json_decode($_POST['setWindows'], true) : null;

if(!is_array($apipos_windows) || !array_is_list($apipos_windows)){
echo json_encode(['success' => false, 'message' => 'Invalid JSON.']);
exit;
}

$apipos_lock = null;
$apipos_tmp = null;

try{

//SERIALIZAR LECTURA Y ESCRITURA
$apipos_path = __DIR__ . '/windowsState.txt';
$apipos_lock = @fopen($apipos_path . '.lock', 'c');

if(!$apipos_lock || !flock($apipos_lock, LOCK_EX)) throw new RuntimeException('Data Lock Error.');

$apipos_existing = [];

if(is_file($apipos_path)){
$apipos_raw = @file_get_contents($apipos_path);

if($apipos_raw === false) throw new RuntimeException('Data Read Error.');

$apipos_existing = json_decode($apipos_raw, true, 512, JSON_THROW_ON_ERROR);

if(!is_array($apipos_existing) || !array_is_list($apipos_existing)) throw new RuntimeException('Invalid stored data.');
}

//NO CONSERVAR CREDENCIALES COMERCIALES EN LA CACHE LAN
$apipos_clean = static function(array $value) use (&$apipos_clean): array{
foreach($value as $key=>$item){
if(in_array($key,['setToken','setAuthToken','setWebhook','setUserPassword','setUserPassw','pdfBlob'],true)) unset($value[$key]);
else if(is_array($item)) $value[$key]=$apipos_clean($item);
}
return $value;
};

$apipos_index = [];

foreach($apipos_existing as $apipos_window){
if(!is_array($apipos_window) || !isset($apipos_window['setWindowId'])) throw new RuntimeException('Invalid stored window.');
$apipos_index[(string)$apipos_window['setWindowId']] = $apipos_clean($apipos_window);
}

foreach($apipos_windows as $apipos_window){

if(!is_array($apipos_window)) throw new DomainException('Invalid window.');

$apipos_id = filter_var($apipos_window['setWindowId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if($apipos_id === false) throw new DomainException('Invalid window.');

$apipos_version = apipos_localVersion($apipos_window['setLastDateUpdate'] ?? null);

$apipos_revision = filter_var($apipos_window['setLayoutRevision'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>4294967295]]);

if($apipos_revision === false) throw new DomainException('Invalid layout revision.');

$apipos_existingRevision = (int)($apipos_index[$apipos_id]['setLayoutRevision'] ?? 0);

$apipos_base = apipos_localVersion($apipos_window['setLastDateUpdateBase'] ?? null);
$apipos_oldWindow = $apipos_index[$apipos_id] ?? null;
$apipos_oldBase = $apipos_oldWindow && isset($apipos_oldWindow['setLastDateUpdateBase']) ? apipos_localVersion($apipos_oldWindow['setLastDateUpdateBase']) : '';

//LA CONFIRMACION CENTRAL PREVALECE SOBRE LA FECHA PROVISIONAL
if(!$apipos_oldWindow || $apipos_revision > $apipos_existingRevision || ($apipos_revision === $apipos_existingRevision && ($apipos_base > $apipos_oldBase || ($apipos_base === $apipos_oldBase && $apipos_version > apipos_localVersion($apipos_oldWindow['setLastDateUpdate'] ?? null))))){
$apipos_index[$apipos_id] = $apipos_clean($apipos_window);
}
}

//REEMPLAZO ATOMICO SIN TRUNCAR EL ARCHIVO ORIGINAL
$apipos_json = json_encode(array_values($apipos_index), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$apipos_tmp = @tempnam(__DIR__, 'apipos_windows_');

if($apipos_tmp === false || @file_put_contents($apipos_tmp, $apipos_json) !== strlen($apipos_json) || !@rename($apipos_tmp, $apipos_path)) throw new RuntimeException('Data Save Error.');

$apipos_tmp = null;

echo json_encode(['success' => true, 'message' => 'Successfully.']);

}catch(Throwable $e){

error_log('[apipos-local] ' . $e->getMessage());
echo json_encode(['success' => false, 'message' => 'Data Save Error.']);

}finally{

if(is_string($apipos_tmp) && is_file($apipos_tmp)) @unlink($apipos_tmp);

if(is_resource($apipos_lock)){
flock($apipos_lock, LOCK_UN);
fclose($apipos_lock);
}
}

}else{
echo json_encode(['success' => false, 'message' => 'Method Error.']);
}
?>