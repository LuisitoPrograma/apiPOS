<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: text/html; charset=utf-8");
$setWindowsRaw = is_file(__DIR__ . '/windowsState.txt') ? @file_get_contents(__DIR__ . '/windowsState.txt') : '[]';
$dataForJs = $setWindowsRaw !== false ? json_decode($setWindowsRaw, true) : null;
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