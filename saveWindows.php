<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

function apipos_localReply(bool $success,array $confirmed=[],array $conflicts=[]): void{
$origin = $_POST['setParentOrigin'] ?? '';
if(!is_string($origin) || !preg_match('~\Ahttps?://(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?\z~i',$origin)){
http_response_code(400);
return;
}
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
$data = ['type'=>'apipos_windowsSaved','success'=>$success,'setConfirmedWindowIds'=>$confirmed,'setConflictWindowIds'=>$conflicts];
echo '<!doctype html><meta charset="utf-8"><script>window.parent.postMessage('.json_encode($data,$flags).','.json_encode($origin,$flags).');</script>';
}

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
apipos_localReply(false);
exit;
}

$apipos_windows = is_string($_POST['setWindows']) ? json_decode($_POST['setWindows'], true) : null;

if(!is_array($apipos_windows) || !array_is_list($apipos_windows)){
apipos_localReply(false);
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
$apipos_confirmed = [];
$apipos_conflicts = [];
$apipos_seen = [];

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

if(isset($apipos_seen[$apipos_id])) throw new DomainException('Duplicate window.');
$apipos_seen[$apipos_id] = true;
$apipos_expected = apipos_localVersion($apipos_window['setLastDateUpdateLanBase'] ?? null);
unset($apipos_window['setLastDateUpdateLanBase'],$apipos_window['apipos_lanVersion'],$apipos_window['apipos_lanReceivedVersion'],$apipos_window['apipos_lanConflict']);
$apipos_window = $apipos_clean($apipos_window);

//LAS VERSIONES CENTRALES MAS RECIENTES TIENEN PRIORIDAD
if(!$apipos_oldWindow || $apipos_revision > $apipos_existingRevision || ($apipos_revision === $apipos_existingRevision && $apipos_base > $apipos_oldBase)){
$apipos_index[$apipos_id] = $apipos_window;
$apipos_confirmed[] = $apipos_id;
continue;
}

if($apipos_revision < $apipos_existingRevision || $apipos_base < $apipos_oldBase){
if($apipos_version !== $apipos_base) $apipos_conflicts[] = $apipos_id;
continue;
}

$apipos_oldVersion = apipos_localVersion($apipos_oldWindow['setLastDateUpdate'] ?? null);

//NO SUSTITUIR CAMBIOS PROVISIONALES CON UNA COPIA CENTRAL ANTERIOR
if($apipos_version === $apipos_base && $apipos_oldVersion !== $apipos_oldBase) continue;

//RECONOCER EL MISMO SNAPSHOT SIN VOLVER A ESCRIBIRLO
if($apipos_version === $apipos_oldVersion){
if($apipos_window === $apipos_oldWindow || ($apipos_version === $apipos_base && $apipos_oldVersion === $apipos_oldBase)) $apipos_confirmed[] = $apipos_id;
else $apipos_conflicts[] = $apipos_id;
continue;
}

//DOS TERMINALES QUE PARTIERON DEL MISMO ESTADO NO SE SOBRESCRIBEN
if($apipos_expected !== $apipos_oldVersion){
$apipos_conflicts[] = $apipos_id;
continue;
}

$apipos_index[$apipos_id] = $apipos_window;
$apipos_confirmed[] = $apipos_id;
}

//REEMPLAZO ATOMICO SIN TRUNCAR EL ARCHIVO ORIGINAL
$apipos_json = json_encode(array_values($apipos_index), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$apipos_tmp = @tempnam(__DIR__, 'apipos_windows_');

if($apipos_tmp === false || @file_put_contents($apipos_tmp, $apipos_json) !== strlen($apipos_json) || !@rename($apipos_tmp, $apipos_path)) throw new RuntimeException('Data Save Error.');

$apipos_tmp = null;

apipos_localReply(true,$apipos_confirmed,$apipos_conflicts);

}catch(Throwable $e){

error_log('[apipos-local] ' . $e->getMessage());
apipos_localReply(false);

}finally{

if(is_string($apipos_tmp) && is_file($apipos_tmp)) @unlink($apipos_tmp);

if(is_resource($apipos_lock)){
flock($apipos_lock, LOCK_UN);
fclose($apipos_lock);
}
}

}else{
apipos_localReply(false);
}
?>