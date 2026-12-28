<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: text/html; charset=utf-8");
$setWindowsRaw = is_file(__DIR__ . '/windowsState.txt') ? @file_get_contents(__DIR__ . '/windowsState.txt') : '[]';
$dataForJs = $setWindowsRaw !== false ? json_decode($setWindowsRaw, true) : null;

$apipos_clean = static function(array $value) use (&$apipos_clean): array{
foreach($value as $key=>$item){
if(in_array($key,['setToken','setAuthToken','setWebhook','setUserPassword','setUserPassw','pdfBlob'],true)) unset($value[$key]);
else if(is_array($item)) $value[$key]=$apipos_clean($item);
}
return $value;
};

if(is_array($dataForJs)) $dataForJs=$apipos_clean($dataForJs);
?>
<html>
<head>
<meta charset="utf-8">
<title>Windows State</title>
</head>
<body>
<script>
(function(){
var data = <?php echo json_encode($dataForJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
window.parent.postMessage(data, "*");
})();
</script>
<p>Procesando...</p>
</body>
</html>